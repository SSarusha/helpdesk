<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Personnel\UserRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
/**
 * Controller handling Admin ticket management:
 * Triage queue, ticket inspection, technician assignment, rejection, severity classification, and administrative comments.
 */
class TicketAdminController
{
    private TicketAdminService $ticketAdminService;
    public function __construct(?TicketAdminService $ticketAdminService = null)
    {
        if ($ticketAdminService !== null) {
            $this->ticketAdminService = $ticketAdminService;
        } else {
            $db = Database::getConnection();
            $ticketAdminRepo = new TicketAdminRepository($db);
            $ticketRepo = new TicketRepository($db);
            $userRepo = new UserRepository($db);
            $this->ticketAdminService = new TicketAdminService($db, $ticketAdminRepo, $ticketRepo, $userRepo);
        }
    }
    /**
     * GET /api/admin/tickets
     * Returns tickets across the system with filtering and search.
     */
    public function handleGetTickets(Request $request): Response
    {
        try {
            $status = (string) $request->query('status', 'all');
            $severity = (string) $request->query('severity', 'all');
            $sortBy = (string) $request->query('sort', 'time_desc');
            $search = (string) $request->query('search', '');
            $limit = min(max((int) $request->query('limit', 50), 1), 100);
            $offset = max((int) $request->query('offset', 0), 0);
            $deptParam = $request->query('department_id');
            $branchParam = $request->query('branch_id');
            $orgUnitParam = $request->query('org_unit_id');
            $departmentId = ($deptParam !== null && $deptParam !== '' && $deptParam !== 'all') ? (int) $deptParam : null;
            $branchId = ($branchParam !== null && $branchParam !== '' && $branchParam !== 'all') ? (int) $branchParam : null;
            if ($departmentId === null && $branchId === null && $orgUnitParam !== null && $orgUnitParam !== '' && $orgUnitParam !== 'all') {
                $departmentId = (int) $orgUnitParam;
            }
            $result = $this->ticketAdminService->getTickets($status, $search, $severity, $limit, $offset, $sortBy, $departmentId, $branchId);
            return Response::json([
                'status' => 'success',
                'tickets' => $result['tickets'],
                'total' => $result['total'],
            ]);
        } catch (Throwable $e) {
            error_log('Admin Tickets Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load tickets list.'], 500);
        }
    }

    /**
     * GET /api/admin/reports/tickets
     * Generates a filtered ticket history report for Admin / Super Admin.
     */
    public function handleGetTicketReport(Request $request): Response
    {
        try {
            $filters = [
                'report_type' => (string) $request->query('report_type', 'detailed'),
                'date_from' => (string) $request->query('date_from', ''),
                'date_to' => (string) $request->query('date_to', ''),
                'status' => (string) $request->query('status', 'all'),
                'severity' => (string) $request->query('severity', 'all'),
                'org_unit_id' => $request->query('org_unit_id'),
                'technician_id' => $request->query('technician_id'),
                'search' => (string) $request->query('q', ''),
            ];
            $report = $this->ticketAdminService->getTicketReport($filters);
            return Response::json([
                'status' => 'success',
                'report' => $report,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Ticket Report Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to generate ticket report.'], 500);
        }
    }
    /**
     * GET /api/admin/tickets/detail?id={id}
     * Returns single ticket details with audit trail events and attachments.
     */
    public function handleGetTicketDetail(Request $request): Response
    {
        $ticketId = (int) $request->query('id', $request->query('ticket_id', 0));
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID parameter is required.'], 400);
        }
        try {
            $ticket = $this->ticketAdminService->getTicketDetail($ticketId);
            if ($ticket === null) {
                return Response::json(['status' => 'error', 'message' => 'Requested ticket not found.'], 404);
            }
            return Response::json([
                'status' => 'success',
                'ticket' => $ticket,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Ticket Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load ticket details.'], 500);
        }
    }
    /**
     * POST /api/admin/tickets/assign
     * Assigns an eligible technician to a ticket.
     */
    public function handleAssignTechnician(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $ticketId = (int) $request->input('ticket_id', 0);
        $technicianId = (int) $request->input('technician_id', 0);
        $notes = $request->input('notes');
        try {
            $result = $this->ticketAdminService->assignTechnician(
                $ticketId,
                $technicianId,
                (int) $admin['user_id'],
                $notes !== null ? (string) $notes : null
            );
            return Response::json($result, 200);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Assign Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to assign technician.'], 500);
        }
    }
    /**
     * POST /api/admin/tickets/reject
     * Rejects a submitted or reopened ticket with a mandatory audit reason.
     */
    public function handleRejectTicket(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $ticketId = (int) $request->input('ticket_id', 0);
        $reason = (string) $request->input('reason', '');
        try {
            $result = $this->ticketAdminService->rejectTicket(
                $ticketId,
                $reason,
                (int) $admin['user_id'],
                (string) ($admin['full_name'] ?? $admin['username'] ?? 'Administrator'),
                (string) ($admin['role_name'] ?? 'ADMIN')
            );
            return Response::json($result, 200);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Reject Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to reject ticket.'], 500);
        }
    }
    /**
     * POST /api/admin/tickets/severity
     * Updates the severity rating of a ticket.
     */
    public function handleUpdateSeverity(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $ticketId = (int) $request->input('ticket_id', 0);
        $severity = strtolower(trim((string) $request->input('severity', '')));
        try {
            $result = $this->ticketAdminService->updateTicketSeverity(
                $ticketId,
                $severity,
                (int) $admin['user_id']
            );
            return Response::json($result, 200);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Update Ticket Severity Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Failed to update ticket severity.'], 500);
        }
    }
    /**
     * POST /api/admin/tickets/comment
     * Records an administrative comment or operational note in the ticket event history.
     */
    public function handleCreateTicketComment(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $ticketId = (int) $request->input('ticket_id', 0);
        $comment = (string) $request->input('comment', '');
        try {
            $result = $this->ticketAdminService->addTicketComment($ticketId, (int) $admin['user_id'], $comment);
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Ticket Comment Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Failed to record administrative note.'], 500);
        }
    }
}
