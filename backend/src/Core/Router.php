<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Fast, lightweight REST Router with middleware pipeline.
 */
class Router
{
    private array $routes = [];

    public function get(string $path, $handler, array $middlewares = []): self
    {
        return $this->addRoute('GET', $path, $handler, $middlewares);
    }

    public function post(string $path, $handler, array $middlewares = []): self
    {
        return $this->addRoute('POST', $path, $handler, $middlewares);
    }

    public function put(string $path, $handler, array $middlewares = []): self
    {
        return $this->addRoute('PUT', $path, $handler, $middlewares);
    }

    public function delete(string $path, $handler, array $middlewares = []): self
    {
        return $this->addRoute('DELETE', $path, $handler, $middlewares);
    }

    public function addRoute(string $method, string $path, $handler, array $middlewares = []): self
    {
        $normalizedPath = '/' . trim($path, '/');
        $this->routes[strtoupper($method)][$normalizedPath] = [
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
        return $this;
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->getMethod();
        $path = '/' . trim($request->getPath(), '/');

        // Look for matching route
        $route = $this->routes[$method][$path] ?? null;

        // If not found, check trailing slash or without /api prefix
        if ($route === null) {
            foreach ($this->routes[$method] ?? [] as $pattern => $r) {
                // Exact match after normalization
                if ($pattern === $path) {
                    $route = $r;
                    break;
                }
            }
        }

        if ($route === null) {
            return Response::json([
                'status' => 'error',
                'message' => sprintf('Endpoint %s %s not found.', $method, $path),
            ], 404);
        }

        try {
            // Execute Middleware Pipeline
            foreach ($route['middlewares'] as $middleware) {
                $middlewareInstance = is_string($middleware) ? new $middleware() : $middleware;
                if (is_callable($middlewareInstance)) {
                    $result = $middlewareInstance($request);
                    if ($result instanceof Response) {
                        return $result;
                    }
                } elseif (method_exists($middlewareInstance, 'handle')) {
                    $result = $middlewareInstance->handle($request);
                    if ($result instanceof Response) {
                        return $result;
                    }
                }
            }

            // Execute Controller Handler
            $handler = $route['handler'];
            $result = null;

            if (is_array($handler) && count($handler) === 2) {
                [$classOrObj, $action] = $handler;
                $instance = is_string($classOrObj) ? new $classOrObj() : $classOrObj;
                $result = $instance->$action($request);
            } elseif (is_callable($handler)) {
                $result = $handler($request);
            }

            if ($result instanceof Response) {
                return $result;
            }

            if (is_array($result)) {
                return Response::json($result);
            }

            return Response::json(['status' => 'success']);
        } catch (Throwable $e) {
            error_log('Router Execution Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());

            $payload = [
                'status'  => 'error',
                'message' => 'An internal server error occurred. Please try again later.',
            ];

            if (defined('APP_DEBUG') && APP_DEBUG) {
                $payload['debug'] = [
                    'message'   => $e->getMessage(),
                    'exception' => get_class($e),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                    'trace'     => explode("\n", $e->getTraceAsString()),
                ];
            }

            return Response::json($payload, 500);
        }
    }
}
