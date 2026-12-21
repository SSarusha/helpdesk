<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use App\Core\Database;
use PDO;
/**
 * Repository for ASSET and ASSET_TYPE persistence.
 * Strictly uses PDO prepared statements to enforce complete immunity against SQL injection.
 */
class AssetRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Search and retrieve assets within a specific organizational unit.
     *
     * @param int $orgUnitId Organization Unit ID
     * @param string $search Search query (serial, type, or location)
     * @param int $limit Maximum results to return
     * @param int $offset Offset for pagination
     * @return array{assets: array<int, array<string, mixed>>, has_more: bool}
     */
    public function getAssetsByOrgUnit(
        int $orgUnitId,
        string $search = '',
        int $limit = 50,
        int $offset = 0,
        bool $includeTemporaryLoans = false
    ): array
    {
        $sql = "
            SELECT 
                a.asset_id, 
                a.asset_type_id,
                a.serial_number, 
                a.manufacturer, 
                a.model, 
                a.purchasing_date,
                a.warranty_period_months,
                a.branch_received_date,
                a.warranty_expiry_date,
                a.acquisition_condition,
                a.acquisition_remark,
                a.ram_gb,
                a.ram_ddr,
                a.processor_type,
                a.processor_generation,
                a.storage_type,
                a.desk_group_id,
                dg.group_name AS desk_group_name,
                dg.desk_location AS desk_group_location,
                a.printer_color_mode,
                a.printer_duplex,
                a.asset_photo_path,
                a.description,
                a.lifecycle_status, 
                a.current_condition, 
                a.registered_at,
                EXISTS (
                    SELECT 1
                    FROM TICKET active_ticket
                    WHERE active_ticket.asset_id = a.asset_id
                      AND active_ticket.deleted_at IS NULL
                      AND active_ticket.status NOT IN ('closed', 'rejected')
                      AND active_ticket.department_review_status <> 'rejected'
                ) AS has_open_ticket,
                EXISTS (
                    SELECT 1
                    FROM ASSET_TRANSFER active_transfer
                    WHERE active_transfer.asset_id = a.asset_id
                      AND active_transfer.transfer_type = 'temporary'
                      AND active_transfer.status = 'active'
                ) AS has_active_temporary_transfer,
                active_transfer.asset_transfer_id AS active_transfer_id,
                active_transfer.due_date AS transfer_due_date,
                CASE
                    WHEN a.home_org_unit_id <> :borrower_unit_id
                     AND active_transfer.destination_org_unit_id = :borrower_destination_id
                    THEN 1 ELSE 0
                END AS is_temporary_borrowed,
                t.type_name,
                home.unit_name AS department,
                home_parent.unit_name AS department_parent_name,
                loc.unit_name AS current_location,
                loc_parent.unit_name AS current_location_parent_name
            FROM ASSET a
            INNER JOIN ASSET_TYPE t ON t.asset_type_id = a.asset_type_id
            INNER JOIN ORG_UNIT home ON home.org_unit_id = a.home_org_unit_id
            LEFT JOIN ORG_UNIT home_parent ON home_parent.org_unit_id = home.parent_org_unit_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc.parent_org_unit_id
            LEFT JOIN ASSET_DESK_GROUP dg ON dg.desk_group_id = a.desk_group_id
            LEFT JOIN ASSET_TRANSFER active_transfer
                ON active_transfer.asset_id = a.asset_id
               AND active_transfer.transfer_type = 'temporary'
               AND active_transfer.status = 'active'
            WHERE (
                (
                    a.home_org_unit_id = :owner_unit_id
                    AND (:exclude_lent_assets = 0 OR active_transfer.asset_transfer_id IS NULL)
                )
                OR (
                    :include_temporary = 1
                    AND active_transfer.destination_org_unit_id = :borrower_destination_filter
                )
            )
        ";
        $params = [
            ':borrower_unit_id' => $orgUnitId,
            ':borrower_destination_id' => $orgUnitId,
            ':owner_unit_id' => $orgUnitId,
            ':exclude_lent_assets' => $includeTemporaryLoans ? 1 : 0,
            ':include_temporary' => $includeTemporaryLoans ? 1 : 0,
            ':borrower_destination_filter' => $orgUnitId,
        ];
        if ($search !== '') {
            $sql .= " AND (
                a.serial_number LIKE :search_serial
                OR t.type_name LIKE :search_type
                OR a.manufacturer LIKE :search_manufacturer
                OR a.model LIKE :search_model
                OR loc.unit_name LIKE :search_loc
            )";
            $searchTerm = '%' . $search . '%';
            $params[':search_serial'] = $searchTerm;
            $params[':search_type'] = $searchTerm;
            $params[':search_manufacturer'] = $searchTerm;
            $params[':search_model'] = $searchTerm;
            $params[':search_loc'] = $searchTerm;
        }
        $sql .= " ORDER BY a.serial_number ASC LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $param => $val) {
            $stmt->bindValue($param, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }
        $rows = self::attachStorageDrivesToAssets($this->db, $rows);
        return [
            'assets' => $rows,
            'has_more' => $hasMore,
        ];
    }
    /**
     * Find a single asset by ID within an organizational unit.
     *
     * @param int $assetId Asset ID
     * @param int $orgUnitId Org Unit ID
     * @return array<string, mixed>|null
     */
    public function findAssetById(int $assetId, ?int $orgUnitId = null, bool $forUpdate = false): ?array
    {
        $sql = "
            SELECT 
                a.asset_id, 
                a.serial_number, 
                a.asset_type_id,
                a.home_org_unit_id,
                a.current_location_org_unit_id,
                a.manufacturer, 
                a.model, 
                a.purchasing_date,
                a.warranty_period_months,
                a.branch_received_date,
                a.warranty_expiry_date,
                a.acquisition_condition,
                a.acquisition_remark,
                a.ram_gb,
                a.ram_ddr,
                a.processor_type,
                a.processor_generation,
                a.storage_type,
                a.desk_group_id,
                dg.group_name AS desk_group_name,
                dg.desk_location AS desk_group_location,
                a.printer_color_mode,
                a.printer_duplex,
                a.description,
                a.lifecycle_status, 
                a.current_condition, 
                t.type_name,
                loc.unit_name AS current_location
            FROM ASSET a
            INNER JOIN ASSET_TYPE t ON t.asset_type_id = a.asset_type_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ASSET_DESK_GROUP dg ON dg.desk_group_id = a.desk_group_id
            WHERE a.asset_id = :asset_id
              " . ($orgUnitId !== null ? 'AND a.home_org_unit_id = :org_unit_id' : '') . "
            LIMIT 1
            " . ($forUpdate ? 'FOR UPDATE' : '') . "
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        if ($orgUnitId !== null) {
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$result) {
            return null;
        }
        $withDrives = self::attachStorageDrivesToAssets($this->db, [$result]);
        return $withDrives[0];
    }

    public function findAssetPhotoFilename(int $assetId, ?int $orgUnitId = null): ?string
    {
        $sql = 'SELECT asset_photo_path FROM ASSET WHERE asset_id = :asset_id';
        if ($orgUnitId !== null) {
            $sql .= ' AND home_org_unit_id = :org_unit_id';
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        if ($orgUnitId !== null) {
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $filename = $stmt->fetchColumn();
        return $filename === false || $filename === null ? null : (string) $filename;
    }

    /**
     * @param array<string, int|string|null> $data
     */
    public function updateAssetDetails(
        int $assetId,
        int $actorUserId,
        array $data,
        ?int $orgUnitId = null
    ): bool {
        $existing = $this->findAssetById($assetId, $orgUnitId, true);
        if ($existing === null) {
            return false;
        }
        $includeAcquisitionFields = array_key_exists('acquisition_condition', $data) || array_key_exists('acquisition_remark', $data);
        $acquisitionSql = $includeAcquisitionFields
            ? "
                acquisition_condition = :acquisition_condition,
                acquisition_remark = :acquisition_remark,"
            : '';
        $photoUpdate = array_key_exists('asset_photo_path', $data)
            ? ', asset_photo_path = :asset_photo_path'
            : '';
        $sql = "
            UPDATE ASSET
            SET asset_type_id = :asset_type_id,
                serial_number = :serial_number,
                manufacturer = :manufacturer,
                model = :model,
                purchasing_date = :purchasing_date,
                warranty_period_months = :warranty_period_months,
                branch_received_date = :branch_received_date,
                warranty_expiry_date = :warranty_expiry_date,{$acquisitionSql}
                ram_gb = :ram_gb,
                ram_ddr = :ram_ddr,
                processor_type = :processor_type,
                processor_generation = :processor_generation,
                storage_type = :storage_type,
                desk_group_id = :desk_group_id,
                printer_color_mode = :printer_color_mode,
                printer_duplex = :printer_duplex,
                current_condition = :current_condition
                {$photoUpdate},
                updated_at = NOW()
            WHERE asset_id = :asset_id
        ";
        if ($orgUnitId !== null) {
            $sql .= ' AND home_org_unit_id = :org_unit_id';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_type_id', (int) $data['asset_type_id'], PDO::PARAM_INT);
        $stmt->bindValue(':serial_number', $data['serial_number'], PDO::PARAM_STR);
        $stmt->bindValue(':manufacturer', $data['manufacturer'], $data['manufacturer'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':model', $data['model'], $data['model'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':purchasing_date', $data['purchasing_date'] ?? null, isset($data['purchasing_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':warranty_period_months', $data['warranty_period_months'] ?? null, isset($data['warranty_period_months']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':branch_received_date', $data['branch_received_date'] ?? null, isset($data['branch_received_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':warranty_expiry_date', $data['warranty_expiry_date'], $data['warranty_expiry_date'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        if ($includeAcquisitionFields) {
            $stmt->bindValue(':acquisition_condition', $data['acquisition_condition'] ?? null, isset($data['acquisition_condition']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':acquisition_remark', $data['acquisition_remark'] ?? null, isset($data['acquisition_remark']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        }
        $deskGroupId = self::resolveDeskGroupId(
            $this->db,
            (int) $existing['home_org_unit_id'],
            $actorUserId,
            $data['desk_group_id'] ?? null,
            $data['desk_group_name'] ?? null
        );
        $stmt->bindValue(':ram_gb', $data['ram_gb'], $data['ram_gb'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':ram_ddr', $data['ram_ddr'] ?? null, isset($data['ram_ddr']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':processor_type', $data['processor_type'], $data['processor_type'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':processor_generation', $data['processor_generation'] ?? null, isset($data['processor_generation']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':storage_type', $data['storage_type'], $data['storage_type'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':desk_group_id', $deskGroupId, $deskGroupId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':printer_color_mode', $data['printer_color_mode'], $data['printer_color_mode'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':printer_duplex', $data['printer_duplex'], $data['printer_duplex'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':current_condition', $data['current_condition'], PDO::PARAM_STR);
        if (array_key_exists('asset_photo_path', $data)) {
            $stmt->bindValue(
                ':asset_photo_path',
                $data['asset_photo_path'],
                $data['asset_photo_path'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL
            );
        }
        $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        if ($orgUnitId !== null) {
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();

        self::syncStorageDrives($this->db, $assetId, $data['storage_drives'] ?? []);

        if ($existing['current_condition'] !== $data['current_condition']) {
            $history = $this->db->prepare("
                INSERT INTO ASSET_CONDITION_HISTORY (
                    asset_id, verified_by, condition_value, verification_method, observations, verified_at
                ) VALUES (?, ?, ?, 'asset_profile_update', 'Condition updated while editing asset details.', NOW())
            ");
            $history->execute([$assetId, $actorUserId, $data['current_condition']]);
        }
        return true;
    }

    /**
     * Permanently remove an asset only when it has no ticket, service-job, or operational condition history.
     * Its automatic initial-registration condition entry is removed with it.
     */
    public function deleteUnusedAssetById(int $assetId, ?int $orgUnitId = null): bool
    {
        $this->db->beginTransaction();
        try {
            $lockSql = 'SELECT asset_id FROM ASSET WHERE asset_id = ?';
            $params = [$assetId];
            if ($orgUnitId !== null) {
                $lockSql .= ' AND home_org_unit_id = ?';
                $params[] = $orgUnitId;
            }
            $lockSql .= ' FOR UPDATE';
            $lock = $this->db->prepare($lockSql);
            $lock->execute($params);
            if ($lock->fetchColumn() === false) {
                $this->db->commit();
                return false;
            }

            $references = $this->db->prepare("
                SELECT
                    (SELECT COUNT(*) FROM TICKET WHERE asset_id = ?) AS ticket_count,
                    (SELECT COUNT(*) FROM SERVICE_JOB WHERE asset_id = ?) AS job_count,
                    (SELECT COUNT(*) FROM ASSET_CONDITION_HISTORY
                     WHERE asset_id = ?
                       AND (verification_method <> 'initial_registration'
                            OR ticket_id IS NOT NULL OR service_job_id IS NOT NULL)) AS history_count,
                    (SELECT COUNT(*) FROM ASSET_TRANSFER WHERE asset_id = ?) AS transfer_count
            ");
            $references->execute([$assetId, $assetId, $assetId, $assetId]);
            $counts = $references->fetch(PDO::FETCH_ASSOC);
            if ((int) $counts['ticket_count'] > 0
                || (int) $counts['job_count'] > 0
                || (int) $counts['history_count'] > 0
                || (int) $counts['transfer_count'] > 0
            ) {
                throw new \RuntimeException(
                    'This asset has ticket, maintenance, condition, or transfer history and cannot be deleted. Retain it in the register.'
                );
            }

            $removeInitialHistory = $this->db->prepare("
                DELETE FROM ASSET_CONDITION_HISTORY
                WHERE asset_id = ? AND verification_method = 'initial_registration'
                  AND ticket_id IS NULL AND service_job_id IS NULL
            ");
            $removeInitialHistory->execute([$assetId]);
            $deleteSql = 'DELETE FROM ASSET WHERE asset_id = ?';
            $deleteParams = [$assetId];
            if ($orgUnitId !== null) {
                $deleteSql .= ' AND home_org_unit_id = ?';
                $deleteParams[] = $orgUnitId;
            }
            $delete = $this->db->prepare($deleteSql);
            $delete->execute($deleteParams);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('Asset could not be deleted.');
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Check if an asset serial number already exists in the system.
     *
     * @param string $serialNumber Serial number
     * @return array<string, mixed>|null
     */
    public function findAssetBySerialNumber(string $serialNumber): ?array
    {
        $sql = "SELECT asset_id, serial_number FROM ASSET WHERE serial_number = :serial_number LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':serial_number', $serialNumber, PDO::PARAM_STR);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$result) {
            return null;
        }
        $withDrives = self::attachStorageDrivesToAssets($this->db, [$result]);
        return $withDrives[0];
    }
    /**
     * Retrieve all active asset types.
     *
     * @return array<int, array{asset_type_id: int, type_name: string, description: string|null}>
     */
    public function getActiveAssetTypes(): array
    {
        $sql = "SELECT asset_type_id, type_name, description FROM ASSET_TYPE WHERE is_active = 1 ORDER BY type_name ASC";
        $stmt = Database::queryStatement($this->db, $sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    /**
     * Check whether an asset type exists and is active.
     *
     * @param int $assetTypeId Asset Type ID
     * @return bool
     */
    public function isAssetTypeActive(int $assetTypeId): bool
    {
        $sql = "SELECT asset_type_id FROM ASSET_TYPE WHERE asset_type_id = :asset_type_id AND is_active = 1 LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_type_id', $assetTypeId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }
    /**
     * Register a new asset in the database.
     *
     * @param array{
     *     asset_type_id: int,
     *     home_org_unit_id: int,
     *     current_location_org_unit_id: int,
     *     registered_by: int,
     *     serial_number: string,
     *     manufacturer: string|null,
     *     model: string|null,
     *     description: string|null
     * } $data
     * @return int Inserted asset ID
     */
    public function createAsset(array $data): int
    {
        $sql = "
            INSERT INTO ASSET (
                asset_type_id, 
                home_org_unit_id, 
                current_location_org_unit_id,
                desk_group_id,
                registered_by, 
                serial_number, 
                manufacturer, 
                model, 
                purchasing_date,
                warranty_period_months,
                branch_received_date,
                warranty_expiry_date,
                ram_gb,
                ram_ddr,
                processor_type,
                processor_generation,
                storage_type,
                printer_color_mode,
                printer_duplex,
                asset_photo_path,
                description,
                lifecycle_status,
                current_condition
            ) VALUES (
                :asset_type_id, 
                :home_org_unit_id, 
                :current_location_org_unit_id,
                :desk_group_id,
                :registered_by, 
                :serial_number, 
                :manufacturer, 
                :model, 
                :purchasing_date,
                :warranty_period_months,
                :branch_received_date,
                :warranty_expiry_date,
                :ram_gb,
                :ram_ddr,
                :processor_type,
                :processor_generation,
                :storage_type,
                :printer_color_mode,
                :printer_duplex,
                :asset_photo_path,
                :description,
                'in_service',
                :current_condition
            )
        ";
        $deskGroupId = self::resolveDeskGroupId(
            $this->db,
            (int) $data['home_org_unit_id'],
            (int) $data['registered_by'],
            $data['desk_group_id'] ?? null,
            $data['desk_group_name'] ?? null
        );
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':asset_type_id', $data['asset_type_id'], PDO::PARAM_INT);
        $stmt->bindValue(':home_org_unit_id', $data['home_org_unit_id'], PDO::PARAM_INT);
        $stmt->bindValue(':current_location_org_unit_id', $data['current_location_org_unit_id'], PDO::PARAM_INT);
        $stmt->bindValue(':desk_group_id', $deskGroupId, $deskGroupId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':registered_by', $data['registered_by'], PDO::PARAM_INT);
        $stmt->bindValue(':serial_number', $data['serial_number'], PDO::PARAM_STR);
        $stmt->bindValue(':manufacturer', $data['manufacturer'] ?? null, $data['manufacturer'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':model', $data['model'] ?? null, $data['model'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':purchasing_date', $data['purchasing_date'] ?? null, isset($data['purchasing_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':warranty_period_months', $data['warranty_period_months'] ?? null, isset($data['warranty_period_months']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':branch_received_date', $data['branch_received_date'] ?? null, isset($data['branch_received_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':warranty_expiry_date', $data['warranty_expiry_date'] ?? null, isset($data['warranty_expiry_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':ram_gb', $data['ram_gb'] ?? null, isset($data['ram_gb']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':ram_ddr', $data['ram_ddr'] ?? null, isset($data['ram_ddr']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':processor_type', $data['processor_type'] ?? null, isset($data['processor_type']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':processor_generation', $data['processor_generation'] ?? null, isset($data['processor_generation']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':storage_type', $data['storage_type'] ?? null, isset($data['storage_type']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':printer_color_mode', $data['printer_color_mode'] ?? null, isset($data['printer_color_mode']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':printer_duplex', $data['printer_duplex'] ?? null, isset($data['printer_duplex']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':asset_photo_path', $data['asset_photo_path'] ?? null, isset($data['asset_photo_path']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':description', $data['description'] ?? null, $data['description'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':current_condition', $data['current_condition'], PDO::PARAM_STR);
        $stmt->execute();
        $assetId = (int) $this->db->lastInsertId();
        self::syncStorageDrives($this->db, $assetId, $data['storage_drives'] ?? []);
        $history = $this->db->prepare("
            INSERT INTO ASSET_CONDITION_HISTORY (
                asset_id, verified_by, condition_value, verification_method, observations, verified_at
            ) VALUES (:asset_id, :verified_by, :condition_value, 'initial_registration', 'Initial condition recorded at registration.', NOW())
        ");
        $history->execute([
            ':asset_id' => $assetId,
            ':verified_by' => $data['registered_by'],
            ':condition_value' => $data['current_condition'],
        ]);
        return $assetId;
    }

    public function getActiveAssetTypeName(int $assetTypeId): ?string
    {
        $stmt = $this->db->prepare('SELECT type_name FROM ASSET_TYPE WHERE asset_type_id = :id AND is_active = 1 LIMIT 1');
        $stmt->bindValue(':id', $assetTypeId, PDO::PARAM_INT);
        $stmt->execute();
        $typeName = $stmt->fetchColumn();
        return $typeName === false ? null : (string) $typeName;
    }

    /**
     * @param array<int, array{storage_type: string, capacity_gb: int}> $drives
     */
    public static function syncStorageDrives(PDO $db, int $assetId, array $drives): void
    {
        $del = $db->prepare('DELETE FROM ASSET_STORAGE WHERE asset_id = :asset_id');
        $del->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
        $del->execute();
        if ($drives === []) {
            return;
        }
        $ins = $db->prepare(
            'INSERT INTO ASSET_STORAGE (asset_id, storage_type, capacity_gb, sort_order) VALUES (:asset_id, :storage_type, :capacity_gb, :sort_order)'
        );
        foreach (array_values($drives) as $idx => $drive) {
            $ins->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
            $ins->bindValue(':storage_type', $drive['storage_type'], PDO::PARAM_STR);
            $ins->bindValue(':capacity_gb', (int) $drive['capacity_gb'], PDO::PARAM_INT);
            $ins->bindValue(':sort_order', $idx, PDO::PARAM_INT);
            $ins->execute();
        }
    }

    /**
     * @param array<int, array<string, mixed>> $assets
     * @return array<int, array<string, mixed>>
     */
    public static function attachStorageDrivesToAssets(PDO $db, array $assets): array
    {
        if ($assets === []) {
            return $assets;
        }
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (array $a): int => (int) ($a['asset_id'] ?? 0), $assets),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return $assets;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("
            SELECT asset_id, storage_type, capacity_gb, sort_order
            FROM ASSET_STORAGE
            WHERE asset_id IN ({$placeholders})
            ORDER BY sort_order ASC, asset_storage_id ASC
        ");
        foreach ($ids as $idx => $id) {
            $stmt->bindValue($idx + 1, $id, PDO::PARAM_INT);
        }
        $stmt->execute();
        $byAsset = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $aid = (int) $row['asset_id'];
            $byAsset[$aid][] = [
                'storage_type' => $row['storage_type'],
                'capacity_gb' => (int) $row['capacity_gb'],
            ];
        }
        foreach ($assets as &$asset) {
            $aid = (int) ($asset['asset_id'] ?? 0);
            $asset['storage_drives'] = $byAsset[$aid] ?? [];
        }
        unset($asset);
        return $assets;
    }

    public static function resolveDeskGroupId(
        PDO $db,
        int $orgUnitId,
        int $actorUserId,
        ?int $deskGroupId,
        ?string $deskGroupName
    ): ?int {
        if ($deskGroupId !== null && $deskGroupId > 0) {
            return $deskGroupId;
        }
        $trimmedName = trim((string) ($deskGroupName ?? ''));
        if ($trimmedName !== '') {
            $repo = new AssetDeskGroupRepository($db);
            return $repo->createGroup($orgUnitId, $trimmedName, null, $actorUserId, []);
        }
        return null;
    }
}
