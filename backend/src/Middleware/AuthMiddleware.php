<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Ensures the incoming request is from an authenticated user session.
 */
class AuthMiddleware
{
    public function handle(Request $request): ?Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json([
                'status' => 'error',
                'message' => 'Please sign in to continue.',
            ], 401);
        }

        return null; // Proceed to next middleware or handler
    }
}
