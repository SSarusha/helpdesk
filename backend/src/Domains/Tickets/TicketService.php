<?php
declare(strict_types=1);
namespace App\Domains\Tickets;
use App\Domains\Assets\AssetRepository;
use finfo;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;
/**
 * Service encapsulating business rules and workflows for TICKET management.
 */
class TicketService
{
    private TicketRepository $ticketRepository;
    private AssetRepository $assetRepository;
    private PDO $db;
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];
    public function __construct(
        TicketRepository $ticketRepository,
        AssetRepository $assetRepository,
        PDO $db
    ) {
        $this->ticketRepository = $ticketRepository;
        $this->assetRepository = $assetRepository;
        $this->db = $db;
    }
    /**
     * Retrieve standard common problems.
     *
     * @return array<int, array{common_problem_id: int, problem_name: string, description: string|null}>
     */
    public function getActiveCommonProblems(): array
    {
        return $this->ticketRepository->getActiveCommonProblems();
    }
    /**
     * Get tickets submitted by a specific user with attachments and event history.
     *
     * @param int $userId Submitter User ID
     * @param int $limit Pagination limit
     * @param int $offset Pagination offset
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    public function getTicketsForSubmitter(
        int $userId,
        int $limit = 50,
        int $offset = 0,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        if ($limit < 1 || $limit > 100 || $offset < 0 || ($ticketId !== null && $ticketId <= 0)) {
            throw new InvalidArgumentException('Invalid ticket list pagination.');
        }
        return $this->includeTicketDetails(
            $this->ticketRepository->getTicketsBySubmitter($userId, $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm)
        );
    }
    /**
     * Get tickets created by any user in an AO/BO's department.
     *
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    public function getTicketsForDepartment(
        int $orgUnitId,
        int $limit = 50,
        int $offset = 0,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        if ($limit < 1 || $limit > 100 || $offset < 0 || ($ticketId !== null && $ticketId <= 0)) {
            throw new InvalidArgumentException('Invalid ticket list pagination.');
        }
        return $this->includeTicketDetails(
            $this->ticketRepository->getTicketsByDepartment($orgUnitId, $limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm)
        );
    }
    /**
     * Get tickets submitted directly to the administrator queue.
     *
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    public function getTicketsForAdmin(
        int $limit = 50,
        int $offset = 0,
        ?int $ticketId = null,
        string $statusGroup = 'all',
        string $searchColumn = '',
        string $searchTerm = ''
    ): array
    {
        if ($limit < 1 || $limit > 100 || $offset < 0 || ($ticketId !== null && $ticketId <= 0)) {
            throw new InvalidArgumentException('Invalid ticket list pagination.');
        }
        return $this->includeTicketDetails(
            $this->ticketRepository->getTicketsForAdmin($limit, $offset, $ticketId, $statusGroup, $searchColumn, $searchTerm)
        );
    }
    /**
     * Add attachment metadata and audit history to a ticket result.
     *
    * @param array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>} $result
    * @return array{tickets: array<int, array<string, mixed>>, has_more: bool, total_count: int, status_counts: array<int, array{status: string, department_review_status: string, count: int}>}
     */
    private function includeTicketDetails(array $result): array
    {
        $tickets = $result['tickets'];
        if ($tickets !== []) {
            $ticketIds = array_column($tickets, 'ticket_id');
            $attachments = $this->ticketRepository->getTicketAttachmentsForTickets($ticketIds);
            $events = $this->ticketRepository->getTicketEventsForTickets($ticketIds);
            $inspections = $this->ticketRepository->getTicketInspectionsForTickets($ticketIds);
            $handovers = $this->ticketRepository->getTicketHandoversForTickets($ticketIds);
            $remoteSessions = $this->ticketRepository->getRemoteSessionsForTickets($ticketIds);
            foreach ($tickets as &$ticket) {
                $id = (int) $ticket['ticket_id'];
                $ticket['attachments'] = $attachments[$id] ?? [];
                $ticket['events'] = $events[$id] ?? [];
                $ticket['inspections'] = $inspections[$id] ?? [];
                $ticket['handovers'] = $handovers[$id] ?? [];
                $ticket['remote_sessions'] = $remoteSessions[$id] ?? [];
            }
            unset($ticket);
        }
        return [
            'tickets' => $tickets,
            'has_more' => $result['has_more'],
            'total_count' => $result['total_count'],
            'status_counts' => $result['status_counts'],
        ];
    }
    /**
     * Validate and submit a new support ticket.
     *
     * @param int $userId Submitter User ID
     * @param int $orgUnitId Submitter's Org Unit ID
     * @param array<string, mixed> $postData
     * @param array<string, mixed> $files $_FILES array
     * @return array{status: string, message: string, ticket_id: int, ticket_number: string}
     */
    public function submitTicket(
        int $userId,
        int $orgUnitId,
        array $postData,
        array $files,
        string $submitterRole = 'SYSTEM_USER'
    ): array {
        if (!in_array($submitterRole, ['SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'], true)) {
            throw new InvalidArgumentException('This account is not permitted to submit support tickets.');
        }
        $isAdmin = in_array($submitterRole, ['ADMIN', 'SUPER_ADMIN'], true);
        $details = $this->validateTicketDetails($postData, $orgUnitId, $isAdmin);
        if ($details['contact_number'] === null) {
            $details['contact_number'] = $this->ticketRepository->getOrgUnitContactString($orgUnitId);
        }
        // Process file uploads
        $uploads = $this->processUploads($files);
        $storedPaths = [];
        $severity = strtolower(trim((string) ($postData['severity'] ?? 'medium')));
        if (!in_array($severity, ['low', 'medium', 'high', 'critical'], true)) {
            $severity = 'medium';
        }
        try {
            $this->db->beginTransaction();
            $ticketNumber = $this->generateTicketNumber();
            $ticketId = $this->ticketRepository->createTicket([
                'asset_id' => $details['asset_id'],
                'submitted_by' => $userId,
                'common_problem_id' => $details['common_problem_id'],
                'ticket_number' => $ticketNumber,
                'affected_worker_name' => $details['affected_worker_name'],
                'affected_worker_employee_no' => $details['affected_worker_employee_no'],
                'contact_number' => $details['contact_number'],
                'manual_problem_description' => $details['manual_problem_description'],
                'problem_details' => $details['problem_details'],
                'severity' => $severity,
                'department_review_status' => $submitterRole === 'SUBJECT' ? 'pending' : 'not_required',
            ]);
            $this->ticketRepository->updateAssetCondition($details['asset_id'], 'faulty');
            $this->ticketRepository->addConditionHistory(
                $details['asset_id'],
                $userId,
                $ticketId,
                'faulty',
                'ticket_submission',
                'Automatically marked not working when support ticket was submitted.'
            );
            // Initial ticket event
            $eventDetails = $submitterRole === 'SUBJECT'
                ? 'Ticket submitted by subject; awaiting department AO/BO review.'
                : ($isAdmin ? 'Ticket logged by ICT Administrator.' : 'Ticket submitted by AO/BO.');

            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $userId,
                'ticket_submitted',
                null,
                'submitted',
                $eventDetails
            );
            // Store attachments
            if ($uploads !== []) {
                $uploadDir = self::getUploadDirectory();
                foreach ($uploads as $upload) {
                    $storagePath = $uploadDir . DIRECTORY_SEPARATOR . $upload['storage_name'];
                    if (!move_uploaded_file($upload['temporary_path'], $storagePath)) {
                        throw new RuntimeException('Failed to store uploaded attachment securely.');
                    }
                    $storedPaths[] = $storagePath;
                    $this->ticketRepository->addTicketAttachment(
                        $ticketId,
                        $userId,
                        $upload['file_name'],
                        $upload['storage_name'],
                        $upload['mime_type']
                    );
                }
            }
            if ($submitterRole === 'SUBJECT') {
                $this->ticketRepository->notifyDepartmentOfficers(
                    $ticketId,
                    $orgUnitId,
                    'Subject ticket ' . $ticketNumber . ' is awaiting your department review.'
                );
            } elseif (!$isAdmin) {
                $this->ticketRepository->notifyAdmins(
                    $ticketId,
                    $orgUnitId,
                    'New support ticket ' . $ticketNumber . ' submitted for review.'
                );
            }
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => 'Support ticket submitted successfully.',
                'ticket_id' => $ticketId,
                'ticket_number' => $ticketNumber,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($storedPaths as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            throw $e;
        }
    }
    /**
     * Update the details of an unprocessed ticket owned by the caller.
     *
     * @param array<string, mixed> $postData
     * @return array{status: string, message: string, ticket_id: int, ticket_number: string}
     */
    public function updateTicket(int $userId, int $orgUnitId, array $postData): array
    {
        $ticketId = filter_var($postData['ticket_id'] ?? null, FILTER_VALIDATE_INT);
        if ($ticketId === false || $ticketId < 1) {
            throw new InvalidArgumentException('A valid ticket is required.');
        }
        $details = $this->validateTicketDetails($postData, $orgUnitId);
        if ($details['contact_number'] === null) {
            $details['contact_number'] = $this->ticketRepository->getOrgUnitContactString($orgUnitId);
        }

        try {
            $this->db->beginTransaction();
            $ticket = $this->ticketRepository->getEditableTicket((int) $ticketId, $userId);
            if ($ticket === null) {
                throw new RuntimeException('This ticket can no longer be edited or is not owned by your account.');
            }
            $this->ticketRepository->updateTicketDetails((int) $ticketId, $details);
            $this->ticketRepository->addTicketEvent(
                (int) $ticketId,
                $userId,
                'ticket_updated',
                'submitted',
                'submitted',
                'Ticket details updated by the submitter.'
            );
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => 'Ticket details updated successfully.',
                'ticket_id' => (int) $ticketId,
                'ticket_number' => (string) $ticket['ticket_number'],
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Hide an unprocessed ticket owned by the caller while retaining its history.
     *
     * @return array{status: string, message: string, ticket_id: int}
     */
    public function deleteTicket(int $userId, int $ticketId): array
    {
        if ($ticketId < 1) {
            throw new InvalidArgumentException('A valid ticket is required.');
        }
        try {
            $this->db->beginTransaction();
            $ticket = $this->ticketRepository->getEditableTicket($ticketId, $userId);
            if ($ticket === null) {
                throw new RuntimeException('This ticket can no longer be deleted or is not owned by your account.');
            }
            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $userId,
                'ticket_deleted',
                'submitted',
                'submitted',
                'Ticket hidden from operational views by the submitter.'
            );
            $this->ticketRepository->softDeleteUnprocessedTicket($ticketId, $userId);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return [
            'status' => 'success',
            'message' => 'Ticket hidden from all operational views. Its record and history have been retained.',
            'ticket_id' => $ticketId,
        ];
    }
    /**
     * Validate ticket details shared by creation and pre-processing edits.
     *
     * @param array<string, mixed> $postData
     * @return array{
     *     asset_id: int,
     *     common_problem_id: int|null,
     *     manual_problem_description: string|null,
     *     problem_details: string,
     *     affected_worker_name: string,
     *     affected_worker_employee_no: string|null
     * }
     */
    private function validateTicketDetails(array $postData, int $orgUnitId, bool $isAdmin = false): array
    {
        $assetId = filter_var($postData['asset_id'] ?? null, FILTER_VALIDATE_INT);
        $problemSource = (string) ($postData['problem_source'] ?? '');
        $commonProblemId = filter_var($postData['common_problem_id'] ?? null, FILTER_VALIDATE_INT);
        $manualDescription = trim((string) ($postData['manual_problem_description'] ?? ''));
        $problemDetails = trim((string) ($postData['problem_details'] ?? ''));
        $workerName = trim((string) ($postData['affected_worker_name'] ?? ''));
        $workerEmployeeNo = trim((string) ($postData['affected_worker_employee_no'] ?? ''));
        $contactNumber = trim((string) ($postData['contact_number'] ?? ''));

        if ($problemSource === '') {
            if ($commonProblemId !== false && $commonProblemId !== null && (int) $commonProblemId > 0) {
                $problemSource = 'common';
            } elseif ($manualDescription !== '') {
                $problemSource = 'manual';
            }
        }

        if ($assetId === false || $assetId < 1) {
            throw new InvalidArgumentException('Please select a valid registered asset.');
        }
        if (!in_array($problemSource, ['common', 'manual'], true)) {
            throw new InvalidArgumentException('Please select a problem type or choose Other.');
        }
        if ($problemSource === 'common') {
            if ($commonProblemId === false || $commonProblemId < 1) {
                throw new InvalidArgumentException('Please select a valid common problem category.');
            }
            if ($manualDescription !== '') {
                throw new InvalidArgumentException('Choose either a common problem or Other, not both.');
            }
        } else {
            if ($manualDescription === '') {
                $manualDescription = 'Other';
            }
            if (strlen($manualDescription) > 10000) {
                throw new InvalidArgumentException('The Other problem description cannot exceed 10,000 characters.');
            }
            if ($commonProblemId !== false && $commonProblemId !== null) {
                throw new InvalidArgumentException('Choose either a common problem or Other, not both.');
            }
        }
        if ($problemDetails === '' || strlen($problemDetails) > 10000) {
            throw new InvalidArgumentException('Problem details describing what happened are required (up to 10,000 characters).');
        }
        if (strlen($workerName) > 150) {
            throw new InvalidArgumentException('Reporter name cannot exceed 150 characters.');
        }
        if (strlen($workerEmployeeNo) > 50) {
            throw new InvalidArgumentException('Employee number cannot exceed 50 characters.');
        }
        if (strlen($contactNumber) > 50) {
            throw new InvalidArgumentException('Contact number cannot exceed 50 characters.');
        }
        if ($isAdmin) {
            $asset = $this->assetRepository->findAssetById((int) $assetId, null);
            if ($asset === null) {
                throw new InvalidArgumentException('Please select a valid registered asset.');
            }
        } else {
            if ($this->assetRepository->findAssetById((int) $assetId, $orgUnitId) === null) {
                throw new InvalidArgumentException('The selected asset was not found in your organizational unit.');
            }
        }
        if ($problemSource === 'common' && !$this->ticketRepository->isCommonProblemActive((int) $commonProblemId)) {
            throw new InvalidArgumentException('The selected problem category is not active.');
        }

        return [
            'asset_id' => (int) $assetId,
            'common_problem_id' => $problemSource === 'common' ? (int) $commonProblemId : null,
            'manual_problem_description' => $problemSource === 'manual' ? $manualDescription : null,
            'problem_details' => $problemDetails,
            'affected_worker_name' => $workerName !== '' ? $workerName : null,
            'affected_worker_employee_no' => $workerEmployeeNo !== '' ? $workerEmployeeNo : null,
            'contact_number' => $contactNumber !== '' ? $contactNumber : null,
        ];
    }
    /**
     * Accept or reject a pending subject ticket within the AO/BO's department.
     *
     * @return array{status: string, message: string}
     */
    public function reviewDepartmentTicket(
        int $reviewerId,
        int $orgUnitId,
        int $ticketId,
        string $action,
        string $reason = '',
        string $reviewerName = 'AO/BO'
    ): array {
        if (!in_array($action, ['accept', 'reject'], true)) {
            throw new InvalidArgumentException('Action must be either accept or reject.');
        }
        $reason = trim($reason);
        if ($action === 'reject' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 2000)) {
            throw new InvalidArgumentException('A rejection reason of at least 5 characters is required (up to 2,000 characters).');
        }
        try {
            $this->db->beginTransaction();
            $ticket = $this->ticketRepository->getTicketForDepartmentReview($ticketId, $orgUnitId);
            if ($ticket === null) {
                throw new RuntimeException('Pending subject ticket not found in your department.');
            }
            $reviewStatus = $action === 'accept' ? 'accepted' : 'rejected';
            $reviewReason = $action === 'reject' ? $reason : null;
            $this->ticketRepository->updateDepartmentReview(
                $ticketId,
                $reviewerId,
                $reviewStatus,
                $reviewReason
            );
            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $reviewerId,
                $action === 'accept' ? 'department_ticket_accepted' : 'department_ticket_rejected',
                'submitted',
                'submitted',
                $action === 'accept'
                    ? 'AO/BO accepted the subject ticket and forwarded it to administrators.'
                    : "{$reviewerName} (AO/BO) rejected the subject ticket.",
                $reviewReason
            );
            if ($action === 'accept') {
                $this->ticketRepository->notifyAllAdmins(
                    $ticketId,
                    'Department-approved support ticket ' . $ticket['ticket_number'] . ' is ready for administrator review.'
                );
            } else {
                $this->ticketRepository->notifyUsers(
                    $ticketId,
                    [(int) $ticket['submitted_by']],
                    "Ticket {$ticket['ticket_number']} was rejected by {$reviewerName} (AO/BO). Reason: {$reviewReason}"
                );
            }
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => $action === 'accept'
                    ? 'Ticket accepted and forwarded to administrators.'
                    : 'Ticket rejected and the subject was notified.',
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Review resolution for a resolved ticket: accept or reopen.
     *
     * @param int $userId Submitter User ID
     * @param int $orgUnitId Submitter Org Unit ID
     * @param int $ticketId Ticket ID
     * @param string $action 'accept' or 'reopen'
     * @param string $reason Mandatory reason if reopening
     * @return array{status: string, message: string}
     */
    public function reviewResolution(
        int $userId,
        int $orgUnitId,
        int $ticketId,
        string $action,
        string $reason = '',
        string $reviewerName = 'Officer'
    ): array {
        if (!in_array($action, ['accept', 'reopen'], true)) {
            throw new InvalidArgumentException('Action must be either accept or reopen.');
        }
        $reason = trim($reason);
        if ($action === 'reopen' && ($reason === '' || strlen($reason) > 2000)) {
            throw new InvalidArgumentException('A reason explaining why the issue persists is required (up to 2,000 characters).');
        }
        try {
            $this->db->beginTransaction();
            $ticket = $this->ticketRepository->getTicketByIdAndSubmitter($ticketId, $userId, true, $orgUnitId);
            if ($ticket === null) {
                $this->db->rollBack();
                throw new RuntimeException('Ticket not found or you do not have permission to review it.');
            }
            if ($action === 'accept' && $ticket['status'] !== 'resolved') {
                $this->db->rollBack();
                throw new RuntimeException('Only resolved tickets awaiting acceptance can be accepted.');
            }
            if ($action === 'reopen' && !in_array($ticket['status'], ['resolved', 'closed'], true)) {
                $this->db->rollBack();
                throw new RuntimeException('Only resolved or closed tickets can be reopened.');
            }
            $technicianId = $this->ticketRepository->getTechnicianForTicket($ticketId);
            if ($action === 'accept') {
                // Must have verified condition from technician
                $condition = $this->ticketRepository->getLatestVerifiedCondition($ticketId, (int) $ticket['asset_id']);
                if ($condition === null) {
                    $this->db->rollBack();
                    throw new RuntimeException('The technician must record a verified asset condition before the resolution can be accepted.');
                }
                // Update asset condition and condition history
                $this->ticketRepository->updateAssetCondition((int) $ticket['asset_id'], $condition['condition_value']);
                $this->ticketRepository->addConditionHistory(
                    (int) $ticket['asset_id'],
                    $userId,
                    $ticketId,
                    $condition['condition_value'],
                    'Officer acceptance of technician verification',
                    'Accepted technician-verified condition. ' . trim((string) ($condition['observations'] ?? ''))
                );
                // Close ticket
                $this->ticketRepository->closeResolvedTicket($ticketId);
                // Add audit event
                $this->ticketRepository->addTicketEvent(
                    $ticketId,
                    $userId,
                    'resolution_accepted',
                    'resolved',
                    'closed',
                    'Officer confirmed repair resolution and closed the ticket.'
                );
                // Notify users
                $notifyList = [(int) $ticket['submitted_by']];
                if ($technicianId !== null) {
                    $notifyList[] = $technicianId;
                }
                $this->ticketRepository->notifyUsers(
                    $ticketId,
                    $notifyList,
                    'The resolution for ticket ' . $ticket['ticket_number'] . ' was accepted and the ticket was closed.'
                );
                $this->db->commit();
                return [
                    'status' => 'success',
                    'message' => 'Resolution confirmed and ticket closed.',
                ];
            }
            // Reopen branch
            $fromStatus = (string) $ticket['status'];
            $this->ticketRepository->reopenResolvedTicket($ticketId);
            // Record reopening event with reason
            $reopenDetails = $fromStatus === 'closed'
                ? 'Officer reopened the ticket because the issue returned.'
                : 'Officer requested additional repair after reviewing resolution.';
            $this->ticketRepository->addTicketEvent(
                $ticketId,
                $userId,
                'ticket_reopened',
                $fromStatus,
                'reopened',
                $reopenDetails,
                $reason
            );
            // Notify technician & admin
            if ($technicianId !== null) {
                $this->ticketRepository->notifyUsers(
                    $ticketId,
                    [$technicianId],
                    'Ticket ' . $ticket['ticket_number'] . ' was reopened. Check the officer reason in ticket events.'
                );
            }
            $this->ticketRepository->notifyAdmins(
                $ticketId,
                $orgUnitId,
                'Ticket ' . $ticket['ticket_number'] . ' was reopened and requires review.'
            );
            $this->db->commit();
            return [
                'status' => 'success',
                'message' => 'Ticket reopened. The reason was recorded in ticket events.',
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    /**
     * Locate and prepare a ticket attachment for secure download.
     *
     * @param int $userId Requesting user ID
     * @param int $attachmentId Attachment ID
     * @return array{file_path: string, file_name: string, mime_type: string, file_size: int}
     */
    public function getAttachmentDownload(
        int $attachmentId,
        int $userId,
        int $orgUnitId,
        string $roleName
    ): array {
        $attachment = $this->ticketRepository->getAttachmentForUser(
            $attachmentId,
            $userId,
            $orgUnitId,
            $roleName
        );
        if ($attachment === null) {
            throw new InvalidArgumentException('Attachment not found or access denied.');
        }
        $storageName = basename((string) $attachment['storage_path']);
        $candidateDirs = [
            self::getUploadDirectory(),
            dirname(__DIR__, 5) . DIRECTORY_SEPARATOR . 'slr-ict-private-uploads',
            dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'slr-ict-private-uploads',
        ];
        $uploadDirs = [];
        foreach ($candidateDirs as $cDir) {
            $rDir = realpath($cDir);
            if ($rDir !== false && is_dir($rDir) && !in_array($rDir, $uploadDirs, true)) {
                $uploadDirs[] = $rDir;
            }
        }

        $filePath = false;
        foreach ($uploadDirs as $dir) {
            $candidate = realpath($dir . DIRECTORY_SEPARATOR . $storageName);
            if ($candidate !== false && dirname($candidate) === $dir && is_file($candidate)) {
                $filePath = $candidate;
                break;
            }
        }
        if ($filePath === false) {
            throw new RuntimeException('Attachment file not found on disk.');
        }
        $storedMimeType = (string) $attachment['mime_type'];
        $detectedMimeType = (new finfo(FILEINFO_MIME_TYPE))->file($filePath);
        $mimeType = is_string($detectedMimeType) && isset(self::ALLOWED_MIME_TYPES[$detectedMimeType])
            ? $detectedMimeType
            : $storedMimeType;
        return [
            'file_path' => $filePath,
            'file_name' => basename((string) $attachment['file_name']),
            'mime_type' => $mimeType,
            'file_size' => (int) filesize($filePath),
        ];
    }
    /**
     * Process and validate uploaded files from $_FILES.
     *
     * @param array<string, mixed> $files
     * @return array<int, array{temporary_path: string, file_name: string, mime_type: string, storage_name: string}>
     */
    private function processUploads(array $files): array
    {
        if (!isset($files['attachments']) || !is_array($files['attachments'])) {
            return [];
        }
        $att = $files['attachments'];
        $names = (array) ($att['name'] ?? []);
        $tmpNames = (array) ($att['tmp_name'] ?? []);
        $errors = (array) ($att['error'] ?? []);
        $sizes = (array) ($att['size'] ?? []);
        $count = count($names);
        if ($count > 5) {
            throw new InvalidArgumentException('You may upload a maximum of 5 attachments per ticket.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $totalBytes = 0;
        $uploads = [];
        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($err !== UPLOAD_ERR_OK) {
                throw new RuntimeException('One of the attachments could not be uploaded.');
            }
            $tmpPath = (string) ($tmpNames[$i] ?? '');
            $size = (int) ($sizes[$i] ?? 0);
            $origName = trim(basename((string) ($names[$i] ?? '')));
            if ($tmpPath === '' || !is_uploaded_file($tmpPath) || $size < 1 || $size > 5 * 1024 * 1024 || $origName === '') {
                throw new InvalidArgumentException('Each attachment must be a valid file no larger than 5 MB.');
            }
            $mime = $finfo->file($tmpPath);
            if (!is_string($mime) || !isset(self::ALLOWED_MIME_TYPES[$mime])) {
                throw new InvalidArgumentException('Attachments must be JPEG, PNG, GIF, WebP, PDF, TXT, DOC, or DOCX files.');
            }
            $totalBytes += $size;
            if ($totalBytes > 20 * 1024 * 1024) {
                throw new InvalidArgumentException('Total attachment size must not exceed 20 MB.');
            }
            $ext = self::ALLOWED_MIME_TYPES[$mime];
            $storageName = bin2hex(random_bytes(16)) . '.' . $ext;
            $uploads[] = [
                'temporary_path' => $tmpPath,
                'file_name' => substr($origName, -255),
                'mime_type' => $mime,
                'storage_name' => $storageName,
            ];
        }
        return $uploads;
    }
    /**
     * Generate an official unique SLR ticket number.
     * Format: SLR-YYYYMMDD-XXXXXXXX
     */
    private function generateTicketNumber(): string
    {
        return 'SLR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }
    /**
     * Test whether a directory can actually be written to by creating and removing a probe file.
     * Handles NTFS / Windows permission quirks where is_writable() on directories returns false.
     */
    private static function isDirectoryWritable(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }
        $probe = $dir . DIRECTORY_SEPARATOR . 'slr_probe_' . bin2hex(random_bytes(4)) . '.tmp';
        $written = @file_put_contents($probe, '1');
        if ($written !== false) {
            @unlink($probe);
            return true;
        }
        return false;
    }

    /**
     * Get or create the secure private upload directory with resilient fallbacks.
     */
    public static function getUploadDirectory(): string
    {
        $customDir = getenv('SLR_UPLOAD_DIR');
        if ($customDir !== false && trim($customDir) !== '') {
            $dir = trim($customDir);
            if (!is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            if (self::isDirectoryWritable($dir)) {
                return realpath($dir) ?: $dir;
            }
        }

        // 1. Default external directory outside web root
        $externalDir = dirname(__DIR__, 5) . DIRECTORY_SEPARATOR . 'slr-ict-private-uploads';
        if (!is_dir($externalDir)) {
            @mkdir($externalDir, 0700, true);
        }
        if (self::isDirectoryWritable($externalDir)) {
            return realpath($externalDir) ?: $externalDir;
        }

        // 2. Fallback: Internal protected storage directory within project root
        $internalDir = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($internalDir)) {
            @mkdir($internalDir, 0700, true);
        }
        $htaccess = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
        if (self::isDirectoryWritable($internalDir)) {
            return realpath($internalDir) ?: $internalDir;
        }

        // 3. Fallback: System temp directory
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'slr-ict-private-uploads';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0700, true);
        }
        if (self::isDirectoryWritable($tempDir)) {
            return realpath($tempDir) ?: $tempDir;
        }

        throw new RuntimeException('Could not create or access a writable private upload directory.');
    }

    /**
     * Record device dispatch by AO/BO.
     *
     * @param int $ticketId
     * @param int $userId
     * @param array<string, mixed> $data
     * @return int Handover ID
     */
    public function dispatchDevice(int $ticketId, int $userId, array $data): int
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user identifier.');
        }
        return $this->ticketRepository->dispatchDevice($ticketId, $userId, $data);
    }

    /**
     * Record collection verification and either close or reopen the ticket.
     *
     * @param int $ticketId
     * @param int $userId
     * @param array<string, mixed> $data
     * @return bool
     */
    public function confirmCollected(
        int $ticketId,
        int $userId,
        array $data,
        ?string $roleName = null,
        ?int $orgUnitId = null
    ): bool
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user identifier.');
        }

        $isWorking = $data['is_working'] ?? null;
        if (!is_bool($isWorking)) {
            throw new InvalidArgumentException('Select the device operational status.');
        }
        $notes = trim((string) ($data['notes'] ?? ''));
        if (!$isWorking && $notes === '') {
            throw new InvalidArgumentException('Explain the remaining defect before reopening the ticket.');
        }
        if (strlen($notes) > 500) {
            throw new InvalidArgumentException('Verification notes cannot exceed 500 characters.');
        }

        $data['is_working'] = $isWorking;
        $data['notes'] = $notes;
        return $this->ticketRepository->confirmCollected($ticketId, $userId, $data, $roleName, $orgUnitId);
    }

    /**
     * Retrieve complete handover docket data for printable letter/gate pass.
     *
     * @param int $ticketId
     * @param int $userId
     * @return array<string, mixed>
     */
    public function getHandoverDocket(int $ticketId, int $userId): array
    {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        if ($userId <= 0) {
            throw new InvalidArgumentException('Invalid user identifier.');
        }
        return $this->ticketRepository->getHandoverDocket($ticketId, $userId);
    }

    /**
     * Add an operational or inquiry comment to a ticket.
     *
     * @param int $ticketId
     * @param int $userId
     * @param string $role
     * @param int $userOrgUnitId
     * @param string $comment
     * @return array{status: string, message: string, ticket_id: int}
     */
    public function addComment(
        int $ticketId,
        int $userId,
        string $role,
        int $userOrgUnitId,
        string $comment
    ): array {
        if ($ticketId <= 0) {
            throw new InvalidArgumentException('A valid ticket ID is required.');
        }
        $trimmed = trim($comment);
        if (mb_strlen($trimmed) < 3) {
            throw new InvalidArgumentException('Comment must contain at least 3 characters.');
        }
        if (mb_strlen($trimmed) > 2000) {
            throw new InvalidArgumentException('Comment cannot exceed 2000 characters.');
        }

        $stmt = $this->db->prepare("
            SELECT t.ticket_id, t.ticket_number, t.submitted_by, t.status,
                   u.org_unit_id AS submitter_org_unit_id,
                   a.home_org_unit_id AS asset_org_unit_id
            FROM TICKET t
            JOIN APP_USER u ON u.user_id = t.submitted_by
            LEFT JOIN ASSET a ON a.asset_id = t.asset_id
            WHERE t.ticket_id = :ticket_id AND t.deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
        $stmt->execute();
        $ticket = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$ticket) {
            throw new RuntimeException('Ticket not found.');
        }

        $hasAccess = false;
        if (in_array($role, ['ADMIN', 'SUPER_ADMIN'], true)) {
            $hasAccess = true;
        } elseif ($role === 'TECHNICIAN') {
            $techStmt = $this->db->prepare("
                SELECT 1 FROM TICKET_ASSIGNMENT
                WHERE ticket_id = :ticket_id
                  AND technician_id = :tech_id
                  AND assignment_status NOT IN ('cancelled', 'reassigned')
                LIMIT 1
            ");
            $techStmt->bindValue(':ticket_id', $ticketId, \PDO::PARAM_INT);
            $techStmt->bindValue(':tech_id', $userId, \PDO::PARAM_INT);
            $techStmt->execute();
            $hasAccess = (bool) $techStmt->fetchColumn();
        } elseif ($role === 'SYSTEM_USER') {
            $hasAccess = ((int) $userOrgUnitId === (int) $ticket['submitter_org_unit_id'])
                      || ((int) $userOrgUnitId === (int) $ticket['asset_org_unit_id'])
                      || ((int) $userId === (int) $ticket['submitted_by']);
        } elseif ($role === 'SUBJECT') {
            $hasAccess = ((int) $userId === (int) $ticket['submitted_by']);
        }

        if (!$hasAccess) {
            throw new InvalidArgumentException('You do not have permission to comment on this ticket.');
        }

        $currentStatus = (string) $ticket['status'];
        $this->ticketRepository->addTicketEvent(
            $ticketId,
            $userId,
            'comment_added',
            $currentStatus,
            $currentStatus,
            $trimmed,
            null
        );

        return [
            'status' => 'success',
            'message' => 'Comment recorded successfully.',
            'ticket_id' => $ticketId,
        ];
    }
}
