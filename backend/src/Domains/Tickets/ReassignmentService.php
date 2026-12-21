<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Domains\Personnel\TechnicianRepository;
use InvalidArgumentException;
/**
 * Service orchestrating administrative review, validation, and approval of technician reassignment requests.
 */
class ReassignmentService
{
    private ReassignmentRepository $reassignmentRepository;
    private TechnicianRepository $technicianRepository;
    public function __construct(
        ReassignmentRepository $reassignmentRepository,
        TechnicianRepository $technicianRepository
    ) {
        $this->reassignmentRepository = $reassignmentRepository;
        $this->technicianRepository = $technicianRepository;
    }
    /**
     * Retrieve technician reassignment requests.
     *
     * @param string $statusFilter
     * @return array<int, array<string, mixed>>
     */
    public function getReassignmentRequests(string $statusFilter = 'all'): array
    {
        return $this->reassignmentRepository->getReassignmentRequests($statusFilter);
    }
    /**
     * Review a technician reassignment request (Approve, Reject, or close as unrepairable).
     *
     * @param int $requestId
     * @param string $decision 'approved', 'rejected', or 'cannot_repair'
     * @param int $adminUserId
     * @param int|null $replacementTechId Required if decision is 'approved'
     * @param string|null $notes
     * @return array{status: string, message: string}
     */
    public function reviewReassignmentRequest(
        int $requestId,
        string $decision,
        int $adminUserId,
        ?int $replacementTechId = null,
        ?string $notes = null
    ): array {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException('Admin authentication required.');
        }
        $cleanDecision = strtolower(trim($decision));
        if ($cleanDecision === 'approve') {
            $cleanDecision = 'approved';
        } elseif ($cleanDecision === 'reject') {
            $cleanDecision = 'rejected';
        }
        if (!in_array($cleanDecision, ['approved', 'rejected', 'cannot_repair'], true)) {
            throw new InvalidArgumentException("Decision must be 'approved', 'rejected', or 'cannot_repair'.");
        }
        if ($cleanDecision === 'approved') {
            if (!$replacementTechId || $replacementTechId <= 0) {
                throw new InvalidArgumentException('Please select an active replacement technician.');
            }
            $eligibleTechs = $this->technicianRepository->getTechniciansWithWorkload();
            $eligibleIds = array_map('intval', array_column($eligibleTechs, 'user_id'));
            if (!in_array($replacementTechId, $eligibleIds, true)) {
                throw new InvalidArgumentException('Selected replacement technician is not active or eligible.');
            }
            $this->reassignmentRepository->approveReassignmentRequest(
                $requestId,
                $adminUserId,
                $replacementTechId,
                $notes
            );
            return [
                'status' => 'success',
                'message' => 'Reassignment request approved. Ticket assigned to replacement technician.',
            ];
        }
        if ($cleanDecision === 'cannot_repair') {
            $reason = trim((string) $notes);
            if (strlen($reason) < 5) {
                throw new InvalidArgumentException('Cannot-repair decision requires a documented reason of at least 5 characters.');
            }
            $this->reassignmentRepository->closeTicketAsUnrepairable($requestId, $adminUserId, $reason);
            return [
                'status' => 'success',
                'message' => 'Ticket closed as unrepairable and asset condition marked not working.',
            ];
        }
        // Decision is rejected
        $reason = trim((string) $notes);
        if (strlen($reason) < 5) {
            throw new InvalidArgumentException('Rejection requires a documented reason of at least 5 characters.');
        }
        $this->reassignmentRepository->rejectReassignmentRequest($requestId, $adminUserId, $reason);
        return [
            'status' => 'success',
            'message' => 'Reassignment request rejected.',
        ];
    }
}
