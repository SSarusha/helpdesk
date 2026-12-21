<?php

declare(strict_types=1);

namespace App\Domains\Tickets;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

/**
 * Controller handling technician ticket operations:
 * Listing assigned tickets, viewing ticket detail dossier, acknowledging assignment,
 * starting work session timer, logging handovers, managing repair dependencies,
 * submitting reassignment requests, and recording resolution with verified condition.
 */
class TechnicianTicketController
{
    private TechnicianTicketService $service;

    public function __construct(?TechnicianTicketService $service = null)
    {
        if ($service !== null) {
            $this->service = $service;
        } else {
            $db = Database::getConnection();
            $repo = new TechnicianTicketRepository($db);
            $this->service = new TechnicianTicketService($repo);
        }
    }

    /**
     * GET /api/technician/tickets
     * Returns list of tickets assigned to the signed-in technician.
     */
    public function handleGetTickets(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $status = $request->query('status');
            $search = $request->query('search');

            $tickets = $this->service->getTicketsForTechnician(
                (int) $user['user_id'],
                $status !== null && $status !== '' ? (string) $status : null,
                $search !== null && $search !== '' ? (string) $search : null
            );

            return Response::json([
                'status' => 'success',
                'tickets' => $tickets,
                'count' => count($tickets),
            ]);
        } catch (Throwable $e) {
            error_log('Technician Tickets Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load assigned tickets.'], 500);
        }
    }

    /**
     * GET /api/technician/tickets/detail?id={id}
     * Returns complete ticket dossier including asset, timeline events, handovers, and dependencies.
     */
    public function handleGetTicketDetail(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->query('id', $request->query('ticket_id', 0));
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $detail = $this->service->getTicketDetail($ticketId, (int) $user['user_id']);
            if (!$detail) {
                return Response::json(['status' => 'error', 'message' => 'Ticket not found or access denied.'], 404);
            }

            return Response::json([
                'status' => 'success',
                'ticket' => $detail['ticket'],
                'assignment' => $detail['assignment'],
                'events' => $detail['events'],
                'handovers' => $detail['handovers'],
                'latest_handover' => !empty($detail['handovers']) ? $detail['handovers'][count($detail['handovers']) - 1] : null,
                'dependencies' => $detail['dependencies'],
                'attachments' => $detail['attachments'],
                'reassignments' => $detail['reassignments'],
                'condition_history' => $detail['condition_history'],
                'inspections' => $detail['inspections'] ?? [],
                'remote_sessions' => $detail['remote_sessions'] ?? [],
            ]);
        } catch (Throwable $e) {
            error_log('Technician Ticket Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load ticket details.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/acknowledge
     * Acknowledges ticket assignment.
     */
    public function handleAcknowledge(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $this->service->acknowledgeAssignment($ticketId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'message' => 'Ticket assignment acknowledged successfully.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Acknowledge Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to acknowledge assignment.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/start-work
     * Records work session start time and transitions ticket to in_progress.
     */
    public function handleStartWork(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $this->service->startWork($ticketId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'message' => 'Diagnostic and repair session started.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Start Work Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to start work session.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/accept
     * Accepts assignment and immediately begins active work session in a single step.
     */
    public function handleAcceptAssignment(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $this->service->startWork($ticketId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'message' => 'Ticket assignment accepted and active work session commenced.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Accept Assignment Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to accept ticket assignment.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/reassign
     * Submits reassignment request with reason.
     */
    public function handleRequestReassignment(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        $reason = (string) $request->input('reason', '');
        $propTechParam = $request->input('proposed_technician_id');
        $propTechId = ($propTechParam !== null && $propTechParam !== '') ? (int) $propTechParam : null;

        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $requestId = $this->service->requestReassignment($ticketId, (int) $user['user_id'], $reason, $propTechId);
            return Response::json([
                'status' => 'success',
                'message' => 'Reassignment request submitted for administrative review.',
                'request_id' => $requestId,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Reassign Request Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to submit reassignment request.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/handover
     * Records inward or outward equipment handover.
     */
    public function handleRecordHandover(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $data = [
                'handover_type' => (string) $request->input('handover_type', 'inward'),
                'handed_over_by_name' => (string) $request->input('handed_over_by_name', ''),
                'handed_over_by_employee_no' => $request->input('handed_over_by_employee_no'),
                'received_by_name' => (string) $request->input('received_by_name', ''),
                'received_by_employee_no' => $request->input('received_by_employee_no'),
                'device_condition' => (string) $request->input('device_condition', ''),
                'notes' => $request->input('notes'),
                'recipient_acknowledged' => (bool) $request->input('recipient_acknowledged', false),
            ];

            $handoverId = $this->service->recordHandover($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Equipment handover recorded successfully.',
                'handover_id' => $handoverId,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Handover Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to record equipment handover.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/dependency
     * Records or updates repair dependencies (parts / external vendor).
     */
    public function handleRecordDependency(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $data = [
                'dependency_id' => $request->input('dependency_id'),
                'dependency_type' => (string) $request->input('dependency_type', 'parts'),
                'description' => (string) $request->input('description', ''),
                'vendor_name' => $request->input('vendor_name'),
                'reference_number' => $request->input('reference_number'),
                'dependency_status' => (string) $request->input('dependency_status', 'open'),
            ];

            $dependencyId = $this->service->recordDependency($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Repair dependency recorded successfully.',
                'dependency_id' => $dependencyId,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Dependency Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to record repair dependency.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/resolve
     * Resolves ticket, stops timer, updates asset condition and condition history.
     */
    public function handleResolveTicket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $data = [
                'resolution_summary' => (string) $request->input('resolution_summary', ''),
                'repair_outcome' => (string) $request->input('repair_outcome', 'successful'),
                'verified_condition' => (string) $request->input('verified_condition', 'working'),
                'verification_method' => (string) $request->input('verification_method', 'Physical diagnostic testing'),
                'observations' => (string) $request->input('observations', ''),
            ];

            $this->service->resolveTicket($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Ticket resolved and asset condition verified successfully.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Resolve Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to resolve ticket.'], 500);
        }
    }

    /**
     * GET /api/technician/overview
     * Returns KPI counts and active session info for signed-in technician.
     */
    public function handleGetOverview(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $summary = $this->service->getOverviewSummary((int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'summary' => $summary,
            ]);
        } catch (Throwable $e) {
            error_log('Technician Overview Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load technician overview.'], 500);
        }
    }

    /**
     * GET /api/technician/reassignments
     * Returns list of reassignment requests submitted by signed-in technician.
     */
    public function handleGetReassignments(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $reassignments = $this->service->getReassignments((int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'reassignments' => $reassignments,
            ]);
        } catch (Throwable $e) {
            error_log('Technician Reassignments Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load reassignment requests.'], 500);
        }
    }

    /**
     * GET /api/technician/peers
     * Returns eligible peer technicians for reassignment proposal.
     */
    public function handleGetPeers(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $peers = $this->service->getPeerTechnicians((int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'peers' => $peers,
            ]);
        } catch (Throwable $e) {
            error_log('Technician Peers Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load peer technicians.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/inspections/create
     * Records a new diagnostic or on-site inspection.
     */
    public function handleCreateInspection(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        $data = [
            'inspection_type' => (string) $request->input('inspection_type', 'on_site'),
            'location_name' => $request->input('location_name'),
            'observed_condition' => (string) $request->input('observed_condition', 'faulty'),
            'findings' => (string) $request->input('findings', ''),
            'comments' => $request->input('comments'),
            'inspected_at' => $request->input('inspected_at'),
        ];

        try {
            $inspectionId = $this->service->recordInspection($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Inspection recorded successfully.',
                'inspection_id' => $inspectionId,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Record Inspection Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to record inspection.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/inspections/comment
     * Appends an immutable comment / follow-up note to an inspection.
     */
    public function handleAddInspectionComment(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $inspectionId = (int) $request->input('inspection_id', 0);
        $ticketId = (int) $request->input('ticket_id', 0);
        $commentText = (string) $request->input('comment', $request->input('note_text', ''));

        if ($inspectionId <= 0 || $ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Inspection ID and ticket ID are required.'], 400);
        }

        try {
            $noteId = $this->service->addInspectionComment($inspectionId, $ticketId, (int) $user['user_id'], $commentText);
            return Response::json([
                'status' => 'success',
                'message' => 'Inspection note added successfully.',
                'note_id' => $noteId,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Add Inspection Comment Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to add inspection comment.'], 500);
        }
    }

    /**
     * GET /api/technician/tickets/inspections
     * Retrieves all inspections and comments for a ticket.
     */
    public function handleGetInspections(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->query('ticket_id', $request->query('id', 0));
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        if (!$this->canUserAccessTicket($ticketId, $user)) {
            return Response::json(['status' => 'error', 'message' => 'Access denied to this ticket.'], 403);
        }

        try {
            $inspections = $this->service->getTicketInspections($ticketId);
            return Response::json([
                'status' => 'success',
                'inspections' => $inspections,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Get Ticket Inspections Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load ticket inspections.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/inspection-start
     * Begins an on-site or diagnostic inspection and updates ticket status to 'under_inspection'.
     */
    public function handleStartInspection(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        $findings = trim((string) $request->input('findings', 'Diagnostic inspection initiated.'));
        if ($findings === '') {
            $findings = 'Diagnostic inspection initiated.';
        }

        try {
            $data = [
                'inspection_type' => (string) $request->input('inspection_type', 'on_site'),
                'location_name' => (string) $request->input('location_name', ''),
                'observed_condition' => (string) $request->input('observed_condition', 'faulty'),
                'findings' => $findings,
                'comments' => (string) $request->input('comments', ''),
                'inspected_at' => (string) $request->input('inspected_at', date('Y-m-d H:i:s')),
                'set_under_inspection' => true,
            ];

            $inspectionId = $this->service->recordInspection($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Inspection started. Ticket status updated to Under Inspection.',
                'inspection_id' => $inspectionId,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Start Inspection Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to start inspection.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/inspection-end
     * Ends the active inspection phase and transitions ticket back to 'in_progress'.
     */
    public function handleEndInspection(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        $summary = (string) $request->input('summary', $request->input('notes', ''));

        try {
            $this->service->endInspection($ticketId, (int) $user['user_id'], $summary);
            return Response::json([
                'status' => 'success',
                'message' => 'Inspection completed. Ticket returned to In Progress.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('End Inspection Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to conclude inspection.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/request-handover
     * Requests equipment handover to the workshop and updates ticket status to 'handover_requested'.
     */
    public function handleRequestHandover(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $data = [
                'reason' => (string) $request->input('reason', $request->input('notes', '')),
                'device_condition' => (string) $request->input('device_condition', 'Requires workshop bench repair'),
                'expected_recipient_name' => (string) $request->input('destination', $request->input('expected_recipient_name', 'GMR Office ICT Branch')),
            ];

            $handoverId = $this->service->requestHandover($ticketId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Equipment handover requested. The department officers have been notified to arrange physical dispatch.',
                'handover_id' => $handoverId,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Request Handover Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to request equipment handover.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/confirm-device-received
     * Confirms device has arrived at the ICT workshop.
     * Allowed for assigned TECHNICIAN or ADMIN/SUPER_ADMIN.
     */
    public function handleConfirmDeviceReceived(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $notes = (string) $request->input('receipt_notes', $request->input('condition_notes', ''));
            $data = [
                'received_by_name' => (string) $request->input('received_by_name', $user['full_name'] ?? 'Workshop Staff'),
                'received_by_employee_no' => (string) $request->input('received_by_employee_no', ''),
                'receipt_notes' => $notes,
            ];

            $userRole = (string) ($user['role_name'] ?? 'TECHNICIAN');
            $this->service->confirmDeviceReceived($ticketId, (int) $user['user_id'], $data, $userRole);

            return Response::json([
                'status' => 'success',
                'message' => 'Equipment receipt confirmed at workshop. Ticket updated to Device Received.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Confirm Device Received Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to confirm device receipt.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/mark-ready-to-collect
     * Marks workshop repair complete; transitions ticket to 'ready_to_collect' and notifies AO/BO.
     */
    public function handleMarkReadyToCollect(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        try {
            $data = [
                'resolution_summary' => (string) $request->input('resolution_summary', ''),
                'verified_condition' => (string) $request->input('verified_condition', 'working'),
                'verification_method' => (string) $request->input('verification_method', 'Physical bench diagnostic testing'),
                'observations' => (string) $request->input('observations', ''),
            ];

            $this->service->markReadyToCollect($ticketId, (int) $user['user_id'], $data);

            return Response::json([
                'status' => 'success',
                'message' => 'Repair complete and verified. Department officers notified to collect the device.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Mark Ready To Collect Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to mark device ready for collection.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/remote-session/start
     * Start a remote assistance session (AnyDesk, TeamViewer, RDP).
     */
    public function handleStartRemoteSession(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->input('ticket_id', 0);
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        $toolName = trim((string) $request->input('tool_name', 'AnyDesk'));
        $sessionCode = trim((string) $request->input('session_code', ''));
        $notes = trim((string) $request->input('session_notes', $request->input('notes', '')));

        try {
            $session = $this->service->startRemoteSession($ticketId, (int) $user['user_id'], [
                'tool_name' => $toolName !== '' ? $toolName : 'AnyDesk',
                'session_code' => $sessionCode !== '' ? $sessionCode : null,
                'session_notes' => $notes !== '' ? $notes : null,
            ]);

            return Response::json([
                'status' => 'success',
                'message' => "Remote assistance session via {$session['tool_name']} initiated.",
                'session' => $session,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Start Remote Session Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to start remote assistance session.'], 500);
        }
    }

    /**
     * POST /api/technician/tickets/remote-session/end
     * Conclude a remote assistance session and record outcome.
     */
    public function handleEndRemoteSession(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $sessionId = (int) $request->input('session_id', 0);
        if ($sessionId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid session ID is required.'], 400);
        }

        $outcome = (string) $request->input('outcome', 'resolved');
        $notes = trim((string) $request->input('session_notes', $request->input('notes', '')));

        try {
            $session = $this->service->endRemoteSession($sessionId, (int) $user['user_id'], [
                'outcome' => $outcome,
                'session_notes' => $notes !== '' ? $notes : null,
            ]);

            return Response::json([
                'status' => 'success',
                'message' => 'Remote session concluded successfully.',
                'session' => $session,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('End Remote Session Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to conclude remote assistance session.'], 500);
        }
    }

    /**
     * GET /api/technician/tickets/remote-sessions?ticket_id=123
     * Retrieve remote assistance sessions for a ticket.
     */
    public function handleGetRemoteSessions(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $ticketId = (int) $request->query('ticket_id', $request->query('id', 0));
        if ($ticketId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid ticket ID is required.'], 400);
        }

        if (!$this->canUserAccessTicket($ticketId, $user)) {
            return Response::json(['status' => 'error', 'message' => 'Access denied to this ticket.'], 403);
        }

        try {
            $sessions = $this->service->getRemoteSessions($ticketId);
            return Response::json([
                'status' => 'success',
                'remote_sessions' => $sessions,
            ]);
        } catch (Throwable $e) {
            error_log('Get Remote Sessions Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load remote sessions.'], 500);
        }
    }

    /**
     * Check whether the authenticated user has permission to view ticket details/inspections/remote sessions.
     */
    private function canUserAccessTicket(int $ticketId, array $user): bool
    {
        $role = (string) ($user['role_name'] ?? '');
        if (in_array($role, ['ADMIN', 'SUPER_ADMIN'], true)) {
            return true;
        }

        $userId = (int) ($user['user_id'] ?? 0);
        $orgUnitId = (int) ($user['org_unit_id'] ?? 0);
        $db = Database::getConnection();

        // 1. If user is TECHNICIAN, allow if ticket exists
        if ($role === 'TECHNICIAN') {
            $stmt = $db->prepare("
                SELECT 1 FROM TICKET
                WHERE ticket_id = :tid AND deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute([':tid' => $ticketId]);
            return (bool) $stmt->fetch();
        }

        // 2. If user is SYSTEM_USER or SUBJECT, verify ticket belongs to user or org unit
        $stmt = $db->prepare("
            SELECT t.submitted_by, u.org_unit_id
            FROM TICKET t
            LEFT JOIN APP_USER u ON u.user_id = t.submitted_by
            WHERE t.ticket_id = :tid AND t.deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([':tid' => $ticketId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        if ((int) $row['submitted_by'] === $userId || (int) $row['org_unit_id'] === $orgUnitId) {
            return true;
        }

        if ($orgUnitId > 0 && !empty($row['org_unit_id'])) {
            $hStmt = $db->prepare("
                SELECT 1 FROM ORG_UNIT 
                WHERE (org_unit_id = :user_unit AND parent_org_unit_id = :ticket_unit)
                   OR (org_unit_id = :ticket_unit2 AND parent_org_unit_id = :user_unit2)
                LIMIT 1
            ");
            $hStmt->execute([
                ':user_unit' => $orgUnitId,
                ':ticket_unit' => (int) $row['org_unit_id'],
                ':ticket_unit2' => (int) $row['org_unit_id'],
                ':user_unit2' => $orgUnitId,
            ]);
            return (bool) $hStmt->fetch();
        }

        return false;
    }
}

