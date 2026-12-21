<?php

declare(strict_types=1);

namespace App\Domains\Assets;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Throwable;

class AssetPhotoController
{
    private AssetRepository $assetRepository;
    private AssetPhotoService $assetPhotoService;

    public function __construct(
        ?AssetRepository $assetRepository = null,
        ?AssetPhotoService $assetPhotoService = null
    ) {
        if ($assetRepository === null) {
            $assetRepository = new AssetRepository(Database::getConnection());
        }
        $this->assetRepository = $assetRepository;
        $this->assetPhotoService = $assetPhotoService ?? new AssetPhotoService();
    }

    public function handleGetAssetPhoto(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN', 'TECHNICIAN'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This feature is not available to your account.'], 403);
        }
        $organizationUnitId = in_array($role, ['SYSTEM_USER', 'SUBJECT'], true)
            ? (int) ($user['org_unit_id'] ?? 0)
            : null;
        if ($organizationUnitId !== null && $organizationUnitId < 1) {
            return Response::json(['status' => 'error', 'message' => 'Asset not found.'], 404);
        }

        $assetId = filter_var($request->getQuery('id'), FILTER_VALIDATE_INT);
        if ($assetId === false || $assetId < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid asset ID is required.'], 400);
        }

        try {
            $filename = $this->assetRepository->findAssetPhotoFilename((int) $assetId, $organizationUnitId);
            $photo = $this->assetPhotoService->getPhoto($filename);
            if ($photo === null) {
                return Response::json(['status' => 'error', 'message' => 'Asset photo not found.'], 404);
            }

            $contents = file_get_contents($photo['path']);
            if ($contents === false) {
                throw new \RuntimeException('Asset photo could not be read.');
            }

            return new Response(200, [
                'Content-Type' => $photo['mime_type'],
                'Content-Length' => (string) strlen($contents),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ], $contents);
        } catch (Throwable $e) {
            error_log('Get Asset Photo Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load the asset photo.'], 500);
        }
    }
}
