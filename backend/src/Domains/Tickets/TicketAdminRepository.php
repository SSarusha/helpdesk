<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use PDO;
/**
 * Repository for Admin ticket triage, assignment, severity reclassification, and status updates.
 */
class TicketAdminRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Retrieve tickets across the railway with optional status filter, search, and sorting.
     *
     * @param string $statusFilter 'all' or specific status
     * @param string $search Search query
     * @param mixed $severityOrLimit 'all', specific severity, or integer limit
     * @param mixed $limitOrOffset Max items or integer offset
     * @param mixed $offsetOrSort Integer offset or sort field
     * @param string $sortBy Sort order column
     * @return array{tickets: array<int, array<string, mixed>>, total: int}
     */
    public function getTickets(
        string $statusFilter = 'all',
        string $search = '',
        $severityOrLimit = 'all',
        $limitOrOffset = 50,
        $offsetOrSort = 0,
        string $sortBy = 'time_desc',
        ?int $departmentId = null,
        ?int $branchId = null
    ): array {
        if (is_int($severityOrLimit)) {
            $severityFilter = 'all';
            $limit = $severityOrLimit;
            $offset = is_int($limitOrOffset) ? $limitOrOffset : 0;
            $sortBy = is_string($offsetOrSort) ? $offsetOrSort : 'time_desc';
        } else {
            $severityFilter = (string) $severityOrLimit;
            $limit = is_int($limitOrOffset) ? $limitOrOffset : 50;
            if (is_string($offsetOrSort)) {
                $offset = 0;
                $sortBy = $offsetOrSort;
            } else {
                $offset = (int) $offsetOrSort;
            }
        }
        $whereClauses = ["t.deleted_at IS NULL", "t.department_review_status IN ('not_required', 'accepted')"];
        $params = [];
        if ($statusFilter === 'pending_triage') {
            $whereClauses[] = "t.status IN ('submitted', 'accepted')";
        } elseif ($statusFilter === 'active_repairs') {
            $whereClauses[] = "t.status IN ('assigned', 'in_progress', 'reopened', 'under_inspection', 'handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect')";
        } elseif ($statusFilter !== 'all' && $statusFilter !== '') {
            $whereClauses[] = "t.status = :status";
            $params[':status'] = $statusFilter;
        }
        if ($severityFilter !== 'all' && in_array($severityFilter, ['low', 'medium', 'high', 'critical'], true)) {
            $whereClauses[] = "t.severity = :severity";
            $params[':severity'] = $severityFilter;
        }
        $targetOrgUnitId = ($branchId !== null && $branchId > 0)
            ? $branchId
            : (($departmentId !== null && $departmentId > 0) ? $departmentId : null);

        if ($targetOrgUnitId !== null) {
            $subtreeIds = $this->getSubtreeUnitIds($targetOrgUnitId);
            if (!empty($subtreeIds)) {
                $placeholdersSubmitter = [];
                $placeholdersLoc = [];
                foreach ($subtreeIds as $i => $id) {
                    $pS = ':sub_s_' . $i;
                    $pL = ':sub_l_' . $i;
                    $placeholdersSubmitter[] = $pS;
                    $placeholdersLoc[] = $pL;
                    $params[$pS] = (int) $id;
                    $params[$pL] = (int) $id;
                }
                $whereClauses[] = "(submitter_unit.org_unit_id IN (" . implode(',', $placeholdersSubmitter) . ") OR loc_unit.org_unit_id IN (" . implode(',', $placeholdersLoc) . "))";
            } else {
                $whereClauses[] = "1 = 0";
            }
        }
        if ($search !== '') {
            $whereClauses[] = "(
                t.ticket_number LIKE :search_tn
                OR a.serial_number LIKE :search_sn
                OR t.affected_worker_name LIKE :search_worker
                OR submitter_unit.unit_name LIKE :search_s_unit
                OR loc_unit.unit_name LIKE :search_l_unit
            )";
            $searchTerm = '%' . $search . '%';
            $params[':search_tn'] = $searchTerm;
            $params[':search_sn'] = $searchTerm;
            $params[':search_worker'] = $searchTerm;
            $params[':search_s_unit'] = $searchTerm;
            $params[':search_l_unit'] = $searchTerm;
        }
        $whereSql = $whereClauses !== [] ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
        // Dynamic ordering: by severity priority or by time
        switch ($sortBy) {
            case 'time_asc':
                $orderSql = 't.created_at ASC, t.ticket_id ASC';
                break;
            case 'time_desc':
                $orderSql = 't.created_at DESC, t.ticket_id DESC';
                break;
            default:
                $orderSql = "
                CASE 
                    WHEN t.status = 'submitted' THEN 1
                    WHEN t.status = 'reopened' THEN 2
                    WHEN t.status = 'assigned' THEN 3
                    WHEN t.status = 'in_progress' THEN 4
                    WHEN t.status = 'under_inspection' THEN 4
                    WHEN t.status = 'handover_requested' THEN 4
                    WHEN t.status = 'device_in_transit' THEN 4
                    WHEN t.status = 'device_received' THEN 4
                    WHEN t.status = 'ready_to_collect' THEN 4
                    WHEN t.status = 'resolved' THEN 5
                    ELSE 6
                END,
                CASE t.severity
                    WHEN 'critical' THEN 1
                    WHEN 'high' THEN 2
                    WHEN 'medium' THEN 3
                    WHEN 'low' THEN 4
                    ELSE 5
                END,
                t.created_at DESC
            ";
                break;
        }
        // Count total matching
        $countSql = "
            SELECT COUNT(*)
            FROM TICKET t
            INNER JOIN ASSET a ON a.asset_id = t.asset_id
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            INNER JOIN ORG_UNIT submitter_unit ON submitter_unit.org_unit_id = submitter.org_unit_id
            LEFT JOIN ORG_UNIT submitter_parent ON submitter_parent.org_unit_id = submitter_unit.parent_org_unit_id
            INNER JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc_unit.parent_org_unit_id
            $whereSql
        ";
        $countStmt = $this->db->prepare($countSql);
        foreach ($params as $key => $val) {
            $countStmt->bindValue($key, $val, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        // Fetch rows
        $sql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.asset_id,
                t.submitted_by,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                COALESCE(
                    NULLIF(t.contact_number, ''),
                    NULLIF(CONCAT_WS(' / ',
                        NULLIF(submitter_unit.contact_phone, ''),
                        IF(submitter_unit.intercom_extension IS NOT NULL AND submitter_unit.intercom_extension != '', CONCAT('Ext. ', submitter_unit.intercom_extension), NULL)
                    ), '')
                ) AS contact_number,
                t.manual_problem_description,
                t.problem_details,
                t.severity,
                t.status,
                t.department_review_status,
                t.resolution_summary,
                t.acceptance_status,
                t.created_at,
                t.updated_at,
                t.resolved_at,
                t.closed_at,
                a.serial_number,
                a.model,
                a.current_condition,
                at.type_name,
                cp.problem_name,
                submitter.full_name AS submitter_name,
                submitter.contact_number AS submitter_contact_number,
                submitter_unit.unit_name AS submitter_unit_name,
                submitter_unit.unit_type AS submitter_unit_type,
                submitter_unit.contact_phone AS submitter_unit_contact_phone,
                submitter_unit.parent_org_unit_id AS submitter_parent_unit_id,
                submitter_parent.unit_name AS submitter_parent_unit_name,
                loc_unit.unit_name AS asset_location_name,
                loc_unit.contact_phone AS asset_location_phone,
                loc_unit.parent_org_unit_id AS asset_location_parent_id,
                loc_parent.unit_name AS asset_location_parent_name,
                assigned_tech.user_id AS assigned_technician_id,
                assigned_tech.full_name AS assigned_technician_name,
                ta.assigned_at,
                ta.assignment_status
            FROM TICKET t
            INNER JOIN ASSET a ON a.asset_id = t.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            INNER JOIN ORG_UNIT submitter_unit ON submitter_unit.org_unit_id = submitter.org_unit_id
            LEFT JOIN ORG_UNIT submitter_parent ON submitter_parent.org_unit_id = submitter_unit.parent_org_unit_id
            INNER JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc_unit.parent_org_unit_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = (
                SELECT MAX(ta_latest.assignment_id)
                FROM TICKET_ASSIGNMENT ta_latest
                WHERE ta_latest.ticket_id = t.ticket_id
                  AND ta_latest.assignment_status NOT IN ('reassigned', 'cancelled')
            )
            LEFT JOIN APP_USER assigned_tech ON assigned_tech.user_id = ta.technician_id
            $whereSql
            ORDER BY {$orderSql}
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return [
            'tickets' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
        ];
    }
    /**
     * Retrieve single ticket details for administrative dossier review.
     *
     * @param int $ticketId
     * @return array<string, mixed>|null
     */
    public function getTicketById(int $ticketId): ?array
    {
        $sql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.asset_id,
                t.submitted_by,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                COALESCE(
                    NULLIF(t.contact_number, ''),
                    NULLIF(CONCAT_WS(' / ',
                        NULLIF(submitter_unit.contact_phone, ''),
                        IF(submitter_unit.intercom_extension IS NOT NULL AND submitter_unit.intercom_extension != '', CONCAT('Ext. ', submitter_unit.intercom_extension), NULL)
                    ), '')
                ) AS contact_number,
                t.manual_problem_description,
                t.problem_details,
                t.severity,
                t.status,
                t.resolution_summary,
                t.acceptance_status,
                t.created_at,
                t.updated_at,
                t.resolved_at,
                t.closed_at,
                a.serial_number,
                a.model,
                a.current_condition,
                at.type_name,
                cp.problem_name,
                submitter.full_name AS submitter_name,
                submitter.contact_number AS submitter_contact_number,
                submitter_unit.unit_name AS submitter_unit_name,
                submitter_unit.unit_type AS submitter_unit_type,
                submitter_unit.contact_phone AS submitter_unit_contact_phone,
                submitter_unit.parent_org_unit_id AS submitter_parent_unit_id,
                submitter_parent.unit_name AS submitter_parent_unit_name,
                loc_unit.unit_name AS asset_location_name,
                loc_unit.contact_phone AS asset_location_phone,
                loc_unit.parent_org_unit_id AS asset_location_parent_id,
                loc_parent.unit_name AS asset_location_parent_name,
                assigned_tech.user_id AS assigned_technician_id,
                assigned_tech.full_name AS assigned_technician_name,
                ta.assigned_at,
                ta.assignment_status
            FROM TICKET t
            INNER JOIN ASSET a ON a.asset_id = t.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            INNER JOIN ORG_UNIT submitter_unit ON submitter_unit.org_unit_id = submitter.org_unit_id
            LEFT JOIN ORG_UNIT submitter_parent ON submitter_parent.org_unit_id = submitter_unit.parent_org_unit_id
            INNER JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc_unit.parent_org_unit_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = (
                SELECT MAX(ta_latest.assignment_id)
                FROM TICKET_ASSIGNMENT ta_latest
                WHERE ta_latest.ticket_id = t.ticket_id
                  AND ta_latest.assignment_status NOT IN ('reassigned', 'cancelled')
            )
            LEFT JOIN APP_USER assigned_tech ON assigned_tech.user_id = ta.technician_id
            WHERE t.ticket_id = :ticket_id
              AND t.deleted_at IS NULL
              AND t.department_review_status IN ('not_required', 'accepted')
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    /**
     * Assign a technician to a ticket within an active database transaction.
     *
     * @param int $ticketId Ticket ID
     * @param int $technicianId Eligible technician user ID
     * @param int $assignedBy Admin user ID
     * @param string|null $notes Optional assignment notes
     * @return int Assignment ID
     */
    public function assignTechnician(int $ticketId, int $technicianId, int $assignedBy, ?string $notes = null): int
    {
        $ticketLock = $this->db->prepare("
            SELECT ticket_id
            FROM TICKET
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
            LIMIT 1
            FOR UPDATE
        ");
        $ticketLock->execute([':ticket_id' => $ticketId]);
        if ($ticketLock->fetchColumn() === false) {
            throw new \RuntimeException('Ticket is no longer available for assignment.');
        }

        // 1. Mark any prior active assignments as reassigned
        $updatePrior = "
            UPDATE TICKET_ASSIGNMENT
            SET assignment_status = 'reassigned', ended_at = CURRENT_TIMESTAMP
            WHERE ticket_id = :ticket_id
              AND assignment_status IN ('assigned', 'acknowledged', 'working')
        ";
        $priorStmt = $this->db->prepare($updatePrior);
        $priorStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $priorStmt->execute();
        // 2. Insert new assignment
        $insertSql = "
            INSERT INTO TICKET_ASSIGNMENT (
                ticket_id,
                technician_id,
                assigned_by,
                assigned_at,
                assignment_status
            ) VALUES (
                :ticket_id,
                :technician_id,
                :assigned_by,
                CURRENT_TIMESTAMP,
                'assigned'
            )
        ";
        $insertStmt = $this->db->prepare($insertSql);
        $insertStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $insertStmt->bindValue(':technician_id', $technicianId, PDO::PARAM_INT);
        $insertStmt->bindValue(':assigned_by', $assignedBy, PDO::PARAM_INT);
        $insertStmt->execute();
        $assignmentId = (int) $this->db->lastInsertId();
        // 3. Update ticket status to 'assigned'
        $updateTicket = "
            UPDATE TICKET
            SET status = 'assigned',
                updated_at = CURRENT_TIMESTAMP
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $ticketStmt = $this->db->prepare($updateTicket);
        $ticketStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $ticketStmt->execute();
        return $assignmentId;
    }
    /**
     * Reject a submitted ticket with a mandatory reason.
     *
     * @param int $ticketId Ticket ID
     * @return void
     */
    public function rejectTicket(int $ticketId): void
    {
        $sql = "
            UPDATE TICKET
            SET status = 'rejected',
                updated_at = CURRENT_TIMESTAMP
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Update the severity rating for a ticket.
     *
     * @param int $ticketId Ticket ID
     * @param string $severity Severity level (low, medium, high, critical)
     * @return void
     */
    public function updateTicketSeverity(int $ticketId, string $severity): void
    {
        $sql = "
            UPDATE TICKET
            SET severity = :severity,
                updated_at = CURRENT_TIMESTAMP
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':severity', $severity, PDO::PARAM_STR);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * Retrieve all descendant unit IDs (including the unit itself) recursively.
     *
     * @param int $unitId
     * @return int[]
     */
    public function getSubtreeUnitIds(int $unitId): array
    {
        if ($unitId <= 0) {
            return [];
        }
        $ids = [$unitId];
        $queue = [$unitId];

        while (!empty($queue)) {
            $placeholders = implode(',', array_fill(0, count($queue), '?'));
            $sql = "SELECT org_unit_id FROM ORG_UNIT WHERE parent_org_unit_id IN ($placeholders) AND status = 'active'";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($queue);
            $children = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $queue = [];
            foreach ($children as $cId) {
                $cInt = (int) $cId;
                if (!in_array($cInt, $ids, true)) {
                    $ids[] = $cInt;
                    $queue[] = $cInt;
                }
            }
        }

        return $ids;
    }

    /**
     * Fetches filtered tickets for admin history reports.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function fetchTicketsForReport(array $filters): array
    {
        $whereClauses = ["t.deleted_at IS NULL", "t.department_review_status IN ('not_required', 'accepted')"];
        $params = [];

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $whereClauses[] = "DATE(t.created_at) >= :date_from";
            $params[':date_from'] = $dateFrom;
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $whereClauses[] = "DATE(t.created_at) <= :date_to";
            $params[':date_to'] = $dateTo;
        }

        $statusFilter = trim((string) ($filters['status'] ?? 'all'));
        if ($statusFilter !== '' && $statusFilter !== 'all') {
            $whereClauses[] = "t.status = :status";
            $params[':status'] = $statusFilter;
        }

        $severityFilter = trim((string) ($filters['severity'] ?? 'all'));
        if ($severityFilter !== 'all' && in_array($severityFilter, ['low', 'medium', 'high', 'critical'], true)) {
            $whereClauses[] = "t.severity = :severity";
            $params[':severity'] = $severityFilter;
        }

        $orgUnitParam = $filters['org_unit_id'] ?? null;
        $orgUnitId = ($orgUnitParam !== null && $orgUnitParam !== '' && $orgUnitParam !== 'all') ? (int) $orgUnitParam : null;
        if ($orgUnitId !== null && $orgUnitId > 0) {
            $subtreeIds = $this->getSubtreeUnitIds($orgUnitId);
            if (!empty($subtreeIds)) {
                $placeholdersSubmitter = [];
                $placeholdersLoc = [];
                foreach ($subtreeIds as $i => $id) {
                    $pS = ':rep_s_' . $i;
                    $pL = ':rep_l_' . $i;
                    $placeholdersSubmitter[] = $pS;
                    $placeholdersLoc[] = $pL;
                    $params[$pS] = $id;
                    $params[$pL] = $id;
                }
                $whereClauses[] = "(u_sub.org_unit_id IN (" . implode(',', $placeholdersSubmitter) . ") OR a.current_location_org_unit_id IN (" . implode(',', $placeholdersLoc) . "))";
            }
        }

        $techParam = $filters['technician_id'] ?? null;
        if ($techParam === 'unassigned') {
            $whereClauses[] = "ta.technician_id IS NULL";
        } elseif ($techParam !== null && $techParam !== '' && $techParam !== 'all') {
            $whereClauses[] = "ta.technician_id = :technician_id";
            $params[':technician_id'] = (int) $techParam;
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $whereClauses[] = "(t.ticket_number LIKE :search_tn OR t.affected_worker_name LIKE :search_desc OR a.serial_number LIKE :search_sn)";
            $params[':search_tn'] = '%' . $search . '%';
            $params[':search_desc'] = '%' . $search . '%';
            $params[':search_sn'] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $whereClauses);

        $sql = "SELECT
                    t.ticket_id,
                    t.ticket_number,
                    COALESCE(NULLIF(t.affected_worker_name, ''), t.ticket_number) AS title,
                    t.status,
                    t.severity,
                    t.created_at,
                    t.resolved_at,
                    t.closed_at,
                    COALESCE(u_loc.unit_name, u_org.unit_name, 'Unassigned') AS unit_name,
                    COALESCE(u_tech.full_name, 'Unassigned') AS technician_name,
                    ta.technician_id AS assigned_technician_id
                FROM TICKET t
                LEFT JOIN APP_USER u_sub ON t.submitted_by = u_sub.user_id
                LEFT JOIN ORG_UNIT u_org ON u_sub.org_unit_id = u_org.org_unit_id
                LEFT JOIN ASSET a ON t.asset_id = a.asset_id
                LEFT JOIN ORG_UNIT u_loc ON a.current_location_org_unit_id = u_loc.org_unit_id
                LEFT JOIN TICKET_ASSIGNMENT ta ON ta.ticket_id = t.ticket_id
                LEFT JOIN APP_USER u_tech ON ta.technician_id = u_tech.user_id
                WHERE {$whereSql}
                ORDER BY t.created_at DESC
                LIMIT 2000";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}