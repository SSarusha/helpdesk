<?php

declare(strict_types=1);

namespace App\Domains\Notifications;

use PDO;

final class NotificationRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function listForUser(int $userId, int $limit = 50, int $offset = 0): array
    {
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $stmt = $this->db->prepare(
            'SELECT notification_id, ticket_id, visit_id, notification_type, message, created_at, read_at
             FROM NOTIFICATION WHERE user_id = :user_id
             ORDER BY created_at DESC, notification_id DESC LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $count = $this->db->prepare('SELECT COUNT(*) FROM NOTIFICATION WHERE user_id = :user_id AND read_at IS NULL');
        $count->execute([':user_id' => $userId]);

        return [
            'items' => $items,
            'unread_count' => (int) $count->fetchColumn(),
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => count($items) === $limit,
        ];
    }

    public function markRead(int $userId, ?int $notificationId = null): int
    {
        if ($notificationId !== null) {
            $stmt = $this->db->prepare(
                'UPDATE NOTIFICATION SET read_at = NOW()
                 WHERE user_id = :user_id AND notification_id = :notification_id AND read_at IS NULL'
            );
            $stmt->execute([':user_id' => $userId, ':notification_id' => $notificationId]);
            return $stmt->rowCount();
        }

        $stmt = $this->db->prepare('UPDATE NOTIFICATION SET read_at = NOW() WHERE user_id = :user_id AND read_at IS NULL');
        $stmt->execute([':user_id' => $userId]);
        return $stmt->rowCount();
    }
}
