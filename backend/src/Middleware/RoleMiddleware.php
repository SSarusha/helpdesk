<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Ensures the authenticated user has the required role.
 */
class RoleMiddleware
{
    private array $allowedRoles;

    public function __construct(string ...$allowedRoles)
    {
        $this->allowedRoles = !empty($allowedRoles) ? $allowedRoles : ['SYSTEM_USER'];
    }

    public function handle(Request $request): ?Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json([
                'status' => 'error',
                'message' => 'Please sign in to continue.',
            ], 401);
        }

        $userRole = (string) ($user['role_name'] ?? '');
        if (!in_array($userRole, $this->allowedRoles, true)) {
            return Response::json([
                'status' => 'error',
                'message' => 'This feature is available to ' . implode('/', $this->allowedRoles) . ' accounts only.',
            ], 403);
        }

        return null;
    }
}
