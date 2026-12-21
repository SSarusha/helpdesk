<?php

declare(strict_types=1);

namespace App\Domains\Tickets;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Repository handling technician ticket workflows:
 * Assigned ticket retrieval, acknowledgement, work sessions, handovers, repair dependencies,
 * reassignments, condition verification, and resolution.
 */
class TechnicianTicketRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retrieve tickets assigned to a specific technician with optional status and search filtering.
     *
     * @param int $technicianId
     * @param string|null $statusFilter 'all', 'assigned', 'acknowledged', 'working', 'completed', 'reopened'
     * @param string|null $search
     * @return array<int, array<string, mixed>>
     */
    public function getTicketsForTechnician(int $technicianId, ?string $statusFilter = null, ?string $search = null): array
    {
        $where = [
            't.deleted_at IS NULL',
            'ta.technician_id = :tid',
            "ta.assignment_status NOT IN ('cancelled', 'reassigned')",
            "ta.assignment_id = (
                SELECT MAX(ta_sub.assignment_id)
                FROM TICKET_ASSIGNMENT ta_sub
                WHERE ta_sub.ticket_id = ta.ticket_id
                  AND ta_sub.technician_id = ta.technician_id
            )"
        ];
        $params = [':tid' => $technicianId];

        if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
            if ($statusFilter === 'assigned') {
                $where[] = "ta.assignment_status = 'assigned'";
            } elseif ($statusFilter === 'acknowledged') {
                $where[] = "ta.assignment_status = 'acknowledged'";
            } elseif ($statusFilter === 'working') {
                $where[] = "ta.assignment_status = 'working'";
            } elseif ($statusFilter === 'completed') {
                $where[] = "(t.status IN ('resolved', 'closed') OR (ta.assignment_status = 'completed' AND t.status NOT IN ('ready_to_collect', 'device_received', 'device_in_transit', 'reopened')))";
            } elseif ($statusFilter === 'reopened') {
                $where[] = "t.status = 'reopened'";
            } elseif ($statusFilter === 'in_transit') {
                $where[] = "t.status = 'device_in_transit'";
            } elseif ($statusFilter === 'active') {
                $where[] = "(ta.assignment_status IN ('assigned', 'acknowledged', 'working') OR t.status IN ('reopened', 'device_in_transit', 'device_received', 'ready_to_collect'))";
            }
        }

        if ($search !== null && trim($search) !== '') {
            $where[] = "(
                t.ticket_number LIKE :search_ticket
                OR a.serial_number LIKE :search_asset
                OR t.problem_details LIKE :search_problem
                OR t.affected_worker_name LIKE :search_worker
            )";
            $searchTerm = '%' . trim($search) . '%';
            $params[':search_ticket'] = $searchTerm;
            $params[':search_asset'] = $searchTerm;
            $params[':search_problem'] = $searchTerm;
            $params[':search_worker'] = $searchTerm;
        }

        $whereClause = implode(' AND ', $where);

        $sql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status AS ticket_status,
                t.status,
                t.severity,
                t.problem_details,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                COALESCE(
                    NULLIF(t.contact_number, ''),
                    NULLIF(CONCAT_WS(' / ',
                        NULLIF(loc_unit.contact_phone, ''),
                        IF(loc_unit.intercom_extension IS NOT NULL AND loc_unit.intercom_extension != '', CONCAT('Ext. ', loc_unit.intercom_extension), NULL)
                    ), '')
                ) AS contact_number,
                t.created_at,
                t.resolved_at,
                t.resolution_summary,
                t.origin_service_job_id,
                cp.problem_name,
                t.manual_problem_description,
                a.asset_id,
                a.serial_number,
                a.current_condition,
                at.type_name AS asset_type_name,
                loc_unit.unit_name AS location_unit_name,
                loc_unit.contact_phone AS location_contact_phone,
                loc_parent.unit_name AS location_parent_unit_name,
                ta.assignment_id,
                ta.assigned_at,
                ta.acknowledged_at,
                ta.work_started_at,
                ta.work_ended_at,
                ta.assignment_status,
                (SELECT COUNT(*) FROM EQUIPMENT_HANDOVER eh WHERE eh.ticket_id = t.ticket_id) AS handover_count,
                (SELECT COUNT(*) FROM REPAIR_DEPENDENCY rd WHERE rd.ticket_id = t.ticket_id AND rd.dependency_status != 'resolved') AS pending_dependencies_count,
                (SELECT COUNT(*) FROM REASSIGNMENT_REQUEST rr WHERE rr.assignment_id = ta.assignment_id AND rr.request_status = 'pending') AS has_pending_reassignment
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc_unit.parent_org_unit_id
            WHERE {$whereClause}
            ORDER BY 
                CASE 
                    WHEN ta.assignment_status = 'working' THEN 1
                    WHEN ta.assignment_status = 'assigned' THEN 2
                    WHEN ta.assignment_status = 'acknowledged' THEN 3
                    WHEN t.status = 'reopened' THEN 4
                    ELSE 5
                END ASC,
                t.created_at DESC
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve full ticket dossier for technician.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @return array<string, mixed>|null
     */
    public function getTicketDetail(int $ticketId, int $technicianId): ?array
    {
        // 1. Ticket & Asset Info
        $sql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status AS ticket_status,
                t.status,
                t.severity,
                t.problem_details,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                COALESCE(
                    NULLIF(t.contact_number, ''),
                    NULLIF(CONCAT_WS(' / ',
                        NULLIF(loc_unit.contact_phone, ''),
                        IF(loc_unit.intercom_extension IS NOT NULL AND loc_unit.intercom_extension != '', CONCAT('Ext. ', loc_unit.intercom_extension), NULL)
                    ), '')
                ) AS contact_number,
                t.created_at,
                t.updated_at,
                t.resolved_at,
                t.closed_at,
                t.resolution_summary,
                t.acceptance_status,
                t.origin_service_job_id,
                cp.common_problem_id,
                cp.problem_name,
                t.manual_problem_description,
                u_sub.full_name AS submitter_name,
                u_sub.contact_number AS submitter_contact_number,
                sub_unit.unit_name AS submitter_unit_name,
                sub_unit.contact_phone AS submitter_unit_phone,
                sub_parent.unit_name AS submitter_parent_unit_name,
                a.asset_id,
                a.serial_number,
                a.description AS asset_description,
                a.current_condition AS asset_condition,
                a.lifecycle_status AS asset_lifecycle_status,
                at.type_name AS asset_type_name,
                loc_unit.unit_name AS location_unit_name,
                loc_unit.contact_phone AS location_contact_phone,
                loc_parent.unit_name AS location_parent_unit_name,
                home_unit.unit_name AS home_unit_name
            FROM TICKET t
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN APP_USER u_sub ON u_sub.user_id = t.submitted_by
            LEFT JOIN ORG_UNIT sub_unit ON sub_unit.org_unit_id = u_sub.org_unit_id
            LEFT JOIN ORG_UNIT sub_parent ON sub_parent.org_unit_id = sub_unit.parent_org_unit_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc_unit.parent_org_unit_id
            LEFT JOIN ORG_UNIT home_unit ON home_unit.org_unit_id = a.home_org_unit_id
            WHERE t.ticket_id = :ticket_id
              AND t.deleted_at IS NULL
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            return null;
        }

        // 2. Current Assignment for this technician
        $assignSql = "
            SELECT 
                ta.assignment_id,
                ta.assigned_by,
                ta.assigned_at,
                ta.acknowledged_at,
                ta.work_started_at,
                ta.work_ended_at,
                ta.ended_at,
                ta.assignment_status,
                u_by.full_name AS assigned_by_name
            FROM TICKET_ASSIGNMENT ta
            LEFT JOIN APP_USER u_by ON u_by.user_id = ta.assigned_by
            WHERE ta.ticket_id = :ticket_id
              AND ta.technician_id = :tid
            ORDER BY ta.assignment_id DESC
            LIMIT 1
        ";
        $aStmt = $this->db->prepare($assignSql);
        $aStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $aStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $aStmt->execute();
        $assignment = $aStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        // 3. Ticket Events Timeline
        $evSql = "
            SELECT 
                te.event_id,
                te.event_type,
                te.from_status,
                te.to_status,
                te.event_details,
                te.reason,
                te.occurred_at,
                u.full_name AS actor_name,
                r.role_name AS actor_role
            FROM TICKET_EVENT te
            LEFT JOIN APP_USER u ON u.user_id = te.actor_user_id
            LEFT JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE te.ticket_id = :ticket_id
            ORDER BY te.occurred_at ASC, te.event_id ASC
        ";
        $evStmt = $this->db->prepare($evSql);
        $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $evStmt->execute();
        $events = $evStmt->fetchAll(PDO::FETCH_ASSOC);

        // 4. Equipment Handovers (Inward / Outward)
        $hSql = "
            SELECT 
                eh.handover_id,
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
            WHERE eh.ticket_id = :ticket_id
            ORDER BY eh.handover_at ASC
        ";
        $hStmt = $this->db->prepare($hSql);
        $hStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $hStmt->execute();
        $handovers = $hStmt->fetchAll(PDO::FETCH_ASSOC);

        // 5. Repair Dependencies (Parts / External Vendors)
        $depSql = "
            SELECT 
                rd.dependency_id,
                rd.dependency_type,
                rd.description,
                rd.vendor_name,
                rd.reference_number,
                rd.dependency_status,
                rd.recorded_at,
                rd.resolved_at,
                u_rec.full_name AS recorded_by_name
            FROM REPAIR_DEPENDENCY rd
            LEFT JOIN APP_USER u_rec ON u_rec.user_id = rd.recorded_by
            WHERE rd.ticket_id = :ticket_id
            ORDER BY rd.recorded_at ASC
        ";
        $depStmt = $this->db->prepare($depSql);
        $depStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $depStmt->execute();
        $dependencies = $depStmt->fetchAll(PDO::FETCH_ASSOC);

        // 6. Attachments
        $attSql = "
            SELECT 
                ta.attachment_id,
                ta.file_name,
                ta.mime_type,
                ta.uploaded_at
            FROM TICKET_ATTACHMENT ta
            WHERE ta.ticket_id = :ticket_id
            ORDER BY ta.uploaded_at ASC
        ";
        $attStmt = $this->db->prepare($attSql);
        $attStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $attStmt->execute();
        $attachments = $attStmt->fetchAll(PDO::FETCH_ASSOC);

        // 7. Reassignment Requests for this assignment
        $reassignSql = "
            SELECT 
                rr.request_id,
                rr.reason,
                rr.request_status,
                rr.requested_at,
                rr.reviewed_at,
                u_prop.full_name AS proposed_technician_name,
                u_rev.full_name AS reviewer_name
            FROM REASSIGNMENT_REQUEST rr
            LEFT JOIN APP_USER u_prop ON u_prop.user_id = rr.proposed_technician_id
            LEFT JOIN APP_USER u_rev ON u_rev.user_id = rr.reviewed_by
            WHERE rr.assignment_id = :assignment_id
            ORDER BY rr.requested_at DESC
        ";
        $reassignments = [];
        if ($assignment !== null) {
            $rStmt = $this->db->prepare($reassignSql);
            $rStmt->bindValue(':assignment_id', (int) $assignment['assignment_id'], PDO::PARAM_INT);
            $rStmt->execute();
            $reassignments = $rStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // 8. Asset Condition History
        $condSql = "
            SELECT 
                ach.condition_history_id,
                ach.condition_value,
                ach.verification_method,
                ach.observations,
                ach.verified_at,
                u.full_name AS verified_by_name
            FROM ASSET_CONDITION_HISTORY ach
            LEFT JOIN APP_USER u ON u.user_id = ach.verified_by
            WHERE ach.asset_id = :asset_id
            ORDER BY ach.verified_at DESC
            LIMIT 5
        ";
        $condStmt = $this->db->prepare($condSql);
        $condStmt->bindValue(':asset_id', (int) $ticket['asset_id'], PDO::PARAM_INT);
        $condStmt->execute();
        $conditionHistory = $condStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'ticket' => $ticket,
            'assignment' => $assignment,
            'events' => $events,
            'handovers' => $handovers,
            'dependencies' => $dependencies,
            'attachments' => $attachments,
            'reassignments' => $reassignments,
            'condition_history' => $conditionHistory,
            'inspections' => $this->getTicketInspections($ticketId),
            'remote_sessions' => $this->getRemoteSessionsForTicket($ticketId),
        ];
    }

    /**
     * Technician acknowledges ticket assignment.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @return bool
     */
    public function acknowledgeAssignment(int $ticketId, int $technicianId): bool
    {
        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            $findSql = "
                SELECT assignment_id, assignment_status
                FROM TICKET_ASSIGNMENT
                WHERE ticket_id = :ticket_id
                  AND technician_id = :tid
                  AND assignment_status = 'assigned'
                ORDER BY assignment_id DESC
                LIMIT 1
                FOR UPDATE
            ";
            $findStmt = $this->db->prepare($findSql);
            $findStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $findStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
            $findStmt->execute();
            $row = $findStmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new InvalidArgumentException('No pending assignment found for this ticket.');
            }

            $assignmentId = (int) $row['assignment_id'];

            $upSql = "
                UPDATE TICKET_ASSIGNMENT
                SET acknowledged_at = NOW(),
                    assignment_status = 'acknowledged'
                WHERE assignment_id = :aid
            ";
            $upStmt = $this->db->prepare($upSql);
            $upStmt->bindValue(':aid', $assignmentId, PDO::PARAM_INT);
            $upStmt->execute();

            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'ticket_acknowledged', 'assigned', 'assigned', 'Assignment acknowledged by technician.', NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->execute();

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Technician starts work session on ticket.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @return bool
     */
    public function startWork(int $ticketId, int $technicianId): bool
    {
        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            $findSql = "
                SELECT 
                    ta.assignment_id, 
                    ta.assignment_status, 
                    t.status AS ticket_status,
                    t.ticket_number,
                    t.submitted_by,
                    COALESCE(a.home_org_unit_id, (SELECT u.org_unit_id FROM APP_USER u WHERE u.user_id = t.submitted_by)) AS org_unit_id,
                    (SELECT u.full_name FROM APP_USER u WHERE u.user_id = ta.technician_id) AS technician_name
                FROM TICKET_ASSIGNMENT ta
                INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
                LEFT JOIN ASSET a ON a.asset_id = t.asset_id
                WHERE ta.ticket_id = :ticket_id
                  AND t.deleted_at IS NULL
                  AND ta.technician_id = :tid
                  AND ta.assignment_status IN ('assigned', 'acknowledged')
                ORDER BY ta.assignment_id DESC
                LIMIT 1
                FOR UPDATE
            ";
            $findStmt = $this->db->prepare($findSql);
            $findStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $findStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
            $findStmt->execute();
            $row = $findStmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new InvalidArgumentException('No active assignment ready to start work.');
            }

            $assignmentId = (int) $row['assignment_id'];
            $fromStatus = (string) $row['ticket_status'];

            $upSql = "
                UPDATE TICKET_ASSIGNMENT
                SET work_started_at = COALESCE(work_started_at, NOW()),
                    acknowledged_at = COALESCE(acknowledged_at, NOW()),
                    assignment_status = 'working'
                WHERE assignment_id = :aid
            ";
            $upStmt = $this->db->prepare($upSql);
            $upStmt->bindValue(':aid', $assignmentId, PDO::PARAM_INT);
            $upStmt->execute();

            $ticketUpSql = "UPDATE TICKET SET status = 'in_progress', updated_at = NOW() WHERE ticket_id = :ticket_id";
            $this->db->prepare($ticketUpSql)->execute([':ticket_id' => $ticketId]);

            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'work_started', :from_status, 'in_progress', 'Technician started active diagnostic and repair session.', NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':from_status', $fromStatus, PDO::PARAM_STR);
            $evStmt->execute();

            // Notify ticket submitter and department AO/BO officers that work has commenced
            $techName = !empty($row['technician_name']) ? (string)$row['technician_name'] : 'Technician';
            $tktNum = !empty($row['ticket_number']) ? (string)$row['ticket_number'] : ('#' . $ticketId);
            $notifMsg = "{$techName} has started diagnostic and repair work on ticket #{$tktNum}.";

            $notifUserIds = [];
            if (!empty($row['submitted_by'])) {
                $notifUserIds[(int)$row['submitted_by']] = true;
            }
            if (!empty($row['org_unit_id'])) {
                $aoStmt = $this->db->prepare("
                    SELECT u.user_id 
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                    WHERE r.role_name = 'SYSTEM_USER'
                      AND u.account_status = 'active'
                      AND u.org_unit_id = :org_unit_id
                ");
                $aoStmt->execute([':org_unit_id' => (int)$row['org_unit_id']]);
                while ($aoId = $aoStmt->fetchColumn()) {
                    $notifUserIds[(int)$aoId] = true;
                }
            }
            if (!empty($notifUserIds)) {
                $insNotif = $this->db->prepare("
                    INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                    VALUES (:uid, :ticket_id, 'ticket_update', :message, NOW())
                ");
                foreach (array_keys($notifUserIds) as $uid) {
                    $insNotif->execute([
                        ':uid' => $uid,
                        ':ticket_id' => $ticketId,
                        ':message' => $notifMsg,
                    ]);
                }
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Technician submits reassignment request.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param string $reason
     * @param int|null $proposedTechnicianId
     * @return int Request ID
     */
    public function requestReassignment(int $ticketId, int $technicianId, string $reason, ?int $proposedTechnicianId = null): int
    {
        $this->db->beginTransaction();
        try {
            $findSql = "
                SELECT ta.assignment_id, t.ticket_number, a.home_org_unit_id
                FROM TICKET_ASSIGNMENT ta
                INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
                INNER JOIN ASSET a ON a.asset_id = t.asset_id
                WHERE ta.ticket_id = :ticket_id
                  AND t.deleted_at IS NULL
                  AND ta.technician_id = :tid
                  AND ta.assignment_status IN ('assigned', 'acknowledged', 'working')
                ORDER BY ta.assignment_id DESC
                LIMIT 1
                FOR UPDATE
            ";
            $findStmt = $this->db->prepare($findSql);
            $findStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $findStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
            $findStmt->execute();
            $assignment = $findStmt->fetch(PDO::FETCH_ASSOC);
            $assignmentId = $assignment === false ? 0 : (int) $assignment['assignment_id'];

            if (!$assignmentId) {
                throw new InvalidArgumentException('Active ticket assignment not found for reassignment request.');
            }

            // Check if there is already a pending reassignment request for this assignment
            $checkSql = "SELECT request_id FROM REASSIGNMENT_REQUEST WHERE assignment_id = :aid AND request_status = 'pending'";
            $checkStmt = $this->db->prepare($checkSql);
            $checkStmt->execute([':aid' => $assignmentId]);
            if ($checkStmt->fetchColumn()) {
                throw new InvalidArgumentException('A pending reassignment request already exists for this assignment.');
            }

            $rSql = "
                INSERT INTO REASSIGNMENT_REQUEST (assignment_id, requested_by, proposed_technician_id, reason, request_status, requested_at)
                VALUES (:aid, :req_by, :prop_tech, :reason, 'pending', NOW())
            ";
            $rStmt = $this->db->prepare($rSql);
            $rStmt->bindValue(':aid', (int) $assignmentId, PDO::PARAM_INT);
            $rStmt->bindValue(':req_by', $technicianId, PDO::PARAM_INT);
            $rStmt->bindValue(':prop_tech', $proposedTechnicianId !== null && $proposedTechnicianId > 0 ? $proposedTechnicianId : null, $proposedTechnicianId ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $rStmt->bindValue(':reason', $reason, PDO::PARAM_STR);
            $rStmt->execute();
            $requestId = (int) $this->db->lastInsertId();

            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, event_details, reason, occurred_at)
                VALUES (:ticket_id, :actor_id, 'reassignment_requested', 'Technician requested ticket reassignment to administration.', :reason, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':reason', $reason, PDO::PARAM_STR);
            $evStmt->execute();

            $notificationSql = "
                INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
                SELECT u.user_id, :ticket_id, 'ticket_update', :message
                FROM APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                WHERE r.role_name = 'ADMIN'
                  AND u.account_status = 'active'
            ";
            $notificationStmt = $this->db->prepare($notificationSql);
            $notificationStmt->execute([
                ':ticket_id' => $ticketId,
                ':message' => 'Reassignment requested for ticket ' . $assignment['ticket_number'] . '.',
            ]);

            $this->db->commit();
            return $requestId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Record inward or outward equipment handover.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Handover ID
     */
    public function recordHandover(int $ticketId, int $technicianId, array $data): int
    {
        $handoverType = (string) ($data['handover_type'] ?? 'inward');
        if (!in_array($handoverType, ['inward', 'outward'], true)) {
            throw new InvalidArgumentException('Invalid handover type specified.');
        }

        $handedOverBy = trim((string) ($data['handed_over_by_name'] ?? ''));
        $receivedBy = trim((string) ($data['received_by_name'] ?? ''));
        $deviceCondition = trim((string) ($data['device_condition'] ?? ''));

        if ($handedOverBy === '' || $receivedBy === '') {
            throw new InvalidArgumentException('Handed over by and received by names are required.');
        }
        if ($deviceCondition === '') {
            throw new InvalidArgumentException('Device condition description is required.');
        }

        $handedOverByEmpNo = isset($data['handed_over_by_employee_no']) && trim((string) $data['handed_over_by_employee_no']) !== ''
            ? trim((string) $data['handed_over_by_employee_no']) : null;
        $receivedByEmpNo = isset($data['received_by_employee_no']) && trim((string) $data['received_by_employee_no']) !== ''
            ? trim((string) $data['received_by_employee_no']) : null;
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;
        $recipientAck = !empty($data['recipient_acknowledged']);

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            $sql = "
                INSERT INTO EQUIPMENT_HANDOVER (
                    ticket_id, recorded_by, handover_type, dispatch_status, handed_over_by_name, handed_over_by_employee_no,
                    received_by_name, received_by_employee_no, device_condition, recipient_acknowledged,
                    acknowledged_at, handover_at, notes
                ) VALUES (
                    :ticket_id, :recorded_by, :handover_type, 'received', :handed_by, :handed_emp,
                    :rec_by, :rec_emp, :dev_cond, :rec_ack,
                    " . ($recipientAck ? 'NOW()' : 'NULL') . ", NOW(), :notes
                )
            ";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $stmt->bindValue(':recorded_by', $technicianId, PDO::PARAM_INT);
            $stmt->bindValue(':handover_type', $handoverType, PDO::PARAM_STR);
            $stmt->bindValue(':handed_by', $handedOverBy, PDO::PARAM_STR);
            $stmt->bindValue(':handed_emp', $handedOverByEmpNo, $handedOverByEmpNo !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':rec_by', $receivedBy, PDO::PARAM_STR);
            $stmt->bindValue(':rec_emp', $receivedByEmpNo, $receivedByEmpNo !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':dev_cond', $deviceCondition, PDO::PARAM_STR);
            $stmt->bindValue(':rec_ack', $recipientAck, PDO::PARAM_BOOL);
            $stmt->bindValue(':notes', $notes, $notes !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->execute();
            $handoverId = (int) $this->db->lastInsertId();

            $evDetails = ucfirst($handoverType) . " equipment handover recorded. Handed from {$handedOverBy} to {$receivedBy}. Condition: {$deviceCondition}.";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, :event_type, :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':event_type', 'handover_' . $handoverType, PDO::PARAM_STR);
            $evStmt->bindValue(':details', $evDetails, PDO::PARAM_STR);
            $evStmt->execute();

            $this->db->commit();
            return $handoverId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Add or update repair dependency (parts, external vendor servicing).
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Dependency ID
     */
    public function recordDependency(int $ticketId, int $technicianId, array $data): int
    {
        $dependencyId = isset($data['dependency_id']) && (int) $data['dependency_id'] > 0 ? (int) $data['dependency_id'] : null;
        $dependencyType = trim((string) ($data['dependency_type'] ?? 'parts'));
        $description = trim((string) ($data['description'] ?? ''));
        $status = (string) ($data['dependency_status'] ?? 'open');

        if ($description === '') {
            throw new InvalidArgumentException('Dependency description is required.');
        }
        if (!in_array($status, ['open', 'in_progress', 'resolved', 'cancelled'], true)) {
            throw new InvalidArgumentException('Invalid dependency status.');
        }

        $vendorName = isset($data['vendor_name']) && trim((string) $data['vendor_name']) !== '' ? trim((string) $data['vendor_name']) : null;
        $refNumber = isset($data['reference_number']) && trim((string) $data['reference_number']) !== '' ? trim((string) $data['reference_number']) : null;

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            if ($dependencyId !== null) {
                $sql = "
                    UPDATE REPAIR_DEPENDENCY
                    SET dependency_type = :type,
                        description = :description,
                        vendor_name = :vendor,
                        reference_number = :ref,
                        dependency_status = :status,
                        resolved_at = " . (in_array($status, ['resolved', 'cancelled'], true) ? 'NOW()' : 'NULL') . "
                    WHERE dependency_id = :id AND ticket_id = :ticket_id
                ";
                $stmt = $this->db->prepare($sql);
                $stmt->bindValue(':type', $dependencyType, PDO::PARAM_STR);
                $stmt->bindValue(':description', $description, PDO::PARAM_STR);
                $stmt->bindValue(':vendor', $vendorName, $vendorName !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $stmt->bindValue(':ref', $refNumber, $refNumber !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $stmt->bindValue(':status', $status, PDO::PARAM_STR);
                $stmt->bindValue(':id', $dependencyId, PDO::PARAM_INT);
                $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
                $stmt->execute();
            } else {
                $sql = "
                    INSERT INTO REPAIR_DEPENDENCY (
                        ticket_id, recorded_by, dependency_type, description, vendor_name, reference_number,
                        dependency_status, recorded_at, resolved_at
                    ) VALUES (
                        :ticket_id, :recorded_by, :type, :description, :vendor, :ref,
                        :status, NOW(), " . (in_array($status, ['resolved', 'cancelled'], true) ? 'NOW()' : 'NULL') . "
                    )
                ";
                $stmt = $this->db->prepare($sql);
                $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
                $stmt->bindValue(':recorded_by', $technicianId, PDO::PARAM_INT);
                $stmt->bindValue(':type', $dependencyType, PDO::PARAM_STR);
                $stmt->bindValue(':description', $description, PDO::PARAM_STR);
                $stmt->bindValue(':vendor', $vendorName, $vendorName !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $stmt->bindValue(':ref', $refNumber, $refNumber !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $stmt->bindValue(':status', $status, PDO::PARAM_STR);
                $stmt->execute();
                $dependencyId = (int) $this->db->lastInsertId();
            }

            $evDetails = "Repair dependency ({$dependencyType}): {$description}. Status: {$status}.";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'repair_dependency_updated', :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':details', $evDetails, PDO::PARAM_STR);
            $evStmt->execute();

            $this->db->commit();
            return $dependencyId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Complete repair work, record resolution summary, stop work timer,
     * verify condition into ASSET_CONDITION_HISTORY, and transition ticket to resolved.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function resolveTicket(int $ticketId, int $technicianId, array $data): bool
    {
        $resolutionSummary = trim((string) ($data['resolution_summary'] ?? ''));
        if ($resolutionSummary === '') {
            throw new InvalidArgumentException('Resolution summary is required.');
        }

        $replacedComponents = trim((string) ($data['replaced_components'] ?? ''));
        if (mb_strlen($replacedComponents) > 1000) {
            throw new InvalidArgumentException('Replaced component serial numbers cannot exceed 1,000 characters.');
        }
        $replacedComponentsValue = $replacedComponents !== '' ? $replacedComponents : null;

        $repairOutcome = (string) ($data['repair_outcome'] ?? 'successful');
        if ($repairOutcome === 'beyond_repair') {
            $repairOutcome = 'unrepairable';
        }
        $verifiedCondition = (string) ($data['verified_condition'] ?? ($repairOutcome === 'unrepairable' ? 'unrepairable' : 'working'));
        if ($verifiedCondition === 'beyond_repair') {
            $verifiedCondition = 'unrepairable';
        }
        if (!in_array($verifiedCondition, ['working', 'faulty', 'unrepairable', 'unknown'], true)) {
            throw new InvalidArgumentException('Invalid verified condition value.');
        }

        $verificationMethod = trim((string) ($data['verification_method'] ?? 'Physical bench diagnostic'));
        if ($verificationMethod === '') {
            $verificationMethod = 'Physical diagnostic testing';
        }
        $observations = isset($data['observations']) && trim((string) $data['observations']) !== ''
            ? trim((string) $data['observations']) : $resolutionSummary;

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            // 1. Fetch active assignment and ticket
            $tSql = "
                SELECT 
                    t.ticket_id, 
                    t.asset_id, 
                    t.submitted_by, 
                    t.ticket_number, 
                    t.status AS ticket_status, 
                    ta.assignment_id,
                    COALESCE(a.home_org_unit_id, (SELECT u.org_unit_id FROM APP_USER u WHERE u.user_id = t.submitted_by)) AS org_unit_id
                FROM TICKET t
                INNER JOIN TICKET_ASSIGNMENT ta ON ta.ticket_id = t.ticket_id
                LEFT JOIN ASSET a ON a.asset_id = t.asset_id
                WHERE t.ticket_id = :ticket_id
                  AND t.deleted_at IS NULL
                  AND ta.technician_id = :tid
                  AND ta.assignment_status IN ('assigned', 'acknowledged', 'working')
                ORDER BY ta.assignment_id DESC
                LIMIT 1
                FOR UPDATE
            ";
            $tStmt = $this->db->prepare($tSql);
            $tStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $tStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
            $tStmt->execute();
            $row = $tStmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new InvalidArgumentException('No active assignment found for this technician on the ticket.');
            }

            $assetId = (int) $row['asset_id'];
            $assignmentId = (int) $row['assignment_id'];
            $fromStatus = (string) $row['ticket_status'];

            // Check if ticket has a pending dispatch or in-transit equipment handover
            $chkHandover = "
                SELECT handover_id, dispatch_status
                FROM EQUIPMENT_HANDOVER
                WHERE ticket_id = :ticket_id AND handover_type = 'inward' AND dispatch_status IN ('pending_dispatch', 'dispatched')
                LIMIT 1
            ";
            $hStmt = $this->db->prepare($chkHandover);
            $hStmt->execute([':ticket_id' => $ticketId]);
            if ($hStmt->fetch()) {
                throw new InvalidArgumentException('This ticket has an equipment handover currently pending dispatch or in transit. Please confirm receipt and complete the workshop workflow before resolving.');
            }

            // 2. Complete assignment & record end time
            $upAssignSql = "
                UPDATE TICKET_ASSIGNMENT
                SET work_ended_at = NOW(),
                    ended_at = NOW(),
                    assignment_status = 'completed'
                WHERE assignment_id = :aid
            ";
            $this->db->prepare($upAssignSql)->execute([':aid' => $assignmentId]);

            // 3. Update ticket to resolved, awaiting AO/BO submitter acceptance
            $upTicketSql = "
                UPDATE TICKET
                SET status = 'resolved',
                    resolved_at = NOW(),
                    resolution_summary = :summary,
                    replaced_components = :replaced_components,
                    acceptance_status = 'pending',
                    updated_at = NOW()
                WHERE ticket_id = :ticket_id
            ";
            $upStmt = $this->db->prepare($upTicketSql);
            $upStmt->bindValue(':summary', $resolutionSummary, PDO::PARAM_STR);
            $upStmt->bindValue(':replaced_components', $replacedComponentsValue, $replacedComponentsValue !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $upStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $upStmt->execute();

            // 4. Update asset condition and append ASSET_CONDITION_HISTORY
            $upAssetSql = "UPDATE ASSET SET current_condition = :cond, updated_at = NOW() WHERE asset_id = :asset_id";
            $this->db->prepare($upAssetSql)->execute([':cond' => $verifiedCondition, ':asset_id' => $assetId]);

            $condHistSql = "
                INSERT INTO ASSET_CONDITION_HISTORY (
                    asset_id, verified_by, ticket_id, condition_value, verification_method, observations, verified_at
                ) VALUES (
                    :asset_id, :verified_by, :ticket_id, :cond_val, :ver_method, :observations, NOW()
                )
            ";
            $condStmt = $this->db->prepare($condHistSql);
            $condStmt->execute([
                ':asset_id' => $assetId,
                ':verified_by' => $technicianId,
                ':ticket_id' => $ticketId,
                ':cond_val' => $verifiedCondition,
                ':ver_method' => $verificationMethod,
                ':observations' => $observations,
            ]);

            // 5. Append ticket audit event
            $isUnrepairable = in_array($repairOutcome, ['unrepairable', 'beyond_repair'], true);
            $evDetails = "Repair completed with outcome: " . ($isUnrepairable ? 'Unrepairable' : 'Successful') .
                ". Verified asset condition: {$verifiedCondition}. Resolution submitted for staff review.";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, reason, occurred_at)
                VALUES (:ticket_id, :actor_id, 'ticket_resolved', :from_status, 'resolved', :details, :reason, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':from_status', $fromStatus, PDO::PARAM_STR);
            $evStmt->bindValue(':details', $evDetails, PDO::PARAM_STR);
            $evStmt->bindValue(':reason', $resolutionSummary, PDO::PARAM_STR);
            $evStmt->execute();

            $resolveNotifMsg = 'Ticket ' . $row['ticket_number'] . ' has been resolved and is ready for your review.';
            $resolveNotifUserIds = [];
            if (!empty($row['submitted_by'])) {
                $resolveNotifUserIds[(int)$row['submitted_by']] = true;
            }
            if (!empty($row['org_unit_id'])) {
                $aoStmt = $this->db->prepare("
                    SELECT u.user_id 
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                    WHERE r.role_name = 'SYSTEM_USER'
                      AND u.account_status = 'active'
                      AND u.org_unit_id = :org_unit_id
                ");
                $aoStmt->execute([':org_unit_id' => (int)$row['org_unit_id']]);
                while ($aoId = $aoStmt->fetchColumn()) {
                    $resolveNotifUserIds[(int)$aoId] = true;
                }
            }
            if (!empty($resolveNotifUserIds)) {
                $notificationStmt = $this->db->prepare(
                    "INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                     VALUES (:user_id, :ticket_id, 'ticket_update', :message, NOW())"
                );
                foreach (array_keys($resolveNotifUserIds) as $uid) {
                    $notificationStmt->execute([
                        ':user_id' => $uid,
                        ':ticket_id' => $ticketId,
                        ':message' => $resolveNotifMsg,
                    ]);
                }
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Retrieve workload summary counters and active work session for a technician.
     *
     * @param int $technicianId
     * @return array<string, mixed>
     */
    public function getOverviewSummary(int $technicianId): array
    {
        $sql = "
            SELECT 
                COUNT(CASE WHEN ta.assignment_status IN ('assigned', 'acknowledged', 'working') OR t.status IN ('reopened', 'device_in_transit', 'device_received', 'ready_to_collect') THEN 1 END) AS active_tickets_count,
                COUNT(CASE WHEN ta.assignment_status = 'assigned' THEN 1 END) AS pending_ack_count,
                COUNT(CASE WHEN ta.assignment_status = 'working' THEN 1 END) AS in_progress_count,
                COUNT(CASE WHEN t.status IN ('resolved', 'closed') OR (ta.assignment_status = 'completed' AND t.status NOT IN ('ready_to_collect', 'device_received', 'device_in_transit', 'reopened')) THEN 1 END) AS completed_repairs_count,
                COUNT(CASE WHEN t.status = 'device_in_transit' THEN 1 END) AS in_transit_count,
                COUNT(*) AS total_assigned_count
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            WHERE t.deleted_at IS NULL
              AND ta.technician_id = :tid
              AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
              AND ta.assignment_id = (
                  SELECT MAX(ta_sub.assignment_id)
                  FROM TICKET_ASSIGNMENT ta_sub
                  WHERE ta_sub.ticket_id = ta.ticket_id
                    AND ta_sub.technician_id = ta.technician_id
              )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $stmt->execute();
        $counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
            'active_tickets_count' => 0,
            'pending_ack_count' => 0,
            'in_progress_count' => 0,
            'completed_repairs_count' => 0,
            'in_transit_count' => 0,
            'total_assigned_count' => 0,
        ];

        // Maintenance visits count
        $vSql = "
            SELECT COUNT(*) 
            FROM VISIT_ATTENDEE va 
            INNER JOIN MAINTENANCE_VISIT mv ON mv.visit_id = va.visit_id 
            WHERE va.user_id = :tid 
              AND mv.status IN ('scheduled', 'in_progress')
        ";
        $vStmt = $this->db->prepare($vSql);
        $vStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $vStmt->execute();
        $scheduledVisitsCount = (int) $vStmt->fetchColumn();

        // Active work session (if any)
        $actSql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.severity,
                t.problem_details,
                a.serial_number,
                at.type_name AS asset_type_name,
                ta.work_started_at
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            WHERE ta.technician_id = :tid
              AND t.deleted_at IS NULL
              AND ta.assignment_status = 'working'
            ORDER BY ta.work_started_at DESC
            LIMIT 1
        ";
        $actStmt = $this->db->prepare($actSql);
        $actStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $actStmt->execute();
        $activeSession = $actStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        return [
            'active_tickets_count' => (int) ($counts['active_tickets_count'] ?? 0),
            'pending_ack_count' => (int) ($counts['pending_ack_count'] ?? 0),
            'in_progress_count' => (int) ($counts['in_progress_count'] ?? 0),
            'completed_repairs_count' => (int) ($counts['completed_repairs_count'] ?? 0),
            'in_transit_count' => (int) ($counts['in_transit_count'] ?? 0),
            'total_assigned_count' => (int) ($counts['total_assigned_count'] ?? 0),
            'scheduled_visits_count' => $scheduledVisitsCount,
            'active_session' => $activeSession,
        ];
    }

    /**
     * Retrieve reassignment requests submitted by this technician.
     *
     * @param int $technicianId
     * @return array<int, array<string, mixed>>
     */
    public function getReassignmentsForTechnician(int $technicianId): array
    {
        $sql = "
            SELECT 
                rr.request_id,
                rr.assignment_id,
                rr.reason,
                rr.request_status,
                rr.requested_at,
                rr.reviewed_at,
                t.ticket_id,
                t.ticket_number,
                t.problem_details,
                a.serial_number,
                at.type_name AS asset_type_name,
                u_prop.full_name AS proposed_technician_name,
                u_rev.full_name AS reviewer_name,
                (
                    SELECT te.reason
                    FROM TICKET_EVENT te
                    WHERE te.ticket_id = t.ticket_id
                      AND te.event_type IN ('ticket_reassigned', 'reassignment_rejected', 'ticket_closed_unrepairable')
                      AND (
                          te.event_details LIKE CONCAT('Reassignment request #', rr.request_id, '%')
                          OR te.event_details NOT LIKE 'Reassignment request #%'
                      )
                    ORDER BY te.event_id DESC
                    LIMIT 1
                ) AS review_notes
            FROM REASSIGNMENT_REQUEST rr
            INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN APP_USER u_prop ON u_prop.user_id = rr.proposed_technician_id
            LEFT JOIN APP_USER u_rev ON u_rev.user_id = rr.reviewed_by
            WHERE t.deleted_at IS NULL
              AND rr.requested_by = :tid
            ORDER BY rr.requested_at DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve peer active technicians (excluding the requesting technician).
     *
     * @param int $currentTechnicianId
     * @return array<int, array<string, mixed>>
     */
    public function getPeerTechnicians(int $currentTechnicianId): array
    {
        $sql = "
            SELECT 
                u.user_id AS technician_id,
                u.full_name,
                u.username,
                o.unit_name
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = u.org_unit_id
            WHERE r.role_name = 'TECHNICIAN'
              AND u.account_status = 'active'
              AND u.user_id != :tid
            ORDER BY u.full_name ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':tid', $currentTechnicianId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve all inspections with nested notes for a ticket.
     *
     * @param int $ticketId
     * @return array<int, array<string, mixed>>
     */
    public function getTicketInspections(int $ticketId): array
    {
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
            WHERE ti.ticket_id = :ticket_id
            ORDER BY ti.inspected_at ASC, ti.inspection_id ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $stmt->execute();
        $inspections = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($inspections === []) {
            return [];
        }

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
            WHERE tin.ticket_id = :ticket_id
            ORDER BY tin.created_at ASC, tin.note_id ASC
        ";
        $noteStmt = $this->db->prepare($noteSql);
        $noteStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $noteStmt->execute();
        $notes = $noteStmt->fetchAll(PDO::FETCH_ASSOC);

        $notesByInsp = [];
        foreach ($notes as $note) {
            $notesByInsp[(int) $note['inspection_id']][] = $note;
        }

        foreach ($inspections as &$insp) {
            $inspId = (int) $insp['inspection_id'];
            $insp['notes'] = $notesByInsp[$inspId] ?? [];
        }
        unset($insp);

        return $inspections;
    }

    /**
     * Record a diagnostic or on-site inspection for an assigned ticket.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Inspection ID
     */
    public function recordInspection(int $ticketId, int $technicianId, array $data): int
    {
        // 1. Verify active assignment
        $chkSql = "
            SELECT ta.assignment_id, t.ticket_number, t.asset_id, t.status AS ticket_status
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            WHERE ta.ticket_id = :ticket_id
              AND ta.technician_id = :tid
              AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
              AND t.deleted_at IS NULL
            LIMIT 1
        ";
        $chkStmt = $this->db->prepare($chkSql);
        $chkStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        $chkStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $chkStmt->execute();
        $assignment = $chkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$assignment) {
            throw new InvalidArgumentException('You are not actively assigned to this ticket.');
        }

        $findings = trim((string) ($data['findings'] ?? ''));
        if ($findings === '') {
            throw new InvalidArgumentException('Technical findings and diagnostic observations are required.');
        }

        $validTypes = ['on_site', 'workshop', 'remote', 'follow_up'];
        $inspectionType = (string) ($data['inspection_type'] ?? 'on_site');
        if (!in_array($inspectionType, $validTypes, true)) {
            $inspectionType = 'on_site';
        }

        $validConditions = ['working', 'degraded', 'faulty', 'critical', 'unrepairable', 'beyond_repair'];
        $observedCondition = (string) ($data['observed_condition'] ?? 'faulty');
        if ($observedCondition === 'beyond_repair') {
            $observedCondition = 'unrepairable';
        }
        if (!in_array($observedCondition, $validConditions, true)) {
            $observedCondition = 'faulty';
        }

        $locationName = isset($data['location_name']) && trim((string) $data['location_name']) !== '' ? trim((string) $data['location_name']) : null;
        if ($locationName !== null && strlen($locationName) > 150) {
            $locationName = substr($locationName, 0, 150);
        }

        $comments = isset($data['comments']) && trim((string) $data['comments']) !== '' ? trim((string) $data['comments']) : null;
        $inspectedAt = isset($data['inspected_at']) && trim((string) $data['inspected_at']) !== '' ? trim((string) $data['inspected_at']) : date('Y-m-d H:i:s');

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            // Insert inspection
            $insSql = "
                INSERT INTO TICKET_INSPECTION (
                    ticket_id, technician_id, inspection_type, location_name,
                    observed_condition, findings, comments, inspected_at, created_at
                ) VALUES (
                    :ticket_id, :technician_id, :inspection_type, :location_name,
                    :observed_condition, :findings, :comments, :inspected_at, NOW()
                )
            ";
            $insStmt = $this->db->prepare($insSql);
            $insStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $insStmt->bindValue(':technician_id', $technicianId, PDO::PARAM_INT);
            $insStmt->bindValue(':inspection_type', $inspectionType, PDO::PARAM_STR);
            $insStmt->bindValue(':location_name', $locationName, $locationName !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $insStmt->bindValue(':observed_condition', $observedCondition, PDO::PARAM_STR);
            $insStmt->bindValue(':findings', $findings, PDO::PARAM_STR);
            $insStmt->bindValue(':comments', $comments, $comments !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $insStmt->bindValue(':inspected_at', $inspectedAt, PDO::PARAM_STR);
            $insStmt->execute();
            $inspectionId = (int) $this->db->lastInsertId();

            // Synchronize asset condition if asset is attached
            $assetId = !empty($assignment['asset_id']) ? (int) $assignment['asset_id'] : 0;
            if ($assetId > 0) {
                $condMap = [
                    'working' => 'working',
                    'degraded' => 'faulty',
                    'faulty' => 'faulty',
                    'critical' => 'faulty',
                    'unrepairable' => 'unrepairable',
                    'beyond_repair' => 'unrepairable',
                ];
                $mappedCondition = $condMap[$observedCondition] ?? 'faulty';

                $assetUpdSql = "UPDATE ASSET SET current_condition = :cond, updated_at = NOW() WHERE asset_id = :aid";
                $assetUpdStmt = $this->db->prepare($assetUpdSql);
                $assetUpdStmt->bindValue(':cond', $mappedCondition, PDO::PARAM_STR);
                $assetUpdStmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
                $assetUpdStmt->execute();

                $achSql = "
                    INSERT INTO ASSET_CONDITION_HISTORY (
                        asset_id, verified_by, ticket_id, condition_value, verification_method, observations, verified_at
                    ) VALUES (
                        :aid, :tech_id, :tkt_id, :cond, :ver_method, :observations, NOW()
                    )
                ";
                $typeLabel = ucfirst(str_replace('_', ' ', $inspectionType));
                $achObservations = "Inspection ({$typeLabel}): {$findings}";
                $achStmt = $this->db->prepare($achSql);
                $achStmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
                $achStmt->bindValue(':tech_id', $technicianId, PDO::PARAM_INT);
                $achStmt->bindValue(':tkt_id', $ticketId, PDO::PARAM_INT);
                $achStmt->bindValue(':cond', $mappedCondition, PDO::PARAM_STR);
                $achStmt->bindValue(':ver_method', "Technician {$typeLabel} Inspection", PDO::PARAM_STR);
                $achStmt->bindValue(':observations', $achObservations, PDO::PARAM_STR);
                $achStmt->execute();
            }

            // Update ticket status to under_inspection if requested (default true)
            $setUnderInspection = !isset($data['set_under_inspection']) || (bool) $data['set_under_inspection'];
            $fromStatus = (string) ($assignment['ticket_status'] ?? 'in_progress');
            $toStatus = $fromStatus;
            if ($setUnderInspection && !in_array($fromStatus, ['resolved', 'closed', 'rejected'], true)) {
                $toStatus = 'under_inspection';
                $upTktSql = "UPDATE TICKET SET status = 'under_inspection', updated_at = NOW() WHERE ticket_id = :ticket_id";
                $upTktStmt = $this->db->prepare($upTktSql);
                $upTktStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
                $upTktStmt->execute();

                $upTaSql = "UPDATE TICKET_ASSIGNMENT SET assignment_status = 'working', work_started_at = COALESCE(work_started_at, NOW()) WHERE assignment_id = :aid";
                $upTaStmt = $this->db->prepare($upTaSql);
                $upTaStmt->bindValue(':aid', (int) $assignment['assignment_id'], PDO::PARAM_INT);
                $upTaStmt->execute();
            }

            // Record immutable TICKET_EVENT
            $typeLabel = ucfirst(str_replace('_', ' ', $inspectionType));
            $eventDetails = "{$typeLabel} inspection recorded. Condition: " . strtoupper($observedCondition) . ". Findings: {$findings}" . ($comments !== null ? " | Remarks: {$comments}" : "");
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'inspection_logged', :from_status, :to_status, :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':from_status', $fromStatus, PDO::PARAM_STR);
            $evStmt->bindValue(':to_status', $toStatus, PDO::PARAM_STR);
            $evStmt->bindValue(':details', $eventDetails, PDO::PARAM_STR);
            $evStmt->execute();

            $this->db->commit();
            return $inspectionId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Conclude the active inspection phase and transition ticket back to in_progress.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param string|null $summary
     * @return bool
     */
    public function endInspection(int $ticketId, int $technicianId, ?string $summary = null): bool
    {
        $chkSql = "
            SELECT ta.assignment_id, t.ticket_number, t.status AS ticket_status
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            WHERE ta.ticket_id = :ticket_id
              AND ta.technician_id = :tid
              AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
              AND t.deleted_at IS NULL
            LIMIT 1
        ";
        $chkStmt = $this->db->prepare($chkSql);
        $chkStmt->execute([':ticket_id' => $ticketId, ':tid' => $technicianId]);
        $row = $chkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException('You are not actively assigned to this ticket.');
        }

        $fromStatus = (string) $row['ticket_status'];

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            $upSql = "UPDATE TICKET SET status = 'in_progress', updated_at = NOW() WHERE ticket_id = :ticket_id";
            $this->db->prepare($upSql)->execute([':ticket_id' => $ticketId]);

            $evDetails = 'Technician completed diagnostic inspection phase.' . ($summary ? ' Notes: ' . trim($summary) : '');
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'inspection_ended', :from_status, 'in_progress', :details, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $technicianId,
                ':from_status' => $fromStatus,
                ':details' => $evDetails,
            ]);

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Request equipment handover from department officer / AO/BO to the workshop.
     * Transitions ticket to 'handover_requested' and notifies department officers.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Handover ID
     */
    public function requestHandover(int $ticketId, int $technicianId, array $data): int
    {
        $chkSql = "
            SELECT ta.assignment_id, t.ticket_number, t.status AS ticket_status, t.submitted_by, submitter.org_unit_id
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            INNER JOIN APP_USER submitter ON submitter.user_id = t.submitted_by
            WHERE ta.ticket_id = :ticket_id
              AND ta.technician_id = :tid
              AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
              AND t.deleted_at IS NULL
            LIMIT 1
        ";
        $chkStmt = $this->db->prepare($chkSql);
        $chkStmt->execute([':ticket_id' => $ticketId, ':tid' => $technicianId]);
        $row = $chkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException('You are not actively assigned to this ticket.');
        }

        $reason = trim((string) ($data['reason'] ?? $data['notes'] ?? ''));
        if ($reason === '') {
            $reason = 'Workshop bench diagnostics and repair required';
        }

        $deviceCondition = trim((string) ($data['device_condition'] ?? 'Requires workshop repair'));
        $expectedRecipient = trim((string) ($data['expected_recipient_name'] ?? 'SLR Central ICT Workshop'));
        $fromStatus = (string) $row['ticket_status'];
        $ticketNumber = (string) $row['ticket_number'];
        $orgUnitId = (int) $row['org_unit_id'];

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            $insSql = "
                INSERT INTO EQUIPMENT_HANDOVER (
                    ticket_id, recorded_by, handover_type, dispatch_status,
                    device_condition, expected_recipient_name, notes, handover_at
                ) VALUES (
                    :ticket_id, :recorded_by, 'inward', 'pending_dispatch',
                    :device_condition, :expected_recipient, :notes, NOW()
                )
            ";
            $insStmt = $this->db->prepare($insSql);
            $insStmt->execute([
                ':ticket_id' => $ticketId,
                ':recorded_by' => $technicianId,
                ':device_condition' => $deviceCondition,
                ':expected_recipient' => $expectedRecipient,
                ':notes' => $reason,
            ]);
            $handoverId = (int) $this->db->lastInsertId();

            $upSql = "UPDATE TICKET SET status = 'handover_requested', updated_at = NOW() WHERE ticket_id = :ticket_id";
            $this->db->prepare($upSql)->execute([':ticket_id' => $ticketId]);

            // Ensure assignment status is working
            $upTa = "UPDATE TICKET_ASSIGNMENT SET assignment_status = 'working', work_started_at = COALESCE(work_started_at, NOW()) WHERE assignment_id = :aid";
            $this->db->prepare($upTa)->execute([':aid' => (int) $row['assignment_id']]);

            $evDetails = "Technician requested equipment handover to workshop: {$reason}";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'handover_requested', :from_status, 'handover_requested', :details, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $technicianId,
                ':from_status' => $fromStatus,
                ':details' => $evDetails,
            ]);

            // Notify department officers (AO/BO)
            $notifMsg = "Device handover requested for ticket #{$ticketNumber}. Please arrange physical dispatch to the ICT workshop.";
            $notifSql = "
                INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                SELECT u.user_id, :ticket_id, 'ticket_update', :message, NOW()
                FROM APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                WHERE r.role_name = 'SYSTEM_USER'
                  AND u.account_status = 'active'
                  AND u.org_unit_id = :org_unit_id
            ";
            $notifStmt = $this->db->prepare($notifSql);
            $notifStmt->execute([
                ':ticket_id' => $ticketId,
                ':message' => $notifMsg,
                ':org_unit_id' => $orgUnitId,
            ]);

            $this->db->commit();
            return $handoverId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Confirm physical receipt of equipment at the ICT workshop.
     * Accessible to assigned technician or ADMIN/SUPER_ADMIN.
     * Transitions ticket to 'device_received' and marks asset 'under_repair'.
     *
     * @param int $ticketId
     * @param int $userId
     * @param array<string, mixed> $data
     * @param string $userRole
     * @return bool
     */
    public function confirmDeviceReceived(int $ticketId, int $userId, array $data, string $userRole): bool
    {
        $chkSql = "
            SELECT 
                COALESCE(ta.assignment_id, 0) AS assignment_id,
                ta.technician_id AS assigned_technician_id,
                t.ticket_number,
                t.asset_id,
                t.status AS ticket_status,
                t.submitted_by,
                COALESCE(a.home_org_unit_id, (SELECT u.org_unit_id FROM APP_USER u WHERE u.user_id = t.submitted_by)) AS org_unit_id
            FROM TICKET t
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.ticket_id = t.ticket_id AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
            WHERE t.ticket_id = :ticket_id AND t.deleted_at IS NULL
            ORDER BY ta.assignment_id DESC
            LIMIT 1
        ";
        $stmt = $this->db->prepare($chkSql);
        $stmt->execute([':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException('Ticket not found or deleted.');
        }

        if ($userRole === 'TECHNICIAN') {
            $uChk = $this->db->prepare("
                SELECT u.user_id FROM APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                WHERE u.user_id = :uid AND r.role_name = 'TECHNICIAN' AND u.account_status = 'active'
            ");
            $uChk->execute([':uid' => $userId]);
            if (!$uChk->fetch()) {
                throw new InvalidArgumentException('You are not authorized to confirm device receipt for this ticket.');
            }
        }

        $receivedByName = trim((string) ($data['received_by_name'] ?? ''));
        if ($receivedByName === '') {
            $uSql = "SELECT full_name, employee_number FROM APP_USER WHERE user_id = :uid";
            $uStmt = $this->db->prepare($uSql);
            $uStmt->execute([':uid' => $userId]);
            $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            $receivedByName = $uRow['full_name'] ?? 'Workshop Staff';
            $receivedByEmp = $uRow['employee_number'] ?? null;
        } else {
            $receivedByEmp = isset($data['received_by_employee_no']) && trim((string) $data['received_by_employee_no']) !== ''
                ? trim((string) $data['received_by_employee_no']) : null;
        }

        $receiptNotes = isset($data['receipt_notes']) && trim((string) $data['receipt_notes']) !== ''
            ? trim((string) $data['receipt_notes']) : null;
        $fromStatus = (string) $row['ticket_status'];
        $ticketNumber = (string) $row['ticket_number'];
        $assetId = (int) $row['asset_id'];
        $submittedBy = (int) $row['submitted_by'];

        $this->db->beginTransaction();
        try {
            if ($userRole === 'TECHNICIAN') {
                $this->assertNoPendingReassignment($ticketId, $userId);
            }
            // Find existing pending or dispatched inward handover
            $hFindSql = "
                SELECT handover_id
                FROM EQUIPMENT_HANDOVER
                WHERE ticket_id = :ticket_id AND handover_type = 'inward' AND dispatch_status IN ('pending_dispatch', 'dispatched')
                ORDER BY handover_id DESC LIMIT 1
            ";
            $hFindStmt = $this->db->prepare($hFindSql);
            $hFindStmt->execute([':ticket_id' => $ticketId]);
            $existing = $hFindStmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $hUpSql = "
                    UPDATE EQUIPMENT_HANDOVER
                    SET dispatch_status = 'received',
                        received_by_name = :rec_name,
                        received_by_employee_no = :rec_emp,
                        received_confirmed_by = :uid,
                        received_confirmed_at = NOW(),
                        recipient_acknowledged = 1,
                        acknowledged_at = NOW(),
                        receipt_notes = :notes
                    WHERE handover_id = :hid
                ";
                $this->db->prepare($hUpSql)->execute([
                    ':rec_name' => $receivedByName,
                    ':rec_emp' => $receivedByEmp,
                    ':uid' => $userId,
                    ':notes' => $receiptNotes,
                    ':hid' => (int) $existing['handover_id'],
                ]);
            } else {
                $hInsSql = "
                    INSERT INTO EQUIPMENT_HANDOVER (
                        ticket_id, recorded_by, handover_type, dispatch_status,
                        received_by_name, received_by_employee_no, received_confirmed_by,
                        received_confirmed_at, recipient_acknowledged, acknowledged_at,
                        device_condition, receipt_notes, handover_at
                    ) VALUES (
                        :ticket_id, :recorded_by, 'inward', 'received',
                        :rec_name, :rec_emp, :uid,
                        NOW(), 1, NOW(),
                        'Received at workshop', :notes, NOW()
                    )
                ";
                $this->db->prepare($hInsSql)->execute([
                    ':ticket_id' => $ticketId,
                    ':recorded_by' => $userId,
                    ':rec_name' => $receivedByName,
                    ':rec_emp' => $receivedByEmp,
                    ':uid' => $userId,
                    ':notes' => $receiptNotes,
                ]);
            }

            // Update ticket status
            $upTktSql = "UPDATE TICKET SET status = 'device_received', updated_at = NOW() WHERE ticket_id = :ticket_id";
            $this->db->prepare($upTktSql)->execute([':ticket_id' => $ticketId]);

            // Update asset lifecycle status to under_repair
            if ($assetId > 0) {
                $upAssetSql = "UPDATE ASSET SET lifecycle_status = 'under_repair', updated_at = NOW() WHERE asset_id = :aid";
                $this->db->prepare($upAssetSql)->execute([':aid' => $assetId]);
            }

            // Record TICKET_EVENT
            $evDetails = "Device received at ICT workshop by {$receivedByName} ({$userRole})" . ($receiptNotes ? ". Arrival condition: {$receiptNotes}" : "");
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'device_received', :from_status, 'device_received', :details, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $userId,
                ':from_status' => $fromStatus,
                ':details' => $evDetails,
            ]);

            // Notify ticket submitter and AO officers
            $notifMsg = "Device for ticket #{$ticketNumber} has been safely received at the ICT workshop by {$receivedByName}.";
            $rcvNotifUserIds = [];
            if (!empty($submittedBy)) {
                $rcvNotifUserIds[(int)$submittedBy] = true;
            }
            if (!empty($row['org_unit_id'])) {
                $aoStmt = $this->db->prepare("
                    SELECT u.user_id 
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                    WHERE r.role_name = 'SYSTEM_USER'
                      AND u.account_status = 'active'
                      AND u.org_unit_id = :org_unit_id
                ");
                $aoStmt->execute([':org_unit_id' => (int)$row['org_unit_id']]);
                while ($aoId = $aoStmt->fetchColumn()) {
                    $rcvNotifUserIds[(int)$aoId] = true;
                }
            }
            if (!empty($rcvNotifUserIds)) {
                $notificationStmt = $this->db->prepare(
                    "INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                     VALUES (:user_id, :ticket_id, 'ticket_update', :message, NOW())"
                );
                foreach (array_keys($rcvNotifUserIds) as $uid) {
                    $notificationStmt->execute([
                        ':user_id' => $uid,
                        ':ticket_id' => $ticketId,
                        ':message' => $notifMsg,
                    ]);
                }
            }

            // If confirmed by a technician, notify active administrators
            if ($userRole === 'TECHNICIAN') {
                $adminNotifMsg = "Equipment for ticket #{$ticketNumber} was received on workshop bench by technician {$receivedByName}." . ($receiptNotes ? " Arrival notes: {$receiptNotes}" : "");
                $adminNotifSql = "
                    INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                    SELECT u.user_id, :ticket_id, 'ticket_update', :message, NOW()
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                    WHERE r.role_name = 'ADMIN'
                      AND u.account_status = 'active'
                      AND u.user_id != :actor_id
                ";
                $this->db->prepare($adminNotifSql)->execute([
                    ':ticket_id' => $ticketId,
                    ':message' => $adminNotifMsg,
                    ':actor_id' => $userId,
                ]);
            }

            // If an assigned technician exists and is not the actor who confirmed receipt, notify them
            $assignedTechId = isset($row['assigned_technician_id']) ? (int) $row['assigned_technician_id'] : 0;
            if ($assignedTechId > 0 && $assignedTechId !== $userId) {
                $techNotifMsg = "Equipment for your assigned ticket #{$ticketNumber} has been received at the workshop by {$receivedByName}. Ready for bench repair.";
                $techNotifSql = "
                    INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                    VALUES (:uid, :ticket_id, 'ticket_update', :message, NOW())
                ";
                $this->db->prepare($techNotifSql)->execute([
                    ':uid' => $assignedTechId,
                    ':ticket_id' => $ticketId,
                    ':message' => $techNotifMsg,
                ]);
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mark a workshop-repaired device as verified and ready for collection.
     * Transitions ticket to 'ready_to_collect' and notifies the AO/BO.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function markReadyToCollect(int $ticketId, int $technicianId, array $data): bool
    {
        $chkSql = "
            SELECT 
                ta.assignment_id, 
                t.ticket_number, 
                t.asset_id, 
                t.status AS ticket_status, 
                t.submitted_by,
                COALESCE(a.home_org_unit_id, (SELECT u.org_unit_id FROM APP_USER u WHERE u.user_id = t.submitted_by)) AS org_unit_id
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            WHERE ta.ticket_id = :ticket_id
              AND ta.technician_id = :tid
              AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
              AND t.deleted_at IS NULL
            LIMIT 1
        ";
        $stmt = $this->db->prepare($chkSql);
        $stmt->execute([':ticket_id' => $ticketId, ':tid' => $technicianId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new InvalidArgumentException('You are not actively assigned to this ticket.');
        }

        $resolutionSummary = trim((string) ($data['resolution_summary'] ?? ''));
        if ($resolutionSummary === '') {
            throw new InvalidArgumentException('Resolution summary describing the completed repair is required.');
        }

        $replacedComponents = trim((string) ($data['replaced_components'] ?? ''));
        if (mb_strlen($replacedComponents) > 1000) {
            throw new InvalidArgumentException('Replaced component serial numbers cannot exceed 1,000 characters.');
        }
        $replacedComponentsValue = $replacedComponents !== '' ? $replacedComponents : null;

        $verifiedCondition = (string) ($data['verified_condition'] ?? 'working');
        if ($verifiedCondition === 'beyond_repair') {
            $verifiedCondition = 'unrepairable';
        }
        if (!in_array($verifiedCondition, ['working', 'faulty', 'unrepairable', 'unknown'], true)) {
            $verifiedCondition = 'working';
        }

        $verificationMethod = trim((string) ($data['verification_method'] ?? 'Physical bench diagnostic'));
        if ($verificationMethod === '') {
            $verificationMethod = 'Physical diagnostic testing';
        }
        $observations = isset($data['observations']) && trim((string) $data['observations']) !== ''
            ? trim((string) $data['observations']) : $resolutionSummary;

        $fromStatus = (string) $row['ticket_status'];
        $ticketNumber = (string) $row['ticket_number'];
        $assetId = (int) $row['asset_id'];
        $submittedBy = (int) $row['submitted_by'];

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            $upTkt = "
                UPDATE TICKET
                SET status = 'ready_to_collect',
                    resolution_summary = :summary,
                    replaced_components = COALESCE(:replaced_components, replaced_components),
                    updated_at = NOW()
                WHERE ticket_id = :ticket_id
            ";
            $this->db->prepare($upTkt)->execute([
                ':summary' => $resolutionSummary,
                ':replaced_components' => $replacedComponentsValue,
                ':ticket_id' => $ticketId,
            ]);

            // Conclude technician work session and update assignment status to completed
            $assignmentId = (int) ($row['assignment_id'] ?? 0);
            if ($assignmentId > 0) {
                $upAssignSql = "
                    UPDATE TICKET_ASSIGNMENT
                    SET work_ended_at = COALESCE(work_ended_at, NOW()),
                        ended_at = COALESCE(ended_at, NOW()),
                        assignment_status = 'completed'
                    WHERE assignment_id = :aid
                ";
                $this->db->prepare($upAssignSql)->execute([':aid' => $assignmentId]);
            }

            // Update asset condition
            if ($assetId > 0) {
                $upAsset = "UPDATE ASSET SET current_condition = :cond, updated_at = NOW() WHERE asset_id = :aid";
                $this->db->prepare($upAsset)->execute([':cond' => $verifiedCondition, ':aid' => $assetId]);

                $achSql = "
                    INSERT INTO ASSET_CONDITION_HISTORY (
                        asset_id, verified_by, ticket_id, condition_value, verification_method, observations, verified_at
                    ) VALUES (
                        :asset_id, :verified_by, :ticket_id, :cond_val, :ver_method, :observations, NOW()
                    )
                ";
                $this->db->prepare($achSql)->execute([
                    ':asset_id' => $assetId,
                    ':verified_by' => $technicianId,
                    ':ticket_id' => $ticketId,
                    ':cond_val' => $verifiedCondition,
                    ':ver_method' => $verificationMethod,
                    ':observations' => $observations,
                ]);
            }

            // Record TICKET_EVENT
            $evDetails = "Repair completed. Equipment tested {$verifiedCondition}. Ready for department collection. Summary: {$resolutionSummary}";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'ready_to_collect', :from_status, 'ready_to_collect', :details, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $technicianId,
                ':from_status' => $fromStatus,
                ':details' => $evDetails,
            ]);

            // Notify ticket submitter and AO officers
            $notifMsg = "Repair completed for ticket #{$ticketNumber}. The equipment is verified working and ready for collection from the ICT workshop.";
            $readyNotifUserIds = [];
            if (!empty($submittedBy)) {
                $readyNotifUserIds[(int)$submittedBy] = true;
            }
            if (!empty($row['org_unit_id'])) {
                $aoStmt = $this->db->prepare("
                    SELECT u.user_id 
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                    WHERE r.role_name = 'SYSTEM_USER'
                      AND u.account_status = 'active'
                      AND u.org_unit_id = :org_unit_id
                ");
                $aoStmt->execute([':org_unit_id' => (int)$row['org_unit_id']]);
                while ($aoId = $aoStmt->fetchColumn()) {
                    $readyNotifUserIds[(int)$aoId] = true;
                }
            }
            if (!empty($readyNotifUserIds)) {
                $notificationStmt = $this->db->prepare(
                    "INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                     VALUES (:user_id, :ticket_id, 'ticket_update', :message, NOW())"
                );
                foreach (array_keys($readyNotifUserIds) as $uid) {
                    $notificationStmt->execute([
                        ':user_id' => $uid,
                        ':ticket_id' => $ticketId,
                        ':message' => $notifMsg,
                    ]);
                }
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Append an immutable comment / follow-up note to an inspection.
     *
     * @param int $inspectionId
     * @param int $ticketId
     * @param int $userId
     * @param string $commentText
     * @return int Note ID
     */
    public function addInspectionComment(int $inspectionId, int $ticketId, int $userId, string $commentText): int
    {
        $cleanText = trim($commentText);
        if ($cleanText === '') {
            throw new InvalidArgumentException('Comment text is required.');
        }

        $chkSql = "SELECT inspection_id, inspection_type FROM TICKET_INSPECTION WHERE inspection_id = :iid AND ticket_id = :tid";
        $chkStmt = $this->db->prepare($chkSql);
        $chkStmt->bindValue(':iid', $inspectionId, PDO::PARAM_INT);
        $chkStmt->bindValue(':tid', $ticketId, PDO::PARAM_INT);
        $chkStmt->execute();
        $insp = $chkStmt->fetch(PDO::FETCH_ASSOC);

        if (!$insp) {
            throw new InvalidArgumentException('Inspection record not found for this ticket.');
        }

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $userId);
            $noteSql = "
                INSERT INTO TICKET_INSPECTION_NOTE (
                    inspection_id, ticket_id, author_user_id, note_text, created_at
                ) VALUES (
                    :iid, :tid, :uid, :text, NOW()
                )
            ";
            $noteStmt = $this->db->prepare($noteSql);
            $noteStmt->bindValue(':iid', $inspectionId, PDO::PARAM_INT);
            $noteStmt->bindValue(':tid', $ticketId, PDO::PARAM_INT);
            $noteStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $noteStmt->bindValue(':text', $cleanText, PDO::PARAM_STR);
            $noteStmt->execute();
            $noteId = (int) $this->db->lastInsertId();

            $typeLabel = ucfirst(str_replace('_', ' ', $insp['inspection_type']));
            $eventDetails = "Note added to {$typeLabel} inspection (#{$inspectionId}): {$cleanText}";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'inspection_comment_added', :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $userId, PDO::PARAM_INT);
            $evStmt->bindValue(':details', $eventDetails, PDO::PARAM_STR);
            $evStmt->execute();

            $this->db->commit();
            return $noteId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Start a remote support session (AnyDesk, TeamViewer, RDP, etc.).
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function startRemoteSession(int $ticketId, int $technicianId, array $data): array
    {
        $toolName = trim((string) ($data['tool_name'] ?? 'AnyDesk'));
        if ($toolName === '') {
            $toolName = 'AnyDesk';
        }
        $sessionCode = isset($data['session_code']) ? trim((string) $data['session_code']) : null;
        $sessionNotes = isset($data['session_notes']) ? trim((string) $data['session_notes']) : null;

        $this->db->beginTransaction();
        try {
            $this->assertNoPendingReassignment($ticketId, $technicianId);
            // Verify active assignment
            $chkSql = "
                SELECT 
                    ta.assignment_id, 
                    ta.assignment_status, 
                    t.status AS ticket_status,
                    t.ticket_number,
                    t.submitted_by,
                    COALESCE(a.home_org_unit_id, (SELECT u.org_unit_id FROM APP_USER u WHERE u.user_id = t.submitted_by)) AS org_unit_id,
                    (SELECT u.full_name FROM APP_USER u WHERE u.user_id = ta.technician_id) AS technician_name
                FROM TICKET_ASSIGNMENT ta
                INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
                LEFT JOIN ASSET a ON a.asset_id = t.asset_id
                WHERE ta.ticket_id = :ticket_id
                  AND ta.technician_id = :tid
                  AND ta.assignment_status NOT IN ('cancelled', 'reassigned')
                  AND t.deleted_at IS NULL
                ORDER BY ta.assignment_id DESC
                LIMIT 1
                FOR UPDATE
            ";
            $stmt = $this->db->prepare($chkSql);
            $stmt->execute([':ticket_id' => $ticketId, ':tid' => $technicianId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new InvalidArgumentException('No active assignment found for this technician on the ticket.');
            }

            $assignmentId = (int) $row['assignment_id'];
            $fromStatus = (string) $row['ticket_status'];

            // Ensure assignment is in working state
            $upAssignSql = "
                UPDATE TICKET_ASSIGNMENT
                SET work_started_at = COALESCE(work_started_at, NOW()),
                    acknowledged_at = COALESCE(acknowledged_at, NOW()),
                    assignment_status = 'working'
                WHERE assignment_id = :aid
            ";
            $this->db->prepare($upAssignSql)->execute([':aid' => $assignmentId]);

            // Set ticket to in_progress if currently assigned/acknowledged/reopened
            if (in_array($fromStatus, ['assigned', 'acknowledged', 'reopened'], true)) {
                $upTktSql = "UPDATE TICKET SET status = 'in_progress', updated_at = NOW() WHERE ticket_id = :ticket_id";
                $this->db->prepare($upTktSql)->execute([':ticket_id' => $ticketId]);
            }

            // Insert into TICKET_REMOTE_SESSION
            $insSql = "
                INSERT INTO TICKET_REMOTE_SESSION (
                    ticket_id, technician_id, tool_name, session_code,
                    initiated_at, outcome, session_notes
                ) VALUES (
                    :ticket_id, :tid, :tool_name, :session_code,
                    NOW(), 'ongoing', :notes
                )
            ";
            $insStmt = $this->db->prepare($insSql);
            $insStmt->execute([
                ':ticket_id' => $ticketId,
                ':tid' => $technicianId,
                ':tool_name' => $toolName,
                ':session_code' => $sessionCode,
                ':notes' => $sessionNotes,
            ]);
            $sessionId = (int) $this->db->lastInsertId();

            // Log TICKET_EVENT
            $codeText = $sessionCode ? " (Session ID/Code: {$sessionCode})" : "";
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'remote_session_started', :from_status, 'in_progress', :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $technicianId,
                ':from_status' => $fromStatus,
                ':details' => "Technician started remote assistance session via {$toolName}{$codeText}.",
            ]);

            // Notify ticket submitter and AO officers that remote session has started
            $remoteNotifMsg = "Technician " . ($row['technician_name'] ?? 'Assigned Technician') . " has started a remote assistance session ({$toolName}) for ticket #{$row['ticket_number']}.";
            $remoteNotifUserIds = [];
            if (!empty($row['submitted_by'])) {
                $remoteNotifUserIds[(int)$row['submitted_by']] = true;
            }
            if (!empty($row['org_unit_id'])) {
                $aoStmt = $this->db->prepare("
                    SELECT u.user_id 
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                    WHERE r.role_name = 'SYSTEM_USER'
                      AND u.account_status = 'active'
                      AND u.org_unit_id = :org_unit_id
                ");
                $aoStmt->execute([':org_unit_id' => (int)$row['org_unit_id']]);
                while ($aoId = $aoStmt->fetchColumn()) {
                    $remoteNotifUserIds[(int)$aoId] = true;
                }
            }
            if (!empty($remoteNotifUserIds)) {
                $notificationStmt = $this->db->prepare(
                    "INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                     VALUES (:user_id, :ticket_id, 'ticket_update', :message, NOW())"
                );
                foreach (array_keys($remoteNotifUserIds) as $uid) {
                    $notificationStmt->execute([
                        ':user_id' => $uid,
                        ':ticket_id' => $ticketId,
                        ':message' => $remoteNotifMsg,
                    ]);
                }
            }

            $this->db->commit();
            return [
                'session_id' => $sessionId,
                'ticket_id' => $ticketId,
                'tool_name' => $toolName,
                'session_code' => $sessionCode,
                'initiated_at' => date('Y-m-d H:i:s'),
                'outcome' => 'ongoing',
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Complete and log outcome for a remote assistance session.
     *
     * @param int $sessionId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function endRemoteSession(int $sessionId, int $technicianId, array $data): array
    {
        $outcome = (string) ($data['outcome'] ?? 'resolved');
        if (!in_array($outcome, ['resolved', 'partial', 'escalated', 'failed', 'ongoing'], true)) {
            $outcome = 'resolved';
        }
        $sessionNotes = isset($data['session_notes']) ? trim((string) $data['session_notes']) : null;

        $this->db->beginTransaction();
        try {
            $fSql = "SELECT * FROM TICKET_REMOTE_SESSION WHERE session_id = :sid AND technician_id = :tid FOR UPDATE";
            $fStmt = $this->db->prepare($fSql);
            $fStmt->execute([':sid' => $sessionId, ':tid' => $technicianId]);
            $session = $fStmt->fetch(PDO::FETCH_ASSOC);

            if (!$session) {
                throw new InvalidArgumentException('Remote session not found or access denied.');
            }

            $ticketId = (int) $session['ticket_id'];
            $toolName = (string) $session['tool_name'];
            $initTime = strtotime($session['initiated_at']);
            $durationMins = max(1, (int) round((time() - $initTime) / 60));

            $upSql = "
                UPDATE TICKET_REMOTE_SESSION
                SET ended_at = NOW(),
                    duration_minutes = :duration,
                    outcome = :outcome,
                    session_notes = COALESCE(:notes, session_notes)
                WHERE session_id = :sid
            ";
            $this->db->prepare($upSql)->execute([
                ':duration' => $durationMins,
                ':outcome' => $outcome,
                ':notes' => $sessionNotes,
                ':sid' => $sessionId,
            ]);

            // Log TICKET_EVENT
            $outcomeLabel = strtoupper($outcome);
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'remote_session_ended', 'in_progress', 'in_progress', :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $technicianId,
                ':details' => "Remote assistance session completed via {$toolName} ({$durationMins} min). Outcome: {$outcomeLabel}" . ($sessionNotes ? ". Notes: {$sessionNotes}" : ""),
            ]);

            $this->db->commit();
            return [
                'session_id' => $sessionId,
                'ticket_id' => $ticketId,
                'tool_name' => $toolName,
                'duration_minutes' => $durationMins,
                'outcome' => $outcome,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Retrieve remote support sessions logged for a ticket.
     *
     * @param int $ticketId
     * @return array<int, array<string, mixed>>
     */
    public function getRemoteSessionsForTicket(int $ticketId): array
    {
        $sql = "
            SELECT
                rs.session_id,
                rs.ticket_id,
                rs.technician_id,
                rs.tool_name,
                rs.session_code,
                rs.initiated_at,
                rs.ended_at,
                rs.duration_minutes,
                rs.outcome,
                rs.session_notes,
                rs.created_at,
                u.full_name AS technician_name
            FROM TICKET_REMOTE_SESSION rs
            LEFT JOIN APP_USER u ON u.user_id = rs.technician_id
            WHERE rs.ticket_id = :ticket_id
            ORDER BY rs.session_id DESC
        ";
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }

    private function assertNoPendingReassignment(int $ticketId, int $technicianId): void
    {
        $assignmentStmt = $this->db->prepare("
            SELECT assignment_id
            FROM TICKET_ASSIGNMENT
            WHERE ticket_id = :ticket_id
              AND technician_id = :technician_id
              AND assignment_status IN ('assigned', 'acknowledged', 'working')
            ORDER BY assignment_id DESC
            FOR UPDATE
        ");
        $assignmentStmt->execute([
            ':ticket_id' => $ticketId,
            ':technician_id' => $technicianId,
        ]);

        $requestStmt = $this->db->prepare("
            SELECT request_id
            FROM REASSIGNMENT_REQUEST
            WHERE assignment_id = :assignment_id
              AND request_status = 'pending'
            LIMIT 1
            FOR UPDATE
        ");
        foreach ($assignmentStmt->fetchAll(PDO::FETCH_COLUMN) as $assignmentId) {
            $requestStmt->execute([':assignment_id' => (int) $assignmentId]);
            if ($requestStmt->fetchColumn() !== false) {
                throw new InvalidArgumentException(
                    'Repair work is paused while an administrator reviews your reassignment request.'
                );
            }
        }
    }
}
