<?php
declare(strict_types=1);
namespace App\Domains\Personnel;
use App\Core\Database;
use PDO;
/**
 * Repository for Admin technician roster, workload distribution, and itemized work reports.
 */
class TechnicianRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Retrieve all active technicians with their current workload.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTechniciansWithWorkload(): array
    {
        $sql = "
            SELECT 
                u.user_id,
                u.user_id AS technician_id,
                u.full_name,
                u.username,
                u.email,
                u.org_unit_id,
                o.unit_name,
                o.unit_type,
                COUNT(CASE WHEN ta.assignment_status IN ('assigned', 'acknowledged', 'working') THEN 1 END) AS active_assignments_count,
                COUNT(CASE WHEN ta.assignment_status IN ('assigned', 'acknowledged', 'working') THEN 1 END) AS active_repairs_count,
                (
                    SELECT COUNT(*) 
                    FROM VISIT_ATTENDEE va 
                    INNER JOIN MAINTENANCE_VISIT mv ON mv.visit_id = va.visit_id 
                    WHERE va.user_id = u.user_id 
                      AND mv.status IN ('scheduled', 'in_progress')
                ) AS scheduled_visits_count,
                (
                    SELECT COUNT(*) 
                    FROM TICKET_ASSIGNMENT ta2 
                    WHERE ta2.technician_id = u.user_id 
                      AND ta2.assignment_status = 'completed'
                ) AS completed_repairs_count
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = u.org_unit_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.technician_id = u.user_id 
                AND ta.assignment_status NOT IN ('reassigned', 'cancelled', 'completed')
            WHERE r.role_name = 'TECHNICIAN'
              AND u.account_status = 'active'
            GROUP BY u.user_id, u.full_name, u.username, u.email, u.org_unit_id, o.unit_name, o.unit_type
            ORDER BY active_assignments_count ASC, u.full_name ASC
        ";
        $stmt = Database::queryStatement($this->db, $sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    /**
     * Retrieve complete operational dossier for a single technician.
     * Includes profile, active assigned tickets, scheduled maintenance visits,
     * recently resolved tickets, and submitted reassignment requests.
     *
     * @param int $technicianId
     * @return array<string, mixed>|null
     */
    public function getTechnicianDetail(int $technicianId): ?array
    {
        // 1. Technician Profile
        $userSql = "
            SELECT 
                u.user_id,
                u.user_id AS technician_id,
                u.full_name,
                u.username,
                u.email,
                u.account_status,
                o.org_unit_id,
                o.unit_name,
                o.unit_type
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = u.org_unit_id
            WHERE u.user_id = :tid AND r.role_name = 'TECHNICIAN'
        ";
        $uStmt = $this->db->prepare($userSql);
        $uStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $uStmt->execute();
        $technician = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$technician) {
            return null;
        }
        // 2. Active Assigned Incident Tickets
        $ticketsSql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status,
                t.severity,
                t.problem_details,
                t.affected_worker_name,
                t.affected_worker_employee_no,
                t.created_at,
                cp.problem_name,
                t.manual_problem_description,
                a.serial_number,
                at.type_name AS asset_type_name,
                loc_unit.unit_name AS location_unit_name,
                ta.assignment_id,
                ta.assigned_at,
                ta.assignment_status
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            WHERE ta.technician_id = :tid
              AND t.deleted_at IS NULL
              AND ta.assignment_status NOT IN ('reassigned', 'cancelled', 'completed')
            ORDER BY t.created_at DESC
        ";
        $tStmt = $this->db->prepare($ticketsSql);
        $tStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $tStmt->execute();
        $activeTickets = $tStmt->fetchAll(PDO::FETCH_ASSOC);
        // 3. Scheduled Maintenance Visits
        $visitsSql = "
            SELECT 
                mv.visit_id,
                mv.visit_date,
                mv.status,
                mv.status AS visit_status,
                mv.notes,
                loc.unit_name AS location_unit_name,
                loc.unit_type AS location_unit_type,
                creator.full_name AS scheduled_by_name,
                (SELECT COUNT(*) FROM SERVICE_JOB sj WHERE sj.visit_id = mv.visit_id) AS service_jobs_count
            FROM VISIT_ATTENDEE va
            INNER JOIN MAINTENANCE_VISIT mv ON mv.visit_id = va.visit_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = mv.location_org_unit_id
            LEFT JOIN APP_USER creator ON creator.user_id = mv.scheduled_by
            WHERE va.user_id = :tid
            ORDER BY mv.visit_date DESC
            LIMIT 10
        ";
        $vStmt = $this->db->prepare($visitsSql);
        $vStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $vStmt->execute();
        $maintenanceVisits = $vStmt->fetchAll(PDO::FETCH_ASSOC);
        // 4. Recently Resolved / Completed Tickets
        $resolvedSql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status,
                t.severity,
                t.resolution_summary,
                t.resolved_at,
                t.created_at,
                cp.problem_name,
                t.manual_problem_description,
                a.serial_number,
                at.type_name AS asset_type_name
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            WHERE ta.technician_id = :tid
              AND t.deleted_at IS NULL
              AND (ta.assignment_status = 'completed' OR t.status IN ('resolved', 'closed'))
            ORDER BY COALESCE(t.resolved_at, t.updated_at, t.created_at) DESC
            LIMIT 10
        ";
        $rStmt = $this->db->prepare($resolvedSql);
        $rStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $rStmt->execute();
        $completedTickets = $rStmt->fetchAll(PDO::FETCH_ASSOC);
        // 5. Reassignment Requests Submitted
        $reassignSql = "
            SELECT 
                rr.request_id,
                rr.reason,
                rr.request_status,
                rr.requested_at,
                rr.reviewed_at,
                t.ticket_id,
                t.ticket_number,
                reviewer.full_name AS reviewer_name,
                prop_tech.full_name AS proposed_technician_name
            FROM REASSIGNMENT_REQUEST rr
            INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN APP_USER reviewer ON reviewer.user_id = rr.reviewed_by
            LEFT JOIN APP_USER prop_tech ON prop_tech.user_id = rr.proposed_technician_id
            WHERE t.deleted_at IS NULL
              AND rr.requested_by = :tid
            ORDER BY rr.requested_at DESC
            LIMIT 10
        ";
        $rrStmt = $this->db->prepare($reassignSql);
        $rrStmt->bindValue(':tid', $technicianId, PDO::PARAM_INT);
        $rrStmt->execute();
        $reassignmentRequests = $rrStmt->fetchAll(PDO::FETCH_ASSOC);
        return [
            'technician' => $technician,
            'active_tickets' => $activeTickets,
            'maintenance_visits' => $maintenanceVisits,
            'completed_tickets' => $completedTickets,
            'reassignment_requests' => $reassignmentRequests,
        ];
    }
    /**
     * Retrieve comprehensive work and activity report for technicians within a selected timeframe.
     *
     * @param string $startDate YYYY-MM-DD
     * @param string $endDate YYYY-MM-DD
     * @param int|null $technicianId Optional filter for a specific technician
     * @return array<string, mixed>
     */
    public function getTechnicianWorkReport(string $startDate, string $endDate, ?int $technicianId = null): array
    {
        $startDateTime = $startDate . ' 00:00:00';
        $endDateTime = $endDate . ' 23:59:59';
        // 1. Fetch relevant technicians
        $techSql = "
            SELECT 
                u.user_id,
                u.user_id AS technician_id,
                u.full_name,
                u.username,
                u.email,
                u.account_status,
                o.org_unit_id,
                o.unit_name,
                o.unit_type
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = u.org_unit_id
            WHERE r.role_name = 'TECHNICIAN'
        ";
        $params = [];
        if ($technicianId !== null && $technicianId > 0) {
            $techSql .= " AND u.user_id = :tid";
            $params[':tid'] = $technicianId;
        }
        $techSql .= " ORDER BY u.full_name ASC";
        $techStmt = $this->db->prepare($techSql);
        $techStmt->execute($params);
        $technicians = $techStmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($technicians)) {
            return [
                'timeframe' => ['start_date' => $startDate, 'end_date' => $endDate],
                'summary' => [
                    'total_technicians' => 0,
                    'total_tickets_assigned' => 0,
                    'total_repairs_completed' => 0,
                    'total_visits_attended' => 0,
                    'total_reassignments_requested' => 0,
                ],
                'technicians' => [],
            ];
        }
        $techIds = array_column($technicians, 'user_id');
        $inPlaceholders = implode(',', array_fill(0, count($techIds), '?'));
        // 2. Query Ticket Assignments in timeframe
        $assignSql = "
            SELECT 
                ta.assignment_id,
                ta.ticket_id,
                ta.technician_id,
                ta.assigned_at,
                ta.acknowledged_at,
                ta.work_started_at,
                ta.work_ended_at,
                ta.assignment_status,
                t.ticket_number,
                t.status AS ticket_status,
                t.severity,
                t.problem_details,
                t.resolution_summary,
                t.resolved_at,
                t.affected_worker_name,
                cp.problem_name,
                t.manual_problem_description,
                a.serial_number,
                at.type_name AS asset_type_name,
                loc_unit.unit_name AS facility_name
            FROM TICKET_ASSIGNMENT ta
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            LEFT JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            LEFT JOIN ORG_UNIT loc_unit ON loc_unit.org_unit_id = a.current_location_org_unit_id
            WHERE ta.technician_id IN ($inPlaceholders)
              AND t.deleted_at IS NULL
              AND (
                  (ta.assigned_at BETWEEN ? AND ?)
                  OR (ta.work_started_at BETWEEN ? AND ?)
                  OR (ta.work_ended_at BETWEEN ? AND ?)
                  OR (t.resolved_at BETWEEN ? AND ?)
              )
            ORDER BY ta.assigned_at DESC
        ";
        $assignParams = array_merge(
            $techIds,
            [$startDateTime, $endDateTime],
            [$startDateTime, $endDateTime],
            [$startDateTime, $endDateTime],
            [$startDateTime, $endDateTime]
        );
        $aStmt = $this->db->prepare($assignSql);
        $aStmt->execute($assignParams);
        $assignments = $aStmt->fetchAll(PDO::FETCH_ASSOC);
        // 3. Query Maintenance Visits attended in timeframe
        $visitSql = "
            SELECT 
                va.user_id AS technician_id,
                mv.visit_id,
                mv.visit_date,
                mv.actual_start_at,
                mv.actual_end_at,
                mv.status,
                mv.notes,
                o.unit_name AS facility_name,
                COUNT(sj.job_id) AS service_jobs_count
            FROM VISIT_ATTENDEE va
            INNER JOIN MAINTENANCE_VISIT mv ON mv.visit_id = va.visit_id
            INNER JOIN ORG_UNIT o ON o.org_unit_id = mv.location_org_unit_id
            LEFT JOIN SERVICE_JOB sj ON sj.visit_id = mv.visit_id
            WHERE va.user_id IN ($inPlaceholders)
              AND mv.visit_date BETWEEN ? AND ?
            GROUP BY va.user_id, mv.visit_id, mv.visit_date, mv.actual_start_at, mv.actual_end_at, mv.status, mv.notes, o.unit_name
            ORDER BY mv.visit_date DESC
        ";
        $vStmt = $this->db->prepare($visitSql);
        $vStmt->execute(array_merge($techIds, [$startDate, $endDate]));
        $visits = $vStmt->fetchAll(PDO::FETCH_ASSOC);
        // 4. Query Reassignments in timeframe
        $reassignSql = "
            SELECT 
                rr.request_id,
                rr.requested_by AS technician_id,
                rr.reason,
                rr.request_status,
                rr.requested_at,
                rr.reviewed_at,
                t.ticket_number,
                reviewer.full_name AS reviewer_name,
                prop_tech.full_name AS proposed_technician_name
            FROM REASSIGNMENT_REQUEST rr
            INNER JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = rr.assignment_id
            INNER JOIN TICKET t ON t.ticket_id = ta.ticket_id
            LEFT JOIN APP_USER reviewer ON reviewer.user_id = rr.reviewed_by
            LEFT JOIN APP_USER prop_tech ON prop_tech.user_id = rr.proposed_technician_id
            WHERE rr.requested_by IN ($inPlaceholders)
              AND t.deleted_at IS NULL
              AND rr.requested_at BETWEEN ? AND ?
            ORDER BY rr.requested_at DESC
        ";
        $rStmt = $this->db->prepare($reassignSql);
        $rStmt->execute(array_merge($techIds, [$startDateTime, $endDateTime]));
        $reassignments = $rStmt->fetchAll(PDO::FETCH_ASSOC);
        // Grouping per technician
        $groupedAssignments = [];
        foreach ($assignments as $a) {
            $groupedAssignments[(int)$a['technician_id']][] = $a;
        }
        $groupedVisits = [];
        foreach ($visits as $v) {
            $groupedVisits[(int)$v['technician_id']][] = $v;
        }
        $groupedReassign = [];
        foreach ($reassignments as $r) {
            $groupedReassign[(int)$r['technician_id']][] = $r;
        }
        $grandAssigned = 0;
        $grandResolved = 0;
        $grandVisits = 0;
        $grandReassign = 0;
        $techReports = [];
        foreach ($technicians as $tech) {
            $tid = (int) $tech['user_id'];
            $techAssigns = $groupedAssignments[$tid] ?? [];
            $techVisits = $groupedVisits[$tid] ?? [];
            $techReassign = $groupedReassign[$tid] ?? [];
            $assignedCount = 0;
            $resolvedCount = 0;
            $inProgressCount = 0;
            $turnaroundHours = [];
            foreach ($techAssigns as $item) {
                $assignedCount++;
                if ($item['assignment_status'] === 'completed' || $item['ticket_status'] === 'resolved' || $item['ticket_status'] === 'closed') {
                    $resolvedCount++;
                    $start = $item['work_started_at'] ?: $item['assigned_at'];
                    $end = $item['work_ended_at'] ?: $item['resolved_at'];
                    if ($start && $end) {
                        $diff = strtotime($end) - strtotime($start);
                        if ($diff > 0) {
                            $turnaroundHours[] = round($diff / 3600, 1);
                        }
                    }
                } elseif ($item['assignment_status'] === 'working' || $item['assignment_status'] === 'assigned') {
                    $inProgressCount++;
                }
            }
            $avgTurnaround = !empty($turnaroundHours)
                ? round(array_sum($turnaroundHours) / count($turnaroundHours), 1)
                : null;
            $grandAssigned += $assignedCount;
            $grandResolved += $resolvedCount;
            $grandVisits += count($techVisits);
            $grandReassign += count($techReassign);
            $techReports[] = [
                'technician' => $tech,
                'metrics' => [
                    'assigned_count' => $assignedCount,
                    'resolved_count' => $resolvedCount,
                    'in_progress_count' => $inProgressCount,
                    'visits_count' => count($techVisits),
                    'reassignments_count' => count($techReassign),
                    'avg_turnaround_hours' => $avgTurnaround,
                ],
                'assignments' => $techAssigns,
                'maintenance_visits' => $techVisits,
                'reassignment_requests' => $techReassign,
            ];
        }
        return [
            'timeframe' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'summary' => [
                'total_technicians' => count($technicians),
                'total_tickets_assigned' => $grandAssigned,
                'total_repairs_completed' => $grandResolved,
                'total_visits_attended' => $grandVisits,
                'total_reassignments_requested' => $grandReassign,
            ],
            'technicians' => $techReports,
        ];
    }
}
