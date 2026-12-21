<?php
declare(strict_types=1);
namespace App\Domains\Personnel;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use InvalidArgumentException;
use Throwable;
/**
 * Controller handling Admin technician roster, technician workload dossier, and work reports.
 */
class TechnicianController
{
    private TechnicianService $technicianService;
    public function __construct(?TechnicianService $technicianService = null)
    {
        if ($technicianService !== null) {
            $this->technicianService = $technicianService;
        } else {
            $db = Database::getConnection();
            $this->technicianService = new TechnicianService(new TechnicianRepository($db));
        }
    }
    /**
     * GET /api/admin/technicians
     * Returns list of technicians with workload counters.
     */
    public function handleGetTechnicians(Request $request): Response
    {
        try {
            $technicians = $this->technicianService->getTechnicians();
            return Response::json([
                'status' => 'success',
                'technicians' => $technicians,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Technicians Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load technicians list.'], 500);
        }
    }
    /**
     * GET /api/admin/technicians/detail?id={id}
     * Returns full technician dossier including active tickets, visits, completed work, and reassignments.
     */
    public function handleGetTechnicianDetail(Request $request): Response
    {
        try {
            $technicianId = (int) $request->query('id', 0);
            if ($technicianId <= 0) {
                return Response::json(['status' => 'error', 'message' => 'A valid technician ID is required.'], 400);
            }
            $detail = $this->technicianService->getTechnicianDetail($technicianId);
            if (!$detail) {
                return Response::json(['status' => 'error', 'message' => 'Technician not found.'], 404);
            }
            return Response::json([
                'status' => 'success',
                'technician' => $detail['technician'],
                'active_tickets' => $detail['active_tickets'],
                'maintenance_visits' => $detail['maintenance_visits'],
                'completed_tickets' => $detail['completed_tickets'],
                'reassignment_requests' => $detail['reassignment_requests'],
                'workload_summary' => [
                    'active_tickets_count' => count($detail['active_tickets']),
                    'scheduled_visits_count' => count($detail['maintenance_visits']),
                    'completed_repairs_count' => count($detail['completed_tickets']),
                    'reassignment_requests_count' => count($detail['reassignment_requests']),
                ],
            ]);
        } catch (Throwable $e) {
            error_log('Admin Technician Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load technician dossier.'], 500);
        }
    }
    /**
     * GET /api/admin/reports/technician-work?start_date={YYYY-MM-DD}&end_date={YYYY-MM-DD}&technician_id={id}
     * Returns aggregated workload, performance metrics and chronological activity reports by timeframe.
     */
    public function handleGetTechnicianWorkReport(Request $request): Response
    {
        try {
            $startDate = (string) $request->query('start_date', '');
            $endDate = (string) $request->query('end_date', '');
            $techIdParam = $request->query('technician_id');
            $technicianId = ($techIdParam !== null && $techIdParam !== '' && $techIdParam !== 'all') ? (int) $techIdParam : null;
            $report = $this->technicianService->getTechnicianWorkReport($startDate, $endDate, $technicianId);
            return Response::json([
                'status' => 'success',
                'timeframe' => $report['timeframe'],
                'summary' => $report['summary'],
                'technicians' => $report['technicians'],
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Technician Work Report Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to generate technician work report.'], 500);
        }
    }
}
