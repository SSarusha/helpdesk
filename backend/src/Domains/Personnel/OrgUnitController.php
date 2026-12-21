<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use Throwable;

/**
 * Shared controller for active organization units lookup across roles
 * (used in dropdowns, cascading selectors, and breadcrumbs).
 */
class OrgUnitController
{
    private UserAdminRepository $userAdminRepo;
    private OrgUnitAdminRepository $orgUnitAdminRepo;

    public function __construct(
        ?UserAdminRepository $userAdminRepo = null,
        ?OrgUnitAdminRepository $orgUnitAdminRepo = null
    ) {
        $db = Database::getConnection();
        $this->userAdminRepo = $userAdminRepo ?? new UserAdminRepository($db);
        $this->orgUnitAdminRepo = $orgUnitAdminRepo ?? new OrgUnitAdminRepository($db);
    }

    /**
     * GET /api/org-units
     * Returns flat list of active operating units (with parent references).
     */
    public function handleGetOrgUnits(Request $request): Response
    {
        try {
            $units = $this->userAdminRepo->getActiveOrgUnits();
            return Response::json([
                'status' => 'success',
                'org_units' => $units,
            ]);
        } catch (Throwable $e) {
            error_log('Get Org Units Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load organizational units.'], 500);
        }
    }

    /**
     * GET /api/org-units/tree
     * Returns active 2-tier Department -> Branches hierarchy tree for cascading dropdowns.
     */
    public function handleGetTree(Request $request): Response
    {
        try {
            $tree = $this->orgUnitAdminRepo->getHierarchyTree('active');
            $flat = $this->orgUnitAdminRepo->getFlattenedHierarchy('active');
            return Response::json([
                'status' => 'success',
                'tree' => $tree,
                'flat_tree' => $flat,
            ]);
        } catch (Throwable $e) {
            error_log('Get Org Units Tree Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load organizational tree.'], 500);
        }
    }
}
