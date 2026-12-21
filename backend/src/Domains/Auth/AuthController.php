<?php

declare(strict_types=1);

namespace App\Domains\Auth;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Domains\Personnel\UserRepository;
use Throwable;

class AuthController
{
    private AuthService $authService;

    public function __construct(?AuthService $authService = null)
    {
        if ($authService === null) {
            $db = Database::getConnection();
            $userRepo = new UserRepository($db);
            $this->authService = new AuthService($userRepo);
        } else {
            $this->authService = $authService;
        }
    }

    public function handleLogin(Request $request): Response
    {
        $username = trim((string) $request->get('username', ''));
        $password = (string) $request->get('password', '');

        if ($username === '' || $password === '') {
            return Response::json([
                'status' => 'error',
                'message' => 'Enter your username and password.',
            ], 400);
        }

        try {
            $result = $this->authService->authenticate($username, $password, $request->getClientIp());

            if (!$result['success'] || !isset($result['user'])) {
                return Response::json([
                    'status' => 'error',
                    'message' => $result['error'] ?? 'Invalid username or password.',
                ], 401);
            }

            Session::login($result['user']);

            // Issue persistent auth cookie token
            try {
                $db = Database::getConnection();
                $tokenRepo = new AuthTokenRepository($db);
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);
                $expiresAt = date('Y-m-d H:i:s', time() + (86400 * 30));

                $tokenRepo->createToken((int) $result['user']['user_id'], $tokenHash, $expiresAt);

                if (!headers_sent()) {
                    setcookie('auth_token', $rawToken, [
                        'expires' => time() + (86400 * 30),
                        'path' => '/',
                        'secure' => Session::isSecureRequest(),
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
            } catch (Throwable $tokenErr) {
                error_log('Auth Token generation failure: ' . $tokenErr->getMessage());
            }

            $user = $result['user'];
            $role = (string) ($user['role_name'] ?? '');

            if (!empty($user['must_change_password'])) {
                try {
                    $db = Database::getConnection();
                    $chk = $db->prepare("SELECT COUNT(*) FROM NOTIFICATION WHERE user_id = ? AND notification_type = 'security_alert' AND read_at IS NULL");
                    $chk->execute([(int) $user['user_id']]);
                    if ((int) $chk->fetchColumn() === 0) {
                        $ins = $db->prepare("INSERT INTO NOTIFICATION (user_id, notification_type, message, created_at) VALUES (?, 'security_alert', 'Security notice: Please change your initial or temporary password to secure your account.', NOW())");
                        $ins->execute([(int) $user['user_id']]);
                    }
                } catch (Throwable $notifErr) {
                    error_log('Password change notification alert notice: ' . $notifErr->getMessage());
                }
            }

            return Response::json([
                'status' => 'success',
                'message' => 'Signed in successfully.',
                'user' => [
                    'user_id' => (int) $user['user_id'],
                    'username' => (string) $user['username'],
                    'full_name' => (string) $user['full_name'],
                    'email' => (string) $user['email'],
                    'employee_number' => (string) ($user['employee_number'] ?? ''),
                    'designation' => (string) ($user['designation'] ?? ''),
                    'contact_number' => (string) ($user['contact_number'] ?? ''),
                    'role_name' => $role,
                    'org_unit_id' => isset($user['org_unit_id']) ? (int) $user['org_unit_id'] : null,
                    'unit_name' => (string) ($user['unit_name'] ?? ''),
                    'organization_unit' => (string) ($user['unit_name'] ?? ''),
                    'parent_org_unit_id' => isset($user['parent_org_unit_id']) && $user['parent_org_unit_id'] !== null ? (int) $user['parent_org_unit_id'] : null,
                    'parent_unit_name' => (string) ($user['parent_unit_name'] ?? ''),
                    'must_change_password' => !empty($user['must_change_password']),
                ],
                'role' => $role,
                'must_change_password' => !empty($user['must_change_password']),
                'csrf_token' => Session::getCsrfToken(),
            ]);
        } catch (Throwable $e) {
            error_log('Login API Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            
            $payload = [
                'status'  => 'error',
                'message' => 'An unexpected error occurred during login. Please try again later.',
            ];

            if (defined('APP_DEBUG') && APP_DEBUG) {
                $payload['debug'] = [
                    'exception' => get_class($e),
                    'message'   => $e->getMessage(),
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                    'trace'     => explode("\n", $e->getTraceAsString()),
                ];
            }

            return Response::json($payload, 500);
        }
    }

    public function handleLogout(Request $request): Response
    {
        Session::logout();
        return Response::json([
            'status' => 'success',
            'message' => 'Signed out successfully.',
        ]);
    }

    public function handleSession(Request $request): Response
    {
        $user = Session::getCurrentUser();

        if ($user === null) {
            return Response::json([
                'status' => 'error',
                'authenticated' => false,
                'message' => 'Not authenticated.',
            ], 401);
        }

        return Response::json([
            'status' => 'success',
            'authenticated' => true,
            'user' => $user,
            'csrf_token' => Session::getCsrfToken(),
        ]);
    }
}

