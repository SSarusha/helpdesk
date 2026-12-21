<?php

declare(strict_types=1);

namespace App\Domains\Assets;

use InvalidArgumentException;
use RuntimeException;

class AssetPhotoService
{
    private string $uploadDirectory;

    public function __construct(?string $uploadDirectory = null)
    {
        $this->uploadDirectory = $uploadDirectory ?? self::resolveUploadDirectory();
    }

    private static function resolveUploadDirectory(): string
    {
        $configuredDirectory = getenv('SLR_ASSET_UPLOAD_DIR');
        if ($configuredDirectory !== false && trim($configuredDirectory) !== '') {
            return trim($configuredDirectory);
        }

        return dirname(__DIR__, 6)
            . DIRECTORY_SEPARATOR . 'slr-ict-private-uploads'
            . DIRECTORY_SEPARATOR . 'asset-photos';
    }

    public function storeUpload(?array $upload): ?string
    {
        if ($upload === null) {
            return null;
        }
        if (!isset($upload['error']) || is_array($upload['error'])) {
            throw new InvalidArgumentException('Select a valid asset photo.');
        }
        if ($upload['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $message = $upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE
                ? 'Asset photos must be no larger than 2 MB.'
                : 'The asset photo could not be uploaded.';
            throw new InvalidArgumentException($message);
        }

        $temporaryPath = (string) ($upload['tmp_name'] ?? '');
        $fileSize = (int) ($upload['size'] ?? 0);
        if ($fileSize < 1 || $fileSize > 2 * 1024 * 1024 || !is_uploaded_file($temporaryPath)) {
            throw new InvalidArgumentException('Asset photos must be valid files no larger than 2 MB.');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!is_string($mimeType) || !isset($extensions[$mimeType])) {
            throw new InvalidArgumentException('Upload a JPEG, PNG, or WebP asset photo.');
        }

        $imageSize = @getimagesize($temporaryPath);
        if (
            $imageSize === false
            || ($imageSize['mime'] ?? '') !== $mimeType
            || $imageSize[0] > 6000
            || $imageSize[1] > 6000
            || ($imageSize[0] * $imageSize[1]) > 12000000
        ) {
            throw new InvalidArgumentException('The asset photo is invalid or its dimensions are too large.');
        }

        if (!is_dir($this->uploadDirectory) && !mkdir($this->uploadDirectory, 0700, true) && !is_dir($this->uploadDirectory)) {
            throw new RuntimeException('Private asset photo storage could not be initialized.');
        }

        $filename = bin2hex(random_bytes(24)) . '.' . $extensions[$mimeType];
        $destination = $this->uploadDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            throw new RuntimeException('Asset photo could not be stored.');
        }
        if (!chmod($destination, 0600)) {
            if (is_file($destination) && !unlink($destination)) {
                error_log('Unable to remove asset photo with insecure permissions: ' . $destination);
            }
            throw new RuntimeException('Asset photo permissions could not be secured.');
        }

        return $filename;
    }

    public function getPhoto(?string $filename): ?array
    {
        if ($filename === null || $filename === '') {
            return null;
        }
        if (!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/', $filename)) {
            throw new RuntimeException('Stored asset photo reference is invalid.');
        }

        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        $path = $this->uploadDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            return null;
        }

        return [
            'path' => $path,
            'mime_type' => $mimeTypes[pathinfo($filename, PATHINFO_EXTENSION)],
        ];
    }

    public function deletePhoto(?string $filename): void
    {
        if ($filename === null || $filename === '') {
            return;
        }
        if (!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/', $filename)) {
            error_log('Unable to remove asset photo with invalid stored reference.');
            return;
        }

        $path = $this->uploadDirectory . DIRECTORY_SEPARATOR . $filename;
        if (is_file($path) && !unlink($path)) {
            error_log('Unable to remove asset photo: ' . $path);
        }
    }
}
