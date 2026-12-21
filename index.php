<?php

declare(strict_types=1);

/**
 * Sri Lanka Railways ICT Support & Maintenance Management System
 * Root Front Controller
 */

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($requestPath) && preg_match('~(?:^|/)api(?:/|$)~', $requestPath) === 1) {
	require __DIR__ . '/backend/public/index.php';
	exit;
}

header('Location: frontend/index.html');
exit;

