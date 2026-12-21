<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Encapsulates the outgoing HTTP Response.
 */
class Response
{
    private int $statusCode;
    private array $headers;
    private string $content;

    public function __construct(int $statusCode = 200, array $headers = [], string $content = '')
    {
        $this->statusCode = $statusCode;
        $this->headers = $headers;
        $this->content = $content;
    }

    public static function getSecurityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-XSS-Protection' => '1; mode=block',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
    }

    public static function json(array $data, int $statusCode = 200, array $headers = []): self
    {
        $defaultHeaders = array_merge([
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ], self::getSecurityHeaders());

        $mergedHeaders = array_merge($defaultHeaders, $headers);
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new self($statusCode, $mergedHeaders, $json ?: '{}');
    }

    public static function text(string $content, int $statusCode = 200, array $headers = []): self
    {
        $defaultHeaders = array_merge([
            'Content-Type' => 'text/plain; charset=utf-8',
        ], self::getSecurityHeaders());
        return new self($statusCode, array_merge($defaultHeaders, $headers), $content);
    }

    public static function file(string $filePath, string $mimeType, ?string $downloadName = null): self
    {
        if (!file_exists($filePath)) {
            return self::json(['status' => 'error', 'message' => 'File not found.'], 404);
        }

        $headers = array_merge([
            'Content-Type' => $mimeType,
            'Content-Length' => (string) filesize($filePath),
            'Cache-Control' => 'private, max-age=3600',
        ], self::getSecurityHeaders());

        if ($downloadName !== null) {
            $headers['Content-Disposition'] = sprintf('inline; filename="%s"', basename($downloadName));
        }

        return new self(200, $headers, file_get_contents($filePath) ?: '');
    }

    public function send(): void
    {
        http_response_code($this->statusCode);

        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}", true);
        }

        echo $this->content;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getContent(): string
    {
        return $this->content;
    }
}
