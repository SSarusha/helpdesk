<?php
declare(strict_types=1);
namespace App\Domains\Assets;

use DateTimeImmutable;
use InvalidArgumentException;

final class AssetRegistrationFields
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, int|string|null>
     */
    public static function normalizeProfile(array $input, string $typeName, bool $isAdminContext = false): array
    {
        $serialNumber = trim((string) ($input['serial_number'] ?? ''));
        $manufacturer = trim((string) ($input['manufacturer'] ?? ''));
        $model = trim((string) ($input['model'] ?? ''));
        if (strlen($serialNumber) < 3 || strlen($serialNumber) > 150) {
            throw new InvalidArgumentException('Serial number must be between 3 and 150 characters.');
        }
        if (strlen($manufacturer) > 100 || strlen($model) > 100) {
            throw new InvalidArgumentException('Manufacturer and model cannot exceed 100 characters.');
        }
        return array_merge([
            'serial_number' => $serialNumber,
            'manufacturer' => $manufacturer !== '' ? $manufacturer : null,
            'model' => $model !== '' ? $model : null,
        ], self::normalize($input, $typeName, true, $isAdminContext));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, int|string|null>
     */
    public static function normalize(
        array $input,
        string $typeName,
        bool $requireTypeSpecificFields = true,
        bool $isAdminContext = false
    ): array {
        $purchasingDate = self::parseOptionalDate($input['purchasing_date'] ?? null, 'Purchasing date');
        $branchReceivedDate = self::parseOptionalDate($input['branch_received_date'] ?? null, 'Branch received date');
        $warrantyPeriodMonths = self::parseWarrantyMonths($input);

        $acquisitionCondition = null;
        $acquisitionRemark = null;
        if ($isAdminContext) {
            $rawAcq = strtolower(trim((string) ($input['acquisition_condition'] ?? '')));
            if ($rawAcq !== '') {
                if (!in_array($rawAcq, ['brand_new', 'used'], true)) {
                    throw new InvalidArgumentException('Asset condition must be Brand New or Used.');
                }
                $acquisitionCondition = $rawAcq;
                if ($acquisitionCondition === 'brand_new') {
                    if ($purchasingDate === null) {
                        throw new InvalidArgumentException('Purchasing date is required for Brand New assets.');
                    }
                    if ($warrantyPeriodMonths === null || $warrantyPeriodMonths < 1) {
                        throw new InvalidArgumentException('Warranty period is required for Brand New assets.');
                    }
                }
            }
            $rawRemark = trim((string) ($input['acquisition_remark'] ?? ''));
            if (mb_strlen($rawRemark) > 1000) {
                throw new InvalidArgumentException('Acquisition remark cannot exceed 1,000 characters.');
            }
            $acquisitionRemark = $rawRemark !== '' ? $rawRemark : null;
        }

        $hasWarrantyInputs = $purchasingDate !== null || $branchReceivedDate !== null || $warrantyPeriodMonths !== null;
        if ($hasWarrantyInputs || $isAdminContext) {
            $warrantyExpiry = self::computeWarrantyExpiryDate($purchasingDate, $branchReceivedDate, $warrantyPeriodMonths);
        } else {
            $rawExpiry = self::parseOptionalDate($input['warranty_expiry_date'] ?? null, 'Warranty expiry');
            $warrantyExpiry = $rawExpiry;
        }

        $normalized = [
            'warranty_expiry_date' => $warrantyExpiry,
            'purchasing_date' => $purchasingDate,
            'warranty_period_months' => $warrantyPeriodMonths,
            'branch_received_date' => $branchReceivedDate,
            'acquisition_condition' => $acquisitionCondition,
            'acquisition_remark' => $acquisitionRemark,
            'ram_gb' => null,
            'ram_ddr' => null,
            'processor_type' => null,
            'processor_generation' => null,
            'storage_type' => null,
            'storage_drives' => [],
            'desk_group_id' => self::parseOptionalPositiveInt($input['desk_group_id'] ?? null),
            'desk_group_name' => self::parseOptionalText($input['desk_group_name'] ?? null, 120, 'Desk group name'),
            'printer_color_mode' => null,
            'printer_duplex' => null,
        ];
        $isComputer = preg_match('/\b(pc|desktop|laptop|notebook)\b/i', $typeName) === 1;
        $type = strtolower($typeName);
        $isPrinter = str_contains($type, 'printer');

        $parsedDrives = self::parseStorageDrives($input);
        if ($isComputer) {
            $hasAnyComputerField = !empty($input['ram_gb'])
                || !empty($input['ram_ddr'])
                || !empty($input['processor_type'])
                || !empty($input['processor_generation'])
                || !empty($input['storage_type'])
                || $parsedDrives !== [];
            if (!$requireTypeSpecificFields && !$hasAnyComputerField) {
                $isComputer = false;
            }
        }
        if ($isComputer) {
            $ram = filter_var($input['ram_gb'] ?? null, FILTER_VALIDATE_INT);
            if ($ram === false || !in_array($ram, [4, 8, 16, 32, 64, 128], true)) {
                throw new InvalidArgumentException('Choose a supported RAM size for this computer.');
            }
            $ramDdr = strtolower(trim((string) ($input['ram_ddr'] ?? '')));
            if ($ramDdr !== '' && !in_array($ramDdr, ['ddr2', 'ddr3', 'ddr4', 'ddr5', 'lpddr4', 'lpddr5'], true)) {
                throw new InvalidArgumentException('Choose a valid RAM DDR type (DDR3, DDR4, DDR5, etc.).');
            }
            $processor = (string) ($input['processor_type'] ?? '');
            if (!in_array($processor, ['intel', 'amd_ryzen'], true)) {
                throw new InvalidArgumentException('Choose Intel or AMD Ryzen as the processor type.');
            }
            $processorGen = self::parseOptionalText($input['processor_generation'] ?? null, 50, 'Processor generation');

            if ($parsedDrives !== []) {
                $storage = $parsedDrives[0]['storage_type'];
            } else {
                $storage = (string) ($input['storage_type'] ?? '');
                if (!in_array($storage, ['hdd', 'ssd', 'nvme'], true)) {
                    throw new InvalidArgumentException('Choose HDD, SSD, or NVMe as the storage type.');
                }
                $legacyCap = filter_var($input['storage_capacity_gb'] ?? null, FILTER_VALIDATE_INT);
                if ($legacyCap !== false && $legacyCap > 0 && $legacyCap <= 100000) {
                    $parsedDrives = [['storage_type' => $storage, 'capacity_gb' => (int) $legacyCap]];
                }
            }
            $normalized['ram_gb'] = $ram;
            $normalized['ram_ddr'] = $ramDdr !== '' ? $ramDdr : null;
            $normalized['processor_type'] = $processor;
            $normalized['processor_generation'] = $processorGen;
            $normalized['storage_type'] = $storage;
            $normalized['storage_drives'] = $parsedDrives;
        }

        if ($isPrinter) {
            $hasAnyPrinterField = !empty($input['printer_color_mode'])
                || isset($input['printer_duplex']);
            if (!$requireTypeSpecificFields && !$hasAnyPrinterField) {
                $isPrinter = false;
            }
        }
        if ($isPrinter) {
            $colorMode = (string) ($input['printer_color_mode'] ?? '');
            if (!in_array($colorMode, ['color', 'black_white'], true)) {
                throw new InvalidArgumentException('Choose color or black and white for the printer.');
            }
            $duplex = (string) ($input['printer_duplex'] ?? '');
            if (!in_array($duplex, ['0', '1'], true)) {
                throw new InvalidArgumentException('Choose duplex or single-sided printing.');
            }
            $normalized['printer_color_mode'] = $colorMode;
            $normalized['printer_duplex'] = (int) $duplex;
        }

        $condition = (string) ($input['current_condition'] ?? 'working');
        if ($condition === 'beyond_repair') {
            $condition = 'unrepairable';
        }
        if (!in_array($condition, ['working', 'faulty', 'unrepairable', 'unknown'], true)) {
            throw new InvalidArgumentException('Choose a valid asset condition.');
        }
        $normalized['current_condition'] = $condition;

        return $normalized;
    }

    public static function computeWarrantyExpiryDate(
        ?string $purchasingDate,
        ?string $branchReceivedDate,
        ?int $warrantyPeriodMonths
    ): ?string {
        if ($warrantyPeriodMonths === null || $warrantyPeriodMonths < 1) {
            return null;
        }
        $baseDate = $purchasingDate ?? $branchReceivedDate;
        if ($baseDate === null) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $baseDate);
        if ($dt === false) {
            return null;
        }
        return $dt->modify("+{$warrantyPeriodMonths} months")->format('Y-m-d');
    }

    private static function parseOptionalDate($raw, string $label): ?string
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $val);
        if ($date === false || $date->format('Y-m-d') !== $val) {
            throw new InvalidArgumentException("{$label} must be a valid date.");
        }
        return $val;
    }

    private static function parseWarrantyMonths(array $input): ?int
    {
        if (isset($input['warranty_period_months']) && $input['warranty_period_months'] !== '' && $input['warranty_period_months'] !== null) {
            $months = filter_var($input['warranty_period_months'], FILTER_VALIDATE_INT);
            if ($months === false || $months < 0 || $months > 1200) {
                throw new InvalidArgumentException('Warranty period must be a valid number of months.');
            }
            return $months > 0 ? (int) $months : null;
        }
        $rawVal = $input['warranty_period_value'] ?? null;
        if ($rawVal === null || $rawVal === '') {
            return null;
        }
        $val = filter_var($rawVal, FILTER_VALIDATE_INT);
        if ($val === false || $val < 0 || $val > 100) {
            throw new InvalidArgumentException('Warranty period must be a valid positive number.');
        }
        if ($val === 0) {
            return null;
        }
        $unit = strtolower(trim((string) ($input['warranty_period_unit'] ?? 'years')));
        if ($unit === 'months' || $unit === 'month') {
            return (int) $val;
        }
        if ($unit === 'years' || $unit === 'year') {
            return (int) $val * 12;
        }
        throw new InvalidArgumentException('Warranty period unit must be Years or Months.');
    }

    /**
     * @param array<string, mixed> $input
     * @return array<int, array{storage_type: string, capacity_gb: int}>
     */
    private static function parseStorageDrives(array $input): array
    {
        $raw = $input['storage_drives'] ?? null;
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('Storage drives payload must be valid JSON.');
            }
            $raw = $decoded;
        }
        if (!is_array($raw)) {
            return [];
        }
        $drives = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $type = strtolower(trim((string) ($entry['storage_type'] ?? '')));
            $cap = filter_var($entry['capacity_gb'] ?? null, FILTER_VALIDATE_INT);
            if ($type === '' && ($cap === false || $cap === null)) {
                continue;
            }
            if (!in_array($type, ['hdd', 'ssd', 'nvme'], true)) {
                throw new InvalidArgumentException('Each storage drive must be HDD, SSD, or NVMe.');
            }
            if ($cap === false || $cap < 1 || $cap > 100000) {
                throw new InvalidArgumentException('Each storage drive must have a valid capacity in GB.');
            }
            $drives[] = [
                'storage_type' => $type,
                'capacity_gb' => (int) $cap,
            ];
        }
        return $drives;
    }

    private static function parseOptionalPositiveInt($raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return null;
        }
        $val = filter_var($raw, FILTER_VALIDATE_INT);
        return ($val !== false && $val > 0) ? (int) $val : null;
    }

    private static function parseOptionalText($raw, int $maxLen, string $label): ?string
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }
        if (mb_strlen($val) > $maxLen) {
            throw new InvalidArgumentException("{$label} cannot exceed {$maxLen} characters.");
        }
        return $val;
    }
}
