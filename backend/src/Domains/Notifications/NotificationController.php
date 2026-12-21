<?php

declare(strict_types=1);

namespace App\Domains\Notifications;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Assets\AssetTransferRepository;
use App\Domains\Assets\AssetTransferService;
use App\Domains\Network\NetworkRepository;
use InvalidArgumentException;
use Throwable;

final class NotificationController
{
    private NotificationService $service;

    public function __construct(?NotificationService $service = null)
    {
        $this->service = $service ?? new NotificationService(
            new NotificationRepository(Database::getConnection())
        );
    }

    public function handleList(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }

        $limit = $request->query('limit', 50);
        $offset = $request->query('offset', 0);
        if (
            filter_var($limit, FILTER_VALIDATE_INT) === false
            || filter_var($offset, FILTER_VALIDATE_INT) === false
        ) {
            return Response::json(['status' => 'error', 'message' => 'Notification pagination values must be integers.'], 422);
        }

        try {
            if ((int) $offset === 0) {
                try {
                    (new AssetTransferService(
                        new AssetTransferRepository(Database::getConnection())
                    ))->processDueTransfers(25);
                } catch (Throwable $ignored) {
                }
                try {
                    (new NetworkRepository(Database::getConnection()))->archiveExpiredBranchNetworks();
                } catch (Throwable $ignored) {
                }
            }
            return Response::json([
                'status' => 'success',
            ] + $this->service->listForUser((int) $user['user_id'], (int) $limit, (int) $offset));
        } catch (Throwable $e) {
            error_log('Notification list error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load notifications.'], 500);
        }
    }

    public function handleMarkRead(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }

        $rawId = $request->input('notification_id');
        if ($rawId === null || $rawId === '') {
            $id = null;
        } elseif (filter_var($rawId, FILTER_VALIDATE_INT) === false) {
            return Response::json(['status' => 'error', 'message' => 'A valid notification ID is required.'], 422);
        } else {
            $id = (int) $rawId;
        }
        try {
            $changed = $this->service->markRead((int) $user['user_id'], $id);
            return Response::json(['status' => 'success', 'updated' => $changed]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Notification read update error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update notification status.'], 500);
        }
    }
}
