<?php
declare(strict_types=1);
namespace App\Domains\Personnel;
use InvalidArgumentException;
/**
 * Service for administrative technician roster, dossier views, and itemized work reporting.
 */
class TechnicianService
{
    private TechnicianRepository $technicianRepository;
    public function __construct(TechnicianRepository $technicianRepository)
    {
        $this->technicianRepository = $technicianRepository;
    }
    /**
     * Retrieve all active technicians with their current workload.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTechnicians(): array
    {
        return $this->technicianRepository->getTechniciansWithWorkload();
    }
    /**
     * Retrieve complete operational dossier for a specific technician.
     *
     * @param int $technicianId
     * @return array<string, mixed>|null
     */
    public function getTechnicianDetail(int $technicianId): ?array
    {
        if ($technicianId <= 0) {
            return null;
        }
        return $this->technicianRepository->getTechnicianDetail($technicianId);
    }
    /**
     * Retrieve aggregated technician work and activity report for a selected timeframe.
     *
     * @param string $startDate
     * @param string $endDate
     * @param int|null $technicianId
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     */
    public function getTechnicianWorkReport(string $startDate = '', string $endDate = '', ?int $technicianId = null): array
    {
        if (empty($endDate)) {
            $endDate = date('Y-m-d');
        }
        if (empty($startDate)) {
            $startDate = date('Y-m-d', strtotime('-30 days'));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            throw new InvalidArgumentException('Start and end dates must be in YYYY-MM-DD format.');
        }
        if ($startDate > $endDate) {
            throw new InvalidArgumentException('Start date cannot be after end date.');
        }
        return $this->technicianRepository->getTechnicianWorkReport($startDate, $endDate, $technicianId);
    }
}
