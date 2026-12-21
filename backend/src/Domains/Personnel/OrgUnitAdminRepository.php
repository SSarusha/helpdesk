<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use PDO;

/**
 * Repository for Organization Units (Departments & Branches) management,
 * hierarchy resolution, officer assignments (AO/BO), and facility metadata.
 */
class OrgUnitAdminRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retrieve organizational units with optional status and unit_type filters.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOrgUnits(?string $status = null, ?string $type = null): array
    {
        $where = [];
        $params = [];

        if ($status !== null && $status !== '' && $status !== 'all') {
            $where[] = 'o.status = :status';
            $params[':status'] = $status;
        }

        if ($type !== null && $type !== '' && $type !== 'all') {
            $where[] = 'o.unit_type = :type';
            $params[':type'] = $type;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT 
                o.org_unit_id,
                o.parent_org_unit_id,
                o.unit_name,
                o.unit_type,
                o.status,
                o.address,
                o.contact_phone,
                o.intercom_extension,
                o.contact_email,
                o.network_info,
                o.head_of_unit,
                o.notes,
                p.unit_name AS parent_unit_name,
                p.unit_type AS parent_unit_type,
                (
                    SELECT COUNT(*)
                    FROM APP_USER u
                    WHERE u.org_unit_id = o.org_unit_id AND u.account_status = 'active'
                ) AS active_personnel_count,
                (
                    SELECT COUNT(*)
                    FROM ORG_UNIT b
                    WHERE b.parent_org_unit_id = o.org_unit_id AND b.status = 'active'
                ) AS active_branches_count
            FROM ORG_UNIT o
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
            {$whereClause}
            ORDER BY (o.parent_org_unit_id IS NULL) DESC, p.unit_name ASC, o.unit_name ASC
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve the structured N-level hierarchy tree supporting unlimited arbitrary nesting depth.
     *
     * @param string|null $status 'active', 'inactive', or null for all.
     * @return array<int, array<string, mixed>>
     */
    public function getHierarchyTree(?string $status = 'active'): array
    {
        $statusCondition = ($status !== null && $status !== 'all') ? "WHERE o.status = :status" : '';

        // 1. Fetch all units matching status
        $sqlUnits = "
            SELECT 
                o.org_unit_id,
                o.parent_org_unit_id,
                o.unit_name,
                o.unit_type,
                o.status,
                o.address,
                o.contact_phone,
                o.intercom_extension,
                o.contact_email,
                o.network_info,
                o.head_of_unit,
                o.notes,
                (
                    SELECT COUNT(*)
                    FROM APP_USER u
                    WHERE u.org_unit_id = o.org_unit_id AND u.account_status = 'active'
                ) AS active_personnel_count,
                (
                    SELECT COUNT(*)
                    FROM ASSET a
                    WHERE a.current_location_org_unit_id = o.org_unit_id
                ) AS assets_count
            FROM ORG_UNIT o
            {$statusCondition}
            ORDER BY o.unit_name ASC
        ";

        $stmtUnits = $this->db->prepare($sqlUnits);
        if ($statusCondition !== '') {
            $stmtUnits->bindValue(':status', $status, PDO::PARAM_STR);
        }
        $stmtUnits->execute();
        $allUnits = $stmtUnits->fetchAll(PDO::FETCH_ASSOC);

        // 2. Fetch active officers (AO / BO) across all units
        $sqlOfficers = "
            SELECT 
                u.user_id,
                u.org_unit_id,
                u.employee_number,
                u.full_name,
                u.username,
                u.email,
                u.designation,
                u.contact_number,
                u.joined_date,
                u.account_status
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            WHERE u.account_status = 'active'
              AND u.retired_date IS NULL
              AND r.role_name = 'SYSTEM_USER'
        ";
        $stmtOfficers = Database::queryStatement($this->db, $sqlOfficers);
        $officers = $stmtOfficers->fetchAll(PDO::FETCH_ASSOC);

        $officersByUnit = [];
        foreach ($officers as $officer) {
            $unitId = (int) $officer['org_unit_id'];
            $desig = (string) ($officer['designation'] ?? '');
            $type = (stripos($desig, 'BO') !== false || stripos($desig, 'Branch') !== false) ? 'BO' : 'AO';
            if (!isset($officersByUnit[$unitId][$type])) {
                $officersByUnit[$unitId][$type] = $officer;
            }
        }

        // 3. Index all units as tree nodes
        $nodes = [];
        foreach ($allUnits as $unit) {
            $uId = (int) $unit['org_unit_id'];
            $unit['active_ao'] = $officersByUnit[$uId]['AO'] ?? null;
            $unit['active_bo'] = $officersByUnit[$uId]['BO'] ?? null;
            $unit['children'] = [];
            $nodes[$uId] = $unit;
        }

        // 4. Assemble tree recursively in memory
        $tree = [];
        foreach ($nodes as $uId => &$node) {
            $parentId = $node['parent_org_unit_id'] !== null ? (int) $node['parent_org_unit_id'] : null;
            if ($parentId !== null && isset($nodes[$parentId])) {
                $nodes[$parentId]['children'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        unset($node);

        // 5. Annotate depth, path_string, and preserve backward-compatible 'branches' alias
        $assignPaths = function (&$list, $depth = 0, $parentPath = '') use (&$assignPaths) {
            foreach ($list as &$item) {
                $item['depth'] = $depth;
                $item['path_string'] = $parentPath !== '' ? ($parentPath . ' → ' . $item['unit_name']) : $item['unit_name'];
                $item['branches'] = &$item['children'];
                $item['branches_count'] = count($item['children']);
                if (!empty($item['children'])) {
                    $assignPaths($item['children'], $depth + 1, $item['path_string']);
                }
            }
        };
        $assignPaths($tree);

        return $tree;
    }

    /**
     * Retrieve flattened depth-first list of organizational units with indentation and hierarchy path.
     * Useful for dropdown selectors and autocomplete lookups.
     *
     * @param string|null $status
     * @return array<int, array<string, mixed>>
     */
    public function getFlattenedHierarchy(?string $status = 'active'): array
    {
        $tree = $this->getHierarchyTree($status);
        $flattened = [];

        $flatten = function ($list) use (&$flatten, &$flattened) {
            foreach ($list as $item) {
                $depth = (int) ($item['depth'] ?? 0);
                $flattened[] = [
                    'org_unit_id' => (int) $item['org_unit_id'],
                    'parent_org_unit_id' => $item['parent_org_unit_id'] !== null ? (int) $item['parent_org_unit_id'] : null,
                    'unit_name' => (string) $item['unit_name'],
                    'unit_type' => (string) $item['unit_type'],
                    'status' => (string) $item['status'],
                    'depth' => $depth,
                    'path_string' => (string) ($item['path_string'] ?? $item['unit_name']),
                    'indent_label' => str_repeat('   ', $depth) . ($depth > 0 ? '└ ' : '') . $item['unit_name'],
                    'children_count' => count($item['children'] ?? []),
                    'active_personnel_count' => (int) ($item['active_personnel_count'] ?? 0),
                    'assets_count' => (int) ($item['assets_count'] ?? 0),
                    'active_ao' => $item['active_ao'] ?? null,
                    'active_bo' => $item['active_bo'] ?? null,
                ];

                if (!empty($item['children'])) {
                    $flatten($item['children']);
                }
            }
        };

        $flatten($tree);
        return $flattened;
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

    /**
     * Get ancestor breadcrumb path string (e.g. "GMR office → AGM (Admin) → Pension Branch").
     */
    public function getUnitBreadcrumbPath(int $unitId): string
    {
        if ($unitId <= 0) {
            return '';
        }
        $names = [];
        $currentId = $unitId;
        $visited = [];

        while ($currentId > 0 && !in_array($currentId, $visited, true)) {
            $visited[] = $currentId;
            $stmt = $this->db->prepare("SELECT parent_org_unit_id, unit_name FROM ORG_UNIT WHERE org_unit_id = :id");
            $stmt->execute([':id' => $currentId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                break;
            }
            array_unshift($names, (string) $row['unit_name']);
            $currentId = $row['parent_org_unit_id'] !== null ? (int) $row['parent_org_unit_id'] : 0;
        }

        return implode(' → ', $names);
    }

    /**
     * Retrieve complete details for a single organization unit, including parent,
     * child branches, active AO/BO officers, officer history, and personnel/asset statistics.
     *
     * @param int $orgUnitId
     * @return array<string, mixed>|null
     */
    public function getOrgUnitDetail(int $orgUnitId): ?array
    {
        $sql = "
            SELECT 
                o.org_unit_id,
                o.parent_org_unit_id,
                o.unit_name,
                o.unit_type,
                o.status,
                o.address,
                o.contact_phone,
                o.intercom_extension,
                o.contact_email,
                o.network_info,
                o.head_of_unit,
                o.notes,
                p.unit_name AS parent_unit_name,
                p.unit_type AS parent_unit_type
            FROM ORG_UNIT o
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
            WHERE o.org_unit_id = :id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id', $orgUnitId, PDO::PARAM_INT);
        $stmt->execute();
        $unit = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$unit) {
            return null;
        }

        // 1. Child branches (if this unit is a department)
        $sqlChildren = "
            SELECT 
                b.org_unit_id,
                b.unit_name,
                b.unit_type,
                b.status,
                b.contact_phone,
                b.intercom_extension,
                b.head_of_unit,
                (
                    SELECT COUNT(*)
                    FROM APP_USER u
                    WHERE u.org_unit_id = b.org_unit_id AND u.account_status = 'active'
                ) AS active_personnel_count
            FROM ORG_UNIT b
            WHERE b.parent_org_unit_id = :id
            ORDER BY b.unit_name ASC
        ";
        $stmtChildren = $this->db->prepare($sqlChildren);
        $stmtChildren->bindValue(':id', $orgUnitId, PDO::PARAM_INT);
        $stmtChildren->execute();
        $unit['branches'] = $stmtChildren->fetchAll(PDO::FETCH_ASSOC);

        // 2. Current Active AO (Administrative Officer)
        $unit['active_ao'] = $this->getActiveOfficer($orgUnitId, 'AO');

        // 3. Current Active BO (Branch Officer)
        $unit['active_bo'] = $this->getActiveOfficer($orgUnitId, 'BO');

        // 4. Officer History (Retired or previous AO/BO officers for this branch)
        $sqlHistory = "
            SELECT 
                u.user_id,
                u.employee_number,
                u.full_name,
                u.username,
                u.email,
                u.designation,
                u.contact_number,
                u.joined_date,
                u.retired_date,
                u.account_status
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            WHERE u.org_unit_id = :id
              AND (
                  r.role_name = 'SYSTEM_USER'
                  OR u.designation LIKE '%AO%'
                  OR u.designation LIKE '%BO%'
                  OR u.designation LIKE '%Administrative%'
                  OR u.designation LIKE '%Branch%'
              )
              AND (u.retired_date IS NOT NULL OR u.account_status != 'active')
            ORDER BY COALESCE(u.retired_date, u.joined_date) DESC
        ";
        $stmtHistory = $this->db->prepare($sqlHistory);
        $stmtHistory->bindValue(':id', $orgUnitId, PDO::PARAM_INT);
        $stmtHistory->execute();
        $unit['officer_history'] = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

        // 5. Personnel & Asset Statistics
        $sqlStats = "
            SELECT
                (SELECT COUNT(*) FROM APP_USER WHERE org_unit_id = :id1 AND account_status = 'active') AS total_active_personnel,
                (
                    SELECT COUNT(*)
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON u.role_id = r.role_id
                    WHERE u.org_unit_id = :id2 AND u.account_status = 'active' AND r.role_name = 'TECHNICIAN'
                ) AS active_technicians,
                (
                    SELECT COUNT(*)
                    FROM APP_USER u
                    INNER JOIN APP_ROLE r ON u.role_id = r.role_id
                    WHERE u.org_unit_id = :id3 AND u.account_status = 'active' AND r.role_name = 'SUBJECT'
                ) AS active_subjects,
                (
                    SELECT COUNT(*)
                    FROM ASSET
                    WHERE current_location_org_unit_id = :id4
                ) AS assets_located_count,
                (
                    SELECT COUNT(*)
                    FROM ASSET
                    WHERE home_org_unit_id = :id5
                ) AS assets_registered_count
        ";
        $stmtStats = $this->db->prepare($sqlStats);
        $stmtStats->bindValue(':id1', $orgUnitId, PDO::PARAM_INT);
        $stmtStats->bindValue(':id2', $orgUnitId, PDO::PARAM_INT);
        $stmtStats->bindValue(':id3', $orgUnitId, PDO::PARAM_INT);
        $stmtStats->bindValue(':id4', $orgUnitId, PDO::PARAM_INT);
        $stmtStats->bindValue(':id5', $orgUnitId, PDO::PARAM_INT);
        $stmtStats->execute();
        $unit['statistics'] = $stmtStats->fetch(PDO::FETCH_ASSOC) ?: [];

        return $unit;
    }

    /**
     * Retrieve the single active officer of a specific designation ('AO' or 'BO') for a branch.
     *
     * @param int $orgUnitId
     * @param string $officerType 'AO' or 'BO'
     * @return array<string, mixed>|null
     */
    public function getActiveOfficer(int $orgUnitId, string $officerType): ?array
    {
        $officerType = strtoupper(trim($officerType));

        switch ($officerType) {
            case 'AO':
                $designationPattern = '%Administrative%';
                break;
            case 'BO':
                $designationPattern = '%Branch%';
                break;
            default:
                $designationPattern = '%' . $officerType . '%';
                break;
        }

        $nullDesignationClause = $officerType === 'AO'
            ? "\n                  OR u.designation IS NULL\n                  OR TRIM(u.designation) = ''"
            : '';

        $sql = "
            SELECT 
                u.user_id,
                u.employee_number,
                u.full_name,
                u.username,
                u.email,
                u.designation,
                u.contact_number,
                u.joined_date,
                u.account_status
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            WHERE u.org_unit_id = :unit_id
              AND u.account_status = 'active'
              AND u.retired_date IS NULL
              AND r.role_name = 'SYSTEM_USER'
              AND (
                  UPPER(TRIM(u.designation)) = :exact_type
                  OR u.designation LIKE :pattern{$nullDesignationClause}
              )
            ORDER BY CASE WHEN u.designation IS NOT NULL AND TRIM(u.designation) != '' THEN 0 ELSE 1 END, u.user_id ASC
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':exact_type', $officerType, PDO::PARAM_STR);
        $stmt->bindValue(':pattern', $designationPattern, PDO::PARAM_STR);
        $stmt->execute();
        $officer = $stmt->fetch(PDO::FETCH_ASSOC);

        return $officer !== false ? $officer : null;
    }

    /**
     * Check if a unit has active dependencies preventing safe deactivation.
     *
     * @param int $orgUnitId
     * @return array{active_users: int, active_assets: int, active_branches: int}
     */
    public function getActiveDependencies(int $orgUnitId): array
    {
        $sql = "
            SELECT
                (SELECT COUNT(*) FROM APP_USER WHERE org_unit_id = :id1 AND account_status = 'active') AS active_users,
                (SELECT COUNT(*) FROM ASSET WHERE (current_location_org_unit_id = :id2 OR home_org_unit_id = :id2b) AND lifecycle_status != 'retired') AS active_assets,
                (SELECT COUNT(*) FROM ORG_UNIT WHERE parent_org_unit_id = :id3 AND status = 'active') AS active_branches
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id1', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id2', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id2b', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id3', $orgUnitId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'active_users' => (int) ($row['active_users'] ?? 0),
            'active_assets' => (int) ($row['active_assets'] ?? 0),
            'active_branches' => (int) ($row['active_branches'] ?? 0),
        ];
    }

    /**
     * Check if an organizational unit name already exists under the same parent.
     */
    public function isNameTakenUnderParent(string $unitName, ?int $parentOrgUnitId, ?int $excludeOrgUnitId = null): bool
    {
        $sql = "
            SELECT 1 
            FROM ORG_UNIT 
            WHERE unit_name = :unit_name 
              AND (
                  (parent_org_unit_id IS NULL AND :parent_id IS NULL)
                  OR parent_org_unit_id = :parent_id2
              )
        ";
        if ($excludeOrgUnitId !== null && $excludeOrgUnitId > 0) {
            $sql .= " AND org_unit_id != :exclude_id";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':unit_name', trim($unitName), PDO::PARAM_STR);
        $stmt->bindValue(':parent_id', $parentOrgUnitId, $parentOrgUnitId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':parent_id2', $parentOrgUnitId, $parentOrgUnitId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        if ($excludeOrgUnitId !== null && $excludeOrgUnitId > 0) {
            $stmt->bindValue(':exclude_id', $excludeOrgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Insert a new organizational unit.
     *
     * @param array<string, mixed> $data
     * @return int Created org_unit_id
     */
    public function createOrgUnit(array $data): int
    {
        $sql = "
            INSERT INTO ORG_UNIT (
                parent_org_unit_id,
                unit_name,
                unit_type,
                status,
                address,
                contact_phone,
                intercom_extension,
                contact_email,
                network_info,
                head_of_unit,
                notes
            ) VALUES (
                :parent_org_unit_id,
                :unit_name,
                :unit_type,
                :status,
                :address,
                :contact_phone,
                :intercom_extension,
                :contact_email,
                :network_info,
                :head_of_unit,
                :notes
            )
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':parent_org_unit_id', $data['parent_org_unit_id'] ?? null, empty($data['parent_org_unit_id']) ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':unit_name', $data['unit_name'], PDO::PARAM_STR);
        $stmt->bindValue(':unit_type', $data['unit_type'] ?? 'branch', PDO::PARAM_STR);
        $stmt->bindValue(':status', $data['status'] ?? 'active', PDO::PARAM_STR);
        $stmt->bindValue(':address', $data['address'] ?? null, empty($data['address']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':contact_phone', $data['contact_phone'] ?? null, empty($data['contact_phone']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':intercom_extension', $data['intercom_extension'] ?? null, empty($data['intercom_extension']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':intercom_extension', $data['intercom_extension'] ?? null, empty($data['intercom_extension']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':contact_email', $data['contact_email'] ?? null, empty($data['contact_email']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':network_info', $data['network_info'] ?? null, empty($data['network_info']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':head_of_unit', $data['head_of_unit'] ?? null, empty($data['head_of_unit']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':notes', $data['notes'] ?? null, empty($data['notes']) ? PDO::PARAM_NULL : PDO::PARAM_STR);

        $stmt->execute();

        return (int) $this->db->lastInsertId();
    }

    /**
     * Update an existing organizational unit.
     *
     * @param int $orgUnitId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function updateOrgUnit(int $orgUnitId, array $data): bool
    {
        $fields = [
            'unit_name = :unit_name',
            'unit_type = :unit_type',
            'address = :address',
            'contact_phone = :contact_phone',
            'intercom_extension = :intercom_extension',
            'contact_email = :contact_email',
            'network_info = :network_info',
            'head_of_unit = :head_of_unit',
            'notes = :notes',
        ];

        if (array_key_exists('parent_org_unit_id', $data)) {
            $fields[] = 'parent_org_unit_id = :parent_org_unit_id';
        }

        if (isset($data['status'])) {
            $fields[] = 'status = :status';
        }

        $sql = "UPDATE ORG_UNIT SET " . implode(', ', $fields) . " WHERE org_unit_id = :org_unit_id";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':unit_name', $data['unit_name'], PDO::PARAM_STR);
        $stmt->bindValue(':unit_type', $data['unit_type'], PDO::PARAM_STR);
        $stmt->bindValue(':address', $data['address'] ?? null, empty($data['address']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':contact_phone', $data['contact_phone'] ?? null, empty($data['contact_phone']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':intercom_extension', $data['intercom_extension'] ?? null, empty($data['intercom_extension']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':contact_email', $data['contact_email'] ?? null, empty($data['contact_email']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':network_info', $data['network_info'] ?? null, empty($data['network_info']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':head_of_unit', $data['head_of_unit'] ?? null, empty($data['head_of_unit']) ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':notes', $data['notes'] ?? null, empty($data['notes']) ? PDO::PARAM_NULL : PDO::PARAM_STR);

        if (array_key_exists('parent_org_unit_id', $data)) {
            $stmt->bindValue(
                ':parent_org_unit_id',
                $data['parent_org_unit_id'] ?: null,
                empty($data['parent_org_unit_id']) ? PDO::PARAM_NULL : PDO::PARAM_INT
            );
        }

        if (isset($data['status'])) {
            $stmt->bindValue(':status', $data['status'], PDO::PARAM_STR);
        }

        return $stmt->execute();
    }

    /**
     * Update unit active/inactive status.
     */
    public function setOrgUnitStatus(int $orgUnitId, string $status): bool
    {
        $sql = "UPDATE ORG_UNIT SET status = :status WHERE org_unit_id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':id', $orgUnitId, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /**
     * Look up an active/registered user's role_name.
     */
    public function getUserRole(int $userId): ?string
    {
        $sql = "
            SELECT r.role_name
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON u.role_id = r.role_id
            WHERE u.user_id = :user_id
            LIMIT 1
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $role = $stmt->fetchColumn();

        return $role !== false ? (string) $role : null;
    }

    /**
     * Count all schema references that prevent permanently deleting an organizational unit.
     *
     * @return array{child_units: int, users: int, assets: int, visits: int, service_jobs: int}
     */
    public function getDeletionDependencies(int $orgUnitId): array
    {
        $sql = "
            SELECT
                (SELECT COUNT(*) FROM ORG_UNIT WHERE parent_org_unit_id = :id1) AS child_units,
                (SELECT COUNT(*) FROM APP_USER WHERE org_unit_id = :id2) AS users,
                (SELECT COUNT(*) FROM ASSET WHERE home_org_unit_id = :id3a OR current_location_org_unit_id = :id3b) AS assets,
                (SELECT COUNT(*) FROM MAINTENANCE_VISIT WHERE location_org_unit_id = :id4) AS visits,
                (SELECT COUNT(*) FROM SERVICE_JOB WHERE section_org_unit_id = :id5) AS service_jobs
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id1', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id2', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id3a', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id3b', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id4', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':id5', $orgUnitId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'child_units' => (int) ($row['child_units'] ?? 0),
            'users' => (int) ($row['users'] ?? 0),
            'assets' => (int) ($row['assets'] ?? 0),
            'visits' => (int) ($row['visits'] ?? 0),
            'service_jobs' => (int) ($row['service_jobs'] ?? 0),
        ];
    }

    /**
     * Permanently delete an unreferenced organizational unit row.
     */
    public function deleteOrgUnit(int $orgUnitId): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("DELETE FROM ORG_UNIT WHERE org_unit_id = :id");
            $stmt->bindValue(':id', $orgUnitId, PDO::PARAM_INT);
            $stmt->execute();

            $deleted = $stmt->rowCount() > 0;
            $this->db->commit();
            return $deleted;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}

