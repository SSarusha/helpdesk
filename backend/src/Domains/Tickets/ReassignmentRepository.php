<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use InvalidArgumentException;
use PDO;
use Throwable;
/**
 * Repository for Admin review and disposition of technician reassignment requests.
 */
class ReassignmentRepository
{
    private PDO $db;
    private TicketRepository $ticketRepository;
    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->ticketRepository = new TicketRepository($db);
    }
    /**
     * Retrieve reassignment requests submitted by technicians.
     *
     * @param string $statusFilter 'all', 'pending', 'approved', 'rejected'
     * @return array<int, array<string, mixed>>
     */
    public function getReassignmentRequests(string $statusFilter = 'all'): array
    {
        $where = ['t.deleted_at IS NULL'];
        $params = [];
        if ($statusFilter !== 'all') {
            $where[] = "rr.request_status = :status";
            $params[':status'] = $statusFilter;
        }
        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : "";
        $sql = "
            SELECT 
                rr.request_id,
                rr.assignment_id,
                rr.requested_by,
                rr.proposed_technician_id,
                rr.reviewed_by,
                rr.reason,
                rr.request_status,
                rr.requested_at,
                rr.reviewed_at,
                t.ticket_id,
                t.ticket_number,
                t.problem_details,
                u_req.full_name AS requester_name,
                o_req.unit_name AS technician_unit_name,
                u_prop.full_name AS proposed_technician_name,
                u_rev.full_name AS reviewer_name,
                a.serial_number,
                at.type_name,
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
                ) AS review_notes,
                (
                    SELECT te.event_type
                    FROM TICKET_EVENT te
                    WHERE te.ticket_id = t.ticket_id
                      AND te.event_type = 'ticket_closed_unrepairable'
                      AND te.event_details LIKE CONCAT('Reassignment request #', rr.request_id, '%')
                    ORDER BY te.event_id DESC
                    LIMIT 1
                ) AS review_outcome,
                (
                    SELECT u_curr.full_name
                    FROM TICKET_ASSIGNMENT ta_curr
                    INNER JOIN APP_USER u_curr ON u_curr.user_id = ta_curr.technician_id
                    WHERE ta_curr.ticket_id = t.ticket_id
                      AND ta_curr.assignment_status = 'assigned'
                    ORDER BY ta_curr.assignment_id DESC
                    LIMIT 1
                ) AS current_assigned_technician_name
            FROM REASSIGNMENT_REQUEST rr
            INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            INNER JOIN APP_USER u_req ON u_req.user_id = rr.requested_by
            LEFT JOIN ORG_UNIT o_req ON o_req.org_unit_id = u_req.org_unit_id
            LEFT JOIN APP_USER u_prop ON u_prop.user_id = rr.proposed_technician_id
            LEFT JOIN APP_USER u_rev ON u_rev.user_id = rr.reviewed_by
            INNER JOIN ASSET a ON a.asset_id = t.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            {$whereClause}
            ORDER BY rr.requested_at DESC
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    /**
     * Approve a technician reassignment request.
     * Transactional workflow:
     * 1. Mark request as approved
     * 2. Deprecate prior assignment
     * 3. Insert new assignment
     * 4. Update ticket status to assigned
     * 5. Record ticket event audit log
     *
     * @param int $requestId
     * @param int $adminUserId
     * @param int $replacementTechId
     * @param string|null $notes
     * @return bool
     */
    public function approveReassignmentRequest(
        int $requestId,
        int $adminUserId,
        int $replacementTechId,
        ?string $notes = null
    ): bool {
        $this->db->beginTransaction();
        try {
            $this->lockAssignmentForRequest($requestId);
            $findSql = "
                SELECT rr.assignment_id, ta.ticket_id, rr.requested_by, t.ticket_number
                FROM REASSIGNMENT_REQUEST rr
                INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
                INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
                WHERE rr.request_id = :request_id
                  AND rr.request_status = 'pending'
                  AND t.deleted_at IS NULL
                FOR UPDATE
            ";
            $findStmt = $this->db->prepare($findSql);
            $findStmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $findStmt->execute();
            $row = $findStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new InvalidArgumentException('Pending reassignment request not found.');
            }
            $assignmentId = (int) $row['assignment_id'];
            $ticketId = (int) $row['ticket_id'];
            // 1. Mark request as approved
            $upReqSql = "
                UPDATE REASSIGNMENT_REQUEST
                SET request_status = 'approved', reviewed_by = :admin_id, reviewed_at = NOW()
                WHERE request_id = :request_id
            ";
            $upReqStmt = $this->db->prepare($upReqSql);
            $upReqStmt->execute([':admin_id' => $adminUserId, ':request_id' => $requestId]);
            // 2. Deprecate prior assignment
            $depSql = "
                UPDATE TICKET_ASSIGNMENT
                SET assignment_status = 'reassigned', ended_at = NOW(), work_ended_at = NOW()
                WHERE assignment_id = :assignment_id
            ";
            $this->db->prepare($depSql)->execute([':assignment_id' => $assignmentId]);
            // 3. Insert new assignment
            $newAssSql = "
                INSERT INTO TICKET_ASSIGNMENT (ticket_id, technician_id, assigned_by, assigned_at, assignment_status)
                VALUES (:ticket_id, :technician_id, :assigned_by, NOW(), 'assigned')
            ";
            $this->db->prepare($newAssSql)->execute([
                ':ticket_id' => $ticketId,
                ':technician_id' => $replacementTechId,
                ':assigned_by' => $adminUserId,
            ]);
            // 4. Update ticket status to assigned
            $ticketUpSql = "UPDATE TICKET SET status = 'assigned', updated_at = NOW() WHERE ticket_id = :ticket_id";
            $this->db->prepare($ticketUpSql)->execute([':ticket_id' => $ticketId]);
            // 5. Append ticket audit event
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, reason, occurred_at)
                VALUES (:ticket_id, :actor_id, 'ticket_reassigned', 'assigned', 'assigned', :details, :reason, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $adminUserId,
                ':details' => 'Reassignment request #' . $requestId
                    . ' approved. Assigned to replacement technician ID ' . $replacementTechId . '.',
                ':reason' => $notes ?: 'Approved by administrative desk.',
            ]);
            $notificationStmt = $this->db->prepare(
                "INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
                 VALUES (:user_id, :ticket_id, 'ticket_update', :message)"
            );
            foreach (array_unique([(int) $row['requested_by'], $replacementTechId]) as $recipientId) {
                $notificationStmt->execute([
                    ':user_id' => $recipientId,
                    ':ticket_id' => $ticketId,
                    ':message' => $recipientId === $replacementTechId
                        ? 'Ticket ' . $row['ticket_number'] . ' has been reassigned to you.'
                        : 'Your reassignment request for ticket ' . $row['ticket_number'] . ' was approved.',
                ]);
            }
            $replacementTechStmt = $this->db->prepare(
                'SELECT full_name, contact_number FROM APP_USER WHERE user_id = :user_id AND account_status = \'active\''
            );
            $replacementTechStmt->execute([':user_id' => $replacementTechId]);
            $replacementTech = $replacementTechStmt->fetch(PDO::FETCH_ASSOC);
            if (!$replacementTech) {
                throw new InvalidArgumentException('The replacement technician could not be found.');
            }
            $this->ticketRepository->notifyAssignmentRecipients(
                $ticketId,
                (string) $row['ticket_number'],
                (string) $replacementTech['full_name'],
                $replacementTech['contact_number'] ?? null
            );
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
     * Reject a technician reassignment request.
     *
     * @param int $requestId
     * @param int $adminUserId
     * @param string $reason
     * @return bool
     */
    public function rejectReassignmentRequest(int $requestId, int $adminUserId, string $reason): bool
    {
        $this->db->beginTransaction();
        try {
            $this->lockAssignmentForRequest($requestId);
            $findSql = "
                SELECT rr.assignment_id, rr.requested_by, ta.ticket_id, t.ticket_number
                FROM REASSIGNMENT_REQUEST rr
                INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
                INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
                WHERE rr.request_id = :request_id
                  AND rr.request_status = 'pending'
                  AND t.deleted_at IS NULL
                FOR UPDATE
            ";
            $findStmt = $this->db->prepare($findSql);
            $findStmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $findStmt->execute();
            $row = $findStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new InvalidArgumentException('Pending reassignment request not found.');
            }
            $ticketId = (int) $row['ticket_id'];
            $upSql = "
                UPDATE REASSIGNMENT_REQUEST
                SET request_status = 'rejected', reviewed_by = :admin_id, reviewed_at = NOW()
                WHERE request_id = :request_id
            ";
            $this->db->prepare($upSql)->execute([':admin_id' => $adminUserId, ':request_id' => $requestId]);
            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, event_details, reason, occurred_at)
                VALUES (:ticket_id, :actor_id, 'reassignment_rejected', :details, :reason, NOW())
            ";
            $this->db->prepare($evSql)->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $adminUserId,
                ':details' => 'Reassignment request #' . $requestId . ' rejected by administration.',
                ':reason' => $reason,
            ]);
            $notificationStmt = $this->db->prepare(
                "INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
                 VALUES (:user_id, :ticket_id, 'ticket_update', :message)"
            );
            $notificationStmt->execute([
                ':user_id' => (int) $row['requested_by'],
                ':ticket_id' => $ticketId,
                ':message' => 'Your reassignment request for ticket ' . $row['ticket_number'] . ' was declined. Review the recorded reason.',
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

    public function closeTicketAsUnrepairable(int $requestId, int $adminUserId, string $reason): bool
    {
        $this->db->beginTransaction();
        try {
            $this->lockAssignmentForRequest($requestId);
            $findStmt = $this->db->prepare("
                SELECT
                    rr.assignment_id,
                    rr.requested_by,
                    ta.ticket_id,
                    ta.assignment_status,
                    t.ticket_number,
                    t.asset_id,
                    t.status AS ticket_status,
                    a.serial_number
                FROM REASSIGNMENT_REQUEST rr
                INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
                INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
                INNER JOIN ASSET a ON a.asset_id = t.asset_id
                WHERE rr.request_id = :request_id
                  AND rr.request_status = 'pending'
                  AND ta.assignment_status IN ('assigned', 'acknowledged', 'working')
                  AND t.status NOT IN ('closed', 'resolved', 'rejected')
                  AND t.deleted_at IS NULL
                FOR UPDATE
            ");
            $findStmt->execute([':request_id' => $requestId]);
            $row = $findStmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new InvalidArgumentException('Pending reassignment request not found.');
            }

            $ticketId = (int) $row['ticket_id'];
            $assetId = (int) $row['asset_id'];
            $assignmentId = (int) $row['assignment_id'];

            $this->db->prepare("
                UPDATE REASSIGNMENT_REQUEST
                SET request_status = 'rejected', reviewed_by = :admin_id, reviewed_at = NOW()
                WHERE request_id = :request_id
            ")->execute([
                ':admin_id' => $adminUserId,
                ':request_id' => $requestId,
            ]);

            $this->db->prepare("
                UPDATE TICKET_ASSIGNMENT
                SET assignment_status = 'cancelled',
                    ended_at = NOW(),
                    work_ended_at = COALESCE(work_ended_at, NOW())
                WHERE assignment_id = :assignment_id
            ")->execute([':assignment_id' => $assignmentId]);

            $summary = 'Asset cannot be repaired. ' . $reason;
            $this->db->prepare("
                UPDATE TICKET
                SET status = 'closed',
                    acceptance_status = 'not_required',
                    resolution_summary = :summary,
                    resolved_at = NULL,
                    closed_at = NOW(),
                    updated_at = NOW()
                WHERE ticket_id = :ticket_id
            ")->execute([
                ':summary' => $summary,
                ':ticket_id' => $ticketId,
            ]);

            $this->ticketRepository->updateAssetCondition($assetId, 'faulty');
            $this->ticketRepository->addConditionHistory(
                $assetId,
                $adminUserId,
                $ticketId,
                'faulty',
                'Administrative cannot-repair decision',
                $reason
            );

            $this->db->prepare("
                INSERT INTO TICKET_EVENT (
                    ticket_id, actor_user_id, event_type, from_status, to_status,
                    event_details, reason, occurred_at
                ) VALUES (
                    :ticket_id, :actor_id, 'ticket_closed_unrepairable', :from_status, 'closed',
                    :details, :reason, NOW()
                )
            ")->execute([
                ':ticket_id' => $ticketId,
                ':actor_id' => $adminUserId,
                ':from_status' => (string) $row['ticket_status'],
                ':details' => 'Reassignment request #' . $requestId
                    . ' closed by administration after determining the asset cannot be repaired.',
                ':reason' => $reason,
            ]);

            $message = 'Asset ' . $row['serial_number']
                . ' was marked not working after Admin reviewed ticket ' . $row['ticket_number']
                . '. The ticket was closed because the asset cannot be repaired. Reason: '
                . $reason;
            $this->ticketRepository->notifyUsers(
                $ticketId,
                [(int) $row['requested_by']],
                'Administration closed ticket ' . $row['ticket_number']
                    . ' after determining the asset cannot be repaired. Reason: ' . $reason
            );

            $recipientStmt = $this->db->prepare("
                INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message)
                SELECT recipient.user_id, ticket.ticket_id, 'ticket_update', :message
                FROM TICKET ticket
                INNER JOIN ASSET asset ON asset.asset_id = ticket.asset_id
                INNER JOIN APP_USER submitter ON submitter.user_id = ticket.submitted_by
                INNER JOIN APP_ROLE submitter_role ON submitter_role.role_id = submitter.role_id
                INNER JOIN APP_USER recipient ON recipient.account_status = 'active'
                INNER JOIN APP_ROLE recipient_role ON recipient_role.role_id = recipient.role_id
                WHERE ticket.ticket_id = :ticket_id
                  AND (
                      (recipient_role.role_name = 'SYSTEM_USER'
                       AND recipient.org_unit_id IN (submitter.org_unit_id, asset.home_org_unit_id))
                      OR (submitter_role.role_name = 'SUBJECT'
                          AND recipient.user_id = submitter.user_id)
                  )
            ");
            $recipientStmt->execute([
                ':message' => $message,
                ':ticket_id' => $ticketId,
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

    private function lockAssignmentForRequest(int $requestId): void
    {
        $lookupStmt = $this->db->prepare("
            SELECT assignment_id
            FROM REASSIGNMENT_REQUEST
            WHERE request_id = :request_id
              AND request_status = 'pending'
        ");
        $lookupStmt->execute([':request_id' => $requestId]);
        $assignmentId = $lookupStmt->fetchColumn();
        if ($assignmentId === false) {
            throw new InvalidArgumentException('Pending reassignment request not found.');
        }

        $assignmentStmt = $this->db->prepare("
            SELECT assignment_id
            FROM TICKET_ASSIGNMENT
            WHERE assignment_id = :assignment_id
            FOR UPDATE
        ");
        $assignmentStmt->execute([':assignment_id' => (int) $assignmentId]);
        if ($assignmentStmt->fetchColumn() === false) {
            throw new InvalidArgumentException('Pending reassignment request not found.');
        }
    }
}
