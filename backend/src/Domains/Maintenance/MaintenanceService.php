<?php
declare(strict_types=1);
namespace App\Domains\Maintenance;
use InvalidArgumentException;
use RuntimeException;
/**
 * Service orchestrating scheduled preventive maintenance visits, attendance rosters, and service job lifecycles.
 */
class MaintenanceService
{
    private MaintenanceRepository $maintenanceRepository;
    public function __construct(MaintenanceRepository $maintenanceRepository)
    {
        $this->maintenanceRepository = $maintenanceRepository;
    }
    /**
     * Schedule a new maintenance visit for an organizational unit.
     *
     * @param int $orgUnitId
     * @param int $scheduledBy
     * @param string $scheduledDate
     * @param string|null $notes
     * @param array<int> $attendeeUserIds
     * @return array{status: string, message: string, visit_id: int}
     */
    public function scheduleMaintenanceVisit(
        int $orgUnitId,
        int $scheduledBy,
        string $scheduledDate,
        ?string $notes = null,
        array $attendeeUserIds = []
    ): array {
        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('Please select a valid organizational unit location.');
        }
        if ($scheduledBy <= 0) {
            throw new InvalidArgumentException('A valid admin user ID is required.');
        }
        $cleanDate = trim($scheduledDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate)) {
            throw new InvalidArgumentException('Scheduled date must be in YYYY-MM-DD format.');
        }
        $visitId = $this->maintenanceRepository->createMaintenanceVisit(
            $orgUnitId,
            $scheduledBy,
            $cleanDate,
            $notes ? trim($notes) : null,
            $attendeeUserIds
        );
        return [
            'status' => 'success',
            'message' => 'Maintenance visit scheduled successfully.',
            'visit_id' => $visitId,
        ];
    }
    /**
     * Retrieve scheduled maintenance visits with optional filters.
     *
     * @param string|null $status Status filter
     * @param int|null $orgUnitId Location Organization Unit ID
     * @param string|null $search Search keyword
     * @return array<int, array<string, mixed>>
     */
    public function getMaintenanceVisits(?string $status = null, ?int $orgUnitId = null, ?string $search = null): array
    {
        return $this->maintenanceRepository->getMaintenanceVisits($status, $orgUnitId, $search);
    }

    public function getMaintenanceVisitPage(?string $status, ?int $orgUnitId, ?string $search, int $limit, int $offset): array
    {
        return [
            'maintenance_visits' => $this->maintenanceRepository->getMaintenanceVisits($status, $orgUnitId, $search, $limit, $offset),
            'total' => $this->maintenanceRepository->countMaintenanceVisits($status, $orgUnitId, $search),
        ];
    }
    /**
     * Retrieve maintenance operations KPI summary metrics.
     *
     * @return array{total_visits: int, scheduled_count: int, in_progress_count: int, completed_count: int, total_jobs_serviced: int}
     */
    public function getMaintenanceKpiSummary(): array
    {
        return $this->maintenanceRepository->getMaintenanceKpiSummary();
    }
    /**
     * Retrieve single maintenance visit dossier with service jobs and tickets.
     *
     * @param int $visitId Visit ID
     * @return array<string, mixed>|null
     */
    public function getMaintenanceVisitDetail(int $visitId): ?array
    {
        if ($visitId <= 0) {
            throw new InvalidArgumentException('A valid visit ID is required.');
        }
        return $this->maintenanceRepository->getMaintenanceVisitDetail($visitId);
    }
    /**
     * Cancel an upcoming scheduled maintenance visit.
     *
     * @param int $visitId Visit ID
     * @param int $adminId Admin User ID
     * @param string $reason Cancellation reason
     * @return array{status: string, message: string}
     */
    public function cancelMaintenanceVisit(int $visitId, int $adminId, string $reason): array
    {
        if ($visitId <= 0) {
            throw new InvalidArgumentException('A valid visit ID is required.');
        }
        if ($adminId <= 0) {
            throw new InvalidArgumentException('A valid admin user ID is required.');
        }
        $cleanReason = trim($reason);
        if (strlen($cleanReason) < 5) {
            throw new InvalidArgumentException('Please provide a substantive cancellation reason (at least 5 characters).');
        }
        $success = $this->maintenanceRepository->cancelMaintenanceVisit($visitId, $cleanReason);
        if (!$success) {
            throw new RuntimeException('Unable to cancel visit. It may not exist or is no longer in scheduled status.');
        }
        return [
            'status' => 'success',
            'message' => 'Maintenance visit cancelled successfully.',
        ];
    }
    /**
     * Update an existing maintenance visit and its attendees roster.
     *
     * @param int $visitId Visit ID
     * @param int $orgUnitId Location Organization Unit ID
     * @param string $visitDate Scheduled Date YYYY-MM-DD
     * @param string $status Visit status ('scheduled', 'in_progress', 'completed', 'cancelled')
     * @param string|null $notes Scope notes
     * @param array<int> $attendeeUserIds Attending technician user IDs
     * @return array{status: string, message: string}
     */
    public function updateMaintenanceVisit(
        int $visitId,
        int $orgUnitId,
        string $visitDate,
        string $status,
        ?string $notes = null,
        array $attendeeUserIds = []
    ): array {
        if ($visitId <= 0) {
            throw new InvalidArgumentException('A valid visit ID is required.');
        }
        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('A valid target operating facility is required.');
        }
        $cleanDate = trim($visitDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate)) {
            throw new InvalidArgumentException('Scheduled date must be in YYYY-MM-DD format.');
        }
        $allowedStatuses = ['scheduled', 'in_progress', 'completed', 'cancelled'];
        if (!in_array($status, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Invalid visit status provided.');
        }
        $this->maintenanceRepository->updateMaintenanceVisit(
            $visitId,
            $orgUnitId,
            $cleanDate,
            $status,
            $notes !== null ? trim($notes) : null,
            array_map('intval', $attendeeUserIds)
        );
        return [
            'status' => 'success',
            'message' => 'Maintenance visit updated successfully.',
        ];
    }
    /**
     * Delete an unneeded maintenance visit.
     *
     * @param int $visitId Visit ID
     * @return array{status: string, message: string}
     */
    public function deleteMaintenanceVisit(int $visitId): array
    {
        if ($visitId <= 0) {
            throw new InvalidArgumentException('A valid visit ID is required.');
        }
        $this->maintenanceRepository->deleteMaintenanceVisit($visitId);
        return [
            'status' => 'success',
            'message' => 'Maintenance visit deleted successfully.',
        ];
    }
    /**
     * Add a service job for a specific hardware asset under a maintenance visit.
     *
     * @param int $visitId Visit ID
     * @param int $assetId Asset ID
     * @param int|null $sectionOrgUnitId Deployed Section ID
     * @param string|null $comments Comments / findings
     * @param array<int> $serviceTypeIds Applied service types
     * @param string|null $verifiedCondition Condition verification ('working', 'faulty', 'beyond_repair', 'unknown')
     * @param int|null $verifiedBy User ID verifying condition
     * @return array{status: string, message: string, job_id: int}
     */
    public function addServiceJob(
        int $visitId,
        int $assetId,
        ?int $sectionOrgUnitId = null,
        ?string $comments = null,
        array $serviceTypeIds = [],
        ?string $verifiedCondition = null,
        ?int $verifiedBy = null
    ): array {
        if ($visitId <= 0) {
            throw new InvalidArgumentException('A valid visit ID is required.');
        }
        if ($assetId <= 0) {
            throw new InvalidArgumentException('A valid equipment asset ID is required.');
        }
        if ($verifiedCondition !== null) {
            if ($verifiedCondition === 'beyond_repair') {
                $verifiedCondition = 'unrepairable';
            }
            if (!in_array($verifiedCondition, ['working', 'faulty', 'unrepairable', 'unknown'], true)) {
                throw new InvalidArgumentException('Invalid verified condition value provided.');
            }
        }
        $jobId = $this->maintenanceRepository->addServiceJob(
            $visitId,
            $assetId,
            $sectionOrgUnitId && $sectionOrgUnitId > 0 ? $sectionOrgUnitId : null,
            $comments !== null ? trim($comments) : null,
            array_map('intval', $serviceTypeIds),
            $verifiedCondition,
            $verifiedBy
        );
        return [
            'status' => 'success',
            'message' => 'Hardware service job added successfully.',
            'job_id' => $jobId,
        ];
    }
    /**
     * Remove an individual service job from a maintenance visit.
     *
     * @param int $jobId Service Job ID
     * @return array{status: string, message: string}
     */
    public function deleteServiceJob(int $jobId): array
    {
        if ($jobId <= 0) {
            throw new InvalidArgumentException('A valid service job ID is required.');
        }
        $this->maintenanceRepository->deleteServiceJob($jobId);
        return [
            'status' => 'success',
            'message' => 'Service job removed successfully.',
        ];
    }
    /**
     * Retrieve active maintenance service types.
     *
     * @return array<int, array{service_type_id: int, service_name: string}>
     */
    public function getServiceTypes(): array
    {
        return $this->maintenanceRepository->getActiveServiceTypes();
    }
}
