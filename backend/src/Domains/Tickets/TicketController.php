<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Assets\AssetRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
/**
 * Controller handling AO/BO (SYSTEM_USER) ticket lifecycle:
 * Ticket submission on behalf of staff, department ticket tracking, resolution review (accept/reopen), and attachment viewing.
 */
class TicketController
{
    private TicketService $ticketService;
    public function __construct(?TicketService $ticketService = null)
    {
        if ($ticketService !== null) {
            $this->ticketService = $ticketService;
        } else {
            $db = Database::getConnection();
            $ticketRepo = new TicketRepository($db);
            $assetRepo = new AssetRepository($db);
            $this->ticketService = new TicketService($ticketRepo, $assetRepo, $db);
        }
    }
    /**
     * GET /api/tickets
     * Returns submitted tickets for the officer's department or role scope.
     */
    public function handleGetTickets(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $role = (string) ($user['role_name'] ?? '');
        $userId = (int) $user['user_id'];
        $limit = max(1, min(100, (int) $request->getQuery('limit', 50)));
        $offset = max(0, (int) $request->getQuery('offset', 0));
        $statusGroup = (string) $request->getQuery('status_group', 'all');
        $searchColumn = (string) $request->getQuery('search_column', '');
        $searchTerm = trim((string) $request->getQuery('search', ''));
        $allowedSearchColumns = ['ticket_number', 'problem', 'asset_serial', 'status', 'affected_worker'];
        if (($searchColumn !== '' && !in_array($searchColumn, $allowedSearchColumns, true))
            || strlen($searchTerm) > 100
            || ($searchTerm !== '' && $searchColumn === '')
        ) {
            return Response::json(['status' => 'error', 'message' => 'Choose a supported ticket search column and a search term up to 100 characters.'], 422);
        }
        if (!in_array($statusGroup, [
            'all',
            'active',
            'resolved',
            'rejected',
            'rejected_department',
            'rejected_admin',
            'waiting_admin',
            'reopened',
        ], true)) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket status group is required.'], 422);
        }
        $rawTicketId = $request->getQuery('ticket_id');
        $ticketId = null;
        if ($rawTicketId !== null && $rawTicketId !== '') {
            if (filter_var($rawTicketId, FILTER_VALIDATE_INT) === false || (int) $rawTicketId <= 0) {
                return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 422);
            }
            $ticketId = (int) $rawTicketId;
        }
        try {
            if ($role === 'SYSTEM_USER') {
                $result = $this->ticketService->getTicketsForDepartment((int) $user['org_unit_id'], $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm);
            } elseif ($role === 'SUBJECT') {
                $result = $this->ticketService->getTicketsForSubmitter($userId, $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm);
            } elseif ($role === 'ADMIN') {
                $result = $this->ticketService->getTicketsForAdmin($limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm);
            } else {
                return Response::json(['status' => 'error', 'message' => 'This account cannot view tickets.'], 403);
            }
            return Response::json([
                'status' => 'success',
                'tickets' => $result['tickets'],
                'has_more' => $result['has_more'],
                'total_count' => $result['total_count'],
                'status_counts' => $result['status_counts'],
            ]);
        } catch (Throwable $e) {
            error_log('Get Tickets Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to retrieve tickets.'], 500);
        }
    }
    /**
     * POST /api/tickets
     * Submits a new support ticket on behalf of an affected worker.
     */
    public function handleCreateTicket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This account cannot submit tickets.'], 403);
        }
        $userId = (int) $user['user_id'];
        $orgUnitId = (int) $user['org_unit_id'];
        try {
            $result = $this->ticketService->submitTicket(
                $userId,
                $orgUnitId,
                $request->getBody(),
                $request->getFiles(),
                $role
            );
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Create Ticket Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to submit ticket.'], 500);
        }
    }
    /**
     * POST /api/tickets/update
     * Updates a ticket before it enters department/admin processing.
     */
    public function handleUpdateTicket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'SUBJECT'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This account cannot edit tickets.'], 403);
        }
        try {
            return Response::json($this->ticketService->updateTicket(
                (int) $user['user_id'],
                (int) $user['org_unit_id'],
                $request->getBody()
            ));
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Update Ticket Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update ticket.'], 500);
        }
    }
    /**
     * POST /api/tickets/delete
     * Hides a ticket before it enters department/admin processing.
     */
    public function handleDeleteTicket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (!in_array(($user['role_name'] ?? ''), ['SYSTEM_USER', 'SUBJECT'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This account cannot delete tickets.'], 403);
        }
        $ticketId = filter_var($request->get('ticket_id'), FILTER_VALIDATE_INT);
        if ($ticketId === false || $ticketId < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket is required.'], 422);
        }
        try {
            return Response::json($this->ticketService->deleteTicket((int) $user['user_id'], (int) $ticketId));
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Delete Ticket Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete ticket.'], 500);
        }
    }
    /**
     * POST /api/tickets/review
     * Reviews technician resolution summary (accepts and closes ticket, or reopens with reason).
     */
    public function handleReviewResolution(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (!in_array(($user['role_name'] ?? ''), ['SYSTEM_USER', 'SUBJECT'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This account cannot review ticket resolutions.'], 403);
        }
        $userId = (int) $user['user_id'];
        $ticketId = (int) $request->get('ticket_id', 0);
        $action = trim((string) $request->get('action', ''));
        $reason = trim((string) $request->get('reason', ''));
        if ($ticketId <= 0 || !in_array($action, ['accept', 'reopen'], true)) {
            return Response::json(['status' => 'error', 'message' => 'Invalid ticket or review action.'], 400);
        }
        try {
            $result = $this->ticketService->reviewResolution(
                $userId,
                (int) $user['org_unit_id'],
                $ticketId,
                $action,
                $reason,
                (string) ($user['full_name'] ?? $user['username'] ?? 'AO/BO')
            );
            return Response::json([
                'status' => 'success',
                'message' => $result['message'],
                'ticket_status' => $result['status'],
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Review Resolution Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to complete review.'], 500);
        }
    }

    /**
     * POST /api/tickets/reopen
     * Reopen a resolved or closed ticket when an issue recurs or remains unresolved.
     */
    public function handleReopenTicket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $userId = (int) $user['user_id'];
        $ticketId = (int) $request->input('ticket_id', 0);
        $reason = trim((string) $request->input('reason', $request->input('reopen_reason', '')));
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }
        if ($reason === '') {
            return Response::json(['status' => 'error', 'message' => 'A reason explaining why the issue persists is required.'], 422);
        }
        try {
            $result = $this->ticketService->reviewResolution(
                $userId,
                (int) ($user['org_unit_id'] ?? 0),
                $ticketId,
                'reopen',
                $reason,
                (string) ($user['full_name'] ?? $user['username'] ?? 'Officer')
            );
            return Response::json([
                'status' => 'success',
                'message' => $result['message'] ?? 'Ticket reopened successfully.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Reopen Ticket Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to reopen ticket.'], 500);
        }
    }
    /**
     * POST /api/tickets/department-review
     * AO/BO review for departmental tickets submitted by branch staff.
     */
    public function handleDepartmentReview(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (($user['role_name'] ?? '') !== 'SYSTEM_USER') {
            return Response::json(['status' => 'error', 'message' => 'Only AO/BO accounts can review department tickets.'], 403);
        }
        $ticketId = (int) $request->get('ticket_id', 0);
        $action = trim((string) $request->get('action', ''));
        $reason = trim((string) $request->get('reason', ''));
        if ($ticketId <= 0 || !in_array($action, ['accept', 'reject'], true)) {
            return Response::json(['status' => 'error', 'message' => 'Invalid ticket or department review action.'], 400);
        }
        try {
            $result = $this->ticketService->reviewDepartmentTicket(
                (int) $user['user_id'],
                (int) $user['org_unit_id'],
                $ticketId,
                $action,
                $reason
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Department Ticket Review Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to review this department ticket.'], 500);
        }
    }
    /**
     * GET /api/attachments?id={id}
     * Download secure ticket attachment.
     */
    public function handleGetAttachment(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $id = (int) ($request->getQuery('id') ?? $request->getQuery('attachment_id') ?? 0);
        if ($id <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Attachment ID required.'], 400);
        }
        try {
            $userId = (int) $user['user_id'];
            $orgUnitId = (int) $user['org_unit_id'];
            $file = $this->ticketService->getAttachmentDownload(
                $id,
                $userId,
                $orgUnitId,
                (string) ($user['role_name'] ?? '')
            );
            return Response::file($file['file_path'], $file['mime_type'], $file['file_name']);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            error_log('Get Attachment Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Could not retrieve file.'], 500);
        }
    }

    /**
     * POST /api/tickets/dispatch-device
     * Records physical equipment dispatch by AO/BO or department staff.
     */
    public function handleDispatchDevice(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        $carrierName = trim((string) $request->input('carrier_name', ''));
        if ($carrierName === '') {
            return Response::json(['status' => 'error', 'message' => 'Carrier name (person transporting the equipment) is required.'], 422);
        }

        try {
            $data = [
                'carrier_name' => $carrierName,
                'carrier_contact' => (string) $request->input('carrier_contact', ''),
                'handed_over_by_name' => (string) $request->input('handed_over_by_name', $user['full_name'] ?? ''),
                'handed_over_by_employee_no' => (string) $request->input('handed_over_by_employee_no', $user['employee_number'] ?? ''),
                'notes' => (string) $request->input('notes', ''),
            ];

            $handoverId = $this->ticketService->dispatchDevice($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Equipment dispatched successfully. Ticket updated to Device In Transit.',
                'handover_id' => $handoverId,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Dispatch Device Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to record equipment dispatch.'], 500);
        }
    }

    /**
     * POST /api/tickets/confirm-collected
     * Records AO/BO collection verification, closing or reopening the ticket based on device condition.
     */
    public function handleConfirmCollected(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        $workingInput = $request->input('is_working');
        if (!is_bool($workingInput) && !is_string($workingInput) && !is_int($workingInput)) {
            return Response::json(['status' => 'error', 'message' => 'Select the device operational status.'], 422);
        }
        $isWorking = filter_var($workingInput, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($isWorking === null) {
            return Response::json(['status' => 'error', 'message' => 'Select the device operational status.'], 422);
        }

        try {
            $data = [
                'collector_name' => (string) $request->input(
                    'collector_name',
                    $request->input('received_by_name', $user['full_name'] ?? '')
                ),
                'collector_employee_no' => (string) $request->input(
                    'collector_employee_no',
                    $request->input('received_by_employee_no', $user['employee_number'] ?? '')
                ),
                'notes' => (string) $request->input('notes', 'Equipment received back at department and confirmed working.'),
                'is_working' => $isWorking,
            ];

            $this->ticketService->confirmCollected(
                $ticketId,
                (int) $user['user_id'],
                $data,
                (string) ($user['role_name'] ?? ''),
                (int) ($user['org_unit_id'] ?? 0)
            );
            return Response::json([
                'status' => 'success',
                'message' => $isWorking
                    ? 'Device collected and confirmed working. Ticket closed.'
                    : 'Device collected but still defective. Ticket reopened for further repair.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Confirm Collected Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to confirm equipment collection.'], 500);
        }
    }

    /**
     * GET /api/tickets/handover-docket
     * Returns printable equipment dispatch docket data.
     */
    public function handleGetHandoverDocket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }

        $ticketId = (int) ($request->getQuery('ticket_id') ?? $request->getQuery('id') ?? 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $docket = $this->ticketService->getHandoverDocket($ticketId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'docket' => $docket,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            error_log('Get Handover Docket Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to generate handover docket.'], 500);
        }
    }

    /**
     * POST /api/tickets/comment
     * Posts an audit comment or operational update to a ticket.
     */
    public function handleAddComment(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $ticketId = filter_var($request->input('ticket_id'), FILTER_VALIDATE_INT);
        $comment = trim((string) $request->input('comment'));
        if ($ticketId === false || $ticketId < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 422);
        }
        if (mb_strlen($comment) < 3 || mb_strlen($comment) > 2000) {
            return Response::json(['status' => 'error', 'message' => 'Comment must be between 3 and 2000 characters.'], 422);
        }
        try {
            $result = $this->ticketService->addComment(
                (int) $ticketId,
                (int) $user['user_id'],
                (string) ($user['role_name'] ?? ''),
                (int) ($user['org_unit_id'] ?? 0),
                $comment
            );
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            error_log('Ticket Comment Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to record comment.'], 500);
        }
    }
}
