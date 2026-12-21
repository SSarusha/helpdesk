<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Personnel\UserRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
class SubjectController
{
    private SubjectService $subjectService;
    public function __construct(?SubjectService $subjectService = null)
    {
        if ($subjectService !== null) {
            $this->subjectService = $subjectService;
            return;
        }
        $this->subjectService = new SubjectService(new UserRepository(Database::getConnection()));
    }
    public function handleCreateAccount(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (($user['role_name'] ?? '') !== 'SYSTEM_USER') {
            return Response::json(['status' => 'error', 'message' => 'Only AO/BO accounts can create subject accounts.'], 403);
        }
        try {
            $account = $this->subjectService->createAccount(
                (int) $user['org_unit_id'],
                $request->getBody(),
                (int) $user['user_id']
            );
            return Response::json([
                'status' => 'success',
                'message' => 'Subject account created for your department.',
                'account' => $account,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (Throwable $e) {
            error_log('Create Subject Account Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create the subject account.'], 500);
        }
    }

    public function handleGetAccounts(Request $request): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (($user['role_name'] ?? '') !== 'SYSTEM_USER') {
            return Response::json(['status' => 'error', 'message' => 'Only AO/BO accounts can view their subject accounts.'], 403);
        }
        try {
            return Response::json([
                'status' => 'success',
                'accounts' => $this->subjectService->getAccountsForOrgUnit((int) $user['org_unit_id']),
            ]);
        } catch (Throwable $e) {
            error_log('Get Subject Accounts Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to load your subject accounts.'], 500);
        }
    }

    public function handleUpdateAccount(Request $request): Response
    {
        return $this->runAccountAction($request, function (int $orgUnitId, array $body): array {
            $this->subjectService->updateAccount($orgUnitId, (int) ($body['user_id'] ?? 0), $body);
            return ['message' => 'Subject account updated.'];
        });
    }

    public function handleResetPassword(Request $request): Response
    {
        return $this->runAccountAction($request, function (int $orgUnitId, array $body): array {
            $this->subjectService->resetAccountPassword(
                $orgUnitId,
                (int) ($body['user_id'] ?? 0),
                (string) ($body['password'] ?? '')
            );
            return ['message' => 'Subject account password reset.'];
        });
    }

    public function handleDeactivateAccount(Request $request): Response
    {
        return $this->runAccountAction($request, function (int $orgUnitId, array $body): array {
            $this->subjectService->deactivateAccount($orgUnitId, (int) ($body['user_id'] ?? 0));
            return ['message' => 'Subject account deactivated.'];
        });
    }

    /**
     * @param callable(int, array<string, mixed>): array{message: string} $action
     */
    private function runAccountAction(Request $request, callable $action): Response
    {
        $user = Session::getCurrentUser();
        if ($user === null) {
            return Response::json(['status' => 'error', 'message' => 'Please sign in to continue.'], 401);
        }
        if (($user['role_name'] ?? '') !== 'SYSTEM_USER') {
            return Response::json(['status' => 'error', 'message' => 'Only AO/BO accounts can manage subject accounts.'], 403);
        }
        try {
            $result = $action((int) $user['org_unit_id'], $request->getBody());
            return Response::json(['status' => 'success'] + $result);
        } catch (InvalidArgumentException $e) {
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            $statusCode = strpos($e->getMessage(), 'not found in your organization unit') !== false ? 404 : 409;
            return Response::json(['status' => 'error', 'message' => $e->getMessage()], $statusCode);
        } catch (Throwable $e) {
            error_log('Manage Subject Account Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update the subject account.'], 500);
        }
    }
}
