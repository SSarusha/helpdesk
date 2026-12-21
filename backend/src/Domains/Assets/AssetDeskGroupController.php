<?php

declare(strict_types=1);

namespace App\Domains\Assets;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

class AssetDeskGroupController
{
    private AssetDeskGroupRepository $repository;

    public function __construct(?AssetDeskGroupRepository $repository = null)
    {
        $this->repository = $repository ?? new AssetDeskGroupRepository(Database::getConnection());
    }

    public function handleList(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $role = (string) ($user['role_name'] ?? '');
        $isGlobal = in_array($role, ['ADMIN', 'SUPER_ADMIN', 'TECHNICIAN'], true);
        $orgUnitId = $isGlobal
            ? (int) $request->query('org_unit_id', 0)
            : (int) ($user['org_unit_id'] ?? 0);

        try {
            $groups = $this->repository->listGroups($orgUnitId > 0 ? $orgUnitId : null);
            return Response::json([
                'status' => 'success',
                'groups' => $groups,
            ]);
        } catch (Throwable $e) {
            error_log('List Asset Desk Groups Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load desk groups.'], 500);
        }
    }

    public function handleCreate(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $role = (string) ($user['role_name'] ?? '');
        $isGlobal = in_array($role, ['ADMIN', 'SUPER_ADMIN'], true);
        $orgUnitId = $isGlobal
            ? (int) $request->input('org_unit_id', $user['org_unit_id'] ?? 0)
            : (int) ($user['org_unit_id'] ?? 0);

        $groupName = trim((string) $request->input('group_name', ''));
        $deskLocation = trim((string) $request->input('desk_location', ''));
        $assetIds = $this->parseAssetIds($request->input('asset_ids', []));

        try {
            if ($orgUnitId <= 0) {
                throw new InvalidArgumentException('A valid organizational unit is required for the desk group.');
            }
            if (mb_strlen($groupName) < 2 || mb_strlen($groupName) > 120) {
                throw new InvalidArgumentException('Desk group name must be between 2 and 120 characters.');
            }
            if (mb_strlen($deskLocation) > 150) {
                throw new InvalidArgumentException('Desk location cannot exceed 150 characters.');
            }

            $groupId = $this->repository->createGroup(
                $orgUnitId,
                $groupName,
                $deskLocation !== '' ? $deskLocation : null,
                (int) $user['user_id'],
                $assetIds
            );

            return Response::json([
                'status' => 'success',
                'message' => 'Desk group created successfully.',
                'desk_group_id' => $groupId,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Create Asset Desk Group Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create desk group.'], 500);
        }
    }

    public function handleAssign(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $role = (string) ($user['role_name'] ?? '');
        $isGlobal = in_array($role, ['ADMIN', 'SUPER_ADMIN'], true);
        $scopedOrgUnitId = $isGlobal ? null : (int) ($user['org_unit_id'] ?? 0);

        $rawGroupId = $request->input('desk_group_id', null);
        $deskGroupId = ($rawGroupId === null || $rawGroupId === '' || (int) $rawGroupId <= 0)
            ? null
            : (int) $rawGroupId;
        $assetIds = $this->parseAssetIds($request->input('asset_ids', []));

        try {
            if ($assetIds === []) {
                throw new InvalidArgumentException('Select at least one device to update desk grouping.');
            }
            if ($deskGroupId !== null) {
                $group = $this->repository->findGroupById($deskGroupId);
                if ($group === null) {
                    throw new InvalidArgumentException('Selected desk group does not exist.');
                }
                if ($scopedOrgUnitId !== null && (int) $group['org_unit_id'] !== $scopedOrgUnitId) {
                    throw new InvalidArgumentException('You can only assign assets to desk groups in your own unit.');
                }
            }

            $updated = $this->repository->assignAssets($deskGroupId, $scopedOrgUnitId, $assetIds);
            return Response::json([
                'status' => 'success',
                'message' => $deskGroupId !== null
                    ? "Grouped {$updated} device(s) into the desk unit."
                    : "Removed {$updated} device(s) from their desk group.",
                'updated_count' => $updated,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Assign Asset Desk Group Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update desk group assignment.'], 500);
        }
    }

    public function handleDelete(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $role = (string) ($user['role_name'] ?? '');
        $isGlobal = in_array($role, ['ADMIN', 'SUPER_ADMIN'], true);
        $scopedOrgUnitId = $isGlobal ? null : (int) ($user['org_unit_id'] ?? 0);
        $deskGroupId = (int) $request->input('desk_group_id', 0);

        try {
            if ($deskGroupId <= 0) {
                throw new InvalidArgumentException('A valid desk group ID is required.');
            }
            $deleted = $this->repository->deleteGroup($deskGroupId, $scopedOrgUnitId);
            if (!$deleted) {
                return Response::json(['status' => 'error', 'message' => 'Desk group not found or not accessible.'], 404);
            }
            return Response::json([
                'status' => 'success',
                'message' => 'Desk group removed. Individual devices remain in the asset register.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Delete Asset Desk Group Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete desk group.'], 500);
        }
    }

    public function handleCandidates(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $deskGroupId = (int) $request->query('desk_group_id', 0);
        if ($deskGroupId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid desk group ID is required.'], 422);
        }

        $role = (string) ($user['role_name'] ?? '');
        $isGlobal = in_array($role, ['ADMIN', 'SUPER_ADMIN'], true);
        $scopedOrgUnitId = $isGlobal ? null : (int) ($user['org_unit_id'] ?? 0);

        try {
            $group = $this->repository->findGroupById($deskGroupId);
            if ($group === null) {
                return Response::json(['status' => 'error', 'message' => 'Desk group not found.'], 404);
            }
            if ($scopedOrgUnitId !== null && (int) $group['org_unit_id'] !== $scopedOrgUnitId) {
                return Response::json(['status' => 'error', 'message' => 'Access denied to this desk group.'], 403);
            }
            $assets = $this->repository->listCandidateAssets((int) $group['org_unit_id'], $deskGroupId);
            return Response::json([
                'status' => 'success',
                'assets' => $assets,
            ]);
        } catch (Throwable $e) {
            error_log('List Desk Group Candidates Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load available devices.'], 500);
        }
    }

    /**
     * @param mixed $raw
     * @return array<int, int>
     */
    private function parseAssetIds($raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                $raw = array_filter(explode(',', $raw), static fn (string $v): bool => trim($v) !== '');
            }
        }
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $id): bool => $id > 0)));
    }
}
