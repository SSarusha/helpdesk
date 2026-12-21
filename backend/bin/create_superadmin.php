<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Super Admin Provisioning & Password Rotation CLI Utility
 *
 * Usage:
 *   php backend/bin/create_superadmin.php
 *   php backend/bin/create_superadmin.php [username] [email] [password]
 */

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;
use App\Core\Security\PasswordPolicy;

if (PHP_SAPI !== 'cli') {
    echo "This script can only be run from the command line.\n";
    exit(1);
}

echo "========================================================\n";
echo "  SLR ICT Support - Super Administrator Provisioning    \n";
echo "========================================================\n\n";

$cliArgs = array_slice($argv, 1);

$username = $cliArgs[0] ?? null;
$email = $cliArgs[1] ?? null;
$password = $cliArgs[2] ?? null;

function prompt(string $label, string $default = ''): string
{
    $promptText = $default !== '' ? "{$label} [{$default}]: " : "{$label}: ";
    echo $promptText;
    $input = trim((string) fgets(STDIN));
    return $input !== '' ? $input : $default;
}

if ($username === null || $username === '') {
    $username = prompt('Enter Super Admin username', 'superadmin');
}

if ($email === null || $email === '') {
    $email = prompt('Enter Super Admin email', 'superadmin@railway.gov.lk');
}

$fullName = 'SLR System Administrator';

if ($password === null || $password === '') {
    echo "Enter password (leave blank to generate a secure random password): ";
    $password = trim((string) fgets(STDIN));
    if ($password === '') {
        $password = bin2hex(random_bytes(8)) . '!A1'; // 19 chars, meets all complexity
        echo "Generated secure password: {$password}\n";
    }
}

try {
    PasswordPolicy::validate($password);
} catch (InvalidArgumentException $e) {
    echo "\n[ERROR] Password does not meet security policy: " . $e->getMessage() . "\n";
    exit(1);
}

try {
    $db = Database::getConnection();

    // Find role_id for SUPER_ADMIN
    $stmt = $db->prepare("SELECT role_id FROM APP_ROLE WHERE role_name = 'SUPER_ADMIN' LIMIT 1");
    $stmt->execute();
    $roleId = $stmt->fetchColumn();

    if (!$roleId) {
        $stmt = $db->prepare("SELECT role_id FROM app_role WHERE role_name = 'SUPER_ADMIN' LIMIT 1");
        $stmt->execute();
        $roleId = $stmt->fetchColumn();
    }

    if (!$roleId) {
        echo "[ERROR] SUPER_ADMIN role not found in database.\n";
        exit(1);
    }

    // Check default org unit (1)
    $stmt = $db->prepare("SELECT org_unit_id FROM ORG_UNIT WHERE org_unit_id = 1 LIMIT 1");
    $stmt->execute();
    $orgUnitId = $stmt->fetchColumn() ?: 1;

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Check if user exists
    $stmt = $db->prepare("SELECT user_id FROM APP_USER WHERE username = :username OR email = :email LIMIT 1");
    $stmt->execute([':username' => $username, ':email' => $email]);
    $existingUserId = $stmt->fetchColumn();

    if ($existingUserId) {
        $updateSql = "UPDATE APP_USER 
                      SET password_hash = :hash, 
                          account_status = 'active',
                          failed_login_attempts = 0,
                          locked_until = NULL,
                          must_change_password = 0
                      WHERE user_id = :uid";
        $stmt = $db->prepare($updateSql);
        $stmt->execute([':hash' => $passwordHash, ':uid' => $existingUserId]);
        echo "\n[SUCCESS] Super Admin account '{$username}' (ID: {$existingUserId}) password successfully updated.\n";
    } else {
        $insertSql = "INSERT INTO APP_USER (org_unit_id, role_id, full_name, username, email, password_hash, account_status, must_change_password, failed_login_attempts)
                      VALUES (:org_unit_id, :role_id, :full_name, :username, :email, :password_hash, 'active', 0, 0)";
        $stmt = $db->prepare($insertSql);
        $stmt->execute([
            ':org_unit_id' => $orgUnitId,
            ':role_id' => $roleId,
            ':full_name' => $fullName,
            ':username' => $username,
            ':email' => $email,
            ':password_hash' => $passwordHash,
        ]);
        $newId = $db->lastInsertId();
        echo "\n[SUCCESS] Super Admin account '{$username}' (ID: {$newId}) successfully created.\n";
    }

    echo "Account Status: ACTIVE\n";
    echo "Username: {$username}\n";
    echo "Email: {$email}\n";
    echo "\nNote: Store your password securely. It is not saved in any repository file.\n";
    echo "========================================================\n";
} catch (Throwable $e) {
    echo "\n[ERROR] Failed to provision Super Admin: " . $e->getMessage() . "\n";
    exit(1);
}
