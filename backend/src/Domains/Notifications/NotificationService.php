<?php

declare(strict_types=1);

namespace App\Domains\Notifications;

use InvalidArgumentException;

final class NotificationService
{
    private NotificationRepository $repository;

    public function __construct(NotificationRepository $repository)
    {
        $this->repository = $repository;
    }

    public function listForUser(int $userId, int $limit = 50, int $offset = 0): array
    {
        if ($userId <= 0 || $limit < 1 || $limit > 100 || $offset < 0) {
            throw new InvalidArgumentException('A signed-in account is required.');
        }
        return $this->repository->listForUser($userId, $limit, $offset);
    }

    public function markRead(int $userId, ?int $notificationId): int
    {
        if ($userId <= 0 || ($notificationId !== null && $notificationId <= 0)) {
            throw new InvalidArgumentException('A valid notification is required.');
        }
        return $this->repository->markRead($userId, $notificationId);
    }
}
