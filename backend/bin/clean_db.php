<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;

echo "========================================================\n";
echo "  SLR ICT Support - Database Reset & Baseline Restore   \n";
echo "========================================================\n\n";

$db = Database::getConnection();

try {
    $db->exec("SET FOREIGN_KEY_CHECKS = 0");

    $tablesToWipe = [
        'branch_network_history',
        'ticket_attachment',
        'ticket_inspection_note',
        'ticket_inspection',
        'ticket_event',
        'reassignment_request',
        'equipment_handover',
        'repair_dependency',
        'ticket_assignment',
        'ticket',
        'job_service_type',
        'service_job',
        'visit_attendee',
        'maintenance_visit',
        'asset_condition_history',
        'asset',
        'notification',
        'auth_token',
    ];

    foreach ($tablesToWipe as $table) {
        $db->exec("DELETE FROM `{$table}`");
        $db->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        echo "  [CLEARED] {$table}\n";
    }

    // Retain only the 4 baseline seed accounts (IDs 1, 2, 3, 4)
    $deletedUsers = $db->exec("DELETE FROM app_user WHERE user_id NOT IN (1, 2, 3, 4)");
    $db->exec("ALTER TABLE app_user AUTO_INCREMENT = 5");
    echo "  [PURGED] Removed {$deletedUsers} non-baseline user accounts.\n";

    // Ensure baseline accounts are active and unlocked
    $db->exec("UPDATE app_user SET account_status = 'active', failed_login_attempts = 0, locked_until = NULL, must_change_password = 0 WHERE user_id IN (1, 2, 3, 4)");

    $db->exec("SET FOREIGN_KEY_CHECKS = 1");

    // Ensure the official SLR Sub-Departments and Branches structure is present/restored
    $orgSeedFile = __DIR__ . '/../database/seeds/slr_subdepartments_and_branches.sql';
    if (is_file($orgSeedFile)) {
        $orgSeedSql = (string) file_get_contents($orgSeedFile);
        if (trim($orgSeedSql) !== '') {
            $db->exec($orgSeedSql);
            echo "  [RESTORED] Official SLR Sub-Departments & Branches verified/restored.\n";
        }
    }

    echo "\n--------------------------------------------------------\n";
    echo "Database successfully cleaned! Baseline state restored.\n";
    echo "Active accounts in database:\n";

    $users = Database::queryStatement($db, "
        SELECT u.user_id, u.username, u.full_name, u.email, r.role_name 
        FROM app_user u 
        JOIN app_role r ON u.role_id = r.role_id 
        ORDER BY u.user_id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($users as $u) {
        echo "  - User {$u['user_id']}: {$u['username']} ({$u['role_name']}) - {$u['full_name']}\n";
    }

    echo "========================================================\n";
} catch (Throwable $e) {
    $db->exec("SET FOREIGN_KEY_CHECKS = 1");
    echo "[ERROR] Database cleanup failed: " . $e->getMessage() . "\n";
    exit(1);
}
