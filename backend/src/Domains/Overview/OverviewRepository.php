<?php

declare(strict_types=1);

namespace App\Domains\Overview;

use App\Core\Database;
use PDO;

/**
 * Repository for Admin dashboard metrics, timeline trends, and status distributions.
 */
class OverviewRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Get aggregated operational metrics for the Admin Dashboard.
     *
     * @return array{
     *     pending_triage: int,
     *     active_repairs: int,
     *     resolved_review: int,
     *     closed_tickets: int,
     *     total_assets: int,
     *     active_technicians: int,
     *     analytics: array<string, mixed>
     * }
     */
    public function getOverviewMetrics(): array
    {
        $metrics = [
            'pending_triage' => 0,
            'active_repairs' => 0,
            'resolved_review' => 0,
            'closed_tickets' => 0,
            'total_assets' => 0,
            'active_technicians' => 0,
            'device_in_transit' => 0,
        ];

        // 1. Ticket status counts
        $ticketSql = "
            SELECT status, COUNT(*) AS cnt
            FROM TICKET
            WHERE deleted_at IS NULL
              AND department_review_status IN ('not_required', 'accepted')
            GROUP BY status
        ";
        $ticketStmt = Database::queryStatement($this->db, $ticketSql);
        while ($row = $ticketStmt->fetch(PDO::FETCH_ASSOC)) {
            $status = (string) $row['status'];
            $cnt = (int) $row['cnt'];
            if ($status === 'device_in_transit') {
                $metrics['device_in_transit'] += $cnt;
            }
            if (in_array($status, ['submitted', 'accepted'], true)) {
                $metrics['pending_triage'] += $cnt;
            } elseif (in_array($status, [
                'assigned', 'in_progress', 'reopened', 'under_inspection',
                'handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect'
            ], true)) {
                $metrics['active_repairs'] += $cnt;
            } elseif ($status === 'resolved') {
                $metrics['resolved_review'] += $cnt;
            } elseif ($status === 'closed') {
                $metrics['closed_tickets'] += $cnt;
            }
        }

        // 2. Total assets
        $assetStmt = Database::queryStatement($this->db, "SELECT COUNT(*) FROM ASSET WHERE lifecycle_status != 'retired'");
        $metrics['total_assets'] = (int) $assetStmt->fetchColumn();

        // 3. Active technicians count
        $techSql = "
            SELECT COUNT(*) 
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE r.role_name = 'TECHNICIAN' AND u.account_status = 'active'
        ";
        $metrics['active_technicians'] = (int) Database::queryStatement($this->db, $techSql)->fetchColumn();

        // 4. Visual chart analytics & distributions
        $metrics['analytics'] = $this->getOverviewAnalytics(14);

        return $metrics;
    }

    /**
     * Compute visual analytics and distribution metrics for dashboard charts.
     *
     * @param int $trendDays Number of days for timeline history (default 14)
     * @return array{
     *     ticket_trends: array<int, array{date: string, label: string, opened: int, resolved: int}>,
     *     severity_distribution: array<string, int>,
     *     top_problems: array<int, array{name: string, count: int}>,
     *     asset_conditions: array<string, int>,
     *     asset_lifecycles: array<string, int>
     * }
     */
    public function getOverviewAnalytics(int $trendDays = 14): array
    {
        if ($trendDays < 3 || $trendDays > 90) {
            $trendDays = 14;
        }

        // 1. Timeline Trends (Past N days continuous window)
        $timeline = [];
        for ($i = $trendDays - 1; $i >= 0; $i--) {
            $ts = strtotime("-{$i} days");
            $d = date('Y-m-d', $ts);
            $timeline[$d] = [
                'date' => $d,
                'label' => date('M j', $ts),
                'opened' => 0,
                'resolved' => 0,
            ];
        }

        $startDate = date('Y-m-d', strtotime('-' . ($trendDays - 1) . ' days')) . ' 00:00:00';

        // Opened tickets in window
        $openedStmt = $this->db->prepare("
            SELECT DATE(created_at) AS log_date, COUNT(*) AS cnt
            FROM TICKET
            WHERE deleted_at IS NULL
              AND created_at >= ?
            GROUP BY DATE(created_at)
        ");
        $openedStmt->execute([$startDate]);
        while ($row = $openedStmt->fetch(PDO::FETCH_ASSOC)) {
            $d = (string) $row['log_date'];
            if (isset($timeline[$d])) {
                $timeline[$d]['opened'] = (int) $row['cnt'];
            }
        }

        // Resolved or closed tickets in window
        $resolvedStmt = $this->db->prepare("
            SELECT DATE(COALESCE(resolved_at, closed_at, updated_at)) AS log_date, COUNT(*) AS cnt
            FROM TICKET
            WHERE deleted_at IS NULL
              AND status IN ('resolved', 'closed')
              AND COALESCE(resolved_at, closed_at, updated_at) >= ?
            GROUP BY DATE(COALESCE(resolved_at, closed_at, updated_at))
        ");
        $resolvedStmt->execute([$startDate]);
        while ($row = $resolvedStmt->fetch(PDO::FETCH_ASSOC)) {
            $d = (string) $row['log_date'];
            if (isset($timeline[$d])) {
                $timeline[$d]['resolved'] = (int) $row['cnt'];
            }
        }

        $ticketTrends = array_values($timeline);

        // 2. Active Incidents Severity Distribution
        $severityDistribution = [
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
        ];
        $sevStmt = Database::queryStatement($this->db, "
            SELECT severity, COUNT(*) AS cnt
            FROM TICKET
            WHERE deleted_at IS NULL
              AND status NOT IN ('closed', 'rejected')
            GROUP BY severity
        ");
        while ($row = $sevStmt->fetch(PDO::FETCH_ASSOC)) {
            $sev = strtolower((string) $row['severity']);
            if (array_key_exists($sev, $severityDistribution)) {
                $severityDistribution[$sev] = (int) $row['cnt'];
            }
        }

        // 3. Top 5 Recurring Common Problems
        $topProblems = [];
        $probStmt = Database::queryStatement($this->db, "
            SELECT 
                COALESCE(cp.problem_name, 'Other / Uncategorized') AS problem_name,
                COUNT(t.ticket_id) AS incident_count
            FROM TICKET t
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            WHERE t.deleted_at IS NULL
            GROUP BY COALESCE(cp.problem_name, 'Other / Uncategorized')
            ORDER BY incident_count DESC
            LIMIT 5
        ");
        while ($row = $probStmt->fetch(PDO::FETCH_ASSOC)) {
            $topProblems[] = [
                'name' => (string) $row['problem_name'],
                'count' => (int) $row['incident_count'],
            ];
        }

        // 4. Asset Condition Profile (Excluding retired)
        $assetConditions = [
            'working' => 0,
            'faulty' => 0,
            'unrepairable' => 0,
            'unknown' => 0,
        ];
        $condStmt = Database::queryStatement($this->db, "
            SELECT current_condition, COUNT(*) AS cnt
            FROM ASSET
            WHERE lifecycle_status != 'retired'
            GROUP BY current_condition
        ");
        while ($row = $condStmt->fetch(PDO::FETCH_ASSOC)) {
            $c = strtolower((string) $row['current_condition']);
            if ($c === 'beyond_repair') {
                $c = 'unrepairable';
            }
            if (array_key_exists($c, $assetConditions)) {
                $assetConditions[$c] = (int) $row['cnt'];
            }
        }

        // 5. Asset Lifecycle Status Profile
        $assetLifecycles = [
            'in_service' => 0,
            'under_repair' => 0,
            'in_storage' => 0,
            'retired' => 0,
        ];
        $lifeStmt = Database::queryStatement($this->db, "
            SELECT lifecycle_status, COUNT(*) AS cnt
            FROM ASSET
            GROUP BY lifecycle_status
        ");
        while ($row = $lifeStmt->fetch(PDO::FETCH_ASSOC)) {
            $ls = strtolower((string) $row['lifecycle_status']);
            if (array_key_exists($ls, $assetLifecycles)) {
                $assetLifecycles[$ls] = (int) $row['cnt'];
            }
        }

        return [
            'ticket_trends' => $ticketTrends,
            'severity_distribution' => $severityDistribution,
            'top_problems' => $topProblems,
            'asset_conditions' => $assetConditions,
            'asset_lifecycles' => $assetLifecycles,
        ];
    }
}
