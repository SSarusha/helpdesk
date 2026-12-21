<?php

declare(strict_types=1);

namespace App\Domains\Overview;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Throwable;

class OverviewController
{
    private OverviewService $overviewService;

    public function __construct(?OverviewService $overviewService = null)
    {
        if ($overviewService !== null) {
            $this->overviewService = $overviewService;
        } else {
            $db = Database::getConnection();
            $this->overviewService = new OverviewService(new OverviewRepository($db));
        }
    }

    /**
     * GET /api/admin/overview
     * Returns top-level KPI metrics and default 14-day timeline breakdown.
     */
    public function handleGetOverview(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $data = $this->overviewService->getOverview();
            return Response::json([
                'status' => 'success',
                'overview' => $data,
            ]);
        } catch (Throwable $e) {
            error_log('Overview Metrics Controller Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Failed to calculate metrics.'], 500);
        }
    }

    /**
     * GET /api/admin/overview/analytics?days={n}
     * Returns custom timeline analytics for the administrative dashboard.
     */
    public function handleGetOverviewAnalytics(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $days = (int) $request->getQuery('days', 14);

        try {
            $analytics = $this->overviewService->getOverviewAnalytics($days);
            return Response::json([
                'status' => 'success',
                'analytics' => $analytics,
            ]);
        } catch (Throwable $e) {
            error_log('Overview Analytics Controller Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Failed to fetch analytics.'], 500);
        }
    }
}

