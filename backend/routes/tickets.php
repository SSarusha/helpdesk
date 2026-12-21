<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Tickets Domain Routes
 */

use App\Core\Router;
use App\Domains\Tickets\CommonProblemController;
use App\Domains\Tickets\ReassignmentController;
use App\Domains\Tickets\SubjectController;
use App\Domains\Tickets\TechnicianTicketController;
use App\Domains\Tickets\TicketAdminController;
use App\Domains\Tickets\TicketController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;

return function (Router $router): void {
    // --- Common Problems (Shared Lookup) ---
    $router->get('/api/common-problems', [CommonProblemController::class, 'handleGetCommonProblems'], [
        new AuthMiddleware(),
    ]);

    // --- Officer / Station Staff Ticket Operations ---
    $router->get('/api/tickets', [TicketController::class, 'handleGetTickets'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
    ]);

    $router->post('/api/tickets', [TicketController::class, 'handleCreateTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/comment', [TicketController::class, 'handleAddComment'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'TECHNICIAN', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/update', [TicketController::class, 'handleUpdateTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/delete', [TicketController::class, 'handleDeleteTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/review', [TicketController::class, 'handleReviewResolution'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/department-review', [TicketController::class, 'handleDepartmentReview'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/subject-accounts', [SubjectController::class, 'handleGetAccounts'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
    ]);

    $router->post('/api/subject-accounts', [SubjectController::class, 'handleCreateAccount'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/subject-accounts/update', [SubjectController::class, 'handleUpdateAccount'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/subject-accounts/reset-password', [SubjectController::class, 'handleResetPassword'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/subject-accounts/deactivate', [SubjectController::class, 'handleDeactivateAccount'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/dispatch-device', [TicketController::class, 'handleDispatchDevice'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/confirm-collected', [TicketController::class, 'handleConfirmCollected'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/tickets/reopen', [TicketController::class, 'handleReopenTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('SYSTEM_USER', 'SUBJECT', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/tickets/handover-docket', [TicketController::class, 'handleGetHandoverDocket'], [
        new AuthMiddleware(),
    ]);

    $router->get('/api/attachments', [TicketController::class, 'handleGetAttachment'], [
        new AuthMiddleware(),
    ]);

    // --- Admin / Super Admin Ticket Operations ---
    $router->get('/api/admin/tickets', [TicketAdminController::class, 'handleGetTickets'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/reports/tickets', [TicketAdminController::class, 'handleGetTicketReport'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->get('/api/admin/tickets/detail', [TicketAdminController::class, 'handleGetTicketDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/tickets/assign', [TicketAdminController::class, 'handleAssignTechnician'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/tickets/reject', [TicketAdminController::class, 'handleRejectTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/tickets/severity', [TicketAdminController::class, 'handleUpdateSeverity'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/admin/tickets/comment', [TicketAdminController::class, 'handleCreateTicketComment'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- Reassignment Requests (Admin Review) ---
    $router->get('/api/admin/reassignments', [ReassignmentController::class, 'handleGetReassignments'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
    ]);

    $router->post('/api/admin/reassignments/review', [ReassignmentController::class, 'handleReviewReassignment'], [
        new AuthMiddleware(),
        new RoleMiddleware('ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    // --- Technician Ticket Operations ---
    $router->get('/api/technician/tickets', [TechnicianTicketController::class, 'handleGetTickets'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->get('/api/technician/tickets/detail', [TechnicianTicketController::class, 'handleGetTicketDetail'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->post('/api/technician/tickets/accept', [TechnicianTicketController::class, 'handleAcceptAssignment'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/acknowledge', [TechnicianTicketController::class, 'handleAcknowledge'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/start-work', [TechnicianTicketController::class, 'handleStartWork'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/remote-session/start', [TechnicianTicketController::class, 'handleStartRemoteSession'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/remote-session/end', [TechnicianTicketController::class, 'handleEndRemoteSession'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/technician/tickets/remote-sessions', [TechnicianTicketController::class, 'handleGetRemoteSessions'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN', 'ADMIN', 'SUPER_ADMIN', 'SYSTEM_USER', 'SUBJECT'),
    ]);

    $router->post('/api/technician/tickets/reassign', [TechnicianTicketController::class, 'handleRequestReassignment'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/handover', [TechnicianTicketController::class, 'handleRecordHandover'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/dependency', [TechnicianTicketController::class, 'handleRecordDependency'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/resolve', [TechnicianTicketController::class, 'handleResolveTicket'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/inspection-start', [TechnicianTicketController::class, 'handleStartInspection'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/inspection-end', [TechnicianTicketController::class, 'handleEndInspection'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/request-handover', [TechnicianTicketController::class, 'handleRequestHandover'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/confirm-device-received', [TechnicianTicketController::class, 'handleConfirmDeviceReceived'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/mark-ready-to-collect', [TechnicianTicketController::class, 'handleMarkReadyToCollect'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/inspections/create', [TechnicianTicketController::class, 'handleCreateInspection'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
        new CsrfMiddleware(),
    ]);

    $router->post('/api/technician/tickets/inspections/comment', [TechnicianTicketController::class, 'handleAddInspectionComment'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN', 'ADMIN', 'SUPER_ADMIN'),
        new CsrfMiddleware(),
    ]);

    $router->get('/api/technician/tickets/inspections', [TechnicianTicketController::class, 'handleGetInspections'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN', 'ADMIN', 'SUPER_ADMIN', 'SYSTEM_USER', 'SUBJECT'),
    ]);

    $router->get('/api/technician/overview', [TechnicianTicketController::class, 'handleGetOverview'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->get('/api/technician/reassignments', [TechnicianTicketController::class, 'handleGetReassignments'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);

    $router->get('/api/technician/peers', [TechnicianTicketController::class, 'handleGetPeers'], [
        new AuthMiddleware(),
        new RoleMiddleware('TECHNICIAN'),
    ]);
};
