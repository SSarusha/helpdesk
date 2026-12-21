<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Validates CSRF token for state-changing HTTP requests.
 */
class CsrfMiddleware
{
    public function handle(Request $request): ?Response
    {
        $token = $request->getHeader('X-CSRF-Token') ?? $request->get('csrf_token');

        if (!Session::verifyCsrfToken($token)) {
            return Response::json([
                'status' => 'error',
                'message' => 'CSRF verification failed. Please refresh the page and try again.',
            ], 403);
        }

        return null;
    }
}
