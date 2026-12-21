<?php

declare(strict_types=1);

namespace App\Domains\Assets;

use PDO;

class AssetDeskGroupRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listGroups(?int $orgUnitId = null): array
    {
        $sql = "
            SELECT
                g.desk_group_id,
                g.org_unit_id,
                g.group_name,
                g.desk_location,
                g.created_by,
                g.created_at,
                ou.unit_name,
                COUNT(a.asset_id) AS asset_count
            FROM ASSET_DESK_GROUP g
            INNER JOIN ORG_UNIT ou ON ou.org_unit_id = g.org_unit_id
            LEFT JOIN ASSET a ON a.desk_group_id = g.desk_group_id
        ";
        if ($orgUnitId !== null && $orgUnitId > 0) {
            $sql .= " WHERE g.org_unit_id = :org_unit_id";
        }
        $sql .= " GROUP BY g.desk_group_id, g.org_unit_id, g.group_name, g.desk_location, g.created_by, g.created_at, ou.unit_name ORDER BY g.group_name ASC";

        $stmt = $this->db->prepare($sql);
        if ($orgUnitId !== null && $orgUnitId > 0) {
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($groups === []) {
            return [];
        }

        $groupIds = array_map(static fn (array $row): int => (int) $row['desk_group_id'], $groups);
        $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
        $memberSql = "
            SELECT
                a.asset_id,
                a.desk_group_id,
                a.serial_number,
                a.manufacturer,
                a.model,
                a.current_condition,
                a.lifecycle_status,
                t.type_name
            FROM ASSET a
            INNER JOIN ASSET_TYPE t ON t.asset_type_id = a.asset_type_id
            WHERE a.desk_group_id IN ({$placeholders})
            ORDER BY t.type_name ASC, a.serial_number ASC
        ";
        $memberStmt = $this->db->prepare($memberSql);
        foreach ($groupIds as $idx => $gid) {
            $memberStmt->bindValue($idx + 1, $gid, PDO::PARAM_INT);
        }
        $memberStmt->execute();
        $membersByGroup = [];
        foreach ($memberStmt->fetchAll(PDO::FETCH_ASSOC) as $member) {
            $gid = (int) $member['desk_group_id'];
            $membersByGroup[$gid][] = $member;
        }

        foreach ($groups as &$group) {
            $gid = (int) $group['desk_group_id'];
            $group['desk_group_id'] = $gid;
            $group['org_unit_id'] = (int) $group['org_unit_id'];
            $group['asset_count'] = (int) $group['asset_count'];
            $group['assets'] = $membersByGroup[$gid] ?? [];
        }
        unset($group);

        return $groups;
    }

    public function findGroupById(int $deskGroupId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT desk_group_id, org_unit_id, group_name, desk_location FROM ASSET_DESK_GROUP WHERE desk_group_id = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $deskGroupId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * @param array<int, int> $assetIds
     */
    public function createGroup(
        int $orgUnitId,
        string $groupName,
        ?string $deskLocation,
        int $createdBy,
        array $assetIds = []
    ): int {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }
        try {
            $stmt = $this->db->prepare("
                INSERT INTO ASSET_DESK_GROUP (org_unit_id, group_name, desk_location, created_by)
                VALUES (:org_unit_id, :group_name, :desk_location, :created_by)
            ");
            $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
            $stmt->bindValue(':group_name', $groupName, PDO::PARAM_STR);
            $stmt->bindValue(':desk_location', $deskLocation, $deskLocation !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':created_by', $createdBy, PDO::PARAM_INT);
            $stmt->execute();
            $groupId = (int) $this->db->lastInsertId();

            if ($assetIds !== []) {
                $this->assignAssets($groupId, $orgUnitId, $assetIds);
            }

            if ($ownsTx) {
                $this->db->commit();
            }
            return $groupId;
        } catch (\Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<int, int> $assetIds
     */
    public function assignAssets(?int $deskGroupId, ?int $scopedOrgUnitId, array $assetIds): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $assetIds), static fn (int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $sql = "UPDATE ASSET SET desk_group_id = ? WHERE asset_id IN ({$placeholders})";
        if ($scopedOrgUnitId !== null && $scopedOrgUnitId > 0) {
            $sql .= " AND home_org_unit_id = ?";
        }
        $stmt = $this->db->prepare($sql);
        $pos = 1;
        if ($deskGroupId !== null && $deskGroupId > 0) {
            $stmt->bindValue($pos++, $deskGroupId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($pos++, null, PDO::PARAM_NULL);
        }
        foreach ($cleanIds as $aid) {
            $stmt->bindValue($pos++, $aid, PDO::PARAM_INT);
        }
        if ($scopedOrgUnitId !== null && $scopedOrgUnitId > 0) {
            $stmt->bindValue($pos++, $scopedOrgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->rowCount();
    }

    public function deleteGroup(int $deskGroupId, ?int $scopedOrgUnitId = null): bool
    {
        $sql = 'DELETE FROM ASSET_DESK_GROUP WHERE desk_group_id = :id';
        if ($scopedOrgUnitId !== null && $scopedOrgUnitId > 0) {
            $sql .= ' AND org_unit_id = :org_unit_id';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id', $deskGroupId, PDO::PARAM_INT);
        if ($scopedOrgUnitId !== null && $scopedOrgUnitId > 0) {
            $stmt->bindValue(':org_unit_id', $scopedOrgUnitId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCandidateAssets(int $orgUnitId, int $excludeDeskGroupId): array
    {
        $sql = "
            SELECT
                a.asset_id,
                a.serial_number,
                a.manufacturer,
                a.model,
                a.desk_group_id,
                dg.group_name AS desk_group_name,
                t.type_name
            FROM ASSET a
            INNER JOIN ASSET_TYPE t ON t.asset_type_id = a.asset_type_id
            LEFT JOIN ASSET_DESK_GROUP dg ON dg.desk_group_id = a.desk_group_id
            WHERE a.home_org_unit_id = :org_unit_id
              AND (a.desk_group_id IS NULL OR a.desk_group_id <> :exclude_gid)
            ORDER BY (a.desk_group_id IS NOT NULL) ASC, t.type_name ASC, a.serial_number ASC
            LIMIT 200
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
        $stmt->bindValue(':exclude_gid', $excludeDeskGroupId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
