<?php

declare(strict_types=1);

namespace App\Domains\Network;

use InvalidArgumentException;

class NetworkService
{
    private const SERVICE_PROVIDERS = ['slt', 'dialog', 'mobitel', 'hutch'];
    private const MAX_CONNECTIONS_PER_SAVE = 50;

    private NetworkRepository $repository;

    public function __construct(NetworkRepository $repository)
    {
        $this->repository = $repository;
    }

    public function getBranchNetwork(int $orgUnitId): array
    {
        $this->repository->archiveExpiredBranchNetworks();
        $network = $this->repository->getBranchNetwork($orgUnitId);
        if ($network === null) {
            throw new InvalidArgumentException('The assigned organizational unit is not an active branch.');
        }

        return $network;
    }

    public function getActiveBranchNetworks(): array
    {
        $this->repository->archiveExpiredBranchNetworks();
        return $this->repository->getActiveBranchNetworks();
    }

    public function getBranchNetworkHistory(int $orgUnitId): array
    {
        $this->repository->archiveExpiredBranchNetworks();
        return $this->repository->getBranchNetworkHistory($orgUnitId);
    }

    public function getActiveBranchNetworkHistory(): array
    {
        $this->repository->archiveExpiredBranchNetworks();
        return $this->repository->getActiveBranchNetworkHistory();
    }

    public function saveBranchConnections(int $orgUnitId, int $userId, array $input): array
    {
        $rawConnections = $input['connections'] ?? null;
        if (!is_array($rawConnections)) {
            if (isset($input['connection_number']) || isset($input['service_provider']) || isset($input['package_name'])) {
                $rawConnections = [$input];
            } else {
                throw new InvalidArgumentException('Add at least one internet/data connection to save.');
            }
        }

        if (count($rawConnections) < 1 || count($rawConnections) > self::MAX_CONNECTIONS_PER_SAVE) {
            throw new InvalidArgumentException('Provide between 1 and 50 connections per save.');
        }

        $connections = [];
        foreach ($rawConnections as $connInput) {
            if (!is_array($connInput)) {
                throw new InvalidArgumentException('Each connection entry must be an object.');
            }
            $connections[] = $this->normalizeConnection($connInput);
        }

        [$updateContact, $contactPhone, $intercomExtension] = $this->normalizeBranchContact($input);

        $this->repository->saveBranchConnections(
            $orgUnitId,
            $connections,
            $userId,
            $updateContact,
            $contactPhone,
            $intercomExtension
        );

        return $this->getBranchNetwork($orgUnitId);
    }

