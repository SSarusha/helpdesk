<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Encapsulates the incoming HTTP Request.
 */
class Request
{
    private string $method;
    private string $path;
    private array $headers;
    private array $queryParams;
    private array $body;
    private array $files;

    public function __construct(
        string $method,
        string $path,
        array $headers = [],
        array $queryParams = [],
        array $body = [],
        array $files = []
    ) {
        $this->method = strtoupper($method);
        $this->path = $path;
        $normalizedHeaders = [];
        foreach ($headers as $k => $v) {
            $normalizedHeaders[strtolower((string) $k)] = (string) $v;
        }
        $this->headers = $normalizedHeaders;
        $this->queryParams = $queryParams;
        $this->body = $body;
        $this->files = $files;
    }

    public static function capture(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        // Extract path without query parameters
        $parsedPath = parse_url($uri, PHP_URL_PATH) ?? '/';

        // 1. If Apache/FastCGI provided PATH_INFO, use it
        if (!empty($_SERVER['PATH_INFO'])) {
            $parsedPath = (string) $_SERVER['PATH_INFO'];
        }

        // 2. If path contains /api/, normalize to /api/... regardless of any subfolder or front-controller prefix
        $apiPos = strpos($parsedPath, '/api/');
        if ($apiPos !== false) {
            $parsedPath = substr($parsedPath, $apiPos);
        } else {
            // Strip subfolder or front controller prefixes if directly accessed via /backend/public/index.php
            $backendPos = strpos($parsedPath, '/backend/public');
            if ($backendPos !== false) {
                $parsedPath = substr($parsedPath, $backendPos + strlen('/backend/public'));
            }
            $indexPos = strpos($parsedPath, '/index.php');
            if ($indexPos !== false) {
                $parsedPath = substr($parsedPath, $indexPos + strlen('/index.php'));
            }
        }

        // If path is empty, reset to /
        if ($parsedPath === '' || $parsedPath === false) {
            $parsedPath = '/';
        }

        // Parse headers
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders() ?: [];
        } else {
            foreach ($_SERVER as $key => $value) {
                if (strpos($key, 'HTTP_') === 0) {
                    $headerName = str_replace('_', '-', substr($key, 5));
                    $headers[$headerName] = $value;
                }
            }
        }

        // Normalize headers to lowercase keys for easy lookup
        $normalizedHeaders = [];
        foreach ($headers as $k => $v) {
            $normalizedHeaders[strtolower((string) $k)] = (string) $v;
        }

        // CONTENT_TYPE / CONTENT_LENGTH are NOT prefixed with HTTP_ in $_SERVER and
        // some shared hosts (e.g. InfinityFree) omit them from getallheaders().
        if (!isset($normalizedHeaders['content-type'])) {
            if (!empty($_SERVER['CONTENT_TYPE'])) {
                $normalizedHeaders['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
            } elseif (!empty($_SERVER['HTTP_CONTENT_TYPE'])) {
                $normalizedHeaders['content-type'] = (string) $_SERVER['HTTP_CONTENT_TYPE'];
            }
        }
        if (!isset($normalizedHeaders['content-length']) && !empty($_SERVER['CONTENT_LENGTH'])) {
            $normalizedHeaders['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }

        // Parse body (JSON or form-encoded).
        // Start with $_POST (form / multipart). If it is empty on a write request,
        // try decoding the raw body as JSON regardless of the Content-Type header.
        $body = $_POST;
        if (empty($body) && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $raw = file_get_contents('php://input');
            if ($raw !== false && $raw !== '') {
                $data = json_decode($raw, true);
                if (is_array($data)) {
                    $body = $data;
                }
            }
        }

        return new self(
            $method,
            $parsedPath,
            $normalizedHeaders,
            $_GET,
            $body,
            $_FILES
        );
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getHeader(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    public function getQuery(string $key, $default = null)
    {
        return $this->queryParams[$key] ?? $default;
    }

    public function query(string $key, $default = null)
    {
        return $this->getQuery($key, $default);
    }

    public function getBody(): array
    {
        return $this->body;
    }

    public function get(string $key, $default = null)
    {
        return $this->body[$key] ?? $this->queryParams[$key] ?? $default;
    }

    public function input(string $key, $default = null)
    {
        return $this->get($key, $default);
    }

    public function getFiles(): array
    {
        return $this->files;
    }

    public function getClientIp(): string
    {
        $raw = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ip = trim(explode(',', (string) $raw)[0]);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
    }
}