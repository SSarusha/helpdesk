<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance System
 * Local Development Router for PHP Built-in Server
 * Usage: php -S localhost:8000 router.php
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';

// 1. Route API requests through the root front controller
if (strpos($uri, '/api') === 0 || strpos($uri, '/backend/public') === 0) {
    require __DIR__ . '/index.php';
    return;
}

// 2. Redirect root / and root HTML entry routes to /frontend/
if ($uri === '/' || $uri === '') {
    header('Location: /frontend/index.html');
    return;
}
if ($uri === '/index.html' || $uri === '/login.html') {
    $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
    header('Location: /frontend' . $uri . $qs);
    return;
}

// 3. Serve physical static files (HTML, CSS, JS, Images)
$filePath = __DIR__ . $uri;
if (is_file($filePath)) {
    return false; // Built-in server serves file directly
}

// 4. Return 404 Not Found for unknown routes
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '404 Not Found';
