<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Overview & Analytics Domain Routes
 */

use App\Core\Router;
use App\Domains\Overview\OverviewController;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;

return function (Router $router): void {
    $router->get('/api/admin/overview', [OverviewController::class, 'handleGetOverview'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/overview/analytics', [OverviewController::class, 'handleGetOverviewAnalytics'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);
};

