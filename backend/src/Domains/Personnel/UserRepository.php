<?php
declare(strict_types=1);
namespace App\Domains\Personnel;
use App\Core\Database;
use App\Domains\Auth\AuthTokenRepository;
use PDO;
use PDOException;
use RuntimeException;
/**
 * Repository for APP_USER and related identity queries.
 * Strictly uses PDO prepared statements to enforce complete immunity against SQL injection.
 */
class UserRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Retrieve a user by username or email, including assigned role and organizational unit.
     *
     * @param string $identifier Username or email address
     * @return array<string, mixed>|null Associative array of user data or null if not found
     */
    public function findByUsernameOrEmail(string $identifier): ?array
    {
        return $this->fetchIdentity(
            'u.username = :username OR u.email = :email',
            [
                ':username' => [$identifier, PDO::PARAM_STR],
                ':email' => [$identifier, PDO::PARAM_STR],
            ],
            true
        );
    }

    /**
     * Retrieve a user by user_id with role and org unit details.
     *
     * @param int $userId User ID
     * @return array<string, mixed>|null
     */
    public function findById(int $userId): ?array
    {
        return $this->fetchIdentity(
            'u.user_id = :user_id',
            [':user_id' => [$userId, PDO::PARAM_INT]],
            false
        );
    }

    /**
     * Execute user identity lookup with fallback for pre-migration columns or lowercase table names.
     *
     * @param array<string, array{0: mixed, 1: int}> $bindings
     * @return array<string, mixed>|null
     */
    private function fetchIdentity(string $whereClause, array $bindings, bool $includePasswordHash): ?array
    {
        $canonicalTables = [
            'APP_USER' => 'APP_USER',
            'APP_ROLE' => 'APP_ROLE',
            'ORG_UNIT' => 'ORG_UNIT',
        ];
        $allUserCols = [
            'employee_number' => true,
            'designation' => true,
            'contact_number' => true,
            'must_change_password' => true,
            'failed_login_attempts' => true,
            'locked_until' => true,
        ];
        $allOrgCols = ['parent_org_unit_id' => true];

        try {
            $sql = $this->buildIdentitySql($canonicalTables, $allUserCols, $allOrgCols, $whereClause, $includePasswordHash);
            return $this->executeIdentitySql($sql, $bindings);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }

            $tables = Database::resolveTableNames($this->db, ['APP_USER', 'APP_ROLE', 'ORG_UNIT']);
            $userCols = Database::resolveTableColumns($this->db, $tables['APP_USER'], [
                'employee_number', 'designation', 'contact_number',
                'must_change_password', 'failed_login_attempts', 'locked_until'
            ]);
            $orgCols = Database::resolveTableColumns($this->db, $tables['ORG_UNIT'], ['parent_org_unit_id']);

            $fallbackSql = $this->buildIdentitySql($tables, $userCols, $orgCols, $whereClause, $includePasswordHash);
            return $this->executeIdentitySql($fallbackSql, $bindings);
        }
    }

    /**
     * @param array<string, string> $tables
     * @param array<string, bool> $userCols
     * @param array<string, bool> $orgCols
     */
    private function buildIdentitySql(
        array $tables,
        array $userCols,
        array $orgCols,
        string $whereClause,
        bool $includePasswordHash
    ): string {
        $passwordSelect = $includePasswordHash ? "u.password_hash,\n                " : '';
        $empNoSelect = !empty($userCols['employee_number']) ? 'u.employee_number' : 'NULL AS employee_number';
        $desigSelect = !empty($userCols['designation']) ? 'u.designation' : 'NULL AS designation';
        $contactSelect = !empty($userCols['contact_number']) ? 'u.contact_number' : 'NULL AS contact_number';
        $mustChangeSelect = !empty($userCols['must_change_password']) ? 'u.must_change_password' : '0 AS must_change_password';
        $failedAttemptsSelect = !empty($userCols['failed_login_attempts']) ? 'u.failed_login_attempts' : '0 AS failed_login_attempts';
        $lockedUntilSelect = !empty($userCols['locked_until']) ? 'u.locked_until' : 'NULL AS locked_until';

        $hasParent = !empty($orgCols['parent_org_unit_id']);
        $parentSelect = $hasParent
            ? "o.parent_org_unit_id,\n                p.unit_name AS parent_unit_name,\n                p.unit_type AS parent_unit_type"
            : "NULL AS parent_org_unit_id,\n                '' AS parent_unit_name,\n                '' AS parent_unit_type";
        $parentJoin = $hasParent
            ? "\n            LEFT JOIN {$tables['ORG_UNIT']} p ON p.org_unit_id = o.parent_org_unit_id"
            : '';

        return "
            SELECT
                u.user_id,
                u.org_unit_id,
                u.role_id,
                u.full_name,
                u.username,
                u.email,
                {$passwordSelect}u.account_status,
                {$mustChangeSelect},
                {$failedAttemptsSelect},
                {$lockedUntilSelect},
                {$empNoSelect},
                {$desigSelect},
                {$contactSelect},
                r.role_name,
                o.unit_name,
                o.unit_type,
                {$parentSelect}
            FROM {$tables['APP_USER']} u
            INNER JOIN {$tables['APP_ROLE']} r ON u.role_id = r.role_id
            INNER JOIN {$tables['ORG_UNIT']} o ON u.org_unit_id = o.org_unit_id{$parentJoin}
            WHERE {$whereClause}
            LIMIT 1
        ";
    }

    /**
     * @param array<string, array{0: mixed, 1: int}> $bindings
     * @return array<string, mixed>|null
     */
    private function executeIdentitySql(string $sql, array $bindings): ?array
    {
        $stmt = $this->db->prepare($sql);
        foreach ($bindings as $param => $spec) {
            $stmt->bindValue($param, $spec[0], $spec[1]);
        }
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }

    public function findProfileById(int $userId): ?array
    {
        $sql = "
            SELECT
                u.user_id,
                u.full_name,
                u.username,
                u.email,
                u.profile_picture_path,
                r.role_name,
                o.unit_name
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            INNER JOIN ORG_UNIT o ON u.org_unit_id = o.org_unit_id
            WHERE u.user_id = :user_id
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function getPasswordHash(int $userId): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT password_hash FROM APP_USER WHERE user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);
        $hash = $stmt->fetchColumn();
        return $hash !== false ? (string) $hash : null;
    }

    public function updatePasswordHash(int $userId, string $passwordHash): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE APP_USER 
                 SET password_hash = :password_hash, 
                     must_change_password = 0, 
                     failed_login_attempts = 0, 
                     locked_until = NULL 
                 WHERE user_id = :user_id'
            );
            $stmt->execute([
                'password_hash' => $passwordHash,
                'user_id' => $userId,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('User account was not updated.');
            }
            (new AuthTokenRepository($this->db))->revokeAllUserTokens($userId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function incrementFailedLogins(int $userId): int
    {
        try {
            $selStmt = $this->db->prepare("SELECT failed_login_attempts, account_status FROM APP_USER WHERE user_id = :user_id LIMIT 1");
            $selStmt->execute([':user_id' => $userId]);
            $row = $selStmt->fetch(PDO::FETCH_ASSOC);

            $attempts = ($row !== false ? (int) ($row['failed_login_attempts'] ?? 0) : 0) + 1;
            $isLocked = $attempts >= 5;
            $status = $isLocked ? 'locked' : ($row['account_status'] ?? 'active');
            $lockedUntil = $isLocked ? date('Y-m-d H:i:s', time() + 900) : null;

            $upStmt = $this->db->prepare("
                UPDATE APP_USER
                SET failed_login_attempts = :attempts,
                    account_status = :status,
                    locked_until = :locked_until
                WHERE user_id = :user_id
            ");
            $upStmt->execute([
                ':attempts' => $attempts,
                ':status' => $status,
                ':locked_until' => $lockedUntil,
                ':user_id' => $userId,
            ]);

            return $attempts;
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }
            return 1;
        }
    }

    public function resetFailedLogins(int $userId): void
    {
        try {
            $stmt = $this->db->prepare("
                UPDATE APP_USER
                SET failed_login_attempts = 0,
                    locked_until = NULL
                WHERE user_id = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }
        }
    }

    public function unlockUser(int $userId): void
    {
        try {
            $stmt = $this->db->prepare("
                UPDATE APP_USER
                SET account_status = 'active',
                    failed_login_attempts = 0,
                    locked_until = NULL
                WHERE user_id = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }
            $stmt = $this->db->prepare("
                UPDATE APP_USER
                SET account_status = 'active'
                WHERE user_id = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
        }
    }

    public function setMustChangePassword(int $userId, bool $mustChange): void
    {
        try {
            $stmt = $this->db->prepare("
                UPDATE APP_USER
                SET must_change_password = :flag
                WHERE user_id = :user_id
            ");
            $stmt->execute([':flag' => $mustChange ? 1 : 0, ':user_id' => $userId]);
        } catch (PDOException $e) {
            if (!Database::isSchemaMismatchException($e)) {
                throw $e;
            }
        }
    }

    public function updateProfilePicturePath(int $userId, ?string $path): void
    {
        $stmt = $this->db->prepare(
            'UPDATE APP_USER SET profile_picture_path = :path WHERE user_id = :user_id'
        );
        $stmt->execute([
            'path' => $path,
            'user_id' => $userId,
        ]);
        if ($stmt->rowCount() === 0 && $this->findProfileById($userId) === null) {
            throw new RuntimeException('Profile picture could not be saved.');
        }
    }
    /**
     * Create a subject account within the AO/BO's organizational unit.
     *
     * @param array{full_name: string, employee_number: string, username: string, email: string, password_hash: string} $data
     * @return int New user ID
     */
    public function createSubjectAccount(int $orgUnitId, array $data, ?int $createdByUserId = null): int
    {
        $sql = "
            INSERT INTO APP_USER (
                org_unit_id, created_by_user_id, role_id, full_name, employee_number, username, email, password_hash, account_status, must_change_password, failed_login_attempts
            )
            SELECT :org_unit_id, :created_by_user_id, r.role_id, :full_name, :employee_number, :username, :email, :password_hash, 'active', 1, 0
            FROM APP_ROLE r
            INNER JOIN ORG_UNIT o ON o.org_unit_id = :active_org_unit_id
            WHERE r.role_name = 'SUBJECT' AND o.status = 'active'
        ";
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'org_unit_id' => $orgUnitId,
                'created_by_user_id' => $createdByUserId,
                'full_name' => $data['full_name'],
                'employee_number' => $data['employee_number'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password_hash' => $data['password_hash'],
                'active_org_unit_id' => $orgUnitId,
            ]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new RuntimeException('That employee number, username, or email address is already in use.', 0, $e);
            }
            throw $e;
        }
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('The subject role or active department is not configured.');
        }
        return (int) $this->db->lastInsertId();
    }

    /**
     * List all subject accounts in an AO/BO's organizational unit.
     *
     * @return array<int, array{user_id: int, full_name: string, username: string, email: string, account_status: string}>
     */
    public function getSubjectAccountsForOrgUnit(int $orgUnitId): array
    {
        $stmt = $this->db->prepare("
            SELECT u.user_id, u.full_name, u.username, u.email, u.account_status
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE u.org_unit_id = :org_unit_id
              AND r.role_name = 'SUBJECT'
            ORDER BY u.full_name ASC, u.user_id ASC
        ");
        $stmt->execute([
            'org_unit_id' => $orgUnitId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Update a subject profile only when it belongs to the AO/BO's organizational unit.
     *
     * @param array{full_name: string, username: string, email: string} $data
     */
    public function updateSubjectAccountForOrgUnit(int $userId, int $orgUnitId, array $data): bool
    {
        try {
            $stmt = $this->db->prepare("
                UPDATE APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                SET u.full_name = :full_name, u.username = :username, u.email = :email
                WHERE u.user_id = :user_id
                  AND u.org_unit_id = :org_unit_id
                  AND r.role_name = 'SUBJECT'
            ");
            $stmt->execute([
                'full_name' => $data['full_name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'user_id' => $userId,
                'org_unit_id' => $orgUnitId,
            ]);
        } catch (PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new RuntimeException('That username or email address is already in use.', 0, $e);
            }
            throw $e;
        }

        return $this->subjectAccountExistsForOrgUnit($userId, $orgUnitId);
    }

    public function resetSubjectAccountPasswordForOrgUnit(
        int $userId,
        int $orgUnitId,
        string $passwordHash
    ): bool {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                UPDATE APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                SET u.password_hash = :password_hash,
                    u.must_change_password = 1,
                    u.failed_login_attempts = 0,
                    u.locked_until = NULL
                WHERE u.user_id = :user_id
                  AND u.org_unit_id = :org_unit_id
                  AND r.role_name = 'SUBJECT'
            ");
            $stmt->execute([
                'password_hash' => $passwordHash,
                'user_id' => $userId,
                'org_unit_id' => $orgUnitId,
            ]);
            if (!$this->subjectAccountExistsForOrgUnit($userId, $orgUnitId)) {
                $this->db->rollBack();
                return false;
            }
            (new AuthTokenRepository($this->db))->revokeAllUserTokens($userId);
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deactivateSubjectAccountForOrgUnit(int $userId, int $orgUnitId): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("
                UPDATE APP_USER u
                INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                SET u.account_status = 'inactive'
                WHERE u.user_id = :user_id
                  AND u.org_unit_id = :org_unit_id
                  AND r.role_name = 'SUBJECT'
            ");
            $stmt->execute([
                'user_id' => $userId,
                'org_unit_id' => $orgUnitId,
            ]);
            if (!$this->subjectAccountExistsForOrgUnit($userId, $orgUnitId)) {
                $this->db->rollBack();
                return false;
            }
            (new AuthTokenRepository($this->db))->revokeAllUserTokens($userId);
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function subjectAccountExistsForOrgUnit(int $userId, int $orgUnitId): bool
    {
        $stmt = $this->db->prepare("
            SELECT 1
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE u.user_id = :user_id
              AND u.org_unit_id = :org_unit_id
              AND r.role_name = 'SUBJECT'
            LIMIT 1
        ");
        $stmt->execute([
            'user_id' => $userId,
            'org_unit_id' => $orgUnitId,
        ]);
        return $stmt->fetchColumn() !== false;
    }
}
