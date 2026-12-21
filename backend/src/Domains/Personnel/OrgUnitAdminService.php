<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use InvalidArgumentException;
use RuntimeException;

/**
 * Service for administrative Organization Unit management (Departments & Branches),
 * validation rules, and dependency protection.
 */
class OrgUnitAdminService
{
    private OrgUnitAdminRepository $repo;

    public function __construct(OrgUnitAdminRepository $repo)
    {
        $this->repo = $repo;
    }

    /**
     * Retrieve the structured 2-tier hierarchy tree: Department -> Branches.
     *
     * @param string|null $status
     * @return array<int, array<string, mixed>>
     */
    public function getHierarchyTree(?string $status = 'active'): array
    {
        return $this->repo->getHierarchyTree($status);
    }

    /**
     * Retrieve list of organization units with optional filtering.
     *
     * @param string|null $status
     * @param string|null $type
     * @return array<int, array<string, mixed>>
     */
    public function getOrgUnits(?string $status = null, ?string $type = null): array
    {
        return $this->repo->getOrgUnits($status, $type);
    }

    /**
     * Retrieve full details for a single organization unit (including active AO/BO and stats).
     *
     * @param int $orgUnitId
     * @return array<string, mixed>
     */
    public function getUnitDetail(int $orgUnitId): array
    {
        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('Invalid organization unit ID.');
        }

        $detail = $this->repo->getOrgUnitDetail($orgUnitId);
        if ($detail === null) {
            throw new InvalidArgumentException("Organization unit #{$orgUnitId} not found.");
        }

