<?php
declare(strict_types=1);

namespace App\Domains\Assets;

use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

final class AssetTransferService
{
    private AssetTransferRepository $repository;

    public function __construct(AssetTransferRepository $repository)
    {
        $this->repository = $repository;
    }

    public function create(array $user, array $input): array
    {
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'], true)) {
            throw new RuntimeException('Your account is not permitted to transfer assets.');
        }

        $assetId = filter_var($input['asset_id'] ?? null, FILTER_VALIDATE_INT);
        $destinationId = filter_var($input['destination_org_unit_id'] ?? null, FILTER_VALIDATE_INT);
        if ($assetId === false || $assetId < 1 || $destinationId === false || $destinationId < 1) {
            throw new InvalidArgumentException('Choose a valid asset and destination branch.');
        }

        $type = strtolower(trim((string) ($input['transfer_type'] ?? '')));
        if (!in_array($type, ['permanent', 'temporary'], true)) {
            throw new InvalidArgumentException('Choose a permanent or temporary transfer.');
        }

        $dueDate = null;
        if ($type === 'temporary') {
            $dateValue = trim((string) ($input['due_date'] ?? ''));
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
                || $date->format('Y-m-d') !== $dateValue
            ) {
                throw new InvalidArgumentException('Choose a valid return-by date.');
            }
            $today = new DateTimeImmutable('today');
            if ($date <= $today || $date > $today->modify('+14 days')) {
                throw new InvalidArgumentException('Choose a return-by date from tomorrow through 14 days from today.');
            }
            $dueDate = $dateValue;
        } elseif (!empty($input['due_date'])) {
            throw new InvalidArgumentException('A return-by date is only used for temporary transfers.');
        }

        $unitId = $role === 'SYSTEM_USER' ? (int) ($user['org_unit_id'] ?? 0) : null;
        if ($unitId !== null && $unitId < 1) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }

        $transfer = $this->repository->create(
            (int) $assetId,
            (int) ($user['user_id'] ?? 0),
            (int) $destinationId,
            $type,
            $dueDate,
            $unitId,
            $role === 'SYSTEM_USER'
        );

        return [
            'status' => 'success',
            'message' => $role === 'SYSTEM_USER'
                ? 'Asset transfer request sent to Admin for approval.'
                : ($type === 'permanent'
                    ? 'Asset ownership was transferred permanently.'
                    : 'Temporary asset transfer is active.'),
            'transfer' => $transfer,
        ];
    }

    public function decide(array $user, array $input): array
    {
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['ADMIN', 'SUPER_ADMIN'], true)) {
            throw new RuntimeException('Only an Admin can approve or reject asset transfer requests.');
        }

        $transferId = filter_var($input['asset_transfer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($transferId === false || $transferId < 1) {
            throw new InvalidArgumentException('A valid asset transfer request is required.');
        }
        $decision = strtolower(trim((string) ($input['decision'] ?? '')));
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Choose approve or reject for this transfer request.');
        }

        $transfer = $this->repository->decide(
            (int) $transferId,
            (int) ($user['user_id'] ?? 0),
            $decision
        );
        return [
            'status' => 'success',
            'message' => $decision === 'approve'
                ? 'Asset transfer approved. Both branches notified; awaiting destination receipt confirmation.'
                : 'Asset transfer request rejected.',
            'transfer' => $transfer,
        ];
    }

    public function confirmReceipt(array $user, array $input): array
    {
        $role = (string) ($user['role_name'] ?? '');
        if ($role !== 'SYSTEM_USER') {
            throw new RuntimeException('Only the destination branch officer (AO/BO) can confirm asset receipt.');
        }
        $transferId = filter_var($input['asset_transfer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($transferId === false || $transferId < 1) {
            throw new InvalidArgumentException('A valid asset transfer is required.');
        }
        if (!$this->repository->isDestinationBranch((int) $transferId, (int) ($user['org_unit_id'] ?? 0))) {
            throw new RuntimeException('Only the destination branch officer can confirm receipt.');
        }

        $transfer = $this->repository->confirmReceipt((int) $transferId, (int) ($user['user_id'] ?? 0));
        return [
            'status' => 'success',
            'message' => $transfer['transfer_type'] === 'permanent'
                ? 'Asset receipt confirmed and ownership transferred.'
                : 'Asset receipt confirmed and temporary loan is now active.',
            'transfer' => $transfer,
        ];
    }

    public function returnTemporary(array $user, array $input): array
    {
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'], true)) {
            throw new RuntimeException('Your account is not permitted to confirm asset returns.');
        }
        $transferId = filter_var($input['asset_transfer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($transferId === false || $transferId < 1) {
            throw new InvalidArgumentException('A valid temporary transfer is required.');
        }

        if ($role === 'SYSTEM_USER'
            && !$this->repository->canActorReturn((int) $transferId, (int) ($user['org_unit_id'] ?? 0))
        ) {
            throw new RuntimeException('You can confirm returns only for transfers involving your branch.');
        }

        $transfer = $this->repository->returnTemporary((int) $transferId, (int) ($user['user_id'] ?? 0));
        return [
            'status' => 'success',
            'message' => 'The temporary asset return was confirmed and its location restored to the owning branch.',
            'transfer' => $transfer,
        ];
    }

    public function extendTemporary(array $user, array $input): array
    {
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'], true)) {
            throw new RuntimeException('Your account is not permitted to extend transfer return dates.');
        }

        $transferId = filter_var($input['asset_transfer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($transferId === false || $transferId < 1) {
            throw new InvalidArgumentException('A valid temporary transfer is required.');
        }

        $dateValue = trim((string) ($input['due_date'] ?? ''));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $dateValue
        ) {
            throw new InvalidArgumentException('Choose a valid new return-by date.');
        }

        $today = new DateTimeImmutable('today');
        if ($date <= $today || $date > $today->modify('+30 days')) {
            throw new InvalidArgumentException('Choose a new return-by date from tomorrow through 30 days from today.');
        }

        if ($role === 'SYSTEM_USER'
            && !$this->repository->canActorReturn((int) $transferId, (int) ($user['org_unit_id'] ?? 0))
        ) {
            throw new RuntimeException('You can extend return dates only for transfers involving your branch.');
        }

        $transfer = $this->repository->extendTemporary((int) $transferId, $dateValue, (int) ($user['user_id'] ?? 0));
        return [
            'status' => 'success',
            'message' => "Return-by date extended to {$dateValue}.",
            'transfer' => $transfer,
        ];
    }

    public function getHistory(array $user, int $assetId): array
    {
        if ($assetId < 1) {
            throw new InvalidArgumentException('A valid asset is required.');
        }
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'], true)) {
            throw new RuntimeException('Your account is not permitted to view transfer history.');
        }
        if ($role === 'SYSTEM_USER'
            && !$this->repository->canViewAsset($assetId, (int) ($user['org_unit_id'] ?? 0))
        ) {
            throw new RuntimeException('Asset was not found in your branch or as a temporary loan.');
        }
        return [
            'status' => 'success',
            'active_transfer' => $this->repository->findActiveTemporary($assetId),
            'history' => $this->repository->findHistory($assetId),
        ];
    }

    public function getTransfers(array $user, string $type, string $direction = 'all'): array
    {
        $role = (string) ($user['role_name'] ?? '');
        if (!in_array($role, ['SYSTEM_USER', 'ADMIN', 'SUPER_ADMIN'], true)) {
            throw new RuntimeException('Your account is not permitted to view asset transfers.');
        }
        if (!in_array($type, ['permanent', 'temporary'], true)) {
            throw new InvalidArgumentException('Choose permanent or temporary transfers.');
        }
        if (!in_array($direction, ['all', 'from', 'to'], true)) {
            throw new InvalidArgumentException('Choose all, from, or to branch transfers.');
        }
        $branchId = null;
        if ($role === 'SYSTEM_USER') {
            $branchId = (int) ($user['org_unit_id'] ?? 0);
            if ($branchId < 1) {
                throw new RuntimeException('Your account is not assigned to a branch.');
            }
        } else {
            $direction = 'all';
        }
        if ($type === 'temporary') {
            $this->processDueTransfers(50);
        }

        return [
            'status' => 'success',
            'transfer_type' => $type,
            'direction' => $direction,
            'transfers' => $this->repository->findTransfers($type, $branchId, $direction),
        ];
    }

    public function processDueTransfers(int $limit = 100): array
    {
        $upcoming = $this->repository->findUpcomingTemporaryTransfers($limit);
        foreach ($upcoming as $transfer) {
            $this->repository->notifyUpcomingTransfer($transfer);
        }

        $candidates = $this->repository->findDueTemporaryTransfers($limit);
        $notified = 0;
        $withoutRecipients = [];
        foreach ($candidates as $transfer) {
            $recipients = $this->repository->notifyExpiredTransfer($transfer);
            if ($recipients > 0) {
                $notified++;
            } else {
                $withoutRecipients[] = (int) $transfer['asset_transfer_id'];
            }
        }
        return [
            'processed' => count($candidates),
            'notified' => $notified,
            'without_recipients' => $withoutRecipients,
        ];
    }
}
