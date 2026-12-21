<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Assets Domain Routes
 */

use App\Core\Router;
use App\Domains\Assets\AssetAdminController;
use App\Domains\Assets\AssetController;
use App\Domains\Assets\AssetDeskGroupController;
use App\Domains\Assets\AssetPhotoController;
use App\Domains\Assets\AssetTypeController;
use App\Domains\Assets\AssetTransferController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

return function (Router $router): void {
    // --- Asset Types (Shared Lookup) ---
    $router->get('/api/asset-types', [AssetTypeController::class, 'handleGetAssetTypes'], [
        new AuthMiddleware(),
    ]);
    $router->get('/api/admin/asset-types', [AssetTypeController::class, 'handleGetAssetTypes'], [
        new AuthMiddleware(),
    ]);
    $router->get('/api/technician/asset-types', [AssetTypeController::class, 'handleGetAssetTypes'], [
        new AuthMiddleware(),
    ]);

    // --- Officer Unit Asset Operations ---
    $router->get('/api/assets', [AssetController::class, 'handleGetAssets'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
    ]);
    $router->get('/api/assets/detail', [AssetController::class, 'handleGetAssetDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
    ]);
    $router->get('/api/assets/photo', [AssetPhotoController::class, 'handleGetAssetPhoto'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN', 'TECHNICIAN'),
    ]);

    $router->post('/api/assets', [AssetController::class, 'handleCreateAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/assets/update', [AssetController::class, 'handleUpdateAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/assets/delete', [AssetController::class, 'handleDeleteAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    // --- Asset Desk / Unit Grouping ---
    $router->get('/api/asset-groups', [AssetDeskGroupController::class, 'handleList'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN', 'TECHNICIAN'),
    ]);
    $router->get('/api/asset-groups/candidates', [AssetDeskGroupController::class, 'handleCandidates'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'),
    ]);
    $router->post('/api/asset-groups', [AssetDeskGroupController::class, 'handleCreate'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/asset-groups/assign', [AssetDeskGroupController::class, 'handleAssign'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/asset-groups/delete', [AssetDeskGroupController::class, 'handleDelete'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->get('/api/admin/asset-groups', [AssetDeskGroupController::class, 'handleList'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);
    $router->post('/api/admin/asset-groups', [AssetDeskGroupController::class, 'handleCreate'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/admin/asset-groups/assign', [AssetDeskGroupController::class, 'handleAssign'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/admin/asset-groups/delete', [AssetDeskGroupController::class, 'handleDelete'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- Asset ownership and temporary-loan transfers ---
    $router->get('/api/assets/transfers', [AssetTransferController::class, 'handleHistory'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'),
    ]);
    $router->get('/api/assets/transfers/list', [AssetTransferController::class, 'handleList'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'),
    ]);
    $router->post('/api/assets/transfers', [AssetTransferController::class, 'handleCreate'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/assets/transfers/return', [AssetTransferController::class, 'handleReturn'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/assets/transfers/extend', [AssetTransferController::class, 'handleExtend'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/assets/transfers/decision', [AssetTransferController::class, 'handleDecision'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/assets/transfers/confirm-receipt', [AssetTransferController::class, 'handleConfirmReceipt'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    // --- Admin Global Asset Registry Operations ---
    $router->get('/api/admin/assets', [AssetAdminController::class, 'handleGetAssets'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/assets/detail', [AssetAdminController::class, 'handleGetAssetDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/assets', [AssetAdminController::class, 'handleCreateAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/assets/import', [AssetAdminController::class, 'handleImportAssets'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/assets/update', [AssetAdminController::class, 'handleUpdateAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/admin/assets/update-details', [AssetAdminController::class, 'handleUpdateAssetDetails'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
    $router->post('/api/admin/assets/delete', [AssetAdminController::class, 'handleDeleteAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- Technician Global Asset Lookup & Field Registration ---
    $router->get('/api/technician/assets', [AssetAdminController::class, 'handleGetAssets'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->get('/api/technician/assets/detail', [AssetAdminController::class, 'handleGetAssetDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->post('/api/technician/assets', [AssetAdminController::class, 'handleCreateAsset'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);
};
