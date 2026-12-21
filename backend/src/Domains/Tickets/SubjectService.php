<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Core\Security\PasswordPolicy;
use App\Domains\Personnel\UserRepository;
use InvalidArgumentException;
use RuntimeException;
class SubjectService
{
    private UserRepository $userRepository;
    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }
    /**
     * Create a SUBJECT login under the AO/BO's own organizational unit.
     *
     * @param array<string, mixed> $data
     * @return array{user_id: int, username: string, email: string}
     */
    public function createAccount(int $orgUnitId, array $data, ?int $createdByUserId = null): array
    {
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $employeeNumber = trim((string) ($data['employee_number'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        if ($fullName === '' || strlen($fullName) > 150) {
            throw new InvalidArgumentException('Enter a full name of up to 150 characters.');
        }
        if ($employeeNumber === '' || strlen($employeeNumber) > 50) {
            throw new InvalidArgumentException('Enter an employee number of up to 50 characters.');
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $username)) {
            throw new InvalidArgumentException('Username must be 3-100 characters and use only letters, numbers, dots, underscores, or hyphens.');
        }
        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        PasswordPolicy::validate($password);
        if ($orgUnitId <= 0) {
            throw new RuntimeException('Your account is not associated with an active department.');
        }
        if ($createdByUserId !== null && $createdByUserId <= 0) {
            throw new RuntimeException('Your account could not be verified.');
        }
        $userId = $this->userRepository->createSubjectAccount($orgUnitId, [
            'full_name' => $fullName,
            'employee_number' => $employeeNumber,
            'username' => $username,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ], $createdByUserId);
        return [
            'user_id' => $userId,
            'employee_number' => $employeeNumber,
            'username' => $username,
            'email' => $email,
        ];
    }

    /**
     * @return array<int, array{user_id: int, full_name: string, username: string, email: string, account_status: string}>
     */
    public function getAccountsForOrgUnit(int $orgUnitId): array
    {
        if ($orgUnitId <= 0) {
            throw new RuntimeException('Your account is not associated with an active department.');
        }
        return $this->userRepository->getSubjectAccountsForOrgUnit($orgUnitId);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateAccount(int $orgUnitId, int $userId, array $data): void
    {
        if ($orgUnitId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Select a valid subject account.');
        }
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $username = trim((string) ($data['username'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        if ($fullName === '' || strlen($fullName) > 150) {
            throw new InvalidArgumentException('Enter a full name of up to 150 characters.');
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,100}$/', $username)) {
            throw new InvalidArgumentException('Username must be 3-100 characters and use only letters, numbers, dots, underscores, or hyphens.');
        }
        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        if (!$this->userRepository->updateSubjectAccountForOrgUnit($userId, $orgUnitId, [
            'full_name' => $fullName,
            'username' => $username,
            'email' => $email,
        ])) {
            throw new RuntimeException('Subject account not found in your organization unit.');
        }
    }

    public function resetAccountPassword(int $orgUnitId, int $userId, string $password): void
    {
        if ($orgUnitId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Select a valid subject account.');
        }
        PasswordPolicy::validate($password);
        if (!$this->userRepository->resetSubjectAccountPasswordForOrgUnit(
            $userId,
            $orgUnitId,
            password_hash($password, PASSWORD_DEFAULT)
        )) {
            throw new RuntimeException('Subject account not found in your organization unit.');
        }
    }

    public function deactivateAccount(int $orgUnitId, int $userId): void
    {
        if ($orgUnitId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Select a valid subject account.');
        }
        if (!$this->userRepository->deactivateSubjectAccountForOrgUnit($userId, $orgUnitId)) {
            throw new RuntimeException('Subject account not found in your organization unit.');
        }
    }
}
