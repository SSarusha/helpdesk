<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Backend Bootstrap File
 */

// Root path constants
define('BACKEND_ROOT', __DIR__);
define('STORAGE_PATH', __DIR__ . '/storage');

// Load environment configuration (.env.local or .env)
$loadEnvFile = static function (string $path): void {
    if (!file_exists($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strncmp($line, '#', 1) === 0) {
            continue;
        }
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $key = trim($parts[0]);
            $val = trim($parts[1]);
            $len = strlen($val);
            if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
                $val = substr($val, 1, -1);
            }
            if (getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }
};

$loadEnvFile(__DIR__ . '/.env.local');
$loadEnvFile(__DIR__ . '/.env');
$loadEnvFile(dirname(__DIR__) . '/.env');

// Set application default timezone (Sri Lanka Standard Time UTC+05:30)
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Colombo');

// Determine debug state (defaults to false in production)
$debugVal = getenv('APP_DEBUG');
$appDebug = $debugVal !== false ? filter_var($debugVal, FILTER_VALIDATE_BOOLEAN) : false;
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', $appDebug);
}

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('log_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// Basic PSR-4 autoloader for App\
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// Configure session parameters securely
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
}

// PHP 7.4 compatibility polyfills for PHP 8+ built-in functions
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '' || $needle === $haystack) {
            return true;
        }
        if ($haystack === '') {
            return false;
        }
        $needleLength = strlen($needle);
        return $needleLength <= strlen($haystack) && substr_compare($haystack, $needle, -$needleLength) === 0;
    }
}

if (!function_exists('get_debug_type')) {
    function get_debug_type($value): string
    {
        switch (true) {
            case null === $value: return 'null';
            case is_bool($value): return 'bool';
            case is_string($value): return 'string';
            case is_array($value): return 'array';
            case is_int($value): return 'int';
            case is_float($value): return 'float';
            case is_object($value): return get_class($value);
            case is_resource($value): return 'resource (' . get_resource_type($value) . ')';
            default: return 'unknown';
        }
    }
}

if (!function_exists('array_is_list')) {
    function array_is_list(array $array): bool
    {
        if ($array === []) {
            return true;
        }
        $currentKey = 0;
        foreach ($array as $key => $val) {
            if ($key !== $currentKey++) {
                return false;
            }
        }
        return true;
    }
}

