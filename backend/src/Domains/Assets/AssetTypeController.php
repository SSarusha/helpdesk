<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use Throwable;
/**
 * Shared controller for active hardware asset categories.
 */
class AssetTypeController
{
    private AssetService $assetService;
    public function __construct(?AssetService $assetService = null)
    {
        if ($assetService !== null) {
            $this->assetService = $assetService;
        } else {
            $db = Database::getConnection();
            $repo = new AssetRepository($db);
            $this->assetService = new AssetService($repo, $db);
        }
    }
    /**
     * GET /api/asset-types
     * Returns list of active asset types.
     */
    public function handleGetAssetTypes(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            $types = $this->assetService->getActiveAssetTypes();
            return Response::json([
                'status' => 'success',
                'asset_types' => $types,
            ]);
        } catch (Throwable $e) {
            error_log('Get Asset Types Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to retrieve asset types.'], 500);
        }
    }
}
