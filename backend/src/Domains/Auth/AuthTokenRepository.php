<?php

declare(strict_types=1);

namespace App\Domains\Auth;

use App\Core\Database;
use PDO;
use PDOException;

/**
 * Repository for AUTH_TOKEN session lifecycle and revocation.
 */
class AuthTokenRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Persist a new hashed token with expiration.
     */
    public function createToken(int $userId, string $tokenHash, string $expiresAt): bool
    {
        $stmt = $this->prepareAndExecuteTokenStatement(
            "INSERT INTO %s (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, :expires_at)",
            [
                ':user_id' => [$userId, PDO::PARAM_INT],
                ':token_hash' => [$tokenHash, PDO::PARAM_STR],
                ':expires_at' => [$expiresAt, PDO::PARAM_STR],
            ]
        );

        return $stmt !== null;
    }

    /**
     * Retrieve active token record joined with user identity, role, and organizational unit.
     */
    public function findActiveToken(string $tokenHash): ?array
    {
        $canonicalTables = [
            'AUTH_TOKEN' => 'AUTH_TOKEN',
            'APP_USER' => 'APP_USER',
            'APP_ROLE' => 'APP_ROLE',
            'ORG_UNIT' => 'ORG_UNIT',
        ];
        $allUserCols = [
            'employee_number' => true,
            'designation' => true,
            'contact_number' => true,
        ];
        $allOrgCols = ['parent_org_unit_id' => true];

        try {
            return $this->executeActiveTokenQuery($canonicalTables, $allUserCols, $allOrgCols, $tokenHash);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }

            $tables = Database::resolveTableNames($this->db, ['AUTH_TOKEN', 'APP_USER', 'APP_ROLE', 'ORG_UNIT']);
            $userCols = Database::resolveTableColumns($this->db, $tables['APP_USER'], ['employee_number', 'designation', 'contact_number']);
            $orgCols = Database::resolveTableColumns($this->db, $tables['ORG_UNIT'], ['parent_org_unit_id']);

            return $this->executeActiveTokenQuery($tables, $userCols, $orgCols, $tokenHash);
        }
    }

    /**
     * Revoke a specific token.
     */
    public function revokeToken(string $tokenHash): bool
    {
        $stmt = $this->prepareAndExecuteTokenStatement(
            "UPDATE %s SET revoked_at = COALESCE(revoked_at, NOW()) WHERE token_hash = :token_hash AND revoked_at IS NULL",
            [':token_hash' => [$tokenHash, PDO::PARAM_STR]]
        );

        return $stmt !== null;
    }

    /**
     * Revoke all tokens for a given user.
     */
    public function revokeAllUserTokens(int $userId): bool
    {
        $stmt = $this->prepareAndExecuteTokenStatement(
            "UPDATE %s SET revoked_at = COALESCE(revoked_at, NOW()) WHERE user_id = :user_id AND revoked_at IS NULL",
            [':user_id' => [$userId, PDO::PARAM_INT]]
        );

        return $stmt !== null;
    }

    /**
     * Delete expired or revoked tokens older than retention cutoff.
     */
    public function purgeStaleTokens(int $daysOld = 7): int
    {
        $stmt = $this->prepareAndExecuteTokenStatement(
            "DELETE FROM %s WHERE expires_at < DATE_SUB(NOW(), INTERVAL :days DAY) OR (revoked_at IS NOT NULL AND created_at < DATE_SUB(NOW(), INTERVAL :days DAY))",
            [':days' => [$daysOld, PDO::PARAM_INT]]
        );

        return $stmt !== null ? $stmt->rowCount() : 0;
    }

    /**
     * @param array<string, string> $tables
     * @param array<string, bool> $userCols
     * @param array<string, bool> $orgCols
     * @return array<string, mixed>|null
     */
    private function executeActiveTokenQuery(array $tables, array $userCols, array $orgCols, string $tokenHash): ?array
    {
        $empNoSelect = !empty($userCols['employee_number']) ? 'u.employee_number' : 'NULL AS employee_number';
        $desigSelect = !empty($userCols['designation']) ? 'u.designation' : 'NULL AS designation';
        $contactSelect = !empty($userCols['contact_number']) ? 'u.contact_number' : 'NULL AS contact_number';

        $hasParent = !empty($orgCols['parent_org_unit_id']);
        $parentSelect = $hasParent
            ? "ou.parent_org_unit_id,\n                p.unit_name AS parent_unit_name,\n                p.unit_type AS parent_unit_type"
            : "NULL AS parent_org_unit_id,\n                '' AS parent_unit_name,\n                '' AS parent_unit_type";
        $parentJoin = $hasParent
            ? "\n            LEFT JOIN {$tables['ORG_UNIT']} p ON p.org_unit_id = ou.parent_org_unit_id"
            : '';

        $sql = "
            SELECT
                t.token_id,
                t.user_id,
                t.token_hash,
                t.expires_at,
                t.revoked_at,
                t.created_at,
                u.username,
                u.email,
                u.full_name,
                u.account_status,
                {$empNoSelect},
                {$desigSelect},
                {$contactSelect},
                r.role_name,
                ou.org_unit_id,
                ou.unit_name,
                ou.unit_type,
                {$parentSelect}
            FROM {$tables['AUTH_TOKEN']} t
            INNER JOIN {$tables['APP_USER']} u ON t.user_id = u.user_id
            INNER JOIN {$tables['APP_ROLE']} r ON u.role_id = r.role_id
            LEFT JOIN {$tables['ORG_UNIT']} ou ON u.org_unit_id = ou.org_unit_id{$parentJoin}
            WHERE t.token_hash = :token_hash
              AND t.revoked_at IS NULL
              AND t.expires_at > NOW()
              AND u.account_status = 'active'
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':token_hash', $tokenHash, PDO::PARAM_STR);
        $stmt->execute();

        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        return $record ?: null;
    }

    /**
     * @param array<string, array{0: mixed, 1: int}> $bindings
     * @return \PDOStatement|null
     */
    private function prepareAndExecuteTokenStatement(string $sqlTemplate, array $bindings)
    {
        try {
            return $this->runPrepared(sprintf($sqlTemplate, 'AUTH_TOKEN'), $bindings);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }
            $tables = Database::resolveTableNames($this->db, ['AUTH_TOKEN']);
            return $this->runPrepared(sprintf($sqlTemplate, $tables['AUTH_TOKEN']), $bindings);
        }
    }

    /**
     * @param array<string, array{0: mixed, 1: int}> $bindings
     * @return \PDOStatement|null
     */
    private function runPrepared(string $sql, array $bindings)
    {
        $stmt = $this->db->prepare($sql);
        foreach ($bindings as $param => $spec) {
            $stmt->bindValue($param, $spec[0], $spec[1]);
        }
        return $stmt->execute() ? $stmt : null;
    }
}

