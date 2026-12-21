<?php

declare(strict_types=1);

namespace App\Domains\Network;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

class NetworkController
{
    private NetworkService $service;

    public function __construct(?NetworkService $service = null)
    {
        if ($service !== null) {
            $this->service = $service;
        } else {
            $this->service = new NetworkService(new NetworkRepository(Database::getConnection()));
        }
    }

    public function handleGetOwnBranch(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $orgUnitId = (int) $user['org_unit_id'];
            return Response::json([
                'status' => 'success',
                'network' => $this->service->getBranchNetwork($orgUnitId),
                'history' => $this->service->getBranchNetworkHistory($orgUnitId),
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 404);
        } catch (Throwable $e) {
            error_log('Network handleGetOwnBranch Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load branch network details.'], 500);
        }
    }

    public function handleUpdateOwnBranch(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $orgUnitId = (int) $user['org_unit_id'];
            return Response::json([
                'status' => 'success',
                'network' => $this->service->saveBranchConnections(
                    $orgUnitId,
                    (int) $user['user_id'],
                    $request->getBody()
                ),
                'history' => $this->service->getBranchNetworkHistory($orgUnitId),
                'message' => 'Branch network connections saved.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Network handleUpdateOwnBranch Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to save branch network details.'], 500);
        }
    }

    public function handleDeleteOwnBranch(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $connectionId = filter_var($request->input('connection_id'), FILTER_VALIDATE_INT);
        if ($connectionId === false || $connectionId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid connection_id is required.'], 400);
        }

        try {
            $orgUnitId = (int) $user['org_unit_id'];
            return Response::json([
                'status' => 'success',
                'network' => $this->service->deleteBranchConnection(
                    $orgUnitId,
                    (int) $connectionId,
                    (int) $user['user_id']
                ),
                'history' => $this->service->getBranchNetworkHistory($orgUnitId),
                'message' => 'Branch network connection deleted.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Network handleDeleteOwnBranch Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete branch network connection.'], 500);
        }
    }

    public function handleGetAdminBranches(Request $request): Response
    {
        try {
            return Response::json([
                'status' => 'success',
                'branches' => $this->service->getActiveBranchNetworks(),
                'history' => $this->service->getActiveBranchNetworkHistory(),
            ]);
        } catch (Throwable $e) {
            error_log('Network handleGetAdminBranches Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load branch network details.'], 500);
        }
    }

    public function handleUpdateAdminBranches(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $body = $request->getBody();
        $orgUnitId = filter_var($body['org_unit_id'] ?? null, FILTER_VALIDATE_INT);
        if ($orgUnitId === false || $orgUnitId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'A valid org_unit_id is required.'], 400);
        }

        try {
            $this->service->saveBranchConnections(
                (int) $orgUnitId,
                (int) $user['user_id'],
                $body
            );
            return Response::json([
                'status' => 'success',
                'branches' => $this->service->getActiveBranchNetworks(),
                'history' => $this->service->getActiveBranchNetworkHistory(),
                'message' => 'Branch network connections saved.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Network handleUpdateAdminBranches Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to save branch network connections.'], 500);
        }
    }

    public function handleDeleteAdminBranch(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $orgUnitId = filter_var($request->input('org_unit_id'), FILTER_VALIDATE_INT);
        $connectionId = filter_var($request->input('connection_id'), FILTER_VALIDATE_INT);
        if ($orgUnitId === false || $orgUnitId <= 0 || $connectionId === false || $connectionId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Valid org_unit_id and connection_id are required.'], 400);
        }

        try {
            $this->service->deleteBranchConnection((int) $orgUnitId, (int) $connectionId, (int) $user['user_id']);
            return Response::json([
                'status' => 'success',
                'branches' => $this->service->getActiveBranchNetworks(),
                'history' => $this->service->getActiveBranchNetworkHistory(),
                'message' => 'Branch network connection deleted.',
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Network handleDeleteAdminBranch Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to delete branch network connection.'], 500);
        }
    }
}
