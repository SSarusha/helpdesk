<?php

declare(strict_types=1);

namespace App\Domains\Network;

use App\Core\Database;
use InvalidArgumentException;
use PDO;
use Throwable;

class NetworkRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function getBranchNetwork(int $orgUnitId): ?array
    {
        $stmt = $this->db->prepare($this->branchSelectSql() . "
            WHERE o.org_unit_id = :org_unit_id
              AND o.unit_type = 'branch'
              AND o.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([':org_unit_id' => $orgUnitId]);
        $branch = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$branch) {
            return null;
        }

        $connStmt = $this->db->prepare($this->connectionSelectSql() . "
            WHERE c.org_unit_id = :org_unit_id
            ORDER BY c.connection_id ASC
        ");
        $connStmt->execute([':org_unit_id' => $orgUnitId]);
        $branch['connections'] = $connStmt->fetchAll(PDO::FETCH_ASSOC);

        return $branch;
    }

    public function getActiveBranchNetworks(): array
    {
        $branches = Database::queryStatement($this->db, $this->branchSelectSql() . "
            WHERE o.unit_type = 'branch'
              AND o.status = 'active'
            ORDER BY p.unit_name, o.unit_name
        ")->fetchAll(PDO::FETCH_ASSOC);

        $connections = Database::queryStatement($this->db, $this->connectionSelectSql() . "
            INNER JOIN ORG_UNIT o ON o.org_unit_id = c.org_unit_id
            WHERE o.unit_type = 'branch'
              AND o.status = 'active'
            ORDER BY c.org_unit_id ASC, c.connection_id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $grouped = [];
        foreach ($connections as $conn) {
            $grouped[(int) $conn['org_unit_id']][] = $conn;
        }

        foreach ($branches as &$branch) {
            $id = (int) $branch['org_unit_id'];
            $branch['connections'] = $grouped[$id] ?? [];
        }
        unset($branch);

        return $branches;
    }

    public function getBranchNetworkHistory(int $orgUnitId): array
    {
        $stmt = $this->db->prepare($this->historySql() . "
            WHERE h.org_unit_id = :org_unit_id
              AND h.archive_reason = 'expired'
            ORDER BY h.archived_at DESC, h.history_id DESC
        ");
        $stmt->execute([':org_unit_id' => $orgUnitId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getActiveBranchNetworkHistory(): array
    {
        $stmt = Database::queryStatement($this->db, $this->historySql() . "
            WHERE o.unit_type = 'branch'
              AND o.status = 'active'
              AND h.archive_reason = 'expired'
            ORDER BY p.unit_name, o.unit_name, h.archived_at DESC, h.history_id DESC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function archiveExpiredBranchNetworks(): void
    {
        $this->db->beginTransaction();

        try {
            $expired = Database::queryStatement($this->db, "
                SELECT
                    c.connection_id,
                    c.org_unit_id,
                    o.unit_name,
                    c.connection_number,
                    c.service_provider,
                    c.connection_type,
                    c.package_name,
                    c.package_price,
                    c.reload_date,
                    c.expiry_date,
                    c.updated_by,
                    c.updated_at
                FROM BRANCH_NETWORK_CONNECTION c
                INNER JOIN ORG_UNIT o ON o.org_unit_id = c.org_unit_id
                WHERE o.unit_type = 'branch'
                  AND o.status = 'active'
                  AND c.expiry_date < CURRENT_DATE
                ORDER BY c.connection_id
                FOR UPDATE
            ")->fetchAll(PDO::FETCH_ASSOC);

            $delete = $this->db->prepare("
                DELETE FROM BRANCH_NETWORK_CONNECTION
                WHERE connection_id = :connection_id
            ");

            foreach ($expired as $conn) {
                $this->insertHistory($conn);
                $this->notifyBranchAndAdmins(
                    (int) $conn['org_unit_id'],
                    'network_expired',
                    sprintf(
                        'Network package "%s" (%s · %s) for %s expired on %s and was moved to Expired packages (Ref #%d).',
                        (string) $conn['package_name'],
                        strtoupper((string) $conn['service_provider']),
                        (string) $conn['connection_number'],
                        (string) $conn['unit_name'],
                        (string) $conn['expiry_date'],
                        (int) $conn['connection_id']
                    )
                );
                $delete->execute([':connection_id' => $conn['connection_id']]);
            }

            $expiringSoon = Database::queryStatement($this->db, "
                SELECT
                    c.connection_id,
                    c.org_unit_id,
                    o.unit_name,
                    c.connection_number,
                    c.service_provider,
                    c.package_name,
                    c.expiry_date
                FROM BRANCH_NETWORK_CONNECTION c
                INNER JOIN ORG_UNIT o ON o.org_unit_id = c.org_unit_id
                WHERE o.unit_type = 'branch'
                  AND o.status = 'active'
                  AND c.expiry_date >= CURRENT_DATE
                  AND c.expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY)
                ORDER BY c.expiry_date ASC, c.connection_id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($expiringSoon as $conn) {
                $this->notifyBranchAndAdmins(
                    (int) $conn['org_unit_id'],
                    'network_expiring_soon',
                    sprintf(
                        'Network package "%s" (%s · %s) for %s expires on %s (Ref #%d).',
                        (string) $conn['package_name'],
                        strtoupper((string) $conn['service_provider']),
                        (string) $conn['connection_number'],
                        (string) $conn['unit_name'],
                        (string) $conn['expiry_date'],
                        (int) $conn['connection_id']
                    )
                );
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function notifyBranchAndAdmins(int $orgUnitId, string $notificationType, string $message): void
    {
        $recipientsStmt = $this->db->prepare("
            SELECT DISTINCT u.user_id
            FROM APP_USER u
            INNER JOIN APP_ROLE r ON r.role_id = u.role_id
            WHERE u.account_status = 'active'
              AND (
                  r.role_name IN ('ADMIN', 'SUPER_ADMIN')
                  OR (r.role_name = 'SYSTEM_USER' AND u.org_unit_id = :org_unit_id)
              )
        ");
        $recipientsStmt->execute([':org_unit_id' => $orgUnitId]);
        $userIds = $recipientsStmt->fetchAll(PDO::FETCH_COLUMN);
        if ($userIds === []) {
            return;
        }

        $existsStmt = $this->db->prepare("
            SELECT 1
            FROM NOTIFICATION
            WHERE user_id = :user_id
              AND notification_type = :notification_type
              AND message = :message
            LIMIT 1
        ");
        $insertStmt = $this->db->prepare("
            INSERT INTO NOTIFICATION (user_id, notification_type, message)
            VALUES (:user_id, :notification_type, :message)
        ");

        foreach ($userIds as $rawUserId) {
            $userId = (int) $rawUserId;
            $existsStmt->execute([
                ':user_id' => $userId,
                ':notification_type' => $notificationType,
                ':message' => $message,
            ]);
            if ($existsStmt->fetchColumn() !== false) {
                continue;
            }
            $insertStmt->execute([
                ':user_id' => $userId,
                ':notification_type' => $notificationType,
                ':message' => $message,
            ]);
        }
    }

    /**
     * @param array<int, array{
     *   connection_id?: int|null,
     *   connection_number: string,
     *   service_provider: string,
     *   package_name: string,
     *   reload_date: string,
     *   expiry_date: string
     * }> $connections
     */
    public function saveBranchConnections(
        int $orgUnitId,
        array $connections,
        int $userId,
        bool $updateContact = false,
        ?string $contactPhone = null,
        ?string $intercomExtension = null
    ): void {
        $this->db->beginTransaction();

        try {
            $branchLookup = $this->db->prepare("
                SELECT org_unit_id
                FROM ORG_UNIT
                WHERE org_unit_id = :org_unit_id
                  AND unit_type = 'branch'
                  AND status = 'active'
                FOR UPDATE
            ");
            $branchLookup->execute([':org_unit_id' => $orgUnitId]);
            if (!$branchLookup->fetch(PDO::FETCH_ASSOC)) {
                throw new InvalidArgumentException('The selected unit is not an active branch.');
            }

            if ($updateContact) {
                $contactStmt = $this->db->prepare("
                    UPDATE ORG_UNIT
                    SET contact_phone = :contact_phone,
                        intercom_extension = :intercom_extension
                    WHERE org_unit_id = :org_unit_id
                ");
                $contactStmt->bindValue(':contact_phone', $contactPhone, $contactPhone !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $contactStmt->bindValue(':intercom_extension', $intercomExtension, $intercomExtension !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
                $contactStmt->bindValue(':org_unit_id', $orgUnitId, PDO::PARAM_INT);
                $contactStmt->execute();
            }

            $connLookup = $this->db->prepare("
                SELECT connection_id, (expiry_date < CURRENT_DATE) AS is_expired
                FROM BRANCH_NETWORK_CONNECTION
                WHERE connection_id = :connection_id
                  AND org_unit_id = :org_unit_id
                FOR UPDATE
            ");

            $insertStmt = $this->db->prepare("
                INSERT INTO BRANCH_NETWORK_CONNECTION (
                    org_unit_id,
                    connection_number,
                    service_provider,
                    package_name,
                    package_price,
                    reload_date,
                    expiry_date,
                    updated_by,
                    updated_at
                ) VALUES (
                    :org_unit_id,
                    :connection_number,
                    :service_provider,
                    :package_name,
                    :package_price,
                    :reload_date,
                    :expiry_date,
                    :updated_by,
                    CURRENT_TIMESTAMP
                )
            ");

            $updateStmt = $this->db->prepare("
                UPDATE BRANCH_NETWORK_CONNECTION
                SET connection_number = :connection_number,
                    service_provider = :service_provider,
                    package_name = :package_name,
                    package_price = :package_price,
                    reload_date = :reload_date,
                    expiry_date = :expiry_date,
                    updated_by = :updated_by,
                    updated_at = CURRENT_TIMESTAMP
                WHERE connection_id = :connection_id
                  AND org_unit_id = :org_unit_id
            ");

            foreach ($connections as $conn) {
                $connectionId = $conn['connection_id'] ?? null;
                if ($connectionId !== null && $connectionId > 0) {
                    $connLookup->execute([
                        ':connection_id' => $connectionId,
                        ':org_unit_id' => $orgUnitId,
                    ]);
                    $existing = $connLookup->fetch(PDO::FETCH_ASSOC);
                    if (!$existing) {
                        throw new InvalidArgumentException('One or more selected connections do not belong to this branch.');
                    }
                    if ((bool) $existing['is_expired']) {
                        throw new InvalidArgumentException('This network package has expired and cannot be changed. Refresh the list and add a new connection.');
                    }
                    $updateStmt->execute([
                        ':connection_number' => $conn['connection_number'],
                        ':service_provider' => $conn['service_provider'],
                        ':package_name' => $conn['package_name'],
                        ':package_price' => $conn['package_price'],
                        ':reload_date' => $conn['reload_date'],
                        ':expiry_date' => $conn['expiry_date'],
                        ':updated_by' => $userId,
                        ':connection_id' => $connectionId,
                        ':org_unit_id' => $orgUnitId,
                    ]);
                } else {
                    $insertStmt->execute([
                        ':org_unit_id' => $orgUnitId,
                        ':connection_number' => $conn['connection_number'],
                        ':service_provider' => $conn['service_provider'],
                        ':package_name' => $conn['package_name'],
                        ':package_price' => $conn['package_price'],
                        ':reload_date' => $conn['reload_date'],
                        ':expiry_date' => $conn['expiry_date'],
                        ':updated_by' => $userId,
                    ]);
                }
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deleteBranchConnection(int $orgUnitId, int $connectionId, int $userId): void
    {
        $this->db->beginTransaction();

        try {
            $lookup = $this->db->prepare("
                SELECT c.connection_id, (c.expiry_date < CURRENT_DATE) AS is_expired
                FROM BRANCH_NETWORK_CONNECTION c
                INNER JOIN ORG_UNIT o ON o.org_unit_id = c.org_unit_id
                WHERE c.connection_id = :connection_id
                  AND c.org_unit_id = :org_unit_id
                  AND o.unit_type = 'branch'
                  AND o.status = 'active'
                FOR UPDATE
            ");
            $lookup->execute([
                ':connection_id' => $connectionId,
                ':org_unit_id' => $orgUnitId,
            ]);
            $existing = $lookup->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                throw new InvalidArgumentException('The selected network connection was not found for this branch.');
            }
            if ((bool) $existing['is_expired']) {
                throw new InvalidArgumentException('This network package has expired and cannot be deleted. Refresh the list to view its history.');
            }

            $del = $this->db->prepare("
                DELETE FROM BRANCH_NETWORK_CONNECTION
                WHERE connection_id = :connection_id
                  AND org_unit_id = :org_unit_id
            ");
            $del->execute([
                ':connection_id' => $connectionId,
                ':org_unit_id' => $orgUnitId,
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function branchSelectSql(): string
    {
        return "
            SELECT
                o.org_unit_id,
                o.unit_name,
                o.parent_org_unit_id,
                p.unit_name AS parent_unit_name,
                o.contact_phone,
                o.intercom_extension
            FROM ORG_UNIT o
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
        ";
    }

    private function connectionSelectSql(): string
    {
        return "
            SELECT
                c.connection_id,
                c.org_unit_id,
                c.connection_number,
                c.service_provider,
                c.connection_type,
                c.package_name,
                c.package_price,
                c.reload_date,
                c.expiry_date,
                c.updated_at,
                updater.full_name AS updated_by_name
            FROM BRANCH_NETWORK_CONNECTION c
            LEFT JOIN APP_USER updater ON updater.user_id = c.updated_by
        ";
    }

    private function historySql(): string
    {
        return "
            SELECT
                h.history_id,
                h.org_unit_id,
                h.connection_id,
                h.connection_number,
                h.service_provider,
                o.unit_name,
                o.parent_org_unit_id,
                p.unit_name AS parent_unit_name,
                h.connection_type,
                h.package_name,
                h.package_price,
                h.reload_date,
                h.expiry_date,
                h.package_updated_at AS updated_at,
                updater.full_name AS updated_by_name,
                h.archived_at,
                h.archive_reason,
                archiver.full_name AS archived_by
            FROM BRANCH_NETWORK_HISTORY h
            INNER JOIN ORG_UNIT o ON o.org_unit_id = h.org_unit_id
            LEFT JOIN ORG_UNIT p ON p.org_unit_id = o.parent_org_unit_id
            LEFT JOIN APP_USER updater ON updater.user_id = h.package_updated_by
            LEFT JOIN APP_USER archiver ON archiver.user_id = h.archived_by
        ";
    }

    /**
     * @param array<string, mixed> $conn
     */
    private function insertHistory(array $conn): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO BRANCH_NETWORK_HISTORY (
                org_unit_id,
                connection_id,
                connection_number,
                service_provider,
                connection_type,
                package_name,
                package_price,
                reload_date,
                expiry_date,
                package_updated_by,
                package_updated_at,
                archived_by,
                archive_reason
            ) VALUES (
                :org_unit_id,
                :connection_id,
                :connection_number,
                :service_provider,
                :connection_type,
                :package_name,
                :package_price,
                :reload_date,
                :expiry_date,
                :package_updated_by,
                :package_updated_at,
                NULL,
                'expired'
            )
        ");
        $stmt->execute([
            ':org_unit_id' => $conn['org_unit_id'],
            ':connection_id' => $conn['connection_id'],
            ':connection_number' => $conn['connection_number'],
            ':service_provider' => $conn['service_provider'],
            ':connection_type' => $conn['connection_type'] ?? null,
            ':package_name' => $conn['package_name'],
            ':package_price' => $conn['package_price'] ?? null,
            ':reload_date' => $conn['reload_date'],
            ':expiry_date' => $conn['expiry_date'],
            ':package_updated_by' => $conn['updated_by'],
            ':package_updated_at' => $conn['updated_at'],
        ]);
    }
}
