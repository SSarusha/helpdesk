<?php
declare(strict_types=1);

namespace App\Domains\Assets;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class AssetTransferController
{
    private AssetTransferService $service;

    public function __construct(?AssetTransferService $service = null)
    {
        if ($service !== null) {
            $this->service = $service;
            return;
        }
        $this->service = new AssetTransferService(
            new AssetTransferRepository(Database::getConnection())
        );
    }

    public function handleCreate(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            return Response::json($this->service->create($user, $request->getBody()), 201);
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 409);
        } catch (Throwable $error) {
            error_log('Create Asset Transfer Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to transfer this asset.'], 500);
        }
    }

    public function handleReturn(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            return Response::json($this->service->returnTemporary($user, $request->getBody()));
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 409);
        } catch (Throwable $error) {
            error_log('Confirm Asset Return Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to confirm this asset return.'], 500);
        }
    }

    public function handleExtend(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            return Response::json($this->service->extendTemporary($user, $request->getBody()));
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 409);
        } catch (Throwable $error) {
            error_log('Extend Asset Transfer Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to extend the return-by date.'], 500);
        }
    }

    public function handleDecision(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            return Response::json($this->service->decide($user, $request->getBody()));
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 409);
        } catch (Throwable $error) {
            error_log('Decide Asset Transfer Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to process this asset transfer request.'], 500);
        }
    }

    public function handleHistory(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $assetId = filter_var($request->getQuery('asset_id'), FILTER_VALIDATE_INT);
        if ($assetId === false || $assetId < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid asset ID is required.'], 400);
        }
        try {
            return Response::json($this->service->getHistory($user, (int) $assetId));
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 404);
        } catch (Throwable $error) {
            error_log('Get Asset Transfer History Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load asset transfer history.'], 500);
        }
    }

    public function handleConfirmReceipt(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        try {
            return Response::json($this->service->confirmReceipt($user, $request->getBody()));
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 409);
        } catch (Throwable $error) {
            error_log('Confirm Asset Transfer Receipt Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to confirm asset transfer receipt.'], 500);
        }
    }

    public function handleList(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        $type = strtolower(trim((string) $request->getQuery('transfer_type', '')));
        $direction = strtolower(trim((string) $request->getQuery('direction', 'all')));
        try {
            return Response::json($this->service->getTransfers($user, $type, $direction));
        } catch (InvalidArgumentException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            return Response::json(['status' => 'error', 'message' => $error->getMessage()], 403);
        } catch (Throwable $error) {
            error_log('List Asset Transfers Error: ' . $error->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load asset transfers.'], 500);
        }
    }
}