        return $detail;
    }

    /**
     * Create a new Department or Branch.
     *
     * @param array<string, mixed> $data
     * @param int $adminUserId
     * @return array{status: string, message: string, org_unit_id: int}
     */
    public function createOrgUnit(array $data, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Administrator authentication required.');
        }

        $unitName = trim((string) ($data['unit_name'] ?? ''));
        if (strlen($unitName) < 2 || strlen($unitName) > 150) {
            throw new InvalidArgumentException('Unit name must be between 2 and 150 characters.');
        }

        $unitType = strtolower(trim((string) ($data['unit_type'] ?? 'branch')));
        $allowedTypes = ['department', 'sub_department', 'division', 'branch', 'workshop', 'depot', 'section', 'unit', 'station', 'other'];
        if (!in_array($unitType, $allowedTypes, true)) {
            throw new InvalidArgumentException("Invalid unit type '{$unitType}'. Allowed: " . implode(', ', $allowedTypes));
        }

        $parentId = null;
        if (isset($data['parent_org_unit_id']) && (int) $data['parent_org_unit_id'] > 0) {
            $parentId = (int) $data['parent_org_unit_id'];
            $parentUnit = $this->repo->getOrgUnitDetail($parentId);
            if (!$parentUnit || $parentUnit['status'] !== 'active') {
                throw new InvalidArgumentException('Selected parent department does not exist or is inactive.');
            }
        } elseif ($unitType === 'branch') {
            throw new InvalidArgumentException('A branch must be assigned under an active parent Department.');
        }

        if ($this->repo->isNameTakenUnderParent($unitName, $parentId)) {
            $scope = $parentId ? 'under the selected parent department' : 'at top-level';
            throw new InvalidArgumentException("An organizational unit named '{$unitName}' already exists {$scope}.");
        }

        $email = trim((string) ($data['contact_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please provide a valid official email address.');
        }

        [$phone, $intercom] = $this->validateContactDetails(
            $unitType,
            (string) ($data['contact_phone'] ?? ''),
            (string) ($data['intercom_extension'] ?? '')
        );

        $payload = [
            'parent_org_unit_id' => $parentId,
            'unit_name' => $unitName,
            'unit_type' => $unitType,
            'status' => 'active',
            'address' => trim((string) ($data['address'] ?? '')) ?: null,
            'contact_phone' => $phone,
            'intercom_extension' => $intercom,
            'contact_email' => $email ?: null,
            'network_info' => trim((string) ($data['network_info'] ?? '')) ?: null,
            'head_of_unit' => trim((string) ($data['head_of_unit'] ?? '')) ?: null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];

        $unitId = $this->repo->createOrgUnit($payload);

        $typeLabel = ucfirst($unitType);
        return [
            'status' => 'success',
            'message' => "{$typeLabel} '{$unitName}' registered successfully.",
            'org_unit_id' => $unitId,
        ];
    }

    /**
     * Update an existing Department or Branch.
     *
     * @param int $orgUnitId
     * @param array<string, mixed> $data
     * @param int $adminUserId
     * @return array{status: string, message: string}
     */
    public function updateOrgUnit(int $orgUnitId, array $data, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Administrator authentication required.');
        }

        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('Invalid organization unit ID.');
        }

        $existing = $this->repo->getOrgUnitDetail($orgUnitId);
        if (!$existing) {
            throw new InvalidArgumentException("Organization unit #{$orgUnitId} not found.");
        }

        $unitName = trim((string) ($data['unit_name'] ?? $existing['unit_name']));
        if (strlen($unitName) < 2 || strlen($unitName) > 150) {
            throw new InvalidArgumentException('Unit name must be between 2 and 150 characters.');
        }

        $unitType = strtolower(trim((string) ($data['unit_type'] ?? $existing['unit_type'])));
        $allowedTypes = ['department', 'sub_department', 'division', 'branch', 'workshop', 'depot', 'section', 'unit', 'station', 'other'];
        if (!in_array($unitType, $allowedTypes, true)) {
            throw new InvalidArgumentException("Invalid unit type '{$unitType}'.");
        }

        $parentId = $existing['parent_org_unit_id'] ? (int) $existing['parent_org_unit_id'] : null;
        if (array_key_exists('parent_org_unit_id', $data)) {
            $newParent = (int) $data['parent_org_unit_id'];
            if ($newParent > 0) {
                if ($newParent === $orgUnitId) {
                    throw new InvalidArgumentException('A unit cannot be its own parent.');
                }
                if (in_array($newParent, $this->repo->getSubtreeUnitIds($orgUnitId), true)) {
                    throw new InvalidArgumentException('Cannot set a unit as a child of its own descendant.');
                }
                $parentUnit = $this->repo->getOrgUnitDetail($newParent);
                if (!$parentUnit || $parentUnit['status'] !== 'active') {
                    throw new InvalidArgumentException('Selected parent department does not exist or is inactive.');
                }
                $parentId = $newParent;
            } else {
                $parentId = null;
            }
        }

        if ($this->repo->isNameTakenUnderParent($unitName, $parentId, $orgUnitId)) {
            $scope = $parentId ? 'under the selected parent department' : 'at top-level';
            throw new InvalidArgumentException("An organizational unit named '{$unitName}' already exists {$scope}.");
        }

        $email = trim((string) ($data['contact_email'] ?? $existing['contact_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please provide a valid official email address.');
        }

        [$phone, $intercom] = $this->validateContactDetails(
            $unitType,
            (string) (array_key_exists('contact_phone', $data) ? ($data['contact_phone'] ?? '') : ($existing['contact_phone'] ?? '')),
            (string) (array_key_exists('intercom_extension', $data) ? ($data['intercom_extension'] ?? '') : ($existing['intercom_extension'] ?? ''))
        );

        $payload = [
            'parent_org_unit_id' => $parentId,
            'unit_name' => $unitName,
            'unit_type' => $unitType,
            'address' => isset($data['address']) ? (trim((string) $data['address']) ?: null) : $existing['address'],
            'contact_phone' => $phone,
            'intercom_extension' => $intercom,
            'contact_email' => $email ?: null,
            'network_info' => isset($data['network_info']) ? (trim((string) $data['network_info']) ?: null) : $existing['network_info'],
            'head_of_unit' => isset($data['head_of_unit']) ? (trim((string) $data['head_of_unit']) ?: null) : $existing['head_of_unit'],
            'notes' => isset($data['notes']) ? (trim((string) $data['notes']) ?: null) : $existing['notes'],
        ];

        if (isset($data['status'])) {
            $cleanStatus = strtolower(trim((string) $data['status']));
            if (!in_array($cleanStatus, ['active', 'inactive'], true)) {
                throw new InvalidArgumentException("Status must be 'active' or 'inactive'.");
            }
            if ($cleanStatus === 'inactive' && $existing['status'] === 'active') {
                $deps = $this->repo->getActiveDependencies($orgUnitId);
                if ($deps['active_users'] > 0) {
                    throw new InvalidArgumentException("Cannot deactivate unit: {$deps['active_users']} active personnel account(s) are assigned to this unit. Reassign or retire them first.");
                }
                if ($deps['active_assets'] > 0) {
                    throw new InvalidArgumentException("Cannot deactivate unit: {$deps['active_assets']} active asset(s) are stationed here. Relocate them first.");
                }
                if ($deps['active_branches'] > 0) {
                    throw new InvalidArgumentException("Cannot deactivate department: {$deps['active_branches']} active branch(es) belong to this department. Deactivate or reassign them first.");
                }
            }
            $payload['status'] = $cleanStatus;
        }

        $this->repo->updateOrgUnit($orgUnitId, $payload);

        return [
            'status' => 'success',
            'message' => "Organizational unit '{$unitName}' updated successfully.",
        ];
    }

    /**
     * Activate or deactivate an organizational unit with dependency guardrails.
     *
     * @param int $orgUnitId
     * @param string $status
     * @param int $adminUserId
     * @return array{status: string, message: string}
     */
    public function setOrgUnitStatus(int $orgUnitId, string $status, int $adminUserId): array
    {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Administrator authentication required.');
        }

        $cleanStatus = strtolower(trim($status));
        if (!in_array($cleanStatus, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException("Status must be 'active' or 'inactive'.");
        }

        $existing = $this->repo->getOrgUnitDetail($orgUnitId);
        if (!$existing) {
            throw new InvalidArgumentException("Organization unit #{$orgUnitId} not found.");
        }

        if ($cleanStatus === 'inactive') {
            $deps = $this->repo->getActiveDependencies($orgUnitId);
            if ($deps['active_users'] > 0) {
                throw new InvalidArgumentException("Cannot deactivate unit: {$deps['active_users']} active personnel account(s) are assigned to this unit. Reassign or retire them first.");
            }
            if ($deps['active_assets'] > 0) {
                throw new InvalidArgumentException("Cannot deactivate unit: {$deps['active_assets']} active asset(s) are stationed here. Relocate them first.");
            }
            if ($deps['active_branches'] > 0) {
                throw new InvalidArgumentException("Cannot deactivate department: {$deps['active_branches']} active branch(es) belong to this department. Deactivate or reassign them first.");
            }
        }

        $this->repo->setOrgUnitStatus($orgUnitId, $cleanStatus);

        return [
            'status' => 'success',
            'message' => "Organizational unit '{$existing['unit_name']}' is now {$cleanStatus}.",
        ];
    }

    /**
     * Retrieve flattened depth-first list of organizational units with indentation and hierarchy path.
     *
     * @param string|null $status
     * @return array<int, array<string, mixed>>
     */
    public function getFlattenedHierarchy(?string $status = 'active'): array
    {
        return $this->repo->getFlattenedHierarchy($status);
    }

    /**
     * Retrieve all descendant unit IDs (including root) recursively.
     *
     * @param int $rootUnitId
     * @return int[]
     */
    public function getSubtreeUnitIds(int $rootUnitId): array
    {
        return $this->repo->getSubtreeUnitIds($rootUnitId);
    }

    /**
     * Get ancestor breadcrumb path string.
     */
    public function getUnitBreadcrumbPath(int $unitId): string
    {
        return $this->repo->getUnitBreadcrumbPath($unitId);
    }

    /**
     * Permanently delete an unreferenced Sub-Department, Branch, or Unit (Super Admin only).
     *
     * @param int $orgUnitId
     * @param int $superAdminUserId
     * @return array{status: string, message: string}
     */
    public function deleteOrgUnit(int $orgUnitId, int $superAdminUserId): array
    {
        if ($superAdminUserId <= 0 || $this->repo->getUserRole($superAdminUserId) !== 'SUPER_ADMIN') {
            throw new InvalidArgumentException('Super administrator authorization is required to delete organizational units.');
        }

        if ($orgUnitId <= 0) {
            throw new InvalidArgumentException('Valid org_unit_id is required.');
        }

        $existing = $this->repo->getOrgUnitDetail($orgUnitId);
        if (!$existing) {
            throw new InvalidArgumentException("Organization unit #{$orgUnitId} not found.");
        }

        $deps = $this->repo->getDeletionDependencies($orgUnitId);
        if ($deps['child_units'] > 0) {
            throw new InvalidArgumentException(
                "Cannot delete '{$existing['unit_name']}': {$deps['child_units']} child branch(es)/unit(s) belong to it. Delete or move child units first."
            );
        }

        $blockers = [];
        if ($deps['users'] > 0) {
            $blockers[] = "{$deps['users']} personnel account(s)";
        }
        if ($deps['assets'] > 0) {
            $blockers[] = "{$deps['assets']} asset(s)";
        }
        if ($deps['visits'] > 0) {
            $blockers[] = "{$deps['visits']} maintenance visit(s)";
        }
        if ($deps['service_jobs'] > 0) {
            $blockers[] = "{$deps['service_jobs']} service job(s)";
        }

        if ($blockers !== []) {
            throw new InvalidArgumentException(
                "Cannot delete '{$existing['unit_name']}': referenced by " . implode(', ', $blockers) . '. Reassign linked records or mark the unit Inactive instead.'
            );
        }

        $deleted = $this->repo->deleteOrgUnit($orgUnitId);
        if (!$deleted) {
            throw new InvalidArgumentException("Organization unit #{$orgUnitId} could not be deleted.");
        }

        return [
            'status' => 'success',
            'message' => "Organizational unit '{$existing['unit_name']}' deleted permanently.",
        ];
    }

    /**
     * Validate external landline and internal intercom extension for an organizational unit.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function validateContactDetails(string $unitType, string $rawPhone, string $rawIntercom): array
    {
        $phone = trim($rawPhone);
        $intercom = trim($rawIntercom);

        if ($phone !== '') {
            if ($unitType === 'branch') {
                $digits = preg_replace('/[\s\-]+/', '', $phone) ?? '';
                if (!preg_match('/^\d{10}$/', $digits)) {
                    throw new InvalidArgumentException('External landline number must be a 10-digit number (e.g. 0112435882).');
                }
                $phone = $digits;
            } elseif (!preg_match('/^[\d\s\+\-\(\)]{7,30}$/', $phone)) {
                throw new InvalidArgumentException('Please provide a valid contact phone number.');
            }
        }

        if ($intercom !== '' && !preg_match('/^\d{4}$/', $intercom)) {
            throw new InvalidArgumentException('Internal intercom extension must be a 4-digit number (e.g. 4022).');
        }

        return [
            $phone !== '' ? $phone : null,
            $intercom !== '' ? $intercom : null,
        ];
    }
}
