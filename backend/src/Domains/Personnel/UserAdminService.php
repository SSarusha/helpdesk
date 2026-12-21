<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Security\PasswordPolicy;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service for Admin user account management, personnel roster,
 * profile metadata, and Branch single-active-officer (AO/BO) constraints.
 */
class UserAdminService
{
    private UserAdminRepository $userAdminRepository;

    public function __construct(UserAdminRepository $userAdminRepository)
    {
        $this->userAdminRepository = $userAdminRepository;
    }

    /**
     * Retrieve active organizational units for user assignment.
     *
     * @return array<int, array{org_unit_id: int, parent_org_unit_id: int|null, unit_name: string, unit_type: string}>
     */
    public function getOrgUnits(): array
    {
        return $this->userAdminRepository->getActiveOrgUnits();
    }

    /**
     * Retrieve operational personnel, optionally including administrator accounts.
     *
     * @param string|null $role
     * @param string|null $search
     * @param bool $includeAdmins
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalAccounts(?string $role = null, ?string $search = null, bool $includeAdmins = false): array
    {
        return $this->userAdminRepository->getOperationalUsers($role, $search, $includeAdmins);
    }

    /**
     * Create an operational account (SYSTEM_USER, TECHNICIAN, or SUBJECT) with profile fields
     * and branch single-active-officer enforcement.
     *
     * @param array<string, mixed> $data
     * @param int $adminUserId
     * @return array{status: string, message: string, user_id: int, username: string, full_name: string, role: string}
     */
    public function createOperationalAccount(array $data, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Admin authentication required.');
        }

        $roleName = strtoupper(trim((string) ($data['role'] ?? 'SYSTEM_USER')));
        if (!in_array($roleName, ['SYSTEM_USER', 'TECHNICIAN', 'SUBJECT'], true)) {
            throw new InvalidArgumentException("Operational accounts can only be 'SYSTEM_USER' (AO/BO), 'TECHNICIAN', or 'SUBJECT'.");
        }

        $fullName = trim((string) ($data['full_name'] ?? ''));
        if (strlen($fullName) < 3 || strlen($fullName) > 150) {
            throw new InvalidArgumentException('Full name must be between 3 and 150 characters.');
        }

        $username = trim((string) ($data['username'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            throw new InvalidArgumentException('Username must be 3-50 characters and contain only letters, numbers, dots, or hyphens.');
        }
        if ($this->userAdminRepository->isUsernameTaken($username)) {
            throw new InvalidArgumentException("Username '{$username}' is already in use by another account.");
        }

        $email = trim((string) ($data['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please provide a valid official email address.');
        }
        if ($this->userAdminRepository->isEmailTaken($email)) {
            throw new InvalidArgumentException("Email address '{$email}' is already registered.");
        }

        $password = (string) ($data['password'] ?? '');
        PasswordPolicy::validate($password);

        $orgUnitId = (int) ($data['org_unit_id'] ?? 0);
        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('Please select an assigned operating unit.');
        }

        $activeUnits = $this->userAdminRepository->getActiveOrgUnits();
        $validUnitIds = array_map('intval', array_column($activeUnits, 'org_unit_id'));
        if (!in_array($orgUnitId, $validUnitIds, true)) {
            throw new InvalidArgumentException('The selected operating unit does not exist or is inactive.');
        }

        // --- Validate Extended Profile Fields ---
        $employeeNumber = isset($data['employee_number']) ? trim((string) $data['employee_number']) : null;
        if ($employeeNumber !== null && $employeeNumber !== '') {
            if (strlen($employeeNumber) > 50) {
                throw new InvalidArgumentException('Employee number must not exceed 50 characters.');
            }
            if ($this->userAdminRepository->isEmployeeNumberTaken($employeeNumber)) {
                throw new InvalidArgumentException("Employee number '{$employeeNumber}' is already registered to another account.");
            }
        } else {
            $employeeNumber = null;
        }

        $contactNumber = isset($data['contact_number']) ? trim((string) $data['contact_number']) : null;
        if ($contactNumber !== null && $contactNumber !== '') {
            if (!preg_match('/^[\d\s\+\-\(\)]{7,30}$/', $contactNumber)) {
                throw new InvalidArgumentException('Please provide a valid contact phone number.');
            }
        } else {
            $contactNumber = null;
        }

        $joinedDate = isset($data['joined_date']) ? trim((string) $data['joined_date']) : null;
        if ($joinedDate !== null && $joinedDate !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $joinedDate) || !strtotime($joinedDate)) {
                throw new InvalidArgumentException('Joined date must be a valid date in YYYY-MM-DD format.');
            }
        } else {
            $joinedDate = null;
        }

