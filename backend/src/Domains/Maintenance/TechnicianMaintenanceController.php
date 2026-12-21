<?php

declare(strict_types=1);

namespace App\Domains\Maintenance;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

/**
 * Controller handling technician preventive maintenance operations:
 * Listing assigned visits, visit start/completion, adding service jobs per asset,
 * and generating linked follow-up support tickets for unresolved problems.
 */
class TechnicianMaintenanceController
{
    private TechnicianMaintenanceRepository $repository;

    public function __construct(?TechnicianMaintenanceRepository $repository = null)
    {
        if ($repository !== null) {
            $this->repository = $repository;
        } else {
            $db = Database::getConnection();
            $this->repository = new TechnicianMaintenanceRepository($db);
        }
    }

    /**
     * GET /api/technician/maintenance
     * Returns list of scheduled and in-progress maintenance visits for technician.
     */
    public function handleGetMaintenance(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $status = $request->query('status');
            $search = $request->query('search');

            $visits = $this->repository->getVisitsForTechnician(
                (int) $user['user_id'],
                $status !== null && $status !== '' ? (string) $status : null,
                $search !== null && $search !== '' ? (string) $search : null
            );

            return Response::json([
                'status' => 'success',
                'visits' => $visits,
                'count' => count($visits),
            ]);
        } catch (Throwable $e) {
            error_log('Technician Maintenance Visits Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load maintenance visits.'], 500);
        }
    }

    /**
     * GET /api/technician/maintenance/detail?id={id}
     * Returns full visit dossier, attendees, and logged service jobs.
     */
    public function handleGetMaintenanceDetail(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $visitId = (int) $request->query('id', $request->query('visit_id', 0));
        if ($visitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid visit ID is required.'], 400);
        }

        try {
            $detail = $this->repository->getVisitDetail($visitId, (int) $user['user_id']);
            if (!$detail) {
                return Response::json(['status' => 'error', 'message' => 'Maintenance visit not found.'], 404);
            }

            return Response::json([
                'status' => 'success',
                'visit' => $detail['visit'],
                'attendees' => $detail['attendees'],
                'service_jobs' => $detail['service_jobs'],
            ]);
        } catch (Throwable $e) {
            error_log('Technician Maintenance Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load maintenance visit details.'], 500);
        }
    }

    /**
     * POST /api/technician/maintenance/start
     * Starts maintenance visit (sets actual_start_at and in_progress).
     */
    public function handleStartVisit(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $visitId = (int) $request->input('visit_id', 0);
        if ($visitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid visit ID is required.'], 400);
        }

        try {
            $this->repository->startVisit($visitId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'message' => 'Maintenance visit started successfully.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Start Visit Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to start maintenance visit.'], 500);
        }
    }

    /**
     * POST /api/technician/maintenance/complete
     * Concludes maintenance visit (sets actual_end_at and completed).
     */
    public function handleCompleteVisit(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $visitId = (int) $request->input('visit_id', 0);
        if ($visitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid visit ID is required.'], 400);
        }

        try {
            $this->repository->completeVisit($visitId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'message' => 'Maintenance visit completed successfully.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Complete Visit Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to complete maintenance visit.'], 500);
        }
    }

    /**
     * POST /api/technician/maintenance/jobs
     * Logs a service job for an asset during a maintenance visit.
     */
    public function handleCreateServiceJob(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $visitId = (int) $request->input('visit_id', 0);
        $assetId = (int) $request->input('asset_id', 0);

        if ($visitId <= 0 || $assetId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Valid visit ID and asset ID are required.'], 400);
        }

        $serviceTypeIds = (array) $request->input('service_type_ids', []);
        $comments = $request->input('comments') !== null ? (string) $request->input('comments') : null;
        $verifiedCondition = (string) $request->input('verified_condition', 'working');
        $verificationMethod = (string) $request->input('verification_method', 'Physical inspection & functional test');
        $observations = $request->input('observations') !== null ? (string) $request->input('observations') : null;

        try {
            $jobId = $this->repository->addServiceJob(
                $visitId,
                $assetId,
                (int) $user['user_id'],
                $serviceTypeIds,
                $comments,
                $verifiedCondition,
                $verificationMethod,
                $observations
            );

            return Response::json([
                'status' => 'success',
                'message' => 'Preventive service job logged successfully.',
                'job_id' => $jobId,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Create Service Job Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to record service job.'], 500);
        }
    }

    /**
     * POST /api/technician/maintenance/jobs/follow-up-ticket
     * Generates a linked follow-up support ticket from an unresolved service job.
     */
    public function handleCreateFollowUpTicket(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $serviceJobId = (int) $request->input('service_job_id', 0);
        if ($serviceJobId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid service job ID is required.'], 400);
        }

        try {
            $data = [
                'affected_worker_name' => (string) $request->input('affected_worker_name', ''),
                'affected_worker_employee_no' => $request->input('affected_worker_employee_no'),
                'contact_number' => $request->input('contact_number'),
                'problem_details' => (string) $request->input('problem_details', ''),
                'severity' => (string) $request->input('severity', 'medium'),
                'common_problem_id' => $request->input('common_problem_id'),
                'manual_problem_description' => $request->input('manual_problem_description'),
            ];

            $result = $this->repository->createFollowUpTicket($serviceJobId, (int) $user['user_id'], $data);
            return Response::json([
                'status' => 'success',
                'message' => 'Linked follow-up support ticket generated successfully.',
                'ticket_id' => $result['ticket_id'],
                'ticket_number' => $result['ticket_number'],
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Technician Follow-up Ticket Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to generate follow-up ticket.'], 500);
        }
    }

    /**
     * GET /api/technician/service-types
     * Returns list of active service types.
     */
    public function handleGetServiceTypes(Request $request): Response
    {
        try {
            $types = $this->repository->getActiveServiceTypes();
            return Response::json([
                'status' => 'success',
                'service_types' => $types,
            ]);
        } catch (Throwable $e) {
            error_log('Technician Service Types Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load service types.'], 500);
        }
    }
}

