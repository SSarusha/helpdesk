<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

/**
 * Controller for administrative Organization Unit management (Departments & Branches).
 */
class OrgUnitAdminController
{
    private OrgUnitAdminService $service;

    public function __construct(?OrgUnitAdminService $service = null)
    {
        if ($service !== null) {
            $this->service = $service;
        } else {
            $db = Database::getConnection();
            $repo = new OrgUnitAdminRepository($db);
            $this->service = new OrgUnitAdminService($repo);
        }
    }

    /**
     * GET /api/admin/org-units/tree
     * Returns structured Department -> Branches hierarchy.
     */
    public function handleGetTree(Request $request): Response
    {
        try {
            $status = $request->query('status', 'active');
            $tree = $this->service->getHierarchyTree($status ? (string) $status : 'active');
            $flat = $this->service->getFlattenedHierarchy($status ? (string) $status : 'active');

            return Response::json([
                'status' => 'success',
                'tree' => $tree,
                'flat_tree' => $flat,
            ]);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleGetTree Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load hierarchy tree.'], 500);
        }
    }

    /**
     * GET /api/admin/org-units
     * Returns list of operating units with statistics.
     */
    public function handleGetOrgUnits(Request $request): Response
    {
        try {
            $status = $request->query('status');
            $type = $request->query('type');
            $units = $this->service->getOrgUnits($status ? (string) $status : null, $type ? (string) $type : null);

            return Response::json([
                'status' => 'success',
                'org_units' => $units,
            ]);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleGetOrgUnits Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load organizational units.'], 500);
        }
    }

    /**
     * GET /api/admin/org-units/detail
     * Returns single unit details, parent, active AO/BO, officer history, and stats.
     */
    public function handleGetUnitDetail(Request $request): Response
    {
        try {
            $id = (int) ($request->query('org_unit_id') ?? $request->query('id', 0));
            if ($id <= 0) {
                return Response::json(['status' => 'error', 'message' => 'Parameter org_unit_id is required.'], 400);
            }

            $detail = $this->service->getUnitDetail($id);

            return Response::json([
                'status' => 'success',
                'org_unit' => $detail,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleGetUnitDetail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load unit details.'], 500);
        }
    }

    /**
     * POST /api/admin/org-units
     * Creates a new Department or Branch.
     */
    public function handleCreateUnit(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $parentInput = $request->input('parent_org_unit_id') ?? $request->input('parent_unit_id');
        $parentOrgUnitId = ($parentInput !== null && $parentInput !== '' && (int)$parentInput > 0) ? (int)$parentInput : null;

        $payload = [
            'parent_org_unit_id' => $parentOrgUnitId,
            'unit_name' => $request->input('unit_name'),
            'unit_type' => $request->input('unit_type', 'branch'),
            'address' => $request->input('address'),
            'contact_phone' => $request->input('contact_phone'),
            'intercom_extension' => $request->input('intercom_extension'),
            'contact_email' => $request->input('contact_email'),
            'network_info' => $request->input('network_info'),
            'head_of_unit' => $request->input('head_of_unit'),
            'notes' => $request->input('notes'),
        ];

        try {
            $result = $this->service->createOrgUnit($payload, (int) $admin['user_id']);
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleCreateUnit Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create organizational unit.'], 500);
        }
    }

    /**
     * POST /api/admin/org-units/update
     * Updates an existing Department or Branch.
     */
    public function handleUpdateUnit(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $orgUnitId = (int) ($request->input('org_unit_id') ?? $request->input('id', 0));
        if ($orgUnitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Field org_unit_id is required.'], 400);
        }

        $parentInput = $request->input('parent_org_unit_id') ?? $request->input('parent_unit_id');
        $parentOrgUnitId = ($parentInput !== null && $parentInput !== '' && (int)$parentInput > 0) ? (int)$parentInput : null;

        $payload = [
            'parent_org_unit_id' => $parentOrgUnitId,
            'unit_name' => $request->input('unit_name'),
            'unit_type' => $request->input('unit_type'),
            'status' => $request->input('status'),
            'address' => $request->input('address'),
            'contact_phone' => $request->input('contact_phone'),
            'intercom_extension' => $request->input('intercom_extension'),
            'contact_email' => $request->input('contact_email'),
            'network_info' => $request->input('network_info'),
            'head_of_unit' => $request->input('head_of_unit'),
            'notes' => $request->input('notes'),
        ];

        try {
            $result = $this->service->updateOrgUnit($orgUnitId, $payload, (int) $admin['user_id']);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleUpdateUnit Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update organizational unit.'], 500);
        }
    }

    /**
     * POST /api/admin/org-units/status
     * Sets active/inactive status with dependency verification.
     */
    public function handleUpdateUnitStatus(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $orgUnitId = (int) ($request->input('org_unit_id') ?? $request->input('id', 0));
        $status = (string) $request->input('status', '');

        if ($orgUnitId <= 0 || $status === '') {
            return Response::json(['status' => 'error', 'message' => 'Fields org_unit_id and status are required.'], 400);
        }

        try {
            $result = $this->service->setOrgUnitStatus($orgUnitId, $status, (int) $admin['user_id']);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleUpdateUnitStatus Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update unit status.'], 500);
        }
    }

    /**
     * POST /api/super-admin/org-units/delete
     * Permanently removes an unreferenced organizational unit (Super Admin only).
     */
    public function handleDeleteUnit(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        if (strtoupper((string) ($admin['role_name'] ?? ($admin['role'] ?? ''))) !== 'SUPER_ADMIN') {
            return Response::json(['status' => 'error', 'message' => 'Only a Super Administrator can delete organizational units.'], 403);
        }

        $orgUnitId = (int) ($request->input('org_unit_id') ?? $request->input('id', 0));
        if ($orgUnitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Field org_unit_id is required.'], 400);
        }

        try {
            $result = $this->service->deleteOrgUnit($orgUnitId, (int) $admin['user_id']);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('OrgUnitAdmin handleDeleteUnit Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete organizational unit.'], 500);
        }
    }
}

