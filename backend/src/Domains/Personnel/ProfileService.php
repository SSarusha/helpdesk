<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use InvalidArgumentException;
use RuntimeException;

class ProfileService
{
    private UserRepository $userRepository;
    private string $uploadDirectory;

    public function __construct(UserRepository $userRepository, ?string $uploadDirectory = null)
    {
        $this->userRepository = $userRepository;
        if ($uploadDirectory === null) {
            $uploadDirectory = self::resolveUploadDirectory();
        }
        $this->uploadDirectory = $uploadDirectory;
    }

    private static function resolveUploadDirectory(): string
    {
        $directories = [];
        $configuredDirectory = getenv('SLR_PROFILE_UPLOAD_DIR');
        if ($configuredDirectory !== false && trim($configuredDirectory) !== '') {
            $directories[] = trim($configuredDirectory);
        }

        $directories[] = dirname(__DIR__, 5)
            . DIRECTORY_SEPARATOR . 'slr-ict-private-uploads'
            . DIRECTORY_SEPARATOR . 'profile-pictures';

        $storageDirectory = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'storage';
        $directories[] = $storageDirectory . DIRECTORY_SEPARATOR . 'profile-pictures';

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                @mkdir($directory, 0700, true);
            }
            if (!self::isDirectoryWritable($directory)) {
                continue;
            }

            if (strpos($directory, $storageDirectory . DIRECTORY_SEPARATOR) === 0) {
                $htaccess = $storageDirectory . DIRECTORY_SEPARATOR . '.htaccess';
                if (!file_exists($htaccess) && @file_put_contents($htaccess, "Deny from all\n") === false) {
                    continue;
                }
            }

            return realpath($directory) ?: $directory;
        }

        throw new RuntimeException('Could not create or access a writable private profile image directory.');
    }

    private static function isDirectoryWritable(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }

        $probe = $directory . DIRECTORY_SEPARATOR . 'profile_probe_' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($probe, '1') === false) {
            return false;
        }

        @unlink($probe);
        return true;
    }

    public function getProfile(int $userId): array
    {
        $user = $this->userRepository->findProfileById($userId);
        if ($user === null) {
            throw new InvalidArgumentException('User account not found.');
        }

        return [
            'user_id' => (int) $user['user_id'],
            'full_name' => (string) $user['full_name'],
            'username' => (string) $user['username'],
            'email' => (string) $user['email'],
            'role_name' => (string) $user['role_name'],
            'unit_name' => (string) $user['unit_name'],
            'profile_picture' => $user['profile_picture_path'] !== null,
        ];
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $confirmation): void
    {
        if ($currentPassword === '') {
            throw new InvalidArgumentException('Enter your current password.');
        }
        $this->validateNewPassword($newPassword, $confirmation);

        $currentHash = $this->userRepository->getPasswordHash($userId);
        if ($currentHash === null || !password_verify($currentPassword, $currentHash)) {
            throw new InvalidArgumentException('Your current password is incorrect.');
        }

        $this->userRepository->updatePasswordHash(
            $userId,
            password_hash($newPassword, PASSWORD_DEFAULT)
        );
    }

    public function saveProfilePicture(int $userId, array $upload): void
    {
        if (!isset($upload['error']) || is_array($upload['error'])) {
            throw new InvalidArgumentException('Select a valid image file.');
        }
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $message = $upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE
                ? 'Profile images must be no larger than 2 MB.'
                : 'The profile image could not be uploaded.';
            throw new InvalidArgumentException($message);
        }

        $temporaryPath = (string) ($upload['tmp_name'] ?? '');
        $fileSize = (int) ($upload['size'] ?? 0);
        if ($fileSize < 1 || $fileSize > 2 * 1024 * 1024 || !is_uploaded_file($temporaryPath)) {
            throw new InvalidArgumentException('Profile images must be valid files no larger than 2 MB.');
        }

        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($temporaryPath);
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!is_string($mimeType) || !isset($extensions[$mimeType])) {
            throw new InvalidArgumentException('Upload a JPEG, PNG, or WebP image.');
        }

        $imageSize = @getimagesize($temporaryPath);
        if (
            $imageSize === false
            || ($imageSize['mime'] ?? '') !== $mimeType
            || $imageSize[0] > 6000
            || $imageSize[1] > 6000
            || ($imageSize[0] * $imageSize[1]) > 12000000
        ) {
            throw new InvalidArgumentException('The image is invalid or its dimensions are too large.');
        }

        $previousPicture = $this->getProfilePicture($userId);
        if (!is_dir($this->uploadDirectory) && !mkdir($this->uploadDirectory, 0700, true) && !is_dir($this->uploadDirectory)) {
            throw new RuntimeException('Profile image storage could not be initialized.');
        }

        $filename = bin2hex(random_bytes(24)) . '.' . $extensions[$mimeType];
        $destination = $this->uploadDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            throw new RuntimeException('Profile image could not be stored.');
        }
        if (!chmod($destination, 0600)) {
            if (is_file($destination) && !unlink($destination)) {
                error_log('Unable to remove profile image with insecure permissions: ' . $destination);
            }
            throw new RuntimeException('Profile image permissions could not be secured.');
        }

        try {
            $this->userRepository->updateProfilePicturePath($userId, $filename);
        } catch (\Throwable $e) {
            if (is_file($destination) && !unlink($destination)) {
                error_log('Unable to remove unreferenced profile image: ' . $destination);
            }
            throw $e;
        }

        if ($previousPicture !== null && is_file($previousPicture['path']) && !unlink($previousPicture['path'])) {
            error_log('Unable to remove replaced profile image: ' . $previousPicture['path']);
        }
    }

    public function getProfilePicture(int $userId): ?array
    {
        $user = $this->userRepository->findProfileById($userId);
        if ($user === null || !is_string($user['profile_picture_path']) || $user['profile_picture_path'] === '') {
            return null;
        }

        $filename = $user['profile_picture_path'];
        if (!preg_match('/^[a-f0-9]{48}\.(jpg|png|webp)$/', $filename)) {
            throw new RuntimeException('Stored profile image reference is invalid.');
        }

        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $path = $this->uploadDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            return null;
        }

        return [
            'path' => $path,
            'mime_type' => $mimeTypes[$extension],
        ];
    }

    public function deleteProfilePicture(int $userId): void
    {
        $previousPicture = $this->getProfilePicture($userId);
        $this->userRepository->updateProfilePicturePath($userId, null);
        if ($previousPicture !== null && is_file($previousPicture['path']) && !unlink($previousPicture['path'])) {
            error_log('Unable to remove deleted profile image: ' . $previousPicture['path']);
        }
    }

    private function validateNewPassword(string $password, string $confirmation): void
    {
        if (strlen($password) < 8 || strlen($password) > 72) {
            throw new InvalidArgumentException('New password must be between 8 and 72 characters.');
        }
        if (!hash_equals($password, $confirmation)) {
            throw new InvalidArgumentException('The new password confirmation does not match.');
        }
    }
}
