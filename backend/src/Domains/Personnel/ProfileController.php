<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

class ProfileController
{
    private ProfileService $profileService;

    public function __construct(?ProfileService $profileService = null)
    {
        if ($profileService !== null) {
            $this->profileService = $profileService;
            return;
        }

        $this->profileService = new ProfileService(new UserRepository(Database::getConnection()));
    }

    public function handleGetProfile(Request $request): Response
    {
        try {
            return Response::json([
                'status' => 'success',
                'profile' => $this->profileService->getProfile($this->currentUserId()),
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            error_log('Get Profile Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load your profile.'], 500);
        }
    }

    public function handleChangePassword(Request $request): Response
    {
        try {
            $this->profileService->changePassword(
                $this->currentUserId(),
                (string) $request->input('current_password', ''),
                (string) $request->input('new_password', ''),
                (string) $request->input('confirm_password', '')
            );
            return Response::json([
                'status' => 'success',
                'message' => 'Your password has been changed. Sign in again on other devices.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Change Profile Password Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to change your password.'], 500);
        }
    }

    public function handleUploadProfilePhoto(Request $request): Response
    {
        try {
            $files = $request->getFiles();
            $this->profileService->saveProfilePicture(
                $this->currentUserId(),
                $files['profile_picture'] ?? []
            );
            return Response::json([
                'status' => 'success',
                'message' => 'Profile picture updated.',
                'profile_picture' => true,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Upload Profile Picture Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to save your profile picture.'], 500);
        }
    }

    public function handleGetProfilePhoto(Request $request): Response
    {
        try {
            $photo = $this->profileService->getProfilePicture($this->currentUserId());
            if ($photo === null) {
                return Response::json(['status' => 'error', 'message' => 'Profile picture not found.'], 404);
            }

            $contents = file_get_contents($photo['path']);
            if ($contents === false) {
                throw new \RuntimeException('Profile picture could not be read.');
            }

            return new Response(200, [
                'Content-Type' => $photo['mime_type'],
                'Content-Length' => (string) strlen($contents),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ], $contents);
        } catch (Throwable $e) {
            error_log('Get Profile Picture Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load your profile picture.'], 500);
        }
    }

    public function handleDeleteProfilePhoto(Request $request): Response
    {
        try {
            $this->profileService->deleteProfilePicture($this->currentUserId());
            return Response::json([
                'status' => 'success',
                'message' => 'Profile picture removed.',
                'profile_picture' => false,
            ]);
        } catch (Throwable $e) {
            error_log('Delete Profile Picture Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to remove your profile picture.'], 500);
        }
    }

    private function currentUserId(): int
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Authenticated user is unavailable.');
        }
        return (int) $user['user_id'];
    }
}
