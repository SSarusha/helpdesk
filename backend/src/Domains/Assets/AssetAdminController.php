<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Personnel\UserAdminRepository;
use InvalidArgumentException;
use Throwable;
/**
 * Controller handling Admin hardware asset catalog, registration, lifecycle updates, and history inspection.
 */
class AssetAdminController
{
    private AssetAdminService $assetAdminService;
    public function __construct(?AssetAdminService $assetAdminService = null)
    {
        if ($assetAdminService !== null) {
            $this->assetAdminService = $assetAdminService;
        } else {
            $db = Database::getConnection();
            $assetRepo = new AssetAdminRepository($db);
            $userRepo = new UserAdminRepository($db);
            $this->assetAdminService = new AssetAdminService($assetRepo, $userRepo);
        }
    }
    /**
     * GET /api/admin/assets
     * Returns global assets registry across all railway operating units.
     */
    public function handleGetAssets(Request $request): Response
    {
        try {
            $search = (string) $request->query('search', '');
            $condition = (string) $request->query('condition', 'all');
            $lifecycle = (string) $request->query('lifecycle', 'all');
            $departmentId = max((int) $request->query('department_id', 0), 0);
            $branchId = max((int) $request->query('branch_id', 0), 0);
            $orgUnitId = max((int) $request->query('org_unit_id', 0), 0);
            if ($departmentId === 0 && $branchId === 0 && $orgUnitId > 0) {
                $departmentId = $orgUnitId;
            }
            $limit = min(max((int) $request->query('limit', 50), 1), 100);
            $offset = max((int) $request->query('offset', 0), 0);
            $result = $this->assetAdminService->getAllAssets(
                $search,
                $condition,
                $lifecycle,
                $limit,
                $offset,
                $departmentId,
                $branchId
            );
            $response = [
                'status' => 'success',
                'assets' => $result['assets'],
                'total' => $result['total'],
            ];
            if (strpos($request->getPath(), '/api/admin/assets') === 0) {
                $response['summary'] = $this->assetAdminService->getRegistrySummary();
            }
            return Response::json($response);
        } catch (Throwable $e) {
            error_log('Admin Assets Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load railway assets.'], 500);
        }
    }
    /**
     * POST /api/admin/assets
     * Registers a new hardware equipment asset into the master registry.
     */
    public function handleCreateAsset(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        try {
            $homeOrgUnitId = (int) $request->input('home_org_unit_id', 0);
            if ($homeOrgUnitId <= 0 && !empty($admin['org_unit_id'])) {
                $homeOrgUnitId = (int) $admin['org_unit_id'];
            }
            $currentLocId = (int) $request->input('current_location_org_unit_id', $homeOrgUnitId);
            if ($currentLocId <= 0) {
                $currentLocId = $homeOrgUnitId;
            }
            $data = [
                'serial_number' => (string) $request->input('serial_number', ''),
                'asset_type_id' => (int) $request->input('asset_type_id', 0),
                'home_org_unit_id' => $homeOrgUnitId,
                'current_location_org_unit_id' => $currentLocId,
                'manufacturer' => $request->input('manufacturer', null),
                'model' => $request->input('model', null),
                'description' => $request->input('description', null),
                'purchasing_date' => $request->input('purchasing_date', null),
                'warranty_period_months' => $request->input('warranty_period_months', null),
                'warranty_period_value' => $request->input('warranty_period_value', null),
                'warranty_period_unit' => $request->input('warranty_period_unit', null),
                'branch_received_date' => $request->input('branch_received_date', null),
                'warranty_expiry_date' => $request->input('warranty_expiry_date', null),
                'acquisition_condition' => $request->input('acquisition_condition', null),
                'acquisition_remark' => $request->input('acquisition_remark', null),
                'ram_gb' => $request->input('ram_gb', null),
                'ram_ddr' => $request->input('ram_ddr', null),
                'processor_type' => $request->input('processor_type', null),
                'processor_generation' => $request->input('processor_generation', null),
                'storage_type' => $request->input('storage_type', null),
                'storage_capacity_gb' => $request->input('storage_capacity_gb', null),
                'storage_drives' => $request->input('storage_drives', null),
                'desk_group_id' => $request->input('desk_group_id', null),
                'desk_group_name' => $request->input('desk_group_name', null),
                'printer_color_mode' => $request->input('printer_color_mode', null),
                'printer_duplex' => $request->input('printer_duplex', null),
                'lifecycle_status' => (string) $request->input('lifecycle_status', 'in_service'),
                'current_condition' => (string) $request->input('current_condition', 'working'),
            ];
            $result = $this->assetAdminService->createAsset(
                $data,
                (int) $admin['user_id'],
                ($admin['role_name'] ?? '') !== 'TECHNICIAN',
                $request->getFiles()['asset_photo'] ?? null
            );
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Create Asset Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to register asset: ' . $e->getMessage()], 500);
        }
    }
    /**
     * POST /api/admin/assets/update
     * Updates asset lifecycle status, operating location, and optionally condition.
     */
    public function handleUpdateAsset(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        $assetId = (int) $request->input('asset_id', 0);
        $lifecycleStatus = (string) $request->input('lifecycle_status', '');
        $locationId = (int) $request->input('current_location_org_unit_id', $request->input('location_org_unit_id', 0));
        $condition = $request->input('current_condition', $request->input('condition', null));
        $observations = $request->input('observations', null);
        try {
            $result = $this->assetAdminService->updateAssetLifecycle(
                $assetId,
                $lifecycleStatus,
                $locationId,
                (int) $admin['user_id'],
                $condition !== null ? (string) $condition : null,
                $observations !== null ? (string) $observations : null
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Update Asset Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update asset.'], 500);
        }
    }

    public function handleUpdateAssetDetails(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        try {
            $result = $this->assetAdminService->updateAssetDetails(
                (int) $request->input('asset_id', 0),
                (int) $admin['user_id'],
                $request->getBody(),
                $request->getFiles()['asset_photo'] ?? null
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Admin Update Asset Details Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update asset details.'], 500);
        }
    }

    public function handleDeleteAsset(Request $request): Response
    {
        if (Session::getCurrentUser() === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        try {
            $result = $this->assetAdminService->deleteAsset((int) $request->input('asset_id', 0));
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Admin Delete Asset Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete asset.'], 500);
        }
    }
    /**
     * GET /api/admin/assets/detail?id={id}
     * Returns comprehensive asset detail dossier including tickets, maintenance jobs, and condition history.
     */
    public function handleGetAssetDetail(Request $request): Response
    {
        $assetId = (int) $request->query('id', $request->query('asset_id', 0));
        if ($assetId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid asset ID parameter is required.'], 400);
        }
        try {
            $asset = $this->assetAdminService->getAssetDetail($assetId);
            if ($asset === null) {
                return Response::json(['status' => 'error', 'message' => 'Requested asset not found.'], 404);
            }
            return Response::json([
                'status' => 'success',
                'asset' => $asset['asset'],
                'tickets' => $asset['tickets'],
                'condition_history' => $asset['condition_history'],
                'service_jobs' => $asset['service_jobs'],
            ]);
        } catch (Throwable $e) {
            error_log('Admin Asset Detail Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load asset details.'], 500);
        }
    }

    /**
     * POST /api/admin/assets/import
     * Bulk imports assets from parsed CSV rows.
     */
    public function handleImportAssets(Request $request): Response
    {
        try {
            $rows = $request->input('rows');
            if (!is_array($rows) || count($rows) === 0) {
                return Response::json(['status' => 'error', 'message' => 'No asset rows provided for import.'], 400);
            }
            if (count($rows) > 500) {
                return Response::json(['status' => 'error', 'message' => 'Maximum 500 rows allowed per CSV import.'], 400);
            }

            $user = Session::getCurrentUser();
            $userId = (int) ($user['user_id'] ?? 0);
            $defaultOrgUnitId = (int) ($user['org_unit_id'] ?? 1);

            $db = \App\Core\Database::getConnection();
            $typeRows = $db->query("SELECT asset_type_id, type_name FROM ASSET_TYPE")->fetchAll(\PDO::FETCH_ASSOC);
            $typeMap = [];
            foreach ($typeRows as $tr) {
                $typeMap[strtolower(trim((string) $tr['type_name']))] = (int) $tr['asset_type_id'];
            }

            $orgRows = $db->query("SELECT org_unit_id, unit_name FROM ORG_UNIT WHERE status = 'active'")->fetchAll(\PDO::FETCH_ASSOC);
            $orgMap = [];
            foreach ($orgRows as $or) {
                $orgMap[strtolower(trim((string) $or['unit_name']))] = (int) $or['org_unit_id'];
            }

            $imported = 0;
            $errors = [];

            foreach ($rows as $idx => $row) {
                $rowNum = $idx + 2; // +2 for 1-based + header row
                $serial = trim((string) ($row['serial_number'] ?? ''));
                $typeRaw = strtolower(trim((string) ($row['asset_type'] ?? '')));
                if ($serial === '' || $typeRaw === '') {
                    $errors[] = "Row {$rowNum}: serial_number and asset_type are required.";
                    continue;
                }
                $assetTypeId = $typeMap[$typeRaw] ?? null;
                if ($assetTypeId === null) {
                    $errors[] = "Row {$rowNum}: Unknown asset_type '{$row['asset_type']}'.";
                    continue;
                }

                $homeRaw = trim((string) ($row['home_unit'] ?? ''));
                $homeOrgId = $homeRaw !== ''
                    ? (ctype_digit($homeRaw) ? (int) $homeRaw : ($orgMap[strtolower($homeRaw)] ?? null))
                    : $defaultOrgUnitId;
                if ($homeOrgId === null) {
                    $errors[] = "Row {$rowNum}: Unknown home_unit '{$homeRaw}'.";
                    continue;
                }

                $currRaw = trim((string) ($row['current_unit'] ?? ''));
                $currOrgId = $currRaw !== ''
                    ? (ctype_digit($currRaw) ? (int) $currRaw : ($orgMap[strtolower($currRaw)] ?? null))
                    : $homeOrgId;
                if ($currOrgId === null) {
                    $errors[] = "Row {$rowNum}: Unknown current_unit '{$currRaw}'.";
                    continue;
                }

                $acq = strtolower(trim((string) ($row['acquisition_condition'] ?? 'brand_new')));
                if (!in_array($acq, ['brand_new', 'used'], true)) $acq = 'brand_new';

                $cond = strtolower(trim((string) ($row['operational_condition'] ?? 'working')));
                if (!in_array($cond, ['working', 'needs_attention', 'out_of_service'], true)) $cond = 'working';

                $life = strtolower(trim((string) ($row['lifecycle_status'] ?? 'in_service')));
                if (!in_array($life, ['in_service', 'in_storage', 'under_repair', 'retired'], true)) $life = 'in_service';

                try {
                    $this->assetAdminService->createAsset([
                        'serial_number' => $serial,
                        'asset_type_id' => $assetTypeId,
                        'manufacturer' => trim((string) ($row['manufacturer'] ?? '')) ?: null,
                        'model' => trim((string) ($row['model'] ?? '')) ?: null,
                        'home_org_unit_id' => $homeOrgId,
                        'current_location_org_unit_id' => $currOrgId,
                        'acquisition_condition' => $acq,
                        'current_condition' => $cond,
                        'lifecycle_status' => $life,
                    ], $userId);
                    $imported++;
                } catch (Throwable $e) {
                    $errors[] = "Row {$rowNum} ({$serial}): " . $e->getMessage();
                }
            }

            return Response::json([
                'status' => 'success',
                'imported' => $imported,
                'skipped' => count($errors),
                'errors' => array_slice($errors, 0, 20),
                'message' => "Imported {$imported} asset(s)" . (count($errors) > 0 ? ", skipped " . count($errors) . "." : "."),
            ]);
        } catch (Throwable $e) {
            error_log('Admin Asset Import Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to import assets.'], 500);
        }
    }
}
