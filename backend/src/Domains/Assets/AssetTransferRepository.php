<?php
declare(strict_types=1);

namespace App\Domains\Assets;

use PDO;
use RuntimeException;
use Throwable;

final class AssetTransferRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{asset_transfer_id:int,asset_id:int,transfer_type:string,status:string,source_org_unit_id:int,source_location_org_unit_id:int,destination_org_unit_id:int,transferred_by:int,requested_at:string,transferred_at:string|null,due_date:string|null}
     */
    public function create(
        int $assetId,
        int $actorId,
        int $destinationId,
        string $type,
        ?string $dueDate,
        ?int $sourceScopeUnitId = null,
        bool $requiresApproval = false
    ): array
    {
        $this->db->beginTransaction();
        try {
            $assetQuery = $this->db->prepare(
                'SELECT asset_id, home_org_unit_id, current_location_org_unit_id, serial_number
                 FROM ASSET WHERE asset_id = :asset_id FOR UPDATE'
            );
            $assetQuery->execute([':asset_id' => $assetId]);
            $asset = $assetQuery->fetch(PDO::FETCH_ASSOC);
            if (!$asset) {
                throw new RuntimeException('Asset was not found.');
            }
            if ($sourceScopeUnitId !== null && (int) $asset['home_org_unit_id'] !== $sourceScopeUnitId) {
                throw new RuntimeException('You can transfer only assets owned by your branch.');
            }

            $destinationQuery = $this->db->prepare(
                "SELECT org_unit_id, unit_name FROM ORG_UNIT
                 WHERE org_unit_id = :destination_id AND status = 'active' AND unit_type = 'branch'"
            );
            $destinationQuery->execute([':destination_id' => $destinationId]);
            $destination = $destinationQuery->fetch(PDO::FETCH_ASSOC);
            if (!$destination) {
                throw new RuntimeException('Select an active destination branch.');
            }
            if ((int) $asset['home_org_unit_id'] === $destinationId) {
                throw new RuntimeException('The destination branch already owns this asset.');
            }

            $activeQuery = $this->db->prepare(
                "SELECT asset_transfer_id FROM ASSET_TRANSFER
                 WHERE asset_id = :asset_id AND status = 'active' LIMIT 1"
            );
            $activeQuery->execute([':asset_id' => $assetId]);
            if ($activeQuery->fetchColumn() !== false) {
                throw new RuntimeException('This asset already has an active temporary transfer.');
            }

            $pendingQuery = $this->db->prepare(
                "SELECT asset_transfer_id FROM ASSET_TRANSFER
                 WHERE asset_id = :asset_id AND status IN ('pending_approval', 'pending_receipt') LIMIT 1"
            );
            $pendingQuery->execute([':asset_id' => $assetId]);
            if ($pendingQuery->fetchColumn() !== false) {
                throw new RuntimeException('This asset already has a pending transfer request.');
            }

            $status = $requiresApproval ? 'pending_approval' : ($type === 'temporary' ? 'active' : 'completed');
            if (!$requiresApproval) {
                $this->applyAssetTransfer($assetId, $destinationId, $type);
            }
            $insert = $this->db->prepare(
                'INSERT INTO ASSET_TRANSFER (
                    asset_id, transfer_type, status, source_org_unit_id,
                    source_location_org_unit_id, destination_org_unit_id,
                    transferred_by, requested_at, transferred_at, due_date
                 ) VALUES (
                    :asset_id, :transfer_type, :status, :source_org_unit_id,
                    :source_location_org_unit_id, :destination_org_unit_id,
                    :transferred_by, NOW(), :transferred_at, :due_date
                 )'
            );
            $insert->execute([
                ':asset_id' => $assetId,
                ':transfer_type' => $type,
                ':status' => $status,
                ':source_org_unit_id' => (int) $asset['home_org_unit_id'],
                ':source_location_org_unit_id' => (int) $asset['current_location_org_unit_id'],
                ':destination_org_unit_id' => $destinationId,
                ':transferred_by' => $actorId,
                ':transferred_at' => $requiresApproval ? null : date('Y-m-d H:i:s'),
                ':due_date' => $dueDate,
            ]);
            $transferId = (int) $this->db->lastInsertId();

            $dueText = $dueDate !== null ? ' Return by ' . $dueDate . '.' : '';
            if ($requiresApproval) {
                $notification = $this->db->prepare(
                    "INSERT INTO NOTIFICATION (user_id, notification_type, message)
                     SELECT u.user_id, 'asset_transfer_request',
                            :message
                     FROM APP_USER u
                     INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                     WHERE r.role_name IN ('ADMIN', 'SUPER_ADMIN')
                       AND u.account_status = 'active'"
                );
                $notification->execute([
                    ':message' => "An AO/BO requested a {$type} transfer of asset {$asset['serial_number']} to {$destination['unit_name']}.{$dueText} Admin approval is required.",
                ]);
            } else {
                $this->notifyBranches(
                    (int) $asset['home_org_unit_id'],
                    $destinationId,
                    $type === 'temporary'
                        ? "Asset {$asset['serial_number']} was temporarily transferred to {$destination['unit_name']}.{$dueText}"
                        : "Asset {$asset['serial_number']} was permanently transferred to {$destination['unit_name']}."
                );
            }

            $this->db->commit();
            return [
                'asset_transfer_id' => $transferId,
                'asset_id' => $assetId,
                'transfer_type' => $type,
                'status' => $status,
                'source_org_unit_id' => (int) $asset['home_org_unit_id'],
                'source_location_org_unit_id' => (int) $asset['current_location_org_unit_id'],
                'destination_org_unit_id' => $destinationId,
                'transferred_by' => $actorId,
                'requested_at' => date('Y-m-d H:i:s'),
                'transferred_at' => $requiresApproval ? null : date('Y-m-d H:i:s'),
                'due_date' => $dueDate,
            ];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function decide(int $transferId, int $actorId, string $decision): array
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT tr.asset_transfer_id, tr.asset_id, tr.transfer_type, tr.status,
                        tr.source_org_unit_id, tr.source_location_org_unit_id,
                        tr.destination_org_unit_id, tr.due_date, a.serial_number,
                        a.home_org_unit_id, a.current_location_org_unit_id,
                        source.unit_name AS source_unit_name,
                        destination.unit_name AS destination_unit_name, destination.status AS destination_status
                 FROM ASSET_TRANSFER tr
                 INNER JOIN ASSET a ON a.asset_id = tr.asset_id
                 INNER JOIN ORG_UNIT source ON source.org_unit_id = tr.source_org_unit_id
                 INNER JOIN ORG_UNIT destination ON destination.org_unit_id = tr.destination_org_unit_id
                 WHERE tr.asset_transfer_id = :transfer_id
                 LIMIT 1 FOR UPDATE'
            );
            $query->execute([':transfer_id' => $transferId]);
            $transfer = $query->fetch(PDO::FETCH_ASSOC);
            if (!$transfer || $transfer['status'] !== 'pending_approval') {
                throw new RuntimeException('Pending asset transfer request was not found.');
            }

            $assetLock = $this->db->prepare(
                'SELECT asset_id FROM ASSET WHERE asset_id = :asset_id FOR UPDATE'
            );
            $assetLock->execute([':asset_id' => (int) $transfer['asset_id']]);
            if ($assetLock->fetchColumn() === false) {
                throw new RuntimeException('The requested asset was not found.');
            }

            if ($decision === 'approve') {
                if ((int) $transfer['home_org_unit_id'] !== (int) $transfer['source_org_unit_id']
                    || (int) $transfer['current_location_org_unit_id'] !== (int) $transfer['source_location_org_unit_id']
                    || $transfer['destination_status'] !== 'active'
                ) {
                    throw new RuntimeException('The asset or destination changed after this request. Reject it and ask the AO/BO to submit a new request.');
                }
                if ($transfer['transfer_type'] === 'temporary' && $transfer['due_date'] <= date('Y-m-d')) {
                    throw new RuntimeException('The return-by date has passed. Reject this request and ask the AO/BO to submit a new one.');
                }
                $activeQuery = $this->db->prepare(
                    "SELECT asset_transfer_id FROM ASSET_TRANSFER
                     WHERE asset_id = :asset_id AND status = 'active' LIMIT 1"
                );
                $activeQuery->execute([':asset_id' => (int) $transfer['asset_id']]);
                if ($activeQuery->fetchColumn() !== false) {
                    throw new RuntimeException('The asset already has an active temporary transfer.');
                }

                $newStatus = 'pending_receipt';
                $decisionUpdate = $this->db->prepare(
                    'UPDATE ASSET_TRANSFER
                     SET status = :status, decision_by = :actor_id, decided_at = NOW()
                     WHERE asset_transfer_id = :transfer_id AND status = \'pending_approval\''
                );
                $decisionUpdate->execute([
                    ':status' => $newStatus,
                    ':actor_id' => $actorId,
                    ':transfer_id' => $transferId,
                ]);
                $typeLabel = $transfer['transfer_type'] === 'temporary'
                    ? "temporary loan (return by {$transfer['due_date']})"
                    : 'permanent transfer';
                $this->notifyUnit(
                    (int) $transfer['source_org_unit_id'],
                    "Admin approved your {$typeLabel} of asset {$transfer['serial_number']} to {$transfer['destination_unit_name']}. You are authorized to dispatch it."
                );
                $this->notifyUnit(
                    (int) $transfer['destination_org_unit_id'],
                    "Incoming asset transfer: {$transfer['serial_number']} ({$typeLabel}) from {$transfer['source_unit_name']} was approved by IT Admin. Confirm receipt once the asset arrives."
                );
            } else {
                $newStatus = 'rejected';
                $decisionUpdate = $this->db->prepare(
                    'UPDATE ASSET_TRANSFER
                     SET status = :status, decision_by = :actor_id, decided_at = NOW()
                     WHERE asset_transfer_id = :transfer_id AND status = \'pending_approval\''
                );
                $decisionUpdate->execute([
                    ':status' => $newStatus,
                    ':actor_id' => $actorId,
                    ':transfer_id' => $transferId,
                ]);
                $this->notifyBranches(
                    (int) $transfer['source_org_unit_id'],
                    (int) $transfer['source_org_unit_id'],
                    "Admin rejected the {$transfer['transfer_type']} transfer request for asset {$transfer['serial_number']}."
                );
            }
            if ($decisionUpdate->rowCount() !== 1) {
                throw new RuntimeException('The transfer request was already processed.');
            }

            $this->db->commit();
            return [
                'asset_transfer_id' => $transferId,
                'asset_id' => (int) $transfer['asset_id'],
                'transfer_type' => (string) $transfer['transfer_type'],
                'status' => $newStatus,
                'decision_by' => $actorId,
            ];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function applyAssetTransfer(int $assetId, int $destinationId, string $type): void
    {
        if ($type === 'temporary') {
            $update = $this->db->prepare(
                'UPDATE ASSET SET current_location_org_unit_id = :destination_id, updated_at = NOW()
                 WHERE asset_id = :asset_id'
            );
            $update->execute([
                ':destination_id' => $destinationId,
                ':asset_id' => $assetId,
            ]);
            return;
        }

        $update = $this->db->prepare(
            'UPDATE ASSET
             SET home_org_unit_id = :home_destination_id,
                 current_location_org_unit_id = :location_destination_id, updated_at = NOW()
             WHERE asset_id = :asset_id'
        );
        $update->execute([
            ':home_destination_id' => $destinationId,
            ':location_destination_id' => $destinationId,
            ':asset_id' => $assetId,
        ]);
    }

    private function notifyUnit(int $orgUnitId, string $message): void
    {
        $notification = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, notification_type, message)
             SELECT u.user_id, 'asset_transfer', :message
             FROM APP_USER u
             INNER JOIN APP_ROLE r ON r.role_id = u.role_id
             WHERE u.org_unit_id = :org_unit_id
               AND r.role_name = 'SYSTEM_USER'
               AND u.account_status = 'active'"
        );
        $notification->execute([
            ':message' => $message,
            ':org_unit_id' => $orgUnitId,
        ]);
    }

    private function notifyAdminsOfTransfer(string $message): void
    {
        $notification = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, notification_type, message)
             SELECT u.user_id, 'asset_transfer', :message
             FROM APP_USER u
             INNER JOIN APP_ROLE r ON r.role_id = u.role_id
             WHERE r.role_name IN ('ADMIN', 'SUPER_ADMIN')
               AND u.account_status = 'active'"
        );
        $notification->execute([':message' => $message]);
    }

    public function isDestinationBranch(int $transferId, int $orgUnitId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM ASSET_TRANSFER
             WHERE asset_transfer_id = :transfer_id
               AND destination_org_unit_id = :destination_id
             LIMIT 1'
        );
        $stmt->execute([
            ':transfer_id' => $transferId,
            ':destination_id' => $orgUnitId,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    public function confirmReceipt(int $transferId, int $actorId): array
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT tr.asset_transfer_id, tr.asset_id, tr.transfer_type, tr.status,
                        tr.source_org_unit_id, tr.source_location_org_unit_id,
                        tr.destination_org_unit_id, tr.due_date, a.serial_number,
                        a.home_org_unit_id, a.current_location_org_unit_id,
                        source.unit_name AS source_unit_name,
                        destination.unit_name AS destination_unit_name, destination.status AS destination_status
                 FROM ASSET_TRANSFER tr
                 INNER JOIN ASSET a ON a.asset_id = tr.asset_id
                 INNER JOIN ORG_UNIT source ON source.org_unit_id = tr.source_org_unit_id
                 INNER JOIN ORG_UNIT destination ON destination.org_unit_id = tr.destination_org_unit_id
                 WHERE tr.asset_transfer_id = :transfer_id
                 LIMIT 1 FOR UPDATE'
            );
            $query->execute([':transfer_id' => $transferId]);
            $transfer = $query->fetch(PDO::FETCH_ASSOC);
            if (!$transfer || $transfer['status'] !== 'pending_receipt') {
                throw new RuntimeException('Approved asset transfer awaiting receipt was not found.');
            }

            $assetLock = $this->db->prepare(
                'SELECT asset_id FROM ASSET WHERE asset_id = :asset_id FOR UPDATE'
            );
            $assetLock->execute([':asset_id' => (int) $transfer['asset_id']]);
            if ($assetLock->fetchColumn() === false) {
                throw new RuntimeException('The requested asset was not found.');
            }

            if ((int) $transfer['home_org_unit_id'] !== (int) $transfer['source_org_unit_id']
                || (int) $transfer['current_location_org_unit_id'] !== (int) $transfer['source_location_org_unit_id']
                || $transfer['destination_status'] !== 'active'
            ) {
                throw new RuntimeException('The asset or destination branch changed before receipt was confirmed.');
            }

            $this->applyAssetTransfer(
                (int) $transfer['asset_id'],
                (int) $transfer['destination_org_unit_id'],
                (string) $transfer['transfer_type']
            );

            $newStatus = $transfer['transfer_type'] === 'temporary' ? 'active' : 'completed';
            $update = $this->db->prepare(
                'UPDATE ASSET_TRANSFER
                 SET status = :status, transferred_at = NOW(), received_by = :actor_id, received_at = NOW()
                 WHERE asset_transfer_id = :transfer_id AND status = \'pending_receipt\''
            );
            $update->execute([
                ':status' => $newStatus,
                ':actor_id' => $actorId,
                ':transfer_id' => $transferId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('The transfer receipt was already confirmed.');
            }

            $doneMessage = $transfer['transfer_type'] === 'temporary'
                ? "{$transfer['destination_unit_name']} confirmed receipt of temporary loan asset {$transfer['serial_number']} from {$transfer['source_unit_name']}."
                : "{$transfer['destination_unit_name']} confirmed receipt of asset {$transfer['serial_number']} from {$transfer['source_unit_name']}. Ownership has been transferred.";
            $this->notifyUnit((int) $transfer['source_org_unit_id'], $doneMessage);
            $this->notifyAdminsOfTransfer($doneMessage);

            $this->db->commit();
            return [
                'asset_transfer_id' => $transferId,
                'asset_id' => (int) $transfer['asset_id'],
                'transfer_type' => (string) $transfer['transfer_type'],
                'status' => $newStatus,
                'received_by' => $actorId,
            ];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function notifyBranches(int $sourceId, int $destinationId, string $message): void
    {
        $notification = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, notification_type, message)
             SELECT u.user_id, 'asset_transfer',
                    :message
             FROM APP_USER u
             INNER JOIN APP_ROLE r ON r.role_id = u.role_id
             WHERE u.org_unit_id IN (:source_id, :destination_id)
               AND r.role_name = 'SYSTEM_USER'
               AND u.account_status = 'active'"
        );
        $notification->execute([
            ':message' => $message,
            ':source_id' => $sourceId,
            ':destination_id' => $destinationId,
        ]);
    }

    /**
     * @return array{asset_transfer_id:int,asset_id:int,serial_number:string,source_org_unit_id:int,source_location_org_unit_id:int}
     */
    public function returnTemporary(int $transferId, int $actorId): array
    {
        $this->db->beginTransaction();
        try {
            $assetLookup = $this->db->prepare(
                "SELECT asset_id FROM ASSET_TRANSFER
                 WHERE asset_transfer_id = :transfer_id AND transfer_type = 'temporary'
                   AND status = 'active' LIMIT 1"
            );
            $assetLookup->execute([':transfer_id' => $transferId]);
            $assetId = $assetLookup->fetchColumn();
            if ($assetId === false) {
                throw new RuntimeException('Active temporary transfer was not found.');
            }
            $assetLock = $this->db->prepare(
                'SELECT asset_id FROM ASSET WHERE asset_id = :asset_id FOR UPDATE'
            );
            $assetLock->execute([':asset_id' => (int) $assetId]);
            if ($assetLock->fetchColumn() === false) {
                throw new RuntimeException('The transferred asset was not found.');
            }
            $query = $this->db->prepare(
                "SELECT tr.asset_transfer_id, tr.asset_id, tr.source_org_unit_id,
                        tr.source_location_org_unit_id, tr.destination_org_unit_id, a.serial_number
                 FROM ASSET_TRANSFER tr
                 INNER JOIN ASSET a ON a.asset_id = tr.asset_id
                 WHERE tr.asset_transfer_id = :transfer_id
                   AND tr.transfer_type = 'temporary'
                   AND tr.status = 'active'
                 LIMIT 1 FOR UPDATE"
            );
            $query->execute([':transfer_id' => $transferId]);
            $transfer = $query->fetch(PDO::FETCH_ASSOC);
            if (!$transfer) {
                throw new RuntimeException('Active temporary transfer was not found.');
            }

            $assetUpdate = $this->db->prepare(
                'UPDATE ASSET
                 SET current_location_org_unit_id = :source_location_id, updated_at = NOW()
                 WHERE asset_id = :asset_id'
            );
            $assetUpdate->execute([
                ':source_location_id' => (int) $transfer['source_location_org_unit_id'],
                ':asset_id' => (int) $transfer['asset_id'],
            ]);

            $markReturned = $this->db->prepare(
                "UPDATE ASSET_TRANSFER
                 SET status = 'returned', returned_at = NOW(), returned_by = :actor_id
                 WHERE asset_transfer_id = :transfer_id AND status = 'active'"
            );
            $markReturned->execute([
                ':actor_id' => $actorId,
                ':transfer_id' => $transferId,
            ]);
            if ($markReturned->rowCount() !== 1) {
                throw new RuntimeException('The temporary transfer changed before the return was recorded.');
            }

            $notification = $this->db->prepare(
                "INSERT INTO NOTIFICATION (user_id, notification_type, message)
                 SELECT u.user_id, 'asset_transfer_returned', :message
                 FROM APP_USER u
                 INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                 WHERE u.org_unit_id IN (:source_id, :destination_id)
                   AND r.role_name = 'SYSTEM_USER'
                   AND u.account_status = 'active'"
            );
            $notification->execute([
                ':message' => "Temporary asset {$transfer['serial_number']} was marked returned to its owning branch.",
                ':source_id' => (int) $transfer['source_org_unit_id'],
                ':destination_id' => (int) $transfer['destination_org_unit_id'],
            ]);

            $this->db->commit();
            return [
                'asset_transfer_id' => (int) $transfer['asset_transfer_id'],
                'asset_id' => (int) $transfer['asset_id'],
                'serial_number' => (string) $transfer['serial_number'],
                'source_org_unit_id' => (int) $transfer['source_org_unit_id'],
                'source_location_org_unit_id' => (int) $transfer['source_location_org_unit_id'],
            ];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function findActiveTemporary(int $assetId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tr.asset_transfer_id, tr.asset_id, tr.source_org_unit_id,
                    tr.source_location_org_unit_id, tr.destination_org_unit_id,
                    tr.transferred_at, tr.due_date, tr.expiry_notified_at,
                    source.unit_name AS source_unit_name,
                    source.parent_org_unit_id AS source_parent_org_unit_id,
                    destination.unit_name AS destination_unit_name,
                    destination.parent_org_unit_id AS destination_parent_org_unit_id
             FROM ASSET_TRANSFER tr
             INNER JOIN ORG_UNIT source ON source.org_unit_id = tr.source_org_unit_id
             INNER JOIN ORG_UNIT destination ON destination.org_unit_id = tr.destination_org_unit_id
             WHERE tr.asset_id = :asset_id AND tr.transfer_type = 'temporary' AND tr.status = 'active'
             ORDER BY tr.asset_transfer_id DESC LIMIT 1"
        );
        $stmt->execute([':asset_id' => $assetId]);
        $transfer = $stmt->fetch(PDO::FETCH_ASSOC);
        return $transfer ?: null;
    }

    public function canViewAsset(int $assetId, int $orgUnitId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1
             FROM ASSET a
             WHERE a.asset_id = :asset_id
               AND (
                    a.home_org_unit_id = :owner_unit_id
                    OR EXISTS (
                        SELECT 1 FROM ASSET_TRANSFER tr
                        WHERE tr.asset_id = a.asset_id
                          AND tr.transfer_type = 'temporary'
                          AND tr.status = 'active'
                          AND tr.destination_org_unit_id = :borrower_unit_id
                    )
               )
             LIMIT 1"
        );
        $stmt->execute([
            ':asset_id' => $assetId,
            ':owner_unit_id' => $orgUnitId,
            ':borrower_unit_id' => $orgUnitId,
        ]);
        return $stmt->fetchColumn() !== false;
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

    public function canActorReturn(int $transferId, int $orgUnitId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM ASSET_TRANSFER
             WHERE asset_transfer_id = :transfer_id AND status = 'active'
               AND transfer_type = 'temporary'
               AND (source_org_unit_id = :source_id OR destination_org_unit_id = :destination_id)
             LIMIT 1"
        );
        $stmt->execute([
            ':transfer_id' => $transferId,
            ':source_id' => $orgUnitId,
            ':destination_id' => $orgUnitId,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    public function findHistory(int $assetId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tr.asset_transfer_id, tr.transfer_type, tr.status,
                    tr.source_org_unit_id, tr.source_location_org_unit_id,
                    tr.destination_org_unit_id, tr.transferred_at, tr.due_date,
                    tr.returned_at, transfer_user.full_name AS transferred_by_name,
                    return_user.full_name AS returned_by_name,
                    source.unit_name AS source_unit_name,
                    source_parent.unit_name AS source_parent_name,
                    destination.unit_name AS destination_unit_name,
                    destination_parent.unit_name AS destination_parent_name
             FROM ASSET_TRANSFER tr
             INNER JOIN ORG_UNIT source ON source.org_unit_id = tr.source_org_unit_id
             LEFT JOIN ORG_UNIT source_parent ON source_parent.org_unit_id = source.parent_org_unit_id
             INNER JOIN ORG_UNIT destination ON destination.org_unit_id = tr.destination_org_unit_id
             LEFT JOIN ORG_UNIT destination_parent ON destination_parent.org_unit_id = destination.parent_org_unit_id
             INNER JOIN APP_USER transfer_user ON transfer_user.user_id = tr.transferred_by
             LEFT JOIN APP_USER return_user ON return_user.user_id = tr.returned_by
             WHERE tr.asset_id = :asset_id
             ORDER BY COALESCE(tr.transferred_at, tr.requested_at) DESC, tr.asset_transfer_id DESC'
        );
        $stmt->execute([':asset_id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findTransfers(string $type, ?int $branchId = null, string $direction = 'all'): array
    {
        $sql = "
            SELECT tr.asset_transfer_id, tr.asset_id, tr.transfer_type, tr.status,
                   tr.source_org_unit_id, tr.source_location_org_unit_id,
                   tr.destination_org_unit_id, tr.requested_at, tr.transferred_at, tr.due_date,
                   tr.returned_at, tr.expiry_notified_at,
                   a.serial_number, a.manufacturer, a.model,
                   at.type_name,
                   source.unit_name AS source_unit_name,
                   source_parent.unit_name AS source_parent_name,
                   destination.unit_name AS destination_unit_name,
                   destination_parent.unit_name AS destination_parent_name,
                   transfer_user.full_name AS transferred_by_name,
                   decision_user.full_name AS decision_by_name, tr.decided_at,
                   return_user.full_name AS returned_by_name
            FROM ASSET_TRANSFER tr
            INNER JOIN ASSET a ON a.asset_id = tr.asset_id
            INNER JOIN ASSET_TYPE at ON at.asset_type_id = a.asset_type_id
            INNER JOIN ORG_UNIT source ON source.org_unit_id = tr.source_org_unit_id
            LEFT JOIN ORG_UNIT source_parent ON source_parent.org_unit_id = source.parent_org_unit_id
            INNER JOIN ORG_UNIT destination ON destination.org_unit_id = tr.destination_org_unit_id
            LEFT JOIN ORG_UNIT destination_parent ON destination_parent.org_unit_id = destination.parent_org_unit_id
            INNER JOIN APP_USER transfer_user ON transfer_user.user_id = tr.transferred_by
            LEFT JOIN APP_USER decision_user ON decision_user.user_id = tr.decision_by
            LEFT JOIN APP_USER return_user ON return_user.user_id = tr.returned_by
            WHERE tr.transfer_type = :transfer_type
        ";
        $params = [':transfer_type' => $type];
        if ($branchId !== null) {
            if ($direction === 'from') {
                $sql .= ' AND tr.source_org_unit_id = :source_branch_id';
                $params[':source_branch_id'] = $branchId;
            } elseif ($direction === 'to') {
                $sql .= ' AND tr.destination_org_unit_id = :destination_branch_id';
                $params[':destination_branch_id'] = $branchId;
            } else {
                $sql .= ' AND (tr.source_org_unit_id = :source_branch_id
                            OR tr.destination_org_unit_id = :destination_branch_id)';
                $params[':source_branch_id'] = $branchId;
                $params[':destination_branch_id'] = $branchId;
            }
        }
        $sql .= ' ORDER BY COALESCE(tr.transferred_at, tr.requested_at) DESC, tr.asset_transfer_id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Extend the due_date of an active temporary transfer and clear expiry_notified_at
     * so future reminders/overdue notifications will fire for the new date.
     *
     * @return array{asset_transfer_id:int,asset_id:int,serial_number:string,due_date:string}
     */
    public function extendTemporary(int $transferId, string $newDueDate, int $actorId): array
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                "SELECT tr.asset_transfer_id, tr.asset_id, tr.source_org_unit_id,
                        tr.destination_org_unit_id, tr.due_date, a.serial_number
                 FROM ASSET_TRANSFER tr
                 INNER JOIN ASSET a ON a.asset_id = tr.asset_id
                 WHERE tr.asset_transfer_id = :transfer_id
                   AND tr.transfer_type = 'temporary'
                   AND tr.status = 'active'
                 LIMIT 1 FOR UPDATE"
            );
            $query->execute([':transfer_id' => $transferId]);
            $transfer = $query->fetch(PDO::FETCH_ASSOC);
            if (!$transfer) {
                throw new RuntimeException('Active temporary transfer was not found.');
            }

            $update = $this->db->prepare(
                "UPDATE ASSET_TRANSFER
                 SET due_date = :due_date, expiry_notified_at = NULL
                 WHERE asset_transfer_id = :transfer_id AND status = 'active'"
            );
            $update->execute([
                ':due_date' => $newDueDate,
                ':transfer_id' => $transferId,
            ]);

            $notification = $this->db->prepare(
                "INSERT INTO NOTIFICATION (user_id, notification_type, message)
                 SELECT u.user_id, 'asset_transfer_extended', :message
                 FROM APP_USER u
                 INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                 WHERE u.org_unit_id IN (:source_id, :destination_id)
                   AND r.role_name = 'SYSTEM_USER'
                   AND u.account_status = 'active'"
            );
            $notification->execute([
                ':message' => "Temporary asset {$transfer['serial_number']} return-by date was extended to {$newDueDate}.",
                ':source_id' => (int) $transfer['source_org_unit_id'],
                ':destination_id' => (int) $transfer['destination_org_unit_id'],
            ]);

            $this->db->commit();
            return [
                'asset_transfer_id' => (int) $transfer['asset_transfer_id'],
                'asset_id' => (int) $transfer['asset_id'],
                'serial_number' => (string) $transfer['serial_number'],
                'due_date' => $newDueDate,
            ];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Find active temporary transfers due tomorrow (1-day reminder).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findUpcomingTemporaryTransfers(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT tr.asset_transfer_id, tr.asset_id, tr.source_org_unit_id,
                    tr.destination_org_unit_id, tr.due_date, a.serial_number
             FROM ASSET_TRANSFER tr
             INNER JOIN ASSET a ON a.asset_id = tr.asset_id
             WHERE tr.transfer_type = 'temporary' AND tr.status = 'active'
               AND tr.due_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
             ORDER BY tr.due_date ASC, tr.asset_transfer_id ASC LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function notifyUpcomingTransfer(array $transfer): int
    {
        $messageText = "Reminder: Temporary asset {$transfer['serial_number']} is due back tomorrow ({$transfer['due_date']}).";
        $stmt = $this->db->prepare(
            "INSERT INTO NOTIFICATION (user_id, notification_type, message)
             SELECT u.user_id, 'asset_transfer_reminder', :message
             FROM APP_USER u
             INNER JOIN APP_ROLE r ON r.role_id = u.role_id
             WHERE u.org_unit_id = :destination_id
               AND r.role_name = 'SYSTEM_USER'
               AND u.account_status = 'active'
               AND NOT EXISTS (
                   SELECT 1 FROM NOTIFICATION n
                   WHERE n.user_id = u.user_id
                     AND n.notification_type = 'asset_transfer_reminder'
                     AND n.message = :dedupe_message
               )"
        );
        $stmt->execute([
            ':message' => $messageText,
            ':dedupe_message' => $messageText,
            ':destination_id' => (int) $transfer['destination_org_unit_id'],
        ]);
        return $stmt->rowCount();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findDueTemporaryTransfers(int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT tr.asset_transfer_id, tr.asset_id, tr.source_org_unit_id,
                    tr.destination_org_unit_id, tr.due_date, a.serial_number
             FROM ASSET_TRANSFER tr
             INNER JOIN ASSET a ON a.asset_id = tr.asset_id
             WHERE tr.transfer_type = 'temporary' AND tr.status = 'active'
               AND tr.due_date <= CURDATE() AND tr.expiry_notified_at IS NULL
             ORDER BY tr.due_date ASC, tr.asset_transfer_id ASC LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Notify both branches. A zero-recipient result leaves the expiry unmarked
     * so a later scheduled run can retry after AO/BO accounts are provisioned.
     */
    public function notifyExpiredTransfer(array $transfer): int
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare(
                "SELECT asset_transfer_id FROM ASSET_TRANSFER
                 WHERE asset_transfer_id = :transfer_id AND status = 'active'
                   AND transfer_type = 'temporary' AND due_date <= CURDATE()
                   AND expiry_notified_at IS NULL
                 FOR UPDATE"
            );
            $lock->execute([':transfer_id' => (int) $transfer['asset_transfer_id']]);
            if ($lock->fetchColumn() === false) {
                $this->db->commit();
                return 0;
            }

            $message = $this->db->prepare(
                "INSERT INTO NOTIFICATION (user_id, notification_type, message)
                 SELECT u.user_id, 'asset_transfer_expired', :message
                 FROM APP_USER u
                 INNER JOIN APP_ROLE r ON r.role_id = u.role_id
                 WHERE u.org_unit_id IN (:source_id, :destination_id)
                   AND r.role_name = 'SYSTEM_USER'
                   AND u.account_status = 'active'"
            );
            $message->execute([
                ':message' => "Temporary asset {$transfer['serial_number']} was due back on {$transfer['due_date']}. Confirm its physical return or extend the return-by date.",
                ':source_id' => (int) $transfer['source_org_unit_id'],
                ':destination_id' => (int) $transfer['destination_org_unit_id'],
            ]);
            $recipients = $message->rowCount();
            if ($recipients > 0) {
                $mark = $this->db->prepare(
                    "UPDATE ASSET_TRANSFER SET expiry_notified_at = NOW()
                     WHERE asset_transfer_id = :transfer_id AND expiry_notified_at IS NULL"
                );
                $mark->execute([':transfer_id' => (int) $transfer['asset_transfer_id']]);
            }
            $this->db->commit();
            return $recipients;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }
}
