<?php

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Error: This tool must be executed from the command line.\n");
    exit(1);
}

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;

echo "========================================================\n";
echo "  SLR ICT Support - Restore Sub-Departments & Branches  \n";
echo "========================================================\n\n";

$seedFile = __DIR__ . '/../database/seeds/slr_subdepartments_and_branches.sql';
if (!is_file($seedFile)) {
    fwrite(STDERR, "[ERROR] Seed SQL file not found: {$seedFile}\n");
    exit(1);
}

$sql = (string) file_get_contents($seedFile);
$db = Database::getConnection();

try {
    $db->exec($sql);

    $rootCount = (int) Database::queryStatement(
        $db,
        "SELECT COUNT(*) FROM ORG_UNIT WHERE parent_org_unit_id IS NULL AND status = 'active'"
    )->fetchColumn();

    $gmBranchesCount = (int) Database::queryStatement(
        $db,
        "SELECT COUNT(*) FROM ORG_UNIT child
         INNER JOIN ORG_UNIT parent ON parent.org_unit_id = child.parent_org_unit_id
         WHERE parent.unit_name = 'General Manager\'s Office' AND child.status = 'active'"
    )->fetchColumn();

    echo "  [OK] Seed file applied: backend/database/seeds/slr_subdepartments_and_branches.sql\n";
    echo "  [OK] Active top-level Sub-Departments: {$rootCount}\n";
    echo "  [OK] Active General Manager's Office Divisions/Branches/Units: {$gmBranchesCount}\n\n";
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Failed to restore organization structure: " . $e->getMessage() . "\n");
    exit(1);
}

