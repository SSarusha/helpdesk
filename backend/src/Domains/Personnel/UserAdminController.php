<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use Throwable;

/**
 * Controller handling Admin operational accounts (AO/BO officers and Field Technicians) and organization units.
 */
class UserAdminController
{
    private UserAdminService $userAdminService;

    public function __construct(?UserAdminService $userAdminService = null)
    {
        if ($userAdminService !== null) {
            $this->userAdminService = $userAdminService;
        } else {
            $db = Database::getConnection();
            $this->userAdminService = new UserAdminService(new UserAdminRepository($db));
        }
    }

    /**
     * GET /api/admin/org-units
     * Returns list of operating units for assignment and scheduling dropdowns.
     */
    public function handleGetOrgUnits(Request $request): Response
    {
        try {
            $units = $this->userAdminService->getOrgUnits();
            return Response::json([
                'status' => 'success',
                'org_units' => $units,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Org Units Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load organizational units.'], 500);
        }
    }

    /**
     * GET /api/admin/users
     * Returns operational personnel to Admins and administrator accounts to Super Admins.
     */
    public function handleGetUsers(Request $request): Response
    {
        try {
            $role = $request->query('role');
            $search = $request->query('search');
            $currentUser = Session::getCurrentUser();
            if ($currentUser === null) {
                return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
            }

            $includeAdmins = ($currentUser['role_name'] ?? '') === 'SUPER_ADMIN';
            if ($role === 'ADMIN' && !$includeAdmins) {
                return Response::json(['status' => 'error', 'message' => 'Super administrator authorization is required.'], 403);
            }

            $accounts = $this->userAdminService->getOperationalAccounts(
                $role ? (string) $role : null,
                $search ? (string) $search : null,
                $includeAdmins
            );
            $allAccounts = ($role === null || $role === '' || $role === 'all') && ($search === null || $search === '')
                ? $accounts
                : $this->userAdminService->getOperationalAccounts(null, null, $includeAdmins);

            $summary = [
                'total' => count($allAccounts),
                'technicians' => 0,
                'aobo' => 0,
                'subjects' => 0,
                'admins' => 0,
                'inactive' => 0,
            ];
            foreach ($allAccounts as $acc) {
                $rName = strtoupper((string) ($acc['role_name'] ?? ''));
                if ($rName === 'TECHNICIAN') {
                    $summary['technicians']++;
                } elseif ($rName === 'SYSTEM_USER') {
                    $summary['aobo']++;
                } elseif ($rName === 'SUBJECT') {
                    $summary['subjects']++;
                } elseif ($rName === 'ADMIN' || $rName === 'SUPER_ADMIN') {
                    $summary['admins']++;
                }
                if (strtolower((string) ($acc['account_status'] ?? 'active')) !== 'active') {
                    $summary['inactive']++;
                }
            }

            return Response::json([
                'status' => 'success',
                'users' => $accounts,
                'accounts' => $accounts, // Alias for backward compatibility
                'summary' => $summary,
            ]);
        } catch (Throwable $e) {
            error_log('Admin Get Users Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load personnel roster.'], 500);
        }
    }

    /**
     * POST /api/admin/users
     * Creates a new operational account (AO/BO, Technician, or Subject).
     */
    public function handleCreateUser(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $payload = [
            'role' => $request->input('role', 'SYSTEM_USER'),
            'full_name' => $request->input('full_name'),
            'username' => $request->input('username'),
            'email' => $request->input('email'),
            'password' => $request->input('password'),
            'org_unit_id' => $request->input('org_unit_id'),
            'employee_number' => $request->input('employee_number'),
            'designation' => $request->input('designation'),
            'contact_number' => $request->input('contact_number'),
            'joined_date' => $request->input('joined_date'),
        ];

        try {
            $result = $this->userAdminService->createOperationalAccount($payload, (int) $admin['user_id']);
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Create User Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create user account.'], 500);
        }
    }

    /**
     * POST /api/super-admin/admins
     * Creates an ADMIN account; route middleware restricts this to SUPER_ADMIN.
     */
    public function handleCreateAdminAccount(Request $request): Response
    {
        $superAdmin = Session::getCurrentUser();
        if ($superAdmin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }
        if (($superAdmin['role_name'] ?? '') !== 'SUPER_ADMIN') {
            return Response::json(['status' => 'error', 'message' => 'Super administrator authorization is required.'], 403);
        }

        $payload = [
            'full_name' => $request->input('full_name'),
            'username' => $request->input('username'),
            'email' => $request->input('email'),
            'password' => $request->input('password'),
            'org_unit_id' => $request->input('org_unit_id'),
        ];
        try {
            $result = $this->userAdminService->createAdminAccount($payload, (int) $superAdmin['user_id']);
            return Response::json($result, 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Super Admin Create Admin Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create administrator account.'], 500);
        }
    }

    /**
     * POST /api/admin/users/update
     * Updates an operational user's profile with extended attributes and retirement handling.
     */
    public function handleUpdateUser(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $userId = (int) $request->input('user_id', 0);
        $payload = [
            'full_name' => $request->input('full_name'),
            'email' => $request->input('email'),
            'org_unit_id' => $request->input('org_unit_id'),
            'account_status' => $request->input('account_status'),
            'role' => $request->input('role'),
            'employee_number' => $request->input('employee_number'),
            'designation' => $request->input('designation'),
            'contact_number' => $request->input('contact_number'),
            'joined_date' => $request->input('joined_date'),
            'retired_date' => $request->input('retired_date'),
        ];

        try {
            $result = $this->userAdminService->updateOperationalAccount($userId, $payload, (int) $admin['user_id']);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Update User Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update account.'], 500);
        }
    }

    /**
     * POST /api/admin/users/status
     * Toggles/sets user account status (active, inactive, locked).
     */
    public function handleUpdateUserStatus(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $userId = (int) $request->input('user_id', 0);
        $status = (string) $request->input('status', '');

        try {
            $result = $this->userAdminService->setAccountStatus($userId, $status, (int) $admin['user_id']);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Update User Status Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update user status.'], 500);
        }
    }

    /**
     * POST /api/admin/users/unlock
     * Unlocks a locked user account and clears lockout counters.
     */
    public function handleUnlockUser(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        $userId = (int) $request->input('user_id', 0);
        if ($userId <= 0) {
            return Response::json(['status' => 'error', 'message' => 'Invalid user ID.'], 422);
        }

        try {
            $result = $this->userAdminService->unlockUser($userId, (int) $admin['user_id']);
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Unlock User Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to unlock user.'], 500);
        }
    }

    /**
     * POST /api/admin/users/password
     * Sets a new password for an operational account without returning it.
     */
    public function handleResetUserPassword(Request $request): Response
    {
        $admin = Session::getCurrentUser();
        if ($admin === null) {
            return Response::json(['status' => 'error', 'message' => 'Authentication required.'], 401);
        }

        try {
            $result = $this->userAdminService->resetOperationalAccountPassword(
                (int) $request->input('user_id', 0),
                (string) $request->input('new_password', ''),
                (int) $admin['user_id']
            );
            return Response::json($result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Admin Reset User Password Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to reset user password.'], 500);
        }
    }

    /**
     * GET /api/admin/ao-bo-accounts (Backward-compatibility)
     */
    public function handleGetAoBoAccounts(Request $request): Response
    {
        return $this->handleGetUsers($request);
    }

    /**
     * POST /api/admin/ao-bo-accounts (Backward-compatibility)
     */
    public function handleCreateAoBoAccount(Request $request): Response
    {
        return $this->handleCreateUser($request);
    }
}
