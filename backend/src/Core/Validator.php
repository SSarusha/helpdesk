<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Validates incoming request payloads.
 */
class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function make(array $data): self
    {
        return new self($data);
    }

    public function required(string $field, string $message): self
    {
        $val = $this->data[$field] ?? null;
        if ($val === null || (is_string($val) && trim($val) === '')) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function maxLength(string $field, int $max, string $message): self
    {
        $val = $this->data[$field] ?? '';
        if (is_string($val) && mb_strlen($val) > $max) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function inArray(string $field, array $allowed, string $message): self
    {
        $val = $this->data[$field] ?? null;
        if ($val !== null && !in_array($val, $allowed, true)) {
            $this->errors[$field] = $message;
        }
        return $this;
    }

    public function passes(): bool
    {
        return empty($this->errors);
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function getFirstError(): ?string
    {
        return reset($this->errors) ?: null;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
