<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Personnel & Organizational Units Domain Routes
 */

use App\Core\Router;
use App\Domains\Personnel\OrgUnitAdminController;
use App\Domains\Personnel\OrgUnitController;
use App\Domains\Personnel\MasterDataController;
use App\Domains\Personnel\ProfileController;
use App\Domains\Personnel\TechnicianController;
use App\Domains\Personnel\UserAdminController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

return function (Router $router): void {
    // --- Current User Profile ---
    $router->get('/api/profile', [ProfileController::class, 'handleGetProfile'], [
        new AuthMiddleware(),
    ]);

    $router->get('/api/profile/photo', [ProfileController::class, 'handleGetProfilePhoto'], [
        new AuthMiddleware(),
    ]);

    $router->post('/api/profile/password', [ProfileController::class, 'handleChangePassword'], [
        new AuthMiddleware(),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/profile/photo', [ProfileController::class, 'handleUploadProfilePhoto'], [
        new AuthMiddleware(),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/profile/photo/delete', [ProfileController::class, 'handleDeleteProfilePhoto'], [
        new AuthMiddleware(),
        new CsrfMiddleware(),
    ]);

    // --- Organizational Units (Shared Lookup for all authenticated users) ---
    $router->get('/api/org-units', [OrgUnitController::class, 'handleGetOrgUnits'], [
        new AuthMiddleware(),
    ]);

    $router->get('/api/org-units/tree', [OrgUnitController::class, 'handleGetTree'], [
        new AuthMiddleware(),
    ]);

    // --- Organization Units Administration (Admin & Super Admin) ---
    $router->get('/api/admin/org-units', [OrgUnitAdminController::class, 'handleGetOrgUnits'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/org-units/tree', [OrgUnitAdminController::class, 'handleGetTree'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/org-units/detail', [OrgUnitAdminController::class, 'handleGetUnitDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/org-units', [OrgUnitAdminController::class, 'handleCreateUnit'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/org-units/update', [OrgUnitAdminController::class, 'handleUpdateUnit'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/org-units/status', [OrgUnitAdminController::class, 'handleUpdateUnitStatus'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/super-admin/org-units/delete', [OrgUnitAdminController::class, 'handleDeleteUnit'], [
        new AuthMiddleware(),
        new RoleMiddleware('SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- User Management (Admin & Super Admin) ---
    $router->get('/api/admin/users', [UserAdminController::class, 'handleGetUsers'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/users', [UserAdminController::class, 'handleCreateUser'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/super-admin/admins', [UserAdminController::class, 'handleCreateAdminAccount'], [
        new AuthMiddleware(),
        new RoleMiddleware('SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/users/update', [UserAdminController::class, 'handleUpdateUser'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/users/status', [UserAdminController::class, 'handleUpdateUserStatus'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/users/unlock', [UserAdminController::class, 'handleUnlockUser'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/users/password', [UserAdminController::class, 'handleResetUserPassword'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/admin/ao-bo-accounts', [UserAdminController::class, 'handleGetAoBoAccounts'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/ao-bo-accounts', [UserAdminController::class, 'handleCreateAoBoAccount'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- Technicians (Roster, Dossier, Work Reports) ---
    $router->get('/api/admin/technicians', [TechnicianController::class, 'handleGetTechnicians'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/technicians/detail', [TechnicianController::class, 'handleGetTechnicianDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/reports/technician-work', [TechnicianController::class, 'handleGetTechnicianWorkReport'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    // --- Master Data Operations (Super Admin) ---
    $router->get('/api/admin/master-data/problems', [MasterDataController::class, 'handleGetProblems'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/master-data/problems', [MasterDataController::class, 'handleCreateProblem'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/problems/update', [MasterDataController::class, 'handleUpdateProblem'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/problems/toggle', [MasterDataController::class, 'handleToggleProblem'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/problems/delete', [MasterDataController::class, 'handleDeleteProblem'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/admin/master-data/asset-types', [MasterDataController::class, 'handleGetAssetTypes'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/master-data/asset-types', [MasterDataController::class, 'handleCreateAssetType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/asset-types/update', [MasterDataController::class, 'handleUpdateAssetType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/asset-types/toggle', [MasterDataController::class, 'handleToggleAssetType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/asset-types/delete', [MasterDataController::class, 'handleDeleteAssetType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/admin/master-data/service-types', [MasterDataController::class, 'handleGetServiceTypes'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/master-data/service-types', [MasterDataController::class, 'handleCreateServiceType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/service-types/update', [MasterDataController::class, 'handleUpdateServiceType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/service-types/toggle', [MasterDataController::class, 'handleToggleServiceType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/master-data/service-types/delete', [MasterDataController::class, 'handleDeleteServiceType'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- Audit Logs (Admin & Super Admin) ---
    $router->get('/api/admin/audit-logs', [MasterDataController::class, 'handleGetAuditLogs'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);
};
