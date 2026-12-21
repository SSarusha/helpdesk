<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Backend Front Controller (Single entrypoint for /api/*)
 */

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

// Global fatal error shutdown handler
register_shutdown_function(static function (): void {
    $err = error_get_last();
    if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        error_log(sprintf('Fatal Server Error: %s in %s:%d', $err['message'], $err['file'], $err['line']));
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }

        $payload = [
            'status'  => 'error',
            'message' => 'An internal server error occurred.',
        ];

        if (defined('APP_DEBUG') && APP_DEBUG) {
            $payload['debug'] = [
                'type' => $err['type'],
                'message' => $err['message'],
                'file' => $err['file'],
                'line' => $err['line'],
            ];
        }

        echo json_encode($payload);
    }
});

try {
    // Capture the incoming HTTP request
    $request = Request::capture();

    // Initialize the API Router
    $router = new Router();

    // Register application routes
    $registerRoutes = require __DIR__ . '/../routes/api.php';
    $registerRoutes($router);

    // Dispatch request and send response
    $response = $router->dispatch($request);
    $response->send();
} catch (Throwable $e) {
    error_log('Front Controller Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    
    $payload = [
        'status'  => 'error',
        'message' => 'An internal server error occurred.',
    ];

    if (defined('APP_DEBUG') && APP_DEBUG) {
        $payload['debug'] = [
            'exception' => get_class($e),
            'message'   => $e->getMessage(),
            'file'      => $e->getFile(),
            'line'      => $e->getLine(),
            'trace'     => explode("\n", $e->getTraceAsString()),
        ];
    }

    Response::json($payload, 500)->send();
}