        $designation = isset($data['designation']) ? trim((string) $data['designation']) : null;
        if ($designation !== null && $designation !== '') {
            if (strlen($designation) > 150) {
                throw new InvalidArgumentException('Designation must not exceed 150 characters.');
            }
        } else {
            $designation = null;
        }

        // --- Single Active AO and Single Active BO Constraint ---
        if ($roleName === 'SYSTEM_USER') {
            $officerType = $this->determineOfficerType($designation);
            if ($designation === null) {
                $designation = $officerType; // Default to AO or BO
            }

            $existingOfficer = $this->userAdminRepository->getActiveOfficerInUnit($orgUnitId, $officerType);
            if ($existingOfficer !== null) {
                $officerLabel = $officerType === 'AO' ? 'Administrative Officer (AO)' : 'Branch Officer (BO)';
                $unitName = $this->findUnitName($orgUnitId, $activeUnits);
                throw new InvalidArgumentException(
                    "Branch '{$unitName}' already has an active {$officerLabel} ({$existingOfficer['full_name']}). " .
                    "The previous officer must be retired with a retirement date before registering a new officer."
                );
            }
        }

        $roleId = $this->userAdminRepository->getRoleIdByName($roleName);
        if ($roleId === null) {
            throw new RuntimeException("Role '{$roleName}' is not configured in the database.");
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $userId = $this->userAdminRepository->createAoBoUser(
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

        switch ($roleName) {
            case 'TECHNICIAN':
                $roleLabel = 'Field Technician';
                break;
            case 'SUBJECT':
                $roleLabel = 'Subject Officer';
                break;
            default:
                $roleLabel = ($designation ? "{$designation} Officer" : 'AO/BO Officer');
                break;
        }

        return [
            'status' => 'success',
            'message' => "{$roleLabel} account created successfully.",
            'user_id' => $userId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => $roleName,
        ];
    }

    public function createAdminAccount(array $data, int $superAdminUserId): array
    {
        if ($superAdminUserId <= 0 || $this->userAdminRepository->getUserRole($superAdminUserId) !== 'SUPER_ADMIN') {
            throw new InvalidArgumentException('Super administrator authorization is required.');
        }

        $fullName = trim((string) ($data['full_name'] ?? ''));
        if (strlen($fullName) < 3 || strlen($fullName) > 150) {
            throw new InvalidArgumentException('Full name must be between 3 and 150 characters.');
        }

        $username = trim((string) ($data['username'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            throw new InvalidArgumentException('Username must be 3-50 characters and contain only letters, numbers, dots, or hyphens.');
        }
        if ($this->userAdminRepository->isUsernameTaken($username)) {
            throw new InvalidArgumentException("Username '{$username}' is already in use by another account.");
        }

        $email = trim((string) ($data['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please provide a valid official email address.');
        }
        if ($this->userAdminRepository->isEmailTaken($email)) {
            throw new InvalidArgumentException("Email address '{$email}' is already registered.");
        }

        $password = (string) ($data['password'] ?? '');
        PasswordPolicy::validate($password);

        $orgUnitId = (int) ($data['org_unit_id'] ?? 0);
        $activeUnits = $this->userAdminRepository->getActiveOrgUnits();
        $validUnitIds = array_map('intval', array_column($activeUnits, 'org_unit_id'));
        if ($orgUnitId <= 0 || !in_array($orgUnitId, $validUnitIds, true)) {
            throw new InvalidArgumentException('The selected operating unit does not exist or is inactive.');
        }

        $roleId = $this->userAdminRepository->getRoleIdByName('ADMIN');
        if ($roleId === null) {
            throw new RuntimeException("Role 'ADMIN' is not configured in the database.");
        }

        $userId = $this->userAdminRepository->createUserAccount(
            $orgUnitId,
            $roleId,
            $fullName,
            $username,
            $email,
            password_hash($password, PASSWORD_DEFAULT)
        );

        return [
            'status' => 'success',
            'message' => 'Administrator account created successfully.',
            'user_id' => $userId,
            'username' => $username,
            'full_name' => $fullName,
            'role' => 'ADMIN',
        ];
    }

    /**
     * Backward-compatible alias for creating AO/BO account.
     */
    public function createAoBoAccount(array $data, int $adminUserId): array
    {
        $data['role'] = 'SYSTEM_USER';
        return $this->createOperationalAccount($data, $adminUserId);
    }

    /**
     * Backward-compatible alias for listing AO/BO accounts.
     */
    public function getAoBoAccounts(): array
    {
        return $this->userAdminRepository->getOperationalUsers('SYSTEM_USER');
    }

    /**
     * Update an operational user's profile with extended attributes, retirement enforcement,
     * and branch single-active-officer protection.
     *
     * @param int $userId
     * @param array<string, mixed> $data
     * @param int $adminUserId
     * @return array{status: string, message: string}
     */
    public function updateOperationalAccount(int $userId, array $data, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Admin authentication required.');
        }

        $existing = $this->userAdminRepository->getUserById($userId);
        if ($existing === null) {
            throw new InvalidArgumentException('User account not found.');
        }
        if (!in_array($existing['role_name'], ['SYSTEM_USER', 'TECHNICIAN', 'SUBJECT'], true)) {
            throw new InvalidArgumentException("Administrators can only manage operational accounts ('SYSTEM_USER', 'TECHNICIAN', 'SUBJECT').");
        }

        $fullName = trim((string) ($data['full_name'] ?? $existing['full_name']));
        if (strlen($fullName) < 3 || strlen($fullName) > 150) {
            throw new InvalidArgumentException('Full name must be between 3 and 150 characters.');
        }

        $email = trim((string) ($data['email'] ?? $existing['email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please provide a valid official email address.');
        }
        if ($this->userAdminRepository->isEmailTaken($email, $userId)) {
            throw new InvalidArgumentException("Email address '{$email}' is already registered to another account.");
        }

        $orgUnitId = isset($data['org_unit_id']) ? (int) $data['org_unit_id'] : (int) $existing['org_unit_id'];
        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('Please select an assigned operating unit.');
        }

        $activeUnits = $this->userAdminRepository->getActiveOrgUnits();
        $validUnitIds = array_map('intval', array_column($activeUnits, 'org_unit_id'));
        if (!in_array($orgUnitId, $validUnitIds, true)) {
            throw new InvalidArgumentException('The selected operating unit does not exist or is inactive.');
        }

        // --- Validate Extended Profile Fields ---
        $employeeNumber = array_key_exists('employee_number', $data)
            ? (trim((string) $data['employee_number']) ?: null)
            : $existing['employee_number'];

        if ($employeeNumber !== null) {
            if (strlen($employeeNumber) > 50) {
                throw new InvalidArgumentException('Employee number must not exceed 50 characters.');
            }
            if ($this->userAdminRepository->isEmployeeNumberTaken($employeeNumber, $userId)) {
                throw new InvalidArgumentException("Employee number '{$employeeNumber}' is already registered to another account.");
            }
        }

        $designation = array_key_exists('designation', $data)
            ? (trim((string) $data['designation']) ?: null)
            : $existing['designation'];

        if ($designation !== null && strlen($designation) > 150) {
            throw new InvalidArgumentException('Designation must not exceed 150 characters.');
        }

        $contactNumber = array_key_exists('contact_number', $data)
            ? (trim((string) $data['contact_number']) ?: null)
            : $existing['contact_number'];

        if ($contactNumber !== null && !preg_match('/^[\d\s\+\-\(\)]{7,30}$/', $contactNumber)) {
            throw new InvalidArgumentException('Please provide a valid contact phone number.');
        }

        $joinedDate = array_key_exists('joined_date', $data)
            ? (trim((string) $data['joined_date']) ?: null)
            : $existing['joined_date'];

        if ($joinedDate !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $joinedDate) || !strtotime($joinedDate))) {
            throw new InvalidArgumentException('Joined date must be a valid date in YYYY-MM-DD format.');
        }

        // --- Retirement Date & Auto-Deactivation ---
        $retiredDate = array_key_exists('retired_date', $data)
            ? (trim((string) $data['retired_date']) ?: null)
            : $existing['retired_date'];

        if ($retiredDate !== null) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $retiredDate) || !strtotime($retiredDate)) {
                throw new InvalidArgumentException('Retired date must be a valid date in YYYY-MM-DD format.');
            }
            if ($joinedDate !== null && strtotime($retiredDate) < strtotime($joinedDate)) {
                throw new InvalidArgumentException('Retired date cannot be earlier than service commencement date (joined date).');
            }
        }

        $accountStatus = isset($data['account_status']) ? (string) $data['account_status'] : (string) $existing['account_status'];
        if (!in_array($accountStatus, ['active', 'inactive', 'locked'], true)) {
            throw new InvalidArgumentException('Invalid account status.');
        }

        $requestedStatus = isset($data['account_status']) ? (string) $data['account_status'] : null;
        $isClearingRetireDate = array_key_exists('retired_date', $data) && ($data['retired_date'] === null || trim((string) $data['retired_date']) === '');
        $hasRetireDate = $retiredDate !== null && !$isClearingRetireDate;

        if ($requestedStatus === 'active' && $hasRetireDate) {
            throw new InvalidArgumentException('Cannot activate a retired account. Please clear the retirement date first to reinstate this personnel account.');
        }

        if ($hasRetireDate) {
            $accountStatus = 'inactive';
        } elseif ($isClearingRetireDate) {
            $retiredDate = null;
        }

        // If retired date is set, force status to inactive
        if ($retiredDate !== null) {
            $accountStatus = 'inactive';
        } elseif ($existing['retired_date'] !== null && $accountStatus === 'active') {
            // Account is currently retired, attempting to re-activate without clearing retired_date
            throw new InvalidArgumentException('Cannot activate a retired account. Please clear the retirement date first to reinstate this personnel account.');
        }

        $roleId = null;
        $effectiveRoleName = $existing['role_name'];
        if (isset($data['role']) && trim((string) $data['role']) !== '') {
            $newRoleName = strtoupper(trim((string) $data['role']));
            if (!in_array($newRoleName, ['SYSTEM_USER', 'TECHNICIAN', 'SUBJECT'], true)) {
                throw new InvalidArgumentException("Operational accounts can only be 'SYSTEM_USER', 'TECHNICIAN', or 'SUBJECT'.");
            }
            $roleId = $this->userAdminRepository->getRoleIdByName($newRoleName);
            if ($roleId === null) {
                throw new RuntimeException("Role '{$newRoleName}' is not configured in the database.");
            }
            $effectiveRoleName = $newRoleName;
        }

        // --- Single Active AO and Single Active BO Constraint on Update ---
        if ($effectiveRoleName === 'SYSTEM_USER' && $accountStatus === 'active') {
            $officerType = $this->determineOfficerType($designation);
            $existingOfficer = $this->userAdminRepository->getActiveOfficerInUnit($orgUnitId, $officerType, $userId);
            if ($existingOfficer !== null) {
                $officerLabel = $officerType === 'AO' ? 'Administrative Officer (AO)' : 'Branch Officer (BO)';
                $unitName = $this->findUnitName($orgUnitId, $activeUnits);
                throw new InvalidArgumentException(
                    "Branch '{$unitName}' already has an active {$officerLabel} ({$existingOfficer['full_name']}). " .
                    "The previous officer must be retired with a retirement date before assigning another officer."
                );
            }
        }

        $this->userAdminRepository->updateUser(
            $userId,
            $fullName,
            $email,
            $orgUnitId,
            $accountStatus,
            $roleId,
            $employeeNumber,
            $designation,
            $contactNumber,
            $joinedDate,
            $retiredDate
        );

        return [
            'status' => 'success',
            'message' => 'Personnel account updated successfully.',
        ];
    }

    /**
     * Toggle or set user account status (active, inactive, locked).
     */
    public function setAccountStatus(int $userId, string $status, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Admin authentication required.');
        }

        if ($userId === $adminUserId) {
            throw new InvalidArgumentException('You cannot alter your own account status.');
        }

        $user = $this->userAdminRepository->getUserById($userId);
        if ($user === null) {
            throw new InvalidArgumentException('User account not found.');
        }
        if (!in_array($user['role_name'], ['SYSTEM_USER', 'TECHNICIAN', 'SUBJECT'], true)) {
            throw new InvalidArgumentException("Administrators can only manage operational accounts ('SYSTEM_USER', 'TECHNICIAN', 'SUBJECT').");
        }

        $cleanStatus = strtolower(trim($status));
        if (!in_array($cleanStatus, ['active', 'inactive', 'locked'], true)) {
            throw new InvalidArgumentException("Status must be 'active', 'inactive', or 'locked'.");
        }

        if ($cleanStatus === 'active' && $user['retired_date'] !== null) {
            throw new InvalidArgumentException('Cannot activate a retired account. Clear the retirement date in edit profile first.');
        }

        // If activating an AO or BO, ensure the branch doesn't already have another active one
        if ($cleanStatus === 'active' && $user['role_name'] === 'SYSTEM_USER') {
            $officerType = $this->determineOfficerType($user['designation']);
            $existingOfficer = $this->userAdminRepository->getActiveOfficerInUnit((int) $user['org_unit_id'], $officerType, $userId);
            if ($existingOfficer !== null) {
                $officerLabel = $officerType === 'AO' ? 'Administrative Officer (AO)' : 'Branch Officer (BO)';
                $unitName = $user['unit_name'] ?? 'assigned branch';
                throw new InvalidArgumentException(
                    "Branch '{$unitName}' already has an active {$officerLabel} ({$existingOfficer['full_name']}). " .
                    "The current officer must be retired before reactivating this account."
                );
            }
        }

        $this->userAdminRepository->updateUserStatus($userId, $cleanStatus);

        return [
            'status' => 'success',
            'message' => "Account status updated to '{$cleanStatus}'.",
        ];
    }

    /**
     * Unlock a locked user account and reset failed login counters.
     */
    public function unlockUser(int $userId, int $adminUserId): array
    {
        $result = $this->setAccountStatus($userId, 'active', $adminUserId);
        $result['message'] = 'User account unlocked and reactivated successfully.';
        return $result;
    }

    /**
     * Determine officer type ('AO' or 'BO') from designation. Defaults to 'AO'.
     */
    private function determineOfficerType(?string $designation): string
    {
        if ($designation === null || trim($designation) === '') {
            return 'AO';
        }

        $clean = strtoupper(trim($designation));
        if ($clean === 'BO' || stripos($designation, 'branch') !== false) {
            return 'BO';
        }

        return 'AO';
    }

    /**
     * Helper to lookup unit name from active units list.
     *
     * @param int $orgUnitId
     * @param array<int, array{org_unit_id: int, unit_name: string}> $activeUnits
     * @return string
     */
    private function findUnitName(int $orgUnitId, array $activeUnits): string
    {
        foreach ($activeUnits as $u) {
            if ((int) $u['org_unit_id'] === $orgUnitId) {
                return (string) $u['unit_name'];
            }
        }
        return "unit #{$orgUnitId}";
    }

    public function resetOperationalAccountPassword(int $userId, string $newPassword, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Admin authentication required.');
        }
        if ($userId <= 0 || $userId === $adminUserId) {
            throw new InvalidArgumentException('Select another operational user account.');
        }
        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            throw new InvalidArgumentException('Password must be between 8 and 72 characters.');
        }

        $targetRole = $this->userAdminRepository->getUserRole($userId);
        if ($targetRole === null) {
            throw new InvalidArgumentException('User account not found.');
        }
        if (!in_array($targetRole, ['SYSTEM_USER', 'TECHNICIAN', 'SUBJECT'], true)) {
            throw new InvalidArgumentException('Administrators can only reset operational user passwords.');
        }

        PasswordPolicy::validate($newPassword);

        $this->userAdminRepository->updatePasswordHash(
            $userId,
            password_hash($newPassword, PASSWORD_DEFAULT)
        );

        return [
            'status' => 'success',
            'message' => 'User password reset successfully.',
        ];
    }
}
