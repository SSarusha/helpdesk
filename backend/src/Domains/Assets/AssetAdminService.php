<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use App\Domains\Personnel\UserAdminRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
/**
 * Service for administrative hardware registry commissioning, lifecycle governance, and operating unit transfers.
 */
class AssetAdminService
{
    private AssetAdminRepository $assetAdminRepository;
    private UserAdminRepository $userAdminRepository;
    private AssetPhotoService $assetPhotoService;
    public function __construct(
        AssetAdminRepository $assetAdminRepository,
        UserAdminRepository $userAdminRepository,
        ?AssetPhotoService $assetPhotoService = null
    ) {
        $this->assetAdminRepository = $assetAdminRepository;
        $this->userAdminRepository = $userAdminRepository;
        $this->assetPhotoService = $assetPhotoService ?? new AssetPhotoService();
    }
    /**
     * Retrieve global assets across all operating units.
     *
     * @param string $search
     * @param string $conditionFilter
     * @param string $lifecycleFilter
     * @param int $limit
     * @param int $offset
     * @return array{assets: array<int, array<string, mixed>>, total: int}
     */
    public function getAllAssets(
        string $search = '',
        string $conditionFilter = 'all',
        string $lifecycleFilter = 'all',
        int $limit = 50,
        int $offset = 0,
        int $departmentId = 0,
        int $branchId = 0
    ): array {
        return $this->assetAdminRepository->getAllAssets(
            $search,
            $conditionFilter,
            $lifecycleFilter,
            $limit,
            $offset,
            $departmentId,
            $branchId
        );
    }

