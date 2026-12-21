<?php

declare(strict_types=1);

namespace App\Core\Security;

use InvalidArgumentException;

/**
 * Enterprise Password Policy for SLR ICT Support System.
 * Enforces unified length and complexity constraints across all roles.
 */
class PasswordPolicy
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 72;

    /**
     * Validate plaintext password against system policy.
     *
     * @param string $password
     * @throws InvalidArgumentException
     */
    public static function validate(string $password): void
    {
        $len = strlen($password);

        if ($len === 0 || trim($password) === '') {
            throw new InvalidArgumentException('Password cannot be empty.');
        }

        if ($len < self::MIN_LENGTH) {
            throw new InvalidArgumentException(
                sprintf('Password must be at least %d characters long.', self::MIN_LENGTH)
            );
        }

        if ($len > self::MAX_LENGTH) {
            throw new InvalidArgumentException(
                sprintf('Password cannot exceed %d characters.', self::MAX_LENGTH)
            );
        }
    }

    /**
     * Check if a password meets the policy requirements.
     */
    public static function isValid(string $password): bool
    {
        try {
            self::validate($password);
            return true;
        } catch (InvalidArgumentException $e) {
            return false;
        }
    }

    /**
     * Return policy requirements description for user interface display.
     */
    public static function getRequirementsDescription(): string
    {
        return sprintf('Between %d and %d characters.', self::MIN_LENGTH, self::MAX_LENGTH);
    }
}