    public function deleteBranchConnection(int $orgUnitId, int $connectionId, int $userId): array
    {
        if ($connectionId <= 0) {
            throw new InvalidArgumentException('A valid connection_id is required.');
        }

        $this->repository->deleteBranchConnection($orgUnitId, $connectionId, $userId);

        return $this->getBranchNetwork($orgUnitId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{
     *   connection_id: int|null,
     *   connection_number: string,
     *   service_provider: string,
     *   package_name: string,
     *   reload_date: string,
     *   expiry_date: string
     * }
     */
    private function normalizeConnection(array $input): array
    {
        $connectionId = null;
        if (isset($input['connection_id']) && $input['connection_id'] !== '' && $input['connection_id'] !== null) {
            $parsedId = filter_var($input['connection_id'], FILTER_VALIDATE_INT);
            if ($parsedId === false || $parsedId <= 0) {
                throw new InvalidArgumentException('Invalid connection_id provided.');
            }
            $connectionId = (int) $parsedId;
        }

        $rawConnNumber = $input['connection_number'] ?? null;
        if (!is_string($rawConnNumber)) {
            throw new InvalidArgumentException('Enter a connection number of 1 to 100 characters.');
        }
        $connectionNumber = trim($rawConnNumber);
        if ($connectionNumber === '' || mb_strlen($connectionNumber) > 100) {
            throw new InvalidArgumentException('Enter a connection number of 1 to 100 characters.');
        }

        $rawProvider = $input['service_provider'] ?? null;
        if (!is_string($rawProvider)) {
            throw new InvalidArgumentException('Select a valid service provider (SLT, Dialog, Mobitel, or Hutch).');
        }
        $serviceProvider = strtolower(trim($rawProvider));
        if (!in_array($serviceProvider, self::SERVICE_PROVIDERS, true)) {
            throw new InvalidArgumentException('Select a valid service provider (SLT, Dialog, Mobitel, or Hutch).');
        }

        $rawPackageName = $input['package_name'] ?? null;
        if (!is_string($rawPackageName)) {
            throw new InvalidArgumentException('Enter a package name of 1 to 255 characters.');
        }
        $packageName = trim($rawPackageName);
        if ($packageName === '' || mb_strlen($packageName) > 255) {
            throw new InvalidArgumentException('Enter a package name of 1 to 255 characters.');
        }

        $rawPrice = $input['package_price'] ?? null;
        if ($rawPrice === null || $rawPrice === '' || !is_numeric($rawPrice)) {
            throw new InvalidArgumentException('Enter a valid package price (0 or greater).');
        }
        $priceValue = (float) $rawPrice;
        if ($priceValue < 0 || $priceValue > 9999999.99) {
            throw new InvalidArgumentException('Package price must be between 0.00 and 9,999,999.99.');
        }
        $packagePrice = number_format($priceValue, 2, '.', '');

        $rawReloadDate = $input['reload_date'] ?? null;
        $rawExpiryDate = $input['expiry_date'] ?? null;
        if (!is_string($rawReloadDate) || !is_string($rawExpiryDate)) {
            throw new InvalidArgumentException('Enter valid package reload and expiry dates.');
        }
        $reloadDate = trim($rawReloadDate);
        $expiryDate = trim($rawExpiryDate);
        if (!$this->isValidDate($reloadDate) || !$this->isValidDate($expiryDate)) {
            throw new InvalidArgumentException('Enter valid package reload and expiry dates.');
        }
        if ($expiryDate < $reloadDate) {
            throw new InvalidArgumentException('The expiry date cannot be before the reload date.');
        }
        if ($expiryDate < date('Y-m-d')) {
            throw new InvalidArgumentException('A new package expiry date cannot be before today.');
        }

        return [
            'connection_id' => $connectionId,
            'connection_number' => $connectionNumber,
            'service_provider' => $serviceProvider,
            'package_name' => $packageName,
            'package_price' => $packagePrice,
            'reload_date' => $reloadDate,
            'expiry_date' => $expiryDate,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: bool, 1: string|null, 2: string|null}
     */
    private function normalizeBranchContact(array $input): array
    {
        $hasPhone = array_key_exists('contact_phone', $input);
        $hasIntercom = array_key_exists('intercom_extension', $input);
        if (!$hasPhone && !$hasIntercom) {
            return [false, null, null];
        }

        $phone = trim((string) ($input['contact_phone'] ?? ''));
        if ($phone !== '') {
            $digits = preg_replace('/[\s\-]+/', '', $phone) ?? '';
            if (!preg_match('/^\d{10}$/', $digits)) {
                throw new InvalidArgumentException('External landline number must be a 10-digit number (e.g. 0112435882).');
            }
            $phone = $digits;
        }

        $intercom = trim((string) ($input['intercom_extension'] ?? ''));
        if ($intercom !== '' && !preg_match('/^\d{4}$/', $intercom)) {
            throw new InvalidArgumentException('Internal intercom extension must be a 4-digit number (e.g. 4022).');
        }

        return [
            true,
            $phone !== '' ? $phone : null,
            $intercom !== '' ? $intercom : null,
        ];
    }

    private function isValidDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        $parts = explode('-', $value);
        return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    }
}
