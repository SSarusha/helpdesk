<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Personnel\TechnicianRepository;
use InvalidArgumentException;
use Throwable;
/**
 * Controller handling Admin review of technician reassignment requests.
 */
class ReassignmentController
{
    private ReassignmentService $reassignmentService;
    public function __construct(?ReassignmentService $reassignmentService = null)
    {
        if ($reassignmentService !== null) {
            $this->reassignmentService = $reassignmentService;
        } else {
            $db = Database::getConnection();
            $reassignRepo = new ReassignmentRepository($db);
            $techRepo = new TechnicianRepository($db);
            $this->reassignmentService = new ReassignmentService($reassignRepo, $techRepo);
        }
    }
    /**
     * GET /api/admin/reassignments
     * Returns technician reassignment requests.
     */
    public function handleGetReassignments(Request $request): Response
    {
        try {
            $status = (string) $request->query('status', 'all');
            $requests = $this->reassignmentService->getReassignmentRequests($status);
            return Response::json([
                'status' => 'success',
                'reassignments' => $requests,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Reassignments Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load reassignment requests.'], 500);
        }
    }
    /**
     * POST /api/admin/reassignments/review
     * Reviews a reassignment request (approve, reject, or close as unrepairable).
     */
    public function handleReviewReassignment(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $requestId = (int) $request->input('request_id', 0);
        $decision = (string) $request->input('decision', '');
        $replacementTechId = $request->input('replacement_technician_id') ? (int) $request->input('replacement_technician_id') : null;
        $notes = $request->input('notes') ? (string) $request->input('notes') : null;
        try {
            $result = $this->reassignmentService->reviewReassignmentRequest(
                $requestId,
                $decision,
                (int) $admin['user_id'],
                $replacementTechId,
                $notes
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Review Reassignment Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to process reassignment review.'], 500);
        }
    }
}
