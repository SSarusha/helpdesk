<?php

declare(strict_types=1);

namespace App\Core;

use App\Domains\Auth\AuthTokenRepository;
use App\Domains\Personnel\UserRepository;
use RuntimeException;
use Throwable;

/**
 * Manages HTTP session lifecycle and CSRF token protection.
 */
class Session
{
    public const SESSION_USER_KEY = 'auth_user';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (!headers_sent()) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => self::isSecureRequest(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if (@session_start()) {
            return;
        }

        // Fall back to a writable storage directory if the host's default session.save_path is inaccessible.
        if (!headers_sent() && ini_get('session.save_handler') === 'files') {
            $previousSavePath = (string) session_save_path();
            foreach (self::fallbackSessionDirs() as $dir) {
                if ($dir === $previousSavePath || (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir))) {
                    continue;
                }
                session_save_path($dir);
                if (@session_start()) {
                    return;
                }
            }
            session_save_path($previousSavePath);
        }

        if (!headers_sent()) {
            $lastError = error_get_last();
            error_log('Session start failed: ' . ($lastError['message'] ?? 'unknown error'));
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    /**
     * @param mixed $value
     */
    public static function set(string $key, $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => !empty($params['samesite']) ? $params['samesite'] : 'Lax',
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_destroy();
        }
    }

    public static function getCsrfToken(): string
    {
        self::start();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(?string $token): bool
    {
        self::start();
        $stored = $_SESSION['csrf_token'] ?? null;
        if (!is_string($stored) || !is_string($token) || $token === '') {
            return false;
        }
        return hash_equals($stored, $token);
    }

    public static function getCurrentUser(): ?array
    {
        self::start();

        $sessionUser = $_SESSION[self::SESSION_USER_KEY] ?? $_SESSION['user'] ?? null;
        $userId = is_array($sessionUser) ? (int) ($sessionUser['user_id'] ?? 0) : 0;
        if ($userId > 0) {
            try {
                $user = (new UserRepository(Database::getConnection()))->findById($userId);
                if ($user !== null && ($user['account_status'] ?? '') === 'active') {
                    unset($user['password_hash']);
                    $_SESSION['user_id'] = $userId;
                    $_SESSION[self::SESSION_USER_KEY] = $user;
                    $_SESSION['user'] = $user;
                    return $user;
                }
            } catch (Throwable $e) {
                error_log('Session identity refresh failed: ' . $e->getMessage());
                return null;
            }

            self::revokeCurrentToken();
            self::destroy();
            return null;
        }

        $rawToken = $_COOKIE['auth_token'] ?? '';
        if (is_string($rawToken) && $rawToken !== '') {
            try {
                $db = Database::getConnection();
                $token = (new AuthTokenRepository($db))->findActiveToken(hash('sha256', $rawToken));
                if ($token !== null) {
                    $user = (new UserRepository($db))->findById((int) $token['user_id']);
                    if ($user !== null && ($user['account_status'] ?? '') === 'active') {
                        unset($user['password_hash']);
                        if (!headers_sent()) {
                            session_regenerate_id(true);
                        }
                        $_SESSION['user_id'] = (int) $user['user_id'];
                        $_SESSION[self::SESSION_USER_KEY] = $user;
                        $_SESSION['user'] = $user;
                        self::getCsrfToken();
                        return $user;
                    }
                }
            } catch (Throwable $e) {
                error_log('Persistent session recovery failed: ' . $e->getMessage());
                return null;
            }
        }

        return null;
    }

    public static function login(array $user): void
    {
        // Revoke any previous persistent token without emitting a conflicting cookie deletion header.
        self::revokeCurrentToken(false);
        self::start();

        if (PHP_SAPI !== 'cli' && !headers_sent() && session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Unable to initialize PHP session storage.');
        }

        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            if (!@session_regenerate_id(true)) {
                @session_regenerate_id(false);
            }
        }

        unset($user['password_hash']);
        $_SESSION['user_id'] = (int) $user['user_id'];
        $_SESSION[self::SESSION_USER_KEY] = $user;
        $_SESSION['user'] = $user;
        self::getCsrfToken();
    }

    public static function logout(): void
    {
        self::revokeCurrentToken(true);
        self::destroy();
    }

    private static function revokeCurrentToken(bool $clearCookie = true): void
    {
        $rawToken = $_COOKIE['auth_token'] ?? '';
        if (is_string($rawToken) && $rawToken !== '') {
            try {
                (new AuthTokenRepository(Database::getConnection()))->revokeToken(hash('sha256', $rawToken));
            } catch (Throwable $e) {
                error_log('Auth token revocation failed: ' . $e->getMessage());
            }
        }

        if ($clearCookie && !headers_sent()) {
            setcookie('auth_token', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => self::isSecureRequest(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE['auth_token']);
    }

    public static function isSecureRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        if (strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') {
            return true;
        }

        $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($forwardedProto === 'https') {
            return true;
        }

        return strtolower((string) ($_SERVER['HTTP_FRONT_END_HTTPS'] ?? '')) === 'on';
    }

    /**
     * @return string[]
     */
    private static function fallbackSessionDirs(): array
    {
        $dirs = [];
        if (defined('STORAGE_PATH')) {
            $dirs[] = STORAGE_PATH . '/sessions';
        }
        $dirs[] = sys_get_temp_dir() . '/slr_helpdesk_sessions';
        return $dirs;
    }
}
