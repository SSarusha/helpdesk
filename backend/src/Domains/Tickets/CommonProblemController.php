<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Assets\AssetRepository;
use Throwable;
/**
 * Shared controller for active common problem categories.
 */
class CommonProblemController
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
     * GET /api/common-problems
     * Returns list of active common problem categories.
     */
    public function handleGetCommonProblems(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            $problems = $this->ticketService->getActiveCommonProblems();
            return Response::json([
                'status' => 'success',
                'common_problems' => $problems,
            ]);
        } catch (Throwable $e) {
            error_log('Get Common Problems Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to retrieve problem types.'], 500);
        }
    }
}
