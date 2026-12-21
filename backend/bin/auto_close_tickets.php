<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Automated Resolution Inactivity Closer CLI Script
 *
 * Scans for tickets in 'resolved' state where resolved_at (or updated_at) is older
 * than the configured threshold (default: 5 days) without client confirmation or reopening,
 * and automatically transitions them to 'closed' with an audit event and notification.
 */

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;

$options = getopt('d::v', ['days::', 'dry-run', 'verbose']);
$days = isset($options['days']) ? (int) $options['days'] : (isset($options['d']) ? (int) $options['d'] : 5);
if ($days < 1) {
    $days = 5;
}
$isDryRun = isset($options['dry-run']);
$isVerbose = isset($options['verbose']) || isset($options['v']);

echo "========================================================\n";
echo "  SLR ICT Support - Auto-Close Resolved Tickets Cron    \n";
echo "========================================================\n";
echo "  Threshold: {$days} days of inactivity in 'resolved' state\n";
echo "  Execution Mode: " . ($isDryRun ? "DRY-RUN (No changes applied)" : "LIVE MUTATION") . "\n";
echo "--------------------------------------------------------\n\n";

$db = Database::getConnection();

try {
    $sql = "
        SELECT 
            t.ticket_id,
            t.ticket_number,
            t.submitted_by,
            t.status,
            t.resolved_at,
            t.updated_at,
            u.full_name AS submitter_name,
            DATEDIFF(NOW(), COALESCE(t.resolved_at, t.updated_at)) AS days_inactive
        FROM TICKET t
        LEFT JOIN APP_USER u ON u.user_id = t.submitted_by
        WHERE t.status = 'resolved'
          AND t.deleted_at IS NULL
          AND COALESCE(t.resolved_at, t.updated_at) <= DATE_SUB(NOW(), INTERVAL :days DAY)
        ORDER BY t.ticket_id ASC
    ";

    $stmt = $db->prepare($sql);
    $stmt->bindValue(':days', $days, \PDO::PARAM_INT);
    $stmt->execute();
    $candidates = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    $count = count($candidates);
    echo "Found {$count} candidate ticket(s) eligible for auto-closure.\n\n";

    if ($count === 0) {
        echo "No inactive resolved tickets to process.\n";
        echo "========================================================\n";
        exit(0);
    }

    $closedCount = 0;

    foreach ($candidates as $ticket) {
        $ticketId = (int) $ticket['ticket_id'];
        $ticketNumber = (string) $ticket['ticket_number'];
        $daysInactive = (int) $ticket['days_inactive'];
        $submitterId = !empty($ticket['submitted_by']) ? (int) $ticket['submitted_by'] : null;

        echo "  - Processing Ticket #{$ticketNumber} (ID: {$ticketId}, Inactive: {$daysInactive} days)... ";

        if ($isDryRun) {
            echo "[WOULD CLOSE]\n";
            continue;
        }

        $db->beginTransaction();
        try {
            // 1. Transition ticket to closed
            $updateStmt = $db->prepare("
                UPDATE TICKET
                SET status = 'closed',
                    acceptance_status = 'accepted',
                    closed_at = NOW()
                WHERE ticket_id = :ticket_id
            ");
            $updateStmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
            $updateStmt->execute();

            // 2. Insert audit event
            $eventStmt = $db->prepare("
                INSERT INTO TICKET_EVENT (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, reason, occurred_at)
                VALUES (:ticket_id, NULL, 'auto_closed', 'resolved', 'closed', :details, :reason, NOW())
            ");
            $eventStmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
            $eventStmt->bindValue(':details', "Ticket automatically closed after {$daysInactive} days of resolution inactivity.", \PDO::PARAM_STR);
            $eventStmt->bindValue(':reason', "Resolution auto-accepted per Sri Lanka Railways policy after {$days} days.", \PDO::PARAM_STR);
            $eventStmt->execute();

            // 3. Dispatch notification to submitter if user exists
            if ($submitterId !== null && $submitterId > 0) {
                $notifStmt = $db->prepare("
                    INSERT INTO NOTIFICATION (user_id, ticket_id, notification_type, message, created_at)
                    VALUES (:user_id, :ticket_id, 'ticket_auto_closed', :message, NOW())
                ");
                $notifStmt->bindValue(':user_id', $submitterId, \PDO::PARAM_INT);
                $notifStmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
                $notifStmt->bindValue(':message', "Support Ticket {$ticketNumber} has been automatically closed after {$days} days in resolved state.", \PDO::PARAM_STR);
                $notifStmt->execute();
            }

            $db->commit();
            $closedCount++;
            echo "[CLOSED]\n";
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            echo "[FAILED: " . $e->getMessage() . "]\n";
        }
    }

    echo "\n--------------------------------------------------------\n";
    if ($isDryRun) {
        echo "Dry run complete. {$count} ticket(s) inspected, 0 modified.\n";
    } else {
        echo "Auto-close complete. {$closedCount} / {$count} ticket(s) closed successfully.\n";
    }
    echo "========================================================\n";

} catch (\Throwable $e) {
    echo "\n[CRITICAL ERROR] " . $e->getMessage() . "\n";
    exit(1);
}
