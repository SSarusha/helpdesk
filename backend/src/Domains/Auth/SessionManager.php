<?php

declare(strict_types=1);

namespace App\Domains\Auth;

use App\Core\Session;

/** Backward-compatible facade for the single Core session lifecycle. */
final class SessionManager
{
    public static function start(): void { Session::start(); }
    public static function login(array $user): void { Session::login($user); }
    public static function logout(): void { Session::logout(); }
    public static function getUser(): ?array { return Session::getCurrentUser(); }
    public static function isLoggedIn(): bool { return Session::getCurrentUser() !== null; }
    public static function getCsrfToken(): string { return Session::getCsrfToken(); }
    public static function validateCsrfToken(?string $submittedToken): bool
    {
        return Session::verifyCsrfToken($submittedToken);
    }

    public static function requireRole(string ...$allowedRoles): array
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            header('Location: /login.html');
            exit;
        }
        if ($allowedRoles !== [] && !in_array((string) ($user['role_name'] ?? ''), $allowedRoles, true)) {
            http_response_code(403);
            exit('Forbidden');
        }
        return $user;
    }
}
