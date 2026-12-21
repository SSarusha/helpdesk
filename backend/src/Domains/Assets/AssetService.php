<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;
/**
 * Service encapsulating business rules and workflows for ASSET management.
 */
class AssetService
{
    private AssetRepository $assetRepository;
    private AssetAdminRepository $assetAdminRepository;
    private AssetPhotoService $assetPhotoService;
    private PDO $db;
    public function __construct(
        AssetRepository $assetRepository,
        PDO $db,
        ?AssetAdminRepository $assetAdminRepository = null,
        ?AssetPhotoService $assetPhotoService = null
    )
    {
        $this->assetRepository = $assetRepository;
        $this->assetAdminRepository = $assetAdminRepository ?? new AssetAdminRepository($db);
        $this->assetPhotoService = $assetPhotoService ?? new AssetPhotoService();
        $this->db = $db;
    }
    /**
     * Search and retrieve assets belonging to an organizational unit.
     *
     * @param int $orgUnitId Org Unit ID
     * @param string $search Search term
     * @param int $limit Pagination limit
     * @param int $offset Pagination offset
     * @return array{assets: array<int, array<string, mixed>>, has_more: bool}
     */
    public function searchAssets(
        int $orgUnitId,
        string $search = '',
        int $limit = 50,
        int $offset = 0,
        bool $includeTemporaryLoans = false
    ): array
    {
        if ($limit < 1 || $limit > 100 || $offset < 0) {
            throw new InvalidArgumentException('Invalid asset search pagination parameters.');
        }
        $search = trim($search);
        if (strlen($search) > 200) {
            throw new InvalidArgumentException('Search term cannot exceed 200 characters.');
        }
        return $this->assetRepository->getAssetsByOrgUnit(
            $orgUnitId,
            $search,
            $limit,
            $offset,
            $includeTemporaryLoans
        );
    }
    /**
     * Retrieve an asset dossier only when the asset belongs to the caller's unit.
     *
     * @return array{asset: array<string, mixed>, tickets: array<int, array<string, mixed>>, condition_history: array<int, array<string, mixed>>, service_jobs: array<int, array<string, mixed>>}|null
     */
    public function getAssetDetail(int $assetId, int $orgUnitId, bool $allowTemporaryLoan = false): ?array
    {
        if ($assetId < 1 || $orgUnitId < 1) {
            throw new InvalidArgumentException('A valid asset and organization unit are required.');
        }
        return $this->assetAdminRepository->getAssetDetail($assetId, $orgUnitId, $allowTemporaryLoan);
    }
    /**
     * Retrieve all active asset types.
     *
     * @return array<int, array{asset_type_id: int, type_name: string, description: string|null}>
     */
    public function getActiveAssetTypes(): array
    {
        return $this->assetRepository->getActiveAssetTypes();
    }
    /**
     * Register a new asset within an officer's organizational unit.
     *
     * @param int $orgUnitId Submitter's Org Unit ID
     * @param int $userId Submitter User ID
     * @param array<string, mixed> $input
     * @return array{status: string, message: string, asset_id: int}
     */
    public function registerAsset(int $orgUnitId, int $userId, array $input, ?array $photoUpload = null): array
    {
        if ($orgUnitId < 1 || $userId < 1) {
            throw new InvalidArgumentException('A valid organization unit and registering user are required.');
        }
        $serialNumber = trim((string) ($input['serial_number'] ?? ''));
        $assetTypeId = filter_var($input['asset_type_id'] ?? null, FILTER_VALIDATE_INT);
        $manufacturer = trim((string) ($input['manufacturer'] ?? ''));
        $model = trim((string) ($input['model'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        if ($serialNumber === '' || strlen($serialNumber) > 150) {
            throw new InvalidArgumentException('A valid serial number (up to 150 characters) is required.');
        }
        if ($assetTypeId === false || $assetTypeId < 1) {
            throw new InvalidArgumentException('Please select an active asset type.');
        }
        $typeName = $this->assetRepository->getActiveAssetTypeName((int) $assetTypeId);
        if ($typeName === null) {
            throw new InvalidArgumentException('Selected asset type is not active or does not exist.');
        }
        $registrationFields = AssetRegistrationFields::normalize($input, $typeName);
        if (strlen($manufacturer) > 100) {
            throw new InvalidArgumentException('Manufacturer cannot exceed 100 characters.');
        }
        if (strlen($model) > 100) {
            throw new InvalidArgumentException('Model cannot exceed 100 characters.');
        }
        if (strlen($description) > 10000) {
            throw new InvalidArgumentException('Description cannot exceed 10,000 characters.');
        }
        $storedPhoto = null;
        try {
            $storedPhoto = $this->assetPhotoService->storeUpload($photoUpload);
            $this->db->beginTransaction();
            $existing = $this->assetRepository->findAssetBySerialNumber($serialNumber);
            if ($existing !== null) {
                $this->db->rollBack();
                throw new RuntimeException('An asset with this serial number is already registered in the system.');
            }
            $assetId = $this->assetRepository->createAsset(array_merge([
                'asset_type_id' => (int) $assetTypeId,
                'home_org_unit_id' => $orgUnitId,
                'current_location_org_unit_id' => $orgUnitId,
                'registered_by' => $userId,
                'serial_number' => $serialNumber,
                'manufacturer' => $manufacturer !== '' ? $manufacturer : null,
                'model' => $model !== '' ? $model : null,
                'asset_photo_path' => $storedPhoto,
                'description' => $description !== '' ? $description : null,
            ], $registrationFields));
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => 'Asset registered successfully.',
                'asset_id' => $assetId,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->assetPhotoService->deletePhoto($storedPhoto);
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{status: string, message: string}
     */
    public function updateAsset(
        int $assetId,
        int $orgUnitId,
        int $userId,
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
        $typeName = $this->assetRepository->getActiveAssetTypeName((int) $assetTypeId);
        if ($typeName === null) {
            throw new InvalidArgumentException('Selected asset type is not active or does not exist.');
        }
        $data = AssetRegistrationFields::normalizeProfile($input, $typeName);
        $data['asset_type_id'] = (int) $assetTypeId;
        $storedPhoto = null;
        try {
            $storedPhoto = $this->assetPhotoService->storeUpload($photoUpload);
            $this->db->beginTransaction();
            $asset = $this->assetRepository->findAssetById($assetId, $orgUnitId, true);
            if ($asset === null) {
                throw new RuntimeException('Asset was not found in your branch.');
            }
            if ($storedPhoto !== null) {
                $data['asset_photo_path'] = $storedPhoto;
            }
            $serialMatch = $this->assetRepository->findAssetBySerialNumber((string) $data['serial_number']);
            if ($serialMatch !== null && (int) $serialMatch['asset_id'] !== $assetId) {
                throw new RuntimeException('An asset with this serial number is already registered in the system.');
            }
            if (!$this->assetRepository->updateAssetDetails($assetId, $userId, $data, $orgUnitId)) {
                throw new RuntimeException('Asset could not be updated in your branch.');
            }
            $this->db->commit();
            if ($storedPhoto !== null) {
                $this->assetPhotoService->deletePhoto($asset['asset_photo_path'] ?? null);
            }
            return ['status' => 'success', 'message' => 'Asset details updated successfully.'];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->assetPhotoService->deletePhoto($storedPhoto);
            throw $e;
        }
    }

    public function deleteAsset(int $assetId, int $orgUnitId): array
    {
        if ($assetId <= 0) {
            throw new InvalidArgumentException('A valid asset ID is required.');
        }
        $asset = $this->assetRepository->findAssetById($assetId, $orgUnitId);
        if ($asset === null || !$this->assetRepository->deleteUnusedAssetById($assetId, $orgUnitId)) {
            throw new RuntimeException('Asset was not found in your branch.');
        }
        $this->assetPhotoService->deletePhoto($asset['asset_photo_path'] ?? null);
        return ['status' => 'success', 'message' => 'Unused asset deleted successfully.'];
    }
}
