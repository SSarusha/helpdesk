<?php

declare(strict_types=1);

use App\Core\Router;
use App\Domains\Network\NetworkController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

return function (Router $router): void {
    $router->get('/api/network', [NetworkController::class, 'handleGetOwnBranch'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
    ]);

    $router->post('/api/network', [NetworkController::class, 'handleUpdateOwnBranch'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/network/delete', [NetworkController::class, 'handleDeleteOwnBranch'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/admin/network', [NetworkController::class, 'handleGetAdminBranches'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/network', [NetworkController::class, 'handleUpdateAdminBranches'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/network/delete', [NetworkController::class, 'handleDeleteAdminBranch'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);
};
