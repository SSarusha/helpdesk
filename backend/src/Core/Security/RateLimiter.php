<?php

declare(strict_types=1);

namespace App\Core\Security;

/**
 * File-based Rate Limiter for IP and endpoint throttling.
 * Safely persists attempt counters with automatic expiry cleanup.
 */
class RateLimiter
{
    private string $storageDir;

    public function __construct(?string $storageDir = null)
    {
        $this->storageDir = $storageDir ?? (defined('STORAGE_PATH') ? STORAGE_PATH . '/cache/rate_limits' : sys_get_temp_dir() . '/rate_limits');
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0755, true);
        }
    }

    private function getFilePath(string $key): string
    {
        $safeKey = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key);
        return $this->storageDir . '/' . md5($safeKey) . '.json';
    }

    /**
     * Check if key has exceeded max attempts.
     */
    public function isAllowed(string $key, int $maxAttempts = 15, int $decaySeconds = 900): bool
    {
        $data = $this->read($key);
        if ($data === null) {
            return true;
        }

        if (time() > $data['expires_at']) {
            $this->clear($key);
            return true;
        }

        return $data['attempts'] < $maxAttempts;
    }

    /**
     * Increment attempts for key. Returns new attempt count.
     */
    public function hit(string $key, int $decaySeconds = 900): int
    {
        $data = $this->read($key);
        $now = time();

        if ($data === null || $now > $data['expires_at']) {
            $data = [
                'attempts' => 1,
                'expires_at' => $now + $decaySeconds,
            ];
        } else {
            $data['attempts']++;
        }

        $this->write($key, $data);
        return $data['attempts'];
    }

    /**
     * Clear attempts for key.
     */
    public function clear(string $key): void
    {
        $filePath = $this->getFilePath($key);
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * Return remaining seconds until lock expires.
     */
    public function getRemainingSeconds(string $key): int
    {
        $data = $this->read($key);
        if ($data === null) {
            return 0;
        }
        return max(0, $data['expires_at'] - time());
    }

    private function read(string $key): ?array
    {
        $filePath = $this->getFilePath($key);
        if (!file_exists($filePath)) {
            return null;
        }

        $content = @file_get_contents($filePath);
        if ($content === false || $content === '') {
            return null;
        }

        $data = json_decode($content, true);
        return is_array($data) ? $data : null;
    }

    private function write(string $key, array $data): void
    {
        $filePath = $this->getFilePath($key);
        @file_put_contents($filePath, json_encode($data), LOCK_EX);
    }
}
