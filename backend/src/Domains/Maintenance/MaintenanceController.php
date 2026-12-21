<?php
declare(strict_types=1);
namespace App\Domains\Maintenance;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
/**
 * Controller handling Admin scheduled maintenance operations:
 * Scheduled visits, attendance assignment, preventive service jobs, and printable dossiers.
 */
class MaintenanceController
{
    private MaintenanceService $maintenanceService;
    public function __construct(?MaintenanceService $maintenanceService = null)
    {
        if ($maintenanceService !== null) {
            $this->maintenanceService = $maintenanceService;
        } else {
            $db = Database::getConnection();
            $this->maintenanceService = new MaintenanceService(new MaintenanceRepository($db));
        }
    }
    /**
     * GET /api/admin/maintenance
     * Returns scheduled maintenance visits and operational KPI metrics.
     */
    public function handleGetMaintenance(Request $request): Response
    {
        try {
            $status = $request->query('status');
            $orgUnitId = $request->query('org_unit_id');
            $search = $request->query('search');
            $limit = min(max((int) $request->query('limit', 25), 1), 100);
            $offset = max((int) $request->query('offset', 0), 0);
            $page = $this->maintenanceService->getMaintenanceVisitPage(
                $status !== null && $status !== '' ? (string) $status : null,
                $orgUnitId !== null && $orgUnitId !== '' ? (int) $orgUnitId : null,
                $search !== null && $search !== '' ? (string) $search : null,
                $limit,
                $offset
            );
            $kpis = $this->maintenanceService->getMaintenanceKpiSummary();
            return Response::json([
                'status' => 'success',
                'maintenance_visits' => $page['maintenance_visits'],
                'total' => $page['total'],
                'limit' => $limit,
                'offset' => $offset,
                'kpi_summary' => $kpis,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Maintenance Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load maintenance visits.'], 500);
        }
    }
    /**
     * GET /api/admin/maintenance/detail
     * Returns full dossier for a single maintenance visit.
     */
    public function handleGetMaintenanceDetail(Request $request): Response
    {
        $visitId = (int) $request->query('id', $request->query('visit_id', 0));
        if ($visitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid visit ID parameter is required.'], 400);
        }
        try {
            $result = $this->maintenanceService->getMaintenanceVisitDetail($visitId);
            if ($result === null) {
                return Response::json(['status' => 'error', 'message' => 'Requested maintenance visit not found.'], 404);
            }
            return Response::json([
                'status' => 'success',
                'visit' => $result['visit'],
                'attendees' => $result['attendees'],
                'service_jobs' => $result['service_jobs'],
                'linked_tickets' => $result['linked_tickets'],
            ]);
        } catch (Throwable $e) {
            error_log('Admin Maintenance Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load maintenance visit details.'], 500);
        }
    }
    /**
     * POST /api/admin/maintenance
     * Schedules a new maintenance visit.
     */
    public function handleCreateMaintenance(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $orgUnitId = (int) $request->input('org_unit_id', 0);
        $scheduledDate = (string) $request->input('scheduled_date', '');
        $notes = $request->input('notes');
        $attendeeIds = (array) $request->input('attendee_ids', []);
        try {
            $result = $this->maintenanceService->scheduleMaintenanceVisit(
                $orgUnitId,
                (int) $admin['user_id'],
                $scheduledDate,
                $notes !== null ? (string) $notes : null,
                array_map('intval', $attendeeIds)
            );
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Create Maintenance Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to schedule maintenance visit.'], 500);
        }
    }
    /**
     * POST /api/admin/maintenance/update
     * Updates an existing maintenance visit metadata and roster.
     */
    public function handleUpdateMaintenance(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $visitId = (int) $request->input('visit_id', 0);
        $orgUnitId = (int) $request->input('org_unit_id', 0);
        $visitDate = (string) $request->input('visit_date', $request->input('scheduled_date', ''));
        $status = (string) $request->input('status', 'scheduled');
        $notes = $request->input('notes');
        $attendeeIds = (array) $request->input('attendee_ids', []);
        try {
            $result = $this->maintenanceService->updateMaintenanceVisit(
                $visitId,
                $orgUnitId,
                $visitDate,
                $status,
                $notes !== null ? (string) $notes : null,
                array_map('intval', $attendeeIds)
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Update Maintenance Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update maintenance visit.'], 500);
        }
    }
    /**
     * POST /api/admin/maintenance/cancel
     * Cancels an upcoming scheduled maintenance visit with reason.
     */
    public function handleCancelMaintenance(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $visitId = (int) $request->input('visit_id', $request->input('id', 0));
        $reason = (string) $request->input('reason', '');
        try {
            $result = $this->maintenanceService->cancelMaintenanceVisit($visitId, (int) $admin['user_id'], $reason);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Cancel Maintenance Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to cancel maintenance visit.'], 500);
        }
    }
    /**
     * POST /api/admin/maintenance/delete
     * Deletes a maintenance visit safely.
     */
    public function handleDeleteMaintenance(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $visitId = (int) $request->input('visit_id', $request->input('id', 0));
        try {
            $result = $this->maintenanceService->deleteMaintenanceVisit($visitId);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Delete Maintenance Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete maintenance visit.'], 500);
        }
    }
    /**
     * POST /api/admin/maintenance/jobs
     * Adds an itemized hardware service job to a maintenance visit.
     */
    public function handleCreateServiceJob(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $visitId = (int) $request->input('visit_id', 0);
        $assetId = (int) $request->input('asset_id', 0);
        $sectionOrgUnitId = (int) $request->input('section_org_unit_id', 0);
        $comments = $request->input('comments');
        $serviceTypeIds = (array) $request->input('service_type_ids', []);
        $verifiedCondition = $request->input('verified_condition');
        try {
            $result = $this->maintenanceService->addServiceJob(
                $visitId,
                $assetId,
                $sectionOrgUnitId > 0 ? $sectionOrgUnitId : null,
                $comments !== null ? (string) $comments : null,
                array_map('intval', $serviceTypeIds),
                $verifiedCondition !== null && $verifiedCondition !== '' ? (string) $verifiedCondition : null,
                (int) $admin['user_id']
            );
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Create Service Job Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to add service job: ' . $e->getMessage()], 500);
        }
    }
    /**
     * POST /api/admin/maintenance/jobs/delete
     * Removes an individual service job from a maintenance visit.
     */
    public function handleDeleteServiceJob(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $jobId = (int) $request->input('job_id', $request->input('id', 0));
        try {
            $result = $this->maintenanceService->deleteServiceJob($jobId);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('Admin Delete Service Job Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to remove service job.'], 500);
        }
    }
    /**
     * GET /api/admin/service-types
     * Returns list of active maintenance service types.
     */
    public function handleGetServiceTypes(Request $request): Response
    {
        try {
            $types = $this->maintenanceService->getServiceTypes();
            return Response::json([
                'status' => 'success',
                'service_types' => $types,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Service Types Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load service types.'], 500);
        }
    }
}
