<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Domains\Personnel\UserRepository;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;
/**
 * Service orchestrating ticket triage, technician assignment, rejection, severity classification, and administrative comments.
 */
class TicketAdminService
{
    private PDO $db;
    private TicketAdminRepository $ticketAdminRepository;
    private TicketRepository $ticketRepository;
    private UserRepository $userRepository;
    public function __construct(
        PDO $db,
        TicketAdminRepository $ticketAdminRepository,
        TicketRepository $ticketRepository,
        UserRepository $userRepository
    ) {
        $this->db = $db;
        $this->ticketAdminRepository = $ticketAdminRepository;
        $this->ticketRepository = $ticketRepository;
        $this->userRepository = $userRepository;
    }
    /**
     * Retrieve tickets across all units with batch attachments and audit history.
     *
     * @param string $statusFilter
     * @param string $search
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
        $result = $this->ticketAdminRepository->getTickets($statusFilter, $search, $severityFilter, $limit, $offset, $sortBy, $departmentId, $branchId);
        $tickets = $result['tickets'];
        if ($tickets === []) {
            return $result;
        }
        $ticketIds = array_map(static fn (array $t): int => (int) $t['ticket_id'], $tickets);
        $attachments = $this->ticketRepository->getTicketAttachmentsForTickets($ticketIds);
        $events = $this->ticketRepository->getTicketEventsForTickets($ticketIds);
        foreach ($tickets as &$ticket) {
            $id = (int) $ticket['ticket_id'];
            $ticket['attachments'] = $attachments[$id] ?? [];
            $ticket['events'] = $events[$id] ?? [];
        }
        unset($ticket);
        return [
            'tickets' => $tickets,
            'total' => $result['total'],
        ];
    }
    /**
     * Retrieve single ticket details with audit events and attachments.
     *
     * @param int $ticketId
     * @return array<string, mixed>|null
     */
    public function getTicketDetail(int $ticketId): ?array
    {
        if ($ticketId <= 0) {
            return null;
        }
        $ticket = $this->ticketAdminRepository->getTicketById($ticketId);
        if ($ticket === null) {
            return null;
        }
        $attachments = $this->ticketRepository->getTicketAttachmentsForTickets([$ticketId]);
        $events = $this->ticketRepository->getTicketEventsForTickets([$ticketId]);
        $inspections = $this->ticketRepository->getTicketInspectionsForTickets([$ticketId]);
        $handovers = $this->ticketRepository->getTicketHandoversForTickets([$ticketId]);
        $ticket['attachments'] = $attachments[$ticketId] ?? [];
        $ticket['events'] = $events[$ticketId] ?? [];
        $ticket['inspections'] = $inspections[$ticketId] ?? [];
        $ticket['handovers'] = $handovers[$ticketId] ?? [];
        return $ticket;
    }
    /**
     * Assign an eligible technician to a ticket.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param int $assignedBy
     * @param string|null $notes
     * @return array{status: string, message: string, assignment_id: int}
     */
    public function assignTechnician(int $ticketId, int $technicianId, int $assignedBy, ?string $notes = null): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('A valid technician selection is required.');
        }
        // Verify technician
        $techUser = $this->userRepository->findById($technicianId);
        if ($techUser === null || ($techUser['role_name'] ?? '') !== 'TECHNICIAN' || ($techUser['account_status'] ?? '') !== 'active') {
            throw new InvalidArgumentException('The selected user is not an active technician.');
        }
        $this->db->beginTransaction();
        try {
            // Verify ticket
            $ticket = $this->ticketRepository->findTicketById($ticketId, true);
            if ($ticket === null) {
                throw new RuntimeException('The requested ticket does not exist.');
            }
            $currentStatus = (string) $ticket['status'];
            if ($currentStatus === 'closed') {
                throw new RuntimeException('Closed tickets cannot be assigned to a technician.');
            }
            $assignmentId = $this->ticketAdminRepository->assignTechnician($ticketId, $technicianId, $assignedBy, $notes);
            // Record event
            $details = "Technician {$techUser['full_name']} assigned by Admin.";
            if ($notes !== null && trim($notes) !== '') {
                $details .= " Notes: " . trim($notes);
            }
            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $assignedBy,
                'ticket_assigned',
                $currentStatus,
                'assigned',
                $details
            );
            // Notify technician
            $this->ticketRepository->notifyUsers(
                $ticketId,
                [$technicianId],
                "Support Ticket {$ticket['ticket_number']} has been assigned to you."
            );
            $this->ticketRepository->notifyAssignmentRecipients(
                $ticketId,
                (string) $ticket['ticket_number'],
                (string) $techUser['full_name'],
                $techUser['contact_number'] ?? null
            );
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => "Ticket {$ticket['ticket_number']} successfully assigned to {$techUser['full_name']}.",
                'assignment_id' => $assignmentId,
            ];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    /**
     * Reject a support ticket with a mandatory audit reason.
     *
     * @param int $ticketId
     * @param string $reason
     * @param int $rejectedBy
     * @return array{status: string, message: string}
     */
    public function rejectTicket(
        int $ticketId,
        string $reason,
        int $rejectedBy,
        string $rejectedByName = 'Administrator',
        string $rejectedByRole = 'ADMIN'
    ): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5 || mb_strlen($cleanReason) > 2000) {
            throw new InvalidArgumentException('A detailed rejection reason is required (5 to 2,000 characters).');
        }
        $this->db->beginTransaction();
        try {
            $ticket = $this->ticketRepository->findTicketById($ticketId, true);
            if ($ticket === null) {
                throw new RuntimeException('The requested ticket does not exist.');
            }
            $currentStatus = (string) $ticket['status'];
            if (!in_array($currentStatus, ['submitted', 'reopened'], true)) {
                throw new RuntimeException("Tickets in '{$currentStatus}' status cannot be rejected.");
            }
            $this->ticketAdminRepository->rejectTicket($ticketId);
            // Record audit event
            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $rejectedBy,
                'ticket_rejected',
                $currentStatus,
                'rejected',
                "Ticket rejected by {$rejectedByName} ({$rejectedByRole}) during administrative review.",
                $cleanReason
            );
            // Notify submitting user
            $this->ticketRepository->notifyUsers(
                $ticketId,
                [(int) $ticket['submitted_by']],
                "Ticket {$ticket['ticket_number']} was rejected by {$rejectedByName} ({$rejectedByRole}). Reason: {$cleanReason}"
            );
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => "Ticket {$ticket['ticket_number']} has been rejected with recorded reason.",
            ];
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    /**
     * Update the severity rating for a ticket with audit logging.
     *
     * @param int $ticketId
     * @param string $severity
     * @param int $adminId
     * @return array{status: string, message: string, ticket_id: int, severity: string}
     */
    public function updateTicketSeverity(int $ticketId, string $severity, int $adminId): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        $allowedSeverities = ['low', 'medium', 'high', 'critical'];
        if (!in_array($severity, $allowedSeverities, true)) {
            throw new InvalidArgumentException('Invalid severity level. Allowed: low, medium, high, critical.');
        }
        $this->db->beginTransaction();
        try {
            $ticket = $this->ticketRepository->findTicketById($ticketId, true);
            if ($ticket === null) {
                throw new RuntimeException('The requested ticket does not exist.');
            }
            $oldSeverity = $ticket['severity'] ?? 'medium';
            if ($oldSeverity === $severity) {
                $this->db->commit();
                return [
                    'status' => 'success',
                    'message' => "Severity is already set to {$severity}.",
                    'ticket_id' => $ticketId,
                    'severity' => $severity,
                ];
            }
            $this->ticketAdminRepository->updateTicketSeverity($ticketId, $severity);
            // Record audit event in TICKET_EVENT
            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $adminId,
                'SEVERITY_UPDATED',
                (string) $ticket['status'],
                (string) $ticket['status'],
                "Severity reclassified from " . strtoupper($oldSeverity) . " to " . strtoupper($severity) . " by administrative desk.",
                null
            );
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => "Ticket severity updated to " . strtoupper($severity) . ".",
                'ticket_id' => $ticketId,
                'severity' => $severity,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Post an administrative comment or operational note to a ticket's audit event history.
     *
     * @param int $ticketId Ticket ID
     * @param int $adminUserId User ID of the admin posting the comment
     * @param string $comment Comment content
     * @return array{status: string, message: string, ticket_id: int}
     */
    public function addTicketComment(int $ticketId, int $adminUserId, string $comment): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        $trimmed = trim($comment);
        if (mb_strlen($trimmed) < 3) {
            throw new InvalidArgumentException('Comment must contain at least 3 characters.');
        }
        if (mb_strlen($trimmed) > 2000) {
            throw new InvalidArgumentException('Comment cannot exceed 2000 characters.');
        }
        $ticket = $this->ticketAdminRepository->getTicketById($ticketId);
        if ($ticket === null) {
            throw new RuntimeException('Ticket not found.');
        }
        $currentStatus = (string) $ticket['status'];
        $this->ticketRepository->addTicketEvent(
            $ticketId,
            $adminUserId,
            'admin_comment',
            $currentStatus,
            $currentStatus,
            $trimmed,
            null
        );
        return [
            'status' => 'success',
            'message' => 'Administrative note recorded successfully.',
            'ticket_id' => $ticketId,
        ];
    }

    /**
     * Generates a filtered ticket history report in the requested format.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getTicketReport(array $filters): array
    {
        $reportType = (string) ($filters['report_type'] ?? 'detailed');
        if (!in_array($reportType, ['detailed', 'status_priority', 'technician', 'branch'], true)) {
            $reportType = 'detailed';
        }

        $tickets = $this->ticketAdminRepository->fetchTicketsForReport($filters);
        $total = count($tickets);
        $resolvedCount = 0;
        $openCount = 0;
        $resolutionHoursSum = 0.0;
        $resolutionHoursCount = 0;

        $enriched = [];
        foreach ($tickets as $t) {
            $status = strtolower((string) ($t['status'] ?? ''));
            $isResolved = in_array($status, ['resolved', 'closed', 'completed'], true);
            if ($isResolved) {
                $resolvedCount++;
            } else {
                $openCount++;
            }

            $resHours = null;
            $endTs = $t['resolved_at'] ?: $t['closed_at'];
            if (!empty($t['created_at']) && !empty($endTs)) {
                $start = strtotime((string) $t['created_at']);
                $end = strtotime((string) $endTs);
                if ($start !== false && $end !== false && $end >= $start) {
                    $resHours = round(($end - $start) / 3600, 1);
                    $resolutionHoursSum += $resHours;
                    $resolutionHoursCount++;
                }
            }
            $t['resolution_hours'] = $resHours;
            $enriched[] = $t;
        }

        $avgResolutionHours = $resolutionHoursCount > 0 ? round($resolutionHoursSum / $resolutionHoursCount, 1) : 0.0;

        $rows = [];
        if ($reportType === 'detailed') {
            $rows = $enriched;
        } elseif ($reportType === 'status_priority') {
            $groups = [];
            foreach ($enriched as $t) {
                $st = (string) ($t['status'] ?? 'unknown');
                $sev = (string) ($t['severity'] ?? 'medium');
                $key = $st . '|' . $sev;
                if (!isset($groups[$key])) {
                    $groups[$key] = ['status' => $st, 'severity' => $sev, 'count' => 0];
                }
                $groups[$key]['count']++;
            }
            foreach ($groups as $g) {
                $g['percentage'] = $total > 0 ? round(($g['count'] / $total) * 100, 1) : 0.0;
                $rows[] = $g;
            }
        } elseif ($reportType === 'technician') {
            $groups = [];
            foreach ($enriched as $t) {
                $name = (string) ($t['technician_name'] ?? 'Unassigned');
                if (!isset($groups[$name])) {
                    $groups[$name] = ['technician_name' => $name, 'assigned' => 0, 'resolved' => 0, 'open' => 0, 'hours_sum' => 0.0, 'hours_count' => 0];
                }
                $groups[$name]['assigned']++;
                $st = strtolower((string) ($t['status'] ?? ''));
                if (in_array($st, ['resolved', 'closed', 'completed'], true)) {
                    $groups[$name]['resolved']++;
                } else {
                    $groups[$name]['open']++;
                }
                if ($t['resolution_hours'] !== null) {
                    $groups[$name]['hours_sum'] += $t['resolution_hours'];
                    $groups[$name]['hours_count']++;
                }
            }
            foreach ($groups as $g) {
                $rows[] = [
                    'technician_name' => $g['technician_name'],
                    'assigned' => $g['assigned'],
                    'resolved' => $g['resolved'],
                    'open' => $g['open'],
                    'avg_resolution_hours' => $g['hours_count'] > 0 ? round($g['hours_sum'] / $g['hours_count'], 1) : null,
                ];
            }
        } elseif ($reportType === 'branch') {
            $groups = [];
            foreach ($enriched as $t) {
                $unit = (string) ($t['unit_name'] ?? 'Unassigned');
                if (!isset($groups[$unit])) {
                    $groups[$unit] = ['unit_name' => $unit, 'total' => 0, 'open' => 0, 'resolved' => 0];
                }
                $groups[$unit]['total']++;
                $st = strtolower((string) ($t['status'] ?? ''));
                if (in_array($st, ['resolved', 'closed', 'completed'], true)) {
                    $groups[$unit]['resolved']++;
                } else {
                    $groups[$unit]['open']++;
                }
            }
            $rows = array_values($groups);
        }

        return [
            'report_type' => $reportType,
            'summary' => [
                'total' => $total,
                'open' => $openCount,
                'resolved' => $resolvedCount,
                'avg_resolution_hours' => $avgResolutionHours,
            ],
            'rows' => $rows,
        ];
    }
}