    public function getRegistrySummary(): array
    {
        return $this->assetAdminRepository->getRegistrySummary();
    }
    /**
     * Update asset lifecycle status and transfer current operating unit.
     *
     * @param int $assetId
     * @param string $lifecycleStatus
     * @param int $locationId
     * @param int $adminUserId
     * @param string|null $condition
     * @param string|null $observations
     * @return array{status: string, message: string}
     */
    public function updateAssetLifecycle(
        int $assetId,
        string $lifecycleStatus,
        int $locationId,
        int $adminUserId,
        ?string $condition = null,
        ?string $observations = null
    ): array {
        if ($assetId <= 0) {
            throw new InvalidArgumentException('Valid asset ID required.');
        }
        $validStatuses = ['in_service', 'under_repair', 'in_storage', 'retired'];
        if (!in_array($lifecycleStatus, $validStatuses, true)) {
            throw new InvalidArgumentException("Invalid lifecycle status. Choose from: " . implode(', ', $validStatuses));
        }
        if ($condition !== null && $condition !== '') {
            if ($condition === 'beyond_repair') {
                $condition = 'unrepairable';
            }
            $validConditions = ['working', 'faulty', 'unrepairable', 'unknown'];
            if (!in_array($condition, $validConditions, true)) {
                throw new InvalidArgumentException("Invalid condition status. Choose from: " . implode(', ', $validConditions));
            }
        }
        $activeUnits = $this->userAdminRepository->getActiveOrgUnits();
        $validUnitIds = array_map('intval', array_column($activeUnits, 'org_unit_id'));
        if (!in_array($locationId, $validUnitIds, true)) {
            throw new InvalidArgumentException('Selected operating unit is invalid or inactive.');
        }
        $this->assetAdminRepository->updateAssetLifecycleAndLocation(
            $assetId,
            $lifecycleStatus,
            $locationId,
            $adminUserId,
            $condition,
            $observations
        );
        return [
            'status' => 'success',
            'message' => 'Asset lifecycle status and location updated successfully.',
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{status: string, message: string}
     */
    public function updateAssetDetails(
        int $assetId,
        int $adminUserId,
        array $input,
        ?array $photoUpload = null
    ): array
    {
        if ($assetId <= 0) {
            throw new InvalidArgumentException('A valid asset ID is required.');
        }
        $assetTypeId = filter_var($input['asset_type_id'] ?? null, FILTER_VALIDATE_INT);
        if ($assetTypeId === false || $assetTypeId < 1) {
            throw new InvalidArgumentException('Please select an active asset type.');
        }
        $typeName = $this->assetAdminRepository->getActiveAssetTypeName((int) $assetTypeId);
        if ($typeName === null) {
            throw new InvalidArgumentException('Selected asset type is invalid or inactive.');
        }
        $data = AssetRegistrationFields::normalizeProfile($input, $typeName, true);
        $data['asset_type_id'] = (int) $assetTypeId;
        $storedPhoto = null;
        $previousPhoto = $this->assetAdminRepository->getAssetPhotoFilename($assetId);
        try {
            $storedPhoto = $this->assetPhotoService->storeUpload($photoUpload);
            if ($storedPhoto !== null) {
                $data['asset_photo_path'] = $storedPhoto;
            }
            $this->assetAdminRepository->updateAssetDetails($assetId, $adminUserId, $data);
        } catch (Throwable $e) {
            $this->assetPhotoService->deletePhoto($storedPhoto);
            throw $e;
        }
        if ($storedPhoto !== null) {
            $this->assetPhotoService->deletePhoto($previousPhoto);
        }
        return ['status' => 'success', 'message' => 'Asset details updated successfully.'];
    }

    public function deleteAsset(int $assetId): array
    {
        if ($assetId <= 0) {
            throw new InvalidArgumentException('A valid asset ID is required.');
        }
        $photoFilename = $this->assetAdminRepository->getAssetPhotoFilename($assetId);
        if (!$this->assetAdminRepository->deleteUnusedAssetById($assetId)) {
            throw new RuntimeException('Asset was not found.');
        }
        $this->assetPhotoService->deletePhoto($photoFilename);
        return ['status' => 'success', 'message' => 'Unused asset deleted successfully.'];
    }
    /**
     * Provision and register a new hardware asset directly in the master registry.
     *
     * @param array<string, mixed> $input
     * @param int $adminUserId
     * @return array{status: string, message: string, asset_id: int}
     */
    public function createAsset(
        array $input,
        int $adminUserId,
        bool $requireTypeSpecificFields = true,
        ?array $photoUpload = null
    ): array
    {
        $serial = strtoupper(trim((string) ($input['serial_number'] ?? '')));
        if ($serial === '' || strlen($serial) < 3) {
            throw new InvalidArgumentException('Hardware serial number is required (min 3 characters).');
        }
        if ($this->assetAdminRepository->isSerialNumberRegistered($serial)) {
            throw new InvalidArgumentException("Serial number '{$serial}' is already registered in the master registry.");
        }
        $assetTypeId = (int) ($input['asset_type_id'] ?? 0);
        if ($assetTypeId <= 0) {
            throw new InvalidArgumentException('Please select a valid hardware asset type category.');
        }
        $typeName = $this->assetAdminRepository->getActiveAssetTypeName($assetTypeId);
        if ($typeName === null) {
            throw new InvalidArgumentException('Selected hardware asset type is invalid or inactive.');
        }
        $registrationFields = AssetRegistrationFields::normalize($input, $typeName, $requireTypeSpecificFields, $requireTypeSpecificFields);
        $homeOrgUnitId = (int) ($input['home_org_unit_id'] ?? 0);
        if ($homeOrgUnitId <= 0) {
            throw new InvalidArgumentException('Please select a home operating facility.');
        }
        $currentLocationId = (int) ($input['current_location_org_unit_id'] ?? $homeOrgUnitId);
        if ($currentLocationId <= 0) {
            $currentLocationId = $homeOrgUnitId;
        }
        $activeUnits = $this->userAdminRepository->getActiveOrgUnits();
        $validUnitIds = array_map('intval', array_column($activeUnits, 'org_unit_id'));
        if (!in_array($homeOrgUnitId, $validUnitIds, true)) {
            throw new InvalidArgumentException('Selected home operating facility is invalid or inactive.');
        }
        if (!in_array($currentLocationId, $validUnitIds, true)) {
            throw new InvalidArgumentException('Selected current location facility is invalid or inactive.');
        }
        $validLifecycles = ['in_service', 'under_repair', 'in_storage', 'retired'];
        $lifecycle = (string) ($input['lifecycle_status'] ?? 'in_service');
        if (!in_array($lifecycle, $validLifecycles, true)) {
            $lifecycle = 'in_service';
        }
        $storedPhoto = $this->assetPhotoService->storeUpload($photoUpload);
        try {
            $assetId = $this->assetAdminRepository->createAsset(array_merge([
                'asset_type_id' => $assetTypeId,
                'home_org_unit_id' => $homeOrgUnitId,
                'current_location_org_unit_id' => $currentLocationId,
                'registered_by' => $adminUserId,
                'serial_number' => $serial,
                'manufacturer' => !empty($input['manufacturer']) ? trim((string) $input['manufacturer']) : null,
                'model' => !empty($input['model']) ? trim((string) $input['model']) : null,
                'asset_photo_path' => $storedPhoto,
                'description' => !empty($input['description']) ? trim((string) $input['description']) : null,
                'lifecycle_status' => $lifecycle,
            ], $registrationFields));
        } catch (Throwable $e) {
            $this->assetPhotoService->deletePhoto($storedPhoto);
            throw $e;
        }
        $asset = $this->assetAdminRepository->getAssetDetail($assetId);
        return [
            'status' => 'success',
            'message' => "Hardware asset '{$serial}' registered in master registry successfully.",
            'asset_id' => $assetId,
            'asset' => $asset,
        ];
    }
    /**
     * Retrieve single asset detail dossier including tickets, maintenance jobs, and condition history.
     *
     * @param int $assetId
     * @return array<string, mixed>|null
     */
    public function getAssetDetail(int $assetId): ?array
    {
        if ($assetId <= 0) {
            return null;
        }
        return $this->assetAdminRepository->getAssetDetail($assetId);
    }
}
