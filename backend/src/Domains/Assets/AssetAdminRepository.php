<?php
declare(strict_types=1);
namespace App\Domains\Assets;
use App\Core\Database;
use PDO;
/**
 * Repository for Admin asset catalog, lifecycle state transitions, physical locations, and condition verification history.
 */
class AssetAdminRepository
{
    private PDO $db;
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Retrieve global assets across all operating units with filters.
     *
     * @param string $search Serial number, model, or manufacturer search
     * @param string $conditionFilter 'all' or condition enum
     * @param string $lifecycleFilter 'all' or lifecycle enum
     * @param int $limit Max items
     * @param int $offset Offset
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
        $whereClauses = [];
        $params = [];
        if ($search !== '') {
            $whereClauses[] = "(
                a.serial_number LIKE :search_serial
                OR a.model LIKE :search_model
                OR a.manufacturer LIKE :search_mfg
                OR loc.unit_name LIKE :search_loc
                OR at.type_name LIKE :search_type
            )";
            $searchTerm = '%' . $search . '%';
            $params[':search_serial'] = $searchTerm;
            $params[':search_model'] = $searchTerm;
            $params[':search_mfg'] = $searchTerm;
            $params[':search_loc'] = $searchTerm;
            $params[':search_type'] = $searchTerm;
        }
        if ($conditionFilter !== 'all' && $conditionFilter !== '') {
            $whereClauses[] = "a.current_condition = :condition";
            $params[':condition'] = $conditionFilter;
        }
        if ($lifecycleFilter !== 'all' && $lifecycleFilter !== '') {
            $whereClauses[] = "a.lifecycle_status = :lifecycle";
            $params[':lifecycle'] = $lifecycleFilter;
        }
        $targetOrgUnitId = $branchId > 0 ? $branchId : ($departmentId > 0 ? $departmentId : 0);
        if ($targetOrgUnitId > 0) {
            $subtreeIds = $this->getSubtreeUnitIds($targetOrgUnitId);
            if (!empty($subtreeIds)) {
                $placeholdersHome = [];
                foreach ($subtreeIds as $i => $id) {
                    $pHome = ':home_sub_' . $i;
                    $placeholdersHome[] = $pHome;
                    $params[$pHome] = (int) $id;
                }
                $whereClauses[] = "home.org_unit_id IN (" . implode(',', $placeholdersHome) . ")";
            } else {
                $whereClauses[] = "1 = 0";
            }
        }
        $whereSql = $whereClauses !== [] ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
        // Total count
        $countSql = "
            SELECT COUNT(*)
            FROM ASSET a
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            INNER JOIN ORG_UNIT home ON home.org_unit_id = a.home_org_unit_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = a.current_location_org_unit_id
            $whereSql
        ";
        $countStmt = $this->db->prepare($countSql);
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        // Query
        $sql = "
            SELECT 
                a.asset_id,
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
                a.description,
                a.current_condition,
                a.lifecycle_status,
                a.registered_at,
                EXISTS (
                    SELECT 1
                    FROM TICKET active_ticket
                    WHERE active_ticket.asset_id = a.asset_id
                      AND active_ticket.deleted_at IS NULL
                      AND active_ticket.status NOT IN ('closed', 'rejected')
                      AND active_ticket.department_review_status <> 'rejected'
                ) AS has_open_ticket,
                at.type_name,
                a.asset_type_id,
                a.home_org_unit_id,
                a.current_location_org_unit_id,
                home.unit_name AS home_unit_name,
                home_parent.unit_name AS home_parent_unit_name,
                loc.unit_name AS current_location_name,
                loc.unit_name AS location_unit_name,
                loc_parent.unit_name AS location_parent_unit_name,
                reg.full_name AS registered_by_name
            FROM ASSET a
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            INNER JOIN ORG_UNIT home ON home.org_unit_id = a.home_org_unit_id
            LEFT JOIN ORG_UNIT home_parent ON home_parent.org_unit_id = home.parent_org_unit_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc.parent_org_unit_id
            LEFT JOIN ASSET_DESK_GROUP dg ON dg.desk_group_id = a.desk_group_id
            INNER JOIN APP_USER reg ON reg.user_id = a.registered_by
            $whereSql
            ORDER BY a.registered_at DESC, a.asset_id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $assets = AssetRepository::attachStorageDrivesToAssets($this->db, $stmt->fetchAll(PDO::FETCH_ASSOC));
        return [
            'assets' => $assets,
            'total' => $total,
        ];
    }

    public function getRegistrySummary(): array
    {
        $stmt = Database::queryStatement(
            $this->db,
            "SELECT COUNT(*) AS total_assets,
                    SUM(lifecycle_status = 'in_service') AS in_service_count,
                    SUM(lifecycle_status = 'under_repair') AS under_repair_count,
                    SUM(current_condition IN ('faulty', 'unrepairable')) AS faulty_count
             FROM ASSET"
        );
        $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return array_map('intval', $summary);
    }
    /**
     * Update asset lifecycle status, location, and optionally condition.
     *
     * @param int $assetId
     * @param string $lifecycleStatus
     * @param int $currentLocationOrgUnitId
     * @param int $actorUserId
     * @param string|null $condition
     * @param string|null $observations
     * @return bool
     */
    public function updateAssetLifecycleAndLocation(
        int $assetId,
        string $lifecycleStatus,
        int $currentLocationOrgUnitId,
        int $actorUserId,
        ?string $condition = null,
        ?string $observations = null
    ): bool {
        $this->db->beginTransaction();
        try {
            $assetLock = $this->db->prepare('SELECT asset_id FROM ASSET WHERE asset_id = :asset_id FOR UPDATE');
            $assetLock->execute([':asset_id' => $assetId]);
            if ($assetLock->fetchColumn() === false) {
                $this->db->commit();
                return false;
            }
            if ($this->hasActiveTemporaryTransfer($assetId)) {
                throw new \RuntimeException('Confirm the temporary transfer return before changing the asset location.');
            }
            $updateConditionSql = ($condition !== null && $condition !== '') ? ', current_condition = :condition' : '';
            $sql = "
                UPDATE ASSET
                SET lifecycle_status = :lifecycle_status,
                    current_location_org_unit_id = :location_id,
                    updated_at = NOW()
                    {$updateConditionSql}
                WHERE asset_id = :asset_id
            ";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':lifecycle_status', $lifecycleStatus, PDO::PARAM_STR);
            $stmt->bindValue(':location_id', $currentLocationOrgUnitId, PDO::PARAM_INT);
            $stmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
            if ($condition !== null && $condition !== '') {
                $stmt->bindValue(':condition', $condition, PDO::PARAM_STR);
            }
            $success = $stmt->execute();
            if ($success && $condition !== null && $condition !== '') {
                $histSql = "
                    INSERT INTO ASSET_CONDITION_HISTORY (
                        asset_id, verified_by, condition_value, verification_method, observations, verified_at
                    ) VALUES (
                        :asset_id, :verified_by, :condition_value, :verification_method, :observations, NOW()
                    )
                ";
                $histStmt = $this->db->prepare($histSql);
                $histStmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
                $histStmt->bindValue(':verified_by', $actorUserId, PDO::PARAM_INT);
                $histStmt->bindValue(':condition_value', $condition, PDO::PARAM_STR);
                $histStmt->bindValue(':verification_method', 'administrative_inspection', PDO::PARAM_STR);
                $histStmt->bindValue(
                    ':observations',
                    $observations ?: 'Administrative lifecycle and condition verification.',
                    PDO::PARAM_STR
                );
                $histStmt->execute();
            }
            $this->db->commit();
            return $success;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function hasActiveTemporaryTransfer(int $assetId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM ASSET_TRANSFER
             WHERE asset_id = :asset_id AND transfer_type = 'temporary' AND status = 'active'
             LIMIT 1"
        );
        $stmt->execute([':asset_id' => $assetId]);
        return $stmt->fetchColumn() !== false;
    }
    /**
     * Create/register a new hardware asset in the master registry.
     *
     * @param array<string, mixed> $data
     * @return int Created asset ID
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
                acquisition_condition,
                acquisition_remark,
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
                current_condition,
                registered_at,
                updated_at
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
                :acquisition_condition,
                :acquisition_remark,
                :ram_gb,
                :ram_ddr,
                :processor_type,
                :processor_generation,
                :storage_type,
                :printer_color_mode,
                :printer_duplex,
                :asset_photo_path,
                :description,
                :lifecycle_status,
                :current_condition,
                NOW(),
                NOW()
            )
        ";
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $deskGroupId = AssetRepository::resolveDeskGroupId(
                $this->db,
                (int) $data['home_org_unit_id'],
                (int) $data['registered_by'],
                $data['desk_group_id'] ?? null,
                $data['desk_group_name'] ?? null
            );
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':asset_type_id', (int) $data['asset_type_id'], PDO::PARAM_INT);
            $stmt->bindValue(':home_org_unit_id', (int) $data['home_org_unit_id'], PDO::PARAM_INT);
            $stmt->bindValue(':current_location_org_unit_id', (int) $data['current_location_org_unit_id'], PDO::PARAM_INT);
            $stmt->bindValue(':desk_group_id', $deskGroupId, $deskGroupId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':registered_by', (int) $data['registered_by'], PDO::PARAM_INT);
            $stmt->bindValue(':serial_number', strtoupper(trim((string) $data['serial_number'])), PDO::PARAM_STR);
            $stmt->bindValue(':manufacturer', $data['manufacturer'] ?? null, isset($data['manufacturer']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':model', $data['model'] ?? null, isset($data['model']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':purchasing_date', $data['purchasing_date'] ?? null, isset($data['purchasing_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':warranty_period_months', $data['warranty_period_months'] ?? null, isset($data['warranty_period_months']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':branch_received_date', $data['branch_received_date'] ?? null, isset($data['branch_received_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':warranty_expiry_date', $data['warranty_expiry_date'] ?? null, isset($data['warranty_expiry_date']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':acquisition_condition', $data['acquisition_condition'] ?? null, isset($data['acquisition_condition']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':acquisition_remark', $data['acquisition_remark'] ?? null, isset($data['acquisition_remark']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':ram_gb', $data['ram_gb'] ?? null, isset($data['ram_gb']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':ram_ddr', $data['ram_ddr'] ?? null, isset($data['ram_ddr']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':processor_type', $data['processor_type'] ?? null, isset($data['processor_type']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':processor_generation', $data['processor_generation'] ?? null, isset($data['processor_generation']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':storage_type', $data['storage_type'] ?? null, isset($data['storage_type']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':printer_color_mode', $data['printer_color_mode'] ?? null, isset($data['printer_color_mode']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':printer_duplex', $data['printer_duplex'] ?? null, isset($data['printer_duplex']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':asset_photo_path', $data['asset_photo_path'] ?? null, isset($data['asset_photo_path']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':description', $data['description'] ?? null, isset($data['description']) ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':lifecycle_status', $data['lifecycle_status'] ?? 'in_service', PDO::PARAM_STR);
            $stmt->bindValue(':current_condition', $data['current_condition'] ?? 'working', PDO::PARAM_STR);
            $stmt->execute();
            $assetId = (int) $this->db->lastInsertId();
            AssetRepository::syncStorageDrives($this->db, $assetId, $data['storage_drives'] ?? []);
            $histSql = "
                INSERT INTO ASSET_CONDITION_HISTORY (
                    asset_id,
                    verified_by,
                    condition_value,
                    verification_method,
                    observations,
                    verified_at
                ) VALUES (
                    :asset_id,
                    :verified_by,
                    :condition_value,
                    'initial_registration',
                    :observations,
                    NOW()
                )
            ";
            $histStmt = $this->db->prepare($histSql);
            $histStmt->bindValue(':asset_id', $assetId, PDO::PARAM_INT);
            $histStmt->bindValue(':verified_by', (int) $data['registered_by'], PDO::PARAM_INT);
            $histStmt->bindValue(':condition_value', $data['current_condition'] ?? 'working', PDO::PARAM_STR);
            $histStmt->bindValue(':observations', 'Asset commissioned into master registry by administrator.', PDO::PARAM_STR);
            $histStmt->execute();
            if ($ownsTransaction) {
                $this->db->commit();
            }
            return $assetId;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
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
     * Check if a serial number is already registered.
     */
    public function isSerialNumberRegistered(string $serialNumber, ?int $excludeAssetId = null): bool
    {
        $sql = "SELECT 1 FROM ASSET WHERE serial_number = :serial";
        if ($excludeAssetId !== null) {
            $sql .= " AND asset_id != :exclude_id";
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':serial', strtoupper(trim($serialNumber)), PDO::PARAM_STR);
        if ($excludeAssetId !== null) {
            $stmt->bindValue(':exclude_id', $excludeAssetId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }

    /**
     * @param array<string, int|string|null> $data
     */
    public function updateAssetDetails(int $assetId, int $actorUserId, array $data): bool
    {
        $this->db->beginTransaction();
        try {
            if ((new AssetRepository($this->db))->findAssetById($assetId, null, true) === null) {
                throw new \RuntimeException('Asset was not found.');
            }
            if ($this->isSerialNumberRegistered((string) $data['serial_number'], $assetId)) {
                throw new \RuntimeException('An asset with this serial number is already registered.');
            }
            $updated = (new AssetRepository($this->db))->updateAssetDetails($assetId, $actorUserId, $data);
            if (!$updated) {
                throw new \RuntimeException('Asset could not be updated.');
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

    public function deleteUnusedAssetById(int $assetId): bool
    {
        return (new AssetRepository($this->db))->deleteUnusedAssetById($assetId);
    }

    public function getAssetPhotoFilename(int $assetId): ?string
    {
        return (new AssetRepository($this->db))->findAssetPhotoFilename($assetId);
    }
    /**
     * Retrieve full asset details including associated support tickets, condition history, and maintenance jobs.
     *
     * @param int $assetId
     * @return array<string, mixed>|null
     */
    public function getAssetDetail(
        int $assetId,
        ?int $homeOrgUnitId = null,
        bool $allowTemporaryLoan = false
    ): ?array
    {
        $sql = "
            SELECT 
                a.asset_id,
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
                (a.asset_photo_path IS NOT NULL AND a.asset_photo_path <> '') AS reference_photo_available,
                a.description,
                a.current_condition,
                a.lifecycle_status,
                a.registered_at,
                a.updated_at,
                EXISTS (
                    SELECT 1
                    FROM TICKET active_ticket
                    WHERE active_ticket.asset_id = a.asset_id
                      AND active_ticket.deleted_at IS NULL
                      AND active_ticket.status NOT IN ('closed', 'rejected')
                      AND active_ticket.department_review_status <> 'rejected'
                ) AS has_open_ticket,
                at.asset_type_id,
                at.type_name,
                home.org_unit_id AS home_org_unit_id,
                home.unit_name AS home_unit_name,
                home.unit_type AS home_unit_type,
                home_parent.unit_name AS home_parent_unit_name,
                loc.org_unit_id AS current_location_org_unit_id,
                loc.unit_name AS current_location_name,
                loc.unit_name AS location_unit_name,
                loc.unit_type AS current_location_type,
                loc_parent.unit_name AS location_parent_unit_name,
                reg.user_id AS registered_by_user_id,
                reg.full_name AS registered_by_name
            FROM ASSET a
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            INNER JOIN ORG_UNIT home ON home.org_unit_id = a.home_org_unit_id
            LEFT JOIN ORG_UNIT home_parent ON home_parent.org_unit_id = home.parent_org_unit_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = a.current_location_org_unit_id
            LEFT JOIN ORG_UNIT loc_parent ON loc_parent.org_unit_id = loc.parent_org_unit_id
            LEFT JOIN ASSET_DESK_GROUP dg ON dg.desk_group_id = a.desk_group_id
            INNER JOIN APP_USER reg ON reg.user_id = a.registered_by
            WHERE a.asset_id = :aid
        ";
        if ($homeOrgUnitId !== null) {
            if ($allowTemporaryLoan) {
                $sql .= " AND (
                    a.home_org_unit_id = :home_org_unit_id
                    OR EXISTS (
                        SELECT 1 FROM ASSET_TRANSFER loan
                        WHERE loan.asset_id = a.asset_id
                          AND loan.transfer_type = 'temporary'
                          AND loan.status = 'active'
                          AND loan.destination_org_unit_id = :borrower_org_unit_id
                    )
                )";
            } else {
                $sql .= " AND a.home_org_unit_id = :home_org_unit_id";
            }
        }
        $sql .= "
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
        if ($homeOrgUnitId !== null) {
            $stmt->bindValue(':home_org_unit_id', $homeOrgUnitId, PDO::PARAM_INT);
            if ($allowTemporaryLoan) {
                $stmt->bindValue(':borrower_org_unit_id', $homeOrgUnitId, PDO::PARAM_INT);
            }
        }
        $stmt->execute();
        $asset = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$asset) {
            return null;
        }
        $asset = AssetRepository::attachStorageDrivesToAssets($this->db, [$asset])[0];
        // Associated support tickets (full chronological repair history)
        $ticketSql = "
            SELECT 
                t.ticket_id,
                t.ticket_number,
                t.status,
                t.severity,
                t.created_at,
                t.resolved_at,
                t.closed_at,
                cp.problem_name,
                t.manual_problem_description,
                t.problem_details,
                t.resolution_summary,
                t.replaced_components,
                t.affected_worker_name,
                tech.full_name AS assigned_technician_name,
                insp.findings AS inspection_notes
            FROM TICKET t
            LEFT JOIN COMMON_PROBLEM cp ON cp.common_problem_id = t.common_problem_id
            LEFT JOIN TICKET_ASSIGNMENT ta ON ta.assignment_id = (
                SELECT MAX(ta_latest.assignment_id)
                FROM TICKET_ASSIGNMENT ta_latest
                WHERE ta_latest.ticket_id = t.ticket_id
                  AND ta_latest.assignment_status NOT IN ('reassigned', 'cancelled')
            )
            LEFT JOIN APP_USER tech ON tech.user_id = ta.technician_id
            LEFT JOIN TICKET_INSPECTION insp ON insp.inspection_id = (
                SELECT MAX(insp_latest.inspection_id)
                FROM TICKET_INSPECTION insp_latest
                WHERE insp_latest.ticket_id = t.ticket_id
            )
            WHERE t.asset_id = :aid
              AND t.deleted_at IS NULL
            ORDER BY COALESCE(t.resolved_at, t.closed_at, t.created_at) DESC, t.ticket_id DESC
            LIMIT 100
        ";
        $ticketStmt = $this->db->prepare($ticketSql);
        $ticketStmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
        $ticketStmt->execute();
        $tickets = $ticketStmt->fetchAll(PDO::FETCH_ASSOC);
        // Condition verification history
        $condSql = "
            SELECT 
                ch.condition_history_id,
                ch.condition_value,
                ch.verification_method,
                ch.observations,
                ch.verified_at,
                u.full_name AS verifier_name
            FROM ASSET_CONDITION_HISTORY ch
            INNER JOIN APP_USER u ON u.user_id = ch.verified_by
            WHERE ch.asset_id = :aid
            ORDER BY ch.condition_history_id DESC
            LIMIT 15
        ";
        $condStmt = $this->db->prepare($condSql);
        $condStmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
        $condStmt->execute();
        $conditionHistory = $condStmt->fetchAll(PDO::FETCH_ASSOC);
        // Maintenance service jobs
        $jobSql = "
            SELECT 
                sj.job_id,
                sj.job_number,
                sj.comments AS job_notes,
                mv.visit_id,
                mv.visit_date,
                mv.status AS status,
                loc.unit_name AS location_unit_name,
                NULL AS technician_name
            FROM SERVICE_JOB sj
            INNER JOIN MAINTENANCE_VISIT mv ON mv.visit_id = sj.visit_id
            INNER JOIN ORG_UNIT loc ON loc.org_unit_id = mv.location_org_unit_id
            WHERE sj.asset_id = :aid
            ORDER BY mv.visit_date DESC, sj.job_id DESC
            LIMIT 100
        ";
        $jobStmt = $this->db->prepare($jobSql);
        $jobStmt->bindValue(':aid', $assetId, PDO::PARAM_INT);
        $jobStmt->execute();
        $serviceJobs = $jobStmt->fetchAll(PDO::FETCH_ASSOC);

        $repairHistory = [];
        foreach ($tickets as $t) {
            $eventDate = $t['resolved_at'] ?? $t['closed_at'] ?? $t['created_at'] ?? '';
            $issue = $t['problem_name'] ?: ($t['manual_problem_description'] ?: 'Support Ticket');
            $notes = $t['resolution_summary'] ?: ($t['inspection_notes'] ?: null);
            $repairHistory[] = [
                'entry_type' => 'ticket',
                'reference_number' => $t['ticket_number'],
                'event_date' => $eventDate,
                'logged_date' => $t['created_at'] ?? null,
                'resolved_date' => $t['resolved_at'] ?? $t['closed_at'] ?? null,
                'status' => $t['status'],
                'severity' => $t['severity'] ?? null,
                'issue' => $issue,
                'problem_details' => $t['problem_details'] ?? null,
                'technician_name' => $t['assigned_technician_name'] ?? null,
                'resolution_notes' => $notes,
                'replaced_components' => $t['replaced_components'] ?? null,
            ];
        }
        foreach ($serviceJobs as $j) {
            $repairHistory[] = [
                'entry_type' => 'maintenance',
                'reference_number' => $j['job_number'],
                'event_date' => $j['visit_date'] ?? '',
                'logged_date' => $j['visit_date'] ?? null,
                'resolved_date' => ($j['status'] ?? '') === 'completed' ? ($j['visit_date'] ?? null) : null,
                'status' => $j['status'],
                'severity' => null,
                'issue' => 'Scheduled Maintenance' . (!empty($j['location_unit_name']) ? ' (' . $j['location_unit_name'] . ')' : ''),
                'problem_details' => null,
                'technician_name' => $j['technician_name'] ?? null,
                'resolution_notes' => $j['job_notes'] ?? null,
                'replaced_components' => null,
            ];
        }
        usort($repairHistory, static function (array $a, array $b): int {
            return strcmp((string) ($b['event_date'] ?? ''), (string) ($a['event_date'] ?? ''));
        });

        return [
            'asset' => $asset,
            'tickets' => $tickets,
            'condition_history' => $conditionHistory,
            'service_jobs' => $serviceJobs,
            'repair_history' => $repairHistory,
        ];
    }

    /**
     * Retrieve all descendant unit IDs (including the unit itself) recursively.
     *
     * @param int $unitId
     * @return int[]
     */
    public function getSubtreeUnitIds(int $unitId): array
    {
        if ($unitId <= 0) {
            return [];
        }
        $ids = [$unitId];
        $queue = [$unitId];

        while (!empty($queue)) {
            $placeholders = implode(',', array_fill(0, count($queue), '?'));
            $sql = "SELECT org_unit_id FROM ORG_UNIT WHERE parent_org_unit_id IN ($placeholders) AND status = 'active'";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($queue);
            $children = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $queue = [];
            foreach ($children as $cId) {
                $cInt = (int) $cId;
                if (!in_array($cInt, $ids, true)) {
                    $ids[] = $cInt;
                    $queue[] = $cInt;
                }
            }
        }

        return $ids;
    }
}