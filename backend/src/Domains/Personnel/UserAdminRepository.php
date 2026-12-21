<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use PDO;

/**
 * Repository for Admin user account management, personnel rosters,
 * officer single-active verification, and active organizational units.
 */
class UserAdminRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retrieve all active organization units.
     *
     * @return array<int, array{org_unit_id: int, parent_org_unit_id: int|null, unit_name: string, unit_type: string}>
     */
    public function getActiveOrgUnits(): array
    {
        $sql = "
            SELECT 
                u.org_unit_id, 
                u.parent_org_unit_id, 
                u.unit_name, 
                u.unit_type,
                p.unit_name AS parent_unit_name
            FROM ORG_UNIT u
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = u.parent_org_unit_id
            WHERE u.status = 'active'
            ORDER BY (u.parent_org_unit_id IS NULL) DESC, u.unit_name ASC
        ";
        return Database::queryStatement($this->db, $sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve user record by user_id with role and organizational hierarchy info.
     *
     * @param int $userId
     * @return array<string, mixed>|null
     */
    public function getUserById(int $userId): ?array
    {
        $sql = "
            SELECT 
                u.user_id,
                u.org_unit_id,
                u.role_id,
                u.full_name,
                u.username,
                u.email,
                u.account_status,
                u.employee_number,
                u.designation,
                u.contact_number,
                u.joined_date,
                u.retired_date,
                r.role_name,
                o.unit_name,
                o.unit_type,
                o.parent_org_unit_id,
                p.unit_name AS parent_unit_name,
                p.unit_type AS parent_unit_type
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            INNER JOIN ORG_UNIT o ON u.org_unit_id = o.org_unit_id
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
            WHERE u.user_id = :user_id
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user !== false ? $user : null;
    }

    /**
     * Retrieve registered AO/BO officers (role 'SYSTEM_USER').
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAoBoUsers(): array
    {
        $sql = "
            SELECT 
                u.user_id,
                u.full_name,
                u.username,
                u.email,
                u.account_status,
                u.employee_number,
                u.designation,
                u.contact_number,
                u.joined_date,
                u.retired_date,
                u.org_unit_id,
                o.unit_name,
                o.unit_type,
                o.parent_org_unit_id,
                p.unit_name AS parent_unit_name
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            INNER JOIN ORG_UNIT o ON u.org_unit_id = o.org_unit_id
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
            WHERE r.role_name = 'SYSTEM_USER'
            ORDER BY u.full_name ASC
        ";
        return Database::queryStatement($this->db, $sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Check if a specific officer designation ('AO' or 'BO') is currently active in a unit.
     *
     * @param int $orgUnitId
     * @param string $officerType 'AO' or 'BO'
     * @param int|null $excludeUserId
     * @return array<string, mixed>|null
     */
    public function getActiveOfficerInUnit(int $orgUnitId, string $officerType, ?int $excludeUserId = null): ?array
    {
        $officerType = strtoupper(trim($officerType));

        switch ($officerType) {
            case 'AO':
                $designationPattern = '%Administrative%';
                break;
            case 'BO':
                $designationPattern = '%Branch%';
                break;
            default:
                $designationPattern = '%' . $officerType . '%';
                break;
        }

        $sql = "
            SELECT 
                u.user_id,
                u.employee_number,
                u.full_name,
                u.username,
                u.email,
                u.designation,
                u.contact_number,
                u.joined_date
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            WHERE u.org_unit_id = :org_unit_id
              AND u.account_status = 'active'
              AND u.retired_date IS NULL
              AND r.role_name = 'SYSTEM_USER'
              AND (
                  UPPER(TRIM(u.designation)) = :exact_type
                  OR u.designation LIKE :pattern
              )
        ";

        if ($excludeUserId !== null && $excludeUserId > 0) {
            $sql .= " AND u.user_id != :exclude_id";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':exact_type', $officerType, PDO::PARAM_STR);
        $stmt->bindValue(':pattern', $designationPattern, PDO::PARAM_STR);
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $officer = $stmt->fetch(PDO::FETCH_ASSOC);

        return $officer !== false ? $officer : null;
    }

    /**
     * Look up role_id by role_name.
     */
    public function getRoleIdByName(string $roleName): ?int
    {
        $sql = "SELECT role_id FROM APP_ROLE WHERE role_name = :role_name LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':role_name', $roleName, PDO::PARAM_STR);
        $stmt->execute();
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : null;
    }

    /**
     * Check if a username is already taken.
     */
    public function isUsernameTaken(string $username, ?int $excludeUserId = null): bool
    {
        $sql = "SELECT 1 FROM APP_USER WHERE username = :username";
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $sql .= " AND user_id != :exclude_id";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':username', $username, PDO::PARAM_STR);
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Check if an email address is already taken.
     */
    public function isEmailTaken(string $email, ?int $excludeUserId = null): bool
    {
        $sql = "SELECT 1 FROM APP_USER WHERE email = :email";
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $sql .= " AND user_id != :exclude_id";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Check if an employee number is already registered to another account.
     */
    public function isEmployeeNumberTaken(?string $employeeNumber, ?int $excludeUserId = null): bool
    {
        if ($employeeNumber === null || trim($employeeNumber) === '') {
            return false;
        }

        $sql = "SELECT 1 FROM APP_USER WHERE employee_number = :emp";
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $sql .= " AND user_id != :exclude_id";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':emp', trim($employeeNumber), PDO::PARAM_STR);
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Persist a new operational user record.
     *
     * @param int $orgUnitId
     * @param int $roleId
     * @param string $fullName
     * @param string $username
     * @param string $email
     * @param string $passwordHash
     * @param string|null $employeeNumber
     * @param string|null $designation
     * @param string|null $contactNumber
     * @param string|null $joinedDate
     * @return int Created user ID
     */
    public function createAoBoUser(
        int $orgUnitId,
        int $roleId,
        string $fullName,
        string $username,
        string $email,
        string $passwordHash,
        ?string $employeeNumber = null,
        ?string $designation = null,
        ?string $contactNumber = null,
        ?string $joinedDate = null
    ): int {
        return $this->createUserAccount(
            $orgUnitId,
            $roleId,
            $fullName,
            $username,
            $email,
            $passwordHash,
            $employeeNumber,
            $designation,
            $contactNumber,
            $joinedDate
        );
    }

    public function createUserAccount(
        int $orgUnitId,
        int $roleId,
        string $fullName,
        string $username,
        string $email,
        string $passwordHash,
        ?string $employeeNumber = null,
        ?string $designation = null,
        ?string $contactNumber = null,
        ?string $joinedDate = null
    ): int {
        $sql = "
            INSERT INTO APP_USER (
                org_unit_id,
                role_id,
                full_name,
                username,
                email,
                password_hash,
                account_status,
                must_change_password,
                failed_login_attempts,
                employee_number,
                designation,
                contact_number,
                joined_date
            ) VALUES (
                :org_unit_id,
                :role_id,
                :full_name,
                :username,
                :email,
                :password_hash,
                'active',
                1,
                0,
                :employee_number,
                :designation,
                :contact_number,
                :joined_date
            )
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':role_id', $roleId, PDO::PARAM_INT);
        $stmt->bindValue(':full_name', $fullName, PDO::PARAM_STR);
        $stmt->bindValue(':username', $username, PDO::PARAM_STR);
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $stmt->bindValue(':employee_number', $employeeNumber ?: null, $employeeNumber ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':designation', $designation ?: null, $designation ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':contact_number', $contactNumber ?: null, $contactNumber ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':joined_date', $joinedDate ?: null, $joinedDate ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->execute();

        return (int) $this->db->lastInsertId();
    }

    /**
     * Retrieve operational personnel, and optionally administrator accounts, with hierarchy.
     *
     * @param string|null $role
     * @param string|null $search
     * @param bool $includeAdmins
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalUsers(?string $role = null, ?string $search = null, bool $includeAdmins = false): array
    {
        $params = [];
        $allowedRoles = ['SYSTEM_USER', 'TECHNICIAN', 'SUBJECT'];
        if ($includeAdmins) {
            $allowedRoles[] = 'ADMIN';
        }
        $quotedRoles = array_map(static function (string $roleName): string {
            return "'" . $roleName . "'";
        }, $allowedRoles);
        $where = ['r.role_name IN (' . implode(', ', $quotedRoles) . ')'];

        if ($role && $role !== 'all' && in_array($role, $allowedRoles, true)) {
            $where[] = "r.role_name = :role";
            $params[':role'] = $role;
        } elseif ($role === 'ADMIN' && !$includeAdmins) {
            $where[] = '1 = 0';
        }

        if ($search && trim($search) !== '') {
            $where[] = "(
                u.full_name LIKE :search_name
                OR u.username LIKE :search_user
                OR u.email LIKE :search_email
                OR u.employee_number LIKE :search_emp
                OR u.designation LIKE :search_desig
            )";
            $searchTerm = '%' . trim($search) . '%';
            $params[':search_name'] = $searchTerm;
            $params[':search_user'] = $searchTerm;
            $params[':search_email'] = $searchTerm;
            $params[':search_emp'] = $searchTerm;
            $params[':search_desig'] = $searchTerm;
        }

        $sql = "
            SELECT 
                u.user_id,
                u.full_name,
                u.username,
                u.email,
                u.account_status,
                u.employee_number,
                u.designation,
                u.contact_number,
                u.joined_date,
                u.retired_date,
                u.org_unit_id,
                r.role_name,
                o.unit_name,
                o.unit_type,
                o.parent_org_unit_id,
                p.unit_name AS parent_unit_name,
                p.unit_type AS parent_unit_type
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            INNER JOIN ORG_UNIT o ON u.org_unit_id = o.org_unit_id
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY u.full_name ASC
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Update an operational user's profile information.
     *
     * @param int $userId
     * @param string $fullName
     * @param string $email
     * @param int $orgUnitId
     * @param string|null $accountStatus
     * @param int|null $roleId
     * @param string|null $employeeNumber
     * @param string|null $designation
     * @param string|null $contactNumber
     * @param string|null $joinedDate
     * @param string|null $retiredDate
     * @return bool
     */
    public function updateUser(
        int $userId,
        string $fullName,
        string $email,
        int $orgUnitId,
        ?string $accountStatus = null,
        ?int $roleId = null,
        ?string $employeeNumber = null,
        ?string $designation = null,
        ?string $contactNumber = null,
        ?string $joinedDate = null,
        ?string $retiredDate = null
    ): bool {
        $effectiveStatus = $accountStatus;
        if ($retiredDate !== null && trim($retiredDate) !== '') {
            $effectiveStatus = 'inactive';
        }

        $fields = [
            'full_name = :full_name',
            'email = :email',
            'org_unit_id = :org_unit_id',
            'employee_number = :employee_number',
            'designation = :designation',
            'contact_number = :contact_number',
            'joined_date = :joined_date',
            'retired_date = :retired_date',
        ];

        if ($effectiveStatus !== null) {
            $fields[] = 'account_status = :account_status';
        }
        if ($roleId !== null) {
            $fields[] = 'role_id = :role_id';
        }

        $sql = "UPDATE APP_USER SET " . implode(', ', $fields) . " WHERE user_id = :user_id";

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':full_name', $fullName, PDO::PARAM_STR);
            $stmt->bindValue(':email', $email, PDO::PARAM_STR);
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':employee_number', $employeeNumber ?: null, $employeeNumber ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':designation', $designation ?: null, $designation ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':contact_number', $contactNumber ?: null, $contactNumber ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':joined_date', $joinedDate ?: null, $joinedDate ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':retired_date', $retiredDate ?: null, $retiredDate ? PDO::PARAM_STR : PDO::PARAM_NULL);

            if ($effectiveStatus !== null) {
                $stmt->bindValue(':account_status', $effectiveStatus, PDO::PARAM_STR);
            }
            if ($roleId !== null) {
                $stmt->bindValue(':role_id', $roleId, PDO::PARAM_INT);
            }

            $stmt->execute();

            if ($effectiveStatus !== null && $effectiveStatus !== 'active') {
                $this->revokeUserTokens($userId);
            }

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update user account status (active, inactive, locked).
     */
    public function updateUserStatus(int $userId, string $accountStatus): bool
    {
        $this->db->beginTransaction();
        try {
            $resetLock = ($accountStatus === 'active');
            $lockSql = $resetLock 
                ? "failed_login_attempts = 0, locked_until = NULL"
                : "failed_login_attempts = failed_login_attempts, locked_until = locked_until";

            $sql = "UPDATE APP_USER 
                    SET account_status = :status,
                        {$lockSql}
                    WHERE user_id = :user_id";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':status', $accountStatus, PDO::PARAM_STR);
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);

            $stmt->execute();
            if ($accountStatus !== 'active') {
                $this->revokeUserTokens($userId);
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Retrieve the role_name of a user.
     */
    public function getUserRole(int $userId): ?string
    {
        $sql = "
            SELECT r.role_name
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            WHERE u.user_id = :user_id
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $val = $stmt->fetchColumn();
        return $val !== false ? (string) $val : null;
    }

    public function updatePasswordHash(int $userId, string $passwordHash): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE APP_USER 
                 SET password_hash = :password_hash, 
                     must_change_password = 1, 
                     failed_login_attempts = 0, 
                     locked_until = NULL 
                 WHERE user_id = :user_id'
            );
            $stmt->execute([
                'password_hash' => $passwordHash,
                'user_id' => $userId,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('User account was not updated.');
            }
            $this->revokeUserTokens($userId);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function revokeUserTokens(int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE AUTH_TOKEN SET revoked_at = COALESCE(revoked_at, NOW()) WHERE user_id = :user_id AND revoked_at IS NULL'
        );
        $stmt->execute([':user_id' => $userId]);
    }
}
