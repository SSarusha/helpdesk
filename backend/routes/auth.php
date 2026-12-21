<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Authentication & Session Routes
 */

use App\Core\Router;
use App\Domains\Auth\AuthController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

return function (Router $router): void {
    $router->post('/api/login', [AuthController::class, 'handleLogin']);
    $router->post('/api/logout', [AuthController::class, 'handleLogout'], [
        new AuthMiddleware(),
        new CsrfMiddleware(),
    ]);
    $router->get('/api/session', [AuthController::class, 'handleSession']);
};
