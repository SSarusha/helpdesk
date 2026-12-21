<?php

declare(strict_types=1);

namespace App\Domains\Auth;

use App\Core\Security\RateLimiter;
use App\Domains\Personnel\UserRepository;

/**
 * Business Logic Service for User Authentication.
 * Validates credentials, checks account status, enforces lockout/throttling, and verifies Bcrypt password hashes.
 */
class AuthService
{
    private UserRepository $userRepository;
    private RateLimiter $rateLimiter;

    public function __construct(UserRepository $userRepository, ?RateLimiter $rateLimiter = null)
    {
        $this->userRepository = $userRepository;
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
     * Authenticate a user by username/email and password with rate limiting and lockout.
     *
     * @param string $identifier Username or email address
     * @param string $password Plaintext password submitted by the user
     * @param string|null $clientIp Client IP address for network-level throttling
     * @return array{success: bool, user?: array<string, mixed>, error?: string}
     */
    public function authenticate(string $identifier, string $password, ?string $clientIp = null): array
    {
        $identifier = trim($identifier);

        // 1. Validation: Ensure required fields are not empty
        if ($identifier === '' || $password === '') {
            return [
                'success' => false,
                'error' => 'Please enter both username and password.',
            ];
        }

        // 2. IP Rate Limiting Check
        if ($clientIp !== null && $clientIp !== '') {
            $ipKey = "ip:{$clientIp}";
            if (!$this->rateLimiter->isAllowed($ipKey, 15, 900)) {
                $remMinutes = max(1, (int) ceil($this->rateLimiter->getRemainingSeconds($ipKey) / 60));
                return [
                    'success' => false,
                    'error' => "Too many failed login attempts from this network. Try again in {$remMinutes} minute(s).",
                ];
            }
        }

        // 3. Lookup: Find user in the database
        $user = $this->userRepository->findByUsernameOrEmail($identifier);

        // Check if existing user account is currently locked
        if ($user !== null && ($user['account_status'] ?? '') === 'locked') {
            $lockedUntil = $user['locked_until'] ?? null;
            if ($lockedUntil !== null && strtotime((string) $lockedUntil) <= time()) {
                // Lockout period has elapsed: automatically unlock
                $this->userRepository->unlockUser((int) $user['user_id']);
                $user['account_status'] = 'active';
                $user['locked_until'] = null;
                $user['failed_login_attempts'] = 0;
            } else {
                $remMinutes = $lockedUntil !== null
                    ? max(1, (int) ceil((strtotime((string) $lockedUntil) - time()) / 60))
                    : 15;
                return [
                    'success' => false,
                    'error' => "Account is locked due to too many failed attempts. Try again in {$remMinutes} minute(s) or contact an Administrator.",
                ];
            }
        }

        if ($user !== null && ($user['account_status'] ?? '') === 'inactive') {
            return [
                'success' => false,
                'error' => 'This account is currently inactive. Please contact the System Administrator.',
            ];
        }

        // Security best practice: Prevent username enumeration via timing attacks
        $dummyHash = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012';
        $hashToVerify = $user !== null ? (string) $user['password_hash'] : $dummyHash;
        $isPasswordValid = password_verify($password, $hashToVerify);

        if ($user === null || !$isPasswordValid) {
            // Record failure on client IP
            if ($clientIp !== null && $clientIp !== '') {
                $this->rateLimiter->hit("ip:{$clientIp}", 900);
            }

            // Track failed attempts on existing account
            if ($user !== null) {
                $attempts = $this->userRepository->incrementFailedLogins((int) $user['user_id']);
                if ($attempts >= 5) {
                    return [
                        'success' => false,
                        'error' => 'Account locked for 15 minutes due to 5 consecutive failed login attempts. Contact an Administrator or wait before retrying.',
                    ];
                }
                $remaining = 5 - $attempts;
                return [
                    'success' => false,
                    'error' => "Invalid username or password. {$remaining} attempt(s) remaining before account lockout.",
                ];
            }

            return [
                'success' => false,
                'error' => 'Invalid username or password.',
            ];
        }

        // On successful authentication:
        $this->userRepository->resetFailedLogins((int) $user['user_id']);
        if ($clientIp !== null && $clientIp !== '') {
            $this->rateLimiter->clear("ip:{$clientIp}");
        }

        if ($user['account_status'] !== 'active') {
            $status = htmlspecialchars($user['account_status'], ENT_QUOTES, 'UTF-8');
            return [
                'success' => false,
                'error' => "This account is currently {$status}. Please contact the System Administrator.",
            ];
        }

        // Sanitize: Strip sensitive password hash before returning user identity
        unset($user['password_hash']);

        return [
            'success' => true,
            'user' => $user,
        ];
    }
}
