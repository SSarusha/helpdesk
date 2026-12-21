<?php

declare(strict_types=1);

namespace App\Domains\Tickets;

use InvalidArgumentException;

/**
 * Service orchestrating technician ticket lifecycle operations.
 */
class TechnicianTicketService
{
    private TechnicianTicketRepository $repository;

    public function __construct(TechnicianTicketRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Get tickets assigned to technician.
     *
     * @param int $technicianId
     * @param string|null $statusFilter
     * @param string|null $search
     * @return array<int, array<string, mixed>>
     */
    public function getTicketsForTechnician(int $technicianId, ?string $statusFilter = null, ?string $search = null): array
    {
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->getTicketsForTechnician($technicianId, $statusFilter, $search);
    }

    /**
     * Get complete ticket dossier.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @return array<string, mixed>|null
     */
    public function getTicketDetail(int $ticketId, int $technicianId): ?array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->getTicketDetail($ticketId, $technicianId);
    }

    /**
     * Acknowledge ticket assignment.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @return bool
     */
    public function acknowledgeAssignment(int $ticketId, int $technicianId): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->acknowledgeAssignment($ticketId, $technicianId);
    }

    /**
     * Start active work session on ticket.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @return bool
     */
    public function startWork(int $ticketId, int $technicianId): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->startWork($ticketId, $technicianId);
    }

    /**
     * Submit reassignment request.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param string $reason
     * @param int|null $proposedTechnicianId
     * @return int Request ID
     */
    public function requestReassignment(int $ticketId, int $technicianId, string $reason, ?int $proposedTechnicianId = null): int
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new InvalidArgumentException('Please provide a substantive reason for requesting reassignment.');
        }
        return $this->repository->requestReassignment($ticketId, $technicianId, $cleanReason, $proposedTechnicianId);
    }

    /**
     * Record equipment handover.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Handover ID
     */
    public function recordHandover(int $ticketId, int $technicianId, array $data): int
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->recordHandover($ticketId, $technicianId, $data);
    }

    /**
     * Record or update repair dependency.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Dependency ID
     */
    public function recordDependency(int $ticketId, int $technicianId, array $data): int
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->recordDependency($ticketId, $technicianId, $data);
    }

    /**
     * Complete repair, record resolution summary and verified condition.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function resolveTicket(int $ticketId, int $technicianId, array $data): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->resolveTicket($ticketId, $technicianId, $data);
    }

    /**
     * Get workload overview metrics.
     *
     * @param int $technicianId
     * @return array<string, mixed>
     */
    public function getOverviewSummary(int $technicianId): array
    {
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->getOverviewSummary($technicianId);
    }

    /**
     * Get reassignments submitted by technician.
     *
     * @param int $technicianId
     * @return array<int, array<string, mixed>>
     */
    public function getReassignments(int $technicianId): array
    {
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->getReassignmentsForTechnician($technicianId);
    }

    /**
     * Get peer technicians.
     *
     * @param int $technicianId
     * @return array<int, array<string, mixed>>
     */
    public function getPeerTechnicians(int $technicianId): array
    {
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->getPeerTechnicians($technicianId);
    }

    /**
     * Record a multi-stage diagnostic or on-site inspection.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Inspection ID
     */
    public function recordInspection(int $ticketId, int $technicianId, array $data): int
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->recordInspection($ticketId, $technicianId, $data);
    }

    /**
     * Append an immutable follow-up comment / note to an existing inspection.
     *
     * @param int $inspectionId
     * @param int $ticketId
     * @param int $userId
     * @param string $commentText
     * @return int Note ID
     */
    public function addInspectionComment(int $inspectionId, int $ticketId, int $userId, string $commentText): int
    {
        if ($inspectionId <= 0) {
            throw new InvalidArgumentException('A valid inspection ID is required.');
        }
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user identifier.');
        }
        return $this->repository->addInspectionComment($inspectionId, $ticketId, $userId, $commentText);
    }

    /**
     * Get all inspections for a ticket.
     *
     * @param int $ticketId
     * @return array<int, array<string, mixed>>
     */
    public function getTicketInspections(int $ticketId): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        return $this->repository->getTicketInspections($ticketId);
    }

    /**
     * Conclude the active inspection phase and transition ticket back to in_progress.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param string|null $summary
     * @return bool
     */
    public function endInspection(int $ticketId, int $technicianId, ?string $summary = null): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->endInspection($ticketId, $technicianId, $summary);
    }

    /**
     * Request equipment handover from department officer / AO/BO to the workshop.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return int Handover ID
     */
    public function requestHandover(int $ticketId, int $technicianId, array $data): int
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->requestHandover($ticketId, $technicianId, $data);
    }

    /**
     * Confirm physical receipt of equipment at the ICT workshop.
     *
     * @param int $ticketId
     * @param int $userId
     * @param array<string, mixed> $data
     * @param string $userRole
     * @return bool
     */
    public function confirmDeviceReceived(int $ticketId, int $userId, array $data, string $userRole): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user identifier.');
        }
        return $this->repository->confirmDeviceReceived($ticketId, $userId, $data, $userRole);
    }

    /**
     * Mark a workshop-repaired device as verified and ready for collection.
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function markReadyToCollect(int $ticketId, int $technicianId, array $data): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->markReadyToCollect($ticketId, $technicianId, $data);
    }

    /**
     * Start a remote assistance session (AnyDesk, TeamViewer, RDP, etc.).
     *
     * @param int $ticketId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function startRemoteSession(int $ticketId, int $technicianId, array $data): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->startRemoteSession($ticketId, $technicianId, $data);
    }

    /**
     * End a remote assistance session and record findings.
     *
     * @param int $sessionId
     * @param int $technicianId
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function endRemoteSession(int $sessionId, int $technicianId, array $data): array
    {
        if ($sessionId <= 0) {
            throw new InvalidArgumentException('A valid session ID is required.');
        }
        if ($technicianId <= 0) {
            throw new InvalidArgumentException('Invalid technician identifier.');
        }
        return $this->repository->endRemoteSession($sessionId, $technicianId, $data);
    }

    /**
     * Retrieve remote assistance sessions for a ticket.
     *
     * @param int $ticketId
     * @return array<int, array<string, mixed>>
     */
    public function getRemoteSessions(int $ticketId): array
    {
        if ($ticketId <= 0) {
            return [];
        }
        return $this->repository->getRemoteSessionsForTicket($ticketId);
    }
}

