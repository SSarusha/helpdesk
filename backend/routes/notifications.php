<?php

declare(strict_types=1);

use App\Core\Router;
use App\Domains\Notifications\NotificationController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

return function (Router $router): void {
    $router->get('/api/notifications', [NotificationController::class, 'handleList'], [
        new AuthMiddleware(),
    ]);
    $router->post('/api/notifications/read', [NotificationController::class, 'handleMarkRead'], [
        new AuthMiddleware(),
        new CsrfMiddleware(),
    ]);
};
