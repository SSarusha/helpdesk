<?php
declare(strict_types=1);
namespace App\Domains\Maintenance;
use App\Core\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;
/**
 * Repository for Admin scheduled maintenance visits, preventive service jobs, and maintenance KPIs.
 */
class MaintenanceRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Retrieve scheduled maintenance visits with optional filters.
     *
     * @param string|null $status Status filter ('scheduled', 'in_progress', 'completed', 'cancelled')
     * @param int|null $orgUnitId Location Organization Unit ID
     * @param string|null $search Search term
     * @return array<int, array<string, mixed>>
     */
    public function getMaintenanceVisits(?string $status = null, ?int $orgUnitId = null, ?string $search = null, int $limit = 100, int $offset = 0): array
    {
        $where = [];
        $params = [];
        if ($status !== null && $status !== '' && $status !== 'all') {
            $where[] = "mv.status = :status";
            $params[':status'] = $status;
        }
        if ($orgUnitId !== null && $orgUnitId > 0) {
            $where[] = "mv.location_org_unit_id = :org_unit_id";
            $params[':org_unit_id'] = $orgUnitId;
        }
        if ($search !== null && trim($search) !== '') {
            $where[] = '(o.unit_name LIKE :search_unit OR mv.notes LIKE :search_notes OR u.full_name LIKE :search_name)';
            $searchTerm = '%' . trim($search) . '%';
            $params[':search_unit'] = $searchTerm;
            $params[':search_notes'] = $searchTerm;
            $params[':search_name'] = $searchTerm;
        }
        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "
            SELECT 
                mv.visit_id,
                mv.visit_date,
                mv.status,
                mv.notes,
                mv.actual_start_at,
                mv.actual_end_at,
                mv.location_org_unit_id,
                o.unit_name AS location_unit_name,
                o.unit_type AS location_unit_type,
                u.full_name AS scheduled_by_name,
                COUNT(DISTINCT sj.job_id) AS service_jobs_count,
                GROUP_CONCAT(DISTINCT u_att.full_name SEPARATOR ', ') AS attendees_names,
                GROUP_CONCAT(DISTINCT u_att.full_name SEPARATOR ', ') AS attendees_list
            FROM MAINTENANCE_VISIT mv
            INNER JOIN ORG_UNIT o ON o.org_unit_id = mv.location_org_unit_id
            INNER JOIN APP_USER u ON u.user_id = mv.scheduled_by
            LEFT JOIN SERVICE_JOB sj ON sj.visit_id = mv.visit_id
            LEFT JOIN VISIT_ATTENDEE va ON va.visit_id = mv.visit_id
            LEFT JOIN APP_USER u_att ON u_att.user_id = va.user_id
            {$whereSql}
            GROUP BY mv.visit_id, mv.visit_date, mv.status, mv.notes, mv.actual_start_at, mv.actual_end_at, mv.location_org_unit_id, o.unit_name, o.unit_type, u.full_name
            ORDER BY mv.visit_date DESC, mv.visit_id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countMaintenanceVisits(?string $status = null, ?int $orgUnitId = null, ?string $search = null): int
    {
        $where = [];
        $params = [];
        if ($status !== null && $status !== '' && $status !== 'all') {
            $where[] = 'mv.status = :status';
            $params[':status'] = $status;
        }
        if ($orgUnitId !== null && $orgUnitId > 0) {
            $where[] = 'mv.location_org_unit_id = :org_unit_id';
            $params[':org_unit_id'] = $orgUnitId;
        }
        if ($search !== null && trim($search) !== '') {
            $where[] = '(o.unit_name LIKE :search_unit OR mv.notes LIKE :search_notes OR u.full_name LIKE :search_name)';
            $searchTerm = '%' . trim($search) . '%';
            $params[':search_unit'] = $searchTerm;
            $params[':search_notes'] = $searchTerm;
            $params[':search_name'] = $searchTerm;
        }
        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM MAINTENANCE_VISIT mv
             INNER JOIN ORG_UNIT o ON o.org_unit_id = mv.location_org_unit_id
             INNER JOIN APP_USER u ON u.user_id = mv.scheduled_by {$whereSql}"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }
    /**
     * Retrieve aggregate KPI counters for maintenance operations.
     *
     * @return array{total_visits: int, scheduled_count: int, in_progress_count: int, completed_count: int, total_jobs_serviced: int}
     */
    public function getMaintenanceKpiSummary(): array
    {
        $sql = "
            SELECT 
                COUNT(DISTINCT mv.visit_id) AS total_visits,
                COUNT(DISTINCT CASE WHEN mv.status = 'scheduled' THEN mv.visit_id END) AS scheduled_count,
                COUNT(DISTINCT CASE WHEN mv.status = 'in_progress' THEN mv.visit_id END) AS in_progress_count,
                COUNT(DISTINCT CASE WHEN mv.status = 'completed' THEN mv.visit_id END) AS completed_count,
                COUNT(DISTINCT sj.job_id) AS total_jobs_serviced
            FROM MAINTENANCE_VISIT mv
            LEFT JOIN SERVICE_JOB sj ON sj.visit_id = mv.visit_id
        ";
        $stmt = Database::queryStatement($this->db, $sql);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return [
                'total_visits' => 0,
                'scheduled_count' => 0,
                'in_progress_count' => 0,
                'completed_count' => 0,
                'total_jobs_serviced' => 0,
            ];
        }
        return [
            'total_visits' => (int) ($row['total_visits'] ?? 0),
            'scheduled_count' => (int) ($row['scheduled_count'] ?? 0),
            'in_progress_count' => (int) ($row['in_progress_count'] ?? 0),
            'completed_count' => (int) ($row['completed_count'] ?? 0),
            'total_jobs_serviced' => (int) ($row['total_jobs_serviced'] ?? 0),
        ];
    }
    /**
     * Retrieve full details of a single maintenance visit, including attendees,
     * serviced assets, service jobs, verified conditions, and linked tickets.
     *
     * @param int $visitId Visit ID
     * @return array<string, mixed>|null
     */
    public function getMaintenanceVisitDetail(int $visitId): ?array
    {
        $visitSql = "
            SELECT 
                mv.visit_id,
                mv.visit_date,
                mv.actual_start_at,
                mv.actual_end_at,
                mv.status,
                mv.notes,
                mv.location_org_unit_id,
                o.unit_name AS location_unit_name,
                o.unit_type AS location_unit_type,
                mv.scheduled_by,
                u.full_name AS scheduled_by_name,
                u.username AS scheduled_by_username
            FROM MAINTENANCE_VISIT mv
            INNER JOIN ORG_UNIT o ON o.org_unit_id = mv.location_org_unit_id
            INNER JOIN APP_USER u ON u.user_id = mv.scheduled_by
            WHERE mv.visit_id = :visit_id
        ";
        $stmt = $this->db->prepare($visitSql);
        $stmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
        $stmt->execute();
        $visit = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$visit) {
            return null;
        }
        // 1. Attendees
        $attSql = "
            SELECT 
                u.user_id,
                u.full_name,
                u.username,
                u.email,
                o.unit_name AS org_unit_name,
                r.role_name
            FROM VISIT_ATTENDEE va
            INNER JOIN APP_USER u ON u.user_id = va.user_id
            LEFT JOIN ORG_UNIT o ON o.org_unit_id = u.org_unit_id
            LEFT JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE va.visit_id = :visit_id
            ORDER BY u.full_name ASC
        ";
        $attStmt = $this->db->prepare($attSql);
        $attStmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
        $attStmt->execute();
        $attendees = $attStmt->fetchAll(PDO::FETCH_ASSOC);
        // 2. Service jobs with asset details and condition verification
        $jobsSql = "
            SELECT 
                sj.job_id,
                sj.visit_id,
                sj.asset_id,
                sj.section_org_unit_id,
                sec.unit_name AS section_unit_name,
                sj.job_number,
                sj.comments,
                sj.created_at,
                a.serial_number,
                a.manufacturer,
                a.model,
                at.type_name AS asset_type_name,
                a.current_condition,
                a.lifecycle_status,
                GROUP_CONCAT(DISTINCT st.service_name ORDER BY st.service_name SEPARATOR ', ') AS service_types,
                ach.condition_value AS verified_condition,
                ach.observations AS condition_observations,
                ach.verification_method,
                ach_u.full_name AS verified_by_name,
                ach.verified_at
            FROM SERVICE_JOB sj
            INNER JOIN ASSET a ON a.asset_id = sj.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN ORG_UNIT sec ON sec.org_unit_id = sj.section_org_unit_id
            LEFT JOIN JOB_SERVICE_TYPE jst ON jst.job_id = sj.job_id
            LEFT JOIN SERVICE_TYPE st ON st.service_type_id = jst.service_type_id
            LEFT JOIN ASSET_CONDITION_HISTORY ach ON ach.service_job_id = sj.job_id
            LEFT JOIN APP_USER ach_u ON ach_u.user_id = ach.verified_by
            WHERE sj.visit_id = :visit_id
            GROUP BY sj.job_id, sj.visit_id, sj.asset_id, sj.section_org_unit_id, sec.unit_name, sj.job_number, sj.comments, sj.created_at, a.serial_number, a.manufacturer, a.model, at.type_name, a.current_condition, a.lifecycle_status, ach.condition_value, ach.observations, ach.verification_method, ach_u.full_name, ach.verified_at
            ORDER BY sj.job_id ASC
        ";
        $jobsStmt = $this->db->prepare($jobsSql);
        $jobsStmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
        $jobsStmt->execute();
        $serviceJobs = $jobsStmt->fetchAll(PDO::FETCH_ASSOC);
        // 3. Linked Follow-up Support Tickets originating from this visit's service jobs
        $ticketsSql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status,
                t.origin_service_job_id,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                t.manual_problem_description,
                t.problem_details,
                t.resolution_summary,
                t.created_at,
                cp.problem_name,
                a.serial_number AS asset_serial_number,
                at.type_name AS asset_type_name
            FROM TICKET t
            INNER JOIN SERVICE_JOB sj ON sj.job_id = t.origin_service_job_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            WHERE sj.visit_id = :visit_id
              AND t.deleted_at IS NULL
            ORDER BY t.ticket_id ASC
        ";
        $ticketsStmt = $this->db->prepare($ticketsSql);
        $ticketsStmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
        $ticketsStmt->execute();
        $linkedTickets = $ticketsStmt->fetchAll(PDO::FETCH_ASSOC);
        return [
            'visit' => $visit,
            'attendees' => $attendees,
            'service_jobs' => $serviceJobs,
            'linked_tickets' => $linkedTickets,
        ];
    }
    /**
     * Cancel an upcoming scheduled maintenance visit with reason.
     *
     * @param int $visitId Visit ID
     * @param string $reason Cancellation reason
     * @return bool True if updated, false if visit not found or not in 'scheduled' status
     */
    public function cancelMaintenanceVisit(int $visitId, string $reason): bool
    {
        $this->db->beginTransaction();
        try {
        $sql = "
            UPDATE MAINTENANCE_VISIT
            SET status = 'cancelled',
                notes = CASE 
                    WHEN notes IS NULL OR notes = '' THEN CONCAT('[Cancelled: ', :reason, ']')
                    ELSE CONCAT(notes, ' | [Cancelled: ', :reason2, ']')
                END
            WHERE visit_id = :visit_id AND status = 'scheduled'
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
        $stmt->bindValue(':reason', $reason, PDO::PARAM_STR);
        $stmt->bindValue(':reason2', $reason, PDO::PARAM_STR);
        $stmt->execute();
        if ($stmt->rowCount() === 0) {
            $this->db->rollBack();
            return false;
        }
        $this->notifyVisitAttendees($visitId, 'Maintenance visit #' . $visitId . ' was cancelled. Review the visit notes for the reason.');
        $this->db->commit();
        return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Update an existing maintenance visit and its attendees roster.
     *
     * @param int $visitId Visit ID
     * @param int $orgUnitId Location Organization Unit ID
     * @param string $visitDate Scheduled Date YYYY-MM-DD
     * @param string $status Visit status
     * @param string|null $notes Scope notes
     * @param array<int> $attendeeUserIds Attending technician user IDs
     * @return bool
     */
    public function updateMaintenanceVisit(
        int $visitId,
        int $orgUnitId,
        string $visitDate,
        string $status,
        ?string $notes = null,
        array $attendeeUserIds = []
    ): bool {
        $this->db->beginTransaction();
        try {
            $sql = "
                UPDATE MAINTENANCE_VISIT
                SET location_org_unit_id = :org_unit_id,
                    visit_date = :visit_date,
                    status = :status,
                    notes = :notes
                WHERE visit_id = :visit_id
            ";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
            $stmt->bindValue(':visit_date', $visitDate, PDO::PARAM_STR);
            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
            $stmt->bindValue(':notes', $notes !== null ? $notes : null, $notes !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->execute();
            // Refresh attendees
            $delAttStmt = $this->db->prepare("DELETE FROM VISIT_ATTENDEE WHERE visit_id = :visit_id");
            $delAttStmt->execute([':visit_id' => $visitId]);
            if (!empty($attendeeUserIds)) {
                $insAttStmt = $this->db->prepare("INSERT IGNORE INTO VISIT_ATTENDEE (visit_id, user_id) VALUES (:visit_id, :user_id)");
                foreach ($attendeeUserIds as $uId) {
                    $insAttStmt->execute([':visit_id' => $visitId, ':user_id' => (int) $uId]);
                }
            }
            $this->notifyVisitAttendees($visitId, 'Maintenance visit #' . $visitId . ' has been updated. Check the current date, location, and notes.');
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Delete a maintenance visit and all its associated child records safely.
     * Disallows deletion if any service job has an associated support ticket.
     *
     * @param int $visitId Visit ID
     * @return bool
     */
    public function deleteMaintenanceVisit(int $visitId): bool
    {
        $this->db->beginTransaction();
        try {
            // Check for linked tickets
            $chkTicket = "
                SELECT COUNT(*) 
                FROM TICKET t
                INNER JOIN SERVICE_JOB sj ON sj.job_id = t.origin_service_job_id
                WHERE sj.visit_id = :visit_id
            ";
            $stmtChk = $this->db->prepare($chkTicket);
            $stmtChk->execute([':visit_id' => $visitId]);
            if ((int) $stmtChk->fetchColumn() > 0) {
                throw new RuntimeException('Cannot delete this visit because one or more service jobs have linked support tickets.');
            }
            // Get all job IDs
            $jobsStmt = $this->db->prepare("SELECT job_id FROM SERVICE_JOB WHERE visit_id = :visit_id");
            $jobsStmt->execute([':visit_id' => $visitId]);
            $jobIds = $jobsStmt->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($jobIds)) {
                $inJobs = implode(',', array_map('intval', $jobIds));
                $this->db->exec("DELETE FROM JOB_SERVICE_TYPE WHERE job_id IN ({$inJobs})");
                $this->db->exec("DELETE FROM ASSET_CONDITION_HISTORY WHERE service_job_id IN ({$inJobs})");
                $this->db->exec("DELETE FROM SERVICE_JOB WHERE visit_id = {$visitId}");
            }
            $delAtt = $this->db->prepare("DELETE FROM VISIT_ATTENDEE WHERE visit_id = :visit_id");
            $delAtt->execute([':visit_id' => $visitId]);
            $delNotif = $this->db->prepare("DELETE FROM NOTIFICATION WHERE visit_id = :visit_id");
            $delNotif->execute([':visit_id' => $visitId]);
            $delVisit = $this->db->prepare("DELETE FROM MAINTENANCE_VISIT WHERE visit_id = :visit_id");
            $delVisit->execute([':visit_id' => $visitId]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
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
     * @return int Created job ID
     */
    public function addServiceJob(
        int $visitId,
        int $assetId,
        ?int $sectionOrgUnitId = null,
        ?string $comments = null,
        array $serviceTypeIds = [],
        ?string $verifiedCondition = null,
        ?int $verifiedBy = null
    ): int {
        $this->db->beginTransaction();
        try {
            // Resolve section_org_unit_id if omitted or 0
            if ($sectionOrgUnitId === null || $sectionOrgUnitId <= 0) {
                $vStmt = $this->db->prepare("SELECT location_org_unit_id FROM MAINTENANCE_VISIT WHERE visit_id = :visit_id");
                $vStmt->execute([':visit_id' => $visitId]);
                $locId = $vStmt->fetchColumn();
                if ($locId) {
                    $sectionOrgUnitId = (int) $locId;
                } else {
                    $aStmt = $this->db->prepare("SELECT current_location_org_unit_id FROM ASSET WHERE asset_id = :asset_id");
                    $aStmt->execute([':asset_id' => $assetId]);
                    $sectionOrgUnitId = (int) $aStmt->fetchColumn();
                }
            }
            if ($sectionOrgUnitId <= 0) {
                throw new InvalidArgumentException('Unable to resolve operating facility organization unit for service job.');
            }
            $jobNumber = 'JOB-' . date('Ym') . '-' . strtoupper(substr(uniqid(), -5));
            $jobSql = "
                INSERT INTO SERVICE_JOB (visit_id, asset_id, section_org_unit_id, job_number, comments)
                VALUES (:visit_id, :asset_id, :section_org_unit_id, :job_number, :comments)
            ";
            $jobStmt = $this->db->prepare($jobSql);
            $jobStmt->bindValue(':visit_id', $visitId, PDO::PARAM_INT);
            $jobStmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
            $jobStmt->bindValue(':section_org_unit_id', $sectionOrgUnitId, PDO::PARAM_INT);
            $jobStmt->bindValue(':job_number', $jobNumber, PDO::PARAM_STR);
            $jobStmt->bindValue(':comments', $comments !== null ? $comments : null, $comments !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $jobStmt->execute();
            $jobId = (int) $this->db->lastInsertId();
            if (!empty($serviceTypeIds)) {
                $typeStmt = $this->db->prepare("INSERT IGNORE INTO JOB_SERVICE_TYPE (job_id, service_type_id) VALUES (:job_id, :service_type_id)");
                foreach ($serviceTypeIds as $stId) {
                    $typeStmt->execute([':job_id' => $jobId, ':service_type_id' => (int) $stId]);
                }
            }
            if ($verifiedCondition === 'beyond_repair') {
                $verifiedCondition = 'unrepairable';
            }
            if ($verifiedCondition !== null && in_array($verifiedCondition, ['working', 'faulty', 'unrepairable', 'unknown'], true)) {
                // Update asset current condition
                $updateAsset = $this->db->prepare("UPDATE ASSET SET current_condition = :cond, updated_at = CURRENT_TIMESTAMP WHERE asset_id = :asset_id");
                $updateAsset->execute([':cond' => $verifiedCondition, ':asset_id' => $assetId]);
                // Record condition history
                if ($verifiedBy !== null && $verifiedBy > 0) {
                    $condHistSql = "
                        INSERT INTO ASSET_CONDITION_HISTORY (asset_id, verified_by, service_job_id, condition_value, verification_method, observations)
                        VALUES (:asset_id, :verified_by, :service_job_id, :condition_value, 'scheduled_maintenance', :observations)
                    ";
                    $condStmt = $this->db->prepare($condHistSql);
                    $condStmt->execute([
                        ':asset_id' => $assetId,
                        ':verified_by' => $verifiedBy,
                        ':service_job_id' => $jobId,
                        ':condition_value' => $verifiedCondition,
                        ':observations' => $comments !== null ? $comments : 'Verified during scheduled preventive maintenance',
                    ]);
                }
            }
            $this->db->commit();
            return $jobId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Delete an individual service job from a visit safely.
     *
     * @param int $jobId Service Job ID
     * @return bool
     */
    public function deleteServiceJob(int $jobId): bool
    {
        $this->db->beginTransaction();
        try {
            // Disallow if linked ticket exists
            $chkStmt = $this->db->prepare("SELECT COUNT(*) FROM TICKET WHERE origin_service_job_id = :job_id");
            $chkStmt->execute([':job_id' => $jobId]);
            if ((int) $chkStmt->fetchColumn() > 0) {
                throw new RuntimeException('Cannot delete this service job because a support ticket was generated from it.');
            }
            $this->db->prepare("DELETE FROM JOB_SERVICE_TYPE WHERE job_id = :job_id")->execute([':job_id' => $jobId]);
            $this->db->prepare("DELETE FROM ASSET_CONDITION_HISTORY WHERE service_job_id = :job_id")->execute([':job_id' => $jobId]);
            $delJob = $this->db->prepare("DELETE FROM SERVICE_JOB WHERE job_id = :job_id");
            $delJob->execute([':job_id' => $jobId]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Retrieve all active maintenance service types.
     *
     * @return array<int, array{service_type_id: int, service_name: string}>
     */
    public function getActiveServiceTypes(): array
    {
        $sql = "SELECT service_type_id, service_name FROM SERVICE_TYPE WHERE is_active = 1 ORDER BY service_name ASC";
        $stmt = Database::queryStatement($this->db, $sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    /**
     * Schedule a new maintenance visit with optional attendees.
     *
     * @param int $orgUnitId Location Organization Unit ID
     * @param int $scheduledBy Admin User ID
     * @param string $visitDate Date YYYY-MM-DD
     * @param string|null $notes Notes
     * @param array<int> $attendeeUserIds Array of technician user IDs
     * @return int Created visit ID
     */
    public function createMaintenanceVisit(
        int $orgUnitId,
        int $scheduledBy,
        string $visitDate,
        ?string $notes = null,
        array $attendeeUserIds = []
    ): int {
        $this->db->beginTransaction();
        try {
            $sql = "
                INSERT INTO MAINTENANCE_VISIT (location_org_unit_id, scheduled_by, visit_date, status, notes)
                VALUES (:org_unit_id, :scheduled_by, :visit_date, 'scheduled', :notes)
            ";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
            $stmt->bindValue(':scheduled_by', $scheduledBy, PDO::PARAM_INT);
            $stmt->bindValue(':visit_date', $visitDate, PDO::PARAM_STR);
            $stmt->bindValue(':notes', $notes, $notes !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->execute();
            $visitId = (int) $this->db->lastInsertId();
            if (!empty($attendeeUserIds)) {
                $attSql = "INSERT IGNORE INTO VISIT_ATTENDEE (visit_id, user_id) VALUES (:visit_id, :user_id)";
                $attStmt = $this->db->prepare($attSql);
                foreach ($attendeeUserIds as $uId) {
                    $attStmt->execute([':visit_id' => $visitId, ':user_id' => (int) $uId]);
                }
            }
            $this->notifyVisitAttendees($visitId, 'You have been assigned to maintenance visit #' . $visitId . ' on ' . $visitDate . '.');
            $this->db->commit();
            return $visitId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function notifyVisitAttendees(int $visitId, string $message): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, visit_id, notification_type, message)
             SELECT u.user_id, va.visit_id, 'maintenance_update', :message
             FROM VISIT_ATTENDEE va
             INNER JOIN APP_USER u ON u.user_id = va.user_id
             WHERE va.visit_id = :visit_id
               AND u.account_status = 'active'"
        );
        $stmt->execute([':visit_id' => $visitId, ':message' => $message]);
    }
}
