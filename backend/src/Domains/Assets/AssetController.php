<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
/**
 * Controller handling AO/BO (SYSTEM_USER) asset lookup and local asset registration within their assigned unit.
 */
class AssetController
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
     * GET /api/assets
     * Returns assets registered within the officer's organizational unit.
     */
    public function handleGetAssets(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (!in_array(($user['role_name'] ?? ''), ['SYSTEM_USER', 'SUBJECT'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This feature is available to department staff accounts only.'], 403);
        }
        $orgUnitId = (int) $user['org_unit_id'];
        $search = trim((string) $request->getQuery('search', ''));
        $limit = max(1, min(100, (int) $request->getQuery('limit', 100)));
        $offset = max(0, (int) $request->getQuery('offset', 0));
        try {
            $includeTemporaryLoans = ($user['role_name'] ?? '') === 'SYSTEM_USER'
                && (string) $request->getQuery('include_temporary', '0') === '1';
            $result = $this->assetService->searchAssets(
                $orgUnitId,
                $search,
                $limit,
                $offset,
                $includeTemporaryLoans
            );
            return Response::json([
                'status' => 'success',
                'assets' => $result['assets'],
                'has_more' => $result['has_more'],
                'total_count' => count($result['assets']),
            ]);
        } catch (Throwable $e) {
            error_log('Get Assets Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to retrieve assets.'], 500);
        }
    }
    /**
     * GET /api/assets/detail
     * Returns an asset dossier only within the caller's organizational unit.
     */
    public function handleGetAssetDetail(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (!in_array(($user['role_name'] ?? ''), ['SYSTEM_USER', 'SUBJECT'], true)) {
            return Response::json(['status' => 'error', 'message' => 'This feature is available to department staff accounts only.'], 403);
        }
        $assetId = filter_var($request->getQuery('id'), FILTER_VALIDATE_INT);
        if ($assetId === false || $assetId < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid asset ID is required.'], 400);
        }
        try {
            $detail = $this->assetService->getAssetDetail(
                (int) $assetId,
                (int) $user['org_unit_id'],
                ($user['role_name'] ?? '') === 'SYSTEM_USER'
            );
            if ($detail === null) {
                return Response::json(['status' => 'error', 'message' => 'Asset not found in your organization unit.'], 404);
            }
            return Response::json(['status' => 'success'] + $detail);
        } catch (Throwable $e) {
            error_log('Get Scoped Asset Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to retrieve asset details.'], 500);
        }
    }
    /**
     * POST /api/assets
     * Registers a new asset in the officer's assigned operating unit.
     */
    public function handleCreateAsset(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (!in_array(($user['role_name'] ?? ''), ['SYSTEM_USER', 'SUBJECT'], true)) {
            return Response::json(['status' => 'error', 'message' => 'Asset registration is available to department staff accounts only.'], 403);
        }
        $userId = (int) $user['user_id'];
        $orgUnitId = (int) $user['org_unit_id'];
        $assetTypeId = (int) $request->get('asset_type_id', 0);
        $serialNumber = trim((string) $request->get('serial_number', ''));
        $manufacturer = trim((string) $request->get('manufacturer', ''));
        $model = trim((string) $request->get('model', ''));
        $description = trim((string) $request->get('description', ''));
        $registrationFields = [
            'purchasing_date' => $request->get('purchasing_date'),
            'warranty_period_months' => $request->get('warranty_period_months'),
            'warranty_period_value' => $request->get('warranty_period_value'),
            'warranty_period_unit' => $request->get('warranty_period_unit'),
            'branch_received_date' => $request->get('branch_received_date'),
            'warranty_expiry_date' => $request->get('warranty_expiry_date'),
            'ram_gb' => $request->get('ram_gb'),
            'ram_ddr' => $request->get('ram_ddr'),
            'processor_type' => $request->get('processor_type'),
            'processor_generation' => $request->get('processor_generation'),
            'storage_type' => $request->get('storage_type'),
            'storage_capacity_gb' => $request->get('storage_capacity_gb'),
            'storage_drives' => $request->get('storage_drives'),
            'desk_group_id' => $request->get('desk_group_id'),
            'desk_group_name' => $request->get('desk_group_name'),
            'printer_color_mode' => $request->get('printer_color_mode'),
            'printer_duplex' => $request->get('printer_duplex'),
            'current_condition' => $request->get('current_condition', 'working'),
        ];
        if ($assetTypeId <= 0 || $serialNumber === '') {
            return Response::json([
                'status' => 'error',
                'message' => 'Asset type and serial number are required.',
            ], 400);
        }
        try {
            $files = $request->getFiles();
            $result = $this->assetService->registerAsset($orgUnitId, $userId, array_merge([
                'asset_type_id' => $assetTypeId,
                'serial_number' => $serialNumber,
                'manufacturer' => $manufacturer,
                'model' => $model,
                'description' => $description,
            ], $registrationFields), $files['asset_photo'] ?? null);
            return Response::json([
                'status' => $result['status'],
                'message' => $result['message'],
                'asset_id' => $result['asset_id'],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Create Asset Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to register asset.'], 500);
        }
    }

    public function handleUpdateAsset(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (($user['role_name'] ?? '') !== 'SYSTEM_USER') {
            return Response::json(['status' => 'error', 'message' => 'This feature is available to SYSTEM_USER accounts only.'], 403);
        }
        try {
            $result = $this->assetService->updateAsset(
                (int) $request->input('asset_id', 0),
                (int) $user['org_unit_id'],
                (int) $user['user_id'],
                $request->getBody(),
                $request->getFiles()['asset_photo'] ?? null
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Update Asset Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update asset.'], 500);
        }
    }

    public function handleDeleteAsset(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (($user['role_name'] ?? '') !== 'SYSTEM_USER') {
            return Response::json(['status' => 'error', 'message' => 'This feature is available to SYSTEM_USER accounts only.'], 403);
        }
        try {
            $result = $this->assetService->deleteAsset(
                (int) $request->input('asset_id', 0),
                (int) $user['org_unit_id']
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Delete Asset Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete asset.'], 500);
        }
    }
}
