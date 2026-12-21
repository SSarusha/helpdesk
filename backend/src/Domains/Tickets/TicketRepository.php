<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Database;
use PDO;
use Throwable;
/**
 * Repository for TICKET, TICKET_EVENT, TICKET_ATTACHMENT, and COMMON_PROBLEM.
 * Strictly uses PDO prepared statements to enforce complete immunity against SQL injection.
 */
class TicketRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Retrieve all active common problems.
     *
     * @return array<int, array{common_problem_id: int, problem_name: string, description: string|null}>
     */
    public function getActiveCommonProblems(): array
    {
        $sql = "
            SELECT common_problem_id, problem_name, description 
            FROM COMMON_PROBLEM 
            WHERE is_active = 1 
            ORDER BY problem_name ASC
        ";
        $stmt = Database::queryStatement($this->db, $sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    /**
     * Check whether a common problem exists and is active.
     *
     * @param int $problemId Common problem ID
     * @return bool
     */
    public function isCommonProblemActive(int $problemId): bool
    {
        $sql = "SELECT common_problem_id FROM COMMON_PROBLEM WHERE common_problem_id = :problem_id AND is_active = 1 LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':problem_id', $problemId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }
    /**
     * Insert a new support ticket.
     *
     * @param array{
     *     asset_id: int,
     *     submitted_by: int,
     *     common_problem_id: int|null,
     *     ticket_number: string,
     *     affected_worker_name: string,
     *     affected_worker_employee_no: string|null,
     *     manual_problem_description: string|null,
     *     problem_details: string,
     *     severity?: string
     * } $data
     * @return int Inserted ticket ID
     */
    public function createTicket(array $data): int
    {
        $rawSeverity = $data['severity'] ?? 'medium';
        $severity = in_array($rawSeverity, ['low', 'medium', 'high', 'critical'], true)
            ? $rawSeverity
            : 'medium';
        $sql = "
            INSERT INTO TICKET (
                asset_id,
                submitted_by,
                common_problem_id,
                ticket_number,
                affected_worker_name,
                affected_worker_employee_no,
                contact_number,
                manual_problem_description,
                problem_details,
                severity,
                status,
                acceptance_status,
                department_review_status
            ) VALUES (
                :asset_id,
                :submitted_by,
                :common_problem_id,
                :ticket_number,
                :affected_worker_name,
                :affected_worker_employee_no,
                :contact_number,
                :manual_problem_description,
                :problem_details,
                :severity,
                'submitted',
                'pending',
                :department_review_status
            )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_id', $data['asset_id'], PDO::PARAM_INT);
        $stmt->bindValue(':submitted_by', $data['submitted_by'], PDO::PARAM_INT);
        $stmt->bindValue(':common_problem_id', $data['common_problem_id'] ?? null, $data['common_problem_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':ticket_number', $data['ticket_number'], PDO::PARAM_STR);
        $stmt->bindValue(':affected_worker_name', $data['affected_worker_name'] ?? null, !empty($data['affected_worker_name']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':affected_worker_employee_no', $data['affected_worker_employee_no'] ?? null, $data['affected_worker_employee_no'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':contact_number', $data['contact_number'] ?? null, !empty($data['contact_number']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':manual_problem_description', $data['manual_problem_description'] ?? null, $data['manual_problem_description'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':problem_details', $data['problem_details'], PDO::PARAM_STR);
        $stmt->bindValue(':severity', $severity, PDO::PARAM_STR);
        $stmt->bindValue(
            ':department_review_status',
            $data['department_review_status'] ?? 'not_required',
            PDO::PARAM_STR
        );
        $stmt->execute();
        return (int) $this->db->lastInsertId();
    }

    public function getOrgUnitContactString(int $orgUnitId): ?string
    {
        if ($orgUnitId <= 0) {
            return null;
        }
        $stmt = $this->db->prepare("
            SELECT contact_phone, intercom_extension
            FROM ORG_UNIT
            WHERE org_unit_id = :org_unit_id
            LIMIT 1
        ");
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $parts = [];
        $phone = trim((string) ($row['contact_phone'] ?? ''));
        $intercom = trim((string) ($row['intercom_extension'] ?? ''));
        if ($phone !== '') {
            $parts[] = $phone;
        }
        if ($intercom !== '') {
            $parts[] = 'Ext. ' . $intercom;
        }
        if ($parts === []) {
            return null;
        }
        return substr(implode(' / ', $parts), 0, 50);
    }
    /**
     * Record a ticket event in the audit log.
     *
     * @param int $ticketId Ticket ID
     * @param int|null $actorUserId User who performed the event
     * @param string $eventType Event type key
     * @param string|null $fromStatus Previous status
     * @param string|null $toStatus New status
     * @param string|null $eventDetails Optional description
     * @param string|null $reason Mandatory reason for reopen/reject
     * @return int Inserted ticket event ID
     */
    public function addTicketEvent(
        int $ticketId,
        ?int $actorUserId,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        ?string $eventDetails = null,
        ?string $reason = null
    ): int {
        $sql = "
            INSERT INTO TICKET_EVENT (
                ticket_id,
                actor_user_id,
                event_type,
                from_status,
                to_status,
                event_details,
                reason
            ) VALUES (
                :ticket_id,
                :actor_user_id,
                :event_type,
                :from_status,
                :to_status,
                :event_details,
                :reason
            )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':actor_user_id', $actorUserId, $actorUserId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':event_type', $eventType, PDO::PARAM_STR);
        $stmt->bindValue(':from_status', $fromStatus, $fromStatus !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':to_status', $toStatus, $toStatus !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':event_details', $eventDetails, $eventDetails !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':reason', $reason, $reason !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->execute();
        return (int) $this->db->lastInsertId();
    }
    /**
     * Store metadata for an uploaded ticket attachment.
     *
     * @param int $ticketId Ticket ID
     * @param int $uploadedBy User ID
     * @param string $fileName Original file name
     * @param string $storagePath Storage file name on disk
     * @param string $mimeType MIME type
     * @return int Inserted attachment ID
     */
    public function addTicketAttachment(
        int $ticketId,
        int $uploadedBy,
        string $fileName,
        string $storagePath,
        string $mimeType
    ): int {
        $sql = "
            INSERT INTO TICKET_ATTACHMENT (
                ticket_id,
                uploaded_by,
                file_name,
                storage_path,
                mime_type
            ) VALUES (
                :ticket_id,
                :uploaded_by,
                :file_name,
                :storage_path,
                :mime_type
            )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':uploaded_by', $uploadedBy, PDO::PARAM_INT);
        $stmt->bindValue(':file_name', $fileName, PDO::PARAM_STR);
        $stmt->bindValue(':storage_path', $storagePath, PDO::PARAM_STR);
        $stmt->bindValue(':mime_type', $mimeType, PDO::PARAM_STR);
        $stmt->execute();
        return (int) $this->db->lastInsertId();
    }
    /**
     * Retrieve tickets submitted by a specific user with pagination.
     *
     * @param int $userId Submitter user ID
     * @param int $limit Max items
     * @param int $offset Offset
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    public function getTicketsBySubmitter(
        int $userId,
        int $limit = 50,
        int $offset = 0,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        return $this->getTicketsByScope('submitter', $userId, $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm);
    }
    /**
     * Retrieve tickets submitted by users in a specific organizational unit.
     *
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    public function getTicketsByDepartment(
        int $orgUnitId,
        int $limit = 50,
        int $offset = 0,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        return $this->getTicketsByScope('department', $orgUnitId, $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm);
    }
    /**
     * Retrieve tickets that have been handed off to the administrator queue.
     *
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    public function getTicketsForAdmin(
        int $limit = 50,
        int $offset = 0,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        return $this->getTicketsByScope('admin', 0, $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm);
    }
    /**
     * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    private function getTicketsByScope(
        string $scope,
        int $scopeId,
        int $limit,
        int $offset,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        switch ($scope) {
            case 'submitter':
                $scopeCondition = 't.submitted_by = :scope_id';
                break;
            case 'department':
                $scopeCondition = 'submitter.org_unit_id = :scope_id';
                break;
            case 'admin':
                $scopeCondition = "t.department_review_status IN ('not_required', 'accepted')";
                break;
            default:
                throw new \InvalidArgumentException('Invalid ticket visibility scope.');
        }
        $countSql = "
            SELECT t.status, t.department_review_status, COUNT(*) AS count
            FROM TICKET t
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            WHERE t.deleted_at IS NULL
              AND {$scopeCondition}
            GROUP BY t.status, t.department_review_status
        ";
        $countStmt = $this->db->prepare($countSql);
        if ($scope !== 'admin') {
            $countStmt->bindValue(':scope_id', $scopeId, PDO::PARAM_INT);
        }
        $countStmt->execute();
        $statusCounts = array_map(
            static fn (array $row): array => [
                'status' => (string) $row['status'],
                'department_review_status' => (string) $row['department_review_status'],
                'count' => (int) $row['count'],
            ],
            $countStmt->fetchAll(PDO::FETCH_ASSOC)
        );
        $totalCount = array_sum(array_column($statusCounts, 'count'));

        $ticketCondition = $ticketId !== null ? ' AND t.ticket_id = :ticket_id' : '';
        $statusConditions = [
            'all' => '',
            'active' => " AND t.status IN ('assigned', 'in_progress', 'under_inspection', 'handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect')",
            'resolved' => " AND t.status IN ('resolved', 'closed')",
            'rejected' => " AND (t.status = 'rejected' OR t.department_review_status = 'rejected')",
            'rejected_department' => " AND t.department_review_status = 'rejected'",
            'rejected_admin' => " AND t.status = 'rejected' AND t.department_review_status IN ('not_required', 'accepted')",
            'waiting_admin' => " AND t.status IN ('submitted', 'accepted') AND t.department_review_status IN ('not_required', 'accepted')",
            'reopened' => " AND t.status = 'reopened'",
        ];
        $ticketCondition .= $statusConditions[$statusGroup] ?? '';
        $searchColumns = [
            'ticket_number' => 't.ticket_number',
            'problem' => "CONCAT_WS(' ', cp.problem_name, t.manual_problem_description, t.problem_details)",
            'asset_serial' => 'a.serial_number',
            'status' => 't.status',
            'affected_worker' => 't.affected_worker_name',
        ];
        if ($searchTerm !== '' && isset($searchColumns[$searchColumn])) {
            $ticketCondition .= ' AND LOWER(' . $searchColumns[$searchColumn] . ') LIKE LOWER(:search_term)';
        }
        $sql = "
            SELECT 
                t.ticket_id, 
                t.ticket_number, 
                t.submitted_by AS submitted_by_id,
                t.asset_id, 
                t.common_problem_id,
                t.affected_worker_name,
                t.affected_worker_employee_no, 
                COALESCE(
                    NULLIF(t.contact_number, ''),
                    NULLIF(CONCAT_WS(' / ',
                        NULLIF(submitter_unit.contact_phone, ''),
                        IF(submitter_unit.intercom_extension IS NOT NULL AND submitter_unit.intercom_extension != '', CONCAT('Ext. ', submitter_unit.intercom_extension), NULL)
                    ), '')
                ) AS contact_number,
                submitter_unit.contact_phone AS submitter_unit_contact_phone,
                submitter_unit.intercom_extension AS submitter_unit_intercom,
                t.manual_problem_description,
                t.problem_details, 
                t.severity,
                t.status, 
                t.resolution_summary,
                t.acceptance_status, 
                t.department_review_status,
                t.department_review_reason,
                t.department_reviewed_at,
                submitter.full_name AS submitted_by_name,
                submitter_role.role_name AS submitted_by_role,
                submitter_unit.unit_name AS submitted_by_unit,
                t.created_at, 
                t.updated_at, 
                t.resolved_at,
                a.serial_number, 
                a.model, 
                a.current_condition AS asset_condition,
                at.type_name,
                cp.problem_name,
                assigned_tech.user_id AS assigned_technician_id,
                assigned_tech.full_name AS assigned_technician_name,
                assigned_tech.contact_number AS assigned_technician_contact,
                ta.assignment_id,
                ta.assignment_status,
                ta.assigned_at,
                ta.work_started_at
            FROM TICKET t
            INNER JOIN ASSET a ON a.asset_id = t.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            INNER JOIN APP_ROLE submitter_role ON submitter_role.role_id = submitter.role_id
            INNER JOIN ORG_UNIT submitter_unit ON submitter_unit.org_unit_id = submitter.org_unit_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = (
                SELECT MAX(ta_latest.assignment_id)
                FROM TICKET_ASSIGNMENT ta_latest
                WHERE ta_latest.ticket_id = t.ticket_id
                  AND ta_latest.assignment_status NOT IN ('reassigned', 'cancelled')
            )
            LEFT JOIN APP_USER assigned_tech ON assigned_tech.user_id = ta.technician_id
            WHERE t.deleted_at IS NULL
              AND {$scopeCondition}{$ticketCondition}
            ORDER BY t.created_at DESC, t.ticket_id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        if ($scope !== 'admin') {
            $stmt->bindValue(':scope_id', $scopeId, PDO::PARAM_INT);
        }
        if ($ticketId !== null) {
            $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        }
        if ($searchTerm !== '' && isset($searchColumns[$searchColumn])) {
            $stmt->bindValue(':search_term', '%' . $searchTerm . '%', PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }
        return [
            'tickets' => $rows,
            'has_more' => $hasMore,
            'total_count' => $totalCount,
            'status_counts' => $statusCounts,
        ];
    }
    /**
     * Lock a pending subject ticket and verify it belongs to this department.
     *
     * @return array<string, mixed>|null
     */
    public function getTicketForDepartmentReview(int $ticketId, int $orgUnitId): ?array
    {
        $sql = "
            SELECT t.ticket_id, t.ticket_number, t.submitted_by, t.status, t.department_review_status
            FROM TICKET t
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            INNER JOIN APP_ROLE r ON r.role_id = submitter.role_id
            WHERE t.ticket_id = :ticket_id
              AND t.deleted_at IS NULL
              AND submitter.org_unit_id = :org_unit_id
              AND r.role_name = 'SUBJECT'
              AND t.department_review_status = 'pending'
              AND t.status = 'submitted'
            LIMIT 1
            FOR UPDATE
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    public function updateDepartmentReview(
        int $ticketId,
        int $reviewedBy,
        string $reviewStatus,
        ?string $reason
    ): void {
        $sql = "
            UPDATE TICKET
            SET department_review_status = :review_status,
                department_reviewed_by = :reviewed_by,
                department_reviewed_at = CURRENT_TIMESTAMP,
                department_review_reason = :reason
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':review_status', $reviewStatus, PDO::PARAM_STR);
        $stmt->bindValue(':reviewed_by', $reviewedBy, PDO::PARAM_INT);
        $stmt->bindValue(':reason', $reason, $reason !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Batch fetch attachments for a list of ticket IDs.
     *
     * @param array<int> $ticketIds List of ticket IDs
     * @return array<int, array<int, array{attachment_id: int, file_name: string, mime_type: string}>>
     */
    public function getTicketAttachmentsForTickets(array $ticketIds): array
    {
        if ($ticketIds === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ticketIds as $idx => $id) {
            $key = ':t_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        $sql = "
            SELECT att.attachment_id, att.ticket_id, att.file_name, att.mime_type
            FROM TICKET_ATTACHMENT att
            INNER JOIN TICKET t ON t.ticket_id = att.ticket_id
            WHERE att.ticket_id IN (" . implode(', ', $placeholders) . ")
              AND t.deleted_at IS NULL
            ORDER BY att.attachment_id ASC
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $param => $id) {
            $stmt->bindValue($param, $id, PDO::PARAM_INT);
        }
        $stmt->execute();
        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ticketId = (int) $row['ticket_id'];
            $result[$ticketId][] = [
                'attachment_id' => (int) $row['attachment_id'],
                'file_name' => (string) $row['file_name'],
                'mime_type' => (string) $row['mime_type'],
            ];
        }
        return $result;
    }

    /**
     * Batch fetch audit events for a list of ticket IDs.
     *
     * @param array<int> $ticketIds List of ticket IDs
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getTicketEventsForTickets(array $ticketIds): array
    {
        if ($ticketIds === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ticketIds as $idx => $id) {
            $key = ':t_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        $sql = "
            SELECT 
                ev.ticket_id, 
                ev.event_type, 
                ev.from_status, 
                ev.to_status,
                ev.event_details, 
                ev.reason, 
                ev.occurred_at,
                u.full_name AS actor_name
            FROM TICKET_EVENT ev
            LEFT JOIN APP_USER u ON u.user_id = ev.actor_user_id
            WHERE ev.ticket_id IN (" . implode(', ', $placeholders) . ")
            ORDER BY ev.occurred_at ASC, ev.event_id ASC
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $param => $id) {
            $stmt->bindValue($param, $id, PDO::PARAM_INT);
        }
        $stmt->execute();
        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ticketId = (int) $row['ticket_id'];
            $result[$ticketId][] = [
                'event_type' => (string) $row['event_type'],
                'from_status' => $row['from_status'],
                'to_status' => $row['to_status'],
                'event_details' => $row['event_details'],
                'reason' => $row['reason'],
                'occurred_at' => (string) $row['occurred_at'],
                'actor_name' => $row['actor_name'],
            ];
        }
        return $result;
    }

    /**
     * Retrieve structured inspections with nested follow-up notes for a list of tickets.
     *
     * @param array<int, int> $ticketIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getTicketInspectionsForTickets(array $ticketIds): array
    {
        if ($ticketIds === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach (array_values(array_unique($ticketIds)) as $i => $id) {
            $key = ":tkt_{$i}";
            $placeholders[] = $key;
            $params[$key] = (int) $id;
        }

        $inClause = implode(', ', $placeholders);

        // 1. Fetch inspections
        $sql = "
            SELECT 
                ti.inspection_id,
                ti.ticket_id,
                ti.technician_id,
                u.full_name AS technician_name,
                u.contact_number AS technician_contact,
                ti.inspection_type,
                ti.location_name,
                ti.observed_condition,
                ti.findings,
                ti.comments,
                ti.inspected_at,
                ti.created_at
            FROM TICKET_INSPECTION ti
            LEFT JOIN APP_USER u ON u.user_id = ti.technician_id
            WHERE ti.ticket_id IN ({$inClause})
            ORDER BY ti.inspected_at ASC, ti.inspection_id ASC
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->execute();
        $inspections = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($inspections === []) {
            return [];
        }

        $inspectionIds = array_column($inspections, 'inspection_id');
        $notePlaceholders = [];
        $noteParams = [];
        foreach (array_values(array_unique($inspectionIds)) as $i => $id) {
            $key = ":insp_{$i}";
            $notePlaceholders[] = $key;
            $noteParams[$key] = (int) $id;
        }

        // 2. Fetch inspection notes
        $noteSql = "
            SELECT 
                tin.note_id,
                tin.inspection_id,
                tin.ticket_id,
                tin.author_user_id,
                u.full_name AS author_name,
                r.role_name AS author_role,
                tin.note_text,
                tin.created_at
            FROM TICKET_INSPECTION_NOTE tin
            LEFT JOIN APP_USER u ON u.user_id = tin.author_user_id
            LEFT JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE tin.inspection_id IN (" . implode(', ', $notePlaceholders) . ")
            ORDER BY tin.created_at ASC, tin.note_id ASC
        ";
        $noteStmt = $this->db->prepare($noteSql);
        foreach ($noteParams as $k => $v) {
            $noteStmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $noteStmt->execute();
        $notes = $noteStmt->fetchAll(PDO::FETCH_ASSOC);

        $notesByInsp = [];
        foreach ($notes as $note) {
            $notesByInsp[(int) $note['inspection_id']][] = $note;
        }

        $result = [];
        foreach ($inspections as $insp) {
            $tktId = (int) $insp['ticket_id'];
            $inspId = (int) $insp['inspection_id'];
            $insp['notes'] = $notesByInsp[$inspId] ?? [];
            $result[$tktId][] = $insp;
        }

        return $result;
    }

    /**
     * Retrieve equipment handover records for a list of tickets.
     *
     * @param array<int> $ticketIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getTicketHandoversForTickets(array $ticketIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $ticketIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($cleanIds as $i => $id) {
            $key = ":th_id_{$i}";
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $sql = "
            SELECT 
                eh.handover_id,
                eh.ticket_id,
                eh.handover_type,
                eh.dispatch_status,
                eh.carrier_name,
                eh.carrier_contact,
                eh.expected_recipient_name,
                eh.dispatched_by,
                eh.dispatched_at,
                eh.received_confirmed_by,
                eh.received_confirmed_at,
                eh.receipt_notes,
                eh.handed_over_by_name,
                eh.handed_over_by_employee_no,
                eh.received_by_name,
                eh.received_by_employee_no,
                eh.device_condition,
                eh.recipient_acknowledged,
                eh.acknowledged_at,
                eh.handover_at,
                eh.notes,
                u_rec.full_name AS recorded_by_name,
                u_disp.full_name AS dispatched_by_name,
                u_rcv.full_name AS received_confirmed_by_name
            FROM EQUIPMENT_HANDOVER eh
            LEFT JOIN APP_USER u_rec ON u_rec.user_id = eh.recorded_by
            LEFT JOIN APP_USER u_disp ON u_disp.user_id = eh.dispatched_by
            LEFT JOIN APP_USER u_rcv ON u_rcv.user_id = eh.received_confirmed_by
            WHERE eh.ticket_id IN (" . implode(', ', $placeholders) . ")
            ORDER BY eh.handover_at ASC, eh.handover_id ASC
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows as $row) {
            $tId = (int) $row['ticket_id'];
            $result[$tId][] = $row;
        }

        return $result;
    }

    /**
     * Retrieve remote assistance sessions for a list of tickets.
     *
     * @param array<int> $ticketIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getRemoteSessionsForTickets(array $ticketIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $ticketIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($cleanIds as $i => $id) {
            $key = ":rs_id_{$i}";
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $sql = "
            SELECT
                rs.session_id,
                rs.ticket_id,
                rs.technician_id,
                u.full_name AS technician_name,
                rs.tool_name,
                rs.session_code,
                rs.initiated_at,
                rs.initiated_at AS started_at,
                rs.ended_at,
                rs.duration_minutes,
                rs.outcome,
                rs.outcome AS status,
                rs.session_notes,
                rs.session_notes AS notes,
                rs.created_at
            FROM TICKET_REMOTE_SESSION rs
            LEFT JOIN APP_USER u ON u.user_id = rs.technician_id
            WHERE rs.ticket_id IN (" . implode(', ', $placeholders) . ")
            ORDER BY rs.session_id DESC
        ";

        try {
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, PDO::PARAM_INT);
            }
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $result = [];
            foreach ($rows as $row) {
                $tId = (int) $row['ticket_id'];
                $result[$tId][] = $row;
            }

            return $result;
        } catch (Throwable $e) {
            return [];
        }
    }
    /**
     * Find a ticket by ID and verify submitter or org unit, acquiring a row lock for update.
     *
     * @param int $ticketId Ticket ID
     * @param int $userId Submitter user ID
     * @param bool $forUpdate Whether to lock row with FOR UPDATE
     * @param int $orgUnitId Optional submitter org unit ID for department-wide authority
     * @return array<string, mixed>|null
     */
    public function getTicketByIdAndSubmitter(int $ticketId, int $userId, bool $forUpdate = false, int $orgUnitId = 0): ?array
    {
        if ($orgUnitId > 0) {
            $sql = "
                SELECT t.ticket_id, t.ticket_number, t.asset_id, t.submitted_by, t.severity, t.status, t.resolution_summary
                FROM TICKET t
                LEFT JOIN APP_USER u ON t.submitted_by = u.user_id
                WHERE t.ticket_id = :ticket_id
                  AND (t.submitted_by = :user_id OR u.org_unit_id = :org_unit_id)
                  AND t.deleted_at IS NULL
                LIMIT 1
            ";
        } else {
            $sql = "
                SELECT ticket_id, ticket_number, asset_id, submitted_by, severity, status, resolution_summary
                FROM TICKET
                WHERE ticket_id = :ticket_id AND submitted_by = :user_id
                  AND deleted_at IS NULL
                LIMIT 1
            ";
        }
        if ($forUpdate) {
            $sql .= " FOR UPDATE";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        if ($orgUnitId > 0) {
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    /**
     * Lock a ticket that its submitter may still edit or delete.
     *
     * @return array<string, mixed>|null
     */
    public function getEditableTicket(int $ticketId, int $userId): ?array
    {
        $sql = "
            SELECT t.ticket_id, t.ticket_number, t.asset_id, t.submitted_by,
                   t.common_problem_id, t.manual_problem_description,
                   t.problem_details, t.affected_worker_name,
                   t.affected_worker_employee_no, t.contact_number, t.status,
                   t.department_review_status, t.origin_service_job_id
            FROM TICKET t
            WHERE t.ticket_id = :ticket_id
              AND t.deleted_at IS NULL
              AND t.submitted_by = :user_id
              AND t.status = 'submitted'
              AND t.department_review_status IN ('pending', 'not_required')
              AND t.origin_service_job_id IS NULL
              AND NOT EXISTS (
                  SELECT 1 FROM TICKET_ASSIGNMENT ta WHERE ta.ticket_id = t.ticket_id
              )
              AND NOT EXISTS (
                  SELECT 1 FROM EQUIPMENT_HANDOVER eh WHERE eh.ticket_id = t.ticket_id
              )
              AND NOT EXISTS (
                  SELECT 1 FROM REPAIR_DEPENDENCY rd WHERE rd.ticket_id = t.ticket_id
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM ASSET_CONDITION_HISTORY ach
                  WHERE ach.ticket_id = t.ticket_id
                    AND ach.verification_method <> 'ticket_submission'
              )
            LIMIT 1
            FOR UPDATE
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    /**
     * Update editable ticket details without changing its workflow state.
     *
     * @param array<string, mixed> $data
     */
    public function updateTicketDetails(int $ticketId, array $data): void
    {
        $sql = "
            UPDATE TICKET
            SET asset_id = :asset_id,
                common_problem_id = :common_problem_id,
                manual_problem_description = :manual_problem_description,
                problem_details = :problem_details,
                affected_worker_name = :affected_worker_name,
                affected_worker_employee_no = :affected_worker_employee_no,
                contact_number = :contact_number
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_id', $data['asset_id'], PDO::PARAM_INT);
        $stmt->bindValue(
            ':common_problem_id',
            $data['common_problem_id'],
            $data['common_problem_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL
        );
        $stmt->bindValue(
            ':manual_problem_description',
            $data['manual_problem_description'],
            $data['manual_problem_description'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL
        );
        $stmt->bindValue(':problem_details', $data['problem_details'], PDO::PARAM_STR);
        $stmt->bindValue(':affected_worker_name', $data['affected_worker_name'] ?? null, !empty($data['affected_worker_name']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(
            ':affected_worker_employee_no',
            $data['affected_worker_employee_no'],
            $data['affected_worker_employee_no'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL
        );
        $stmt->bindValue(
            ':contact_number',
            $data['contact_number'] ?? null,
            !empty($data['contact_number']) ? PDO::PARAM_STR : PDO::PARAM_NULL
        );
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Hide an eligible ticket from operational views while retaining its history.
     */
    public function softDeleteUnprocessedTicket(int $ticketId, int $userId): void
    {
        $notificationStmt = $this->db->prepare('DELETE FROM NOTIFICATION WHERE ticket_id = :ticket_id');
        $notificationStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $notificationStmt->execute();

        $stmt = $this->db->prepare("
            UPDATE TICKET
            SET deleted_at = CURRENT_TIMESTAMP,
                deleted_by = :deleted_by
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
              AND status = 'submitted'
              AND department_review_status IN ('pending', 'not_required')
              AND origin_service_job_id IS NULL
              AND NOT EXISTS (
                  SELECT 1 FROM TICKET_ASSIGNMENT ta WHERE ta.ticket_id = TICKET.ticket_id
              )
              AND NOT EXISTS (
                  SELECT 1 FROM EQUIPMENT_HANDOVER eh WHERE eh.ticket_id = TICKET.ticket_id
              )
              AND NOT EXISTS (
                  SELECT 1 FROM REPAIR_DEPENDENCY rd WHERE rd.ticket_id = TICKET.ticket_id
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM ASSET_CONDITION_HISTORY ach
                  WHERE ach.ticket_id = TICKET.ticket_id
                    AND ach.verification_method <> 'ticket_submission'
              )
        ");
        $stmt->bindValue(':deleted_by', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('Ticket is no longer available for hiding.');
        }
    }
    /**
     * Find a ticket by ID, optionally acquiring a row lock for update.
     *
     * @param int $ticketId Ticket ID
     * @param bool $forUpdate Whether to lock row with FOR UPDATE
     * @return array<string, mixed>|null
     */
    public function findTicketById(int $ticketId, bool $forUpdate = false): ?array
    {
        $sql = "
            SELECT ticket_id, ticket_number, asset_id, submitted_by, severity, status, resolution_summary
            FROM TICKET
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
              AND department_review_status IN ('not_required', 'accepted')
            LIMIT 1
        ";
        if ($forUpdate) {
            $sql .= " FOR UPDATE";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    /**
     * Get the technician assigned to a ticket.
     *
     * @param int $ticketId Ticket ID
     * @return int|null
     */
    public function getTechnicianForTicket(int $ticketId): ?int
    {
        $sql = "
            SELECT technician_id
            FROM TICKET_ASSIGNMENT
            WHERE ticket_id = :ticket_id
              AND assignment_status NOT IN ('reassigned', 'cancelled')
            ORDER BY assigned_at DESC, assignment_id DESC
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : null;
    }
    /**
     * Get the latest verified condition recorded by technician for this ticket.
     *
     * @param int $ticketId Ticket ID
     * @param int $assetId Asset ID
     * @return array<string, mixed>|null
     */
    public function getLatestVerifiedCondition(int $ticketId, int $assetId): ?array
    {
        $sql = "
            SELECT condition_value, observations
            FROM ASSET_CONDITION_HISTORY
            WHERE ticket_id = :ticket_id
              AND asset_id = :asset_id
            ORDER BY verified_at DESC, condition_history_id DESC
            LIMIT 1
            FOR UPDATE
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    /**
     * Update asset current condition.
     *
     * @param int $assetId Asset ID
     * @param string $condition Condition enum
     * @return void
     */
    public function updateAssetCondition(int $assetId, string $condition): void
    {
        $sql = "UPDATE ASSET SET current_condition = :condition WHERE asset_id = :asset_id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':condition', $condition, PDO::PARAM_STR);
        $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Record a verified asset condition history entry.
     *
     * @param int $assetId Asset ID
     * @param int $verifiedBy User ID
     * @param int $ticketId Ticket ID
     * @param string $conditionValue Condition enum
     * @param string $verificationMethod Method description
     * @param string $observations Observations
     * @return int Inserted condition history ID
     */
    public function addConditionHistory(
        int $assetId,
        int $verifiedBy,
        int $ticketId,
        string $conditionValue,
        string $verificationMethod,
        string $observations
    ): int {
        $sql = "
            INSERT INTO ASSET_CONDITION_HISTORY (
                asset_id, 
                verified_by, 
                ticket_id, 
                condition_value,
                verification_method, 
                observations
            ) VALUES (
                :asset_id, 
                :verified_by, 
                :ticket_id, 
                :condition_value,
                :verification_method, 
                :observations
            )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        $stmt->bindValue(':verified_by', $verifiedBy, PDO::PARAM_INT);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':condition_value', $conditionValue, PDO::PARAM_STR);
        $stmt->bindValue(':verification_method', $verificationMethod, PDO::PARAM_STR);
        $stmt->bindValue(':observations', $observations, PDO::PARAM_STR);
        $stmt->execute();
        return (int) $this->db->lastInsertId();
    }
    /**
     * Accept ticket resolution and close ticket.
     *
     * @param int $ticketId Ticket ID
     * @return void
     */
    public function closeResolvedTicket(int $ticketId): void
    {
        $sql = "
            UPDATE TICKET
            SET status = 'closed',
                acceptance_status = 'accepted',
                closed_at = CURRENT_TIMESTAMP
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Reopen resolved ticket and preserve historical assignment records.
     *
     * @param int $ticketId Ticket ID
     * @return void
     */
    public function reopenResolvedTicket(int $ticketId): void
    {
        $sql = "
            UPDATE TICKET
            SET status = 'reopened',
                acceptance_status = 'rejected',
                resolved_at = NULL,
                closed_at = NULL,
                updated_at = NOW()
            WHERE ticket_id = :ticket_id
              AND deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();

        // Retrieve latest assignment to preserve technician assignment into a new assignment session
        $findSql = "
            SELECT technician_id, assigned_by
            FROM TICKET_ASSIGNMENT
            WHERE ticket_id = :ticket_id
            ORDER BY assignment_id DESC
            LIMIT 1
        ";
        $findStmt = $this->db->prepare($findSql);
        $findStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $findStmt->execute();
        $latest = $findStmt->fetch(PDO::FETCH_ASSOC);

        if ($latest) {
            // Create a fresh assignment cycle without mutating prior completed timestamps
            $newAssignSql = "
                INSERT INTO TICKET_ASSIGNMENT (ticket_id, technician_id, assigned_by, assignment_status, assigned_at)
                VALUES (:ticket_id, :technician_id, :assigned_by, 'assigned', NOW())
            ";
            $assignStmt = $this->db->prepare($newAssignSql);
            $assignStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $assignStmt->bindValue(':technician_id', (int) $latest['technician_id'], PDO::PARAM_INT);
            $assignStmt->bindValue(':assigned_by', (int) $latest['assigned_by'], PDO::PARAM_INT);
            $assignStmt->execute();
        }
    }
    /**
     * Create notifications for all active operational administrators.
     *
     * Administrator accounts are centrally responsible for ticket triage,
     * regardless of the ticket asset's organizational unit.
     */
    public function notifyAdmins(int $ticketId, int $orgUnitId, string $message): void
    {
        $sql = "
            INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
            SELECT u.user_id, :ticket_id, 'ticket_update', :message
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE r.role_name = 'ADMIN'
              AND u.account_status = 'active'
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':message', $message, PDO::PARAM_STR);
        $stmt->execute();
    }
    /**
     * Notify all active administrators when a subject ticket is approved.
     */
    public function notifyAllAdmins(int $ticketId, string $message): void
    {
        $sql = "
            INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
            SELECT u.user_id, :ticket_id, 'ticket_update', :message
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE r.role_name = 'ADMIN' AND u.account_status = 'active'
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':message', $message, PDO::PARAM_STR);
        $stmt->execute();
    }
    /**
     * Notify active AO/BO accounts in the subject ticket's department.
     */
    public function notifyDepartmentOfficers(int $ticketId, int $orgUnitId, string $message): void
    {
        $sql = "
            INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
            SELECT u.user_id, :ticket_id, 'ticket_update', :message
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE r.role_name = 'SYSTEM_USER'
              AND u.account_status = 'active'
              AND u.org_unit_id = :org_unit_id
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->bindValue(':message', $message, PDO::PARAM_STR);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Notify active AO/BO accounts in the submitter's unit and an active subject submitter.
     */
    public function notifyAssignmentRecipients(
        int $ticketId,
        string $ticketNumber,
        string $technicianName,
        ?string $technicianMobile
    ): void
    {
        $mobile = trim((string) $technicianMobile);
        if ($mobile === '') {
            $mobile = 'not recorded';
        }
        $message = "Technician assigned to ticket {$ticketNumber}: {$technicianName} (mobile: {$mobile}).";
        $sql = "
            INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
            SELECT recipient.user_id, ticket.ticket_id, 'ticket_update', :message
            FROM TICKET ticket
            INNER JOIN APP_USER submitter ON submitter.user_id = ticket.submitted_by
            INNER JOIN APP_ROLE submitter_role ON submitter_role.role_id = submitter.role_id
            INNER JOIN APP_USER recipient ON recipient.account_status = 'active'
            INNER JOIN APP_ROLE recipient_role ON recipient_role.role_id = recipient.role_id
            WHERE ticket.ticket_id = :ticket_id
              AND (
                  (
                      recipient_role.role_name = 'SYSTEM_USER'
                      AND recipient.org_unit_id = submitter.org_unit_id
                  )
                  OR (
                      submitter_role.role_name = 'SUBJECT'
                      AND recipient.user_id = submitter.user_id
                  )
              )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':message', $message, PDO::PARAM_STR);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
    }
    /**
     * Create notifications for specific user IDs.
     *
     * @param int $ticketId Ticket ID
     * @param array<int> $userIds Array of user IDs
     * @param string $message Notification message
     * @return void
     */
    public function notifyUsers(int $ticketId, array $userIds, string $message): void
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($cleanIds === []) {
            return;
        }
        $sql = "
            INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
            VALUES (:user_id, :ticket_id, 'ticket_update', :message)
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($cleanIds as $userId) {
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $stmt->bindValue(':message', $message, PDO::PARAM_STR);
            $stmt->execute();
        }
    }
    /**
     * Retrieve attachment record verifying ownership by ticket submitter.
     *
     * @param int $attachmentId Attachment ID
     * @param int $userId Submitter user ID
     * @return array<string, mixed>|null
     */
    public function getAttachmentByIdAndSubmitter(int $attachmentId, int $userId): ?array
    {
        $sql = "
            SELECT 
                att.file_name, 
                att.storage_path, 
                att.mime_type
            FROM TICKET_ATTACHMENT att
            INNER JOIN TICKET t ON t.ticket_id = att.ticket_id
            WHERE att.attachment_id = :attachment_id
              AND t.submitted_by = :submitted_by
              AND t.deleted_at IS NULL
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':attachment_id', $attachmentId, PDO::PARAM_INT);
        $stmt->bindValue(':submitted_by', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
    /**
     * Retrieve an attachment only when the requester is allowed to see its ticket.
     *
     * @return array<string, mixed>|null
     */
    public function getAttachmentForUser(
        int $attachmentId,
        int $userId,
        int $orgUnitId,
        string $roleName
    ): ?array {
        $sql = "
            SELECT att.file_name, att.storage_path, att.mime_type
            FROM TICKET_ATTACHMENT att
            INNER JOIN TICKET t ON t.ticket_id = att.ticket_id
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            WHERE att.attachment_id = :attachment_id
              AND (
                    (:role_submitter = 'SUBJECT' AND t.submitted_by = :submitter_id)
                 OR (:role_department = 'SYSTEM_USER' AND submitter.org_unit_id = :org_unit_id)
                 OR (:role_admin IN ('ADMIN', 'SUPER_ADMIN') AND t.department_review_status IN ('not_required', 'accepted'))
                 OR (:role_technician = 'TECHNICIAN' AND EXISTS (
                     SELECT 1 FROM TICKET_ASSIGNMENT ta 
                     WHERE ta.ticket_id = t.ticket_id 
                       AND ta.technician_id = :technician_id
                       AND ta.assignment_status NOT IN ('cancelled')
                 ))
              )
              AND t.deleted_at IS NULL
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':attachment_id', $attachmentId, PDO::PARAM_INT);
        $stmt->bindValue(':role_submitter', $roleName, PDO::PARAM_STR);
        $stmt->bindValue(':submitter_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':role_department', $roleName, PDO::PARAM_STR);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':role_admin', $roleName, PDO::PARAM_STR);
        $stmt->bindValue(':role_technician', $roleName, PDO::PARAM_STR);
        $stmt->bindValue(':technician_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Record device dispatch by AO/BO or station staff to the workshop.
     * Transitions ticket to 'device_in_transit' and notifies assigned technician.
     *
     * @param int $ticketId
     * @param int $userId
     * @param array<string, mixed> $data
     * @return int Handover ID
     */
    public function dispatchDevice(int $ticketId, int $userId, array $data): int
    {
        $carrierName = trim((string) ($data['carrier_name'] ?? ''));
        if ($carrierName === '') {
            throw new \InvalidArgumentException('Carrier name (person transporting the device) is required.');
        }

        $carrierContact = trim((string) ($data['carrier_contact'] ?? ''));
        $handedByName = trim((string) ($data['handed_over_by_name'] ?? ''));
        if ($handedByName === '') {
            $uSql = "SELECT full_name, employee_number FROM APP_USER WHERE user_id = :uid";
            $uStmt = $this->db->prepare($uSql);
            $uStmt->execute([':uid' => $userId]);
            $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            $handedByName = $uRow['full_name'] ?? 'Staff Officer';
            $handedByEmp = $uRow['employee_number'] ?? null;
        } else {
            $handedByEmp = isset($data['handed_over_by_employee_no']) && trim((string) $data['handed_over_by_employee_no']) !== ''
                ? trim((string) $data['handed_over_by_employee_no']) : null;
        }

        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

        $tSql = "
            SELECT t.ticket_id, t.ticket_number, t.status AS ticket_status, t.submitted_by,
                   ta.technician_id
            FROM TICKET t
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.ticket_id = t.ticket_id AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
            WHERE t.ticket_id = :ticket_id AND t.deleted_at IS NULL
            ORDER BY ta.assignment_id DESC LIMIT 1
        ";
        $tStmt = $this->db->prepare($tSql);
        $tStmt->execute([':ticket_id' => $ticketId]);
        $ticket = $tStmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            throw new \InvalidArgumentException('Ticket not found.');
        }

        $fromStatus = (string) $ticket['ticket_status'];
        $ticketNumber = (string) $ticket['ticket_number'];
        $technicianId = !empty($ticket['technician_id']) ? (int) $ticket['technician_id'] : null;

        $this->db->beginTransaction();
        try {
            // Find existing pending inward handover
            $hSql = "
                SELECT handover_id, notes
                FROM EQUIPMENT_HANDOVER
                WHERE ticket_id = :ticket_id AND handover_type = 'inward' AND dispatch_status = 'pending_dispatch'
                ORDER BY handover_id DESC LIMIT 1
            ";
            $hStmt = $this->db->prepare($hSql);
            $hStmt->execute([':ticket_id' => $ticketId]);
            $hRow = $hStmt->fetch(PDO::FETCH_ASSOC);

            if ($hRow) {
                $combinedNotes = $hRow['notes'];
                if ($notes !== null) {
                    $combinedNotes = ($combinedNotes ? $combinedNotes . "\n" : "") . "Dispatch note: " . $notes;
                }
                $upSql = "
                    UPDATE EQUIPMENT_HANDOVER
                    SET dispatch_status = 'dispatched',
                        carrier_name = :c_name,
                        carrier_contact = :c_phone,
                        handed_over_by_name = :h_name,
                        handed_over_by_employee_no = :h_emp,
                        dispatched_by = :uid,
                        dispatched_at = NOW(),
                        notes = :notes
                    WHERE handover_id = :hid
                ";
                $this->db->prepare($upSql)->execute([
                    ':c_name' => $carrierName,
                    ':c_phone' => $carrierContact,
                    ':h_name' => $handedByName,
                    ':h_emp' => $handedByEmp,
                    ':uid' => $userId,
                    ':notes' => $combinedNotes,
                    ':hid' => (int) $hRow['handover_id'],
                ]);
                $handoverId = (int) $hRow['handover_id'];
            } else {
                $insSql = "
                    INSERT INTO EQUIPMENT_HANDOVER (
                        ticket_id, recorded_by, handover_type, dispatch_status,
                        carrier_name, carrier_contact, handed_over_by_name, handed_over_by_employee_no,
                        dispatched_by, dispatched_at, device_condition, notes, handover_at
                    ) VALUES (
                        :ticket_id, :recorded_by, 'inward', 'dispatched',
                        :c_name, :c_phone, :h_name, :h_emp,
                        :uid, NOW(), 'Dispatched for workshop repair', :notes, NOW()
                    )
                ";
                $this->db->prepare($insSql)->execute([
                    ':ticket_id' => $ticketId,
                    ':recorded_by' => $userId,
                    ':c_name' => $carrierName,
                    ':c_phone' => $carrierContact,
                    ':h_name' => $handedByName,
                    ':h_emp' => $handedByEmp,
                    ':uid' => $userId,
                    ':notes' => $notes,
                ]);
                $handoverId = (int) $this->db->lastInsertId();
            }

            // Update ticket status to device_in_transit
            $upTkt = "UPDATE TICKET SET status = 'device_in_transit', updated_at = NOW() WHERE ticket_id = :ticket_id";
            $this->db->prepare($upTkt)->execute([':ticket_id' => $ticketId]);

            // Record TICKET_EVENT
            $evDetails = "Device dispatched to ICT workshop via carrier {$carrierName}" . ($carrierContact ? " (Phone: {$carrierContact})" : "") . " by {$handedByName}.";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'device_dispatched', :from_status, 'device_in_transit', :details, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $userId,
                ':from_status' => $fromStatus,
                ':details' => $evDetails,
            ]);

            // Notify assigned technician if assigned
            if ($technicianId !== null && $technicianId > 0) {
                $notifMsg = "Equipment for ticket #{$ticketNumber} has been dispatched by {$handedByName}. Carrier: {$carrierName}" . ($carrierContact ? " ({$carrierContact})." : ".");
                $notifSql = "
                    INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                    VALUES (:tid, :ticket_id, 'ticket_update', :message, NOW())
                ";
                $this->db->prepare($notifSql)->execute([
                    ':tid' => $technicianId,
                    ':ticket_id' => $ticketId,
                    ':message' => $notifMsg,
                ]);
            }

            // Notify active administrators of incoming dispatched device
            $adminNotifMsg = "Equipment for ticket #{$ticketNumber} has been dispatched to Central Workshop by {$handedByName}. Carrier: {$carrierName}" . ($carrierContact ? " ({$carrierContact})." : ".");
            $adminNotifSql = "
                INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                SELECT u.user_id, :ticket_id, 'ticket_update', :message, NOW()
                FROM APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                WHERE r.role_name = 'ADMIN'
                  AND u.account_status = 'active'
            ";
            $this->db->prepare($adminNotifSql)->execute([
                ':ticket_id' => $ticketId,
                ':message' => $adminNotifMsg,
            ]);

            $this->db->commit();
            return $handoverId;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Confirm device collection and close the ticket, or reopen it if the defect remains.
     *
     * @param int $ticketId
     * @param int $userId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function confirmCollected(
        int $ticketId,
        int $userId,
        array $data,
        ?string $roleName = null,
        ?int $orgUnitId = null
    ): bool
    {
        $isWorking = $data['is_working'] ?? null;
        if (!is_bool($isWorking)) {
            throw new \InvalidArgumentException('Select the device operational status.');
        }

        $collectorName = trim((string) ($data['collector_name'] ?? ''));
        $collectorEmployeeNo = trim((string) ($data['collector_employee_no'] ?? ''));
        if ($collectorName === '') {
            $uStmt = $this->db->prepare('SELECT full_name, employee_number FROM APP_USER WHERE user_id = :uid');
            $uStmt->execute([':uid' => $userId]);
            $user = $uStmt->fetch(PDO::FETCH_ASSOC);
            $collectorName = (string) ($user['full_name'] ?? 'Department Officer');
            if ($collectorEmployeeNo === '') {
                $collectorEmployeeNo = (string) ($user['employee_number'] ?? '');
            }
        }
        $collectorEmployeeNo = $collectorEmployeeNo !== '' ? $collectorEmployeeNo : null;
        $notes = trim((string) ($data['notes'] ?? ''));
        if (!$isWorking && $notes === '') {
            throw new \InvalidArgumentException('Explain the remaining defect before reopening the ticket.');
        }
        if ($notes === '') {
            $notes = 'Device collected from workshop and confirmed operational.';
        }

        $this->db->beginTransaction();
        try {
            $tSql = "
                SELECT t.ticket_id, t.ticket_number, t.asset_id, t.submitted_by,
                       submitter.org_unit_id AS submitter_org_unit_id,
                       t.status AS ticket_status,
                       ta.technician_id, ta.assignment_id, ta.assigned_by,
                       technician.account_status AS technician_status
                FROM TICKET t
                LEFT JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
                LEFT JOIN ASSET a ON a.asset_id = t.asset_id
                LEFT JOIN TICKET_ASSIGNMENT ta
                  ON ta.ticket_id = t.ticket_id
                 AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
                LEFT JOIN APP_USER technician ON technician.user_id = ta.technician_id
                WHERE t.ticket_id = :ticket_id AND t.deleted_at IS NULL
                ORDER BY ta.assignment_id DESC
                LIMIT 1
                FOR UPDATE
            ";
            $tStmt = $this->db->prepare($tSql);
            $tStmt->execute([':ticket_id' => $ticketId]);
            $ticket = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (!$ticket) {
                throw new \InvalidArgumentException('Ticket not found.');
            }
            if (
                ($roleName === 'SUBJECT' && (int) $ticket['submitted_by'] !== $userId)
                || (
                    $roleName === 'SYSTEM_USER'
                    && (int) ($ticket['submitter_org_unit_id'] ?? 0) !== (int) $orgUnitId
                    && (int) $ticket['submitted_by'] !== $userId
                )
            ) {
                throw new \InvalidArgumentException('Ticket not found or you do not have permission to verify its collection.');
            }

            $fromStatus = (string) $ticket['ticket_status'];
            if ($fromStatus !== 'ready_to_collect') {
                throw new \InvalidArgumentException('Only tickets with status Ready to Collect can be confirmed as collected.');
            }

            $ticketNumber = (string) $ticket['ticket_number'];
            $assetId = (int) ($ticket['asset_id'] ?? 0);
            $technicianId = !empty($ticket['technician_id']) ? (int) $ticket['technician_id'] : null;
            $deviceCondition = $isWorking ? 'working' : 'faulty';

            $hSql = "
                INSERT INTO EQUIPMENT_HANDOVER (
                    ticket_id, recorded_by, handover_type, dispatch_status,
                    handed_over_by_name, received_by_name, received_by_employee_no,
                    received_confirmed_by, received_confirmed_at, recipient_acknowledged,
                    acknowledged_at, device_condition, notes, handover_at
                ) VALUES (
                    :ticket_id, :recorded_by, 'outward', 'received',
                    'SLR Central ICT Workshop', :rec_name, :rec_emp,
                    :uid, NOW(), 1,
                    NOW(), :device_condition, :notes, NOW()
                )
            ";
            $this->db->prepare($hSql)->execute([
                ':ticket_id' => $ticketId,
                ':recorded_by' => $userId,
                ':rec_name' => $collectorName,
                ':rec_emp' => $collectorEmployeeNo,
                ':uid' => $userId,
                ':device_condition' => $deviceCondition,
                ':notes' => $notes,
            ]);

            if (!empty($ticket['assignment_id'])) {
                $this->db->prepare("
                    UPDATE TICKET_ASSIGNMENT
                    SET assignment_status = 'completed',
                        work_ended_at = COALESCE(work_ended_at, NOW()),
                        ended_at = COALESCE(ended_at, NOW())
                    WHERE assignment_id = :assignment_id
                      AND assignment_status IN ('assigned', 'acknowledged', 'working')
                ")->execute([':assignment_id' => (int) $ticket['assignment_id']]);
            }

            if ($assetId > 0) {
                $condition = $isWorking ? 'working' : 'faulty';
                $lifecycle = $isWorking ? 'in_service' : 'under_repair';
                $this->db->prepare("
                    UPDATE ASSET
                    SET current_condition = :condition,
                        lifecycle_status = :lifecycle,
                        updated_at = NOW()
                    WHERE asset_id = :asset_id
                ")->execute([
                    ':condition' => $condition,
                    ':lifecycle' => $lifecycle,
                    ':asset_id' => $assetId,
                ]);
                $this->addConditionHistory(
                    $assetId,
                    $userId,
                    $ticketId,
                    $condition,
                    'Department collection verification',
                    $notes
                );
            }

            if ($isWorking) {
                $this->db->prepare("
                    UPDATE TICKET
                    SET status = 'closed',
                        acceptance_status = 'accepted',
                        resolved_at = COALESCE(resolved_at, NOW()),
                        closed_at = NOW(),
                        updated_at = NOW()
                    WHERE ticket_id = :ticket_id
                ")->execute([':ticket_id' => $ticketId]);

                $this->addTicketEvent(
                    $ticketId,
                    $userId,
                    'device_collected',
                    $fromStatus,
                    'closed',
                    "Device collected by {$collectorName}, confirmed operational, and ticket closed."
                );

                $notifyUsers = [(int) $ticket['submitted_by']];
                if ($technicianId !== null) {
                    $notifyUsers[] = $technicianId;
                }
                $this->notifyUsers(
                    $ticketId,
                    $notifyUsers,
                    "Device for ticket #{$ticketNumber} was collected, confirmed working, and the ticket was closed."
                );
            } else {
                $this->db->prepare("
                    UPDATE TICKET
                    SET status = 'reopened',
                        acceptance_status = 'rejected',
                        resolved_at = NULL,
                        closed_at = NULL,
                        updated_at = NOW()
                    WHERE ticket_id = :ticket_id
                ")->execute([':ticket_id' => $ticketId]);

                $this->addTicketEvent(
                    $ticketId,
                    $userId,
                    'ticket_reopened',
                    $fromStatus,
                    'reopened',
                    'Device was collected, but the reported defect remains. Ticket reopened for further repair.',
                    $notes
                );

                $assignedToActiveTechnician = false;
                if ($technicianId !== null && ($ticket['technician_status'] ?? '') === 'active') {
                    $assignmentBy = (int) ($ticket['assigned_by'] ?? 0);
                    if ($assignmentBy > 0) {
                        $this->db->prepare("
                            INSERT INTO TICKET_ASSIGNMENT (
                                ticket_id, technician_id, assigned_by, assignment_status, assigned_at
                            ) VALUES (
                                :ticket_id, :technician_id, :assigned_by, 'assigned', NOW()
                            )
                        ")->execute([
                            ':ticket_id' => $ticketId,
                            ':technician_id' => $technicianId,
                            ':assigned_by' => $assignmentBy,
                        ]);
                        $assignedToActiveTechnician = true;
                    }
                }

                $notifyUsers = [(int) $ticket['submitted_by']];
                if ($assignedToActiveTechnician && $technicianId !== null) {
                    $notifyUsers[] = $technicianId;
                }
                $this->notifyUsers(
                    $ticketId,
                    $notifyUsers,
                    "Ticket #{$ticketNumber} was reopened after collection verification. Reason: {$notes}"
                );
                $this->notifyAdmins(
                    $ticketId,
                    (int) ($ticket['submitter_org_unit_id'] ?? 0),
                    "Ticket #{$ticketNumber} was reopened after collection verification. Remaining defect: {$notes}"
                );
            }

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Retrieve complete handover docket data for printable letter/gate pass.
     *
     * @param int $ticketId
     * @param int $userId
     * @return array<string, mixed>
     */
    public function getHandoverDocket(int $ticketId, int $userId): array
    {
        $sql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status AS ticket_status,
                t.severity,
                t.problem_details,
                t.manual_problem_description,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                COALESCE(
                    NULLIF(t.contact_number, ''),
                    NULLIF(CONCAT_WS(' / ',
                        NULLIF(submitter_unit.contact_phone, ''),
                        IF(submitter_unit.intercom_extension IS NOT NULL AND submitter_unit.intercom_extension != '', CONCAT('Ext. ', submitter_unit.intercom_extension), NULL)
                    ), '')
                ) AS contact_number,
                t.created_at,
                t.submitted_by,
                cp.problem_name,
                a.asset_id,
                a.serial_number,
                a.model AS asset_model,
                at.type_name AS asset_type_name,
                a.current_condition AS asset_condition,
                submitter.full_name AS submitter_name,
                submitter.org_unit_id AS submitter_org_unit_id,
                submitter_unit.unit_name AS department_name,
                parent_unit.unit_name AS sub_department_name,
                ta.technician_id AS assigned_technician_id,
                tech.full_name AS assigned_technician_name,
                tech.contact_number AS assigned_technician_phone
            FROM TICKET t
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            LEFT JOIN ORG_UNIT submitter_unit ON submitter_unit.org_unit_id = submitter.org_unit_id
            LEFT JOIN ORG_UNIT parent_unit ON parent_unit.org_unit_id = submitter_unit.parent_org_unit_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.ticket_id = t.ticket_id AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
            LEFT JOIN APP_USER tech ON tech.user_id = ta.technician_id
            WHERE t.ticket_id = :ticket_id AND t.deleted_at IS NULL
            ORDER BY ta.assignment_id DESC LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':ticket_id' => $ticketId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            throw new \InvalidArgumentException('Ticket not found.');
        }

        // Get latest inward handover record
        $hSql = "
            SELECT 
                eh.handover_id,
                eh.dispatch_status,
                eh.carrier_name,
                eh.carrier_contact,
                eh.expected_recipient_name,
                eh.handed_over_by_name,
                eh.handed_over_by_employee_no,
                eh.dispatched_at,
                eh.device_condition,
                eh.notes,
                eh.received_by_name,
                eh.received_confirmed_at,
                eh.receipt_notes,
                u_disp.full_name AS dispatched_by_user_name
            FROM EQUIPMENT_HANDOVER eh
            LEFT JOIN APP_USER u_disp ON u_disp.user_id = eh.dispatched_by
            WHERE eh.ticket_id = :ticket_id AND eh.handover_type = 'inward'
            ORDER BY eh.handover_id DESC LIMIT 1
        ";
        $hStmt = $this->db->prepare($hSql);
        $hStmt->execute([':ticket_id' => $ticketId]);
        $handover = $hStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        // User info who requested docket & access authorization check
        $uSql = "
            SELECT u.user_id, u.full_name, u.employee_number, u.org_unit_id, r.role_name
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE u.user_id = :uid
        ";
        $uStmt = $this->db->prepare($uSql);
        $uStmt->execute([':uid' => $userId]);
        $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$uRow) {
            throw new \InvalidArgumentException('User not found.');
        }

        $userRole = (string) ($uRow['role_name'] ?? '');
        $isGlobalStaff = in_array($userRole, ['ADMIN', 'SUPER_ADMIN'], true);
        $isAssignedTech = !empty($ticket['assigned_technician_id']) && (int) $ticket['assigned_technician_id'] === $userId;
        $isSubmitter = !empty($ticket['submitted_by']) && (int) $ticket['submitted_by'] === $userId;
        $isSameDept = !empty($ticket['submitter_org_unit_id']) && (int) $ticket['submitter_org_unit_id'] === (int) $uRow['org_unit_id'];

        if (!$isGlobalStaff && !$isAssignedTech && !$isSubmitter && !$isSameDept) {
            $hierarchySql = "
                SELECT 1 FROM ORG_UNIT 
                WHERE (org_unit_id = :user_unit AND parent_org_unit_id = :ticket_unit)
                   OR (org_unit_id = :ticket_unit2 AND parent_org_unit_id = :user_unit2)
                LIMIT 1
            ";
            $hStmt = $this->db->prepare($hierarchySql);
            $hStmt->execute([
                ':user_unit' => (int) $uRow['org_unit_id'],
                ':ticket_unit' => (int) ($ticket['submitter_org_unit_id'] ?? 0),
                ':ticket_unit2' => (int) ($ticket['submitter_org_unit_id'] ?? 0),
                ':user_unit2' => (int) $uRow['org_unit_id'],
            ]);
            if (!$hStmt->fetch()) {
                throw new \InvalidArgumentException('Access denied to handover docket for this ticket.');
            }
        }

        return [
            'ticket' => $ticket,
            'handover' => $handover,
            'printed_by' => $uRow['full_name'] ?? 'SLR Staff',
            'printed_at' => date('Y-m-d H:i:s'),
        ];
    }
}
