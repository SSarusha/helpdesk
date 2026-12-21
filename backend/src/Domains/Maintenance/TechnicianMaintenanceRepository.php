<?php

declare(strict_types=1);

namespace App\Domains\Maintenance;

use App\Core\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Repository handling technician preventive maintenance operations:
 * Listing assigned visits, visit start/completion, logging service jobs per asset,
 * condition verification into ASSET_CONDITION_HISTORY, and follow-up support ticket creation.
 */
class TechnicianMaintenanceRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retrieve maintenance visits where a technician is an assigned attendee.
     *
     * @param int $technicianId
     * @param string|null $status 'all', 'scheduled', 'in_progress', 'completed'
     * @param string|null $search
     * @return array<int, array<string, mixed>>
     */
    public function getVisitsForTechnician(int $technicianId, ?string $status = null, ?string $search = null): array
    {
        $where = ['va_self.user_id = :tid'];
        $params = [':tid' => $technicianId];

        if ($status !== null && $status !== '' && $status !== 'all') {
            $where[] = "mv.status = :status";
            $params[':status'] = $status;
        }

        if ($search !== null && trim($search) !== '') {
            $where[] = "(o.unit_name LIKE :search OR mv.notes LIKE :search OR u.full_name LIKE :search)";
            $params[':search'] = '%' . trim($search) . '%';
        }

        $whereSql = implode(' AND ', $where);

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
                GROUP_CONCAT(DISTINCT u_att.full_name SEPARATOR ', ') AS attendees_list
            FROM MAINTENANCE_VISIT mv
            INNER JOIN VISIT_ATTENDEE va_self ON va_self.visit_id = mv.visit_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = mv.location_org_unit_id
            INNER JOIN APP_USER u ON u.user_id = mv.scheduled_by
            LEFT JOIN SERVICE_JOB sj ON sj.visit_id = mv.visit_id
            LEFT JOIN VISIT_ATTENDEE va ON va.visit_id = mv.visit_id
            LEFT JOIN APP_USER u_att ON u_att.user_id = va.user_id
            WHERE {$whereSql}
            GROUP BY mv.visit_id, mv.visit_date, mv.status, mv.notes, mv.actual_start_at, mv.actual_end_at, mv.location_org_unit_id, o.unit_name, o.unit_type, u.full_name
            ORDER BY 
                CASE 
                    WHEN mv.status = 'in_progress' THEN 1
                    WHEN mv.status = 'scheduled' THEN 2
                    ELSE 3
                END ASC,
                mv.visit_date DESC
            LIMIT 50
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve complete visit detail for execution.
     *
     * @param int $visitId
     * @param int $technicianId
     * @return array<string, mixed>|null
     */
    public function getVisitDetail(int $visitId, int $technicianId): ?array
    {
        // 1. Visit details
        $vSql = "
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
                u.full_name AS scheduled_by_name
            FROM MAINTENANCE_VISIT mv
            INNER JOIN ORG_UNIT o ON o.org_unit_id = mv.location_org_unit_id
            INNER JOIN APP_USER u ON u.user_id = mv.scheduled_by
            WHERE mv.visit_id = :vid
        ";
        $vStmt = $this->db->prepare($vSql);
        $vStmt->bindValue(':vid', $visitId, PDO::PARAM_INT);
        $vStmt->execute();
        $visit = $vStmt->fetch(PDO::FETCH_ASSOC);

        if (!$visit) {
            return null;
        }

        // 2. Attendees
        $attSql = "
            SELECT u.user_id, u.full_name, u.username, o.unit_name
            FROM VISIT_ATTENDEE va
            INNER JOIN APP_USER u ON u.user_id = va.user_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = u.org_unit_id
            WHERE va.visit_id = :vid
            ORDER BY u.full_name ASC
        ";
        $attStmt = $this->db->prepare($attSql);
        $attStmt->bindValue(':vid', $visitId, PDO::PARAM_INT);
        $attStmt->execute();
        $attendees = $attStmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Service Jobs (Cardinality: 1 Job = 1 Asset)
        $jobsSql = "
            SELECT 
                sj.job_id,
                sj.job_number,
                sj.asset_id,
                sj.comments,
                sj.created_at,
                a.serial_number,
                a.current_condition,
                at.type_name AS asset_type_name,
                (
                    SELECT GROUP_CONCAT(st.service_name SEPARATOR ', ')
                    FROM JOB_SERVICE_TYPE jst
                    INNER JOIN SERVICE_TYPE st ON st.service_type_id = jst.service_type_id
                    WHERE jst.job_id = sj.job_id
                ) AS service_types_list,
                (
                    SELECT t.ticket_number
                    FROM TICKET t
                    WHERE t.origin_service_job_id = sj.job_id
                    LIMIT 1
                ) AS follow_up_ticket_number
            FROM SERVICE_JOB sj
            INNER JOIN ASSET a ON a.asset_id = sj.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            WHERE sj.visit_id = :vid
            ORDER BY sj.created_at DESC
        ";
        $jStmt = $this->db->prepare($jobsSql);
        $jStmt->bindValue(':vid', $visitId, PDO::PARAM_INT);
        $jStmt->execute();
        $serviceJobs = $jStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'visit' => $visit,
            'attendees' => $attendees,
            'service_jobs' => $serviceJobs,
        ];
    }

    /**
     * Start a maintenance visit.
     *
     * @param int $visitId
     * @param int $technicianId
     * @return bool
     */
    public function startVisit(int $visitId, int $technicianId): bool
    {
        $chk = $this->db->prepare("SELECT 1 FROM VISIT_ATTENDEE WHERE visit_id = :vid AND user_id = :uid");
        $chk->execute([':vid' => $visitId, ':uid' => $technicianId]);
        if (!$chk->fetchColumn()) {
            throw new InvalidArgumentException('You are not registered as an attendee for this maintenance visit.');
        }

        $this->db->beginTransaction();
        try {
            $sql = "
                UPDATE MAINTENANCE_VISIT
                SET actual_start_at = COALESCE(actual_start_at, NOW()),
                    status = 'in_progress'
                WHERE visit_id = :vid AND status = 'scheduled'
            ";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':vid' => $visitId]);
            if ($stmt->rowCount() === 0) {
                $statusStmt = $this->db->prepare('SELECT status FROM MAINTENANCE_VISIT WHERE visit_id = :vid');
                $statusStmt->execute([':vid' => $visitId]);
                $status = $statusStmt->fetchColumn();
                if ($status === 'in_progress') {
                    $this->db->commit();
                    return true;
                }
                throw new RuntimeException('Only scheduled maintenance visits can be started.');
            }
            $this->notifyVisitScheduler($visitId, 'Maintenance visit #' . $visitId . ' has started.');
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
     * Complete a maintenance visit.
     *
     * @param int $visitId
     * @param int $technicianId
     * @return bool
     */
    public function completeVisit(int $visitId, int $technicianId): bool
    {
        $chk = $this->db->prepare("SELECT 1 FROM VISIT_ATTENDEE WHERE visit_id = :vid AND user_id = :uid");
        $chk->execute([':vid' => $visitId, ':uid' => $technicianId]);
        if (!$chk->fetchColumn()) {
            throw new InvalidArgumentException('You are not registered as an attendee for this maintenance visit.');
        }

        $this->db->beginTransaction();
        try {
            $sql = "
                UPDATE MAINTENANCE_VISIT
                SET actual_end_at = NOW(),
                    status = 'completed'
                WHERE visit_id = :vid AND status = 'in_progress'
            ";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':vid' => $visitId]);
            if ($stmt->rowCount() === 0) {
                $statusStmt = $this->db->prepare('SELECT status FROM MAINTENANCE_VISIT WHERE visit_id = :vid');
                $statusStmt->execute([':vid' => $visitId]);
                $status = $statusStmt->fetchColumn();
                if ($status === 'completed') {
                    $this->db->commit();
                    return true;
                }
                throw new RuntimeException('Only in-progress maintenance visits can be completed.');
            }
            $this->notifyVisitParticipants($visitId, $technicianId, 'Maintenance visit #' . $visitId . ' has been completed.');
            $this->notifyVisitScheduler($visitId, 'Maintenance visit #' . $visitId . ' has been completed.');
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
     * Log a preventive maintenance service job for an individual asset.
     * Cardinality rule: One SERVICE_JOB belongs to exactly one asset.
     *
     * @param int $visitId
     * @param int $assetId
     * @param int $technicianId
     * @param array<int> $serviceTypeIds
     * @param string|null $comments
     * @param string $verifiedCondition
     * @param string $verificationMethod
     * @param string|null $observations
     * @return int Service Job ID
     */
    public function addServiceJob(
        int $visitId,
        int $assetId,
        int $technicianId,
        array $serviceTypeIds,
        ?string $comments,
        string $verifiedCondition,
        string $verificationMethod = 'Physical inspection & functional test',
        ?string $observations = null
    ): int {
        if ($verifiedCondition === 'beyond_repair') {
            $verifiedCondition = 'unrepairable';
        }
        if (!in_array($verifiedCondition, ['working', 'faulty', 'unrepairable', 'unknown'], true)) {
            throw new InvalidArgumentException('Invalid verified condition specified.');
        }

        $this->db->beginTransaction();
        try {
            // Check visit location
            $vStmt = $this->db->prepare("SELECT location_org_unit_id FROM MAINTENANCE_VISIT WHERE visit_id = :vid");
            $vStmt->execute([':vid' => $visitId]);
            $locId = $vStmt->fetchColumn();

            if (!$locId) {
                throw new InvalidArgumentException('Maintenance visit does not exist.');
            }
            $sectionOrgUnitId = (int) $locId;

            // Generate unique job number
            $jobNumber = 'JOB-' . date('Ym') . '-' . strtoupper(substr(uniqid(), -5));

            $jobSql = "
                INSERT INTO SERVICE_JOB (visit_id, asset_id, section_org_unit_id, job_number, comments, created_at)
                VALUES (:vid, :aid, :sec_id, :job_num, :comments, NOW())
            ";
            $jStmt = $this->db->prepare($jobSql);
            $jStmt->bindValue(':vid', $visitId, PDO::PARAM_INT);
            $jStmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
            $jStmt->bindValue(':sec_id', $sectionOrgUnitId, PDO::PARAM_INT);
            $jStmt->bindValue(':job_num', $jobNumber, PDO::PARAM_STR);
            $jStmt->bindValue(':comments', $comments, $comments !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $jStmt->execute();
            $jobId = (int) $this->db->lastInsertId();

            // Link service types
            if (!empty($serviceTypeIds)) {
                $stStmt = $this->db->prepare("INSERT IGNORE INTO JOB_SERVICE_TYPE (job_id, service_type_id) VALUES (:jid, :stid)");
                foreach ($serviceTypeIds as $stId) {
                    $stStmt->execute([':jid' => $jobId, ':stid' => (int) $stId]);
                }
            }

            // Update asset condition and insert ASSET_CONDITION_HISTORY
            $upAsset = $this->db->prepare("UPDATE ASSET SET current_condition = :cond, updated_at = NOW() WHERE asset_id = :aid");
            $upAsset->execute([':cond' => $verifiedCondition, ':aid' => $assetId]);

            $condSql = "
                INSERT INTO ASSET_CONDITION_HISTORY (
                    asset_id, verified_by, service_job_id, condition_value, verification_method, observations, verified_at
                ) VALUES (
                    :aid, :vby, :sjid, :cval, :vmethod, :obs, NOW()
                )
            ";
            $condStmt = $this->db->prepare($condSql);
            $condStmt->execute([
                ':aid' => $assetId,
                ':vby' => $technicianId,
                ':sjid' => $jobId,
                ':cval' => $verifiedCondition,
                ':vmethod' => $verificationMethod,
                ':obs' => $observations !== null && trim($observations) !== '' ? $observations : $comments,
            ]);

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
     * Generate linked follow-up support ticket from maintenance service job.
     *
     * @param int $serviceJobId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createFollowUpTicket(int $serviceJobId, int $technicianId, array $data): array
    {
        $jSql = "
            SELECT sj.job_id, sj.job_number, sj.asset_id, sj.visit_id, mv.location_org_unit_id
            FROM SERVICE_JOB sj
            INNER JOIN MAINTENANCE_VISIT mv ON mv.visit_id = sj.visit_id
            WHERE sj.job_id = :jid
        ";
        $jStmt = $this->db->prepare($jSql);
        $jStmt->execute([':jid' => $serviceJobId]);
        $job = $jStmt->fetch(PDO::FETCH_ASSOC);

        if (!$job) {
            throw new InvalidArgumentException('Specified service job not found.');
        }

        $assetId = (int) $job['asset_id'];
        $jobNumber = (string) $job['job_number'];
        $affectedWorker = trim((string) ($data['affected_worker_name'] ?? ''));
        $problemDetails = trim((string) ($data['problem_details'] ?? ''));

        if ($affectedWorker === '') {
            $affectedWorker = 'Station Maintenance Staff';
        }
        if ($problemDetails === '') {
            throw new InvalidArgumentException('Problem details are required for the follow-up support ticket.');
        }

        $commonProblemId = isset($data['common_problem_id']) && (int) $data['common_problem_id'] > 0 ? (int) $data['common_problem_id'] : null;
        $manualDesc = isset($data['manual_problem_description']) && trim((string) $data['manual_problem_description']) !== ''
            ? trim((string) $data['manual_problem_description']) : null;

        if ($commonProblemId === null && $manualDesc === null) {
            $manualDesc = 'Unresolved issue identified during scheduled maintenance job ' . $jobNumber;
        }

        $severity = (string) ($data['severity'] ?? 'medium');
        if (!in_array($severity, ['low', 'medium', 'high', 'critical'], true)) {
            $severity = 'medium';
        }

        $ticketNumber = 'TKT-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -5));
        $contactNumber = !empty($data['contact_number']) ? trim((string) $data['contact_number']) : null;

        $this->db->beginTransaction();
        try {
            $tSql = "
                INSERT INTO TICKET (
                    asset_id, submitted_by, common_problem_id, manual_problem_description,
                    origin_service_job_id, ticket_number, affected_worker_name,
                    affected_worker_employee_no, contact_number, problem_details, severity, status,
                    acceptance_status, department_review_status, created_at, updated_at
                ) VALUES (
                    :asset_id, :submitted_by, :common_problem_id, :manual_desc,
                    :origin_job_id, :ticket_number, :worker_name,
                    :worker_emp, :contact_number, :problem_details, :severity, 'submitted',
                    'pending', 'not_required', NOW(), NOW()
                )
            ";
            $tStmt = $this->db->prepare($tSql);
            $tStmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
            $tStmt->bindValue(':submitted_by', $technicianId, PDO::PARAM_INT);
            $tStmt->bindValue(':common_problem_id', $commonProblemId, $commonProblemId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $tStmt->bindValue(':manual_desc', $manualDesc, $manualDesc !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $tStmt->bindValue(':origin_job_id', $serviceJobId, PDO::PARAM_INT);
            $tStmt->bindValue(':ticket_number', $ticketNumber, PDO::PARAM_STR);
            $tStmt->bindValue(':worker_name', $affectedWorker, PDO::PARAM_STR);
            $tStmt->bindValue(':worker_emp', !empty($data['affected_worker_employee_no']) ? $data['affected_worker_employee_no'] : null, !empty($data['affected_worker_employee_no']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $tStmt->bindValue(':contact_number', $contactNumber, $contactNumber !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $tStmt->bindValue(':problem_details', $problemDetails, PDO::PARAM_STR);
            $tStmt->bindValue(':severity', $severity, PDO::PARAM_STR);
            $tStmt->execute();
            $ticketId = (int) $this->db->lastInsertId();

            $evSql = "
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, event_details, occurred_at)
                VALUES (:ticket_id, :actor_id, 'ticket_submitted', :details, NOW())
            ";
            $evStmt = $this->db->prepare($evSql);
            $evStmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
            $evStmt->bindValue(':actor_id', $technicianId, PDO::PARAM_INT);
            $evStmt->bindValue(':details', "Follow-up support ticket created from maintenance service job {$jobNumber}.", PDO::PARAM_STR);
            $evStmt->execute();

            $notificationStmt = $this->db->prepare(
                "INSERT INTO NOTIFICATION (user_id, ticket_id, visit_id, notification_type, message)
                 SELECT u.user_id, :ticket_id, :visit_id, 'ticket_update', :message
                 FROM APP_USER u
                 INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                 WHERE r.role_name = 'ADMIN'
                   AND u.account_status = 'active'"
            );
            $notificationStmt->execute([
                ':ticket_id' => $ticketId,
                ':visit_id' => (int) $job['visit_id'],
                ':message' => 'Maintenance follow-up ticket ' . $ticketNumber . ' requires administrator review.',
            ]);

            $this->db->commit();

            return [
                'ticket_id' => $ticketId,
                'ticket_number' => $ticketNumber,
                'status' => 'submitted',
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Retrieve active service types.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveServiceTypes(): array
    {
        $stmt = Database::queryStatement($this->db, "SELECT service_type_id, service_name FROM SERVICE_TYPE WHERE is_active = TRUE ORDER BY service_name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function notifyVisitScheduler(int $visitId, string $message): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, visit_id, notification_type, message)
             SELECT u.user_id, mv.visit_id, 'maintenance_update', :message
             FROM MAINTENANCE_VISIT mv
             INNER JOIN APP_USER u ON u.user_id = mv.scheduled_by
             WHERE mv.visit_id = :visit_id AND u.account_status = 'active'"
        );
        $stmt->execute([':visit_id' => $visitId, ':message' => $message]);
    }

    private function notifyVisitParticipants(int $visitId, int $excludedUserId, string $message): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, visit_id, notification_type, message)
             SELECT u.user_id, :notification_visit_id, 'maintenance_update', :message
             FROM VISIT_ATTENDEE va
             INNER JOIN APP_USER u ON u.user_id = va.user_id
             WHERE va.visit_id = :attendee_visit_id
               AND va.user_id <> :excluded_user_id
               AND va.user_id <> (SELECT scheduled_by FROM MAINTENANCE_VISIT WHERE visit_id = :scheduler_visit_id)
               AND u.account_status = 'active'"
        );
        $stmt->execute([
            ':notification_visit_id' => $visitId,
            ':attendee_visit_id' => $visitId,
            ':scheduler_visit_id' => $visitId,
            ':excluded_user_id' => $excludedUserId,
            ':message' => $message,
        ]);
    }
}
