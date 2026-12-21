<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Maintenance Domain Routes
 */

use App\Core\Router;
use App\Domains\Maintenance\MaintenanceController;
use App\Domains\Maintenance\TechnicianMaintenanceController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

return function (Router $router): void {
    // --- Admin Scheduled Maintenance Operations ---
    $router->get('/api/admin/maintenance', [MaintenanceController::class, 'handleGetMaintenance'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/maintenance/detail', [MaintenanceController::class, 'handleGetMaintenanceDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/maintenance', [MaintenanceController::class, 'handleCreateMaintenance'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/maintenance/update', [MaintenanceController::class, 'handleUpdateMaintenance'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/maintenance/cancel', [MaintenanceController::class, 'handleCancelMaintenance'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/maintenance/delete', [MaintenanceController::class, 'handleDeleteMaintenance'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/maintenance/jobs', [MaintenanceController::class, 'handleCreateServiceJob'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/maintenance/jobs/delete', [MaintenanceController::class, 'handleDeleteServiceJob'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/admin/service-types', [MaintenanceController::class, 'handleGetServiceTypes'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    // --- Technician Maintenance Execution Operations ---
    $router->get('/api/technician/maintenance', [TechnicianMaintenanceController::class, 'handleGetMaintenance'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->get('/api/technician/maintenance/detail', [TechnicianMaintenanceController::class, 'handleGetMaintenanceDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->post('/api/technician/maintenance/start', [TechnicianMaintenanceController::class, 'handleStartVisit'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/maintenance/complete', [TechnicianMaintenanceController::class, 'handleCompleteVisit'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/maintenance/jobs', [TechnicianMaintenanceController::class, 'handleCreateServiceJob'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/maintenance/jobs/follow-up-ticket', [TechnicianMaintenanceController::class, 'handleCreateFollowUpTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/technician/service-types', [TechnicianMaintenanceController::class, 'handleGetServiceTypes'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);
};
