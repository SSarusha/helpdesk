/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Administrative Workspace Page Controller
 */

'use strict';

document.addEventListener('DOMContentLoaded', async () => {
    // -------------------------------------------------------------------------
    // 1. Session Verification & Role Authorization Guard
    // -------------------------------------------------------------------------
    let currentUser = null;
    const superAdminWorkspace = new URLSearchParams(window.location.search).get('workspace') === 'super-admin';
    try {
        const session = await window.api.get('session');
        if (!session || !session.user || (session.status !== 'success' && !session.authenticated)) {
            window.location.assign('login.html');
            return;
        }

        if (session.csrf_token && window.api.setCsrfToken) {
            window.api.setCsrfToken(session.csrf_token);
        }

        const role = session.user.role_name;
        if (role === 'SUPER_ADMIN' && !superAdminWorkspace) {
            window.location.replace('admin-dashboard.html?workspace=super-admin');
            return;
        }
        if ((superAdminWorkspace && role !== 'SUPER_ADMIN') || (role !== 'ADMIN' && role !== 'SUPER_ADMIN')) {
            window.location.assign('login.html');
            return;
        }

        currentUser = session.user;
        window.auth.protectBackNavigation();
    } catch (e) {
        window.location.assign('login.html');
        return;
    }

    // Populate Topbar Profile
    const userNameEl = document.querySelector('#admin-user-name');
    const userUnitEl = document.querySelector('#admin-org-unit');
    if (userNameEl) userNameEl.textContent = currentUser.full_name || currentUser.username;
    if (userUnitEl) userUnitEl.textContent = currentUser.unit_name || 'HQ ICT Support Division';
    window.layout.bindUserMeta(currentUser);
    window.layout.bindProfile(currentUser);
    if (superAdminWorkspace) {
        document.title = 'Super Administrator Workspace | SLR IT Support Help Desk System';
        const brandLink = document.querySelector('.rail-brand');
        const sidebarHeading = document.querySelector('.sidebar-heading');
        const createUserTitle = document.querySelector('#create-user-title');
        const createUserDescription = document.querySelector('#create-user-description');
        const usersDescription = document.querySelector('#users-section .header-desc');
        const adminRoleFilterOption = document.querySelector('#admin-user-role-filter option[value="ADMIN"]');
        if (brandLink) brandLink.href = 'admin-dashboard.html?workspace=super-admin';
        if (sidebarHeading) sidebarHeading.textContent = 'Super Administration';
        if (createUserTitle) createUserTitle.textContent = 'Create Administrator or Operational Account';
        if (usersDescription) {
            usersDescription.textContent = 'View administrator accounts and manage operating officers, department subject staff, and field technicians.';
        }
        if (adminRoleFilterOption) {
            adminRoleFilterOption.hidden = false;
            adminRoleFilterOption.disabled = false;
        }
        const allUsersOption = document.querySelector('#admin-user-role-filter option[value="all"]');
        if (allUsersOption) allUsersOption.textContent = 'All Accounts';
        if (createUserDescription) {
            createUserDescription.textContent = 'Register a system administrator, Operating Officer (AO/BO), Field Technician, or Subject Officer.';
        }
    }

    // -------------------------------------------------------------------------
    // 2. Global State & DOM Element References
    // -------------------------------------------------------------------------
    let currentTickets = [];
    let currentTechnicians = [];
    let currentAssets = [];
    let currentReassignments = [];
    let currentPersonnel = [];
    let cachedOrgUnits = [];
    let activeActionTicketId = null;

    const globalMessage = document.querySelector('#admin-global-message');
    const navPendingBadge = document.querySelector('#nav-pending-badge');
    const navReassignBadge = document.querySelector('#nav-reassign-badge');
    const navAssetsBadge = document.querySelector('#nav-assets-badge');
    const adminPermTransferBadge = document.querySelector('#admin-perm-transfer-badge');
    const adminTempTransferBadge = document.querySelector('#admin-temp-transfer-badge');

    function setPillBadge(el, count) {
        if (!el) return;
        const n = Number(count) || 0;
        el.textContent = String(n);
        el.style.display = n > 0 ? 'inline-flex' : 'none';
    }

    async function loadAdminTransferBadges() {
        try {
            const [permRes, tempRes] = await Promise.all([
                window.api.get('assets/transfers/list', { transfer_type: 'permanent' }),
                window.api.get('assets/transfers/list', { transfer_type: 'temporary' }),
            ]);
            const permPending = (permRes.transfers || []).filter((t) => t.status === 'pending_approval').length;
            const tempPending = (tempRes.transfers || []).filter((t) => t.status === 'pending_approval').length;
            setPillBadge(adminPermTransferBadge, permPending);
            setPillBadge(adminTempTransferBadge, tempPending);
            setPillBadge(navAssetsBadge, permPending + tempPending);
        } catch (ignored) {
        }
    }

    // Overview Metric Card Elements
    const statPendingTriage = document.querySelector('#stat-pending-triage');
    const statActiveRepairs = document.querySelector('#stat-active-repairs');
    const statResolvedReview = document.querySelector('#stat-resolved-review');
    const statClosedTickets = document.querySelector('#stat-closed-tickets');
    const statTotalAssets = document.querySelector('#stat-total-assets');
    const statActiveTechs = document.querySelector('#stat-active-techs');
    const adminInTransitPill = document.querySelector('#admin-in-transit-pill');
    const adminInTransitCount = document.querySelector('#admin-in-transit-count');

    // Overview Specific Elements
    const overviewUrgentTbody = document.querySelector('#overview-urgent-tickets-tbody');
    const overviewTechsSnapshot = document.querySelector('#overview-techs-snapshot-list');
    const overviewRefreshTriageBtn = document.querySelector('#overview-refresh-triage-btn');
    const overviewRefreshTechsBtn = document.querySelector('#overview-refresh-techs-btn');
    const overviewGotoTriageBtn = document.querySelector('#overview-goto-triage-btn');
    const overviewGotoTechsBtn = document.querySelector('#overview-goto-techs-btn');

    // Full Triage Elements
    const ticketsTbody = document.querySelector('#admin-tickets-tbody');
    const statusFilter = document.querySelector('#admin-status-filter');
    const severityFilter = document.querySelector('#admin-severity-filter');
    const ticketDeptFilter = document.querySelector('#admin-dept-filter');
    const ticketBranchFilter = document.querySelector('#admin-branch-filter');
    const sortBySelect = document.querySelector('#admin-sort-by');
    const ticketSearch = document.querySelector('#admin-ticket-search');
    const searchTicketsBtn = document.querySelector('#search-tickets-btn');
    const refreshTicketsBtn = document.querySelector('#refresh-tickets-btn');
    const resetTicketsFiltersBtn = document.querySelector('#reset-tickets-filters-btn');
    const ticketsViewTableBtn = document.querySelector('#tickets-view-table-btn');
    const ticketsViewCardsBtn = document.querySelector('#tickets-view-cards-btn');
    const ticketsPagePrev = document.querySelector('#tickets-page-prev');
    const ticketsPageNext = document.querySelector('#tickets-page-next');
    const ticketsPageSummary = document.querySelector('#tickets-page-summary');
    const pageSize = 25;
    let ticketPage = 0;
    let ticketTotal = 0;

    let ticketsViewMode = 'table';
    try {
        const savedTicketMode = localStorage.getItem('slr_admin_tickets_view_mode_v2');
        if (savedTicketMode === 'cards' || savedTicketMode === 'table') {
            ticketsViewMode = savedTicketMode;
        }
    } catch (e) { }

    // Reassignment Requests Elements
    const reassignmentsTbody = document.querySelector('#admin-reassignments-tbody');
    const refreshReassignmentsBtn = document.querySelector('#refresh-reassignments-btn');
    const reassignStatusTabs = document.querySelectorAll('.reassign-status-tabs .btn-filter-tab');
    const reassignStatusSelect = document.querySelector('#admin-reassign-status-select');
    const reassignViewTableBtn = document.querySelector('#reassign-view-table-btn');
    const reassignViewCardsBtn = document.querySelector('#reassign-view-cards-btn');

    let reassignViewMode = 'table';
    try {
        if (localStorage.getItem('slr_admin_reassign_view_mode') === 'cards' || localStorage.getItem('slr_admin_reassign_view_mode_v2') === 'cards') {
            localStorage.removeItem('slr_admin_reassign_view_mode');
            localStorage.removeItem('slr_admin_reassign_view_mode_v2');
        }
        const savedReassignMode = localStorage.getItem('slr_admin_reassign_view_mode_v3');
        if (savedReassignMode === 'cards' || savedReassignMode === 'table') {
            reassignViewMode = savedReassignMode;
        }
    } catch (e) { }

    syncTicketViewToggleUI();
    syncReassignViewToggleUI();
    const reassignPendingCount = document.querySelector('#reassign-pending-count');
    const reassignApprovedCount = document.querySelector('#reassign-approved-count');
    const reassignRejectedCount = document.querySelector('#reassign-rejected-count');
    const reassignAllCount = document.querySelector('#reassign-all-count');
    const reviewReassignDialog = document.querySelector('#review-reassignment-dialog');
    const reviewReassignForm = document.querySelector('#review-reassignment-form');
    const reassignRequestId = document.querySelector('#reassign-request-id');
    const reassignTicketInfo = document.querySelector('#reassign-ticket-info');
    const reassignDecision = document.querySelector('#reassign-decision');
    const reassignReplacementGroup = document.querySelector('#reassign-replacement-group');
    const reassignReplacementTech = document.querySelector('#reassign-replacement-tech');
    const reassignNotes = document.querySelector('#reassign-notes');
    const reassignModalMsg = document.querySelector('#reassign-modal-message');
    const cancelReviewReassignBtn = document.querySelector('#cancel-review-reassignment-btn');
    let activeReassignFilter = 'pending';

    // Technician Roster Elements
    const techsTbody = document.querySelector('#admin-technicians-tbody');
    const refreshTechsBtn = document.querySelector('#refresh-technicians-btn');
    const techSearchInput = document.querySelector('#admin-tech-search');
    const techUnitFilter = document.querySelector('#admin-tech-unit-filter');
    const techLoadFilter = document.querySelector('#admin-tech-load-filter');
    const techKpiTotal = document.querySelector('#tech-kpi-total');
    const techKpiAvailable = document.querySelector('#tech-kpi-available');
    const techKpiModerate = document.querySelector('#tech-kpi-moderate');
    const techKpiHeavy = document.querySelector('#tech-kpi-heavy');

    // Inspect Technician Modal Elements
    const inspectTechDialog = document.querySelector('#inspect-technician-dialog');
    const modalTechName = document.querySelector('#modal-tech-name');
    const modalTechStatusBadge = document.querySelector('#modal-tech-status-badge');
    const modalTechLoadBadge = document.querySelector('#modal-tech-load-badge');
    const modalTechFacility = document.querySelector('#modal-tech-facility');
    const modalTechBody = document.querySelector('#modal-tech-body');
    const closeInspectTechBtn = document.querySelector('#close-inspect-tech-btn');
    const xCloseInspectTechBtn = document.querySelector('#x-close-inspect-tech-btn');

    // Technician Work & Activity Report Elements
    const tabTechRoster = document.querySelector('#tab-tech-roster');
    const tabTechReports = document.querySelector('#tab-tech-reports');
    const techSubviewRoster = document.querySelector('#tech-subview-roster');
    const techSubviewReports = document.querySelector('#tech-subview-reports');
    const reportPresetBtns = document.querySelectorAll('.btn-report-preset');
    const reportStartDateInput = document.querySelector('#report-start-date');
    const reportEndDateInput = document.querySelector('#report-end-date');
    const reportTechSelect = document.querySelector('#report-tech-select');
    const generateWorkReportBtn = document.querySelector('#generate-work-report-btn');
    const printTechReportBtn = document.querySelector('#print-tech-report-btn');
    const reportKpiTechs = document.querySelector('#report-kpi-techs');
    const reportKpiAssigned = document.querySelector('#report-kpi-assigned');
    const reportKpiResolved = document.querySelector('#report-kpi-resolved');
    const reportKpiVisits = document.querySelector('#report-kpi-visits');
    const reportSummaryTbody = document.querySelector('#report-summary-tbody');
    const inspectActivityDialog = document.querySelector('#inspect-activity-dialog');
    const activityModalTechName = document.querySelector('#activity-modal-tech-name');
    const activityModalBadge = document.querySelector('#activity-modal-badge');
    const activityModalSubtitle = document.querySelector('#activity-modal-subtitle');
    const activityModalBody = document.querySelector('#activity-modal-body');
    const closeInspectActivityBtn = document.querySelector('#close-inspect-activity-btn');
    const xCloseInspectActivityBtn = document.querySelector('#x-close-inspect-activity-btn');
    let currentWorkReportData = null;

    // Asset Registry Elements
    const assetsTbody = document.querySelector('#admin-assets-tbody');
    const assetRegistryPanel = document.querySelector('#admin-asset-registry-panel');
    const assetTransfersPanel = document.querySelector('#admin-asset-transfers-panel');
    const assetTransfersTbody = document.querySelector('#admin-asset-transfers-tbody');
    const assetTransfersTitle = document.querySelector('#admin-asset-transfers-title');
    const assetTransfersMessage = document.querySelector('#admin-asset-transfers-message');
    const assetSearch = document.querySelector('#admin-asset-search');
    const assetDeptFilter = document.querySelector('#admin-asset-dept-filter');
    const assetBranchFilter = document.querySelector('#admin-asset-branch-filter');
    const assetConditionFilter = document.querySelector('#admin-asset-condition-filter');
    const assetLifecycleFilter = document.querySelector('#admin-asset-lifecycle-filter');
    const searchAssetsBtn = document.querySelector('#search-assets-btn');
    const refreshAssetsBtn = document.querySelector('#refresh-assets-btn');
    const assetsPagePrev = document.querySelector('#assets-page-prev');
    const assetsPageNext = document.querySelector('#assets-page-next');
    const assetsPageSummary = document.querySelector('#assets-page-summary');
    let assetPage = 0;
    let assetTotal = 0;

    // Asset Fleet Health KPI Elements
    const assetKpiTotal = document.querySelector('#asset-kpi-total');
    const assetKpiInService = document.querySelector('#asset-kpi-in-service');
    const assetKpiUnderRepair = document.querySelector('#asset-kpi-under-repair');
    const assetKpiFaulty = document.querySelector('#asset-kpi-faulty');
    const openCreateAssetBtn = document.querySelector('#open-create-asset-btn');

    // Create Asset Modal Elements
    const createAssetDialog = document.querySelector('#create-asset-dialog');
    const createAssetForm = document.querySelector('#create-asset-form');
    const createAssetSerial = document.querySelector('#create-asset-serial');
    const createAssetType = document.querySelector('#create-asset-type');
    const createAssetPhoto = document.querySelector('#create-asset-photo');
    const createAssetMake = document.querySelector('#create-asset-make');
    const createAssetModel = document.querySelector('#create-asset-model');
    const createAssetHomeOrg = document.querySelector('#create-asset-home-org');
    const createAssetCurrentOrg = document.querySelector('#create-asset-current-org');
    const createAssetLifecycle = document.querySelector('#create-asset-lifecycle');
    const createAssetWorkingToggle = document.querySelector('#create-asset-working-toggle');
    const createAssetAcquisitionCondition = document.querySelector('#create-asset-acquisition-condition');
    const createAssetPurchasingDate = document.querySelector('#create-asset-purchasing-date');
    const createAssetPurchasingReq = document.querySelector('#create-asset-purchasing-req');
    const createAssetWarrantyPeriodValue = document.querySelector('#create-asset-warranty-period-value');
    const createAssetWarrantyPeriodUnit = document.querySelector('#create-asset-warranty-period-unit');
    const createAssetWarrantyReq = document.querySelector('#create-asset-warranty-req');
    const createAssetBranchReceivedDate = document.querySelector('#create-asset-branch-received-date');
    const createAssetWarrantyExpiryDisplay = document.querySelector('#create-asset-warranty-expiry-display');
    const createAssetAcquisitionRemark = document.querySelector('#create-asset-acquisition-remark');
    const createAssetRam = document.querySelector('#create-asset-ram');
    const createAssetRamDdr = document.querySelector('#create-asset-ram-ddr');
    const createAssetProcessor = document.querySelector('#create-asset-processor');
    const createAssetProcessorGen = document.querySelector('#create-asset-processor-gen');
    const createAssetStorageList = document.querySelector('#create-asset-storage-list');
    const createAssetDeskGroup = document.querySelector('#create-asset-desk-group');
    const createAssetDeskGroupNew = document.querySelector('#create-asset-desk-group-new');
    const adminGroupAssetsBtn = document.querySelector('#admin-group-assets-btn');
    const adminUngroupAssetsBtn = document.querySelector('#admin-ungroup-assets-btn');
    const adminAssetsSelectAll = document.querySelector('#admin-assets-select-all');
    const adminAssetSelectionBar = document.querySelector('#admin-asset-selection-bar');
    const adminAssetSelectionCount = document.querySelector('#admin-asset-selection-count');
    const adminAssetSelectionLabel = document.querySelector('#admin-asset-selection-label');
    const adminClearAssetSelectionBtn = document.querySelector('#admin-clear-asset-selection-btn');
    const adminManageDeskGroupsBtn = document.querySelector('#admin-manage-desk-groups-btn');
    const createPrinterColorMode = document.querySelector('#create-printer-color-mode');
    const createPrinterDuplex = document.querySelector('#create-printer-duplex');
    const createComputerSpecs = document.querySelector('#create-computer-specs');
    const createPrinterSpecs = document.querySelector('#create-printer-specs');
    const createAssetMsg = document.querySelector('#create-asset-message');
    const cancelCreateAssetBtn = document.querySelector('#cancel-create-asset-btn');
    let editingAssetId = null;
    let editingAssetCondition = null;
    const createAssetTitle = document.querySelector('#create-asset-title');
    const submitCreateAssetBtn = document.querySelector('#submit-create-asset-btn');

    // Asset Lifecycle Modal Elements
    const manageAssetDialog = document.querySelector('#manage-asset-dialog');
    const manageAssetForm = document.querySelector('#manage-asset-form');
    const manageAssetId = document.querySelector('#manage-asset-id');
    const manageAssetSerial = document.querySelector('#manage-asset-serial');
    const manageAssetLifecycle = document.querySelector('#manage-asset-lifecycle');
    const manageAssetCondition = document.querySelector('#manage-asset-condition');
    const manageAssetLocation = document.querySelector('#manage-asset-location');
    const manageAssetObservations = document.querySelector('#manage-asset-observations');
    const manageAssetMsg = document.querySelector('#manage-asset-message');
    const cancelManageAssetBtn = document.querySelector('#cancel-manage-asset-btn');

    // Asset Details & Audit History Inspect Modal Elements
    const inspectAssetDialog = document.querySelector('#inspect-asset-dialog');
    const modalAssetSerial = document.querySelector('#modal-asset-serial');
    const modalAssetConditionBadge = document.querySelector('#modal-asset-condition-badge');
    const modalAssetLifecycleBadge = document.querySelector('#modal-asset-lifecycle-badge');
    const modalAssetTypeModel = document.querySelector('#modal-asset-type-model');
    const modalAssetBody = document.querySelector('#modal-asset-body');
    const editInspectAssetBtn = document.querySelector('#edit-inspect-asset-btn');
    const manageInspectAssetBtn = document.querySelector('#manage-inspect-asset-btn');
    const deleteInspectAssetBtn = document.querySelector('#delete-inspect-asset-btn');
    const transferInspectAssetBtn = document.querySelector('#transfer-inspect-asset-btn');
    const returnInspectAssetBtn = document.querySelector('#return-inspect-asset-btn');
    const closeInspectAssetBtn = document.querySelector('#close-inspect-asset-btn');
    const xCloseInspectAssetBtn = document.querySelector('#x-close-inspect-asset-btn');
    let inspectedAsset = null;
    let inspectedTransfer = null;

    let cachedAssetTypes = [];

    // Maintenance Elements
    const maintenanceTbody = document.querySelector('#admin-maintenance-tbody');
    const openScheduleVisitBtn = document.querySelector('#open-schedule-visit-btn');
    const scheduleDialog = document.querySelector('#schedule-visit-dialog');
    const scheduleForm = document.querySelector('#schedule-visit-form');
    const visitOrgUnitSelect = document.querySelector('#visit-org-unit-select');
    const visitDateInput = document.querySelector('#visit-date-input');
    if (visitDateInput) visitDateInput.min = new Date().toLocaleDateString('en-CA');
    const visitNotesInput = document.querySelector('#visit-notes-input');
    const visitAttendeesCheckboxes = document.querySelector('#visit-attendees-checkboxes');
    const scheduleModalMsg = document.querySelector('#schedule-modal-message');
    const cancelScheduleBtn = document.querySelector('#cancel-schedule-btn');

    // Maintenance KPI & Filter elements
    const maintKpiTotal = document.querySelector('#maint-kpi-total');
    const maintKpiScheduled = document.querySelector('#maint-kpi-scheduled');
    const maintKpiProgress = document.querySelector('#maint-kpi-progress');
    const maintKpiCompleted = document.querySelector('#maint-kpi-completed');
    const maintKpiJobs = document.querySelector('#maint-kpi-jobs');
    const maintSearchInput = document.querySelector('#admin-maintenance-search');
    const maintenancePagePrev = document.querySelector('#maintenance-page-prev');
    const maintenancePageNext = document.querySelector('#maintenance-page-next');
    const maintenancePageSummary = document.querySelector('#maintenance-page-summary');
    let maintenancePage = 0;
    let maintenanceTotal = 0;
    const searchMaintBtn = document.querySelector('#search-maintenance-btn');
    const maintStatusFilter = document.querySelector('#admin-maintenance-status-filter');
    const maintFacilityFilter = document.querySelector('#admin-maintenance-facility-filter');
    const resetMaintFiltersBtn = document.querySelector('#reset-maintenance-filters-btn');

    // Maintenance Inspect Dossier Modal Elements
    const inspectVisitDialog = document.querySelector('#inspect-maintenance-dialog');
    const modalVisitRef = document.querySelector('#modal-visit-ref');
    const modalVisitStatusBadge = document.querySelector('#modal-visit-status-badge');
    const modalVisitSubtitle = document.querySelector('#modal-visit-subtitle');
    const modalVisitBody = document.querySelector('#modal-visit-body');
    const closeInspectVisitBtn = document.querySelector('#close-inspect-visit-btn');
    const xCloseInspectVisitBtn = document.querySelector('#x-close-inspect-visit-btn');
    const printVisitReportBtn = document.querySelector('#print-visit-report-btn');
    const openCancelVisitBtn = document.querySelector('#open-cancel-visit-btn');

    // Cancel Visit Dialog Elements
    const cancelVisitDialog = document.querySelector('#cancel-visit-dialog');
    const cancelVisitForm = document.querySelector('#cancel-visit-form');
    const cancelVisitReasonInput = document.querySelector('#cancel-visit-reason-input');
    const cancelVisitModalMsg = document.querySelector('#cancel-visit-modal-message');
    const abortCancelVisitBtn = document.querySelector('#abort-cancel-visit-btn');
    const confirmCancelVisitBtn = document.querySelector('#confirm-cancel-visit-btn');
    const printableMaintenanceReport = document.querySelector('#printable-maintenance-report');

    // Edit Visit Dialog Elements
    const openEditVisitBtn = document.querySelector('#open-edit-visit-btn');
    const openDeleteVisitBtn = document.querySelector('#open-delete-visit-btn');
    const editVisitDialog = document.querySelector('#edit-visit-dialog');
    const editVisitForm = document.querySelector('#edit-visit-form');
    const editVisitOrgUnitSelect = document.querySelector('#edit-visit-org-unit-select');
    const editVisitDateInput = document.querySelector('#edit-visit-date-input');
    const editVisitStatusSelect = document.querySelector('#edit-visit-status-select');
    const editVisitAttendeesCheckboxes = document.querySelector('#edit-visit-attendees-checkboxes');
    const editVisitNotesInput = document.querySelector('#edit-visit-notes-input');
    const editVisitModalMsg = document.querySelector('#edit-visit-modal-message');
    const cancelEditVisitBtn = document.querySelector('#cancel-edit-visit-btn');

    // Add Service Job Dialog Elements
    const addJobDialog = document.querySelector('#add-service-job-dialog');
    const addJobForm = document.querySelector('#add-service-job-form');
    const jobAssetSearch = document.querySelector('#job-asset-search');
    const jobAssetIdInput = document.querySelector('#job-asset-id');
    const jobAssetResults = document.querySelector('#job-asset-results');
    const jobSelectedAsset = document.querySelector('#job-selected-asset');
    const jobAddDeviceBtn = document.querySelector('#job-add-device-btn');
    const jobSectionInput = document.querySelector('#job-section-input');
    const jobServiceTypesCheckboxes = document.querySelector('#job-service-types-checkboxes');
    const jobConditionSelect = document.querySelector('#job-condition-select');
    const jobCommentsInput = document.querySelector('#job-comments-input');
    const addJobModalMsg = document.querySelector('#add-job-modal-message');
    const cancelAddJobBtn = document.querySelector('#cancel-add-job-btn');
    const jobAssetSearchState = { timer: 0, requestId: 0, lastResults: [] };
    let returnCreatedAssetToServiceJob = false;

    const adminConfirmDialog = document.querySelector('#admin-confirm-dialog');
    const adminConfirmTitle = document.querySelector('#admin-confirm-title');
    const adminConfirmMessage = document.querySelector('#admin-confirm-message');
    const adminConfirmCancel = document.querySelector('#admin-confirm-cancel');
    const adminConfirmAccept = document.querySelector('#admin-confirm-accept');
    let resolveAdminConfirmation = null;

    // Delete Visit Dialog Elements
    const deleteVisitDialog = document.querySelector('#delete-visit-dialog');
    const deleteVisitRefText = document.querySelector('#delete-visit-ref-text');
    const deleteVisitModalMsg = document.querySelector('#delete-visit-modal-message');
    const abortDeleteVisitBtn = document.querySelector('#abort-delete-visit-btn');
    const confirmDeleteVisitBtn = document.querySelector('#confirm-delete-visit-btn');

    let cachedServiceTypes = [];
    let activeViewingVisitId = null;
    let cachedActiveVisitDetail = null;

    // Personnel Directory Elements (AO/BO & Technicians)
    const userKpiTotal = document.querySelector('#user-kpi-total');
    const userKpiTechs = document.querySelector('#user-kpi-techs');
    const userKpiAobo = document.querySelector('#user-kpi-aobo');
    const userKpiSubject = document.querySelector('#user-kpi-subject');
    const userKpiInactive = document.querySelector('#user-kpi-inactive');
    const usersTbody = document.querySelector('#admin-users-tbody');
    const userRoleFilter = document.querySelector('#admin-user-role-filter');
    const userStatusFilter = document.querySelector('#admin-user-status-filter');
    const userSearchInput = document.querySelector('#admin-user-search');
    const searchUsersBtn = document.querySelector('#search-users-btn');
    const refreshUsersBtn = document.querySelector('#refresh-users-btn');
    const openCreateUserBtn = document.querySelector('#open-create-user-btn');

    // Create User Dialog
    const createUserDialog = document.querySelector('#create-user-dialog');
    const createUserForm = document.querySelector('#create-user-form');
    const userRoleSelect = document.querySelector('#user-role-select');
    const createAdminRoleOption = document.querySelector('#create-admin-role-option');
    const userFullname = document.querySelector('#user-fullname');
    const userUsername = document.querySelector('#user-username');
    const userEmail = document.querySelector('#user-email');
    const userPassword = document.querySelector('#user-password');
    const toggleUserPasswordBtn = document.querySelector('#toggle-user-password-btn');
    const userOrgUnit = document.querySelector('#user-org-unit');
    const createUserMsg = document.querySelector('#create-user-message');
    const cancelCreateUserBtn = document.querySelector('#cancel-create-user-btn');
    const userEmployeeNumber = document.querySelector('#user-employee-number');
    const userDesignation = document.querySelector('#user-designation');
    const userContactNumber = document.querySelector('#user-contact-number');
    const userJoinedDate = document.querySelector('#user-joined-date');
    const userDeptSelect = document.querySelector('#user-dept-select');
    const userBranchSelect = document.querySelector('#user-branch-select');
    if (createAdminRoleOption) {
        createAdminRoleOption.hidden = !superAdminWorkspace;
        createAdminRoleOption.disabled = !superAdminWorkspace;
    }
    // Edit User Dialog
    const editUserDialog = document.querySelector('#edit-user-dialog');
    const editUserForm = document.querySelector('#edit-user-form');
    const editUserId = document.querySelector('#edit-user-id');
    const editUserFullname = document.querySelector('#edit-user-fullname');
    const editUserRole = document.querySelector('#edit-user-role');
    const editUserUsername = document.querySelector('#edit-user-username');
    const editUserEmail = document.querySelector('#edit-user-email');
    const editUserOrgUnit = document.querySelector('#edit-user-org-unit');
    const editUserStatus = document.querySelector('#edit-user-status');
    const editUserMsg = document.querySelector('#edit-user-message');
    const cancelEditUserBtn = document.querySelector('#cancel-edit-user-btn');
    const editUserEmployeeNumber = document.querySelector('#edit-user-employee-number');
    const editUserDesignation = document.querySelector('#edit-user-designation');
    const editUserContactNumber = document.querySelector('#edit-user-contact-number');
    const editUserJoinedDate = document.querySelector('#edit-user-joined-date');
    const editUserRetiredDate = document.querySelector('#edit-user-retired-date');
    const editUserDeptSelect = document.querySelector('#edit-user-dept-select');
    const editUserBranchSelect = document.querySelector('#edit-user-branch-select');
    const resetUserPasswordDialog = document.querySelector('#reset-user-password-dialog');
    const resetUserPasswordForm = document.querySelector('#reset-user-password-form');
    const resetUserPasswordId = document.querySelector('#reset-user-password-id');
    const resetUserPasswordUser = document.querySelector('#reset-user-password-user');
    const resetUserNewPassword = document.querySelector('#reset-user-new-password');
    const resetUserConfirmPassword = document.querySelector('#reset-user-confirm-password');
    const resetUserPasswordMessage = document.querySelector('#reset-user-password-message');
    const resetUserPasswordSubmit = document.querySelector('#submit-reset-user-password');
    const cancelResetUserPassword = document.querySelector('#cancel-reset-user-password');
    // Standard Ticket Modals
    const assignDialog = document.querySelector('#assign-technician-dialog');
    const assignForm = document.querySelector('#assign-technician-form');
    const assignTechSelect = document.querySelector('#assign-tech-select');
    const assignTicketInfo = document.querySelector('#assign-ticket-info');
    const assignNotes = document.querySelector('#assign-notes');
    const assignModalMsg = document.querySelector('#assign-modal-message');
    const cancelAssignBtn = document.querySelector('#cancel-assign-btn');

    const rejectDialog = document.querySelector('#reject-ticket-dialog');
    const rejectForm = document.querySelector('#reject-ticket-form');
    const rejectTicketInfo = document.querySelector('#reject-ticket-info');
    const rejectReasonInput = document.querySelector('#reject-reason');
    const rejectModalMsg = document.querySelector('#reject-modal-message');
    const cancelRejectBtn = document.querySelector('#cancel-reject-btn');

    const viewDialog = document.querySelector('#view-ticket-dialog');
    const modalTicketNum = document.querySelector('#modal-ticket-number');
    const modalTicketStatus = document.querySelector('#modal-ticket-status');
    const modalTicketSeverity = document.querySelector('#modal-ticket-severity');
    const modalTicketDept = document.querySelector('#modal-ticket-dept');
    const modalTicketSummary = document.querySelector('#modal-ticket-summary');
    const modalTicketInspections = document.querySelector('#modal-ticket-inspections');
    const modalInspectionsCount = document.querySelector('#modal-inspections-count');
    const modalEventsCount = document.querySelector('#modal-events-count');
    const modalTicketEvents = document.querySelector('#modal-ticket-events');
    const inspectTabButtons = document.querySelectorAll('[data-inspect-tab]');
    const inspectTabPanels = {
        events: document.querySelector('#tab-panel-ticket-events'),
        inspections: document.querySelector('#tab-panel-ticket-inspections'),
    };

    function switchTicketInspectTab(tabKey) {
        inspectTabButtons.forEach((tabBtn) => {
            const isMatch = tabBtn.dataset.inspectTab === tabKey;
            tabBtn.classList.toggle('is-active', isMatch);
            tabBtn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        Object.entries(inspectTabPanels).forEach(([key, panel]) => {
            if (!panel) return;
            const isMatch = key === tabKey;
            panel.classList.toggle('is-active', isMatch);
            panel.hidden = !isMatch;
        });
    }

    inspectTabButtons.forEach((tabBtn) => {
        tabBtn.addEventListener('click', () => {
            switchTicketInspectTab(tabBtn.dataset.inspectTab);
        });
    });
    const commentTicketIdInput = document.querySelector('#comment-ticket-id');
    const adminTicketCommentForm = document.querySelector('#admin-ticket-comment-form');
    const adminTicketCommentInput = document.querySelector('#admin-ticket-comment-input');
    const adminTicketCommentMsg = document.querySelector('#admin-ticket-comment-msg');
    const btnSubmitTicketComment = document.querySelector('#btn-submit-ticket-comment');
    const closeViewTicketBtn = document.querySelector('#close-view-ticket-btn');
    const xCloseViewTicketBtn = document.querySelector('#x-close-view-ticket-btn');
    let currentAdminViewTicket = null;

    const reclassifyDialog = document.querySelector('#reclassify-severity-dialog');
    const reclassifyForm = document.querySelector('#reclassify-severity-form');
    const reclassifySelect = document.querySelector('#reclassify-severity-select');
    const reclassifyInfo = document.querySelector('#severity-ticket-info');
    const reclassifyMsg = document.querySelector('#severity-modal-message');
    const cancelReclassifyBtn = document.querySelector('#cancel-severity-btn');

    // Organizations (Departments & Branches) Elements
    let currentOrgTree = [];
    let currentOrgFlatTree = [];
    let activeInspectOrgUnitId = null;
    let activeInspectOrgUnitName = '';
    let selectedOrgUnitId = null;
    const expandedOrgIds = new Set();
    let orgSearchShowingResults = false;
    let pendingOrgSaveFocus = null;

    const orgKpiDepts = document.querySelector('#org-kpi-depts');
    const orgKpiBranches = document.querySelector('#org-kpi-branches');
    const orgKpiAo = document.querySelector('#org-kpi-ao');
    const orgKpiBo = document.querySelector('#org-kpi-bo');
    const orgSearchInput = document.querySelector('#admin-org-search');
    const searchOrgsBtn = document.querySelector('#search-orgs-btn');
    const orgStatusFilter = document.querySelector('#admin-org-status-filter');
    const orgOfficerFilter = document.querySelector('#admin-org-officer-filter');
    const openCreateDeptBtn = document.querySelector('#open-create-dept-btn');
    const openCreateBranchBtn = document.querySelector('#open-create-branch-btn');
    const toggleAllOrgsBtn = document.querySelector('#toggle-all-orgs-btn');
    let allOrgsExpanded = false;
    const refreshOrgsBtn = document.querySelector('#refresh-orgs-btn');
    const orgsTreeContainer = document.querySelector('#admin-orgs-tree-container');

    // Inspect Organization Dialog Elements
    const inspectOrgDialog = document.querySelector('#inspect-org-dialog');
    const inspectOrgTitle = document.querySelector('#inspect-org-title');
    const modalOrgTypeBadge = document.querySelector('#modal-org-type-badge');
    const modalOrgStatusBadge = document.querySelector('#modal-org-status-badge');
    const modalOrgParentSubtitle = document.querySelector('#modal-org-parent-subtitle');
    const modalOrgBody = document.querySelector('#modal-org-body');
    const inspectEditOrgBtn = document.querySelector('#inspect-edit-org-btn');
    const inspectDeleteOrgBtn = document.querySelector('#inspect-delete-org-btn');
    const closeInspectOrgBtn = document.querySelector('#close-inspect-org-btn');
    const xCloseInspectOrgBtn = document.querySelector('#x-close-inspect-org-btn');

    // Create / Edit Organization Dialog Elements
    const orgUnitDialog = document.querySelector('#org-unit-dialog');
    const orgUnitDialogTitle = document.querySelector('#org-unit-dialog-title');
    const orgUnitForm = document.querySelector('#org-unit-form');
    const formOrgUnitId = document.querySelector('#form-org-unit-id');
    const formOrgType = document.querySelector('#form-org-type');
    const formOrgParentWrap = document.querySelector('#form-org-parent-wrap');
    const formOrgParentId = document.querySelector('#form-org-parent-id');
    const formOrgName = document.querySelector('#form-org-name');
    const formOrgHead = document.querySelector('#form-org-head');
    const formOrgPhone = document.querySelector('#form-org-phone');
    const formOrgIntercom = document.querySelector('#form-org-intercom');
    const formOrgEmail = document.querySelector('#form-org-email');
    const formOrgAddress = document.querySelector('#form-org-address');
    const formOrgNetwork = document.querySelector('#form-org-network');
    const formOrgNotes = document.querySelector('#form-org-notes');
    const formOrgStatusWrap = document.querySelector('#form-org-status-wrap');
    const formOrgStatus = document.querySelector('#form-org-status');
    const cancelOrgUnitBtn = document.querySelector('#cancel-org-unit-btn');
    const saveOrgUnitBtn = document.querySelector('#save-org-unit-btn');

    // -------------------------------------------------------------------------
    // 3. View / Tab Switching Controller
    // -------------------------------------------------------------------------
    function switchView(viewName) {
        const allowedViews = ['overview', 'triage', 'reassignments', 'technicians', 'assets', 'maintenance', 'users', 'organizations', 'network', 'master-data', 'audit-logs', 'reports'];
        const targetView = allowedViews.includes(viewName) ? viewName : 'overview';

        // Toggle Panels
        document.querySelectorAll('.admin-view-panel').forEach((panel) => {
            const isActive = panel.id === `view-${targetView}`;
            panel.setAttribute('aria-hidden', isActive ? 'false' : 'true');
            if (isActive) {
                panel.classList.add('active');
            } else {
                panel.classList.remove('active');
            }
        });

        // Toggle Sidebar Active State
        document.querySelectorAll('#admin-sidebar-nav .sidebar-nav-item').forEach((btn) => {
            const isActive = btn.dataset.view === targetView;
            if (isActive) {
                btn.classList.add('active');
                btn.setAttribute('aria-current', 'page');
                const titleEl = document.querySelector('#topbar-active-title');
                if (titleEl) {
                    const labelSpan = btn.querySelector('span:not(.nav-badge-pill)');
                    if (labelSpan) titleEl.textContent = labelSpan.textContent.trim();
                }
            } else {
                btn.classList.remove('active');
                btn.removeAttribute('aria-current');
            }
        });

        // Trigger on-demand loads
        if (targetView === 'triage') {
            syncTicketViewToggleUI();
            loadTickets();
        } else if (targetView === 'master-data') {
            loadMasterProblems();
            loadMasterAssetTypes();
            loadMasterServiceTypes();
        } else if (targetView === 'audit-logs') {
            loadAuditLogs();
        } else if (targetView === 'reassignments') {
            syncReassignViewToggleUI();
            loadReassignments();
        } else if (targetView === 'users') {
            loadPersonnel();
        } else if (targetView === 'maintenance') {
            loadMaintenanceVisits();
        } else if (targetView === 'assets') {
            loadAssets();
        } else if (targetView === 'organizations') {
            loadOrganizations();
        } else if (targetView === 'network' && window.branchNetworkUI) {
            window.branchNetworkUI.refreshAdmin();
        }

        // Update URL hash without jumping
        if (window.location.hash.slice(1) !== targetView) {
            history.replaceState(null, '', `#${targetView}`);
        }
    }

    function updateAdminPagination(summaryElement, previousButton, nextButton, page, total) {
        const first = total === 0 ? 0 : page * pageSize + 1;
        const last = Math.min((page + 1) * pageSize, total);
        if (summaryElement) {
            summaryElement.textContent = total === 0
                ? 'No records'
                : `Showing ${first}-${last} of ${total}`;
        }
        if (previousButton) previousButton.disabled = page <= 0;
        if (nextButton) nextButton.disabled = (page + 1) * pageSize >= total;
    }

    // Bind sidebar buttons
    const sidebarNav = document.querySelector('#admin-sidebar-nav');
    if (sidebarNav) {
        sidebarNav.addEventListener('click', (e) => {
            const btn = e.target.closest('.sidebar-nav-item');
            if (!btn || !btn.dataset.view) return;
            switchView(btn.dataset.view);
        });
    }

    if (overviewGotoTriageBtn) {
        overviewGotoTriageBtn.addEventListener('click', () => switchView('triage'));
    }

    if (overviewGotoTechsBtn) {
        overviewGotoTechsBtn.addEventListener('click', () => switchView('technicians'));
    }

    if (adminInTransitPill) {
        adminInTransitPill.addEventListener('click', () => {
            switchView('triage');
            if (statusFilter) {
                statusFilter.value = 'device_in_transit';
            }
            loadTickets();
        });
    }

    // -------------------------------------------------------------------------
    // 4. Helper Functions & Notifications
    // -------------------------------------------------------------------------
    function showGlobalNotice(message, isSuccess = true) {
        if (window.toast) {
            window.toast(message, isSuccess ? 'success' : 'danger');
        }
        if (!globalMessage) return;
        globalMessage.textContent = message;
        if (isSuccess) {
            globalMessage.classList.add('success-message');
        } else {
            globalMessage.classList.remove('success-message');
        }
        setTimeout(() => {
            if (globalMessage.textContent === message) {
                globalMessage.textContent = '';
                globalMessage.classList.remove('success-message');
            }
        }, 5000);
    }

    function settleAdminConfirmation(accepted) {
        if (!resolveAdminConfirmation) return;
        const resolve = resolveAdminConfirmation;
        resolveAdminConfirmation = null;
        if (adminConfirmDialog?.open) adminConfirmDialog.close();
        resolve(accepted);
    }

    function requestAdminConfirmation({ title, message, acceptLabel = 'Continue', danger = false }) {
        if (!adminConfirmDialog || !adminConfirmTitle || !adminConfirmMessage || !adminConfirmAccept) {
            return Promise.resolve(false);
        }
        adminConfirmTitle.textContent = title;
        adminConfirmMessage.textContent = message;
        adminConfirmAccept.textContent = acceptLabel;
        adminConfirmAccept.classList.toggle('btn-action-danger', danger);
        adminConfirmAccept.classList.toggle('btn-action-primary', !danger);
        return new Promise(resolve => {
            resolveAdminConfirmation = resolve;
            adminConfirmDialog.showModal();
        });
    }

    adminConfirmCancel?.addEventListener('click', () => settleAdminConfirmation(false));
    adminConfirmAccept?.addEventListener('click', () => settleAdminConfirmation(true));
    adminConfirmDialog?.addEventListener('cancel', event => {
        event.preventDefault();
        settleAdminConfirmation(false);
    });

    function escapeHtml(str) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.escapeHtml(str) : String(str || '');
    }

    function formatTitleCase(str) {
        if (!str) return '';
        return String(str)
            .replace(/_/g, ' ')
            .toLowerCase()
            .replace(/\b[a-z]/g, c => c.toUpperCase());
    }

    function formatStatusBadgeText(status) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.statusLabel(status) : String(status || '');
    }

    function formatSeverityBadgeText(sev) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.severityLabel(sev) : String(sev || 'Normal');
    }

    function getTicketAttachmentUrl(attachmentId) {
        const apiBase = new URL(window.api.baseUrl, document.baseURI);
        const url = new URL('attachments', apiBase);
        url.searchParams.set('id', String(attachmentId));
        return url.href;
    }

    function isTicketImageAttachment(attachment) {
        const mimeType = String(attachment.mime_type || '').toLowerCase();
        const fileName = String(attachment.file_name || '');
        return mimeType.startsWith('image/') || /\.(?:jpe?g|png|gif|webp)$/i.test(fileName);
    }

    function renderInlineTicketImages(attachments) {
        if (!Array.isArray(attachments)) return '';

        return attachments
            .filter(isTicketImageAttachment)
            .map((attachment) => {
                const attachmentId = Number(attachment.attachment_id);
                if (!Number.isInteger(attachmentId) || attachmentId <= 0) return '';

                const fileName = escapeHtml(attachment.file_name || 'Ticket image');
                const url = escapeHtml(getTicketAttachmentUrl(attachmentId));
                return `
                    <a class="ticket-inline-image-link" href="${url}" target="_blank" rel="noopener noreferrer">
                        <img class="ticket-inline-image" src="${url}" alt="${fileName}" decoding="async">
                        <span>View image</span>
                    </a>
                `;
            })
            .join('');
    }

    function renderTicketAttachments(attachments) {
        if (!Array.isArray(attachments) || attachments.length === 0) return '';

        const cards = attachments.map((attachment) => {
            const attachmentId = Number(attachment.attachment_id);
            if (!Number.isInteger(attachmentId) || attachmentId <= 0) return '';

            const fileName = escapeHtml(attachment.file_name || 'Ticket attachment');
            const url = escapeHtml(getTicketAttachmentUrl(attachmentId));
            const isImage = isTicketImageAttachment(attachment);
            return `
                <a class="ticket-attachment-card" href="${url}" target="_blank" rel="noopener noreferrer">
                    ${isImage
                        ? `<img class="ticket-attachment-preview" src="${url}" alt="${fileName}" decoding="async">`
                        : '<span class="ticket-attachment-file" aria-hidden="true">FILE</span>'}
                    <span class="ticket-attachment-name">${fileName}</span>
                    <span class="ticket-attachment-action">${isImage ? 'Open image' : 'Open attachment'}</span>
                </a>
            `;
        }).join('');

        return cards ? `
            <div class="ticket-inspect-section">
                <h3 class="ticket-inspect-section-title">Attachments</h3>
                <div class="ticket-attachments-grid">${cards}</div>
            </div>
        ` : '';
    }

    function formatConditionChip(cond, hasOpenTicket = false) {
        if (Number(hasOpenTicket) === 1) {
            return '<span class="condition-chip condition-under-repair">Under repair</span>';
        }
        const c = String(cond || 'unknown').toLowerCase();
        const labels = {
            working: 'Working',
            faulty: 'Not Working',
            needs_attention: 'Needs Attention',
            unrepairable: 'Unrepairable',
            beyond_repair: 'Unrepairable',
            unknown: 'Unknown',
        };
        return `<span class="condition-chip condition-${c}">${escapeHtml(labels[c] || c)}</span>`;
    }

    function formatLifecycleChip(status) {
        const s = String(status || 'unknown').toLowerCase();
        const labels = {
            in_service: 'On-Site',
            under_repair: 'In Workshop',
            in_storage: 'In Storage',
            retired: 'Retired',
            unknown: 'Unknown',
        };
        const cssClass = s.replace(/_/g, '-');
        return `<span class="asset-status-chip status-${cssClass}">${escapeHtml(labels[s] || s.replace(/_/g, ' '))}</span>`;
    }


    function updateAttendeeCheckboxes() {
        if (!visitAttendeesCheckboxes) return;
        if (!currentTechnicians || currentTechnicians.length === 0) {
            visitAttendeesCheckboxes.innerHTML = '<span style="color: #7a7371; font-size: 12px;">No active technicians registered.</span>';
            return;
        }

        visitAttendeesCheckboxes.innerHTML = currentTechnicians.map(t => `
            <label class="dialog-checkbox-item">
                <input type="checkbox" name="visit_tech_ids" value="${t.technician_id || t.user_id}">
                <span><strong>${escapeHtml(t.full_name)}</strong> <small style="color: #7a7371;">(${escapeHtml(t.unit_name)})</small></span>
            </label>
        `).join('');
    }

    // -------------------------------------------------------------------------
    // 5. Data Fetchers & Renderers
    // -------------------------------------------------------------------------

    async function loadOverviewMetrics() {
        try {
            const data = await window.api.get('admin/overview');
            const m = data.overview || data.metrics;
            if (data.status === 'success' && m) {
                if (statPendingTriage) statPendingTriage.textContent = m.pending_triage ?? '0';
                if (statActiveRepairs) statActiveRepairs.textContent = m.active_repairs ?? '0';
                if (statResolvedReview) statResolvedReview.textContent = m.resolved_review ?? '0';
                if (statClosedTickets) statClosedTickets.textContent = m.closed_tickets ?? '0';
                if (statTotalAssets) statTotalAssets.textContent = m.total_assets ?? '0';
                if (statActiveTechs) statActiveTechs.textContent = m.active_technicians ?? '0';
                updateOverviewTimestamp();

                if (navPendingBadge) {
                    const count = parseInt(m.pending_triage, 10) || 0;
                    navPendingBadge.textContent = count;
                    navPendingBadge.style.display = count > 0 ? 'inline-block' : 'none';
                }

                if (adminInTransitPill && adminInTransitCount) {
                    const inTransitCount = parseInt(m.device_in_transit, 10) || 0;
                    adminInTransitCount.textContent = inTransitCount;
                    adminInTransitPill.style.display = inTransitCount > 0 ? 'inline-flex' : 'none';
                }

                if (m.analytics) {
                    renderOverviewCharts(m.analytics);
                }
            }
        } catch (err) {
            console.error('Failed to load metrics:', err);
        }
    }

    // -------------------------------------------------------------------------
    // Operational Visual Analytics & Chart Rendering
    // -------------------------------------------------------------------------

    let chartVelocityInstance = null;
    let chartSeverityInstance = null;
    let chartTopProblemsInstance = null;
    let chartAssetConditionsInstance = null;

    function renderOverviewCharts(analytics) {
        if (typeof window.Chart === 'undefined' || !analytics) {
            return;
        }

        // Common Chart.js Defaults
        Chart.defaults.font.family = "'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, sans-serif";
        Chart.defaults.color = '#5c5553';

        // 1. Incident Velocity & Resolution Trends (Line/Area)
        const canvasVelocity = document.getElementById('chart-incident-velocity');
        if (canvasVelocity && Array.isArray(analytics.ticket_trends)) {
            const labels = analytics.ticket_trends.map((t) => t.label);
            const openedData = analytics.ticket_trends.map((t) => t.opened);
            const resolvedData = analytics.ticket_trends.map((t) => t.resolved);

            if (chartVelocityInstance) {
                chartVelocityInstance.destroy();
            }

            chartVelocityInstance = new Chart(canvasVelocity, {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Tickets Logged',
                            data: openedData,
                            borderColor: '#982c2b',
                            backgroundColor: 'rgba(152, 44, 43, 0.08)',
                            borderWidth: 2.2,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 3,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#772221',
                        },
                        {
                            label: 'Tickets Resolved',
                            data: resolvedData,
                            borderColor: '#4a7c59',
                            backgroundColor: 'rgba(74, 124, 89, 0.08)',
                            borderWidth: 2.2,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 3,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#4a7c59',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 11, weight: 500 } },
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0, font: { size: 11 } },
                            grid: { color: '#eceae6' },
                        },
                    },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: {
                                boxWidth: 12,
                                usePointStyle: true,
                                pointStyle: 'circle',
                                font: { size: 11, weight: 600 },
                            },
                        },
                        tooltip: {
                            backgroundColor: '#261f1e',
                            titleColor: '#ffffff',
                            bodyColor: '#fbba6e',
                            borderColor: '#dfdbd6',
                            borderWidth: 1,
                            padding: 10,
                            cornerRadius: 6,
                        },
                    },
                },
            });
        }

        // 2. Active Incidents Severity Distribution (Donut)
        const canvasSeverity = document.getElementById('chart-severity-distribution');
        if (canvasSeverity && analytics.severity_distribution) {
            const sev = analytics.severity_distribution;
            const sevTotal = (sev.critical || 0) + (sev.high || 0) + (sev.medium || 0) + (sev.low || 0);
            const badgeSevTotal = document.getElementById('active-severity-total');
            if (badgeSevTotal) {
                badgeSevTotal.textContent = `${sevTotal} Active`;
            }

            if (chartSeverityInstance) {
                chartSeverityInstance.destroy();
            }

            chartSeverityInstance = new Chart(canvasSeverity, {
                type: 'doughnut',
                data: {
                    labels: ['Critical', 'High', 'Medium', 'Low'],
                    datasets: [
                        {
                            data: [sev.critical || 0, sev.high || 0, sev.medium || 0, sev.low || 0],
                            backgroundColor: ['#772221', '#db7d39', '#fbba6e', '#9d9d9d'],
                            hoverBackgroundColor: ['#5d1a19', '#c46927', '#e8a838', '#808080'],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '66%',
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12,
                                padding: 12,
                                font: { size: 11.5, weight: 600 },
                            },
                        },
                        tooltip: {
                            backgroundColor: '#261f1e',
                            titleColor: '#ffffff',
                            bodyColor: '#fbba6e',
                            padding: 10,
                            cornerRadius: 6,
                            callbacks: {
                                label: function (ctx) {
                                    const val = ctx.raw || 0;
                                    const pct = sevTotal > 0 ? Math.round((val / sevTotal) * 100) : 0;
                                    return ` ${ctx.label}: ${val} (${pct}%)`;
                                },
                            },
                        },
                    },
                },
            });
        }

        // 3. Top Recurring Common Faults (Horizontal Bar)
        const canvasProblems = document.getElementById('chart-top-problems');
        if (canvasProblems && Array.isArray(analytics.top_problems)) {
            const problems = analytics.top_problems;
            const labels = problems.map((p) => (p.name.length > 28 ? p.name.slice(0, 26) + '…' : p.name));
            const counts = problems.map((p) => p.count);

            if (chartTopProblemsInstance) {
                chartTopProblemsInstance.destroy();
            }

            chartTopProblemsInstance = new Chart(canvasProblems, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Incidents',
                            data: counts,
                            backgroundColor: 'rgba(152, 44, 43, 0.85)',
                            hoverBackgroundColor: '#772221',
                            borderRadius: 4,
                            borderSkipped: false,
                        },
                    ],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: { precision: 0, font: { size: 11 } },
                            grid: { color: '#eceae6' },
                        },
                        y: {
                            grid: { display: false },
                            ticks: { font: { size: 11, weight: 600 } },
                        },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#261f1e',
                            titleColor: '#ffffff',
                            bodyColor: '#fbba6e',
                            padding: 10,
                            cornerRadius: 6,
                        },
                    },
                },
            });
        }

        // 4. Equipment Condition Profile (Donut)
        const canvasConditions = document.getElementById('chart-asset-conditions');
        if (canvasConditions && analytics.asset_conditions) {
            const cond = analytics.asset_conditions;
            const unrepCount = (cond.unrepairable || 0) + (cond.beyond_repair || 0);
            const condTotal = (cond.working || 0) + (cond.faulty || 0) + unrepCount + (cond.unknown || 0);
            const badgeCondTotal = document.getElementById('asset-condition-total');
            if (badgeCondTotal) {
                badgeCondTotal.textContent = `${condTotal} Tracked`;
            }

            if (chartAssetConditionsInstance) {
                chartAssetConditionsInstance.destroy();
            }

            chartAssetConditionsInstance = new Chart(canvasConditions, {
                type: 'doughnut',
                data: {
                    labels: ['Working', 'Faulty', 'Unrepairable', 'Unknown'],
                    datasets: [
                        {
                            data: [cond.working || 0, cond.faulty || 0, unrepCount, cond.unknown || 0],
                            backgroundColor: ['#4a7c59', '#db7d39', '#772221', '#bfbdbc'],
                            hoverBackgroundColor: ['#3b6647', '#c46927', '#5d1a19', '#9d9d9d'],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '66%',
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12,
                                padding: 12,
                                font: { size: 11.5, weight: 600 },
                            },
                        },
                        tooltip: {
                            backgroundColor: '#261f1e',
                            titleColor: '#ffffff',
                            bodyColor: '#fbba6e',
                            padding: 10,
                            cornerRadius: 6,
                            callbacks: {
                                label: function (ctx) {
                                    const val = ctx.raw || 0;
                                    const pct = condTotal > 0 ? Math.round((val / condTotal) * 100) : 0;
                                    return ` ${ctx.label}: ${val} (${pct}%)`;
                                },
                            },
                        },
                    },
                },
            });
        }
    }

    async function loadTickets(keepPage = false) {
        if (!ticketsTbody) return;
        if (keepPage !== true) ticketPage = 0;
        if (ticketsPageSummary) ticketsPageSummary.textContent = 'Loading tickets...';
        ticketsTbody.innerHTML = '<div class="tickets-feed-loading"><span>Refreshing incident tickets...</span></div>';

        const status = statusFilter ? statusFilter.value : 'all';
        const sev = severityFilter ? severityFilter.value : 'all';
        const sort = sortBySelect ? sortBySelect.value : 'time_desc';
        const search = ticketSearch ? ticketSearch.value.trim() : '';

        try {
            const offset = ticketPage * pageSize;
            const deptId = ticketDeptFilter ? ticketDeptFilter.value : 'all';
            const branchId = ticketBranchFilter ? ticketBranchFilter.value : 'all';
            const data = await window.api.get(`admin/tickets?status=${encodeURIComponent(status)}&severity=${encodeURIComponent(sev)}&department_id=${encodeURIComponent(deptId)}&branch_id=${encodeURIComponent(branchId)}&sort=${encodeURIComponent(sort)}&search=${encodeURIComponent(search)}&limit=${pageSize}&offset=${offset}`);
            if (data.status === 'success') {
                currentTickets = data.tickets || [];
                ticketTotal = Number(data.total) || 0;
                updateAdminPagination(ticketsPageSummary, ticketsPagePrev, ticketsPageNext, ticketPage, ticketTotal);
                renderTicketsTable(currentTickets);
                if (ticketPage === 0 && (status === 'all' || status === 'submitted') && sev === 'all' && search === '') {
                    renderOverviewUrgentTickets(currentTickets);
                }
            } else {
                ticketTotal = 0;
                updateAdminPagination(ticketsPageSummary, ticketsPagePrev, ticketsPageNext, ticketPage, ticketTotal);
                if (ticketsPageSummary) ticketsPageSummary.textContent = 'Tickets could not be loaded.';
                ticketsTbody.innerHTML = `<div class="tickets-feed-empty error"><span>${escapeHtml(data.message || 'Unable to load tickets.')}</span></div>`;
            }
        } catch (err) {
            ticketTotal = 0;
            updateAdminPagination(ticketsPageSummary, ticketsPagePrev, ticketsPageNext, ticketPage, ticketTotal);
            if (ticketsPageSummary) ticketsPageSummary.textContent = 'Tickets could not be loaded.';
            ticketsTbody.innerHTML = '<div class="tickets-feed-empty error"><span>Failed to connect to triage service.</span></div>';
        }
    }

    function renderTicketsTable(tickets) {
        if (!ticketsTbody) return;
        if (tickets.length === 0) {
            ticketsTbody.classList.remove('view-mode-table');
            ticketsTbody.innerHTML = `
                <div class="tickets-feed-empty">
                    <div class="empty-feed-icon">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z" />
                            <path fill-rule="evenodd" d="M4 5a2 2 0 012-2 3 3 0 003 3h2a3 3 0 003-3 2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm9.707 5.707a1 1 0 00-1.414-1.414L9 12.586l-1.293-1.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <h3>No Incident Tickets Found</h3>
                    <p>No support tickets matched the selected filter or search criteria.</p>
                </div>
            `;
            return;
        }

        if (ticketsViewMode === 'table') {
            ticketsTbody.classList.add('view-mode-table');
            ticketsTbody.innerHTML = `
                <div class="admin-table-container">
                    <table class="admin-data-table admin-tickets-table">
                        <caption class="admin-sr-only">Support ticket search results</caption>
                        <thead>
                            <tr>
                                <th scope="col">Ticket #</th>
                                <th scope="col">Problem &amp; Equipment</th>
                                <th scope="col">Department &amp; Contact</th>
                                <th scope="col">Severity</th>
                                <th scope="col">Status</th>
                                <th scope="col">Technician</th>
                                <th scope="col" class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${tickets.map((t) => {
                const prob = t.problem_name || t.manual_problem_description || 'General System Fault';
                const techAssigned = t.assigned_technician_name ? escapeHtml(t.assigned_technician_name) : null;
                const isTriage = t.status === 'submitted' || t.status === 'reopened';
                const createdDate = t.created_at ? escapeHtml(String(t.created_at).slice(0, 16).replace('T', ' ')) : '';
                const workerName = t.affected_worker_name ? escapeHtml(t.affected_worker_name) : 'Railway Staff';
                const subDept = t.submitter_parent_unit_name || t.submitter_unit_name || 'Railway Department';
                const branch = t.submitter_parent_unit_name ? t.submitter_unit_name : (t.submitter_unit_type === 'sub_department' ? 'Main Headquarters' : t.submitter_unit_name || 'Operating Facility');
                const contactPhone = t.contact_number || t.submitter_contact_number || t.submitter_unit_contact_phone || '';
                const sev = (t.severity || 'medium').toLowerCase();
                const status = t.status || 'submitted';
                const isOpenTicket = !['closed', 'resolved', 'rejected', 'cancelled'].includes(status);
                let ageingMeta = '';
                if (isOpenTicket && t.created_at) {
                    const createdTime = new Date(t.created_at).getTime();
                    const now = Date.now();
                    const diffHours = (now - createdTime) / (1000 * 60 * 60);
                    if (diffHours >= 72) {
                        ageingMeta = `<div class="ticket-age-meta ticket-age-meta--overdue" title="Overdue: Logged over 72 hours ago">${Math.floor(diffHours)}h overdue</div>`;
                    } else if (diffHours >= 48) {
                        ageingMeta = `<div class="ticket-age-meta ticket-age-meta--warning" title="Ageing: Logged over 48 hours ago">${Math.floor(diffHours)}h open</div>`;
                    }
                }

                return `
                                    <tr>
                                        <td class="col-ticket-id">
                                            <div class="ticket-table-code mono-code">${escapeHtml(t.ticket_number)}</div>
                                            <div class="ticket-table-time">${createdDate}</div>
                                        </td>
                                        <td class="col-ticket-problem">
                                            <div class="ticket-cell-title">${escapeHtml(prob)}</div>
                                            <div class="ticket-table-asset">
                                                <code class="serial-tag">${escapeHtml(t.serial_number || 'N/A')}</code>
                                                <span class="ticket-asset-type">${escapeHtml(t.type_name || 'ICT Asset')}</span>
                                            </div>
                                            ${renderInlineTicketImages(t.attachments)}
                                        </td>
                                        <td class="col-ticket-dept">
                                            <div class="ticket-cell-primary" title="${escapeHtml(subDept)}">${escapeHtml(branch)}${subDept && subDept !== branch ? ` <span class="ticket-cell-sub">&middot; ${escapeHtml(subDept)}</span>` : ''}</div>
                                            <div class="ticket-cell-contact">${workerName}${contactPhone ? ` <a href="tel:${escapeHtml(contactPhone)}" class="ticket-phone-link">${escapeHtml(contactPhone)}</a>` : ''}</div>
                                        </td>
                                        <td class="col-ticket-severity">
                                            <button type="button" class="ticket-severity-badge severity-${sev} reclassify-severity-btn" data-id="${t.ticket_id}" data-severity="${sev}" title="Click to adjust severity level">
                                                <span class="severity-dot"></span>${formatSeverityBadgeText(sev)}
                                            </button>
                                        </td>
                                        <td class="col-ticket-status">
                                            <span class="status-badge status-${escapeHtml(status)}">${escapeHtml(formatStatusBadgeText(status))}</span>
                                            ${ageingMeta}
                                        </td>
                                        <td class="col-ticket-tech">
                                            ${techAssigned ? `<span class="ticket-tech-name">${techAssigned}</span>` : '<span class="ticket-tech-unassigned">Unassigned</span>'}
                                        </td>
                                        <td class="col-actions">
                                            <div class="ticket-table-actions">
                                                ${t.status === 'device_in_transit' ? `
                                                    <button type="button" class="btn-table-primary admin-confirm-rcv-table-btn" data-id="${t.ticket_id}" style="background: #0369a1; border-color: #0369a1;" title="Confirm hardware receipt at workshop">Confirm Receipt</button>
                                                ` : ''}
                                                ${isTriage ? `
                                                    <button type="button" class="btn-table-primary assign-ticket-btn" data-id="${t.ticket_id}">Assign</button>
                                                    <button type="button" class="btn-table-danger reject-ticket-btn" data-id="${t.ticket_id}">Reject</button>
                                                ` : ['assigned', 'acknowledged', 'in_progress', 'handover_requested', 'device_in_transit', 'device_received'].includes(t.status) ? `
                                                    <button type="button" class="btn-table-outline assign-ticket-btn" data-id="${t.ticket_id}">Reassign</button>
                                                ` : ''}
                                                <button type="button" class="btn-table-outline view-ticket-btn" data-id="${t.ticket_id}">Details</button>
                                            </div>
                                        </td>
                                    </tr>
                                `;
            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;
            return;
        }

        ticketsTbody.classList.remove('view-mode-table');
        ticketsTbody.innerHTML = tickets.map((t) => {
            const prob = t.problem_name || t.manual_problem_description || 'General System Fault';
            const techAssigned = t.assigned_technician_name ? escapeHtml(t.assigned_technician_name) : null;
            const isTriage = t.status === 'submitted' || t.status === 'reopened';
            const createdDate = t.created_at ? escapeHtml(String(t.created_at).slice(0, 16).replace('T', ' ')) : '';
            const workerInfo = t.affected_worker_name ? escapeHtml(t.affected_worker_name) + (t.affected_worker_employee_no ? ` (${escapeHtml(t.affected_worker_employee_no)})` : '') : 'Railway Staff';
            const subDept = t.submitter_parent_unit_name || t.submitter_unit_name || 'Railway Department';
            const branch = t.submitter_parent_unit_name ? t.submitter_unit_name : (t.submitter_unit_type === 'sub_department' ? 'Main Headquarters' : t.submitter_unit_name || 'Operating Facility');
            const contactPhone = t.contact_number || t.submitter_contact_number || t.submitter_unit_contact_phone || '';
            const isOpenTicket = !['closed', 'resolved', 'rejected', 'cancelled'].includes(t.status);
            let ageingBadge = '';
            if (isOpenTicket && t.created_at) {
                const createdTime = new Date(t.created_at).getTime();
                const diffHours = (Date.now() - createdTime) / (1000 * 60 * 60);
                if (diffHours >= 72) {
                    ageingBadge = `<span class="badge badge--danger" title="Overdue: Logged over 72 hours ago" style="font-size: 10px; padding: 2px 6px; background: #e02424; color: #fff; border-radius: 4px; font-weight: 700;">Overdue (${Math.floor(diffHours)}h)</span>`;
                } else if (diffHours >= 48) {
                    ageingBadge = `<span class="badge badge--warning" title="Ageing: Logged over 48 hours ago" style="font-size: 10px; padding: 2px 6px; background: #d97706; color: #fff; border-radius: 4px; font-weight: 700;">Ageing (${Math.floor(diffHours)}h)</span>`;
                }
            }

            return `
                <article class="ticket-card ticket-card-${escapeHtml(t.status)} ticket-severity-${escapeHtml(t.severity || 'medium')}" data-ticket-id="${t.ticket_id}">
                    <!-- Authentic Perforated Ticket Stub -->
                    <div class="ticket-stub">
                        <div class="ticket-stub-top">
                            <div class="ticket-stub-code">${escapeHtml(t.ticket_number)}</div>
                            <div class="ticket-stamps-row">
                                <div class="ticket-status-stamp status-stamp-${escapeHtml(t.status)}">
                                    <span>${escapeHtml(formatStatusBadgeText(t.status))}</span>
                                </div>
                                ${ageingBadge}
                                <button type="button" class="ticket-severity-badge severity-${escapeHtml(t.severity || 'medium')} reclassify-severity-btn" data-id="${t.ticket_id}" data-severity="${escapeHtml(t.severity || 'medium')}" title="Click to adjust severity level">
                                    <span>${escapeHtml(formatSeverityBadgeText(t.severity || 'medium'))}</span>
                                    <svg viewBox="0 0 20 20" fill="currentColor" width="10" height="10" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="ticket-stub-bottom">
                            <span class="stub-meta-label">Logged</span>
                            <span class="stub-meta-val">${createdDate}</span>
                        </div>
                    </div>

                    <!-- Main Ticket Slip -->
                    <div class="ticket-main">
                        <div class="ticket-main-header">
                            <div class="ticket-origin-line">
                                <span class="ticket-dept-tag" title="Sub-Department &amp; Branch">
                                    <svg viewBox="0 0 20 20" fill="currentColor" width="12" height="12" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a1 1 0 110 2h-3a1 1 0 01-1-1v-2a1 1 0 00-1-1H9a1 1 0 00-1 1v2a1 1 0 01-1 1H4a1 1 0 110-2V4zm3 1h2v2H7V5zm2 4H7v2h2V9zm2-4h2v2h-2V5zm2 4h-2v2h2V9z" clip-rule="evenodd" />
                                    </svg>
                                    ${escapeHtml(subDept)} &bull; ${escapeHtml(branch)}
                                </span>
                                <span class="ticket-meta-separator" aria-hidden="true">&bull;</span>
                                <span class="ticket-asset-tag">${escapeHtml(t.type_name || 'ICT Asset')}</span>
                            </div>
                            ${t.resolution_summary ? `<span class="resolution-preview-tag">Resolution on record</span>` : ''}
                        </div>

                        <div class="ticket-body-content">
                            <h3 class="ticket-problem-title">${escapeHtml(prob)}</h3>
                            <p class="ticket-problem-desc">${escapeHtml(t.problem_details || 'No additional diagnostic details logged.')}</p>
                            ${renderInlineTicketImages(t.attachments)}
                        </div>

                        <div class="ticket-details-row">
                            <div class="detail-item">
                                <span class="detail-label">Reported For</span>
                                <span class="detail-val worker-name">${workerInfo}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Contact Phone</span>
                                <span class="detail-val">${contactPhone ? `<a href="tel:${escapeHtml(contactPhone)}" style="color: #2e6644; font-weight: 600; text-decoration: none;">${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(contactPhone)}</a>` : '<span style="color: #9d9d9d;">N/A</span>'}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Hardware Serial</span>
                                <span class="detail-val">
                                    <code class="serial-tag">${escapeHtml(t.serial_number || 'N/A')}</code>
                                </span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Assigned Technician</span>
                                <span class="detail-val ${techAssigned ? 'tech-assigned' : 'tech-unassigned'}">
                                    ${techAssigned ? techAssigned : 'Unassigned'}
                                </span>
                            </div>
                        </div>

                        <div class="ticket-card-footer">
                            <div class="ticket-actions-group">
                                ${t.status === 'device_in_transit' ? `
                                    <button type="button" class="btn-ticket-assign admin-confirm-rcv-table-btn" data-id="${t.ticket_id}" style="background: #0369a1; border-color: #0369a1; margin-right: 4px;">
                                        Confirm Receipt
                                    </button>
                                ` : ''}
                                ${isTriage ? `
                                    <button type="button" class="btn-ticket-assign assign-ticket-btn" data-id="${t.ticket_id}">
                                        Assign Technician
                                    </button>
                                    <button type="button" class="btn-ticket-reject reject-ticket-btn" data-id="${t.ticket_id}">
                                        Reject
                                    </button>
                                ` : ''}
                                <button type="button" class="btn-ticket-view view-ticket-btn" data-id="${t.ticket_id}">
                                    Details &amp; History
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
            `;
        }).join('');
    }

    function renderOverviewUrgentTickets(tickets) {
        if (!overviewUrgentTbody) return;
        const pending = tickets.filter((t) => t.status === 'submitted' || t.status === 'reopened').slice(0, 5);
        const countBadge = document.getElementById('overview-pending-count-pill');
        if (countBadge) {
            countBadge.textContent = `${pending.length} Pending`;
        }

        if (pending.length === 0) {
            overviewUrgentTbody.innerHTML = `
                <tr>
                    <td colspan="4" style="text-align: center; color: #706967; padding: 28px 20px;">
                        <div style="display: inline-flex; flex-direction: column; align-items: center; gap: 6px;">
                            <span style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: #eef7f2; color: #287451; font-weight: bold;">${window.SLR_UI.getIcon('check', 18)}</span>
                            <strong style="color: #2b2524; font-size: 13px;">Pending Queue Clear</strong>
                            <span style="font-size: 12px; color: #7a7371;">No incidents currently awaiting technician assignment.</span>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        overviewUrgentTbody.innerHTML = pending.map((t) => {
            const prob = t.problem_name || t.manual_problem_description || 'General Fault';
            const sev = (t.severity || 'medium').toLowerCase();
            const branch = t.submitter_parent_unit_name ? t.submitter_unit_name : (t.submitter_unit_name || 'Operating Facility');

            return `
                <tr>
                    <td>
                        <div class="overview-ticket-code">${escapeHtml(t.ticket_number)}</div>
                        <div class="overview-problem-cell" title="${escapeHtml(prob)}" style="font-size: 12px; color: #4a4240; margin-top: 2px;">${escapeHtml(prob)}</div>
                    </td>
                    <td>
                        <div style="font-size: 12.5px; font-weight: 600; color: #2b2524;">${escapeHtml(branch)}</div>
                        <div style="margin-top: 2px;"><code class="serial-tag">${escapeHtml(t.serial_number || 'N/A')}</code></div>
                    </td>
                    <td>
                        <span class="ticket-severity-badge severity-${sev}">
                            <span class="severity-dot"></span>${formatSeverityBadgeText(sev)}
                        </span>
                    </td>
                    <td class="col-actions">
                        <div class="overview-actions-row">
                            <button type="button" class="btn-table-outline view-ticket-btn" data-id="${t.ticket_id}" title="View Details">Details</button>
                            <button type="button" class="btn-table-primary assign-ticket-btn" data-id="${t.ticket_id}">Assign</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }


    /**
     * Recursively collect all descendant units with relative depth.
     */
    function collectSubtreeUnits(node, depth = 1) {
        let list = [];
        const children = node.children || node.branches || [];
        for (const child of children) {
            list.push({ ...child, relDepth: depth });
            if (child.children && child.children.length > 0) {
                list = list.concat(collectSubtreeUnits(child, depth + 1));
            }
        }
        return list;
    }

    function populateTicketOrgFilters(tree) {
        if (!ticketDeptFilter) return;
        const currentDept = ticketDeptFilter.value;
        const currentBranch = ticketBranchFilter ? ticketBranchFilter.value : 'all';

        const deptOptions = (tree || []).map(dept => `<option value="${dept.org_unit_id}">${escapeHtml(dept.unit_name)}</option>`).join('');
        ticketDeptFilter.innerHTML = '<option value="all">All Sub-Departments</option>' + deptOptions;
        if (currentDept && currentDept !== 'all') {
            ticketDeptFilter.value = currentDept;
        }

        refreshTicketBranchFilter(ticketDeptFilter.value, currentBranch);
    }

    function refreshTicketBranchFilter(selectedDeptId, targetBranch = 'all') {
        if (!ticketBranchFilter) return;
        if (!selectedDeptId || selectedDeptId === 'all') {
            ticketBranchFilter.innerHTML = '<option value="all" selected>All Branches / Units</option>';
            ticketBranchFilter.disabled = true;
            return;
        }

        const dept = (currentOrgTree || []).find(d => String(d.org_unit_id) === String(selectedDeptId));
        if (!dept) {
            ticketBranchFilter.innerHTML = '<option value="all" selected>All Branches / Units</option>';
            ticketBranchFilter.disabled = true;
            return;
        }

        const descendants = collectSubtreeUnits(dept, 1);
        const hqOption = `<option value="${dept.org_unit_id}">[${escapeHtml(dept.unit_name)} - Sub-Department Office]</option>`;
        const branchOptions = descendants.map(b => {
            const indent = '— '.repeat(b.relDepth);
            const typeLabel = b.unit_type ? ` [${b.unit_type.replace('_', ' ')}]` : '';
            return `<option value="${b.org_unit_id}">${indent}${escapeHtml(b.unit_name)}${escapeHtml(typeLabel)}</option>`;
        }).join('');

        ticketBranchFilter.innerHTML = '<option value="all" selected>All Branches in Sub-Department</option>' + hqOption + branchOptions;
        ticketBranchFilter.disabled = false;

        if (targetBranch && targetBranch !== 'all') {
            ticketBranchFilter.value = targetBranch;
        }
    }

    if (ticketDeptFilter) {
        ticketDeptFilter.addEventListener('change', () => {
            refreshTicketBranchFilter(ticketDeptFilter.value, 'all');
            loadTickets();
        });
    }

    if (ticketBranchFilter) {
        ticketBranchFilter.addEventListener('change', () => {
            loadTickets();
        });
    }

    function populateAssetOrgFilters(tree) {
        if (!assetDeptFilter) return;
        const currentDept = assetDeptFilter.value;
        const currentBranch = assetBranchFilter ? assetBranchFilter.value : 'all';

        const deptOptions = (tree || []).map(dept => `<option value="${dept.org_unit_id}">${escapeHtml(dept.unit_name)}</option>`).join('');
        assetDeptFilter.innerHTML = '<option value="all">All Sub-Departments</option>' + deptOptions;
        if (currentDept && currentDept !== 'all') {
            assetDeptFilter.value = currentDept;
        }

        refreshAssetBranchFilter(assetDeptFilter.value, currentBranch);
    }

    function refreshAssetBranchFilter(selectedDeptId, targetBranch = 'all') {
        if (!assetBranchFilter) return;
        if (!selectedDeptId || selectedDeptId === 'all') {
            assetBranchFilter.innerHTML = '<option value="all" selected>All Branches / Units</option>';
            assetBranchFilter.disabled = true;
            return;
        }

        const dept = (currentOrgTree || []).find(d => String(d.org_unit_id) === String(selectedDeptId));
        if (!dept) {
            assetBranchFilter.innerHTML = '<option value="all" selected>All Branches / Units</option>';
            assetBranchFilter.disabled = true;
            return;
        }

        const descendants = collectSubtreeUnits(dept, 1);
        const hqOption = `<option value="${dept.org_unit_id}">[${escapeHtml(dept.unit_name)} - Sub-Department Office]</option>`;
        const branchOptions = descendants.map(b => {
            const indent = '— '.repeat(b.relDepth);
            const typeLabel = b.unit_type ? ` [${b.unit_type.replace('_', ' ')}]` : '';
            const isSel = String(b.org_unit_id) === String(targetBranch);
            return `<option value="${b.org_unit_id}" ${isSel ? 'selected' : ''}>${indent}${escapeHtml(b.unit_name)}${escapeHtml(typeLabel)}</option>`;
        }).join('');

        assetBranchFilter.disabled = false;
        assetBranchFilter.innerHTML = '<option value="all">All Branches in Sub-Department (' + descendants.length + ')</option>' + hqOption + branchOptions;
    }

    if (assetDeptFilter) {
        assetDeptFilter.addEventListener('change', () => {
            refreshAssetBranchFilter(assetDeptFilter.value, 'all');
            loadAssets();
        });
    }

    if (assetBranchFilter) {
        assetBranchFilter.addEventListener('change', () => {
            loadAssets();
        });
    }

    // -------------------------------------------------------------------------
    // Reassignment Requests
    // -------------------------------------------------------------------------
    async function loadReassignments() {
        if (!reassignmentsTbody) return;
        try {
            const res = await window.api.get('admin/reassignments?status=all');
            if (res.status === 'success') {
                currentReassignments = res.reassignments || [];

                // Update count badges across all statuses
                const pendingCount = currentReassignments.filter(r => r.request_status === 'pending').length;
                const approvedCount = currentReassignments.filter(r => r.request_status === 'approved').length;
                const rejectedCount = currentReassignments.filter(r => r.request_status === 'rejected').length;
                const allCount = currentReassignments.length;

                if (reassignPendingCount) reassignPendingCount.textContent = pendingCount;
                if (reassignApprovedCount) reassignApprovedCount.textContent = approvedCount;
                if (reassignRejectedCount) reassignRejectedCount.textContent = rejectedCount;
                if (reassignAllCount) reassignAllCount.textContent = allCount;

                if (navReassignBadge) {
                    navReassignBadge.textContent = pendingCount;
                    navReassignBadge.style.display = pendingCount > 0 ? 'inline-block' : 'none';
                }

                applyReassignmentFilter(activeReassignFilter);
            } else {
                reassignmentsTbody.innerHTML = '<div class="tickets-feed-empty error"><span>Failed to load reassignment queue.</span></div>';
            }
        } catch (e) {
            reassignmentsTbody.innerHTML = '<div class="tickets-feed-empty error"><span>Error connecting to service.</span></div>';
        }
    }

    function applyReassignmentFilter(status) {
        activeReassignFilter = status || 'pending';

        // Update the selected filter state.
        if (reassignStatusTabs && reassignStatusTabs.length > 0) {
            reassignStatusTabs.forEach(tab => {
                const tabStatus = tab.getAttribute('data-reassign-status');
                const isActive = tabStatus === activeReassignFilter;
                tab.classList.toggle('active', isActive);
                tab.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            });
        }

        // Sync dropdown select element
        if (reassignStatusSelect && reassignStatusSelect.value !== activeReassignFilter) {
            reassignStatusSelect.value = activeReassignFilter;
        }

        let filtered = currentReassignments;
        if (activeReassignFilter !== 'all') {
            filtered = currentReassignments.filter(r => r.request_status === activeReassignFilter);
        }

        renderReassignments(filtered, activeReassignFilter);
    }

    function renderReassignments(requests, filterStatus = 'pending') {
        if (!reassignmentsTbody) return;
        if (!requests || requests.length === 0) {
            reassignmentsTbody.classList.remove('view-mode-table');
            let emptyTitle = 'No Reassignment Requests';
            let emptyDesc = 'No technician workload transfer requests logged under this filter.';
            if (filterStatus === 'pending') {
                emptyTitle = 'No Pending Reassignments';
                emptyDesc = 'All field technicians are active on their assigned incidents without impediments.';
            } else if (filterStatus === 'approved') {
                emptyTitle = 'No Approved Reassignments';
                emptyDesc = 'No technician workload transfer requests have been approved yet.';
            } else if (filterStatus === 'rejected') {
                emptyTitle = 'No Rejected Reassignments';
                emptyDesc = 'No technician workload transfer requests have been rejected.';
            } else if (filterStatus === 'all') {
                emptyTitle = 'No Reassignment Records';
                emptyDesc = 'No technician workload transfer requests recorded in the system.';
            }

            reassignmentsTbody.innerHTML = `
                <div class="tickets-feed-empty">
                    <div class="empty-feed-icon">
                        <svg viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <h3>${escapeHtml(emptyTitle)}</h3>
                    <p>${escapeHtml(emptyDesc)}</p>
                </div>
            `;
            return;
        }

        if (reassignViewMode === 'table') {
            reassignmentsTbody.classList.add('view-mode-table');
            reassignmentsTbody.innerHTML = `
                <div class="admin-table-container">
                    <table class="admin-data-table">
                        <caption class="admin-sr-only">Technician reassignment requests matching the selected filter</caption>
                        <thead>
                            <tr>
                                <th scope="col">Request &amp; Ticket</th>
                                <th scope="col">Requesting Technician</th>
                                <th scope="col">Proposed Replacement</th>
                                <th scope="col">Reason for Transfer</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${requests.map(r => {
                const techName = r.requester_name || r.requesting_technician_name || 'Field Technician';
                const techUnit = r.technician_unit_name || 'Field Operations Division';
                const proposedName = r.proposed_technician_name || r.proposed_name || null;
                const status = r.request_status || 'pending';
                const reqDate = r.requested_at ? escapeHtml(String(r.requested_at).slice(0, 16).replace('T', ' ')) : '';

                const reqInitials = techName
                    .trim()
                    .split(/\s+/)
                    .filter(Boolean)
                    .slice(0, 2)
                    .map(n => n[0].toUpperCase())
                    .join('');

                const statusBadgeClass = status === 'pending' ? 'status-submitted' : status === 'approved' ? 'status-closed' : 'status-rejected';

                return `
                                    <tr>
                                        <td>
                                            <div style="font-weight: 700; color: #211c1d;">REQ-${r.request_id}</div>
                                            <div><button type="button" class="view-ticket-btn mono-code" data-id="${r.ticket_id}" style="background: none; border: none; padding: 0; color: var(--slr-maroon); font-weight: 700; cursor: pointer; text-decoration: underline;">${escapeHtml(r.ticket_number)}</button></div>
                                            <div style="font-size: 11px; color: #7a7371;">${reqDate}</div>
                                        </td>
                                        <td>
                                            <div class="user-name-cell">
                                                <span class="user-avatar-initials" aria-hidden="true">${escapeHtml(reqInitials)}</span>
                                                <div>
                                                    <strong>${escapeHtml(techName)}</strong>
                                                    <div style="font-size: 12px; color: #7a7371;">${escapeHtml(techUnit)}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            ${proposedName ? `<strong>${escapeHtml(proposedName)}</strong>` : '<span style="color: #9d9d9d; font-style: italic;">Unspecified</span>'}
                                        </td>
                                        <td>
                                            <div class="reassign-table-reason" title="${escapeHtml(r.reason)}">"${escapeHtml(r.reason)}"</div>
                                            ${r.review_notes ? `<div style="font-size: 12px; color: #276749; margin-top: 3px;" title="${escapeHtml(r.review_notes)}">Admin: "${escapeHtml(r.review_notes)}"</div>` : ''}
                                        </td>
                                        <td>
                                            <span class="status-badge ${statusBadgeClass}">${escapeHtml(formatStatusBadgeText(status))}</span>
                                        </td>
                                        <td class="col-actions">
                                            ${status === 'pending' ? `
                                                <button type="button" class="btn-table-primary review-reassign-btn" data-id="${r.request_id}">Review</button>
                                            ` : ''}
                                            <button type="button" class="btn-table-outline view-ticket-btn" data-id="${r.ticket_id}">Details</button>
                                        </td>
                                    </tr>
                                `;
            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;

            reassignmentsTbody.querySelectorAll('.review-reassign-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const reqId = Number(btn.getAttribute('data-id'));
                    const req = currentReassignments.find(x => Number(x.request_id) === reqId);
                    if (req) openReviewReassignDialog(req);
                });
            });
            return;
        }

        reassignmentsTbody.classList.remove('view-mode-table');
        reassignmentsTbody.innerHTML = requests.map(r => {
            const techName = r.requester_name || r.requesting_technician_name || 'Field Technician';
            const techUnit = r.technician_unit_name || 'Field Operations Division';
            const assetInfo = r.serial_number ? `${escapeHtml(r.serial_number)} (${escapeHtml(r.type_name || 'Hardware')})` : (r.operating_facility_name || 'Assigned Equipment');
            const status = r.request_status || 'pending';
            const closedAsUnrepairable = r.review_outcome === 'ticket_closed_unrepairable';

            // Stamp and card badge configurations
            let stampHtml = '';
            let statusLabelHtml = '';
            let auditCalloutHtml = '';
            let footerActionsHtml = '';

            if (status === 'pending') {
                stampHtml = `
                    <div class="ticket-status-stamp status-stamp-open">
                        <span>ACTION REQUIRED</span>
                    </div>
                `;
                statusLabelHtml = `<span class="detail-val" style="color: #945d22; font-weight: 600;">Pending Approval</span>`;
                footerActionsHtml = `
                    <button type="button" class="btn-ticket-assign review-reassign-btn" data-id="${r.request_id}">
                        Review &amp; Reassign Technician
                    </button>
                    <button type="button" class="btn-ticket-view view-ticket-btn" data-id="${r.ticket_id}">
                        Details &amp; History
                    </button>
                `;
            } else if (status === 'approved') {
                stampHtml = `
                    <div class="ticket-status-stamp status-stamp-approved">
                        <span>APPROVED</span>
                    </div>
                `;
                const reviewerText = r.reviewer_name ? escapeHtml(r.reviewer_name) : 'ICT Support Admin';
                const reviewedTime = r.reviewed_at ? escapeHtml(String(r.reviewed_at).slice(0, 16).replace('T', ' ')) : '';
                statusLabelHtml = `<span class="detail-val" style="color: #276749; font-weight: 600;">Approved &amp; Reassigned</span>`;

                if (r.review_notes) {
                    auditCalloutHtml = `
                        <div class="reassign-reason-callout" style="background: #f0fff4; border-color: #c6f6d5;">
                            <span class="reason-label" style="color: #276749;">Supervisory Approval &amp; Handover Notes:</span>
                            <p class="reason-quote" style="color: #22543d;">"${escapeHtml(r.review_notes)}"</p>
                        </div>
                    `;
                }

                footerActionsHtml = `
                    <div class="reassign-decision-badge badge-approved">
                        <svg viewBox="0 0 20 20" fill="currentColor" width="16" height="16" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                        <span>Approved by ${reviewerText}${reviewedTime ? ` (${reviewedTime})` : ''}</span>
                    </div>
                    <button type="button" class="btn-ticket-view view-ticket-btn" data-id="${r.ticket_id}">
                        Details &amp; History
                    </button>
                `;
            } else if (status === 'rejected') {
                stampHtml = `
                    <div class="ticket-status-stamp status-stamp-declined">
                        <span>${closedAsUnrepairable ? 'CLOSED — UNREPAIRABLE' : 'REJECTED'}</span>
                    </div>
                `;
                const reviewerText = r.reviewer_name ? escapeHtml(r.reviewer_name) : 'ICT Support Admin';
                const reviewedTime = r.reviewed_at ? escapeHtml(String(r.reviewed_at).slice(0, 16).replace('T', ' ')) : '';
                statusLabelHtml = `<span class="detail-val" style="color: #9b2c2c; font-weight: 600;">${closedAsUnrepairable ? 'Ticket Closed — Asset Not Repairable' : 'Request Declined'}</span>`;

                if (r.review_notes) {
                    auditCalloutHtml = `
                        <div class="reassign-reason-callout" style="background: #fff5f5; border-color: #fed7d7;">
                            <span class="reason-label" style="color: #9b2c2c;">${closedAsUnrepairable ? 'Cannot-Repair Decision Reason:' : 'Administrative Rejection Reason (Mandatory Audit):'}</span>
                            <p class="reason-quote" style="color: #742a2a;">"${escapeHtml(r.review_notes)}"</p>
                        </div>
                    `;
                }

                footerActionsHtml = `
                    <div class="reassign-decision-badge badge-rejected">
                        <svg viewBox="0 0 20 20" fill="currentColor" width="16" height="16" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm4.707-10.707a1 1 0 00-1.414-1.414L10 8.586 6.707 5.293a1 1 0 00-1.414 1.414L8.586 10l-3.293 3.293a1 1 0 101.414 1.414L10 11.414l3.293 3.293a1 1 0 001.414-1.414L11.414 10l3.293-3.293z" clip-rule="evenodd" />
                        </svg>
                        <span>${closedAsUnrepairable ? 'Closed as unrepairable by' : 'Declined by'} ${reviewerText}${reviewedTime ? ` (${reviewedTime})` : ''}</span>
                    </div>
                    <button type="button" class="btn-ticket-view view-ticket-btn" data-id="${r.ticket_id}">
                        Details &amp; History
                    </button>
                `;
            }

            const replacementInfo = (status === 'approved' && (r.current_assigned_technician_name || r.proposed_technician_name))
                ? `
                    <div class="detail-item">
                        <span class="detail-label">Replacement Technician</span>
                        <span class="detail-val" style="font-weight: 600; color: var(--slr-maroon);">${escapeHtml(r.current_assigned_technician_name || r.proposed_technician_name)}</span>
                    </div>
                `
                : '';

            return `
            <article class="ticket-card reassign-ticket-card" data-request-id="${r.request_id}">
                <!-- Left Stub -->
                <div class="ticket-stub reassign-stub">
                    <div class="ticket-stub-top">
                        <div class="ticket-stub-code">${escapeHtml(r.ticket_number)}</div>
                        <div class="ticket-stamps-row">
                            ${stampHtml}
                        </div>
                    </div>
                    <div class="ticket-stub-bottom">
                        <span class="stub-meta-label">Requested</span>
                        <span class="stub-meta-val">${escapeHtml(String(r.requested_at).slice(0, 16).replace('T', ' '))}</span>
                    </div>
                </div>

                <!-- Main Ticket Body -->
                <div class="ticket-main">
                    <div class="ticket-main-header">
                        <div class="ticket-origin-line">
                            <span class="ticket-dept-tag">
                                <svg viewBox="0 0 20 20" fill="currentColor" width="12" height="12" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a1 1 0 110 2h-3a1 1 0 01-1-1v-2a1 1 0 00-1-1H9a1 1 0 00-1 1v2a1 1 0 01-1 1H4a1 1 0 110-2V4zm3 1h2v2H7V5zm2 4H7v2h2V9zm2-4h2v2h-2V5zm2 4h-2v2h2V9z" clip-rule="evenodd" />
                                </svg>
                                ${escapeHtml(techUnit)}
                            </span>
                            <span class="ticket-meta-separator" aria-hidden="true">&bull;</span>
                            <span class="ticket-asset-tag">${assetInfo}</span>
                        </div>
                    </div>

                    <div class="ticket-body-content">
                        <h3 class="ticket-problem-title">Reassignment Request: ${escapeHtml(techName)}</h3>
                        <div class="reassign-reason-callout">
                            <span class="reason-label">Technician Impediment / Handover Reason:</span>
                            <p class="reason-quote">"${escapeHtml(r.reason)}"</p>
                        </div>
                        ${auditCalloutHtml}
                    </div>

                    <div class="ticket-details-row">
                        <div class="detail-item">
                            <span class="detail-label">Requesting Technician</span>
                            <span class="detail-val worker-name">${escapeHtml(techName)}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Operating Unit</span>
                            <span class="detail-val">${escapeHtml(techUnit)}</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Status</span>
                            ${statusLabelHtml}
                        </div>
                        ${replacementInfo}
                    </div>

                    <div class="ticket-card-footer">
                        <div class="ticket-actions-group">
                            ${footerActionsHtml}
                        </div>
                    </div>
                </div>
            </article>
            `;
        }).join('');

        reassignmentsTbody.querySelectorAll('.review-reassign-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const reqId = Number(btn.getAttribute('data-id'));
                const req = currentReassignments.find(x => Number(x.request_id) === reqId);
                if (req) openReviewReassignDialog(req);
            });
        });
    }

    function openReviewReassignDialog(req) {
        if (!reviewReassignDialog) return;
        const techName = req.requester_name || req.requesting_technician_name || 'Field Technician';
        const requestingId = req.requested_by || req.requesting_technician_id;

        reassignRequestId.value = req.request_id;
        reassignTicketInfo.textContent = `Ticket ${req.ticket_number} (Currently assigned to ${techName}): "${req.reason}"`;
        reassignDecision.value = 'approve';
        reassignNotes.value = '';
        if (reassignModalMsg) reassignModalMsg.textContent = '';

        // Populate eligible replacement technicians (excluding requesting tech)
        if (reassignReplacementTech) {
            const eligible = currentTechnicians.filter(t => Number(t.technician_id || t.user_id) !== Number(requestingId));
            reassignReplacementTech.innerHTML = '<option value="">-- Choose replacement technician --</option>' +
                eligible.map(t => {
                    const id = t.technician_id || t.user_id;
                    const count = parseInt(t.active_repairs_count ?? t.active_assignments_count ?? 0, 10) || 0;
                    return `<option value="${id}">${escapeHtml(t.full_name)} (${escapeHtml(t.unit_name)} - Active: ${count})</option>`;
                }).join('');
        }

        if (reassignReplacementGroup) reassignReplacementGroup.style.display = 'block';
        reviewReassignDialog.showModal();
    }

    if (reassignDecision) {
        reassignDecision.addEventListener('change', () => {
            if (reassignReplacementGroup) {
                reassignReplacementGroup.style.display = reassignDecision.value === 'approve' ? 'block' : 'none';
            }
        });
    }

    if (cancelReviewReassignBtn && reviewReassignDialog) {
        cancelReviewReassignBtn.addEventListener('click', () => reviewReassignDialog.close());
    }

    if (reviewReassignForm) {
        reviewReassignForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const reqId = Number(reassignRequestId.value);
            const decision = reassignDecision.value;
            const replacementTechId = reassignReplacementTech.value ? Number(reassignReplacementTech.value) : null;
            const notes = reassignNotes.value.trim();

            if (decision === 'approve' && !replacementTechId) {
                if (reassignModalMsg) reassignModalMsg.textContent = 'Please choose a replacement technician.';
                return;
            }

            if ((decision === 'reject' || decision === 'cannot_repair') && notes.length < 5) {
                if (reassignModalMsg) {
                    reassignModalMsg.textContent = decision === 'cannot_repair'
                        ? 'Please explain why the asset cannot be repaired (min 5 chars).'
                        : 'Please provide a mandatory reason for rejection (min 5 chars).';
                }
                return;
            }

            try {
                const res = await window.api.post('admin/reassignments/review', {
                    request_id: reqId,
                    decision,
                    replacement_technician_id: replacementTechId,
                    notes
                });

                if (res.status === 'success') {
                    reviewReassignDialog.close();
                    showGlobalNotice(res.message || 'Reassignment decision recorded successfully.');
                    const refreshTasks = [loadReassignments(), loadTickets(), loadTechnicians(), loadOverviewMetrics()];
                    if (decision === 'cannot_repair') refreshTasks.push(loadAssets(true));
                    await Promise.all(refreshTasks);
                } else {
                    if (reassignModalMsg) reassignModalMsg.textContent = res.message || 'Action failed.';
                }
            } catch (err) {
                if (reassignModalMsg) reassignModalMsg.textContent = err.message || 'Network error.';
            }
        });
    }

    if (refreshReassignmentsBtn) {
        refreshReassignmentsBtn.addEventListener('click', loadReassignments);
    }

    if (reassignStatusTabs && reassignStatusTabs.length > 0) {
        reassignStatusTabs.forEach(tab => {
            tab.addEventListener('click', () => {
                const targetStatus = tab.getAttribute('data-reassign-status');
                if (targetStatus) {
                    applyReassignmentFilter(targetStatus);
                }
            });
        });
    }

    if (reassignStatusSelect) {
        reassignStatusSelect.addEventListener('change', () => {
            applyReassignmentFilter(reassignStatusSelect.value);
        });
    }

    // -------------------------------------------------------------------------
    // Technicians Roster
    // -------------------------------------------------------------------------
    async function loadTechnicians() {
        if (!techsTbody && !assignTechSelect) return;

        try {
            const data = await window.api.get('admin/technicians');
            if (data.status === 'success') {
                currentTechnicians = data.technicians || [];
                renderTechniciansRoster(currentTechnicians);
                renderOverviewTechsSnapshot(currentTechnicians);
                populateTechnicianAssignmentSelect(currentTechnicians);
                updateAttendeeCheckboxes();
                if (reportTechSelect) {
                    const prevVal = reportTechSelect.value;
                    reportTechSelect.innerHTML = '<option value="all">All Technical Personnel</option>' +
                        currentTechnicians.map(t => `<option value="${t.technician_id || t.user_id}">${escapeHtml(t.full_name)} (${escapeHtml(t.unit_name)})</option>`).join('');
                    if (prevVal) reportTechSelect.value = prevVal;
                }
            } else {
                if (techsTbody) techsTbody.innerHTML = `<tr><td colspan="5" style="text-align: center; padding: 20px;">${escapeHtml(data.message || 'Unable to load technicians.')}</td></tr>`;
            }
        } catch (err) {
            if (techsTbody) techsTbody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: #8c2a2a; padding: 20px;">Failed to load technicians.</td></tr>';
        }
    }

    function renderTechniciansRoster(techs) {
        if (!techsTbody) return;

        const allTechs = currentTechnicians || [];
        const total = allTechs.length;
        const available = allTechs.filter(t => (parseInt(t.active_repairs_count ?? 0, 10)) <= 1).length;
        const moderate = allTechs.filter(t => {
            const c = parseInt(t.active_repairs_count ?? 0, 10);
            return c >= 2 && c <= 3;
        }).length;
        const heavy = allTechs.filter(t => (parseInt(t.active_repairs_count ?? 0, 10)) >= 4).length;

        if (techKpiTotal) techKpiTotal.textContent = total;
        if (techKpiAvailable) techKpiAvailable.textContent = available;
        if (techKpiModerate) techKpiModerate.textContent = moderate;
        if (techKpiHeavy) techKpiHeavy.textContent = heavy;

        const search = techSearchInput ? techSearchInput.value.trim().toLowerCase() : '';
        const unitVal = techUnitFilter ? techUnitFilter.value : 'all';
        const loadVal = techLoadFilter ? techLoadFilter.value : 'all';

        let filtered = allTechs.filter(t => {
            const activeCount = parseInt(t.active_repairs_count ?? 0, 10);
            if (search) {
                const matchName = (t.full_name || '').toLowerCase().includes(search);
                const matchUser = (t.username || '').toLowerCase().includes(search);
                const matchEmail = (t.email || '').toLowerCase().includes(search);
                const matchUnit = (t.unit_name || '').toLowerCase().includes(search);
                if (!matchName && !matchUser && !matchEmail && !matchUnit) return false;
            }
            if (unitVal !== 'all' && String(t.org_unit_id) !== String(unitVal)) {
                return false;
            }
            if (loadVal === 'available' && activeCount > 1) return false;
            if (loadVal === 'moderate' && (activeCount < 2 || activeCount > 3)) return false;
            if (loadVal === 'heavy' && activeCount < 4) return false;
            return true;
        });

        if (filtered.length === 0) {
            techsTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 32px;">No field technicians match the chosen criteria.</td></tr>';
            return;
        }

        techsTbody.innerHTML = filtered.map((t) => {
            const repairsCount = parseInt(t.active_repairs_count ?? 0, 10);
            const visitsCount = parseInt(t.scheduled_visits_count ?? 0, 10);
            const completedCount = parseInt(t.completed_repairs_count ?? 0, 10);
            const techId = t.technician_id || t.user_id;

            let loadBadgeClass = 'status-closed';
            if (repairsCount >= 4) {
                loadBadgeClass = 'status-open';
            } else if (repairsCount >= 2) {
                loadBadgeClass = 'status-in_progress';
            }

            const formatUnitTypeLabel = (ut) => ({ sub_department: 'Sub-Department', branch: 'Branch', unit: 'Unit' }[ut] || ut || 'Facility');
            const unitTypeBadge = t.unit_type
                ? `<span class="unit-type-pill" style="font-size: 11px; padding: 2px 6px; border-radius: 4px; background: #f0ede8; color: #5a5250; margin-left: 6px;">${escapeHtml(formatUnitTypeLabel(t.unit_type))}</span>`
                : '';

            return `
                <tr>
                    <td>
                        <div style="font-weight: 600; color: #201a19;">${escapeHtml(t.full_name)}</div>
                        <div style="font-size: 12px; color: #7a7371; margin-top: 2px;">
                            <code>${escapeHtml(t.username)}</code> &bull; <a href="mailto:${escapeHtml(t.email)}" style="color: #615a58; text-decoration: none;">${escapeHtml(t.email)}</a>
                        </div>
                    </td>
                    <td>
                        <span style="font-weight: 500;">${escapeHtml(t.unit_name || 'Unassigned')}</span>
                        ${unitTypeBadge}
                    </td>
                    <td>
                        <span class="status-badge ${loadBadgeClass}">${repairsCount} active</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: #3b3534;">${visitsCount}</span>
                        <span style="font-size: 12px; color: #7a7371;">visit(s)</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: #2e7d32;">${completedCount}</span>
                        <span style="font-size: 12px; color: #7a7371;">resolved</span>
                    </td>
                    <td>
                        <button type="button" class="btn-table-view inspect-tech-btn" data-id="${techId}">
                            View Dossier
                        </button>
                    </td>
                </tr>
            `;
        }).join('');

        techsTbody.querySelectorAll('.inspect-tech-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-id'));
                if (id) openInspectTechnicianDialog(id);
            });
        });
    }

    async function openInspectTechnicianDialog(techId) {
        if (!inspectTechDialog) return;

        if (modalTechName) modalTechName.textContent = 'Technician Dossier';
        if (modalTechStatusBadge) modalTechStatusBadge.innerHTML = '';
        if (modalTechLoadBadge) modalTechLoadBadge.innerHTML = '';
        if (modalTechFacility) modalTechFacility.textContent = 'Loading…';
        if (modalTechBody) modalTechBody.innerHTML = '<div style="padding: 32px; text-align: center; color: #7a7371;">Loading…</div>';

        inspectTechDialog.showModal();

        try {
            const res = await window.api.get(`admin/technicians/detail?id=${techId}`);
            if (res.status !== 'success' || !res.technician) {
                if (modalTechBody) modalTechBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">${escapeHtml(res.message || 'Technician details not found.')}</div>`;
                return;
            }

            const tech = res.technician;
            const activeTickets = res.active_tickets || [];
            const maintenanceVisits = res.maintenance_visits || [];
            const completedTickets = res.completed_tickets || [];
            const reassignments = res.reassignment_requests || [];
            const summary = res.workload_summary || {
                active_tickets_count: activeTickets.length,
                scheduled_visits_count: maintenanceVisits.length,
                completed_repairs_count: completedTickets.length,
                reassignment_requests_count: reassignments.length
            };

            if (modalTechName) modalTechName.textContent = tech.full_name;
            if (modalTechStatusBadge) {
                const accStatus = tech.account_status || 'active';
                const isAccActive = accStatus === 'active';
                modalTechStatusBadge.innerHTML = `<span class="status-badge ${isAccActive ? 'status-closed' : 'status-open'}">${escapeHtml(formatStatusBadgeText(accStatus))}</span>`;
            }
            if (modalTechLoadBadge) {
                let badgeClass = 'workload-avail';
                let label = 'Available';
                if (summary.active_tickets_count >= 4) {
                    badgeClass = 'workload-heavy';
                    label = `${summary.active_tickets_count} Active Jobs (Heavy)`;
                } else if (summary.active_tickets_count >= 2) {
                    badgeClass = 'workload-mod';
                    label = `${summary.active_tickets_count} Active Jobs`;
                } else if (summary.active_tickets_count === 1) {
                    badgeClass = 'workload-light';
                    label = '1 Active Job';
                }
                modalTechLoadBadge.innerHTML = `<span class="workload-chip ${badgeClass}">${label}</span>`;
            }
            if (modalTechFacility) {
                modalTechFacility.innerHTML = `
                    <div class="modal-meta-row">
                        <span class="meta-item meta-highlight">${escapeHtml(tech.unit_name)} (${escapeHtml(({ sub_department: 'Sub-Department', branch: 'Branch', unit: 'Unit' }[tech.unit_type] || tech.unit_type || 'Facility'))})</span>
                        <span class="meta-dot">&bull;</span>
                        <span class="meta-item">Username: <strong>${escapeHtml(tech.username)}</strong></span>
                        <span class="meta-dot">&bull;</span>
                        <span class="meta-item">${escapeHtml(tech.email)}</span>
                    </div>
                `;
            }

            // 1. Executive Summary Ribbon (Replaces noisy rainbow boxes)
            const kpiHtml = `
                <div class="modal-metric-ribbon">
                    <div class="ribbon-item">
                        <span class="ribbon-val" style="color: ${summary.active_tickets_count > 3 ? 'var(--slr-maroon)' : '#201a19'};">${summary.active_tickets_count}</span>
                        <span class="ribbon-lbl">Active Incidents</span>
                    </div>
                    <div class="ribbon-item">
                        <span class="ribbon-val">${summary.scheduled_visits_count}</span>
                        <span class="ribbon-lbl">Scheduled Visits</span>
                    </div>
                    <div class="ribbon-item">
                        <span class="ribbon-val">${summary.completed_repairs_count}</span>
                        <span class="ribbon-lbl">Completed Repairs</span>
                    </div>
                    <div class="ribbon-item">
                        <span class="ribbon-val">${summary.reassignment_requests_count}</span>
                        <span class="ribbon-lbl">Reassignments</span>
                    </div>
                </div>
            `;

            // 2. Active Incident Tickets
            let activeTicketsHtml = '';
            if (activeTickets.length === 0) {
                activeTicketsHtml = '<div class="modal-empty-notice">No active incident assignments currently queued. Technician is available for dispatch.</div>';
            } else {
                activeTicketsHtml = `
                    <div class="modal-table-wrap">
                        <table class="modal-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 150px;">Ticket #</th>
                                    <th style="width: 100px;">Severity</th>
                                    <th>Problem Summary</th>
                                    <th style="width: 150px;">Equipment Serial</th>
                                    <th style="width: 180px;">Facility</th>
                                    <th style="width: 130px;">Assigned At</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${activeTickets.map(t => {
                    const prob = t.problem_name || t.manual_problem_description || 'General Fault';
                    const sev = t.severity || 'medium';
                    const assignedDate = t.assigned_at ? String(t.assigned_at).slice(0, 16).replace('T', ' ') : '—';
                    return `
                                        <tr>
                                            <td><strong class="serial-tag">${escapeHtml(t.ticket_number)}</strong></td>
                                            <td><span class="ticket-severity-badge severity-${sev}"><span class="severity-dot"></span>${formatSeverityBadgeText(sev)}</span></td>
                                            <td>${escapeHtml(prob)}</td>
                                            <td><code>${escapeHtml(t.serial_number || 'N/A')}</code></td>
                                            <td>${escapeHtml(t.location_unit_name || 'Operating Facility')}</td>
                                            <td><span style="font-size: 12px; color: #706a68;">${escapeHtml(assignedDate)}</span></td>
                                        </tr>
                                    `;
                }).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            }

            // 3. Maintenance Visits
            let visitsHtml = '';
            if (maintenanceVisits.length === 0) {
                visitsHtml = '<div class="modal-empty-notice">No upcoming preventive maintenance visits booked for this technician.</div>';
            } else {
                visitsHtml = `
                    <div class="modal-table-wrap">
                        <table class="modal-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 110px;">Visit ID</th>
                                    <th style="width: 130px;">Scheduled Date</th>
                                    <th style="width: 190px;">Operating Facility</th>
                                    <th style="width: 120px;">Status</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${maintenanceVisits.map(v => {
                    const vStatus = v.status || v.visit_status || 'scheduled';
                    return `
                                        <tr>
                                            <td><span class="serial-tag">VISIT-#${v.visit_id}</span></td>
                                            <td><strong>${escapeHtml(v.visit_date)}</strong></td>
                                            <td>${escapeHtml(v.location_unit_name)}</td>
                                            <td><span class="status-badge status-${escapeHtml(vStatus)}">${escapeHtml(formatStatusBadgeText(vStatus))}</span></td>
                                            <td style="font-size: 12px; color: #6e6765; max-width: 250px;">${escapeHtml(v.notes || '—')}</td>
                                        </tr>
                                    `;
                }).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            }

            // 4. Completed Work & Reassignment History
            let completedHtml = '';
            if (completedTickets.length === 0) {
                completedHtml = '<div class="modal-empty-notice">No completed repairs recorded yet.</div>';
            } else {
                completedHtml = `
                    <div class="modal-table-wrap">
                        <table class="modal-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 150px;">Ticket #</th>
                                    <th>Problem Summary</th>
                                    <th style="width: 150px;">Equipment</th>
                                    <th style="width: 170px;">Affected Staff</th>
                                    <th style="width: 130px;">Resolved Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${completedTickets.slice(0, 5).map(ct => {
                    const prob = ct.problem_name || ct.manual_problem_description || 'Resolved Fault';
                    const resDate = ct.resolved_at ? String(ct.resolved_at).slice(0, 16).replace('T', ' ') : '—';
                    return `
                                        <tr>
                                            <td><strong class="serial-tag">${escapeHtml(ct.ticket_number)}</strong></td>
                                            <td>${escapeHtml(prob)}</td>
                                            <td><code>${escapeHtml(ct.serial_number || 'N/A')}</code></td>
                                            <td>${escapeHtml(ct.affected_worker_name || 'Staff')}</td>
                                            <td><span style="font-size: 12px; color: #2e7d32; font-weight: 600;">${escapeHtml(resDate)}</span></td>
                                        </tr>
                                    `;
                }).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            }

            let reassignHtml = '';
            if (reassignments.length === 0) {
                reassignHtml = '<div class="modal-empty-notice">No reassignment requests submitted by this technician.</div>';
            } else {
                reassignHtml = `
                    <div class="modal-table-wrap">
                        <table class="modal-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 150px;">Ticket #</th>
                                    <th>Reason Submitted</th>
                                    <th style="width: 120px;">Status</th>
                                    <th style="width: 130px;">Submitted Date</th>
                                    <th style="width: 160px;">Reviewed By</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${reassignments.map(rr => {
                    const rStatus = rr.request_status || 'pending';
                    const sClass = rStatus === 'approved' ? 'status-closed' : rStatus === 'rejected' ? 'status-open' : 'status-in_progress';
                    const reqDate = rr.requested_at ? String(rr.requested_at).slice(0, 16).replace('T', ' ') : '—';
                    return `
                                        <tr>
                                            <td><strong class="serial-tag">${escapeHtml(rr.ticket_number)}</strong></td>
                                            <td style="max-width: 250px; font-size: 12px; color: #3b3534;">"${escapeHtml(rr.reason)}"</td>
                                            <td><span class="status-badge ${sClass}">${escapeHtml(formatStatusBadgeText(rStatus))}</span></td>
                                            <td><span style="font-size: 12px; color: #6e6765;">${escapeHtml(reqDate)}</span></td>
                                            <td>${escapeHtml(rr.reviewer_name || '—')}</td>
                                        </tr>
                                    `;
                }).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            }

            if (modalTechBody) {
                modalTechBody.innerHTML = `
                    ${kpiHtml}
                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Active Assigned Incident Tickets</h4>
                            <span class="count-pill">${activeTickets.length}</span>
                        </div>
                        ${activeTicketsHtml}
                    </div>
                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Preventive Maintenance Schedule</h4>
                            <span class="count-pill">${maintenanceVisits.length}</span>
                        </div>
                        ${visitsHtml}
                    </div>
                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Recently Completed Repairs</h4>
                            <span class="count-pill">${completedTickets.length}</span>
                        </div>
                        ${completedHtml}
                    </div>
                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Reassignment Request History</h4>
                            <span class="count-pill">${reassignments.length}</span>
                        </div>
                        ${reassignHtml}
                    </div>
                `;
            }
        } catch (err) {
            if (modalTechBody) {
                modalTechBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">Failed to retrieve technician dossier: ${escapeHtml(err.message || 'Network error')}</div>`;
            }
        }
    }

    function getInitials(name) {
        if (!name) return 'TC';
        const parts = name.trim().split(/\s+/);
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function renderOverviewTechsSnapshot(techs) {
        if (!overviewTechsSnapshot) return;
        const countBadge = document.getElementById('overview-techs-count-pill');
        if (countBadge) {
            countBadge.textContent = `${techs ? techs.length : 0} Technical Staff`;
        }

        if (!techs || techs.length === 0) {
            overviewTechsSnapshot.innerHTML = '<div style="padding: 24px; text-align: center; color: #7a7371;">No technical personnel configured.</div>';
            return;
        }

        overviewTechsSnapshot.innerHTML = techs.slice(0, 5).map((t) => {
            const count = parseInt(t.active_repairs_count ?? t.active_assignments_count ?? 0, 10) || 0;
            const techId = t.technician_id || t.user_id;
            const initials = getInitials(t.full_name);
            let loadClass = 'load-pill-available';
            let loadLabel = 'Available';
            let dotColor = '#287451';
            let avatarClass = 'tech-avatar-avail';

            if (count >= 4) {
                loadClass = 'load-pill-heavy';
                loadLabel = `${count} Active (Heavy)`;
                dotColor = '#772221';
                avatarClass = 'tech-avatar-heavy';
            } else if (count >= 1) {
                loadClass = 'load-pill-moderate';
                loadLabel = `${count} Active`;
                dotColor = '#db7d39';
                avatarClass = 'tech-avatar-moderate';
            }

            return `
                <div class="tech-snapshot-item inspect-tech-btn" data-id="${techId}" title="Click to view technician dossier">
                    <div class="tech-snapshot-left">
                        <div class="tech-avatar-circle ${avatarClass}" aria-hidden="true">${escapeHtml(initials)}</div>
                        <div class="tech-snapshot-meta">
                            <strong class="tech-snapshot-name">${escapeHtml(t.full_name)}</strong>
                            <span class="tech-snapshot-unit">${escapeHtml(t.unit_name)}</span>
                        </div>
                    </div>
                    <span class="load-pill ${loadClass}">
                        <span class="load-dot" style="background-color: ${dotColor};"></span>
                        <span>${loadLabel}</span>
                    </span>
                </div>
            `;
        }).join('');

        overviewTechsSnapshot.querySelectorAll('.inspect-tech-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = Number(btn.getAttribute('data-id'));
                if (id) openInspectTechnicianDialog(id);
            });
        });
    }

    function populateTechnicianAssignmentSelect(techs) {
        if (!assignTechSelect) return;
        assignTechSelect.innerHTML = '<option value="">-- Choose an eligible technician --</option>' +
            techs.map((t) => {
                const id = t.technician_id || t.user_id;
                const count = parseInt(t.active_repairs_count ?? t.active_assignments_count ?? 0, 10) || 0;
                return `<option value="${id}">${escapeHtml(t.full_name)} (${escapeHtml(t.unit_name)} - ${count} active ${count === 1 ? 'ticket' : 'tickets'})</option>`;
            }).join('');
    }

    // -------------------------------------------------------------------------
    // Technician Historical Work & Performance Reporting
    // -------------------------------------------------------------------------
    function formatDateYMD(d) {
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function applyReportPreset(preset) {
        const today = new Date();
        let start = new Date();
        let end = new Date();

        if (preset === 'today') {
            start = today;
            end = today;
        } else if (preset === 'week') {
            const day = today.getDay();
            const diff = today.getDate() - day + (day === 0 ? -6 : 1);
            start = new Date(today.setDate(diff));
            end = new Date();
        } else if (preset === 'month') {
            start = new Date(today.getFullYear(), today.getMonth(), 1);
            end = new Date();
        } else if (preset === 'last30') {
            start = new Date(Date.now() - 30 * 24 * 60 * 60 * 1000);
            end = new Date();
        }

        if (reportStartDateInput) reportStartDateInput.value = formatDateYMD(start);
        if (reportEndDateInput) reportEndDateInput.value = formatDateYMD(end);

        if (reportPresetBtns && reportPresetBtns.length > 0) {
            reportPresetBtns.forEach(btn => {
                const isActive = btn.getAttribute('data-preset') === preset;
                btn.classList.toggle('active', isActive);
            });
        }
    }

    async function loadTechnicianWorkReport() {
        if (!reportSummaryTbody) return;

        const startDate = reportStartDateInput ? reportStartDateInput.value : '';
        const endDate = reportEndDateInput ? reportEndDateInput.value : '';
        const techId = reportTechSelect ? reportTechSelect.value : 'all';

        reportSummaryTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #7a7371; padding: 24px;">Generating performance report...</td></tr>';

        try {
            const url = `admin/reports/technician-work?start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}&technician_id=${encodeURIComponent(techId)}`;
            const res = await window.api.get(url);

            if (res.status === 'success') {
                currentWorkReportData = res;
                renderWorkReportSummary(res);
            } else {
                reportSummaryTbody.innerHTML = `<tr><td colspan="9" style="text-align: center; color: #8c2a2a; padding: 24px;">${escapeHtml(res.message || 'Failed to generate report.')}</td></tr>`;
            }
        } catch (err) {
            reportSummaryTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #8c2a2a; padding: 24px;">Network error generating work report.</td></tr>';
        }
    }

    function renderWorkReportSummary(reportData) {
        if (!reportSummaryTbody) return;

        const summary = reportData.summary || {};
        if (reportKpiTechs) reportKpiTechs.textContent = summary.total_technicians || 0;
        if (reportKpiAssigned) reportKpiAssigned.textContent = summary.total_tickets_assigned || 0;
        if (reportKpiResolved) reportKpiResolved.textContent = summary.total_repairs_completed || 0;
        if (reportKpiVisits) reportKpiVisits.textContent = summary.total_visits_attended || 0;

        const techs = reportData.technicians || [];
        if (techs.length === 0) {
            reportSummaryTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #7a7371; padding: 28px;">No technical personnel records found.</td></tr>';
            return;
        }

        reportSummaryTbody.innerHTML = techs.map(item => {
            const t = item.technician;
            const m = item.metrics;
            const avgTurnaround = m.avg_turnaround_hours !== null ? `${m.avg_turnaround_hours}h` : '—';
            const tid = t.technician_id || t.user_id;

            return `
                <tr>
                    <td>
                        <div style="font-weight: 600; color: #201a19;">${escapeHtml(t.full_name)}</div>
                        <div style="font-size: 12px; color: #7a7371; margin-top: 2px;">
                            <code>${escapeHtml(t.username)}</code> &bull; ${escapeHtml(t.email)}
                        </div>
                    </td>
                    <td>
                        <span style="font-weight: 500;">${escapeHtml(t.unit_name)}</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: #201a19;">${m.assigned_count}</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: #2e7d32;">${m.resolved_count}</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: ${m.in_progress_count > 0 ? '#982c2b' : '#7a7371'};">${m.in_progress_count}</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: #3b3534;">${m.visits_count}</span>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: ${m.reassignments_count > 0 ? '#945d22' : '#7a7371'};">${m.reassignments_count}</span>
                    </td>
                    <td>
                        <span style="font-weight: 500; color: #4a4240;">${avgTurnaround}</span>
                    </td>
                    <td>
                        <button type="button" class="btn-table-view view-tech-activity-btn" data-id="${tid}">
                            View Activity Log
                        </button>
                    </td>
                </tr>
            `;
        }).join('');

        reportSummaryTbody.querySelectorAll('.view-tech-activity-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const tid = Number(btn.getAttribute('data-id'));
                renderItemizedWorkActivity(tid);
            });
        });
    }

    function renderItemizedWorkActivity(technicianId) {
        if (!inspectActivityDialog || !activityModalBody || !currentWorkReportData) return;

        const techEntry = (currentWorkReportData.technicians || []).find(x => Number(x.technician.user_id) === Number(technicianId));
        if (!techEntry) return;

        const t = techEntry.technician;
        const m = techEntry.metrics;
        const timeframe = currentWorkReportData.timeframe || {};

        if (activityModalTechName) {
            activityModalTechName.textContent = t.full_name;
        }
        if (activityModalBadge) {
            activityModalBadge.textContent = t.unit_name || 'Operating Facility';
        }
        if (activityModalSubtitle) {
            activityModalSubtitle.textContent = `Reporting Period: ${timeframe.start_date} to ${timeframe.end_date} • ${m.resolved_count} resolved repair(s), ${m.visits_count} maintenance visit(s)`;
        }

        const assignments = techEntry.assignments || [];
        const visits = techEntry.maintenance_visits || [];
        const avgTurnaround = m.avg_turnaround_hours > 0 ? `${m.avg_turnaround_hours.toFixed(1)} hrs` : 'N/A';

        const miniKpisHtml = `
            <div class="modal-metric-ribbon">
                <div class="ribbon-item">
                    <span class="ribbon-val">${m.assigned_count}</span>
                    <span class="ribbon-lbl">Assigned</span>
                </div>
                <div class="ribbon-item">
                    <span class="ribbon-val" style="color: #2e7d32;">${m.resolved_count}</span>
                    <span class="ribbon-lbl">Resolved</span>
                </div>
                <div class="ribbon-item">
                    <span class="ribbon-val" style="color: var(--slr-ochre);">${m.visits_count}</span>
                    <span class="ribbon-lbl">Maintenance Visits</span>
                </div>
                <div class="ribbon-item">
                    <span class="ribbon-val">${avgTurnaround}</span>
                    <span class="ribbon-lbl">Avg Turnaround</span>
                </div>
            </div>
        `;

        let assignsHtml = '';
        if (assignments.length === 0) {
            assignsHtml = '<div class="modal-empty-notice">No incident ticket assignments logged in this timeframe.</div>';
        } else {
            assignsHtml = `
                <div class="modal-table-wrap">
                    <table class="modal-data-table">
                        <thead>
                            <tr>
                                <th style="width: 140px;">Ticket #</th>
                                <th style="width: 100px;">Status</th>
                                <th style="width: 100px;">Severity</th>
                                <th>Problem Description</th>
                                <th style="width: 140px;">Equipment Serial</th>
                                <th style="width: 170px;">Facility</th>
                                <th style="width: 130px;">Assigned At</th>
                                <th style="width: 130px;">Resolved At</th>
                                <th>Resolution Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${assignments.map(a => {
                const prob = a.problem_name || a.manual_problem_description || 'Hardware Issue';
                const sev = a.severity || 'medium';
                const assignedAt = a.assigned_at ? String(a.assigned_at).slice(0, 16).replace('T', ' ') : '—';
                const resolvedAt = a.resolved_at ? String(a.resolved_at).slice(0, 16).replace('T', ' ') : (a.work_ended_at ? String(a.work_ended_at).slice(0, 16).replace('T', ' ') : '—');
                const resSummary = a.resolution_summary ? escapeHtml(a.resolution_summary) : '<span style="color: #9d9d9d;">Pending resolution</span>';
                const assignStatus = a.assignment_status || 'assigned';
                return `
                                    <tr>
                                        <td><strong class="serial-tag">${escapeHtml(a.ticket_number)}</strong></td>
                                        <td><span class="status-badge status-${escapeHtml(assignStatus)}">${escapeHtml(formatStatusBadgeText(assignStatus))}</span></td>
                                        <td><span class="ticket-severity-badge severity-${sev}"><span class="severity-dot"></span>${formatSeverityBadgeText(sev)}</span></td>
                                        <td>${escapeHtml(prob)}</td>
                                        <td><code>${escapeHtml(a.serial_number || 'N/A')}</code></td>
                                        <td>${escapeHtml(a.facility_name || 'Operating Facility')}</td>
                                        <td><span style="font-size: 12px; color: #6e6765;">${escapeHtml(assignedAt)}</span></td>
                                        <td><span style="font-size: 12px; color: #2e7d32; font-weight: 500;">${escapeHtml(resolvedAt)}</span></td>
                                        <td style="font-size: 12px; color: #3b3534; max-width: 250px;">${resSummary}</td>
                                    </tr>
                                `;
            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        let visitsHtml = '';
        if (visits.length === 0) {
            visitsHtml = '<div class="modal-empty-notice">No scheduled maintenance visits attended in this timeframe.</div>';
        } else {
            visitsHtml = `
                <div class="modal-table-wrap">
                    <table class="modal-data-table">
                        <thead>
                            <tr>
                                <th style="width: 110px;">Visit ID</th>
                                <th style="width: 130px;">Scheduled Date</th>
                                <th style="width: 180px;">Facility Location</th>
                                <th style="width: 110px;">Status</th>
                                <th style="width: 140px;">Service Jobs</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${visits.map(v => {
                const vStatus = v.status || v.visit_status || 'scheduled';
                return `
                                <tr>
                                    <td><span class="serial-tag">VISIT-#${v.visit_id}</span></td>
                                    <td><strong>${escapeHtml(v.visit_date)}</strong></td>
                                    <td>${escapeHtml(v.facility_name)}</td>
                                    <td><span class="status-badge status-${escapeHtml(vStatus)}">${escapeHtml(formatStatusBadgeText(vStatus))}</span></td>
                                    <td><span style="font-weight: 600;">${v.service_jobs_count || 0} asset(s)</span></td>
                                    <td style="font-size: 12px; color: #6e6765; max-width: 250px;">${escapeHtml(v.notes || '—')}</td>
                                </tr>
                            `;
            }).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        activityModalBody.innerHTML = `
            ${miniKpisHtml}
            <div class="ticket-inspect-section">
                <div class="modal-section-heading">
                    <h4>Incident Ticket Resolutions</h4>
                    <span class="count-pill">${assignments.length}</span>
                </div>
                ${assignsHtml}
            </div>
            <div class="ticket-inspect-section">
                <div class="modal-section-heading">
                    <h4>Scheduled Maintenance Visits Attended</h4>
                    <span class="count-pill">${visits.length}</span>
                </div>
                ${visitsHtml}
            </div>
        `;

        inspectActivityDialog.showModal();
    }

    // -------------------------------------------------------------------------
    // Assets Registry & Lifecycle Management
    // -------------------------------------------------------------------------
    async function loadAssets(keepPage = false) {
        if (!assetsTbody) return;
        if (keepPage !== true) assetPage = 0;
        if (assetsPageSummary) assetsPageSummary.textContent = 'Loading assets...';
        assetsTbody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: #7a7371; padding: 24px;">Refreshing asset registry...</td></tr>';

        const deptId = assetDeptFilter ? assetDeptFilter.value : 'all';
        const branchId = assetBranchFilter ? assetBranchFilter.value : 'all';
        const cond = assetConditionFilter ? assetConditionFilter.value : 'all';
        const lifecycle = assetLifecycleFilter ? assetLifecycleFilter.value : 'all';
        const search = assetSearch ? assetSearch.value.trim() : '';

        try {
            const offset = assetPage * pageSize;
            const data = await window.api.get(`admin/assets?search=${encodeURIComponent(search)}&condition=${encodeURIComponent(cond)}&lifecycle=${encodeURIComponent(lifecycle)}&department_id=${encodeURIComponent(deptId)}&branch_id=${encodeURIComponent(branchId)}&limit=${pageSize}&offset=${offset}`);
            if (data.status === 'success') {
                currentAssets = data.assets || [];
                assetTotal = Number(data.total) || 0;
                updateAdminPagination(assetsPageSummary, assetsPagePrev, assetsPageNext, assetPage, assetTotal);
                renderAssetSummary(data.summary || {});
                renderAssets(currentAssets);
            } else {
                assetTotal = 0;
                updateAdminPagination(assetsPageSummary, assetsPagePrev, assetsPageNext, assetPage, assetTotal);
                if (assetsPageSummary) assetsPageSummary.textContent = 'Assets could not be loaded.';
                assetsTbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 20px;">${escapeHtml(data.message || 'Unable to load assets.')}</td></tr>`;
            }
        } catch (err) {
            assetTotal = 0;
            updateAdminPagination(assetsPageSummary, assetsPagePrev, assetsPageNext, assetPage, assetTotal);
            if (assetsPageSummary) assetsPageSummary.textContent = 'Assets could not be loaded.';
            assetsTbody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: #8c2a2a; padding: 20px;">Failed to load asset records.</td></tr>';
        }
    }

    async function loadAdminAssetTransfers(type) {
        assetRegistryPanel.hidden = true;
        assetTransfersPanel.hidden = false;
        const permBtn = document.querySelector('#show-admin-permanent-transfers');
        const tempBtn = document.querySelector('#show-admin-temporary-transfers');
        if (permBtn) {
            permBtn.classList.toggle('is-active', type === 'permanent');
            permBtn.setAttribute('aria-pressed', String(type === 'permanent'));
        }
        if (tempBtn) {
            tempBtn.classList.toggle('is-active', type === 'temporary');
            tempBtn.setAttribute('aria-pressed', String(type === 'temporary'));
        }
        assetTransfersTitle.textContent = type === 'permanent'
            ? 'Permanent Asset Transfers'
            : 'Temporary Asset Transfers';
        assetTransfersMessage.textContent = 'Loading transfers…';
        assetTransfersTbody.replaceChildren();
        try {
            const result = await window.api.get('assets/transfers/list', { transfer_type: type });
            if (result.status !== 'success' || !Array.isArray(result.transfers)) {
                throw new Error(result.message || 'Unable to load asset transfers.');
            }
            loadAdminTransferBadges();
            assetTransfersMessage.textContent = `${result.transfers.length} ${type} transfer${result.transfers.length === 1 ? '' : 's'} across all branches.`;
            if (result.transfers.length === 0) {
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 9;
                cell.textContent = `No ${type} transfers have been recorded.`;
                row.append(cell);
                assetTransfersTbody.append(row);
                return;
            }
            result.transfers.forEach((transfer) => {
                const row = document.createElement('tr');
                const source = [transfer.source_parent_name, transfer.source_unit_name].filter(Boolean).join(' · ');
                const destination = [transfer.destination_parent_name, transfer.destination_unit_name].filter(Boolean).join(' · ');
                const actionCell = document.createElement('td');
                if (transfer.status === 'pending_approval') {
                    const actionWrap = document.createElement('div');
                    actionWrap.className = 'asset-transfer-review-actions';
                    const approveButton = document.createElement('button');
                    approveButton.type = 'button';
                    approveButton.className = 'btn-action-outline';
                    approveButton.textContent = 'Approve';
                    approveButton.addEventListener('click', async () => {
                        const confirmed = await window.confirmDialog({
                            title: 'Approve asset transfer',
                            message: `Approve the ${type} transfer of ${transfer.serial_number} to ${destination}?`,
                            confirmText: 'Approve transfer'
                        });
                        if (!confirmed) return;
                        try {
                            const updated = await window.api.post('assets/transfers/decision', {
                                asset_transfer_id: Number(transfer.asset_transfer_id),
                                decision: 'approve'
                            });
                            if (window.toast) window.toast(updated.message || 'Asset transfer approved.', 'success');
                            await loadAdminAssetTransfers(type);
                            await loadAssets();
                        } catch (error) {
                            if (window.toast) window.toast(error.message || 'Unable to approve asset transfer.', 'danger');
                        }
                    });
                    const rejectButton = document.createElement('button');
                    rejectButton.type = 'button';
                    rejectButton.className = 'btn-action-outline';
                    rejectButton.textContent = 'Reject';
                    rejectButton.addEventListener('click', async () => {
                        const confirmed = await window.confirmDialog({
                            title: 'Reject asset transfer',
                            message: `Reject the ${type} transfer request for ${transfer.serial_number}? The asset will remain in its current branch.`,
                            confirmText: 'Reject request'
                        });
                        if (!confirmed) return;
                        try {
                            const updated = await window.api.post('assets/transfers/decision', {
                                asset_transfer_id: Number(transfer.asset_transfer_id),
                                decision: 'reject'
                            });
                            if (window.toast) window.toast(updated.message || 'Asset transfer request rejected.', 'success');
                            await loadAdminAssetTransfers(type);
                        } catch (error) {
                            if (window.toast) window.toast(error.message || 'Unable to reject asset transfer.', 'danger');
                        }
                    });
                    actionWrap.append(approveButton, rejectButton);
                    actionCell.append(actionWrap);
                } else if (transfer.status === 'pending_receipt') {
                    const awaitingLabel = document.createElement('span');
                    awaitingLabel.className = 'small-muted';
                    awaitingLabel.textContent = 'Awaiting destination receipt';
                    actionCell.append(awaitingLabel);
                } else if (type === 'temporary' && transfer.status === 'active') {
                    const actionWrap = document.createElement('div');
                    actionWrap.className = 'asset-transfer-review-actions';
                    const extendButton = document.createElement('button');
                    extendButton.type = 'button';
                    extendButton.className = 'btn-action-outline';
                    extendButton.textContent = 'Extend Date';
                    extendButton.addEventListener('click', () => {
                        window.assetTransferDialog.extendDueDate(transfer, async (updated) => {
                            if (window.toast) window.toast(updated.message || 'Return-by date extended.', 'success');
                            await loadAdminAssetTransfers(type);
                        });
                    });
                    const returnButton = document.createElement('button');
                    returnButton.type = 'button';
                    returnButton.className = 'btn-action-outline';
                    returnButton.textContent = 'Confirm Return';
                    returnButton.addEventListener('click', async () => {
                        try {
                            await window.assetTransferDialog.confirmReturn(
                                transfer,
                                { serial_number: transfer.serial_number },
                                async (updated) => {
                                    if (window.toast) window.toast(updated.message || 'Asset return confirmed.', 'success');
                                    await loadAdminAssetTransfers(type);
                                    await loadAssets();
                                }
                            );
                        } catch (error) {
                            if (window.toast) window.toast(error.message || 'Unable to confirm asset return.', 'danger');
                        }
                    });
                    actionWrap.append(extendButton, returnButton);
                    actionCell.append(actionWrap);
                } else {
                    actionCell.textContent = '—';
                }
                const todayIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
                const isOverdue = type === 'temporary' && transfer.status === 'active' && transfer.due_date && transfer.due_date < todayIso;
                const transferredAtRaw = transfer.transferred_at || transfer.requested_at || '';
                const transferredDisplay = transferredAtRaw ? String(transferredAtRaw).slice(0, 16) : '—';
                const actualReceivedRaw = transfer.returned_at || (type === 'permanent' ? transfer.transferred_at : '');
                const actualReceivedDisplay = actualReceivedRaw ? String(actualReceivedRaw).slice(0, 16) : '—';

                const serialCell = document.createElement('td');
                serialCell.className = 'asset-transfer-serial';
                serialCell.textContent = transfer.serial_number || '—';

                const assetCell = document.createElement('td');
                assetCell.className = 'asset-transfer-col-asset';
                assetCell.textContent = [transfer.type_name, transfer.manufacturer, transfer.model].filter(Boolean).join(' · ') || '—';

                const sourceCell = document.createElement('td');
                sourceCell.className = 'asset-transfer-col-branch';
                sourceCell.textContent = source || '—';

                const destCell = document.createElement('td');
                destCell.className = 'asset-transfer-col-branch';
                destCell.textContent = destination || '—';

                const formatCompactDateCell = (raw) => {
                    const cell = document.createElement('td');
                    cell.className = 'asset-transfer-date';
                    if (!raw) {
                        cell.textContent = '—';
                        return cell;
                    }
                    const str = String(raw);
                    cell.textContent = str.slice(0, 10);
                    if (str.length >= 16) {
                        const timeEl = document.createElement('span');
                        timeEl.className = 'asset-transfer-date-time';
                        timeEl.textContent = str.slice(11, 16);
                        cell.append(timeEl);
                    }
                    return cell;
                };

                const transferredCell = formatCompactDateCell(transferredAtRaw);

                const dueCell = document.createElement('td');
                dueCell.className = 'asset-transfer-date';
                dueCell.textContent = transfer.due_date || '—';
                if (isOverdue) {
                    const overdueTag = document.createElement('span');
                    overdueTag.className = 'asset-transfer-overdue-tag';
                    overdueTag.textContent = 'Overdue';
                    dueCell.append(overdueTag);
                }

                const receivedCell = formatCompactDateCell(actualReceivedRaw);

                const statusCell = document.createElement('td');
                const statusBadge = document.createElement('span');
                const rawStatus = String(transfer.status || '');
                statusBadge.className = `asset-transfer-status-badge status-${rawStatus}`;
                statusBadge.textContent = formatTitleCase(rawStatus.replaceAll('_', ' ')) || '—';
                statusCell.append(statusBadge);

                row.append(serialCell, assetCell, sourceCell, destCell, transferredCell, dueCell, receivedCell, statusCell, actionCell);
                assetTransfersTbody.append(row);
            });
        } catch (error) {
            assetTransfersMessage.textContent = error.message || 'Unable to load asset transfers.';
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 8;
            cell.textContent = assetTransfersMessage.textContent;
            row.append(cell);
            assetTransfersTbody.append(row);
        }
    }

    function renderAssetSummary(summary) {
        if (assetKpiTotal) assetKpiTotal.textContent = Number(summary.total_assets) || 0;
        if (assetKpiInService) assetKpiInService.textContent = Number(summary.in_service_count) || 0;
        if (assetKpiUnderRepair) assetKpiUnderRepair.textContent = Number(summary.under_repair_count) || 0;
        if (assetKpiFaulty) assetKpiFaulty.textContent = Number(summary.faulty_count) || 0;
    }

    let renderedAdminAssets = [];
    function updateAdminAssetSelectionButtons() {
        const checked = Array.from(document.querySelectorAll('.admin-asset-select-cb:checked'));
        if (adminAssetSelectionBar) adminAssetSelectionBar.hidden = checked.length === 0;
        if (adminAssetSelectionCount) adminAssetSelectionCount.textContent = String(checked.length);
        if (adminAssetSelectionLabel) {
            const types = checked.slice(0, 3).map((cb) => {
                const found = renderedAdminAssets.find((item) => Number(item.asset_id) === Number(cb.value));
                return found ? found.type_name : '';
            }).filter(Boolean);
            const suffix = checked.length > 3 ? ` +${checked.length - 3} more` : '';
            adminAssetSelectionLabel.textContent = types.length
                ? `device(s) selected (${types.join(', ')}${suffix})`
                : 'device(s) selected';
        }
        if (adminUngroupAssetsBtn) {
            const hasGrouped = checked.some((cb) => {
                const aid = Number(cb.value);
                const found = renderedAdminAssets.find((item) => Number(item.asset_id) === aid);
                return Boolean(found && found.desk_group_id);
            });
            adminUngroupAssetsBtn.hidden = !hasGrouped;
        }
    }

    function renderAssets(assets) {
        if (!assetsTbody) return;
        renderedAdminAssets = assets;
        if (adminAssetsSelectAll) adminAssetsSelectAll.checked = false;

        if (assets.length === 0) {
            assetsTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #7a7371; padding: 32px;">No equipment records found matching filter.</td></tr>';
            updateAdminAssetSelectionButtons();
            return;
        }

        assetsTbody.innerHTML = assets.map((a) => {
            const mfgModel = [a.manufacturer, a.model].filter(Boolean).join(' • ') || '—';
            const regDate = a.registered_at ? String(a.registered_at).slice(0, 10) : '—';
            const condition = String(a.current_condition || 'unknown').toLowerCase();
            const conditionChip = Number(a.has_open_ticket) === 1
                ? '<span class="condition-chip condition-under-repair">Under repair</span>'
                : (condition === 'faulty'
                    ? '<span class="condition-chip condition-faulty">Not Working</span>'
                    : formatConditionChip(condition));
            const locBreadcrumb = a.location_parent_unit_name 
                ? `${escapeHtml(a.location_parent_unit_name)} / ${escapeHtml(a.current_location_name || a.location_unit_name)}`
                : escapeHtml(a.current_location_name || a.location_unit_name || '—');
            const deskBadge = a.desk_group_name
                ? `<div><button type="button" class="desk-group-pill admin-desk-pill" data-group-id="${a.desk_group_id}" title="View or manage desk unit">Desk: ${escapeHtml(a.desk_group_name)}</button></div>`
                : '';
            return `
                <tr>
                    <td><input type="checkbox" class="admin-asset-select-cb" value="${a.asset_id}" aria-label="Select ${escapeHtml(a.serial_number)}"></td>
                    <td><code class="serial-tag">${escapeHtml(a.serial_number)}</code></td>
                    <td><strong>${escapeHtml(a.type_name)}</strong>${deskBadge}</td>
                    <td>${escapeHtml(mfgModel)}</td>
                    <td>${conditionChip}</td>
                    <td>${formatLifecycleChip(a.lifecycle_status)}</td>
                    <td>${locBreadcrumb}</td>
                    <td style="font-size: 12px; color: #7a7371;">${escapeHtml(regDate)}</td>
                    <td style="text-align: right; white-space: nowrap;">
                        <button type="button" class="btn-action-outline inspect-asset-btn" data-id="${a.asset_id}" style="padding: 4px 8px; font-size: 12px;">View</button>
                    </td>
                </tr>
            `;
        }).join('');

        assetsTbody.querySelectorAll('.admin-asset-select-cb').forEach((cb) => {
            cb.addEventListener('change', updateAdminAssetSelectionButtons);
        });
        assetsTbody.querySelectorAll('.admin-desk-pill').forEach((pill) => {
            pill.addEventListener('click', () => {
                const gid = Number(pill.getAttribute('data-group-id'));
                if (window.AssetDeskGroupUI && gid > 0) {
                    window.AssetDeskGroupUI.openManageDeskGroupsModal({
                        focusGroupId: gid,
                        onChanged: async () => { await loadAssets(); },
                    });
                }
            });
        });
        updateAdminAssetSelectionButtons();

        assetsTbody.querySelectorAll('.inspect-asset-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const aid = Number(btn.getAttribute('data-id'));
                openInspectAssetDialog(aid);
            });
        });
    }

    if (adminAssetsSelectAll) {
        adminAssetsSelectAll.addEventListener('change', () => {
            assetsTbody?.querySelectorAll('.admin-asset-select-cb').forEach((cb) => {
                cb.checked = adminAssetsSelectAll.checked;
            });
            updateAdminAssetSelectionButtons();
        });
    }

    if (adminGroupAssetsBtn) {
        adminGroupAssetsBtn.addEventListener('click', () => {
            const selectedIds = Array.from(document.querySelectorAll('.admin-asset-select-cb:checked')).map((cb) => Number(cb.value));
            const selectedAssets = renderedAdminAssets.filter((a) => selectedIds.includes(Number(a.asset_id)));
            if (!selectedAssets.length || !window.AssetDeskGroupUI) return;
            const defaultOrg = Number(selectedAssets[0]?.home_org_unit_id || 0);
            window.AssetDeskGroupUI.openGroupDevicesModal({
                assets: selectedAssets,
                orgUnitId: defaultOrg,
                onSaved: async (res) => {
                    showGlobalNotice(res?.message || 'Devices grouped into desk unit.');
                    await loadAssets();
                },
            });
        });
    }

    if (adminClearAssetSelectionBtn) {
        adminClearAssetSelectionBtn.addEventListener('click', () => {
            if (adminAssetsSelectAll) adminAssetsSelectAll.checked = false;
            assetsTbody?.querySelectorAll('.admin-asset-select-cb').forEach((cb) => { cb.checked = false; });
            updateAdminAssetSelectionButtons();
        });
    }

    if (adminManageDeskGroupsBtn) {
        adminManageDeskGroupsBtn.addEventListener('click', () => {
            if (window.AssetDeskGroupUI) {
                window.AssetDeskGroupUI.openManageDeskGroupsModal({
                    onChanged: async () => { await loadAssets(); },
                });
            }
        });
    }

    if (adminUngroupAssetsBtn) {
        adminUngroupAssetsBtn.addEventListener('click', async () => {
            const selectedIds = Array.from(document.querySelectorAll('.admin-asset-select-cb:checked')).map((cb) => Number(cb.value));
            if (!selectedIds.length) return;
            try {
                const res = await window.api.post('admin/asset-groups/assign', {
                    desk_group_id: null,
                    asset_ids: selectedIds,
                });
                showGlobalNotice(res.message || 'Selected devices ungrouped.');
                await loadAssets();
            } catch (err) {
                showGlobalNotice(err.message || 'Unable to ungroup selected devices.', false);
            }
        });
    }

    function openEditAssetDialog(asset) {
        editingAssetId = Number(asset.asset_id);
        editingAssetCondition = asset.current_condition || 'unknown';
        createAssetForm.reset();
        createAssetSerial.value = asset.serial_number || '';
        createAssetType.value = String(asset.asset_type_id);
        createAssetMake.value = asset.manufacturer || '';
        createAssetModel.value = asset.model || '';
        if (createAssetAcquisitionCondition) {
            createAssetAcquisitionCondition.value = asset.acquisition_condition === 'used' ? 'used' : 'brand_new';
        }
        if (createAssetAcquisitionRemark) {
            createAssetAcquisitionRemark.value = asset.acquisition_remark || '';
        }
        if (createAssetPurchasingDate) {
            createAssetPurchasingDate.value = asset.purchasing_date ? String(asset.purchasing_date).slice(0, 10) : '';
        }
        if (createAssetBranchReceivedDate) {
            createAssetBranchReceivedDate.value = asset.branch_received_date ? String(asset.branch_received_date).slice(0, 10) : '';
        }
        const splitPeriod = splitWarrantyPeriodMonths(asset.warranty_period_months);
        if (createAssetWarrantyPeriodValue) createAssetWarrantyPeriodValue.value = splitPeriod.value;
        if (createAssetWarrantyPeriodUnit) createAssetWarrantyPeriodUnit.value = splitPeriod.unit;
        updateAdminAcquisitionRequirements();
        updateAdminWarrantyPreview();
        createAssetRam.value = asset.ram_gb || '';
        if (createAssetRamDdr) createAssetRamDdr.value = asset.ram_ddr || '';
        createAssetProcessor.value = asset.processor_type || '';
        if (createAssetProcessorGen) createAssetProcessorGen.value = asset.processor_generation || '';
        if (window.AssetSpecsUI && createAssetStorageList) {
            const initialDrives = Array.isArray(asset.storage_drives) && asset.storage_drives.length > 0
                ? asset.storage_drives
                : (asset.storage_type ? [{ storage_type: asset.storage_type, capacity_gb: '' }] : []);
            window.AssetSpecsUI.mountStorageList(createAssetStorageList, initialDrives, false);
        }
        if (window.AssetDeskGroupUI && createAssetDeskGroup) {
            window.AssetDeskGroupUI.populateGroupSelect(createAssetDeskGroup, Number(asset.home_org_unit_id || 0), asset.desk_group_id || '', createAssetDeskGroupNew);
        }
        createPrinterColorMode.value = asset.printer_color_mode || '';
        createPrinterDuplex.value =
            asset.printer_duplex === null || asset.printer_duplex === undefined ? '' : String(asset.printer_duplex);
        createAssetWorkingToggle.checked = asset.current_condition === 'working';
        createAssetHomeOrg.value = String(asset.home_org_unit_id);
        createAssetCurrentOrg.value = String(asset.current_location_org_unit_id);
        createAssetLifecycle.value = asset.lifecycle_status;
        [createAssetHomeOrg, createAssetCurrentOrg, createAssetLifecycle].forEach((input) => { input.disabled = true; });
        createAssetTitle.textContent = 'Edit Registered Asset';
        submitCreateAssetBtn.textContent = 'Save Changes';
        createAssetMsg.textContent = '';
        updateCreateAssetTypeFields();
        updateCreateAssetConditionLabel();
        createAssetDialog.showModal();
    }

    async function deleteAsset(asset) {
        const confirmed = await window.confirmDialog({
            title: 'Delete Asset',
            message: `Permanently delete asset ${asset.serial_number}? This is only allowed if it has no tickets, maintenance jobs, or operational condition history.`,
            confirmText: 'Delete Asset',
            danger: true
        });
        if (!confirmed) return false;
        try {
            const result = await window.api.post('admin/assets/delete', { asset_id: Number(asset.asset_id) });
            showGlobalNotice(result.message || 'Unused asset deleted.');
            await Promise.all([loadAssets(), loadOverviewMetrics()]);
            return true;
        } catch (error) {
            showGlobalNotice(error.message || 'Unable to delete asset.', false);
            return false;
        }
    }

    function openManageAssetDialog(asset) {
        if (!manageAssetDialog) return;
        manageAssetId.value = asset.asset_id;
        manageAssetSerial.value = `${asset.serial_number} (${asset.type_name})`;
        manageAssetLifecycle.value = asset.lifecycle_status;
        if (manageAssetCondition) manageAssetCondition.value = asset.current_condition || 'working';
        if (manageAssetObservations) manageAssetObservations.value = '';
        if (manageAssetMsg) manageAssetMsg.textContent = '';

        if (manageAssetLocation && cachedOrgUnits.length > 0) {
            manageAssetLocation.innerHTML = cachedOrgUnits.map(u =>
                `<option value="${u.org_unit_id}" ${Number(u.org_unit_id) === Number(asset.current_location_org_unit_id) ? 'selected' : ''}>${escapeHtml(u.unit_name)} (${escapeHtml(({ sub_department: 'Sub-Department', branch: 'Branch', unit: 'Unit' }[u.unit_type] || u.unit_type || 'Facility'))})</option>`
            ).join('');
        }

        manageAssetDialog.showModal();
    }

    if (cancelManageAssetBtn && manageAssetDialog) {
        cancelManageAssetBtn.addEventListener('click', () => manageAssetDialog.close());
    }

    if (manageAssetForm) {
        manageAssetForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const aid = Number(manageAssetId.value);
            const lifecycle = manageAssetLifecycle.value;
            const locationId = Number(manageAssetLocation.value);
            const condition = manageAssetCondition ? manageAssetCondition.value : 'working';
            const observations = manageAssetObservations ? manageAssetObservations.value.trim() : '';

            try {
                const res = await window.api.post('admin/assets/update', {
                    asset_id: aid,
                    lifecycle_status: lifecycle,
                    current_location_org_unit_id: locationId,
                    current_condition: condition,
                    observations: observations
                });

                if (res.status === 'success') {
                    manageAssetDialog.close();
                    showGlobalNotice(res.message || 'Asset updated successfully.');
                    await Promise.all([loadAssets(), loadOverviewMetrics()]);
                } else {
                    if (manageAssetMsg) manageAssetMsg.textContent = res.message || 'Update failed.';
                }
            } catch (err) {
                if (manageAssetMsg) manageAssetMsg.textContent = err.message || 'Network error.';
            }
        });
    }

    // Asset Detail & Audit History Modal
    async function openInspectAssetDialog(assetId) {
        if (!inspectAssetDialog) return;

        inspectedAsset = null;
        inspectedTransfer = null;
        if (transferInspectAssetBtn) transferInspectAssetBtn.disabled = true;
        if (returnInspectAssetBtn) returnInspectAssetBtn.hidden = true;
        [editInspectAssetBtn, manageInspectAssetBtn, deleteInspectAssetBtn].forEach((button) => {
            if (button) button.disabled = true;
        });
        if (modalAssetSerial) modalAssetSerial.textContent = `#${assetId}`;
        if (modalAssetConditionBadge) modalAssetConditionBadge.innerHTML = '';
        if (modalAssetLifecycleBadge) modalAssetLifecycleBadge.innerHTML = '';
        if (modalAssetTypeModel) modalAssetTypeModel.textContent = 'Loading…';
        if (modalAssetBody) modalAssetBody.innerHTML = '<div style="padding: 32px; text-align: center; color: #7a7371;">Loading…</div>';

        inspectAssetDialog.showModal();

        try {
            const res = await window.api.get(`admin/assets/detail?id=${assetId}`);
            if (res.status !== 'success' || !res.asset) {
                if (modalAssetBody) modalAssetBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">${escapeHtml(res.message || 'Asset details not found.')}</div>`;
                return;
            }

            const a = res.asset;
            inspectedAsset = a;
            [editInspectAssetBtn, manageInspectAssetBtn, deleteInspectAssetBtn].forEach((button) => {
                if (button) button.disabled = false;
            });
            const tickets = res.tickets || [];
            const conditionHistory = res.condition_history || [];
            const serviceJobs = res.service_jobs || [];
            const repairHistory = res.repair_history || [];

            if (modalAssetSerial) modalAssetSerial.textContent = a.serial_number;
            if (modalAssetConditionBadge) modalAssetConditionBadge.innerHTML = formatConditionChip(a.current_condition, a.has_open_ticket);
            if (modalAssetLifecycleBadge) modalAssetLifecycleBadge.innerHTML = formatLifecycleChip(a.lifecycle_status);
            if (modalAssetTypeModel) {
                const makeModel = [a.manufacturer, a.model].filter(Boolean).join(' • ') || 'Standard Equipment';
                modalAssetTypeModel.textContent = `${a.type_name}${a.type_code ? ` (${a.type_code})` : ''} • ${makeModel}`;
            }

            const transferResult = await window.api.get(`assets/transfers?asset_id=${encodeURIComponent(assetId)}`);
            if (transferResult.status !== 'success') {
                throw new Error(transferResult.message || 'Unable to load transfer history.');
            }
            inspectedTransfer = transferResult.active_transfer || null;
            if (transferInspectAssetBtn) transferInspectAssetBtn.disabled = Boolean(inspectedTransfer);
            if (returnInspectAssetBtn) returnInspectAssetBtn.hidden = !inspectedTransfer;
            if (deleteInspectAssetBtn && inspectedTransfer) deleteInspectAssetBtn.disabled = true;

            const regDate = a.registered_at ? String(a.registered_at).slice(0, 16).replace('T', ' ') : '—';
            const hardwareSpecs = [
                a.ram_gb ? `RAM ${a.ram_gb} GB` : '',
                a.processor_type ? String(a.processor_type).replace('_', ' ') : '',
                a.storage_type ? String(a.storage_type).toUpperCase() : '',
                a.printer_color_mode ? String(a.printer_color_mode).replace('_', ' and ') : '',
                a.printer_duplex === null || a.printer_duplex === undefined
                    ? ''
                    : (Number(a.printer_duplex) === 1 ? 'Duplex' : 'Single-sided'),
            ].filter(Boolean).join(' • ') || 'Not specified';

            let ticketsHtml = '';
            if (repairHistory.length === 0) {
                ticketsHtml = '<div class="modal-empty-notice">No repair or maintenance history recorded for this equipment unit.</div>';
            } else {
                ticketsHtml = `
                    <div class="modal-table-wrap">
                        <table class="modal-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 110px;">Date</th>
                                    <th style="width: 150px;">Reference</th>
                                    <th style="width: 110px;">Status</th>
                                    <th>Reported Issue &amp; Resolution Notes</th>
                                    <th style="width: 160px;">Technician</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${repairHistory.map(item => {
                    const dateStr = item.resolved_date
                        ? String(item.resolved_date).slice(0, 10)
                        : (item.event_date ? String(item.event_date).slice(0, 10) : '—');
                    const loggedStr = item.logged_date && String(item.logged_date).slice(0, 10) !== dateStr
                        ? `<div style="font-size: 11px; color: #7a7371;">Logged: ${escapeHtml(String(item.logged_date).slice(0, 10))}</div>`
                        : '';
                    const issueText = escapeHtml(item.issue || 'Support / Maintenance');
                    const detailsText = item.problem_details ? `<div style="font-size: 12px; color: #5f5754; margin-top: 2px;">${escapeHtml(item.problem_details)}</div>` : '';
                    const notesText = item.resolution_notes ? `<div style="font-size: 12px; color: #2b2524; margin-top: 4px; padding: 4px 8px; background: #f8f6f4; border-left: 2px solid #982c2b;"><strong>Notes:</strong> ${escapeHtml(item.resolution_notes)}</div>` : '';
                    return `
                                        <tr>
                                            <td style="color: #706a68; vertical-align: top;">${escapeHtml(dateStr)}${loggedStr}</td>
                                            <td style="vertical-align: top;">
                                                <strong class="serial-tag">${escapeHtml(item.reference_number || '—')}</strong>
                                                <div style="font-size: 11px; color: #7a7371;">${item.entry_type === 'maintenance' ? 'Maintenance' : 'Ticket'}</div>
                                            </td>
                                            <td style="vertical-align: top;"><span class="status-badge status-${escapeHtml(item.status)}">${escapeHtml(formatStatusBadgeText(item.status))}</span></td>
                                            <td style="vertical-align: top;"><strong>${issueText}</strong>${detailsText}${notesText}</td>
                                            <td style="vertical-align: top;">${escapeHtml(item.technician_name || 'Unassigned')}</td>
                                        </tr>
                                    `;
                }).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            }

            let condHistoryHtml = '';
            if (conditionHistory.length === 0) {
                condHistoryHtml = '<div class="modal-empty-notice">No condition inspection entries recorded yet.</div>';
            } else {
                condHistoryHtml = `
                    <div class="ticket-events-list">
                        ${conditionHistory.map(ch => {
                    const timeStr = ch.verified_at ? String(ch.verified_at).slice(0, 16).replace('T', ' ') : '—';
                    const verifier = ch.verified_by_name ? escapeHtml(ch.verified_by_name) : 'Authorized Personnel';
                    const method = ch.verification_method ? escapeHtml(formatTitleCase(ch.verification_method)) : 'Manual Audit';
                    return `
                                <div class="ticket-event-row">
                                    <div class="ticket-event-lead">
                                        <span class="ticket-event-dot event-dot-assigned" aria-hidden="true"></span>
                                        <span class="ticket-event-name">${escapeHtml(method)}</span>
                                        <span style="margin-left: 8px;">${formatConditionChip(ch.condition_value)}</span>
                                    </div>
                                    <span class="ticket-event-timestamp">${escapeHtml(timeStr)}</span>
                                    <div class="ticket-event-desc">Verified by <strong>${verifier}</strong>${ch.observations ? `: "${escapeHtml(ch.observations)}"` : ''}</div>
                                </div>
                            `;
                }).join('')}
                    </div>
                `;
            }

            let serviceJobsHtml = '';
            if (serviceJobs.length === 0) {
                serviceJobsHtml = '<div class="modal-empty-notice">No preventive maintenance service jobs logged.</div>';
            } else {
                serviceJobsHtml = `
                    <div class="modal-table-wrap">
                        <table class="modal-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 120px;">Job Reference</th>
                                    <th style="width: 150px;">Service Type</th>
                                    <th style="width: 120px;">Visit Date</th>
                                    <th style="width: 180px;">Facility</th>
                                    <th style="width: 110px;">Status</th>
                                    <th>Observations</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${serviceJobs.map(sj => {
                    const vDate = sj.visit_date ? String(sj.visit_date).slice(0, 10) : '—';
                    return `
                                        <tr>
                                            <td><strong class="serial-tag">JOB-#${sj.job_id}</strong></td>
                                            <td><strong>${escapeHtml(sj.service_name || sj.service_code || 'Service')}</strong></td>
                                            <td>${escapeHtml(vDate)}</td>
                                            <td>${escapeHtml(sj.location_unit_name || 'Operating Facility')}</td>
                                            <td><span class="status-badge status-${escapeHtml(sj.status)}">${escapeHtml(formatStatusBadgeText(sj.status))}</span></td>
                                            <td style="color: #6e6765; max-width: 200px;">${escapeHtml(sj.job_notes || '—')}</td>
                                        </tr>
                                    `;
                }).join('')}
                            </tbody>
                        </table>
                    </div>
                `;
            }

            if (modalAssetBody) {
                modalAssetBody.innerHTML = `
                    <div class="ticket-inspect-grid">
                        <div class="inspect-field">
                            <span class="inspect-field-label">Serial Number</span>
                            <span class="inspect-field-val"><code>${escapeHtml(a.serial_number)}</code></span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Hardware Classification</span>
                            <span class="inspect-field-val">${escapeHtml(a.type_name)}${a.type_code ? ` (${escapeHtml(a.type_code)})` : ''}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Make &amp; Model</span>
                            <span class="inspect-field-val">${escapeHtml([a.manufacturer, a.model].filter(Boolean).join(' ') || 'Standard Railway Specification')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Hardware Specifications</span>
                            <span class="inspect-field-val">${escapeHtml(hardwareSpecs)}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Asset Condition</span>
                            <span class="inspect-field-val">${escapeHtml(a.acquisition_condition === 'brand_new' ? 'Brand New' : (a.acquisition_condition === 'used' ? 'Used' : 'Not recorded'))}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Purchasing Date</span>
                            <span class="inspect-field-val">${escapeHtml(a.purchasing_date ? String(a.purchasing_date).slice(0, 10) : 'N/A')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Warranty Period</span>
                            <span class="inspect-field-val">${escapeHtml(formatWarrantyPeriod(a.warranty_period_months))}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Branch Received Date</span>
                            <span class="inspect-field-val">${escapeHtml(a.branch_received_date ? String(a.branch_received_date).slice(0, 10) : 'N/A')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Warranty Expiry</span>
                            <span class="inspect-field-val">${escapeHtml(a.warranty_expiry_date ? String(a.warranty_expiry_date).slice(0, 10) : 'N/A')}</span>
                        </div>
                        <div class="inspect-field" style="grid-column: 1 / -1;">
                            <span class="inspect-field-label">Remark / Acquisition Source</span>
                            <span class="inspect-field-val">${escapeHtml(a.acquisition_remark || 'Not recorded')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Home Facility</span>
                            <span class="inspect-field-val">${a.home_parent_unit_name ? `${escapeHtml(a.home_parent_unit_name)} / ` : ''}${escapeHtml(a.home_unit_name || a.home_location_name || a.current_location_name || 'Not assigned')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Current Location</span>
                            <span class="inspect-field-val" style="color: var(--slr-maroon-dark); font-weight: 600;">${a.location_parent_unit_name ? `${escapeHtml(a.location_parent_unit_name)} / ` : ''}${escapeHtml(a.current_location_name || a.location_unit_name || 'In Transit')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Inventory Registry Date</span>
                            <span class="inspect-field-val" style="color: #7a7371;">${escapeHtml(regDate)}</span>
                        </div>
                    </div>

                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Repair &amp; Maintenance History</h4>
                            <span class="count-pill">${repairHistory.length}</span>
                        </div>
                        ${ticketsHtml}
                    </div>

                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Condition Verification Log</h4>
                            <span class="count-pill">${conditionHistory.length}</span>
                        </div>
                        ${condHistoryHtml}
                    </div>

                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Preventive Maintenance Servicing</h4>
                            <span class="count-pill">${serviceJobs.length}</span>
                        </div>
                        ${serviceJobsHtml}
                    </div>

                    <div class="ticket-inspect-section">
                        <div class="modal-section-heading">
                            <h4>Transfer History</h4>
                            <span class="count-pill">${(transferResult.history || []).length}</span>
                        </div>
                        ${renderAssetTransferHistory(transferResult.history || [])}
                    </div>
                `;
            }
        } catch (err) {
            if (modalAssetBody) modalAssetBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">Failed to connect to asset service: ${escapeHtml(err.message || 'Unknown error')}</div>`;
        }
    }

    function renderAssetTransferHistory(history) {
            if (history.length === 0) return '<div class="modal-empty-notice">No asset transfers recorded.</div>';
            return `<div class="ticket-events-list">${history.map((transfer) => {
                const date = transfer.transferred_at ? String(transfer.transferred_at).slice(0, 16).replace('T', ' ') : '—';
                const due = transfer.due_date ? ` · Due ${escapeHtml(transfer.due_date)}` : '';
                const returned = transfer.returned_at ? ` · Returned ${escapeHtml(String(transfer.returned_at).slice(0, 16))}` : '';
                const kind = transfer.transfer_type === 'permanent' ? 'Permanent' : 'Temporary';
                const source = [transfer.source_parent_name, transfer.source_unit_name].filter(Boolean).join(' · ');
                const destination = [transfer.destination_parent_name, transfer.destination_unit_name].filter(Boolean).join(' · ');
                return `<div class="ticket-event-row">
                    <div class="ticket-event-lead"><strong>${kind} transfer</strong><span>${escapeHtml(transfer.status)}</span></div>
                    <span class="ticket-event-timestamp">${escapeHtml(date)}</span>
                    <div class="ticket-event-desc">${escapeHtml(source)} to ${escapeHtml(destination)}${due}${returned}
                        · By ${escapeHtml(transfer.transferred_by_name || 'Staff')}
                        ${transfer.returned_by_name ? ` · Return confirmed by ${escapeHtml(transfer.returned_by_name)}` : ''}
                    </div>
                </div>`;
            }).join('')}</div>`;
    }

    if (transferInspectAssetBtn) {
        transferInspectAssetBtn.addEventListener('click', async () => {
            if (!inspectedAsset || inspectedTransfer) return;
            try {
                await window.assetTransferDialog.open(inspectedAsset, async (result) => {
                    if (window.toast) window.toast(result.message || 'Asset transfer recorded.', 'success');
                    inspectAssetDialog.close();
                    await loadAssets();
                });
            } catch (error) {
                if (window.toast) window.toast(error.message || 'Unable to open asset transfer.', 'danger');
            }
        });
    }
    if (returnInspectAssetBtn) {
        returnInspectAssetBtn.addEventListener('click', async () => {
            if (!inspectedTransfer || !inspectedAsset) return;
            try {
                await window.assetTransferDialog.confirmReturn(inspectedTransfer, inspectedAsset, async (result) => {
                    if (window.toast) window.toast(result.message || 'Asset return confirmed.', 'success');
                    inspectAssetDialog.close();
                    await loadAssets();
                });
            } catch (error) {
                if (window.toast) window.toast(error.message || 'Unable to confirm asset return.', 'danger');
            }
        });
    }

    if (editInspectAssetBtn && inspectAssetDialog) {
        editInspectAssetBtn.addEventListener('click', () => {
            if (!inspectedAsset) return;
            const asset = inspectedAsset;
            inspectAssetDialog.close();
            openEditAssetDialog(asset);
        });
    }
    if (manageInspectAssetBtn && inspectAssetDialog) {
        manageInspectAssetBtn.addEventListener('click', () => {
            if (!inspectedAsset) return;
            const asset = inspectedAsset;
            inspectAssetDialog.close();
            openManageAssetDialog(asset);
        });
    }
    if (deleteInspectAssetBtn && inspectAssetDialog) {
        deleteInspectAssetBtn.addEventListener('click', async () => {
            if (!inspectedAsset) return;
            const deleted = await deleteAsset(inspectedAsset);
            if (deleted) inspectAssetDialog.close();
        });
    }

    if (closeInspectAssetBtn && inspectAssetDialog) {
        closeInspectAssetBtn.addEventListener('click', () => inspectAssetDialog.close());
    }
    if (xCloseInspectAssetBtn && inspectAssetDialog) {
        xCloseInspectAssetBtn.addEventListener('click', () => inspectAssetDialog.close());
    }
    if (inspectAssetDialog) {
        inspectAssetDialog.addEventListener('click', (e) => {
            const rect = inspectAssetDialog.getBoundingClientRect();
            const isInDialog = (rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                rect.left <= e.clientX && e.clientX <= rect.left + rect.width);
            if (!isInDialog) {
                inspectAssetDialog.close();
            }
        });
    }

    // Asset Types Loader
    async function loadAssetTypes() {
        try {
            const data = await window.api.get('admin/asset-types');
            if (data.status === 'success' && Array.isArray(data.asset_types)) {
                cachedAssetTypes = data.asset_types;
                if (createAssetType) {
                    createAssetType.innerHTML = '<option value="">-- Choose hardware type --</option>' +
                        cachedAssetTypes.map(t => `<option value="${t.asset_type_id}">${escapeHtml(t.type_name)}${t.type_code ? ` (${escapeHtml(t.type_code)})` : ''}</option>`).join('');
                }
            }
        } catch (err) {
            console.error('Failed to load asset types:', err);
        }
    }

    function updateCreateAssetTypeFields() {
        const typeName = createAssetType.selectedOptions[0]?.textContent.toLowerCase() || '';
        const isComputer = /\b(pc|desktop|laptop|notebook)\b/.test(typeName);
        const isPrinter = typeName.includes('printer');
        createComputerSpecs.hidden = !isComputer;
        createPrinterSpecs.hidden = !isPrinter;
        [createAssetRam, createAssetProcessor].forEach((input) => {
            if (!input) return;
            input.required = isComputer;
            if (!isComputer) input.value = '';
        });
        if (!isComputer) {
            if (createAssetRamDdr) createAssetRamDdr.value = '';
            if (createAssetProcessorGen) createAssetProcessorGen.value = '';
        }
        if (window.AssetSpecsUI && createAssetStorageList) {
            window.AssetSpecsUI.setStorageRequired(createAssetStorageList, isComputer);
        }
        [createPrinterColorMode, createPrinterDuplex].forEach((input) => {
            input.required = isPrinter;
            if (!isPrinter) input.value = '';
        });
    }

    function updateCreateAssetConditionLabel() {
        document.querySelector('#create-asset-condition-label').textContent =
            createAssetWorkingToggle.checked ? 'Working' : 'Not working';
    }

    function updateAdminAcquisitionRequirements() {
        const isBrandNew = !createAssetAcquisitionCondition || createAssetAcquisitionCondition.value === 'brand_new';
        if (createAssetPurchasingDate) createAssetPurchasingDate.required = isBrandNew;
        if (createAssetWarrantyPeriodValue) createAssetWarrantyPeriodValue.required = isBrandNew;
        if (createAssetPurchasingReq) createAssetPurchasingReq.hidden = !isBrandNew;
        if (createAssetWarrantyReq) createAssetWarrantyReq.hidden = !isBrandNew;
    }

    function updateAdminWarrantyPreview() {
        if (!createAssetWarrantyExpiryDisplay) return;
        const computed = computeWarrantyExpiryDate(
            createAssetPurchasingDate ? createAssetPurchasingDate.value : '',
            createAssetBranchReceivedDate ? createAssetBranchReceivedDate.value : '',
            createAssetWarrantyPeriodValue ? createAssetWarrantyPeriodValue.value : '',
            createAssetWarrantyPeriodUnit ? createAssetWarrantyPeriodUnit.value : 'years'
        );
        createAssetWarrantyExpiryDisplay.value = computed || 'N/A';
    }

    function openCreateAssetModal({ initialSerial = '', defaultOrgUnitId = '', returnToServiceJob = false } = {}) {
        editingAssetId = null;
        editingAssetCondition = null;
        returnCreatedAssetToServiceJob = Boolean(returnToServiceJob);
        if (createAssetForm) createAssetForm.reset();
        if (createAssetAcquisitionCondition) createAssetAcquisitionCondition.value = 'brand_new';
        if (createAssetWarrantyPeriodUnit) createAssetWarrantyPeriodUnit.value = 'years';
        [createAssetHomeOrg, createAssetCurrentOrg, createAssetLifecycle].forEach((input) => { input.disabled = false; });
        if (createAssetSerial && initialSerial) {
            createAssetSerial.value = initialSerial;
        }
        if (defaultOrgUnitId) {
            const orgVal = String(defaultOrgUnitId);
            if (createAssetHomeOrg && Array.from(createAssetHomeOrg.options).some(opt => opt.value === orgVal)) {
                createAssetHomeOrg.value = orgVal;
            }
            if (createAssetCurrentOrg && Array.from(createAssetCurrentOrg.options).some(opt => opt.value === orgVal)) {
                createAssetCurrentOrg.value = orgVal;
            }
        }
        createAssetTitle.textContent = 'Register New Hardware Asset';
        submitCreateAssetBtn.textContent = 'Register Asset';
        if (window.AssetSpecsUI && createAssetStorageList) {
            window.AssetSpecsUI.mountStorageList(createAssetStorageList, [], false);
        }
        if (window.AssetDeskGroupUI && createAssetDeskGroup) {
            window.AssetDeskGroupUI.populateGroupSelect(createAssetDeskGroup, Number(createAssetHomeOrg?.value || 0), '', createAssetDeskGroupNew);
        }
        updateCreateAssetTypeFields();
        updateCreateAssetConditionLabel();
        updateAdminAcquisitionRequirements();
        updateAdminWarrantyPreview();
        if (createAssetMsg) createAssetMsg.textContent = '';
        if (createAssetDialog) createAssetDialog.showModal();
    }

    // Create Asset Modal Triggers
    if (openCreateAssetBtn) {
        openCreateAssetBtn.addEventListener('click', () => openCreateAssetModal());
    }
    if (createAssetType) createAssetType.addEventListener('change', updateCreateAssetTypeFields);
    if (createAssetWorkingToggle) createAssetWorkingToggle.addEventListener('change', updateCreateAssetConditionLabel);
    if (createAssetAcquisitionCondition) {
        createAssetAcquisitionCondition.addEventListener('change', () => {
            updateAdminAcquisitionRequirements();
            updateAdminWarrantyPreview();
        });
    }
    [createAssetPurchasingDate, createAssetBranchReceivedDate, createAssetWarrantyPeriodValue, createAssetWarrantyPeriodUnit]
        .filter(Boolean)
        .forEach((el) => {
            el.addEventListener('input', updateAdminWarrantyPreview);
            el.addEventListener('change', updateAdminWarrantyPreview);
        });

    if (cancelCreateAssetBtn && createAssetDialog) {
        cancelCreateAssetBtn.addEventListener('click', () => {
            editingAssetId = null;
            editingAssetCondition = null;
            returnCreatedAssetToServiceJob = false;
            [createAssetHomeOrg, createAssetCurrentOrg, createAssetLifecycle].forEach((input) => { input.disabled = false; });
            createAssetDialog.close();
        });
    }

    if (createAssetForm) {
        createAssetForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!createAssetForm.reportValidity()) return;
            const serial = createAssetSerial.value.trim();
            const typeId = Number(createAssetType.value);
            const make = createAssetMake ? createAssetMake.value.trim() : '';
            const model = createAssetModel ? createAssetModel.value.trim() : '';
            const homeOrgId = Number(createAssetHomeOrg.value);
            const currentOrgId = Number(createAssetCurrentOrg.value);
            const lifecycle = createAssetLifecycle.value;
            if (createAssetPhoto.files[0]?.size > 2 * 1024 * 1024) {
                if (createAssetMsg) createAssetMsg.textContent = 'Asset photos must be no larger than 2 MB.';
                createAssetPhoto.focus();
                return;
            }
            const condition = editingAssetId !== null
                && createAssetWorkingToggle.checked === (editingAssetCondition === 'working')
                ? editingAssetCondition
                : (createAssetWorkingToggle.checked ? 'working' : 'faulty');

            if (!serial) {
                if (createAssetMsg) createAssetMsg.textContent = 'Hardware serial number is required.';
                return;
            }
            if (!typeId) {
                if (createAssetMsg) createAssetMsg.textContent = 'Please choose an asset type.';
                return;
            }
            if (!homeOrgId || !currentOrgId) {
                if (createAssetMsg) createAssetMsg.textContent = 'Please specify both home and current operating facilities.';
                return;
            }

            try {
                const warrantyMonths = normalizeWarrantyMonths(
                    createAssetWarrantyPeriodValue ? createAssetWarrantyPeriodValue.value : '',
                    createAssetWarrantyPeriodUnit ? createAssetWarrantyPeriodUnit.value : 'years'
                );
                    const storageDrives = (window.AssetSpecsUI && createAssetStorageList && !createComputerSpecs.hidden)
                        ? window.AssetSpecsUI.readStorageDrives(createAssetStorageList)
                        : [];
                    const deskGroupVal = createAssetDeskGroup ? createAssetDeskGroup.value : '';
                    const payload = {
                    serial_number: serial,
                    asset_type_id: typeId,
                    manufacturer: make,
                    model: model,
                    home_org_unit_id: homeOrgId,
                    current_location_org_unit_id: currentOrgId,
                    lifecycle_status: lifecycle,
                    current_condition: condition,
                    acquisition_condition: createAssetAcquisitionCondition ? createAssetAcquisitionCondition.value : 'brand_new',
                    acquisition_remark: createAssetAcquisitionRemark ? (createAssetAcquisitionRemark.value.trim() || null) : null,
                    purchasing_date: createAssetPurchasingDate ? (createAssetPurchasingDate.value || null) : null,
                    warranty_period_months: warrantyMonths,
                    warranty_period_value: createAssetWarrantyPeriodValue ? (createAssetWarrantyPeriodValue.value || null) : null,
                    warranty_period_unit: createAssetWarrantyPeriodUnit ? createAssetWarrantyPeriodUnit.value : 'years',
                    branch_received_date: createAssetBranchReceivedDate ? (createAssetBranchReceivedDate.value || null) : null,
                    ram_gb: createAssetRam.value || null,
                    ram_ddr: createAssetRamDdr ? (createAssetRamDdr.value || null) : null,
                    processor_type: createAssetProcessor.value || null,
                    processor_generation: createAssetProcessorGen ? (createAssetProcessorGen.value.trim() || null) : null,
                    storage_type: storageDrives[0]?.storage_type || null,
                    storage_drives: storageDrives.length ? JSON.stringify(storageDrives) : null,
                    desk_group_id: (deskGroupVal && deskGroupVal !== '__new__') ? deskGroupVal : null,
                    desk_group_name: (deskGroupVal === '__new__' && createAssetDeskGroupNew) ? (createAssetDeskGroupNew.value.trim() || null) : null,
                    printer_color_mode: createPrinterColorMode.value || null,
                    printer_duplex: createPrinterDuplex.value || null
                };
                const formData = new FormData();
                Object.entries(payload).forEach(([key, value]) => {
                    if (value !== null) formData.append(key, String(value));
                });
                if (createAssetPhoto.files[0]) formData.append('asset_photo', createAssetPhoto.files[0]);
                if (editingAssetId !== null) formData.append('asset_id', String(editingAssetId));
                const res = editingAssetId !== null
                    ? await window.api.postForm('admin/assets/update-details', formData)
                    : await window.api.postForm('admin/assets', formData);

                if (res.status === 'success') {
                    const shouldAttachToJob = returnCreatedAssetToServiceJob;
                    returnCreatedAssetToServiceJob = false;
                    createAssetDialog.close();
                    editingAssetId = null;
                    editingAssetCondition = null;
                    [createAssetHomeOrg, createAssetCurrentOrg, createAssetLifecycle].forEach((input) => { input.disabled = false; });
                    showGlobalNotice(res.message || 'Hardware asset registered successfully.');
                    if (shouldAttachToJob && typeof selectJobAsset === 'function') {
                        const createdAsset = res.asset || {
                            asset_id: res.asset_id,
                            serial_number: serial,
                            type_name: createAssetType.selectedOptions[0]?.textContent || 'Equipment',
                            model: model
                        };
                        selectJobAsset(createdAsset);
                    }
                    await Promise.all([loadAssets(), loadOverviewMetrics()]);
                } else {
                    if (createAssetMsg) createAssetMsg.textContent = res.message || 'Registration failed.';
                }
            } catch (err) {
                if (createAssetMsg) createAssetMsg.textContent = err.message || 'Network error.';
            }
        });
    }


    // -------------------------------------------------------------------------
    // Preventive Maintenance Visits & Operational Dossier
    // -------------------------------------------------------------------------
    async function loadMaintenanceVisits(keepPage = false) {
        if (!maintenanceTbody) return;
        if (keepPage !== true) maintenancePage = 0;
        if (maintenancePageSummary) maintenancePageSummary.textContent = 'Loading…';
        maintenanceTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #7a7371; padding: 24px;">Loading…</td></tr>';

        const status = maintStatusFilter ? maintStatusFilter.value : 'all';
        const facility = maintFacilityFilter ? maintFacilityFilter.value : 'all';
        const search = maintSearchInput ? maintSearchInput.value.trim() : '';

        const queryParams = new URLSearchParams();
        if (status && status !== 'all') queryParams.set('status', status);
        if (facility && facility !== 'all') queryParams.set('org_unit_id', facility);
        if (search) queryParams.set('search', search);
        queryParams.set('limit', String(pageSize));
        queryParams.set('offset', String(maintenancePage * pageSize));

        const url = 'admin/maintenance' + (queryParams.toString() ? '?' + queryParams.toString() : '');

        try {
            const data = await window.api.get(url);
            if (data.status === 'success') {
                const visits = data.maintenance_visits || [];
                maintenanceTotal = Number(data.total) || 0;
                updateAdminPagination(maintenancePageSummary, maintenancePagePrev, maintenancePageNext, maintenancePage, maintenanceTotal);
                renderMaintenance(visits);

                // Update KPI metrics strip
                if (data.kpi_summary) {
                    if (maintKpiTotal) maintKpiTotal.textContent = data.kpi_summary.total_visits || 0;
                    if (maintKpiScheduled) maintKpiScheduled.textContent = data.kpi_summary.scheduled_count || 0;
                    if (maintKpiProgress) maintKpiProgress.textContent = data.kpi_summary.in_progress_count || 0;
                    if (maintKpiCompleted) maintKpiCompleted.textContent = data.kpi_summary.completed_count || 0;
                    if (maintKpiJobs) maintKpiJobs.textContent = data.kpi_summary.total_jobs_serviced || 0;
                }
            } else {
                maintenanceTotal = 0;
                updateAdminPagination(maintenancePageSummary, maintenancePagePrev, maintenancePageNext, maintenancePage, maintenanceTotal);
                if (maintenancePageSummary) maintenancePageSummary.textContent = 'Visits could not be loaded.';
                maintenanceTbody.innerHTML = `<tr><td colspan="9" style="text-align: center; padding: 20px;">${escapeHtml(data.message || 'Unable to load visits.')}</td></tr>`;
            }
        } catch (err) {
            maintenanceTotal = 0;
            updateAdminPagination(maintenancePageSummary, maintenancePagePrev, maintenancePageNext, maintenancePage, maintenanceTotal);
            if (maintenancePageSummary) maintenancePageSummary.textContent = 'Visits could not be loaded.';
            maintenanceTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #8c2a2a; padding: 20px;">Failed to load scheduled visits.</td></tr>';
        }
    }

    function renderMaintenance(visits) {
        if (!maintenanceTbody) return;
        if (visits.length === 0) {
            maintenanceTbody.innerHTML = '<tr><td colspan="9" style="text-align: center; color: #7a7371; padding: 32px;">No maintenance visits matching criteria.</td></tr>';
            return;
        }

        maintenanceTbody.innerHTML = visits.map((v) => {
            const jobsCount = parseInt(v.service_jobs_count, 10) || 0;
            const attendees = v.attendees_names ? escapeHtml(v.attendees_names) : '<span style="color: #9d9d9d;">None</span>';
            const vStatus = v.status || 'scheduled';
            return `
                <tr data-visit-id="${v.visit_id}">
                    <td><span class="serial-tag">VISIT-#${v.visit_id}</span></td>
                    <td><strong>${escapeHtml(v.visit_date)}</strong></td>
                    <td>${escapeHtml(v.location_unit_name)}</td>
                    <td><span class="status-badge status-${escapeHtml(vStatus)}">${escapeHtml(formatStatusBadgeText(vStatus))}</span></td>
                    <td>${escapeHtml(v.scheduled_by_name || 'Admin')}</td>
                    <td>${attendees}</td>
                    <td><span style="font-weight: 600; color: #2b2524;">${jobsCount} job(s)</span></td>
                    <td style="font-size: 12px; color: #6e6765; max-width: 250px;">${escapeHtml(v.notes || '—')}</td>
                    <td class="col-actions">
                        <button type="button" class="btn-table-action btn-inspect-visit" data-visit-id="${v.visit_id}" title="Inspect Visit Dossier">
                            <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M10 12a2 2 0 100-4 2 2 0 000 4z" />
                                <path fill-rule="evenodd" d="M.458 10C1.732 5.943 5.522 3 10 3s8.268 2.943 9.542 7c-1.274 4.057-5.064 7-9.542 7S1.732 14.057.458 10zM14 10a4 4 0 11-8 0 4 4 0 018 0z" clip-rule="evenodd" />
                            </svg>
                            View Dossier
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    // Inspect Maintenance Visit Dossier (SRS §3.2, §4.4)
    async function openInspectMaintenanceDialog(visitId) {
        if (!inspectVisitDialog) return;
        activeViewingVisitId = visitId;
        cachedActiveVisitDetail = null;

        if (modalVisitRef) modalVisitRef.textContent = `VISIT-#${visitId}`;
        if (modalVisitStatusBadge) modalVisitStatusBadge.innerHTML = '';
        if (modalVisitSubtitle) modalVisitSubtitle.textContent = 'Loading visit details…';
        if (modalVisitBody) modalVisitBody.innerHTML = '<div style="padding: 32px; text-align: center; color: #7a7371;">Loading maintenance visit dossier &amp; service records…</div>';
        if (openCancelVisitBtn) openCancelVisitBtn.style.display = 'none';

        inspectVisitDialog.showModal();

        try {
            const res = await window.api.get(`admin/maintenance/detail?id=${visitId}`);
            if (res.status !== 'success' || !res.visit) {
                if (modalVisitBody) modalVisitBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">${escapeHtml(res.message || 'Maintenance visit details not found.')}</div>`;
                return;
            }

            const v = res.visit;
            const attendees = res.attendees || [];
            const serviceJobs = res.service_jobs || [];
            const linkedTickets = res.linked_tickets || [];
            cachedActiveVisitDetail = res;

            if (modalVisitRef) modalVisitRef.textContent = `VISIT-#${v.visit_id}`;
            const vStatus = v.status || 'scheduled';
            if (modalVisitStatusBadge) modalVisitStatusBadge.innerHTML = `<span class="status-badge status-${escapeHtml(vStatus)}">${escapeHtml(formatStatusBadgeText(vStatus))}</span>`;
            if (modalVisitSubtitle) modalVisitSubtitle.textContent = `${v.location_unit_name || ''} (${v.location_unit_type || 'Facility'}) — Scheduled: ${v.visit_date || ''}`;

            // Toggle cancel button: only available when visit is in 'scheduled' status
            if (openCancelVisitBtn) {
                if (vStatus === 'scheduled') {
                    openCancelVisitBtn.style.display = 'inline-block';
                } else {
                    openCancelVisitBtn.style.display = 'none';
                }
            }

            // Build Clean & Uncluttered Dossier Body
            let bodyHtml = `
                <div class="maint-dossier-grid">
                    <!-- Key Properties 2x2 Grid -->
                    <div class="ticket-inspect-grid">
                        <div class="inspect-field">
                            <span class="inspect-field-label">Supervising Administrator</span>
                            <span class="inspect-field-val">${escapeHtml(v.scheduled_by_name || 'ICT Administrator')}</span>
                        </div>
                        <div class="inspect-field">
                            <span class="inspect-field-label">Actual Execution</span>
                            <span class="inspect-field-val">${escapeHtml(v.actual_start_at ? v.actual_start_at + (v.actual_end_at ? ' to ' + v.actual_end_at : ' (In-Progress)') : 'Logged during on-site deployment')}</span>
                        </div>
                        <div class="inspect-field" style="grid-column: 1 / -1;">
                            <span class="inspect-field-label">Attending Technician Squad</span>
                            <div class="maint-squad-line">
                                ${attendees.length === 0 ? '<span class="inspect-muted">Squad deployment logged on-site</span>' : attendees.map(a => `
                                    <span class="maint-squad-tag">
                                        <strong>${escapeHtml(a.full_name)}</strong> <span class="inspect-muted">(${escapeHtml(a.org_unit_name || 'HQ')})</span>
                                    </span>
                                `).join('')}
                            </div>
                        </div>
                    </div>

                    <!-- Scope and Special Instructions -->
                    ${v.notes ? `
                        <div class="ticket-inspect-section">
                            <h3 class="ticket-inspect-section-title">Scope &amp; Special Instructions</h3>
                            <div class="ticket-inspect-text-box">${escapeHtml(v.notes)}</div>
                        </div>
                    ` : ''}

                    <!-- Serviced Assets & Job Matrix (SRS §3.2 Steps 3-10, §4.4) -->
                    <div class="ticket-inspect-section">
                        <div class="maint-section-header">
                            <div class="maint-section-header-left">
                                <h3 class="ticket-inspect-section-title">Hardware Inspection &amp; Servicing Records</h3>
                                <span class="count-pill">${serviceJobs.length}</span>
                            </div>
                            ${v.status !== 'completed' ? '<button type="button" class="btn-action-outline btn-sm" id="open-add-job-btn">+ Add Service Job</button>' : ''}
                        </div>
                        ${serviceJobs.length === 0 ? `
                            <p style="font-size: 13px; color: #7a7371; margin: 0 0 4px 0; font-style: italic;">No equipment service jobs logged yet under this visit. You can pre-assign or record a job using the button above.</p>
                        ` : `
                            <div class="admin-table-container">
                                <table class="admin-data-table" style="font-size: 13px;">
                                    <thead>
                                        <tr>
                                            <th style="width: 105px;">Job Ref</th>
                                            <th>Asset Serial / Type</th>
                                            <th>Section / Room</th>
                                            <th>Services Performed</th>
                                            <th>Verified Condition</th>
                                            <th>Technician Observations</th>
                                            <th class="col-actions">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${serviceJobs.map(sj => {
                const condBadge = sj.verified_condition ? formatConditionChip(sj.verified_condition) : formatConditionChip(sj.current_condition);
                return `
                                                <tr>
                                                    <td><strong>${escapeHtml(sj.job_number || 'JOB-#' + sj.job_id)}</strong></td>
                                                    <td>
                                                        <div style="font-weight: 700; color: #1a1615;"><code>${escapeHtml(sj.serial_number)}</code></div>
                                                        <div style="font-size: 11px; color: #7a7371;">${escapeHtml(sj.asset_type_name || '')} &bull; ${escapeHtml(sj.model || '')}</div>
                                                    </td>
                                                    <td>${escapeHtml(sj.section_unit_name || 'General')}</td>
                                                    <td>${escapeHtml(sj.service_types || 'Routine Servicing')}</td>
                                                    <td>${condBadge}</td>
                                                    <td style="max-width: 250px; font-size: 12px; color: #524b48;">${escapeHtml(sj.comments || sj.condition_observations || '—')}</td>
                                                    <td class="col-actions">
                                                        <button type="button" class="btn-table-action btn-delete-job" data-job-id="${sj.job_id}" style="color: #c62828; font-size: 11px;">Remove</button>
                                                    </td>
                                                </tr>
                                            `;
            }).join('')}
                                    </tbody>
                                </table>
                            </div>
                        `}
                    </div>

                    <!-- Linked Follow-up Support Tickets (SRS §3.2 Step 11, §4.4) -->
                    ${linkedTickets.length > 0 ? `
                        <div class="ticket-inspect-section">
                            <div class="maint-section-header">
                                <div class="maint-section-header-left">
                                    <h3 class="ticket-inspect-section-title" style="color: var(--slr-maroon);">Linked Follow-up Support Tickets</h3>
                                    <span class="count-pill" style="background: #fbeae8; color: var(--slr-maroon);">${linkedTickets.length}</span>
                                </div>
                            </div>
                            <div class="maint-ticket-alerts-list">
                                ${linkedTickets.map(t => `
                                    <div class="maint-ticket-alert-card">
                                        <div class="maint-ticket-alert-info">
                                            <span style="font-weight: 700; color: var(--slr-maroon); font-size: 13px;">${escapeHtml(t.ticket_number)} &bull; Asset Serial: ${escapeHtml(t.asset_serial_number || '—')}</span>
                                            <span style="font-size: 12px; color: #444;">${escapeHtml(t.manual_problem_description || t.problem_details || 'Defect logged during maintenance visit')}</span>
                                            <span style="font-size: 11px; color: #7a7371;">Reported for: ${escapeHtml(t.affected_worker_name || 'Operating Staff')} | Logged: ${escapeHtml(t.created_at || '-')}</span>
                                        </div>
                                        <span class="status-badge status-${escapeHtml(t.status)}">${escapeHtml(formatStatusBadgeText(t.status))}</span>
                                    </div>
                                `).join('')}
                            </div>
                        </div>
                    ` : `
                        <div class="maint-clean-status-note">
                            <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true">
                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                            </svg>
                            <span>No unresolved equipment defects or emergency incident tickets were escalated for this maintenance visit.</span>
                        </div>
                    `}
                </div>
            `;

            if (modalVisitBody) modalVisitBody.innerHTML = bodyHtml;

            // Render printable report DOM
            renderPrintableReport(res);

        } catch (err) {
            if (modalVisitBody) modalVisitBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">Error loading visit dossier: ${escapeHtml(err.message || 'Unknown network error')}</div>`;
        }
    }

    // Official Printable Inspection Report Generator (SRS §3.2 Step 14, §4.4, §4.8)
    function renderPrintableReport(detail) {
        if (!printableMaintenanceReport) return;
        const v = detail.visit || {};
        const attendees = detail.attendees || [];
        const serviceJobs = detail.service_jobs || [];
        const linkedTickets = detail.linked_tickets || [];

        const deviceCount = serviceJobs.length;
        const deviceSummaryText = deviceCount === 1 ? '1 Device Serviced' : `${deviceCount} Devices Serviced`;
        const ticketCount = linkedTickets.length;
        const ticketSummaryText = ticketCount === 1 ? '1 Escalation' : `${ticketCount} Escalations`;

        // Format generation timestamp for audit trail
        const now = new Date();
        const genDate = now.toLocaleDateString('en-GB', { year: 'numeric', month: 'short', day: '2-digit' });
        const genTime = now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

        const printHtml = `
            <div class="report-print-sheet">
                <!-- Header -->
                <header class="report-gov-header">
                    <img src="img/slr_logo_transparent.png" alt="Sri Lanka Railways Official Crest" class="report-crest-logo">
                    <div class="report-gov-title">Sri Lanka Railways</div>
                    <div class="report-doc-title">Maintenance Inspection Report</div>
                    <div class="report-livery-rule" aria-hidden="true"></div>

                    <!-- Reference Bar -->
                    <div class="report-gov-ref-strip">
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Visit Ref</span>
                            <span class="report-ref-val">VISIT-#${escapeHtml(String(v.visit_id || '—'))}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Scheduled Date</span>
                            <span class="report-ref-val">${escapeHtml(v.visit_date || '—')}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Facility</span>
                            <span class="report-ref-val">${escapeHtml(v.location_unit_name || '—')}</span>
                        </div>
                        <div class="report-ref-cell report-ref-status-cell">
                            <span class="report-ref-label">Status</span>
                            <span class="report-status-badge status-${escapeHtml(String(v.status || '').toLowerCase())}">
                                ${escapeHtml(formatStatusBadgeText(v.status || 'SCHEDULED'))}
                            </span>
                        </div>
                    </div>
                </header>

                <!-- Section 1: Facility & Visit Details -->
                <section class="report-section">
                    <div class="report-section-heading">
                        <span>1. Facility &amp; Visit Details</span>
                    </div>
                    <table class="report-meta-table">
                        <tbody>
                            <tr>
                                <td class="report-meta-label">Facility:</td>
                                <td class="report-meta-val"><strong>${escapeHtml(v.location_unit_name || '—')}</strong> <span class="report-meta-muted">(${escapeHtml(v.location_unit_type || 'Unit')})</span></td>
                                <td class="report-meta-label">Scheduled Date:</td>
                                <td class="report-meta-val">${escapeHtml(v.visit_date || '—')}</td>
                            </tr>
                            <tr>
                                <td class="report-meta-label">Scheduled By:</td>
                                <td class="report-meta-val">${escapeHtml(v.scheduled_by_name || '—')}</td>
                                <td class="report-meta-label">Execution Time:</td>
                                <td class="report-meta-val">${escapeHtml(v.actual_start_at ? v.actual_start_at + (v.actual_end_at ? ' to ' + v.actual_end_at : ' (In Progress)') : '—')}</td>
                            </tr>
                            <tr>
                                <td class="report-meta-label">Technicians:</td>
                                <td colspan="3" class="report-meta-val">${attendees.length > 0 ? attendees.map(a => `<strong>${escapeHtml(a.full_name)}</strong> <span class="report-meta-muted">(${escapeHtml(a.role_code || 'Technician')})</span>`).join(', ') : '—'}</td>
                            </tr>
                            <tr>
                                <td class="report-meta-label">Notes:</td>
                                <td colspan="3" class="report-meta-val">${escapeHtml(v.notes || 'Routine maintenance')}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <!-- Section 2: Service Jobs -->
                <section class="report-section">
                    <div class="report-section-heading">
                        <span>2. Service Jobs</span>
                        <span class="report-heading-sub">${escapeHtml(deviceSummaryText)}</span>
                    </div>
                    ${serviceJobs.length === 0 ? `
                        <div class="report-empty-notice">No service jobs recorded.</div>
                    ` : `
                        <table class="report-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 28px; text-align: center;">#</th>
                                    <th style="width: 105px;">Job Ref</th>
                                    <th style="width: 175px;">Asset Serial &amp; Model</th>
                                    <th style="width: 105px;">Section / Room</th>
                                    <th style="width: 120px;">Services</th>
                                    <th style="width: 90px;">Condition</th>
                                    <th>Observations</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${serviceJobs.map((sj, idx) => `
                                    <tr>
                                        <td style="text-align: center; color: #777;">${idx + 1}</td>
                                        <td style="white-space: nowrap;"><strong>${escapeHtml(sj.job_number || 'JOB-' + sj.job_id)}</strong></td>
                                        <td>
                                            <div style="font-weight: 700; color: #111827;">${escapeHtml(sj.serial_number)}</div>
                                            <div class="report-sub-text">${escapeHtml(sj.asset_type_name || '')} &bull; ${escapeHtml(sj.model || '—')}</div>
                                        </td>
                                        <td>${escapeHtml(sj.section_unit_name || '—')}</td>
                                        <td>${escapeHtml(sj.service_types || 'Routine Servicing')}</td>
                                        <td>
                                            <span class="report-cond-badge cond-${escapeHtml((sj.verified_condition || sj.current_condition || 'WORKING').toLowerCase())}">
                                                ${escapeHtml(formatTitleCase(sj.verified_condition || sj.current_condition || 'WORKING'))}
                                            </span>
                                        </td>
                                        <td>${escapeHtml(sj.comments || sj.condition_observations || 'Completed')}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    `}
                </section>

                <!-- Section 3: Defects & Escalated Tickets -->
                <section class="report-section">
                    <div class="report-section-heading">
                        <span>3. Defects &amp; Escalated Tickets</span>
                        <span class="report-heading-sub">${escapeHtml(ticketSummaryText)}</span>
                    </div>
                    ${linkedTickets.length === 0 ? `
                        <div class="report-empty-notice report-audit-pass">
                            <span class="report-check-badge">&#10003;</span>
                            <span>No defects or escalated tickets.</span>
                        </div>
                    ` : `
                        <table class="report-data-table">
                            <thead>
                                <tr>
                                    <th style="width: 105px;">Ticket No</th>
                                    <th style="width: 130px;">Asset Serial</th>
                                    <th>Reported Problem</th>
                                    <th style="width: 120px;">Affected Staff</th>
                                    <th style="width: 90px;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${linkedTickets.map(t => `
                                    <tr>
                                        <td><strong>${escapeHtml(t.ticket_number)}</strong></td>
                                        <td>${escapeHtml(t.asset_serial_number || '—')}</td>
                                        <td>${escapeHtml(t.manual_problem_description || t.problem_details || '—')}</td>
                                        <td>${escapeHtml(t.affected_worker_name || '—')}</td>
                                        <td>
                                            <span class="report-cond-badge cond-${escapeHtml((t.status || '').toLowerCase())}">
                                                ${escapeHtml(formatStatusBadgeText(t.status || ''))}
                                            </span>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    `}
                </section>

                <!-- Section 4: Sign-off -->
                <section class="report-section report-signoff-section">
                    <div class="report-section-heading">
                        <span>4. Sign-off</span>
                    </div>
                    <div class="report-signoff-grid">
                        <div class="report-signoff-card">
                            <div class="report-signoff-role">Lead Technician</div>
                            <div class="report-signoff-fields">
                                <div class="report-field-row">
                                    <span class="field-label">Signature:</span>
                                    <span class="field-line"></span>
                                </div>
                                <div class="report-field-row">
                                    <span class="field-label">Full Name:</span>
                                    <span class="field-line field-printed-val">${attendees.length > 0 ? escapeHtml(attendees[0].full_name) : ''}</span>
                                </div>
                                <div class="report-field-row">
                                    <span class="field-label">Designation:</span>
                                    <span class="field-line field-printed-val">${attendees.length > 0 ? escapeHtml(attendees[0].role_code || 'Technician') : 'Technician'}</span>
                                </div>
                                <div class="report-field-row">
                                    <span class="field-label">Date:</span>
                                    <span class="field-line field-printed-val">${escapeHtml(v.visit_date || '')}</span>
                                </div>
                            </div>
                        </div>

                        <div class="report-signoff-card">
                            <div class="report-signoff-role">Facility Officer (AO / BO)</div>
                            <div class="report-signoff-fields">
                                <div class="report-field-row">
                                    <span class="field-label">Signature:</span>
                                    <span class="field-line"></span>
                                </div>
                                <div class="report-field-row">
                                    <span class="field-label">Full Name:</span>
                                    <span class="field-line"></span>
                                </div>
                                <div class="report-field-row">
                                    <span class="field-label">Designation:</span>
                                    <span class="field-line field-printed-val">AO / BO</span>
                                </div>
                                <div class="report-field-row">
                                    <span class="field-label">Date &amp; Stamp:</span>
                                    <span class="field-line"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <footer class="report-footer">
                    <div>Sri Lanka Railways · Maintenance Inspection Report</div>
                    <div>Printed ${escapeHtml(genDate)} ${escapeHtml(genTime)} · VISIT-#${escapeHtml(String(v.visit_id || '—'))}</div>
                </footer>
            </div>
        `;

        printableMaintenanceReport.innerHTML = printHtml;
    }

    async function loadOrgUnits() {
        try {
            const data = await window.api.get('admin/org-units');
            if (data.status === 'success' && Array.isArray(data.org_units)) {
                cachedOrgUnits = data.org_units;
                const optionsHtml = cachedOrgUnits.map((u) => {
                    const label = u.parent_unit_name ? `${u.parent_unit_name} / ${u.unit_name}` : u.unit_name;
                    return `<option value="${u.org_unit_id}">${escapeHtml(label)} (${escapeHtml(u.unit_type)})</option>`;
                }).join('');
                if (techUnitFilter) {
                    techUnitFilter.innerHTML = '<option value="all">All Facilities</option>' + optionsHtml;
                }
                if (visitOrgUnitSelect) {
                    visitOrgUnitSelect.innerHTML = '<option value="">-- Select an operating unit --</option>' + optionsHtml;
                }
                if (editVisitOrgUnitSelect) {
                    editVisitOrgUnitSelect.innerHTML = '<option value="">-- Select an operating unit --</option>' + optionsHtml;
                }
                if (maintFacilityFilter) {
                    maintFacilityFilter.innerHTML = '<option value="all">All Operating Facilities</option>' + optionsHtml;
                }
                if (userOrgUnit && userOrgUnit.tagName === 'SELECT') {
                    userOrgUnit.innerHTML = '<option value="">-- Choose operating facility --</option>' + optionsHtml;
                }
                if (editUserOrgUnit && editUserOrgUnit.tagName === 'SELECT') {
                    editUserOrgUnit.innerHTML = optionsHtml;
                }
                if (manageAssetLocation) {
                    manageAssetLocation.innerHTML = optionsHtml;
                }
                if (createAssetHomeOrg) {
                    createAssetHomeOrg.innerHTML = '<option value="">-- Choose home facility --</option>' + optionsHtml;
                }
                if (createAssetCurrentOrg) {
                    createAssetCurrentOrg.innerHTML = '<option value="">-- Choose current facility --</option>' + optionsHtml;
                }
            }
        } catch (err) {
            console.error('Failed to load org units:', err);
        }
    }

    // Maintenance Service Types Loader
    async function loadServiceTypes() {
        if (cachedServiceTypes.length > 0) return;
        try {
            const res = await window.api.get('admin/service-types');
            if (res.status === 'success' && Array.isArray(res.service_types)) {
                cachedServiceTypes = res.service_types;
                if (jobServiceTypesCheckboxes) {
                    jobServiceTypesCheckboxes.innerHTML = cachedServiceTypes.map(st => `
                        <label class="dialog-checkbox-item">
                            <input type="checkbox" name="job_service_type_ids" value="${st.service_type_id}">
                            <span>${escapeHtml(st.service_name)}</span>
                        </label>
                    `).join('');
                }
            }
        } catch (err) {
            console.error('Failed to load service types:', err);
        }
    }

    async function ensureOrgTreeLoaded() {
        if (currentOrgTree && currentOrgTree.length > 0) return currentOrgTree;
        try {
            const res = await window.api.get('admin/org-units/tree?status=all');
            if (res.status === 'success' && Array.isArray(res.tree)) {
                currentOrgTree = res.tree;
            }
        } catch (e) {
            console.error('Failed to load org tree for cascading dropdowns:', e);
        }
        return currentOrgTree;
    }

    function populateCascadingOrgDropdowns(deptSelect, branchSelect, hiddenOrgInput, currentUnitId = null) {
        if (!deptSelect || !branchSelect) return;
        const tree = currentOrgTree || [];

        const deptOptions = tree.map(d => `<option value="${d.org_unit_id}">${escapeHtml(d.unit_name)}</option>`).join('');
        deptSelect.innerHTML = '<option value="">-- Choose Sub-Department --</option>' + deptOptions;

        const refreshBranches = (selectedDeptId, targetBranchId = null) => {
            if (!selectedDeptId) {
                branchSelect.innerHTML = '<option value="">-- Choose Sub-Department First --</option>';
                branchSelect.disabled = true;
                if (hiddenOrgInput) hiddenOrgInput.value = '';
                return;
            }

            const dept = tree.find(d => Number(d.org_unit_id) === Number(selectedDeptId));
            if (!dept) {
                branchSelect.innerHTML = '<option value="">-- Choose Sub-Department First --</option>';
                branchSelect.disabled = true;
                if (hiddenOrgInput) hiddenOrgInput.value = '';
                return;
            }

            const descendants = collectSubtreeUnits(dept, 1);
            const hqOption = `<option value="${dept.org_unit_id}">[${escapeHtml(dept.unit_name)} - Sub-Department Office]</option>`;
            const branchOptions = descendants.map(b => {
                const indent = '— '.repeat(b.relDepth);
                const typeLabel = b.unit_type ? ` [${b.unit_type.replace('_', ' ')}]` : '';
                return `<option value="${b.org_unit_id}">${indent}${escapeHtml(b.unit_name)}${escapeHtml(typeLabel)}</option>`;
            }).join('');

            branchSelect.innerHTML = '<option value="">-- Choose Branch / Operating Unit --</option>' + hqOption + branchOptions;
            branchSelect.disabled = false;

            if (targetBranchId) {
                branchSelect.value = String(targetBranchId);
                if (hiddenOrgInput) hiddenOrgInput.value = String(targetBranchId);
            } else {
                if (hiddenOrgInput) hiddenOrgInput.value = branchSelect.value;
            }
        };

        if (currentUnitId) {
            let foundDeptId = null;
            const isDescendantOrSelf = (node, targetId) => {
                if (Number(node.org_unit_id) === Number(targetId)) return true;
                const children = node.children || node.branches || [];
                return children.some(c => isDescendantOrSelf(c, targetId));
            };
            for (const dept of tree) {
                if (isDescendantOrSelf(dept, currentUnitId)) {
                    foundDeptId = dept.org_unit_id;
                    break;
                }
            }

            if (foundDeptId) {
                deptSelect.value = String(foundDeptId);
                refreshBranches(foundDeptId, currentUnitId);
            } else {
                refreshBranches(null);
            }
        } else {
            refreshBranches(null);
        }

        deptSelect.onchange = () => {
            refreshBranches(deptSelect.value);
        };

        branchSelect.onchange = () => {
            if (hiddenOrgInput) {
                hiddenOrgInput.value = branchSelect.value;
            }
        };
    }

    // -------------------------------------------------------------------------
    // Operational Personnel Directory (AO/BO & Technicians)
    // -------------------------------------------------------------------------
    async function loadPersonnel() {
        if (!usersTbody) return;
        usersTbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #7a7371; padding: 24px;">Loading…</td></tr>';

        const role = userRoleFilter ? userRoleFilter.value : 'all';
        const search = userSearchInput ? userSearchInput.value.trim() : '';

        try {
            const res = await window.api.get(`admin/users?role=${encodeURIComponent(role)}&search=${encodeURIComponent(search)}`);
            if (res.status === 'success') {
                currentPersonnel = res.users || [];
                updateUserKpis(currentPersonnel, res.summary || null);
                applyUserFilterAndRender();
            } else {
                usersTbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #8c2a2a; padding: 24px;">${escapeHtml(res.message || 'Failed to load personnel.')}</td></tr>`;
            }
        } catch (err) {
            usersTbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #8c2a2a; padding: 24px;">Error connecting to service.</td></tr>';
        }
    }

    function updateUserKpis(users, summary = null) {
        const roster = users || [];
        const total = summary ? Number(summary.total ?? roster.length) : roster.length;
        const techs = summary ? Number(summary.technicians ?? 0) : roster.filter(u => u.role_name === 'TECHNICIAN').length;
        const aobo = summary ? Number(summary.aobo ?? 0) : roster.filter(u => u.role_name === 'SYSTEM_USER').length;
        const subjects = summary ? Number(summary.subjects ?? 0) : roster.filter(u => u.role_name === 'SUBJECT').length;
        const inactive = summary ? Number(summary.inactive ?? 0) : roster.filter(u => (u.account_status || 'active').toLowerCase() !== 'active').length;

        if (userKpiTotal) userKpiTotal.textContent = total;
        if (userKpiTechs) userKpiTechs.textContent = techs;
        if (userKpiAobo) userKpiAobo.textContent = aobo;
        if (userKpiSubject) userKpiSubject.textContent = subjects;
        if (userKpiInactive) userKpiInactive.textContent = inactive;
    }

    function applyUserFilterAndRender() {
        if (!currentPersonnel) return;
        const statusFilter = userStatusFilter ? userStatusFilter.value : 'all';
        let filtered = currentPersonnel;
        if (statusFilter !== 'all') {
            filtered = filtered.filter(u => (u.account_status || 'active').toLowerCase() === statusFilter);
        }
        renderPersonnel(filtered);
    }

    function renderPersonnel(users) {
        if (!usersTbody) return;
        if (!users || users.length === 0) {
            usersTbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #7a7371; padding: 24px;">No accounts found matching filter.</td></tr>';
            return;
        }

        usersTbody.innerHTML = users.map((u) => {
            const desig = (u.designation || '').toUpperCase();
            let roleBadge = '<span class="role-pill role-aobo">AO/BO Officer</span>';
            if (u.role_name === 'ADMIN') {
                roleBadge = '<span class="role-pill role-admin">Administrator</span>';
            } else if (u.role_name === 'SYSTEM_USER') {
                if (desig.includes('AO') || desig.includes('ADMINISTRATIVE')) {
                    roleBadge = '<span class="role-pill role-ao badge-officer-ao" title="Administrative Officer">AO Officer</span>';
                } else if (desig.includes('BO') || desig.includes('BRANCH')) {
                    roleBadge = '<span class="role-pill role-bo badge-officer-bo" title="Branch Officer">BO Officer</span>';
                } else {
                    roleBadge = '<span class="role-pill role-aobo">AO/BO Officer</span>';
                }
            } else if (u.role_name === 'TECHNICIAN') {
                roleBadge = '<span class="role-pill role-tech">Technician</span>';
            } else if (u.role_name === 'SUBJECT') {
                roleBadge = '<span class="role-pill role-subject">Subject Officer</span>';
            }

            const initials = (u.full_name || 'U')
                .trim()
                .split(/\s+/)
                .filter(Boolean)
                .slice(0, 2)
                .map(n => n[0].toUpperCase())
                .join('');

            const status = (u.account_status || 'active').toLowerCase();
            const isRetired = Boolean(u.retired_date);
            const statusClass = isRetired
                ? 'account-status-inactive'
                : (status === 'active' ? 'account-status-active' : status === 'locked' ? 'account-status-locked' : 'account-status-inactive');
            const statusLabel = isRetired ? 'Retired' : formatStatusBadgeText(status);

            const nextStatus = status === 'active' ? 'inactive' : 'active';
            const toggleLabel = status === 'active' ? 'Deactivate' : 'Activate';
            const toggleClass = status === 'active' ? 'btn-table-danger' : 'btn-table-primary';

            // Facility Hierarchy: Department -> Branch
            let facilityHtml = '';
            if (u.parent_unit_name) {
                facilityHtml = `
                    <div>
                        <div style="font-size: 11px; color: var(--slr-maroon); font-weight: 600;">${escapeHtml(u.parent_unit_name)} /</div>
                        <div style="font-weight: 600; color: #211c1d;">${escapeHtml(u.unit_name)}</div>
                    </div>
                `;
            } else {
                facilityHtml = `<div style="font-weight: 600; color: #211c1d;">${escapeHtml(u.unit_name)}</div>`;
            }

            // Service dates
            let datesHtml = '';
            if (u.joined_date) {
                datesHtml += `<div style="font-size: 12px; color: #4a4342;">${window.SLR_UI.getIcon('clock', 12)} ${escapeHtml(u.joined_date)}</div>`;
            }
            if (u.retired_date) {
                datesHtml += `<div style="font-size: 11px; color: #772221; font-weight: 700;">Retired: ${escapeHtml(u.retired_date)}</div>`;
            }
            if (!datesHtml) {
                datesHtml = '<span style="color: #a8a29e; font-size: 11px;">—</span>';
            }

            return `
                <tr>
                    <td>
                        <div class="user-name-cell">
                            <span class="user-avatar-initials" aria-hidden="true">${escapeHtml(initials)}</span>
                            <div>
                                <span class="user-full-name">${escapeHtml(u.full_name)}</span>
                                ${u.designation ? `<div style="font-size: 12px; color: #574e4c;">${escapeHtml(u.designation)}</div>` : ''}
                                ${u.employee_number ? `<span class="network-badge-pill" style="font-size: 10px; padding: 1px 5px; margin-top: 2px;">#${escapeHtml(u.employee_number)}</span>` : ''}
                            </div>
                        </div>
                    </td>
                    <td>${roleBadge}</td>
                    <td>
                        <div class="user-handle mono-code">@${escapeHtml(u.username)}</div>
                        <div><a href="mailto:${escapeHtml(u.email)}" class="user-email-link" style="font-size: 12px;">${escapeHtml(u.email)}</a></div>
                        ${u.contact_number ? `<div style="font-size: 11px; color: #7a7371;">${window.SLR_UI.getIcon('phone', 12)} ${escapeHtml(u.contact_number)}</div>` : ''}
                    </td>
                    <td>${facilityHtml}</td>
                    <td>${datesHtml}</td>
                    <td><span class="status-badge ${statusClass}">${escapeHtml(statusLabel)}</span></td>
                    <td class="col-actions">
                        ${(!superAdminWorkspace && u.role_name === 'ADMIN') ? '<span class="small-muted">View only</span>' : `
                            <button type="button" class="btn-table-outline edit-personnel-btn" data-id="${u.user_id}">Edit</button>
                            <button type="button" class="btn-table-outline reset-personnel-password-btn" data-id="${u.user_id}">Reset Password</button>
                            ${(status === 'locked' || u.is_locked == 1 || u.locked_until) ? `
                                <button type="button" class="btn-table-primary unlock-personnel-btn" data-id="${u.user_id}">Unlock</button>
                            ` : ''}
                            ${isRetired ? `
                                <button type="button" class="btn-table-outline" disabled title="Account retired. Edit user to clear retirement date if reinstating." style="opacity: 0.6; cursor: not-allowed;">
                                    Retired
                                </button>
                            ` : `
                                <button type="button" class="${toggleClass} toggle-personnel-status-btn" data-id="${u.user_id}" data-next-status="${nextStatus}">
                                    ${toggleLabel}
                                </button>
                            `}
                        `}
                    </td>
                </tr>
            `;
        }).join('');

        usersTbody.querySelectorAll('.unlock-personnel-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const uid = Number(btn.getAttribute('data-id'));
                const confirmed = confirm('Are you sure you want to unlock this user account and reset failed login attempts?');
                if (!confirmed) return;
                try {
                    const res = await window.api.post('/api/admin/users/unlock', { user_id: uid });
                    if (res && res.status === 'success') {
                        if (window.toast) window.toast(res.message || 'User account unlocked successfully.', 'success');
                        await loadPersonnel();
                    } else {
                        if (window.toast) window.toast(res && res.message ? res.message : 'Failed to unlock user.', 'danger');
                    }
                } catch (err) {
                    if (window.toast) window.toast('Error unlocking user: ' + (err.message || 'Network error'), 'danger');
                }
            });
        });

        usersTbody.querySelectorAll('.edit-personnel-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = Number(btn.getAttribute('data-id'));
                const p = currentPersonnel.find(x => Number(x.user_id) === uid);
                if (p) openEditUserDialog(p);
            });
        });

        usersTbody.querySelectorAll('.reset-personnel-password-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = Number(btn.getAttribute('data-id'));
                const person = currentPersonnel.find((item) => Number(item.user_id) === uid);
                if (!person || !resetUserPasswordDialog) return;

                resetUserPasswordForm.reset();
                resetUserPasswordId.value = String(person.user_id);
                resetUserPasswordUser.textContent = `Account: ${person.full_name} (@${person.username})`;
                resetUserPasswordMessage.textContent = '';
                resetUserPasswordDialog.showModal();
            });
        });

        usersTbody.querySelectorAll('.toggle-personnel-status-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const uid = Number(btn.getAttribute('data-id'));
                const nextStatus = btn.getAttribute('data-next-status');
                const actionVerb = nextStatus === 'active' ? 'activate' : 'deactivate';
                const confirmed = await requestAdminConfirmation({
                    title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} account?`,
                    message: `This will ${actionVerb} the selected account.`,
                    acceptLabel: nextStatus === 'active' ? 'Activate account' : 'Deactivate account',
                    danger: nextStatus !== 'active',
                });
                if (!confirmed) return;

                const originalText = btn.textContent;
                try {
                    btn.disabled = true;
                    btn.textContent = 'Updating...';
                    const res = await window.api.post('admin/users/status', {
                        user_id: uid,
                        status: nextStatus
                    });
                    if (res.status === 'success') {
                        showGlobalNotice(`Account successfully ${nextStatus === 'active' ? 'activated' : 'deactivated'}.`);
                        await Promise.all([loadPersonnel(), loadTechnicians()]);
                    } else {
                        showGlobalNotice(res.message || 'Status update failed.', false);
                        btn.disabled = false;
                        btn.textContent = originalText;
                    }
                } catch (e) {
                    showGlobalNotice('Network error updating status.', false);
                    btn.disabled = false;
                    btn.textContent = originalText;
                }
            });
        });
    }
    async function openEditUserDialog(user) {
        if (!editUserDialog) return;
        editUserId.value = user.user_id;
        editUserFullname.value = user.full_name || '';
        editUserUsername.value = user.username || '';
        editUserEmail.value = user.email || '';
        if (editUserRole) editUserRole.value = user.role_name || 'SYSTEM_USER';
        if (editUserEmployeeNumber) editUserEmployeeNumber.value = user.employee_number || '';
        if (editUserDesignation) editUserDesignation.value = user.designation || '';
        if (editUserContactNumber) editUserContactNumber.value = user.contact_number || '';
        if (editUserJoinedDate) editUserJoinedDate.value = user.joined_date || '';
        if (editUserRetiredDate) editUserRetiredDate.value = user.retired_date || '';
        if (editUserStatus) {
            editUserStatus.value = (user.account_status || 'active').toLowerCase();
        }
        if (editUserMsg) editUserMsg.textContent = '';

        await ensureOrgTreeLoaded();
        populateCascadingOrgDropdowns(editUserDeptSelect, editUserBranchSelect, editUserOrgUnit, user.org_unit_id);

        editUserDialog.showModal();
    }

    if (cancelEditUserBtn && editUserDialog) {
        cancelEditUserBtn.addEventListener('click', () => editUserDialog.close());
    }

    if (editUserRetiredDate) {
        editUserRetiredDate.addEventListener('change', () => {
            if (editUserRetiredDate.value && editUserStatus) {
                editUserStatus.value = 'inactive';
            }
        });
    }

    if (cancelResetUserPassword && resetUserPasswordDialog) {
        cancelResetUserPassword.addEventListener('click', () => resetUserPasswordDialog.close());
    }

    if (resetUserPasswordForm) {
        resetUserPasswordForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            resetUserPasswordMessage.textContent = '';
            if (resetUserNewPassword.value !== resetUserConfirmPassword.value) {
                resetUserPasswordMessage.textContent = 'The new password confirmation does not match.';
                return;
            }

            resetUserPasswordSubmit.disabled = true;
            try {
                const response = await window.api.post('admin/users/password', {
                    user_id: Number(resetUserPasswordId.value),
                    new_password: resetUserNewPassword.value,
                });
                resetUserPasswordDialog.close();
                resetUserPasswordForm.reset();
                showGlobalNotice(response.message || 'Password reset successfully.');
            } catch (error) {
                resetUserPasswordMessage.textContent = error.message || 'Unable to reset the password.';
            } finally {
                resetUserPasswordSubmit.disabled = false;
            }
        });
    }

    if (editUserForm) {
        editUserForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const uid = Number(editUserId.value);
            const fullName = editUserFullname.value.trim();
            const email = editUserEmail.value.trim();
            const orgUnitId = Number((editUserBranchSelect && editUserBranchSelect.value) ? editUserBranchSelect.value : (editUserOrgUnit ? editUserOrgUnit.value : 0));
            const accountStatus = editUserStatus ? editUserStatus.value : 'active';
            const role = editUserRole ? editUserRole.value : undefined;
            const employeeNumber = editUserEmployeeNumber ? editUserEmployeeNumber.value.trim() : null;
            const designation = editUserDesignation ? editUserDesignation.value.trim() : null;
            const contactNumber = editUserContactNumber ? editUserContactNumber.value.trim() : null;
            const joinedDate = editUserJoinedDate && editUserJoinedDate.value ? editUserJoinedDate.value : null;
            const retiredDate = editUserRetiredDate && editUserRetiredDate.value ? editUserRetiredDate.value : null;

            if (!fullName || !email || !orgUnitId) {
                if (editUserMsg) editUserMsg.textContent = 'Please provide full name, email, and operating facility.';
                return;
            }

            try {
                const res = await window.api.post('admin/users/update', {
                    user_id: uid,
                    full_name: fullName,
                    email,
                    org_unit_id: orgUnitId,
                    account_status: accountStatus,
                    role,
                    employee_number: employeeNumber,
                    designation: designation,
                    contact_number: contactNumber,
                    joined_date: joinedDate,
                    retired_date: retiredDate,
                });

                if (res.status === 'success') {
                    editUserDialog.close();
                    showGlobalNotice('Personnel details updated successfully.');
                    await Promise.all([loadPersonnel(), loadTechnicians(), loadOrganizations()]);
                } else {
                    if (editUserMsg) editUserMsg.textContent = res.message || 'Update failed.';
                }
            } catch (err) {
                if (editUserMsg) editUserMsg.textContent = err.message || 'Network error.';
            }
        });
    }

    if (toggleUserPasswordBtn && userPassword) {
        toggleUserPasswordBtn.addEventListener('click', () => {
            const isPassword = userPassword.type === 'password';
            userPassword.type = isPassword ? 'text' : 'password';
            const eyeOpen = toggleUserPasswordBtn.querySelector('.eye-open-icon');
            const eyeClosed = toggleUserPasswordBtn.querySelector('.eye-closed-icon');
            if (eyeOpen && eyeClosed) {
                eyeOpen.style.display = isPassword ? 'none' : 'block';
                eyeClosed.style.display = isPassword ? 'block' : 'none';
            }
            toggleUserPasswordBtn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
        });
    }

    if (openCreateUserBtn && createUserDialog) {
        openCreateUserBtn.addEventListener('click', async () => {
            if (createUserForm) createUserForm.reset();
            if (createUserMsg) createUserMsg.textContent = '';
            if (userPassword) userPassword.type = 'password';
            if (toggleUserPasswordBtn) {
                const eyeOpen = toggleUserPasswordBtn.querySelector('.eye-open-icon');
                const eyeClosed = toggleUserPasswordBtn.querySelector('.eye-closed-icon');
                if (eyeOpen && eyeClosed) {
                    eyeOpen.style.display = 'block';
                    eyeClosed.style.display = 'none';
                }
                toggleUserPasswordBtn.setAttribute('aria-label', 'Show password');
            }

            await ensureOrgTreeLoaded();
            populateCascadingOrgDropdowns(userDeptSelect, userBranchSelect, userOrgUnit, null);

            createUserDialog.showModal();
        });
    }

    if (cancelCreateUserBtn && createUserDialog) {
        cancelCreateUserBtn.addEventListener('click', () => createUserDialog.close());
    }

    if (createUserForm) {
        createUserForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const role = userRoleSelect.value;
            const fullName = userFullname.value.trim();
            const username = userUsername.value.trim();
            const email = userEmail.value.trim();
            const password = userPassword.value;
            const orgUnitId = Number((userBranchSelect && userBranchSelect.value) ? userBranchSelect.value : (userOrgUnit ? userOrgUnit.value : 0));
            const employeeNumber = userEmployeeNumber ? userEmployeeNumber.value.trim() : null;
            const designation = userDesignation ? userDesignation.value.trim() : null;
            const contactNumber = userContactNumber ? userContactNumber.value.trim() : null;
            const joinedDate = userJoinedDate && userJoinedDate.value ? userJoinedDate.value : null;

            if (!fullName || !username || !email || !password || !orgUnitId) {
                if (createUserMsg) createUserMsg.textContent = 'Please fill out all required fields, including Department and Branch.';
                return;
            }

            try {
                const endpoint = role === 'ADMIN' && superAdminWorkspace
                    ? 'super-admin/admins'
                    : 'admin/users';
                const res = await window.api.post(endpoint, {
                    role,
                    full_name: fullName,
                    username,
                    email,
                    password,
                    org_unit_id: orgUnitId,
                    employee_number: employeeNumber || undefined,
                    designation: designation || undefined,
                    contact_number: contactNumber || undefined,
                    joined_date: joinedDate || undefined,
                });

                if (res.status === 'success') {
                    createUserDialog.close();
                    showGlobalNotice(res.message || 'Account provisioned successfully.');
                    await Promise.all([loadPersonnel(), loadTechnicians(), loadOverviewMetrics(), loadOrganizations()]);
                } else {
                    if (createUserMsg) createUserMsg.textContent = res.message || 'Account creation failed.';
                }
            } catch (err) {
                if (createUserMsg) createUserMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    if (userRoleFilter) {
        userRoleFilter.addEventListener('change', () => loadPersonnel());
    }
    if (userStatusFilter) {
        userStatusFilter.addEventListener('change', () => applyUserFilterAndRender());
    }
    if (searchUsersBtn) {
        searchUsersBtn.addEventListener('click', () => loadPersonnel());
    }
    if (refreshUsersBtn) {
        refreshUsersBtn.addEventListener('click', loadPersonnel);
    }
    if (userRoleFilter) {
        userRoleFilter.addEventListener('change', loadPersonnel);
    }
    if (userSearchInput) {
        userSearchInput.addEventListener('input', () => {
            clearTimeout(userSearchInput._timer);
            userSearchInput._timer = setTimeout(loadPersonnel, 300);
        });
        userSearchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadPersonnel();
            }
        });
        userSearchInput.addEventListener('search', () => {
            if (userSearchInput.value === '') {
                loadPersonnel();
            }
        });
    }

    // -------------------------------------------------------------------------
    // Organizations (Departments & Branches) Management
    // -------------------------------------------------------------------------

    function formatOrgUnitType(type) {
        const map = {
            department: 'Department',
            sub_department: 'Sub-Department',
            division: 'Division',
            branch: 'Branch',
            workshop: 'Workshop',
            depot: 'Depot',
            section: 'Section',
            unit: 'Unit',
            station: 'Operating Facility',
            other: 'Other',
        };
        const key = String(type || 'branch').toLowerCase();
        return map[key] || key.replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
    }

    function getOrgChildren(node) {
        if (!node) return [];
        if (Array.isArray(node.children)) return node.children;
        if (Array.isArray(node.branches)) return node.branches;
        return [];
    }

    function countOrgDescendants(node) {
        let total = 0;
        const children = getOrgChildren(node);
        for (const child of children) {
            total += 1 + countOrgDescendants(child);
        }
        return total;
    }

    function findOrgNodeAndAncestors(nodes, targetId, trail = []) {
        const numericId = Number(targetId);
        if (!numericId || !Array.isArray(nodes)) return null;
        for (const node of nodes) {
            if (Number(node.org_unit_id) === numericId) {
                return { node, ancestors: trail };
            }
            const children = getOrgChildren(node);
            if (children.length > 0) {
                const match = findOrgNodeAndAncestors(children, numericId, [...trail, node]);
                if (match) return match;
            }
        }
        return null;
    }

    function expandOrgAncestors(targetId) {
        const match = findOrgNodeAndAncestors(currentOrgTree, targetId);
        if (!match) return;
        match.ancestors.forEach((anc) => expandedOrgIds.add(Number(anc.org_unit_id)));
    }

    function collectExpandableOrgIds(nodes, out = []) {
        for (const node of nodes || []) {
            const children = getOrgChildren(node);
            if (children.length > 0) {
                out.push(Number(node.org_unit_id));
                collectExpandableOrgIds(children, out);
            }
        }
        return out;
    }

    function syncToggleAllOrgsBtn() {
        if (!toggleAllOrgsBtn) return;
        toggleAllOrgsBtn.textContent = allOrgsExpanded ? 'Collapse All' : 'Expand All';
    }

    async function loadOrganizations() {
        if (!orgsTreeContainer) return;
        const status = orgStatusFilter ? orgStatusFilter.value : 'active';
        try {
            const data = await window.api.get(`admin/org-units/tree?status=${encodeURIComponent(status)}`);
            if (data.status === 'success' && Array.isArray(data.tree)) {
                currentOrgTree = data.tree;
                currentOrgFlatTree = Array.isArray(data.flat_tree) ? data.flat_tree : [];

                if (pendingOrgSaveFocus) {
                    const { createdId, parentId, editedId } = pendingOrgSaveFocus;
                    pendingOrgSaveFocus = null;
                    if (parentId) {
                        expandedOrgIds.add(Number(parentId));
                        expandOrgAncestors(parentId);
                        selectedOrgUnitId = Number(parentId);
                    } else if (createdId) {
                        selectedOrgUnitId = Number(createdId);
                        expandOrgAncestors(createdId);
                    } else if (editedId) {
                        selectedOrgUnitId = Number(editedId);
                        expandOrgAncestors(editedId);
                    }
                } else if (selectedOrgUnitId !== null) {
                    const exists = findOrgNodeAndAncestors(currentOrgTree, selectedOrgUnitId);
                    if (!exists) {
                        selectedOrgUnitId = null;
                    } else {
                        expandOrgAncestors(selectedOrgUnitId);
                    }
                }

                if (allOrgsExpanded) {
                    collectExpandableOrgIds(currentOrgTree).forEach((id) => expandedOrgIds.add(id));
                }
                syncToggleAllOrgsBtn();
                updateOrgKpis(currentOrgTree);
                populateOrgParentDropdown(currentOrgFlatTree);
                populateTicketOrgFilters(currentOrgTree);
                populateAssetOrgFilters(currentOrgTree);
                renderOrganizationsTree();
            } else {
                orgsTreeContainer.innerHTML = `<div style="text-align: center; color: #8c2a2a; padding: 32px;">${escapeHtml(data.message || 'Failed to load organizational units.')}</div>`;
            }
        } catch (err) {
            console.error('loadOrganizations error:', err);
            orgsTreeContainer.innerHTML = '<div style="text-align: center; color: #8c2a2a; padding: 32px;">Failed to load organizational directory. Please try again.</div>';
        }
    }

    function normalizeOrgSearchText(value) {
        return String(value || '')
            .replace(/[\u2018\u2019\u201A\u201B]/g, "'")
            .replace(/[\u2013\u2014]/g, '-')
            .toLowerCase()
            .trim();
    }

    function updateOrgKpis(tree) {
        let deptCount = 0;
        let branchCount = 0;
        let aoCount = 0;
        let boCount = 0;

        const countNode = (node) => {
            if (node.depth === 0 || !node.parent_org_unit_id) {
                if (node.status === 'active' || (orgStatusFilter && orgStatusFilter.value !== 'active')) {
                    deptCount++;
                }
            } else if (node.status === 'active') {
                branchCount++;
            }
            if (node.active_ao) aoCount++;
            if (node.active_bo) boCount++;

            const children = node.children || node.branches || [];
            children.forEach(child => countNode(child));
        };

        (tree || []).forEach(root => countNode(root));

        if (orgKpiDepts) orgKpiDepts.textContent = String(deptCount);
        if (orgKpiBranches) orgKpiBranches.textContent = String(branchCount);
        if (orgKpiAo) orgKpiAo.textContent = String(aoCount);
        if (orgKpiBo) orgKpiBo.textContent = String(boCount);
    }

    function populateOrgParentDropdown(flatTree) {
        if (!formOrgParentId) return;
        const currentVal = formOrgParentId.value;
        const list = flatTree || [];
        const options = list.map(item => {
            const indent = '— '.repeat(item.depth);
            const typeLabel = item.unit_type ? ` [${item.unit_type.replace('_', ' ')}]` : '';
            return `<option value="${item.org_unit_id}">${indent}${escapeHtml(item.unit_name)}${escapeHtml(typeLabel)}</option>`;
        }).join('');
        formOrgParentId.innerHTML = '<option value="">[None - Top Level Sub-Department]</option>' + options;
        if (currentVal) {
            formOrgParentId.value = currentVal;
        }
    }

    function renderOrganizationsTree(searchQuery = '') {
        if (!orgsTreeContainer) return;
        const existingTreePane = orgsTreeContainer.querySelector('.org-tree-pane');
        const prevTreeScroll = existingTreePane ? existingTreePane.scrollTop : 0;

        const rawQuery = searchQuery !== '' ? searchQuery : (orgSearchInput ? orgSearchInput.value : '');
        const query = normalizeOrgSearchText(rawQuery);
        const officerFilter = orgOfficerFilter ? orgOfficerFilter.value : 'all';
        const hasActiveFilter = Boolean(query) || officerFilter !== 'all';

        const matchesOfficerFilter = (node) => {
            if (officerFilter === 'all') return true;
            if (officerFilter === 'needs_officer') {
                return Boolean(node.parent_org_unit_id) && (!node.active_ao || !node.active_bo);
            }
            if (officerFilter === 'has_ao') return Boolean(node.active_ao);
            if (officerFilter === 'has_bo') return Boolean(node.active_bo);
            if (officerFilter === 'complete') return Boolean(node.active_ao && node.active_bo);
            return true;
        };

        const nodeMatchesText = (node) => {
            if (!query) return true;
            return (
                normalizeOrgSearchText(node.unit_name).includes(query) ||
                normalizeOrgSearchText(node.unit_type).includes(query) ||
                normalizeOrgSearchText(formatOrgUnitType(node.unit_type)).includes(query) ||
                normalizeOrgSearchText(node.head_of_unit).includes(query) ||
                normalizeOrgSearchText(node.contact_phone).includes(query) ||
                normalizeOrgSearchText(node.intercom_extension).includes(query) ||
                normalizeOrgSearchText(node.contact_email).includes(query) ||
                normalizeOrgSearchText(node.network_info).includes(query) ||
                normalizeOrgSearchText(node.address).includes(query) ||
                (node.active_ao && normalizeOrgSearchText(node.active_ao.full_name || node.active_ao.username).includes(query)) ||
                (node.active_bo && normalizeOrgSearchText(node.active_bo.full_name || node.active_bo.username).includes(query))
            );
        };

        const nodeMatchesSelf = (node) => nodeMatchesText(node) && matchesOfficerFilter(node);

        const nodeMatchesQuery = (node) => {
            if (nodeMatchesSelf(node)) return true;
            return getOrgChildren(node).some((c) => nodeMatchesQuery(c));
        };

        const visibleRoots = hasActiveFilter
            ? currentOrgTree.filter((dept) => nodeMatchesQuery(dept))
            : currentOrgTree;

        if (visibleRoots.length === 0) {
            orgsTreeContainer.innerHTML = `
                <div style="padding: 40px 24px; text-align: center;">
                    <h3 style="font-size: 15px; font-weight: 600; color: #2b2524; margin: 0 0 6px;">No Matching Sub-Departments or Branches</h3>
                    <p style="font-size: 13px; color: #7a7371; margin: 0 0 16px;">
                        ${hasActiveFilter ? 'No sub-departments or branches match the current search or officer filter.' : 'No organizational units have been registered yet.'}
                    </p>
                    ${hasActiveFilter ? '<button type="button" class="btn-action-outline" id="clear-org-search-btn">Clear Filters</button>' : ''}
                </div>
            `;
            const clearBtn = document.querySelector('#clear-org-search-btn');
            if (clearBtn) {
                clearBtn.addEventListener('click', () => {
                    if (orgSearchInput) orgSearchInput.value = '';
                    if (orgOfficerFilter) orgOfficerFilter.value = 'all';
                    orgSearchShowingResults = false;
                    renderOrganizationsTree('');
                });
            }
            return;
        }

        const renderTreeNavNode = (node, depth = 0) => {
            const children = getOrgChildren(node);
            const visibleChildren = hasActiveFilter ? children.filter((c) => nodeMatchesQuery(c)) : children;
            const hasChildren = visibleChildren.length > 0;
            const nodeId = Number(node.org_unit_id);
            const isExpanded = hasActiveFilter ? hasChildren : expandedOrgIds.has(nodeId);
            const isSelected = Number(selectedOrgUnitId) === nodeId && !(hasActiveFilter && orgSearchShowingResults);
            const totalDesc = countOrgDescendants(node);
            const isInactive = node.status === 'inactive';
            const padLeft = 10 + Math.min(depth, 5) * 16;

            const toggleHtml = hasChildren
                ? `<button type="button" class="org-tree-toggle ${isExpanded ? 'is-expanded' : ''}" data-toggle-org="${nodeId}" aria-label="${isExpanded ? 'Collapse' : 'Expand'} ${escapeHtml(node.unit_name)}" aria-expanded="${isExpanded}">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"/></svg>
                   </button>`
                : '<span class="org-tree-spacer" aria-hidden="true"></span>';

            const rowHtml = `
                <div class="org-tree-row ${depth === 0 ? 'is-root-item' : ''} ${isSelected ? 'is-selected' : ''} ${isInactive ? 'is-inactive' : ''}"
                     style="padding-left: ${padLeft}px;">
                    ${toggleHtml}
                    <button type="button" class="org-tree-select" data-select-org="${nodeId}" aria-current="${isSelected ? 'true' : 'false'}" title="${escapeHtml(node.unit_name)}">
                        <span class="org-tree-label">${escapeHtml(node.unit_name)}</span>
                        ${totalDesc > 0 ? `<span class="org-tree-count">${totalDesc}</span>` : ''}
                    </button>
                </div>
            `;

            const childrenHtml = (hasChildren && isExpanded)
                ? visibleChildren.map((child) => renderTreeNavNode(child, depth + 1)).join('')
                : '';

            return rowHtml + childrenHtml;
        };

        const isAllSelected = selectedOrgUnitId === null && !(hasActiveFilter && orgSearchShowingResults);
        const treePaneHtml = `
            <nav class="org-tree-pane" aria-label="Sub-Departments and Branches">
                <div class="org-tree-eyebrow">Sub-Departments</div>
                <div class="org-tree-row is-root-item ${isAllSelected ? 'is-selected' : ''}">
                    <span class="org-tree-spacer" aria-hidden="true"></span>
                    <button type="button" class="org-tree-select" data-select-org="all" aria-current="${isAllSelected ? 'true' : 'false'}">
                        <span class="org-tree-label">All Sub-Departments</span>
                        <span class="org-tree-count">${currentOrgTree.length}</span>
                    </button>
                </div>
                <div class="org-tree-root-divider" aria-hidden="true"></div>
                ${visibleRoots.map((dept) => renderTreeNavNode(dept, 0)).join('')}
            </nav>
        `;

        const renderOfficersCell = (unit) => {
            const uid = Number(unit.org_unit_id);
            const isSubUnit = Boolean(unit.parent_org_unit_id);
            const lines = [];

            if (isSubUnit || unit.active_ao || unit.active_bo) {
                lines.push(
                    unit.active_ao
                        ? `<div class="org-officer-line"><strong>AO:</strong> ${escapeHtml(unit.active_ao.full_name || unit.active_ao.username)}</div>`
                        : `<div class="org-officer-line"><strong>AO:</strong> <span class="org-muted-text">Vacant</span><button type="button" class="org-inline-assign btn-assign-officer" data-unit-id="${uid}" data-officer-type="AO">Assign</button></div>`
                );
                lines.push(
                    unit.active_bo
                        ? `<div class="org-officer-line"><strong>BO:</strong> ${escapeHtml(unit.active_bo.full_name || unit.active_bo.username)}</div>`
                        : `<div class="org-officer-line"><strong>BO:</strong> <span class="org-muted-text">Vacant</span><button type="button" class="org-inline-assign btn-assign-officer" data-unit-id="${uid}" data-officer-type="BO">Assign</button></div>`
                );
            } else if (unit.head_of_unit) {
                lines.push(`<div class="org-officer-line">${escapeHtml(unit.head_of_unit)}</div>`);
            }

            return lines.length > 0 ? lines.join('') : '<span class="org-muted-text">No branch officers</span>';
        };

        const renderRowIconActions = (unit) => {
            const uid = Number(unit.org_unit_id);
            const nameEsc = escapeHtml(unit.unit_name);
            const deleteBtnHtml = superAdminWorkspace
                ? `<button type="button" class="org-icon-btn org-icon-btn-danger btn-delete-org" data-id="${uid}" data-name="${nameEsc}" title="Delete ${nameEsc}" aria-label="Delete ${nameEsc}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                   </button>`
                : '';
            return `
                <div class="org-row-actions">
                    <button type="button" class="org-icon-btn btn-inspect-org" data-id="${uid}" title="Inspect ${nameEsc}" aria-label="Inspect ${nameEsc}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                    <button type="button" class="org-icon-btn btn-edit-org" data-id="${uid}" title="Edit ${nameEsc}" aria-label="Edit ${nameEsc}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>
                    </button>
                    <button type="button" class="org-icon-btn btn-add-subbranch" data-dept-id="${uid}" title="Add branch or sub-unit under ${nameEsc}" aria-label="Add branch or sub-unit under ${nameEsc}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    </button>
                    ${deleteBtnHtml}
                </div>
            `;
        };

        const renderUnitRowsTable = (entries, options = {}) => {
            const { showPath = false, isRootTable = false } = options;
            const rowsHtml = entries.map((entry) => {
                const unit = showPath ? entry.node : entry;
                const descCount = countOrgDescendants(unit);
                const typeText = formatOrgUnitType(unit.unit_type);
                const sublineParts = [];
                if (showPath && entry.path) {
                    sublineParts.push(entry.path);
                }
                sublineParts.push(typeText);
                if (unit.status === 'inactive') {
                    sublineParts.push('Inactive');
                } else if (!showPath && unit.address) {
                    sublineParts.push(unit.address);
                }

                let midColHtml = '<span class="org-muted-text">—</span>';
                if (descCount > 0) {
                    const noun = isRootTable
                        ? (descCount === 1 ? 'branch' : 'branches')
                        : (descCount === 1 ? 'sub-unit' : 'sub-units');
                    midColHtml = `<button type="button" class="org-inline-link" data-select-org="${unit.org_unit_id}">${descCount} ${noun}</button>`;
                } else if (isRootTable) {
                    midColHtml = '<span class="org-muted-text">0 branches</span>';
                } else if (unit.head_of_unit) {
                    midColHtml = `<span style="font-size: 13px; color: #38312e;">${escapeHtml(unit.head_of_unit)}</span>`;
                } else if (unit.contact_phone) {
                    midColHtml = `<span style="font-size: 13px; color: #38312e;">${escapeHtml(unit.contact_phone)}</span>`;
                } else {
                    midColHtml = '<span class="org-muted-text">Details pending</span>';
                }

                return `
                    <tr>
                        <td>
                            <button type="button" class="org-unit-link" data-select-org="${unit.org_unit_id}">${escapeHtml(unit.unit_name)}</button>
                            <div class="org-unit-subline">${escapeHtml(sublineParts.join(' · '))}</div>
                        </td>
                        <td>${midColHtml}</td>
                        <td>${renderOfficersCell(unit)}</td>
                        <td style="text-align: right;">${renderRowIconActions(unit)}</td>
                    </tr>
                `;
            }).join('');

            const midColLabel = isRootTable ? 'Branches' : 'Details / Sub-Units';
            return `
                <div class="org-clean-table-wrap">
                    <table class="org-clean-table">
                        <thead>
                            <tr>
                                <th style="width: 39%;">${isRootTable ? 'Sub-Department' : 'Branch / Division / Unit'}</th>
                                <th style="width: 17%;">${midColLabel}</th>
                                <th style="width: 30%;">AO &amp; BO Officers</th>
                                <th style="width: 14%; text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml}</tbody>
                    </table>
                </div>
            `;
        };

        const renderBranchOfficerSlots = (unit) => {
            const uid = Number(unit.org_unit_id);
            const buildSlot = (officer, officerCode, roleTitle) => {
                if (officer) {
                    const metaBits = [
                        officer.employee_number ? `#${escapeHtml(officer.employee_number)}` : '',
                        officer.contact_number ? escapeHtml(officer.contact_number) : '',
                        officer.email ? escapeHtml(officer.email) : '',
                    ].filter(Boolean);
                    return `
                        <div class="org-officer-slot">
                            <div class="org-officer-slot-head">
                                <span class="org-officer-slot-role">${roleTitle}</span>
                                <button type="button" class="org-inline-link btn-manage-officer" data-user-id="${officer.user_id}">Manage</button>
                            </div>
                            <div class="org-officer-slot-name">${escapeHtml(officer.full_name || officer.username)}</div>
                            <div class="org-officer-slot-meta">${metaBits.length > 0 ? metaBits.join(' · ') : 'Active appointment'}</div>
                        </div>
                    `;
                }
                return `
                    <div class="org-officer-slot is-vacant">
                        <div class="org-officer-slot-head">
                            <span class="org-officer-slot-role">${roleTitle}</span>
                            <button type="button" class="org-inline-link btn-assign-officer" data-unit-id="${uid}" data-officer-type="${officerCode}">+ Appoint ${officerCode}</button>
                        </div>
                        <div class="org-officer-slot-name">Vacant</div>
                        <div class="org-officer-slot-meta">No active ${officerCode} assigned for this unit yet.</div>
                    </div>
                `;
            };

            return `
                <div>
                    <div class="org-section-head">
                        <h3 class="org-section-title">Appointed Officers (AO &amp; BO)</h3>
                    </div>
                    <div class="org-officer-slots">
                        ${buildSlot(unit.active_ao, 'AO', 'Administrative Officer (AO)')}
                        ${buildSlot(unit.active_bo, 'BO', 'Branch Officer (BO)')}
                    </div>
                </div>
            `;
        };

        let detailPaneHtml = '';

        if (hasActiveFilter && orgSearchShowingResults) {
            const matches = [];
            const collectMatches = (nodes, trail = []) => {
                for (const node of nodes || []) {
                    if (nodeMatchesSelf(node)) {
                        matches.push({
                            node,
                            path: trail.map((a) => a.unit_name).join(' › '),
                        });
                    }
                    const children = getOrgChildren(node);
                    if (children.length > 0) {
                        collectMatches(children, [...trail, node]);
                    }
                }
            };
            collectMatches(visibleRoots, []);

            const filterLabelParts = [];
            if (query) filterLabelParts.push(`matching "${escapeHtml(rawQuery.trim())}"`);
            if (officerFilter === 'needs_officer') filterLabelParts.push('needing AO or BO appointment');
            else if (officerFilter === 'has_ao') filterLabelParts.push('with active AO');
            else if (officerFilter === 'has_bo') filterLabelParts.push('with active BO');
            else if (officerFilter === 'complete') filterLabelParts.push('with both AO & BO assigned');

            detailPaneHtml = `
                <div class="org-detail-header">
                    <div class="org-detail-title-wrap">
                        <h2 class="org-detail-title">${query ? 'Search Results' : 'Filtered Branches & Units'}</h2>
                        <div class="org-detail-meta">
                            <span>${matches.length} ${matches.length === 1 ? 'unit' : 'units'} ${filterLabelParts.join(' · ')}</span>
                        </div>
                    </div>
                    <div class="org-detail-actions">
                        <button type="button" class="btn-action-outline" id="clear-org-search-inline-btn">Clear Filters</button>
                    </div>
                </div>
                ${matches.length > 0 ? renderUnitRowsTable(matches, { showPath: true, isRootTable: false }) : '<div class="org-empty-children">No matching sub-departments or branches found.</div>'}
            `;
        } else if (selectedOrgUnitId !== null) {
            const match = findOrgNodeAndAncestors(currentOrgTree, selectedOrgUnitId);
            if (match) {
                const { node: unit, ancestors } = match;
                const children = getOrgChildren(unit);
                const descCount = countOrgDescendants(unit);
                const typeLabel = formatOrgUnitType(unit.unit_type);
                const isRootContainer = !unit.parent_org_unit_id;

                const backToSearchHtml = hasActiveFilter
                    ? '<div style="margin-bottom: 2px;"><button type="button" class="org-inline-link btn-back-search-results">&lsaquo; Back to filtered results</button></div>'
                    : '';

                const crumbParts = [
                    '<button type="button" class="org-crumb-btn" data-select-org="all">All Sub-Departments</button>',
                    ...ancestors.map((a) => `
                        <span class="org-crumb-sep" aria-hidden="true">/</span>
                        <button type="button" class="org-crumb-btn" data-select-org="${a.org_unit_id}">${escapeHtml(a.unit_name)}</button>
                    `),
                    `<span class="org-crumb-sep" aria-hidden="true">/</span><span class="org-crumb-current">${escapeHtml(unit.unit_name)}</span>`,
                ];

                const metaTokens = [escapeHtml(typeLabel)];
                metaTokens.push(unit.status === 'inactive' ? '<span class="org-status-muted">Inactive</span>' : 'Active');
                if (descCount > 0) metaTokens.push(`${descCount} ${descCount === 1 ? 'branch' : 'branches'}`);
                if (Number(unit.active_personnel_count) > 0) metaTokens.push(`${unit.active_personnel_count} staff`);
                if (Number(unit.assets_count) > 0) metaTokens.push(`${unit.assets_count} assets`);

                const officerSlotsHtml = (!isRootContainer || unit.active_ao || unit.active_bo)
                    ? renderBranchOfficerSlots(unit)
                    : '';

                const specItems = [];
                if (unit.head_of_unit) {
                    specItems.push(`<div><div class="org-spec-label">Head of Unit</div><div class="org-spec-val">${escapeHtml(unit.head_of_unit)}</div></div>`);
                }
                if (unit.contact_phone || unit.intercom_extension || unit.contact_email) {
                    const contactParts = [
                        unit.contact_phone ? `Landline: ${unit.contact_phone}` : '',
                        unit.intercom_extension ? `Ext: ${unit.intercom_extension}` : '',
                        unit.contact_email || ''
                    ].filter(Boolean).map((v) => escapeHtml(v));
                    specItems.push(`<div><div class="org-spec-label">Contact</div><div class="org-spec-val">${contactParts.join(' · ')}</div></div>`);
                }
                if (unit.address) {
                    specItems.push(`<div><div class="org-spec-label">Location</div><div class="org-spec-val">${escapeHtml(unit.address)}</div></div>`);
                }
                if (unit.network_info) {
                    specItems.push(`<div><div class="org-spec-label">IT &amp; Network</div><div class="org-spec-val org-spec-mono">${escapeHtml(unit.network_info)}</div></div>`);
                }
                if (unit.notes) {
                    specItems.push(`<div><div class="org-spec-label">Notes</div><div class="org-spec-val">${escapeHtml(unit.notes)}</div></div>`);
                }

                const specsHtml = specItems.length > 0
                    ? `<div class="org-detail-specs">${specItems.join('')}</div>`
                    : `
                        <div class="org-empty-specs">
                            <span>Head, contact, address, and network details have not been recorded yet.</span>
                            <button type="button" class="org-inline-link btn-edit-org" data-id="${unit.org_unit_id}">+ Add details</button>
                        </div>
                    `;

                let childrenSectionHtml = '';
                if (children.length > 0) {
                    childrenSectionHtml = `
                        <div>
                            <div class="org-section-head">
                                <h3 class="org-section-title">Branches &amp; Units (${children.length})</h3>
                            </div>
                            ${renderUnitRowsTable(children, { showPath: false, isRootTable: false })}
                        </div>
                    `;
                } else if (isRootContainer) {
                    childrenSectionHtml = `
                        <div>
                            <div class="org-section-head">
                                <h3 class="org-section-title">Branches &amp; Units</h3>
                            </div>
                            <div class="org-empty-children">
                                <span>No branches or units registered under this sub-department yet. Details can be added as office rosters are finalized.</span>
                                <button type="button" class="org-inline-link btn-add-subbranch" data-dept-id="${unit.org_unit_id}">+ Add Branch / Unit</button>
                            </div>
                        </div>
                    `;
                }

                detailPaneHtml = `
                    <div>
                        ${backToSearchHtml}
                        <nav class="org-breadcrumbs" aria-label="Unit hierarchy path">${crumbParts.join('')}</nav>
                        <div class="org-detail-header">
                            <div class="org-detail-title-wrap">
                                <h2 class="org-detail-title">${escapeHtml(unit.unit_name)}</h2>
                                <div class="org-detail-meta">${metaTokens.join('<span class="org-meta-dot" aria-hidden="true">&middot;</span>')}</div>
                            </div>
                            <div class="org-detail-actions">
                                <button type="button" class="btn-action-outline btn-inspect-org" data-id="${unit.org_unit_id}">Inspect</button>
                                <button type="button" class="btn-action-outline btn-edit-org" data-id="${unit.org_unit_id}">Edit</button>
                                <button type="button" class="${isRootContainer ? 'btn-action-primary' : 'btn-action-outline'} btn-add-subbranch" data-dept-id="${unit.org_unit_id}">+ ${isRootContainer ? 'Add Branch' : 'Sub-Unit'}</button>
                                ${superAdminWorkspace ? `<button type="button" class="btn-action-outline btn-danger-outline btn-delete-org" data-id="${unit.org_unit_id}" data-name="${escapeHtml(unit.unit_name)}">Delete</button>` : ''}
                            </div>
                        </div>
                    </div>
                    ${officerSlotsHtml}
                    ${specsHtml}
                    ${childrenSectionHtml}
                `;
            }
        }

        if (!detailPaneHtml) {
            detailPaneHtml = `
                <div class="org-detail-header">
                    <div class="org-detail-title-wrap">
                        <h2 class="org-detail-title">SLR Sub-Departments</h2>
                        <div class="org-detail-meta">
                            <span>${visibleRoots.length} top-level ${visibleRoots.length === 1 ? 'sub-department' : 'sub-departments'}</span>
                            <span class="org-meta-dot" aria-hidden="true">&middot;</span>
                            <span>Select a sub-department to view its branches, details, and AO / BO appointments</span>
                        </div>
                    </div>
                </div>
                ${renderUnitRowsTable(visibleRoots, { showPath: false, isRootTable: true })}
            `;
        }

        orgsTreeContainer.innerHTML = `
            <div class="org-browser">
                ${treePaneHtml}
                <section class="org-detail-pane" aria-label="Selected unit details">
                    ${detailPaneHtml}
                </section>
            </div>
        `;

        const newTreePane = orgsTreeContainer.querySelector('.org-tree-pane');
        if (newTreePane && prevTreeScroll > 0) {
            newTreePane.scrollTop = prevTreeScroll;
        }

        const clearInlineBtn = orgsTreeContainer.querySelector('#clear-org-search-inline-btn');
        if (clearInlineBtn) {
            clearInlineBtn.addEventListener('click', () => {
                if (orgSearchInput) orgSearchInput.value = '';
                if (orgOfficerFilter) orgOfficerFilter.value = 'all';
                orgSearchShowingResults = false;
                renderOrganizationsTree('');
            });
        }
    }

    async function inspectOrgUnit(orgUnitId) {
        if (!inspectOrgDialog) return;
        activeInspectOrgUnitId = orgUnitId;
        activeInspectOrgUnitName = '';
        if (inspectDeleteOrgBtn) inspectDeleteOrgBtn.hidden = true;

        if (inspectOrgTitle) inspectOrgTitle.textContent = 'Loading Unit Dossier...';
        if (modalOrgTypeBadge) modalOrgTypeBadge.innerHTML = '';
        if (modalOrgStatusBadge) modalOrgStatusBadge.innerHTML = '';
        if (modalOrgParentSubtitle) modalOrgParentSubtitle.textContent = '';
        if (modalOrgBody) {
            modalOrgBody.innerHTML = '<div style="padding: 32px; text-align: center; color: #7a7371;">Fetching organizational details, appointed officers &amp; network configuration...</div>';
        }

        inspectOrgDialog.showModal();

        try {
            const res = await window.api.get(`admin/org-units/detail?org_unit_id=${encodeURIComponent(orgUnitId)}`);
            if (res.status !== 'success' || !res.org_unit) {
                if (modalOrgBody) modalOrgBody.innerHTML = `<div style="padding: 24px; color: #8c2a2a; text-align: center;">${escapeHtml(res.message || 'Unit details not found.')}</div>`;
                return;
            }

            const unit = res.org_unit;
            activeInspectOrgUnitName = unit.unit_name || '';
            if (inspectDeleteOrgBtn) inspectDeleteOrgBtn.hidden = !superAdminWorkspace;
            const isTopLevel = !unit.parent_org_unit_id;
            const hasChildBranches = Array.isArray(unit.branches) && unit.branches.length > 0;
            const isInactive = unit.status === 'inactive';

            if (inspectOrgTitle) inspectOrgTitle.textContent = unit.unit_name;
            if (modalOrgTypeBadge) {
                modalOrgTypeBadge.className = `badge-unit-type ${isTopLevel ? 'dept' : 'branch'}`;
                modalOrgTypeBadge.textContent = formatOrgUnitType(unit.unit_type);
            }
            if (modalOrgStatusBadge) {
                modalOrgStatusBadge.className = `status-pill ${isInactive ? 'status-inactive' : 'status-active'}`;
                modalOrgStatusBadge.textContent = isInactive ? 'Inactive' : 'Active';
            }
            if (modalOrgParentSubtitle) {
                modalOrgParentSubtitle.textContent = unit.parent_unit_name
                    ? `Subordinate unit under ${unit.parent_unit_name}`
                    : 'Top-Level Railway Organizational Unit';
            }

            const stats = unit.statistics || {};
            const childBranchesCount = Array.isArray(unit.branches) ? unit.branches.length : 0;

            const renderOfficerCard = (officer, title, roleClass, officerCode) => {
                if (!officer) {
                    return `
                        <div class="officer-vacant-card">
                            <div class="officer-role-title" style="margin-bottom: 4px;">${title}</div>
                            <div style="font-weight: 600; color: #7a7371; margin-bottom: 4px;">Vacant Slot</div>
                            <div style="font-size: 12px; color: #8c8583; margin-bottom: 10px;">No active ${officerCode} appointed for this unit.</div>
                            <button type="button" class="btn-action-outline btn-modal-assign-officer" data-unit-id="${unit.org_unit_id}" data-officer-type="${officerCode}" style="font-size: 12px; padding: 5px 12px; min-height: 34px;">+ Appoint ${officerCode}</button>
                        </div>
                    `;
                }
                return `
                    <div class="officer-profile-card ${roleClass}">
                        <div class="officer-card-header">
                            <span class="officer-role-title">${title}</span>
                            <button type="button" class="org-inline-link btn-modal-manage-officer" data-user-id="${officer.user_id}">Manage Officer</button>
                        </div>
                        <div class="officer-name-lg">${escapeHtml(officer.full_name || officer.username)}</div>
                        <div class="officer-details-list">
                            <div><strong>Employee No:</strong> ${escapeHtml(officer.employee_number || 'N/A')}</div>
                            <div><strong>Designation:</strong> ${escapeHtml(officer.designation || title)}</div>
                            <div><strong>Phone:</strong> ${escapeHtml(officer.contact_number || 'N/A')}</div>
                            <div><strong>Email:</strong> ${escapeHtml(officer.email || 'N/A')}</div>
                            <div><strong>Appointed Date:</strong> ${officer.joined_date ? escapeHtml(officer.joined_date) : 'N/A'}</div>
                        </div>
                    </div>
                `;
            };

            const aoCard = renderOfficerCard(unit.active_ao, 'Administrative Officer (AO)', '', 'AO');
            const boCard = renderOfficerCard(unit.active_bo, 'Branch Officer (BO)', 'bo-card', 'BO');

            let historyHtml = '';
            const history = unit.officer_history || [];
            if (history.length > 0) {
                const historyRows = history.map(h => {
                    const postType = (h.designation && (h.designation.includes('BO') || h.designation.includes('Branch'))) ? 'BO' : 'AO';
                    const postBadge = postType === 'AO'
                        ? '<span class="badge-officer-ao" style="font-size: 11px;">AO</span>'
                        : '<span class="badge-officer-bo" style="font-size: 11px;">BO</span>';
                    const isRetired = Boolean(h.retired_date);
                    const statusTag = isRetired
                        ? '<span class="status-pill status-inactive" style="font-size: 10px;">Retired</span>'
                        : `<span class="status-pill ${h.account_status === 'active' ? 'status-active' : 'status-inactive'}" style="font-size: 10px;">${escapeHtml(h.account_status)}</span>`;

                    return `
                        <tr>
                            <td>
                                <div style="font-weight: 600;">${escapeHtml(h.full_name || h.username)}</div>
                                <div style="font-size: 11px; color: #7a7371;">${escapeHtml(h.employee_number || '')}</div>
                            </td>
                            <td>${postBadge}</td>
                            <td>${escapeHtml(h.designation || 'N/A')}</td>
                            <td>${escapeHtml(h.contact_number || '—')}</td>
                            <td>${h.joined_date ? escapeHtml(h.joined_date) : '—'}</td>
                            <td><strong style="color: #772221;">${h.retired_date ? escapeHtml(h.retired_date) : '—'}</strong></td>
                            <td>${statusTag}</td>
                        </tr>
                    `;
                }).join('');

                historyHtml = `
                    <div style="margin-top: 20px;">
                        <h4 style="font-size: 13px; font-weight: 700; color: #383130; margin-bottom: 8px;">Officer Historical Registry &amp; Retirements</h4>
                        <div style="overflow-x: auto;">
                            <table class="inspect-history-table">
                                <thead>
                                    <tr>
                                        <th>Officer</th>
                                        <th>Post</th>
                                        <th>Designation</th>
                                        <th>Contact</th>
                                        <th>Appointed</th>
                                        <th>Retired Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${historyRows}
                                </tbody>
                            </table>
                        </div>
                    </div>
                `;
            } else {
                historyHtml = `
                    <div style="margin-top: 16px; padding: 12px 16px; background: #faf9f7; border-radius: 6px; font-size: 12px; color: #7a7371;">
                        No previous or retired officer records associated with this organizational unit.
                    </div>
                `;
            }

            let deptBranchesSection = '';
            if (hasChildBranches) {
                const branchItems = unit.branches.map(b => `
                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; background: #faf8f5; border: 1px solid #e8e5e0; border-radius: 6px; font-size: 12px;">
                        <div>
                            <strong>${escapeHtml(b.unit_name)}</strong>
                            ${b.head_of_unit ? `<span style="color: #7a7371; margin-left: 8px;">${escapeHtml(b.head_of_unit)}</span>` : ''}
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span class="badge-branch-count" style="background: #574e4c; color: #fff; font-size: 10px;">${b.active_personnel_count || 0} Staff</span>
                            <button type="button" class="btn-table-action btn-inspect-subbranch" data-id="${b.org_unit_id}">View Unit</button>
                        </div>
                    </div>
                `).join('');

                deptBranchesSection = `
                    <div style="margin-top: 20px;">
                        <h4 style="font-size: 13px; font-weight: 700; color: #383130; margin-bottom: 8px;">Direct Sub-Units &amp; Branches (${unit.branches.length})</h4>
                        <div style="display: flex; flex-direction: column; gap: 6px;">
                            ${branchItems}
                        </div>
                    </div>
                `;
            }

            if (modalOrgBody) {
                modalOrgBody.innerHTML = `
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-bottom: 18px;">
                        <div style="background: #faf8f5; border: 1px solid #ebe8e4; border-radius: 6px; padding: 10px 12px; text-align: center;">
                            <div style="font-size: 11px; color: #7a7371; font-weight: 700;">Active Staff</div>
                            <div style="font-size: 18px; font-weight: 700; color: var(--slr-maroon);">${stats.total_active_personnel || 0}</div>
                        </div>
                        <div style="background: #faf8f5; border: 1px solid #ebe8e4; border-radius: 6px; padding: 10px 12px; text-align: center;">
                            <div style="font-size: 11px; color: #7a7371; font-weight: 700;">Technicians</div>
                            <div style="font-size: 18px; font-weight: 700; color: #1a4971;">${stats.active_technicians || 0}</div>
                        </div>
                        <div style="background: #faf8f5; border: 1px solid #ebe8e4; border-radius: 6px; padding: 10px 12px; text-align: center;">
                            <div style="font-size: 11px; color: #7a7371; font-weight: 700;">Located Assets</div>
                            <div style="font-size: 18px; font-weight: 700; color: var(--slr-ochre);">${stats.assets_located_count || 0}</div>
                        </div>
                        ${childBranchesCount > 0 ? `
                            <div style="background: #faf8f5; border: 1px solid #ebe8e4; border-radius: 6px; padding: 10px 12px; text-align: center;">
                                <div style="font-size: 11px; color: #7a7371; font-weight: 700;">Child Sub-Units</div>
                                <div style="font-size: 18px; font-weight: 700; color: #2d6a4f;">${childBranchesCount}</div>
                            </div>
                        ` : ''}
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin-bottom: 16px; font-size: 13px;">
                        <div>
                            <div style="color: #7a7371; font-size: 11px; font-weight: 700; margin-bottom: 2px;">Head of Unit / In-Charge</div>
                            <div style="font-weight: 600; color: #261f1e;">${escapeHtml(unit.head_of_unit || 'Pending')}</div>
                        </div>
                        <div>
                            <div style="color: #7a7371; font-size: 11px; font-weight: 700; margin-bottom: 2px;">Official Contact</div>
                            <div>Landline: ${escapeHtml(unit.contact_phone || 'Not recorded')}</div>
                            <div>Intercom Ext: ${escapeHtml(unit.intercom_extension || 'Not recorded')}</div>
                            ${unit.contact_email ? `<div>${escapeHtml(unit.contact_email)}</div>` : ''}
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <div style="color: #7a7371; font-size: 11px; font-weight: 700; margin-bottom: 2px;">Physical Facility Address</div>
                            <div>${escapeHtml(unit.address || 'Address not registered yet')}</div>
                        </div>
                        ${unit.notes ? `
                            <div style="grid-column: 1 / -1;">
                                <div style="color: #7a7371; font-size: 11px; font-weight: 700; margin-bottom: 2px;">Administrative Notes</div>
                                <div style="color: #4a4342;">${escapeHtml(unit.notes)}</div>
                            </div>
                        ` : ''}
                    </div>

                    <h4 style="font-size: 13px; font-weight: 700; color: #383130; margin-top: 18px; margin-bottom: 6px;">Appointed Branch Leadership</h4>
                    <div class="inspect-officers-grid">
                        ${aoCard}
                        ${boCard}
                    </div>

                    ${historyHtml}

                    <div style="margin-top: 20px;">
                        <h4 style="font-size: 13px; font-weight: 700; color: #383130; margin-bottom: 6px;">IT &amp; Network Infrastructure Specifications</h4>
                        ${unit.network_info ? `
                            <pre class="inspect-network-box">${escapeHtml(unit.network_info)}</pre>
                        ` : `
                            <div style="padding: 12px 16px; background: #faf9f7; border-radius: 6px; font-size: 12px; color: #7a7371;">
                                No network infrastructure, IP subnets, or VLAN information recorded for this unit.
                            </div>
                        `}
                    </div>

                    ${deptBranchesSection}
                `;

                modalOrgBody.querySelectorAll('.btn-inspect-subbranch').forEach(btn => {
                    btn.addEventListener('click', (e) => {
                        const subId = e.currentTarget.dataset.id;
                        if (subId) inspectOrgUnit(parseInt(subId, 10));
                    });
                });

                modalOrgBody.querySelectorAll('.btn-modal-assign-officer').forEach(btn => {
                    btn.addEventListener('click', (e) => {
                        const uid = parseInt(e.currentTarget.dataset.unitId, 10);
                        const oType = e.currentTarget.dataset.officerType || 'AO';
                        if (inspectOrgDialog) inspectOrgDialog.close();
                        openAssignOfficerModal(uid, oType);
                    });
                });

                modalOrgBody.querySelectorAll('.btn-modal-manage-officer').forEach(btn => {
                    btn.addEventListener('click', (e) => {
                        const userId = parseInt(e.currentTarget.dataset.userId, 10);
                        if (inspectOrgDialog) inspectOrgDialog.close();
                        openEditOfficerById(userId);
                    });
                });
            }
        } catch (e) {
            console.error('inspectOrgUnit error:', e);
            if (modalOrgBody) modalOrgBody.innerHTML = '<div style="padding: 24px; color: #8c2a2a; text-align: center;">Error loading organizational unit details.</div>';
        }
    }

    async function openAssignOfficerModal(orgUnitId, officerType = 'AO') {
        if (!createUserDialog || !createUserForm) return;
        createUserForm.reset();
        if (createUserMsg) createUserMsg.textContent = '';
        if (userPassword) userPassword.type = 'password';
        if (toggleUserPasswordBtn) {
            const eyeOpen = toggleUserPasswordBtn.querySelector('.eye-open-icon');
            const eyeClosed = toggleUserPasswordBtn.querySelector('.eye-closed-icon');
            if (eyeOpen && eyeClosed) {
                eyeOpen.style.display = 'block';
                eyeClosed.style.display = 'none';
            }
            toggleUserPasswordBtn.setAttribute('aria-label', 'Show password');
        }
        if (userRoleSelect) userRoleSelect.value = 'SYSTEM_USER';
        if (userDesignation) {
            userDesignation.value = officerType === 'BO' ? 'Branch Officer (BO)' : 'Administrative Officer (AO)';
        }

        await ensureOrgTreeLoaded();
        populateCascadingOrgDropdowns(userDeptSelect, userBranchSelect, userOrgUnit, orgUnitId);
        createUserDialog.showModal();
    }

    async function openEditOfficerById(userId) {
        if (!userId) return;
        if (!currentPersonnel || currentPersonnel.length === 0) {
            await loadPersonnel();
        }
        let person = (currentPersonnel || []).find((u) => Number(u.user_id) === Number(userId));
        if (!person) {
            await loadPersonnel();
            person = (currentPersonnel || []).find((u) => Number(u.user_id) === Number(userId));
        }
        if (person) {
            openEditUserDialog(person);
        } else {
            showGlobalNotice('Officer account record could not be loaded.', false);
        }
    }

    async function openOrgModal(mode = 'create', orgUnitId = null, parentDeptId = null, defaultType = 'branch') {
        if (!orgUnitDialog || !orgUnitForm) return;

        orgUnitForm.reset();
        populateOrgParentDropdown(currentOrgFlatTree);

        const syncOrgParentRequirement = () => {
            const isBranch = formOrgType && formOrgType.value === 'branch';
            if (formOrgParentWrap && formOrgParentId) {
                formOrgParentWrap.style.display = 'block';
                formOrgParentId.required = Boolean(isBranch);
            }
            const reqStar = document.querySelector('#form-org-parent-req');
            if (reqStar) {
                reqStar.style.display = isBranch ? 'inline' : 'none';
            }
        };

        if (mode === 'create') {
            const isTopLevelType = defaultType === 'sub_department' || defaultType === 'department';
            if (orgUnitDialogTitle) {
                orgUnitDialogTitle.textContent = parentDeptId
                    ? 'Register Branch / Operating Unit'
                    : (defaultType === 'sub_department' ? 'Register Sub-Department' : 'Register Organizational Unit');
            }
            if (formOrgUnitId) formOrgUnitId.value = '0';
            if (formOrgType) {
                formOrgType.value = defaultType || 'branch';
                formOrgType.disabled = false;
            }
            if (formOrgParentWrap && formOrgParentId) {
                formOrgParentWrap.style.display = 'block';
                if (parentDeptId) {
                    formOrgParentId.value = String(parentDeptId);
                } else if (isTopLevelType) {
                    formOrgParentId.value = '';
                }
            }
            syncOrgParentRequirement();
            if (formOrgStatusWrap) formOrgStatusWrap.style.display = 'none';
            if (formOrgStatus) formOrgStatus.value = 'active';

            orgUnitDialog.showModal();
        } else if (mode === 'edit' && orgUnitId) {
            if (orgUnitDialogTitle) orgUnitDialogTitle.textContent = 'Edit Organizational Unit';
            if (formOrgUnitId) formOrgUnitId.value = String(orgUnitId);

            try {
                const res = await window.api.get(`admin/org-units/detail?org_unit_id=${encodeURIComponent(orgUnitId)}`);
                if (res.status !== 'success' || !res.org_unit) {
                    showGlobalNotice('Failed to load unit details for editing.', false);
                    return;
                }
                const unit = res.org_unit;
                if (formOrgType) {
                    formOrgType.value = unit.unit_type;
                    formOrgType.disabled = false;
                }
                if (formOrgName) formOrgName.value = unit.unit_name || '';
                if (formOrgHead) formOrgHead.value = unit.head_of_unit || '';
                if (formOrgPhone) formOrgPhone.value = unit.contact_phone || '';
                if (formOrgIntercom) formOrgIntercom.value = unit.intercom_extension || '';
                if (formOrgEmail) formOrgEmail.value = unit.contact_email || '';
                if (formOrgAddress) formOrgAddress.value = unit.address || '';
                if (formOrgNetwork) formOrgNetwork.value = unit.network_info || '';
                if (formOrgNotes) formOrgNotes.value = unit.notes || '';

                if (formOrgParentWrap && formOrgParentId) {
                    formOrgParentWrap.style.display = 'block';
                    formOrgParentId.value = unit.parent_org_unit_id ? String(unit.parent_org_unit_id) : '';
                }
                syncOrgParentRequirement();

                if (formOrgStatusWrap) formOrgStatusWrap.style.display = 'block';
                if (formOrgStatus) formOrgStatus.value = unit.status || 'active';

                orgUnitDialog.showModal();
            } catch (err) {
                console.error('Error opening edit org modal:', err);
                showGlobalNotice('Error fetching organizational details.', false);
            }
        }
    }

    async function handleSaveOrgUnit(e) {
        e.preventDefault();
        const id = parseInt(formOrgUnitId ? formOrgUnitId.value : '0', 10);
        const isEdit = id > 0;

        const unitType = formOrgType ? formOrgType.value : 'branch';
        const parentVal = formOrgParentId ? formOrgParentId.value : '';
        const parentId = (parentVal && parentVal !== '0') ? parseInt(parentVal, 10) : null;

        if (unitType === 'branch' && !parentId) {
            window.toast('A subordinate branch must have a parent unit selected.', 'warning');
            return;
        }

        const payload = {
            unit_name: formOrgName ? formOrgName.value.trim() : '',
            unit_type: unitType,
            parent_org_unit_id: parentId,
            parent_unit_id: parentId,
            head_of_unit: formOrgHead ? formOrgHead.value.trim() : null,
            contact_phone: formOrgPhone ? formOrgPhone.value.trim() : null,
            intercom_extension: formOrgIntercom ? formOrgIntercom.value.trim() : null,
            contact_email: formOrgEmail ? formOrgEmail.value.trim() : null,
            address: formOrgAddress ? formOrgAddress.value.trim() : null,
            network_info: formOrgNetwork ? formOrgNetwork.value.trim() : null,
            notes: formOrgNotes ? formOrgNotes.value.trim() : null,
        };

        if (isEdit) {
            payload.org_unit_id = id;
            if (formOrgStatus) payload.status = formOrgStatus.value;
        }

        if (!payload.unit_name) {
            window.toast('Please specify a unit name.', 'warning');
            return;
        }

        const endpoint = isEdit ? 'admin/org-units/update' : 'admin/org-units';

        try {
            if (saveOrgUnitBtn) {
                saveOrgUnitBtn.disabled = true;
                saveOrgUnitBtn.textContent = 'Saving...';
            }

            const res = await window.api.post(endpoint, payload);
            if (res.status === 'success') {
                pendingOrgSaveFocus = {
                    createdId: !isEdit && res.org_unit_id ? Number(res.org_unit_id) : null,
                    parentId: parentId || null,
                    editedId: isEdit ? id : null,
                };
                showGlobalNotice(isEdit ? 'Organizational unit updated successfully.' : 'Organizational unit registered successfully.', true);
                if (orgUnitDialog) orgUnitDialog.close();
                await Promise.all([
                    loadOrganizations(),
                    loadOrgUnits()
                ]);
            } else {
                window.toast(res.message || 'Failed to save organizational unit.', 'danger');
            }
        } catch (err) {
            console.error('Save org unit error:', err);
            window.toast(err.message || 'An error occurred while saving.', 'danger');
        } finally {
            if (saveOrgUnitBtn) {
                saveOrgUnitBtn.disabled = false;
                saveOrgUnitBtn.textContent = 'Save Unit';
            }
        }
    }

    // Wire Organizations Event Handlers
    if (orgUnitForm) {
        orgUnitForm.addEventListener('submit', handleSaveOrgUnit);
    }

    if (formOrgType) {
        formOrgType.addEventListener('change', () => {
            const isBranch = formOrgType.value === 'branch';
            if (formOrgParentWrap && formOrgParentId) {
                formOrgParentWrap.style.display = 'block';
                formOrgParentId.required = isBranch;
            }
            const reqStar = document.querySelector('#form-org-parent-req');
            if (reqStar) {
                reqStar.style.display = isBranch ? 'inline' : 'none';
            }
        });
    }

    if (openCreateDeptBtn) {
        openCreateDeptBtn.addEventListener('click', () => openOrgModal('create', null, null, 'sub_department'));
    }

    if (openCreateBranchBtn) {
        openCreateBranchBtn.addEventListener('click', () => openOrgModal('create', null, selectedOrgUnitId || null, 'branch'));
    }

    if (refreshOrgsBtn) {
        refreshOrgsBtn.addEventListener('click', () => loadOrganizations());
    }

    if (orgStatusFilter) {
        orgStatusFilter.addEventListener('change', () => loadOrganizations());
    }

    if (orgOfficerFilter) {
        orgOfficerFilter.addEventListener('change', () => {
            const hasSearch = orgSearchInput ? orgSearchInput.value.trim().length > 0 : false;
            orgSearchShowingResults = orgOfficerFilter.value !== 'all' || hasSearch;
            renderOrganizationsTree();
        });
    }

    if (searchOrgsBtn) {
        searchOrgsBtn.addEventListener('click', () => {
            const val = orgSearchInput ? orgSearchInput.value : '';
            const hasOfficerFilter = orgOfficerFilter ? orgOfficerFilter.value !== 'all' : false;
            orgSearchShowingResults = val.trim().length > 0 || hasOfficerFilter;
            renderOrganizationsTree(val);
        });
    }

    let orgSearchDebounceTimer = null;
    if (orgSearchInput) {
        orgSearchInput.addEventListener('input', () => {
            clearTimeout(orgSearchDebounceTimer);
            orgSearchDebounceTimer = setTimeout(() => {
                const hasOfficerFilter = orgOfficerFilter ? orgOfficerFilter.value !== 'all' : false;
                orgSearchShowingResults = orgSearchInput.value.trim().length > 0 || hasOfficerFilter;
                renderOrganizationsTree(orgSearchInput.value);
            }, 180);
        });
        orgSearchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(orgSearchDebounceTimer);
                const hasOfficerFilter = orgOfficerFilter ? orgOfficerFilter.value !== 'all' : false;
                orgSearchShowingResults = orgSearchInput.value.trim().length > 0 || hasOfficerFilter;
                renderOrganizationsTree(orgSearchInput.value);
            }
        });
        orgSearchInput.addEventListener('search', () => {
            const hasOfficerFilter = orgOfficerFilter ? orgOfficerFilter.value !== 'all' : false;
            orgSearchShowingResults = orgSearchInput.value.trim().length > 0 || hasOfficerFilter;
            renderOrganizationsTree(orgSearchInput.value);
        });
    }

    if (closeInspectOrgBtn && inspectOrgDialog) {
        closeInspectOrgBtn.addEventListener('click', () => inspectOrgDialog.close());
    }
    if (xCloseInspectOrgBtn && inspectOrgDialog) {
        xCloseInspectOrgBtn.addEventListener('click', () => inspectOrgDialog.close());
    }
    if (inspectOrgDialog) {
        inspectOrgDialog.addEventListener('click', (e) => {
            const rect = inspectOrgDialog.getBoundingClientRect();
            const isInDialog = (rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                rect.left <= e.clientX && e.clientX <= rect.left + rect.width);
            if (!isInDialog) {
                inspectOrgDialog.close();
            }
        });
    }

    if (inspectEditOrgBtn) {
        inspectEditOrgBtn.addEventListener('click', () => {
            if (activeInspectOrgUnitId) {
                const idToEdit = activeInspectOrgUnitId;
                if (inspectOrgDialog) inspectOrgDialog.close();
                openOrgModal('edit', idToEdit);
            }
        });
    }

    async function deleteOrgUnitWithConfirm(orgUnitId, unitName = '') {
        if (!superAdminWorkspace || !orgUnitId) return;
        const label = unitName ? `"${unitName}"` : `Unit #${orgUnitId}`;
        const confirmed = await requestAdminConfirmation({
            title: `Delete ${label}?`,
            message: `Permanently delete ${label}? This is only permitted when no child branches, personnel accounts, assets, or maintenance records reference this unit.`,
            acceptLabel: 'Delete Unit',
            danger: true,
        });
        if (!confirmed) return;

        try {
            const match = findOrgNodeAndAncestors(currentOrgTree, orgUnitId);
            const parentId = match && match.ancestors.length > 0
                ? Number(match.ancestors[match.ancestors.length - 1].org_unit_id)
                : null;

            const res = await window.api.post('super-admin/org-units/delete', {
                org_unit_id: orgUnitId,
            });
            if (res.status === 'success') {
                if (Number(selectedOrgUnitId) === Number(orgUnitId)) {
                    selectedOrgUnitId = parentId || null;
                }
                showGlobalNotice(res.message || 'Organizational unit deleted permanently.', true);
                await Promise.all([
                    loadOrganizations(),
                    loadOrgUnits(),
                ]);
            } else {
                showGlobalNotice(res.message || 'Unable to delete organizational unit.', false);
            }
        } catch (err) {
            showGlobalNotice(err.message || 'Unable to delete organizational unit.', false);
        }
    }

    if (inspectDeleteOrgBtn) {
        inspectDeleteOrgBtn.addEventListener('click', () => {
            if (activeInspectOrgUnitId) {
                const idToDelete = activeInspectOrgUnitId;
                const nameToDelete = activeInspectOrgUnitName;
                if (inspectOrgDialog) inspectOrgDialog.close();
                deleteOrgUnitWithConfirm(idToDelete, nameToDelete);
            }
        });
    }

    if (cancelOrgUnitBtn && orgUnitDialog) {
        cancelOrgUnitBtn.addEventListener('click', () => orgUnitDialog.close());
    }

    if (toggleAllOrgsBtn) {
        toggleAllOrgsBtn.addEventListener('click', () => {
            allOrgsExpanded = !allOrgsExpanded;
            expandedOrgIds.clear();
            if (allOrgsExpanded) {
                collectExpandableOrgIds(currentOrgTree).forEach((id) => expandedOrgIds.add(id));
            }
            syncToggleAllOrgsBtn();
            renderOrganizationsTree();
        });
    }

    if (orgsTreeContainer) {
        const selectOrgFromElement = (targetId) => {
            if (targetId === 'all') {
                selectedOrgUnitId = null;
                orgSearchShowingResults = false;
            } else {
                const numId = parseInt(targetId, 10);
                if (!numId) return;
                selectedOrgUnitId = numId;
                orgSearchShowingResults = false;
                expandOrgAncestors(numId);
                const found = findOrgNodeAndAncestors(currentOrgTree, numId);
                if (found && getOrgChildren(found.node).length > 0) {
                    expandedOrgIds.add(numId);
                }
            }
            renderOrganizationsTree();
        };

        orgsTreeContainer.addEventListener('click', (e) => {
            const toggleBtn = e.target.closest('.org-tree-toggle[data-toggle-org]');
            if (toggleBtn) {
                e.stopPropagation();
                const id = parseInt(toggleBtn.dataset.toggleOrg, 10);
                if (id) {
                    if (expandedOrgIds.has(id)) {
                        expandedOrgIds.delete(id);
                    } else {
                        expandedOrgIds.add(id);
                    }
                    allOrgsExpanded = false;
                    syncToggleAllOrgsBtn();
                    renderOrganizationsTree();
                }
                return;
            }

            const backSearchBtn = e.target.closest('.btn-back-search-results');
            if (backSearchBtn) {
                e.stopPropagation();
                orgSearchShowingResults = true;
                renderOrganizationsTree();
                return;
            }

            const inspectBtn = e.target.closest('.btn-inspect-org');
            if (inspectBtn && inspectBtn.dataset.id) {
                e.stopPropagation();
                inspectOrgUnit(parseInt(inspectBtn.dataset.id, 10));
                return;
            }

            const editBtn = e.target.closest('.btn-edit-org');
            if (editBtn && editBtn.dataset.id) {
                e.stopPropagation();
                openOrgModal('edit', parseInt(editBtn.dataset.id, 10));
                return;
            }

            const deleteBtn = e.target.closest('.btn-delete-org');
            if (deleteBtn && deleteBtn.dataset.id) {
                e.stopPropagation();
                deleteOrgUnitWithConfirm(parseInt(deleteBtn.dataset.id, 10), deleteBtn.dataset.name || '');
                return;
            }

            const addBranchBtn = e.target.closest('.btn-add-subbranch');
            if (addBranchBtn && addBranchBtn.dataset.deptId) {
                e.stopPropagation();
                openOrgModal('create', null, parseInt(addBranchBtn.dataset.deptId, 10), 'branch');
                return;
            }

            const assignOfficerBtn = e.target.closest('.btn-assign-officer');
            if (assignOfficerBtn && assignOfficerBtn.dataset.unitId) {
                e.stopPropagation();
                openAssignOfficerModal(
                    parseInt(assignOfficerBtn.dataset.unitId, 10),
                    assignOfficerBtn.dataset.officerType || 'AO'
                );
                return;
            }

            const manageOfficerBtn = e.target.closest('.btn-manage-officer');
            if (manageOfficerBtn && manageOfficerBtn.dataset.userId) {
                e.stopPropagation();
                openEditOfficerById(parseInt(manageOfficerBtn.dataset.userId, 10));
                return;
            }

            const selectEl = e.target.closest('[data-select-org]');
            if (selectEl) {
                selectOrgFromElement(selectEl.dataset.selectOrg);
            }
        });
    }

    // -------------------------------------------------------------------------
    // 6. Event Listeners & Modals Handlers
    // -------------------------------------------------------------------------

    function renderTicketEvents(events) {
        if (!modalTicketEvents) return;
        const eventCount = Array.isArray(events) ? events.length : 0;
        if (modalEventsCount) modalEventsCount.textContent = eventCount;
        if (events && events.length > 0) {
            modalTicketEvents.innerHTML = events.map((ev) => {
                const et = String(ev.event_type || '').toLowerCase();
                let dotClass = 'event-dot-default';
                let isComment = false;
                if (et.includes('comment')) {
                    dotClass = 'event-dot-comment';
                    isComment = true;
                } else if (et.includes('inspect')) {
                    dotClass = 'event-dot-inspection';
                    isComment = et.includes('note') || et.includes('comment');
                } else if (et.includes('severity')) dotClass = 'event-dot-severity';
                else if (et.includes('assign')) dotClass = 'event-dot-assigned';
                else if (et.includes('resolve') || et.includes('close')) dotClass = 'event-dot-resolved';
                else if (et.includes('reject')) dotClass = 'event-dot-rejected';
                else if (et.includes('submit') || et.includes('create')) dotClass = 'event-dot-submitted';

                let formattedType = formatTitleCase(ev.event_type || '');
                if (et === 'admin_comment' || et === 'comment') {
                    formattedType = 'Admin Note';
                } else if (et === 'inspection_logged') {
                    formattedType = 'Inspection Conducted';
                } else if (et === 'inspection_comment_added') {
                    formattedType = 'Inspection Note';
                }
                const timeStr = String(ev.occurred_at || '').slice(0, 16).replace('T', ' ');
                const actorHtml = ev.actor_name ? `<span class="ticket-event-actor">&bull; ${escapeHtml(ev.actor_name)}</span>` : '';

                return `
                    <div class="ticket-event-row ${isComment ? 'is-comment' : ''}">
                        <div class="ticket-event-lead">
                            <span class="ticket-event-dot ${dotClass}" aria-hidden="true"></span>
                            <span class="ticket-event-name">${escapeHtml(formattedType)}${actorHtml}</span>
                        </div>
                        <span class="ticket-event-timestamp">${escapeHtml(timeStr)}</span>
                        ${ev.event_details ? `<div class="ticket-event-desc">${escapeHtml(ev.event_details)}</div>` : ''}
                        ${ev.reason ? `<div class="ticket-event-reason">Reason: ${escapeHtml(ev.reason)}</div>` : ''}
                    </div>
                `;
            }).join('');
            modalTicketEvents.scrollTop = modalTicketEvents.scrollHeight;
        } else {
            modalTicketEvents.innerHTML = '<div class="ticket-events-empty">No prior audit events recorded.</div>';
        }
    }

    function renderAdminTicketInspections(inspections) {
        if (!modalTicketInspections) return;
        const count = Array.isArray(inspections) ? inspections.length : 0;
        if (modalInspectionsCount) modalInspectionsCount.textContent = count;

        if (count === 0) {
            modalTicketInspections.innerHTML = '<div class="ticket-events-empty" style="padding: 14px; background: #faf9f7; border-radius: 6px; border: 1px dashed #dcd7d2;">No technician diagnostic inspections recorded for this ticket yet.</div>';
            return;
        }

        const typeLabels = {
            on_site: 'On-Site Visit',
            workshop: 'Workshop Diagnostic',
            remote: 'Remote Diagnostic',
            follow_up: 'Follow-Up Inspection',
        };

        modalTicketInspections.innerHTML = inspections.map((insp) => {
            const inspId = Number(insp.inspection_id);
            const typeKey = insp.inspection_type || 'on_site';
            const typeTitle = typeLabels[typeKey] || 'Inspection';
            const cond = (insp.observed_condition || 'faulty').toLowerCase();
            const dateStr = insp.inspected_at ? escapeHtml(String(insp.inspected_at).slice(0, 16).replace('T', ' ')) : '';
            const locationStr = insp.location_name ? escapeHtml(insp.location_name) : '';
            const techName = insp.technician_name ? escapeHtml(insp.technician_name) : 'Technician';
            const techPhone = insp.technician_contact ? escapeHtml(insp.technician_contact) : '';
            const findings = escapeHtml(insp.findings || '');
            const comments = insp.comments ? escapeHtml(insp.comments) : '';
            const notes = Array.isArray(insp.notes) ? insp.notes : [];

            const notesHtml = notes.map((note) => {
                const noteDate = note.created_at ? escapeHtml(String(note.created_at).slice(0, 16).replace('T', ' ')) : '';
                const author = escapeHtml(note.author_name || 'Staff');
                const role = note.author_role ? `(${escapeHtml(note.author_role)})` : '';
                return `
                    <div class="inspection-note-item">
                        <div class="inspection-note-meta">
                            <strong>${author}</strong> <span class="note-role">${role}</span> &bull; <span>${noteDate}</span>
                        </div>
                        <p class="inspection-note-text">${escapeHtml(note.note_text || '')}</p>
                    </div>
                `;
            }).join('');

            return `
                <div class="inspection-card" data-inspection-id="${inspId}">
                    <div class="inspection-card-header">
                        <div class="inspection-header-left">
                            <span class="inspection-type-pill type-${typeKey}">${typeTitle}</span>
                            <span class="badge condition-${cond}" style="font-size: 11px;">Condition: ${formatTitleCase(cond)}</span>
                            ${locationStr ? `<span class="inspection-location-tag">📍 ${locationStr}</span>` : ''}
                        </div>
                        <div class="inspection-header-right">
                            <span class="inspection-date">${window.SLR_UI.getIcon('clock', 14)} ${dateStr}</span>
                        </div>
                    </div>

                    <div class="inspection-card-body">
                        <div class="inspection-findings-block">
                            <span class="inspection-field-title">Findings &amp; Diagnosis</span>
                            <p class="inspection-findings-text">${findings}</p>
                        </div>

                        ${comments ? `
                            <div class="inspection-remarks-block">
                                <span class="inspection-field-title">Remarks &amp; Recommendations</span>
                                <p class="inspection-remarks-text">${comments}</p>
                            </div>
                        ` : ''}

                        <div class="inspection-tech-info">
                            <span>Inspected by: <strong>${techName}</strong> ${techPhone ? `<a href="tel:${techPhone}" class="ticket-phone-link">${window.SLR_UI.getIcon('phone', 14)} ${techPhone}</a>` : ''}</span>
                        </div>
                    </div>

                    ${notes.length > 0 ? `
                        <div class="inspection-notes-section">
                            <div class="inspection-notes-header">
                                <span class="inspection-notes-title">Follow-Up Comments &amp; Notes (${notes.length})</span>
                            </div>
                            <div class="inspection-notes-thread">${notesHtml}</div>
                        </div>
                    ` : ''}
                </div>
            `;
        }).join('');
    }

    // Global click handler for ticket action buttons (Assign, Reject, View Details)
    document.addEventListener('click', async (event) => {
        const btn = event.target.closest('button');
        if (!btn) return;

        const ticketId = parseInt(btn.dataset.id, 10);
        if (!ticketId) return;

        let ticket = currentTickets.find((t) => parseInt(t.ticket_id, 10) === ticketId);
        if (!ticket && (btn.classList.contains('view-ticket-btn') || btn.classList.contains('admin-confirm-rcv-table-btn'))) {
            try {
                const res = await window.api.get(`admin/tickets/detail?id=${ticketId}`);
                if (res && res.status === 'success' && res.ticket) {
                    ticket = res.ticket;
                }
            } catch (err) {
                console.error('Failed to load ticket details:', err);
            }
        }
        if (!ticket) return;

        if (btn.classList.contains('admin-confirm-rcv-table-btn')) {
            if (!ticket.handovers) {
                try {
                    const res = await window.api.get(`admin/tickets/detail?id=${ticketId}`);
                    if (res && res.status === 'success' && res.ticket) {
                        ticket = Object.assign(ticket, res.ticket);
                    }
                } catch (err) {
                    console.error('Failed to load handover details:', err);
                }
            }
            openAdminConfirmReceivedModal(ticket);
        } else if (btn.classList.contains('assign-ticket-btn')) {
            activeActionTicketId = ticketId;
            if (assignTicketInfo) {
                assignTicketInfo.textContent = `Assigning Incident ${ticket.ticket_number} (Equipment: ${ticket.serial_number} - ${ticket.type_name}) at ${ticket.submitter_unit_name}.`;
            }
            if (assignNotes) assignNotes.value = '';
            if (assignModalMsg) assignModalMsg.textContent = '';
            assignDialog.showModal();
        } else if (btn.classList.contains('reject-ticket-btn')) {
            activeActionTicketId = ticketId;
            if (rejectTicketInfo) {
                rejectTicketInfo.textContent = `Document reason for rejecting Incident ${ticket.ticket_number} submitted by ${ticket.affected_worker_name}.`;
            }
            if (rejectReasonInput) rejectReasonInput.value = '';
            if (rejectModalMsg) rejectModalMsg.textContent = '';
            rejectDialog.showModal();
        } else if (btn.classList.contains('reclassify-severity-btn')) {
            activeActionTicketId = ticketId;
            const currentSev = btn.dataset.severity || ticket.severity || 'medium';
            if (reclassifySelect) reclassifySelect.value = currentSev;
            if (reclassifyInfo) {
                reclassifyInfo.textContent = `Adjust severity weighting for Ticket ${ticket.ticket_number} (${ticket.serial_number}).`;
            }
            if (reclassifyMsg) reclassifyMsg.textContent = '';
            if (reclassifyDialog) reclassifyDialog.showModal();
        } else if (btn.classList.contains('view-ticket-btn')) {
            if (modalTicketNum) modalTicketNum.textContent = ticket.ticket_number;
            if (modalTicketStatus) {
                modalTicketStatus.className = `status-badge status-${ticket.status}`;
                modalTicketStatus.textContent = formatStatusBadgeText(ticket.status || 'submitted');
            }
            if (modalTicketSeverity) {
                const sev = ticket.severity || 'medium';
                modalTicketSeverity.className = `ticket-severity-badge severity-${sev}`;
                modalTicketSeverity.innerHTML = `<span class="severity-dot"></span> ${formatSeverityBadgeText(sev)} Priority`;
            }
            if (modalTicketDept) {
                const subDept = ticket.submitter_parent_unit_name || ticket.submitter_unit_name || 'Railway Department';
                const branch = ticket.submitter_parent_unit_name ? ticket.submitter_unit_name : (ticket.submitter_unit_type === 'sub_department' ? 'Main Headquarters' : ticket.submitter_unit_name || 'Operating Facility');
                const submittedAt = ticket.created_at ? `Submitted ${formatDate(ticket.created_at)}` : '';
                const assignedPart = ticket.assigned_technician_name ? `Assigned: ${ticket.assigned_technician_name}` : '';
                modalTicketDept.textContent = [ `${subDept} / ${branch}`, submittedAt, assignedPart ].filter(Boolean).join(' • ');
            }
            if (modalTicketSummary) {
                const prob = ticket.problem_name || ticket.manual_problem_description || 'General Fault';
                const empNoBadge = ticket.affected_worker_employee_no
                    ? `<span class="field-emp-no">(${escapeHtml(ticket.affected_worker_employee_no)})</span>`
                    : '';
                const subDept = ticket.submitter_parent_unit_name || ticket.submitter_unit_name || 'Railway Department';
                const branch = ticket.submitter_parent_unit_name ? ticket.submitter_unit_name : (ticket.submitter_unit_type === 'sub_department' ? 'Main Headquarters' : ticket.submitter_unit_name || 'Operating Facility');
                const contactPhone = ticket.contact_number || ticket.submitter_contact_number || ticket.submitter_unit_contact_phone || '';
                const submitterPhone = ticket.submitter_contact_number && ticket.submitter_contact_number !== ticket.contact_number
                    ? `<span class="inspect-muted">(Tel: ${escapeHtml(ticket.submitter_contact_number)})</span>`
                    : '';

                const handovers = Array.isArray(ticket.handovers) ? ticket.handovers : [];
                const latestH = handovers.length > 0 ? handovers[handovers.length - 1] : (ticket.latest_handover || null);
                let custodySectionHtml = '';

                if (ticket.status === 'device_in_transit') {
                    custodySectionHtml = `
                        <div class="ticket-custody-banner is-transit">
                            <h3 class="ticket-custody-title">
                                ${window.SLR_UI.getIcon('box', 16)} Equipment In Transit to Workshop (GMR Office ICT Branch)
                            </h3>
                            <div class="ticket-custody-meta">
                                <span><strong>Carrier:</strong> ${escapeHtml(latestH?.carrier_name || 'Designated Staff')} ${latestH?.carrier_contact ? `(${escapeHtml(latestH.carrier_contact)})` : ''}</span>
                                <span><strong>Dispatched:</strong> ${latestH?.dispatched_at ? formatDate(latestH.dispatched_at) : (latestH?.handover_at ? formatDate(latestH.handover_at) : 'In transit')}</span>
                                ${latestH?.notes ? `<span><strong>Notes:</strong> ${escapeHtml(latestH.notes)}</span>` : ''}
                            </div>
                            <div class="ticket-custody-actions">
                                <button type="button" class="btn-inspect-blue" id="admin-trigger-rcv-btn">
                                    Confirm Equipment Receipt at Workshop
                                </button>
                            </div>
                        </div>
                    `;
                } else if (ticket.status === 'device_received') {
                    custodySectionHtml = `
                        <div class="ticket-custody-banner is-received">
                            <h3 class="ticket-custody-title">
                                ${window.SLR_UI.getIcon('check', 16)} Equipment Received at Workshop — Under Repair
                            </h3>
                            <div class="ticket-custody-meta">
                                <span><strong>Received By:</strong> ${escapeHtml(latestH?.received_by_name || 'Workshop Staff')}${latestH?.received_confirmed_at ? ` on ${formatDate(latestH.received_confirmed_at)}` : ''}</span>
                                ${latestH?.receipt_notes ? `<span><strong>Arrival Notes:</strong> ${escapeHtml(latestH.receipt_notes)}</span>` : ''}
                            </div>
                        </div>
                    `;
                } else if (ticket.status === 'handover_requested') {
                    custodySectionHtml = `
                        <div class="ticket-custody-banner is-requested">
                            <h3 class="ticket-custody-title">
                                ${window.SLR_UI.getIcon('alert-triangle', 16)} Workshop Handover Requested
                            </h3>
                            <div class="ticket-custody-meta">
                                <span>Handover to <strong>GMR Office ICT Branch</strong> requested by technician.</span>
                                ${latestH?.notes ? `<span><strong>Reason:</strong> ${escapeHtml(latestH.notes)}</span>` : ''}
                            </div>
                        </div>
                    `;
                }

                const hasResolution = Boolean(ticket.resolution_summary);

                modalTicketSummary.innerHTML = `
                    <div class="ticket-summary-cards">
                        <section class="ticket-summary-card">
                            <h3 class="ticket-summary-card-title">Reporter &amp; Contact</h3>
                            <div class="ticket-summary-card-body">
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Affected Staff</span>
                                    <span class="inspect-field-val">${escapeHtml(ticket.affected_worker_name || 'Not specified')} ${empNoBadge}</span>
                                </div>
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Contact Phone</span>
                                    <span class="inspect-field-val">${contactPhone ? `<a href="tel:${escapeHtml(contactPhone)}" class="ticket-phone-link">${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(contactPhone)}</a>` : '<span class="inspect-muted">Not recorded</span>'}</span>
                                </div>
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Submitted By</span>
                                    <span class="inspect-field-val">${escapeHtml(ticket.submitter_name || 'AO/BO')} ${submitterPhone}</span>
                                </div>
                            </div>
                        </section>

                        <section class="ticket-summary-card">
                            <h3 class="ticket-summary-card-title">Location &amp; Assignment</h3>
                            <div class="ticket-summary-card-body">
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Sub-Department</span>
                                    <span class="inspect-field-val">${escapeHtml(subDept)}</span>
                                </div>
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Branch / Facility</span>
                                    <span class="inspect-field-val">${escapeHtml(branch)}</span>
                                </div>
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Assigned Technician</span>
                                    <span class="inspect-field-val">${ticket.assigned_technician_name ? escapeHtml(ticket.assigned_technician_name) : '<span class="inspect-muted">Unassigned</span>'}</span>
                                </div>
                            </div>
                        </section>

                        <section class="ticket-summary-card">
                            <h3 class="ticket-summary-card-title">Equipment &amp; Fault</h3>
                            <div class="ticket-summary-card-body">
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Hardware Asset</span>
                                    <span class="inspect-field-val"><code>${escapeHtml(ticket.serial_number || 'N/A')}</code> <span class="inspect-muted">${escapeHtml(ticket.type_name || 'Equipment')}</span></span>
                                </div>
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Reported Category</span>
                                    <span class="inspect-field-val">${escapeHtml(prob)}</span>
                                </div>
                                ${ticket.created_at ? `
                                <div class="inspect-field">
                                    <span class="inspect-field-label">Logged At</span>
                                    <span class="inspect-field-val">${escapeHtml(formatDate(ticket.created_at))}</span>
                                </div>
                                ` : ''}
                            </div>
                        </section>
                    </div>

                    ${custodySectionHtml}

                    <div class="ticket-narrative-grid ${hasResolution ? '' : 'is-single'}">
                        <div class="ticket-inspect-section">
                            <h3 class="ticket-inspect-section-title">Problem Description</h3>
                            <div class="ticket-inspect-text-box">${escapeHtml(ticket.problem_details || 'No detailed diagnostic description provided.')}</div>
                        </div>

                        ${hasResolution ? `
                            <div class="ticket-inspect-section">
                                <h3 class="ticket-inspect-section-title">Technician Resolution</h3>
                                <div class="ticket-inspect-resolution-box">${escapeHtml(ticket.resolution_summary)}</div>
                            </div>
                        ` : ''}
                    </div>

                    ${renderTicketAttachments(ticket.attachments)}
                `;

                const triggerRcvBtn = modalTicketSummary.querySelector('#admin-trigger-rcv-btn');
                if (triggerRcvBtn) {
                    triggerRcvBtn.addEventListener('click', () => openAdminConfirmReceivedModal(ticket));
                }
            }
            currentAdminViewTicket = ticket;
            if (commentTicketIdInput) commentTicketIdInput.value = ticket.ticket_id || '';
                        if (adminTicketCommentInput) adminTicketCommentInput.value = '';
                        if (adminTicketCommentMsg) {
                            adminTicketCommentMsg.textContent = '';
                            adminTicketCommentMsg.className = 'ticket-comment-feedback';
                        }
                        renderTicketEvents(ticket.events || []);
                        renderAdminTicketInspections(ticket.inspections || []);
                        switchTicketInspectTab('events');

                        // Render Contextual Action Buttons in View Ticket Modal Footer
                        const contextActions = document.querySelector('#modal-ticket-context-actions');
                        if (contextActions) {
                            const isTriage = ticket.status === 'submitted' || ticket.status === 'reopened';
                            const isAssigned = ['assigned', 'acknowledged', 'in_progress', 'handover_requested', 'device_in_transit', 'device_received'].includes(ticket.status);
                            const isInTransit = ticket.status === 'device_in_transit';

                            let actionsHtml = '';
                            if (isTriage) {
                                actionsHtml = `
                                    <button type="button" class="btn-inspect-primary modal-action-assign-btn">
                                        Assign Technician
                                    </button>
                                    <button type="button" class="btn-inspect-danger modal-action-reject-btn">
                                        Reject
                                    </button>
                                `;
                            } else if (isAssigned) {
                                actionsHtml = `
                                    <button type="button" class="btn-inspect-outline modal-action-assign-btn">
                                        Reassign
                                    </button>
                                `;
                            } else if (isInTransit) {
                                actionsHtml = `
                                    <button type="button" class="btn-inspect-blue modal-action-rcv-btn">
                                        Confirm Receipt
                                    </button>
                                `;
                            }
                            contextActions.innerHTML = actionsHtml;

                            const modalAssignBtn = contextActions.querySelector('.modal-action-assign-btn');
                            if (modalAssignBtn) {
                                modalAssignBtn.addEventListener('click', async () => {
                                    viewDialog.close();
                                    activeActionTicketId = ticket.ticket_id;
                                    if (assignTechSelect && assignTechSelect.options.length <= 1) {
                                        await loadTechnicians();
                                    }
                                    if (assignTicketInfo) {
                                        assignTicketInfo.textContent = isAssigned
                                            ? `Reassigning Incident ${ticket.ticket_number} (Equipment: ${ticket.serial_number} - ${ticket.type_name}) at ${ticket.submitter_unit_name}.`
                                            : `Assigning Incident ${ticket.ticket_number} (Equipment: ${ticket.serial_number} - ${ticket.type_name}) at ${ticket.submitter_unit_name}.`;
                                    }
                                    if (assignNotes) assignNotes.value = '';
                                    if (assignModalMsg) assignModalMsg.textContent = '';
                                    assignDialog.showModal();
                                });
                            }

                            const modalRejectBtn = contextActions.querySelector('.modal-action-reject-btn');
                            if (modalRejectBtn) {
                                modalRejectBtn.addEventListener('click', () => {
                                    viewDialog.close();
                                    activeActionTicketId = ticket.ticket_id;
                                    if (rejectTicketInfo) {
                                        rejectTicketInfo.textContent = `Document reason for rejecting Incident ${ticket.ticket_number} submitted by ${ticket.affected_worker_name || 'Railway Staff'}.`;
                                    }
                                    if (rejectReasonInput) rejectReasonInput.value = '';
                                    if (rejectModalMsg) rejectModalMsg.textContent = '';
                                    rejectDialog.showModal();
                                });
                            }

                            const modalRcvBtn = contextActions.querySelector('.modal-action-rcv-btn');
                            if (modalRcvBtn) {
                                modalRcvBtn.addEventListener('click', () => {
                                    viewDialog.close();
                                    openAdminConfirmReceivedModal(ticket);
                                });
                            }
                        }

                        viewDialog.showModal();
                    }
    });

    // Administrative Ticket Comment Submit
    if (adminTicketCommentForm) {
        adminTicketCommentForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const tid = parseInt(commentTicketIdInput ? commentTicketIdInput.value : 0, 10);
            const commentText = adminTicketCommentInput ? adminTicketCommentInput.value.trim() : '';

            if (!tid) {
                if (adminTicketCommentMsg) {
                    adminTicketCommentMsg.className = 'ticket-comment-feedback is-error';
                    adminTicketCommentMsg.textContent = 'Invalid ticket reference.';
                }
                return;
            }

            if (commentText.length < 3) {
                if (adminTicketCommentMsg) {
                    adminTicketCommentMsg.className = 'ticket-comment-feedback is-error';
                    adminTicketCommentMsg.textContent = 'Note must be at least 3 characters.';
                }
                return;
            }

            if (btnSubmitTicketComment) btnSubmitTicketComment.disabled = true;
            if (adminTicketCommentMsg) {
                adminTicketCommentMsg.className = 'ticket-comment-feedback';
                adminTicketCommentMsg.textContent = 'Recording note...';
            }

            try {
                const res = await window.api.post('admin/tickets/comment', {
                    ticket_id: tid,
                    comment: commentText
                });

                if (res.status === 'success') {
                    if (adminTicketCommentInput) adminTicketCommentInput.value = '';
                    if (adminTicketCommentMsg) {
                        adminTicketCommentMsg.className = 'ticket-comment-feedback is-success';
                        adminTicketCommentMsg.textContent = res.message || 'Administrative note recorded.';
                    }

                    // Refresh ticket details in-place
                    try {
                        const fresh = await window.api.get(`admin/tickets/detail?id=${tid}`);
                        if (fresh.status === 'success' && fresh.ticket) {
                            renderTicketEvents(fresh.ticket.events || []);
                        const memTicket = currentTickets.find((t) => parseInt(t.ticket_id, 10) === tid);
                        if (memTicket) {
                            memTicket.events = fresh.ticket.events;
                        }
                        }
                    } catch (loadErr) {
                        console.error('Failed to reload events:', loadErr);
                    }
                } else {
                    if (adminTicketCommentMsg) {
                        adminTicketCommentMsg.className = 'ticket-comment-feedback is-error';
                        adminTicketCommentMsg.textContent = res.message || 'Unable to record note.';
                    }
                }
            } catch (err) {
                if (adminTicketCommentMsg) {
                    adminTicketCommentMsg.className = 'ticket-comment-feedback is-error';
                    adminTicketCommentMsg.textContent = err.message || 'Server error occurred.';
                }
            } finally {
                if (btnSubmitTicketComment) btnSubmitTicketComment.disabled = false;
            }
        });
    }

    // Admin Workshop Receipt Handling
    const adminConfirmReceivedDialog = document.querySelector('#admin-confirm-received-dialog');
    const adminConfirmReceivedForm = document.querySelector('#admin-confirm-received-form');
    const adminCloseConfirmRcvBtn = document.querySelector('#admin-close-confirm-rcv-btn');

    function openAdminConfirmReceivedModal(ticket) {
        if (!adminConfirmReceivedDialog || !ticket) return;
        document.querySelector('#admin-confirm-rcv-ticket-id').value = ticket.ticket_id;
        adminConfirmReceivedForm.reset();
        const msgEl = document.querySelector('#admin-confirm-rcv-modal-msg');
        if (msgEl) msgEl.style.display = 'none';

        const user = window.auth ? (window.auth.currentUser || (typeof window.auth.getUser === 'function' ? window.auth.getUser() : null)) : null;
        if (user) {
            const nameInput = document.querySelector('#admin-confirm-rcv-name');
            const empInput = document.querySelector('#admin-confirm-rcv-emp');
            if (nameInput) nameInput.value = user.full_name || user.username || 'Workshop Admin';
            if (empInput) empInput.value = user.employee_number || '';
        }

        const carrierInfoBox = document.querySelector('#admin-confirm-rcv-carrier-info');
        if (carrierInfoBox) {
            const handovers = Array.isArray(ticket.handovers) ? ticket.handovers : [];
            const latest = handovers.length > 0 ? handovers[handovers.length - 1] : (ticket.latest_handover || null);
            carrierInfoBox.innerHTML = `
                <strong>Ticket:</strong> ${escapeHtml(ticket.ticket_number)} &bull; <strong>Asset:</strong> ${escapeHtml(ticket.serial_number || '—')}<br>
                <strong>Destination Workshop:</strong> ${escapeHtml(latest?.expected_recipient_name || 'GMR Office ICT Branch')}<br>
                <strong>Carrier / Staff:</strong> ${escapeHtml(latest?.carrier_name || 'Carrier')} ${latest?.carrier_contact ? `(${escapeHtml(latest.carrier_contact)})` : ''}<br>
                <strong>Dispatched At:</strong> ${latest?.dispatched_at ? formatDate(latest.dispatched_at) : 'In transit'}<br>
                <strong>Package Notes:</strong> ${escapeHtml(latest?.notes || 'Hardware in box')}
            `;
        }

        if (typeof adminConfirmReceivedDialog.showModal === 'function') {
            adminConfirmReceivedDialog.showModal();
        }
    }

    if (adminCloseConfirmRcvBtn) {
        adminCloseConfirmRcvBtn.addEventListener('click', () => adminConfirmReceivedDialog.close());
    }

    if (adminConfirmReceivedForm) {
        adminConfirmReceivedForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#admin-confirm-rcv-modal-msg');
            if (msgEl) msgEl.style.display = 'none';
            const submitBtn = document.querySelector('#admin-submit-confirm-rcv-btn');
            const tid = Number(document.querySelector('#admin-confirm-rcv-ticket-id').value);

            try {
                submitBtn.disabled = true;
                const notes = document.querySelector('#admin-confirm-rcv-notes').value.trim();
                const res = await window.api.post('technician/tickets/confirm-device-received', {
                    ticket_id: tid,
                    received_by_name: document.querySelector('#admin-confirm-rcv-name').value.trim(),
                    received_by_employee_no: document.querySelector('#admin-confirm-rcv-emp').value.trim(),
                    receipt_notes: notes,
                    condition_notes: notes,
                });
                if (res.status === 'success') {
                    adminConfirmReceivedDialog.close();
                    if (viewDialog && viewDialog.open) viewDialog.close();
                    showGlobalNotice('Equipment receipt confirmed. Ticket updated to Device Received.');
                    await Promise.all([loadOverviewMetrics(), loadTickets()]);
                }
            } catch (err) {
                if (msgEl) {
                    msgEl.textContent = err.message || 'Unable to confirm device receipt.';
                    msgEl.style.display = 'block';
                }
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

    // Admin Official Ticket Printing
    const adminPrintTicketBtn = document.querySelector('#admin-print-ticket-btn');
    if (adminPrintTicketBtn) {
        adminPrintTicketBtn.addEventListener('click', () => {
            if (!currentAdminViewTicket) return;
            const t = currentAdminViewTicket;
            const printValue = (selector, val) => {
                const el = document.querySelector(selector);
                if (el) el.textContent = val || '—';
            };

            printValue('#print-ticket-number', t.ticket_number);
            printValue('#print-ticket-status', formatStatusBadgeText(t.status || 'submitted'));
            printValue('#print-ticket-priority', formatSeverityBadgeText(t.severity || 'medium'));
            printValue('#print-ticket-submitted', formatDate(t.created_at));
            printValue('#print-ticket-assigned', t.assigned_at ? formatDate(t.assigned_at) : 'Not yet assigned');

            const dept = [t.submitter_parent_unit_name, t.submitter_unit_name].filter(Boolean).join(' / ') || 'Railway Department';
            printValue('#print-ticket-department', dept);
            printValue('#print-ticket-worker', t.affected_worker_name || 'Staff');
            printValue('#print-ticket-contact', t.contact_number || '—');
            printValue('#print-ticket-submitter', t.submitter_name || 'Department Officer');

            printValue('#print-ticket-asset', `${t.type_name || 'Equipment'} · ${t.serial_number || '—'}`);
            printValue('#print-ticket-serial', t.serial_number || '—');
            printValue('#print-ticket-type', t.type_name || 'Hardware Asset');
            printValue('#print-ticket-model', t.model || 'Standard Configuration');

            printValue('#print-ticket-technician', t.assigned_technician_name || 'Unassigned');
            printValue('#print-ticket-technician-contact', t.assigned_technician_contact || '—');
            printValue('#print-ticket-handling', 'Central ICT Support Desk');

            printValue('#print-ticket-reason', t.problem_name || t.manual_problem_description || 'Hardware Issue');
            printValue('#print-ticket-description', t.problem_details || 'No detailed problem description provided.');
            printValue('#print-ticket-resolution-status', (t.status === 'resolved' || t.status === 'closed') ? `Resolved (${t.status})` : 'Pending resolution');
            printValue('#print-ticket-resolution-notes', t.resolution_summary || 'Diagnostic inspection and technical maintenance underway.');

            const handovers = Array.isArray(t.handovers) ? t.handovers : [];
            const latestH = handovers.length > 0 ? handovers[handovers.length - 1] : (t.latest_handover || null);
            const handoverCard = document.querySelector('#print-ticket-handover-card');
            if (handoverCard) {
                const hasHandover = Boolean(latestH || ['handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect'].includes(t.status));
                if (hasHandover) {
                    handoverCard.style.display = 'block';
                    printValue('#print-ticket-destination', latestH?.expected_recipient_name || 'SLR Central ICT Workshop, GMR Office ICT Branch');
                    printValue('#print-ticket-carrier', latestH?.carrier_name || 'Pending Carrier Assignment');
                    printValue('#print-ticket-carrier-contact', latestH?.carrier_contact || '—');
                    printValue('#print-ticket-dispatched-date', latestH?.dispatched_at ? formatDate(latestH.dispatched_at) : (latestH?.handover_at ? formatDate(latestH.handover_at) : 'Pending Dispatch'));
                    printValue('#print-ticket-workshop-status', formatStatusBadgeText(t.status || 'In Handover'));
                    printValue('#print-ticket-received-by', latestH?.received_by_name || 'Pending Workshop Arrival');
                    printValue('#print-ticket-received-date', latestH?.received_confirmed_at ? formatDate(latestH.received_confirmed_at) : '—');
                    printValue('#print-ticket-transport-notes', latestH?.notes || 'Hardware for workshop bench repair');
                } else {
                    handoverCard.style.display = 'none';
                }
            }

            printValue('#print-ticket-generated-date', new Date().toLocaleString());
            printValue('#print-ticket-sign-worker', latestH?.handed_over_by_name || t.affected_worker_name || t.submitter_name || 'Authorized Staff');
            printValue('#print-ticket-sign-tech', latestH?.received_by_name || t.assigned_technician_name || 'Central ICT Technical Officer');

            document.body.classList.add('printing-ticket-summary');
            window.print();
        });
    }

    // Assign Modal Submit
    if (assignForm) {
        assignForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const techId = parseInt(assignTechSelect.value, 10);
            if (!activeActionTicketId || !techId) {
                if (assignModalMsg) assignModalMsg.textContent = 'Please choose a technician.';
                return;
            }

            try {
                const res = await window.api.post('admin/tickets/assign', {
                    ticket_id: activeActionTicketId,
                    technician_id: techId,
                    notes: assignNotes ? assignNotes.value.trim() : '',
                });

                if (res.status === 'success') {
                    assignDialog.close();
                    showGlobalNotice(res.message || 'Technician assigned successfully.');
                    await Promise.all([loadOverviewMetrics(), loadTickets(), loadTechnicians()]);
                } else {
                    if (assignModalMsg) assignModalMsg.textContent = res.message || 'Assignment failed.';
                }
            } catch (err) {
                if (assignModalMsg) assignModalMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    if (cancelAssignBtn) {
        cancelAssignBtn.addEventListener('click', () => assignDialog.close());
    }

    // Reject Modal Submit
    if (rejectForm) {
        rejectForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const reason = rejectReasonInput ? rejectReasonInput.value.trim() : '';
            if (!activeActionTicketId || reason.length < 5) {
                if (rejectModalMsg) rejectModalMsg.textContent = 'Rejection reason must be at least 5 characters.';
                return;
            }

            try {
                const res = await window.api.post('admin/tickets/reject', {
                    ticket_id: activeActionTicketId,
                    reason,
                });

                if (res.status === 'success') {
                    rejectDialog.close();
                    showGlobalNotice(res.message || 'Ticket rejected successfully.');
                    await Promise.all([loadOverviewMetrics(), loadTickets()]);
                } else {
                    if (rejectModalMsg) rejectModalMsg.textContent = res.message || 'Rejection failed.';
                }
            } catch (err) {
                if (rejectModalMsg) rejectModalMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    if (cancelRejectBtn) {
        cancelRejectBtn.addEventListener('click', () => rejectDialog.close());
    }

    // Reclassify Severity Modal Submit
    if (reclassifyForm) {
        reclassifyForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const newSev = reclassifySelect ? reclassifySelect.value : 'medium';
            if (!activeActionTicketId) return;

            try {
                const res = await window.api.post('admin/tickets/severity', {
                    ticket_id: activeActionTicketId,
                    severity: newSev,
                });

                if (res.status === 'success') {
                    reclassifyDialog.close();
                    showGlobalNotice(res.message || 'Ticket severity updated successfully.');
                    await loadTickets();
                } else {
                    if (reclassifyMsg) reclassifyMsg.textContent = res.message || 'Update failed.';
                }
            } catch (err) {
                if (reclassifyMsg) reclassifyMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    if (cancelReclassifyBtn && reclassifyDialog) {
        cancelReclassifyBtn.addEventListener('click', () => reclassifyDialog.close());
    }

    // Maintenance Schedule Modal
    if (openScheduleVisitBtn) {
        openScheduleVisitBtn.addEventListener('click', () => {
            if (scheduleModalMsg) scheduleModalMsg.textContent = '';
            updateAttendeeCheckboxes();
            scheduleDialog.showModal();
        });
    }

    if (scheduleForm) {
        scheduleForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const orgUnitId = parseInt(visitOrgUnitSelect.value, 10);
            const scheduledDate = visitDateInput ? visitDateInput.value : '';
            const notes = visitNotesInput ? visitNotesInput.value.trim() : '';

            if (!orgUnitId || !scheduledDate) {
                if (scheduleModalMsg) scheduleModalMsg.textContent = 'Please choose an operating facility and date.';
                return;
            }

            // Gather attendees
            const attendeeIds = [];
            document.querySelectorAll('#visit-attendees-checkboxes input[name="visit_tech_ids"]:checked').forEach(cb => {
                attendeeIds.push(parseInt(cb.value, 10));
            });

            try {
                const res = await window.api.post('admin/maintenance', {
                    org_unit_id: orgUnitId,
                    scheduled_date: scheduledDate,
                    notes,
                    attendee_ids: attendeeIds
                });

                if (res.status === 'success') {
                    scheduleDialog.close();
                    showGlobalNotice(res.message || 'Maintenance visit scheduled successfully.');
                    await loadMaintenanceVisits();
                } else {
                    if (scheduleModalMsg) scheduleModalMsg.textContent = res.message || 'Scheduling failed.';
                }
            } catch (err) {
                if (scheduleModalMsg) scheduleModalMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    if (cancelScheduleBtn) {
        cancelScheduleBtn.addEventListener('click', () => scheduleDialog.close());
    }

    // Maintenance Filters & Search Triggers
    if (searchMaintBtn) {
        searchMaintBtn.addEventListener('click', () => loadMaintenanceVisits());
    }
    if (maintSearchInput) {
        maintSearchInput.addEventListener('keyup', (e) => {
            if (e.key === 'Enter') loadMaintenanceVisits();
        });
    }
    if (maintStatusFilter) {
        maintStatusFilter.addEventListener('change', () => loadMaintenanceVisits());
    }
    if (maintenancePagePrev) maintenancePagePrev.addEventListener('click', () => {
        if (maintenancePage > 0) {
            maintenancePage -= 1;
            loadMaintenanceVisits(true);
        }
    });
    if (maintenancePageNext) maintenancePageNext.addEventListener('click', () => {
        if ((maintenancePage + 1) * pageSize < maintenanceTotal) {
            maintenancePage += 1;
            loadMaintenanceVisits(true);
        }
    });
    if (maintFacilityFilter) {
        maintFacilityFilter.addEventListener('change', () => loadMaintenanceVisits());
    }
    if (resetMaintFiltersBtn) {
        resetMaintFiltersBtn.addEventListener('click', () => {
            if (maintSearchInput) maintSearchInput.value = '';
            if (maintStatusFilter) maintStatusFilter.value = 'all';
            if (maintFacilityFilter) maintFacilityFilter.value = 'all';
            loadMaintenanceVisits();
        });
    }

    // Maintenance Table Row / Inspect Button Delegation
    if (maintenanceTbody) {
        maintenanceTbody.addEventListener('click', (e) => {
            const inspectBtn = e.target.closest('.btn-inspect-visit');
            if (inspectBtn) {
                const vid = parseInt(inspectBtn.getAttribute('data-visit-id'), 10);
                if (vid) openInspectMaintenanceDialog(vid);
                return;
            }

            const row = e.target.closest('tr[data-visit-id]');
            if (row && !e.target.closest('button') && !e.target.closest('a')) {
                const vid = parseInt(row.getAttribute('data-visit-id'), 10);
                if (vid) openInspectMaintenanceDialog(vid);
            }
        });
    }

    // Maintenance Inspect Dialog Controls
    if (closeInspectVisitBtn && inspectVisitDialog) {
        closeInspectVisitBtn.addEventListener('click', () => inspectVisitDialog.close());
    }
    if (xCloseInspectVisitBtn && inspectVisitDialog) {
        xCloseInspectVisitBtn.addEventListener('click', () => inspectVisitDialog.close());
    }
    if (inspectVisitDialog) {
        inspectVisitDialog.addEventListener('click', (e) => {
            const rect = inspectVisitDialog.getBoundingClientRect();
            const isInDialog = (rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                rect.left <= e.clientX && e.clientX <= rect.left + rect.width);
            if (!isInDialog) {
                inspectVisitDialog.close();
            }
        });
    }

    // Official Report Print Action (SRS §3.2 Step 14, §4.4, §4.8)
    if (printVisitReportBtn) {
        printVisitReportBtn.addEventListener('click', () => {
            if (!cachedActiveVisitDetail) {
                showGlobalNotice('No active visit data available to print.');
                return;
            }
            document.body.classList.add('printing-report');
            window.print();
            setTimeout(() => {
                document.body.classList.remove('printing-report');
            }, 600);
        });
    }

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-report');
    });

    // Cancel Scheduled Visit Dialog Handlers
    if (openCancelVisitBtn && cancelVisitDialog) {
        openCancelVisitBtn.addEventListener('click', () => {
            if (cancelVisitModalMsg) cancelVisitModalMsg.textContent = '';
            if (cancelVisitReasonInput) cancelVisitReasonInput.value = '';
            cancelVisitDialog.showModal();
        });
    }

    if (abortCancelVisitBtn && cancelVisitDialog) {
        abortCancelVisitBtn.addEventListener('click', () => cancelVisitDialog.close());
    }

    if (cancelVisitForm) {
        cancelVisitForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!activeViewingVisitId) return;

            const reason = cancelVisitReasonInput ? cancelVisitReasonInput.value.trim() : '';
            if (reason.length < 5) {
                if (cancelVisitModalMsg) cancelVisitModalMsg.textContent = 'Please provide a justification (at least 5 characters).';
                return;
            }

            try {
                const res = await window.api.post('admin/maintenance/cancel', {
                    visit_id: activeViewingVisitId,
                    reason
                });

                if (res.status === 'success') {
                    cancelVisitDialog.close();
                    if (inspectVisitDialog) inspectVisitDialog.close();
                    showGlobalNotice(res.message || 'Maintenance visit cancelled successfully.');
                    await loadMaintenanceVisits();
                } else {
                    if (cancelVisitModalMsg) cancelVisitModalMsg.textContent = res.message || 'Unable to cancel visit.';
                }
            } catch (err) {
                if (cancelVisitModalMsg) cancelVisitModalMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    // Edit Maintenance Visit Handlers
    if (openEditVisitBtn && editVisitDialog) {
        openEditVisitBtn.addEventListener('click', () => {
            if (!cachedActiveVisitDetail || !cachedActiveVisitDetail.visit) return;
            const v = cachedActiveVisitDetail.visit;
            if (editVisitModalMsg) editVisitModalMsg.textContent = '';
            if (editVisitOrgUnitSelect) editVisitOrgUnitSelect.value = v.location_org_unit_id;
            if (editVisitDateInput) editVisitDateInput.value = v.visit_date;
            if (editVisitStatusSelect) editVisitStatusSelect.value = v.status || 'scheduled';
            if (editVisitNotesInput) editVisitNotesInput.value = v.notes || '';

            // Render attendees checkboxes with current selections
            if (editVisitAttendeesCheckboxes) {
                const assignedIds = (cachedActiveVisitDetail.attendees || []).map(a => Number(a.user_id));
                if (currentTechnicians.length === 0) {
                    editVisitAttendeesCheckboxes.innerHTML = '<span style="color: #7a7371; font-size: 12px;">No active technicians registered.</span>';
                } else {
                    editVisitAttendeesCheckboxes.innerHTML = currentTechnicians.map(t => {
                        const tid = Number(t.technician_id || t.user_id);
                        const isChecked = assignedIds.includes(tid) ? 'checked' : '';
                        return `
                            <label class="dialog-checkbox-item">
                                <input type="checkbox" name="edit_visit_tech_ids" value="${tid}" ${isChecked}>
                                <span><strong>${escapeHtml(t.full_name)}</strong> <small style="color: #7a7371;">(${escapeHtml(t.org_unit_name || 'ICT')})</small></span>
                            </label>
                        `;
                    }).join('');
                }
            }

            editVisitDialog.showModal();
        });
    }

    if (cancelEditVisitBtn && editVisitDialog) {
        cancelEditVisitBtn.addEventListener('click', () => editVisitDialog.close());
    }

    if (editVisitForm) {
        editVisitForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!activeViewingVisitId) return;

            const orgUnitId = parseInt(editVisitOrgUnitSelect.value, 10);
            const scheduledDate = editVisitDateInput ? editVisitDateInput.value : '';
            const status = editVisitStatusSelect ? editVisitStatusSelect.value : 'scheduled';
            const notes = editVisitNotesInput ? editVisitNotesInput.value.trim() : '';

            if (!orgUnitId || !scheduledDate) {
                if (editVisitModalMsg) editVisitModalMsg.textContent = 'Please choose an operating facility and date.';
                return;
            }

            const attendeeIds = [];
            document.querySelectorAll('#edit-visit-attendees-checkboxes input[name="edit_visit_tech_ids"]:checked').forEach(cb => {
                attendeeIds.push(parseInt(cb.value, 10));
            });

            try {
                const res = await window.api.post('admin/maintenance/update', {
                    visit_id: activeViewingVisitId,
                    org_unit_id: orgUnitId,
                    scheduled_date: scheduledDate,
                    status,
                    notes,
                    attendee_ids: attendeeIds
                });

                if (res.status === 'success') {
                    editVisitDialog.close();
                    showGlobalNotice(res.message || 'Maintenance visit updated successfully.');
                    await openInspectMaintenanceDialog(activeViewingVisitId);
                    await loadMaintenanceVisits();
                } else {
                    if (editVisitModalMsg) editVisitModalMsg.textContent = res.message || 'Update failed.';
                }
            } catch (err) {
                if (editVisitModalMsg) editVisitModalMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    // Delete Maintenance Visit Handlers
    if (openDeleteVisitBtn && deleteVisitDialog) {
        openDeleteVisitBtn.addEventListener('click', () => {
            if (!activeViewingVisitId) return;
            if (deleteVisitModalMsg) deleteVisitModalMsg.textContent = '';
            if (deleteVisitRefText) deleteVisitRefText.textContent = `VISIT-#${activeViewingVisitId}`;
            deleteVisitDialog.showModal();
        });
    }

    if (abortDeleteVisitBtn && deleteVisitDialog) {
        abortDeleteVisitBtn.addEventListener('click', () => deleteVisitDialog.close());
    }

    if (confirmDeleteVisitBtn) {
        confirmDeleteVisitBtn.addEventListener('click', async () => {
            if (!activeViewingVisitId) return;
            confirmDeleteVisitBtn.disabled = true;

            try {
                const res = await window.api.post('admin/maintenance/delete', {
                    visit_id: activeViewingVisitId
                });

                if (res.status === 'success') {
                    deleteVisitDialog.close();
                    if (inspectVisitDialog) inspectVisitDialog.close();
                    showGlobalNotice(res.message || 'Maintenance visit permanently deleted.');
                    await loadMaintenanceVisits();
                } else {
                    if (deleteVisitModalMsg) deleteVisitModalMsg.textContent = res.message || 'Delete failed.';
                }
            } catch (err) {
                if (deleteVisitModalMsg) deleteVisitModalMsg.textContent = err.message || 'Server error occurred.';
            } finally {
                confirmDeleteVisitBtn.disabled = false;
            }
        });
    }

    function closeJobAssetResults() {
        if (!jobAssetResults || !jobAssetSearch) return;
        jobAssetResults.hidden = true;
        jobAssetSearch.setAttribute('aria-expanded', 'false');
    }

    function selectJobAsset(asset) {
        if (!asset || !asset.asset_id) return;
        if (jobAssetIdInput) jobAssetIdInput.value = String(asset.asset_id);
        if (jobAssetSearch) {
            jobAssetSearch.value = asset.serial_number || '';
            jobAssetSearch.setCustomValidity('');
        }
        if (jobSelectedAsset) {
            const typeName = asset.type_name || asset.asset_type_name || 'Equipment';
            const modelText = asset.model ? ` · ${asset.model}` : '';
            const locText = asset.current_location_name || asset.unit_name ? ` · ${asset.current_location_name || asset.unit_name}` : '';
            jobSelectedAsset.textContent = `Selected: ${typeName} · ${asset.serial_number}${modelText}${locText}`;
        }
        if (addJobModalMsg) addJobModalMsg.textContent = '';
        closeJobAssetResults();
    }

    function openAddDeviceFromServiceJob(prefillSerial = '') {
        closeJobAssetResults();
        const visitOrgId = cachedActiveVisitDetail?.visit?.location_org_unit_id
            || cachedActiveVisitDetail?.visit?.org_unit_id
            || cachedActiveVisitDetail?.visit?.location_unit_id
            || '';
        openCreateAssetModal({
            initialSerial: prefillSerial,
            defaultOrgUnitId: visitOrgId,
            returnToServiceJob: true,
        });
    }

    async function searchJobAssets(query) {
        if (!jobAssetResults || !jobAssetSearch) return;
        const requestId = ++jobAssetSearchState.requestId;
        if (!query) {
            jobAssetSearchState.lastResults = [];
            jobAssetResults.innerHTML = '';
            closeJobAssetResults();
            return;
        }

        jobAssetResults.innerHTML = '<p class="small-muted">Searching equipment assets…</p>';
        jobAssetResults.hidden = false;
        jobAssetSearch.setAttribute('aria-expanded', 'true');

        try {
            const data = await window.api.get(`admin/assets?limit=20&search=${encodeURIComponent(query)}`);
            if (requestId !== jobAssetSearchState.requestId) return;

            const assets = (data.status === 'success' && Array.isArray(data.assets)) ? data.assets : [];
            jobAssetSearchState.lastResults = assets;
            jobAssetResults.innerHTML = '';

            if (assets.length === 0) {
                const emptyMsg = document.createElement('p');
                emptyMsg.className = 'small-muted';
                emptyMsg.textContent = `No matching assets found for "${query}".`;
                jobAssetResults.appendChild(emptyMsg);
            } else {
                assets.forEach((asset) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'asset-option';
                    option.setAttribute('role', 'option');
                    option.addEventListener('click', () => selectJobAsset(asset));

                    const details = document.createElement('span');
                    const serialStrong = document.createElement('strong');
                    serialStrong.textContent = asset.serial_number || 'N/A';
                    const metaSmall = document.createElement('small');
                    const typeName = asset.type_name || asset.asset_type_name || 'Equipment';
                    const modelPart = asset.model ? ` · ${asset.model}` : '';
                    const locPart = asset.current_location_name || asset.unit_name ? ` · ${asset.current_location_name || asset.unit_name}` : '';
                    metaSmall.textContent = `${typeName}${modelPart}${locPart}`;
                    details.append(serialStrong, metaSmall);

                    const cond = asset.current_condition || 'working';
                    const chip = document.createElement('span');
                    chip.className = `condition-chip condition-${cond}`;
                    chip.textContent = cond.replace(/_/g, ' ');

                    option.append(details, chip);
                    jobAssetResults.appendChild(option);
                });
            }

            const registerBtn = document.createElement('button');
            registerBtn.type = 'button';
            registerBtn.className = 'btn-action-outline';
            registerBtn.style.cssText = 'width: 100%; justify-content: center; font-size: 12px; padding: 7px 10px;';
            registerBtn.textContent = `+ Add "${query}" as a new device`;
            registerBtn.addEventListener('click', () => openAddDeviceFromServiceJob(query));
            jobAssetResults.appendChild(registerBtn);
        } catch (err) {
            if (requestId !== jobAssetSearchState.requestId) return;
            jobAssetResults.innerHTML = `<p class="form-message">${escapeHtml(err.message || 'Unable to search assets.')}</p>`;
        }
    }

    if (jobAssetSearch) {
        jobAssetSearch.addEventListener('input', (e) => {
            const query = e.currentTarget.value.trim();
            if (jobAssetIdInput && jobAssetIdInput.value) {
                jobAssetIdInput.value = '';
            }
            if (jobSelectedAsset) jobSelectedAsset.textContent = '';
            jobAssetSearch.setCustomValidity('');

            window.clearTimeout(jobAssetSearchState.timer);
            const requestId = ++jobAssetSearchState.requestId;
            if (!query) {
                jobAssetSearchState.lastResults = [];
                if (jobAssetResults) jobAssetResults.innerHTML = '';
                closeJobAssetResults();
                return;
            }
            jobAssetSearchState.timer = window.setTimeout(() => {
                if (requestId === jobAssetSearchState.requestId) {
                    searchJobAssets(query);
                }
            }, 220);
        });

        jobAssetSearch.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeJobAssetResults();
            }
        });
    }

    if (jobAddDeviceBtn) {
        jobAddDeviceBtn.addEventListener('click', () => {
            const typed = jobAssetSearch ? jobAssetSearch.value.trim() : '';
            openAddDeviceFromServiceJob(typed);
        });
    }

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#job-asset-search-wrap')) {
            closeJobAssetResults();
        }
    });

    // Add Service Job & Delete Service Job Event Handlers
    if (modalVisitBody) {
        modalVisitBody.addEventListener('click', async (e) => {
            // Trigger Add Service Job dialog
            const addJobBtn = e.target.closest('#open-add-job-btn');
            if (addJobBtn) {
                await loadServiceTypes();
                if (addJobModalMsg) addJobModalMsg.textContent = '';
                if (jobCommentsInput) jobCommentsInput.value = '';
                if (jobSectionInput) jobSectionInput.value = '';
                if (jobConditionSelect) jobConditionSelect.value = '';
                if (jobAssetIdInput) jobAssetIdInput.value = '';
                if (jobAssetSearch) {
                    jobAssetSearch.value = '';
                    jobAssetSearch.setCustomValidity('');
                }
                if (jobSelectedAsset) jobSelectedAsset.textContent = '';
                jobAssetSearchState.lastResults = [];
                closeJobAssetResults();

                // Uncheck service type checkboxes
                document.querySelectorAll('#job-service-types-checkboxes input[name="job_service_type_ids"]').forEach(cb => {
                    cb.checked = false;
                });

                if (addJobDialog) addJobDialog.showModal();
                if (jobAssetSearch) jobAssetSearch.focus();
                return;
            }

            // Trigger Delete Service Job
            const delJobBtn = e.target.closest('.btn-delete-job');
            if (delJobBtn) {
                const jid = parseInt(delJobBtn.getAttribute('data-job-id'), 10);
                if (!jid) return;

                const confirmed = await requestAdminConfirmation({
                    title: 'Remove service job?',
                    message: 'This removes the service job record from this maintenance visit.',
                    acceptLabel: 'Remove service job',
                    danger: true,
                });
                if (!confirmed) return;

                try {
                    const res = await window.api.post('admin/maintenance/jobs/delete', {
                        job_id: jid
                    });
                    if (res.status === 'success') {
                        showGlobalNotice(res.message || 'Service job removed successfully.');
                        await openInspectMaintenanceDialog(activeViewingVisitId);
                        await loadMaintenanceVisits();
                    } else {
                        showGlobalNotice(res.message || 'Unable to remove service job.');
                    }
                } catch (err) {
                    showGlobalNotice(err.message || 'Failed to remove service job.');
                }
            }
        });
    }

    if (cancelAddJobBtn && addJobDialog) {
        cancelAddJobBtn.addEventListener('click', () => addJobDialog.close());
    }

    if (addJobForm) {
        addJobForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!activeViewingVisitId) return;

            let assetId = parseInt(jobAssetIdInput ? jobAssetIdInput.value : 0, 10);
            if (!assetId && jobAssetSearch) {
                const typedSerial = jobAssetSearch.value.trim().toLowerCase();
                if (typedSerial) {
                    const exactMatch = jobAssetSearchState.lastResults.find(
                        a => String(a.serial_number || '').trim().toLowerCase() === typedSerial
                    );
                    if (exactMatch) {
                        selectJobAsset(exactMatch);
                        assetId = parseInt(exactMatch.asset_id, 10);
                    }
                }
            }

            const rawComments = jobCommentsInput ? jobCommentsInput.value.trim() : '';
            const sectionRoom = jobSectionInput ? jobSectionInput.value.trim() : '';
            const verifiedCondition = jobConditionSelect ? jobConditionSelect.value : '';

            if (!assetId) {
                if (jobAssetSearch) {
                    jobAssetSearch.setCustomValidity('Select a matching device from suggestions or click + Add Device.');
                    jobAssetSearch.reportValidity();
                }
                if (addJobModalMsg) addJobModalMsg.textContent = 'Please select a matching device from the suggestions or add a new device.';
                return;
            }

            let fullComments = rawComments;
            if (sectionRoom) {
                fullComments = fullComments
                    ? `[Section/Room: ${sectionRoom}] ${fullComments}`
                    : `[Section/Room: ${sectionRoom}]`;
            }

            const serviceTypeIds = [];
            document.querySelectorAll('#job-service-types-checkboxes input[name="job_service_type_ids"]:checked').forEach(cb => {
                serviceTypeIds.push(parseInt(cb.value, 10));
            });

            try {
                const res = await window.api.post('admin/maintenance/jobs', {
                    visit_id: activeViewingVisitId,
                    asset_id: assetId,
                    comments: fullComments,
                    service_type_ids: serviceTypeIds,
                    verified_condition: verifiedCondition || null
                });

                if (res.status === 'success') {
                    addJobDialog.close();
                    showGlobalNotice(res.message || 'Hardware service job added successfully.');
                    await openInspectMaintenanceDialog(activeViewingVisitId);
                    await loadMaintenanceVisits();
                } else {
                    if (addJobModalMsg) addJobModalMsg.textContent = res.message || 'Unable to add service job.';
                }
            } catch (err) {
                if (addJobModalMsg) addJobModalMsg.textContent = err.message || 'Server error occurred.';
            }
        });
    }

    if (closeViewTicketBtn) {
        closeViewTicketBtn.addEventListener('click', () => viewDialog.close());
    }
    if (xCloseViewTicketBtn) {
        xCloseViewTicketBtn.addEventListener('click', () => viewDialog.close());
    }
    if (viewDialog) {
        viewDialog.addEventListener('click', (e) => {
            const rect = viewDialog.getBoundingClientRect();
            const isInDialog = (rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                rect.left <= e.clientX && e.clientX <= rect.left + rect.width);
            if (!isInDialog) {
                viewDialog.close();
            }
        });
    }

    // Filters and Search Triggers
    if (searchTicketsBtn) searchTicketsBtn.addEventListener('click', loadTickets);
    if (refreshTicketsBtn) refreshTicketsBtn.addEventListener('click', loadTickets);
    if (ticketsPagePrev) ticketsPagePrev.addEventListener('click', () => {
        if (ticketPage > 0) {
            ticketPage -= 1;
            loadTickets(true);
        }
    });
    if (ticketsPageNext) ticketsPageNext.addEventListener('click', () => {
        if ((ticketPage + 1) * pageSize < ticketTotal) {
            ticketPage += 1;
            loadTickets(true);
        }
    });
    if (resetTicketsFiltersBtn) {
        resetTicketsFiltersBtn.addEventListener('click', () => {
            if (ticketSearch) ticketSearch.value = '';
            if (statusFilter) statusFilter.value = 'all';
            if (severityFilter) severityFilter.value = 'all';
            if (ticketDeptFilter) ticketDeptFilter.value = 'all';
            if (ticketBranchFilter) ticketBranchFilter.value = 'all';
            if (sortBySelect) sortBySelect.value = 'time_desc';
            loadTickets();
        });
    }
    if (overviewRefreshTriageBtn) overviewRefreshTriageBtn.addEventListener('click', loadTickets);

    function updateOverviewTimestamp() {
        const tsElem = document.querySelector('#overview-last-refreshed');
        if (!tsElem) return;
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        tsElem.textContent = `Updated at ${hours}:${minutes}`;
    }

    const overviewGlobalRefreshBtn = document.querySelector('#overview-global-refresh-btn');
    if (overviewGlobalRefreshBtn) {
        overviewGlobalRefreshBtn.addEventListener('click', async () => {
            overviewGlobalRefreshBtn.disabled = true;
            try {
                await Promise.all([loadOverviewMetrics(), loadTickets(), loadTechnicians()]);
            } finally {
                overviewGlobalRefreshBtn.disabled = false;
            }
        });
    }

    // Drill-down filtering from overview KPI metric cards
    document.querySelectorAll('.admin-kpi-card[data-drilldown]').forEach(card => {
        card.addEventListener('click', () => {
            const target = card.getAttribute('data-drilldown');
            if (target === 'triage-submitted') {
                if (statusFilter) statusFilter.value = 'pending_triage';
                switchView('triage');
                loadTickets();
            } else if (target === 'triage-active') {
                if (statusFilter) statusFilter.value = 'active_repairs';
                switchView('triage');
                loadTickets();
            } else if (target === 'triage-resolved') {
                if (statusFilter) statusFilter.value = 'resolved';
                switchView('triage');
                loadTickets();
            } else if (target === 'triage-closed') {
                if (statusFilter) statusFilter.value = 'closed';
                switchView('triage');
                loadTickets();
            } else if (target === 'assets') {
                switchView('assets');
            } else if (target === 'technicians') {
                switchView('technicians');
            }
        });
        card.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                card.click();
            }
        });
    });

    if (overviewRefreshTechsBtn) overviewRefreshTechsBtn.addEventListener('click', loadTechnicians);
    if (statusFilter) statusFilter.addEventListener('change', loadTickets);
    if (severityFilter) severityFilter.addEventListener('change', loadTickets);
    if (sortBySelect) sortBySelect.addEventListener('change', loadTickets);
    if (ticketSearch) {
        ticketSearch.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadTickets();
            }
        });
    }

    if (refreshTechsBtn) refreshTechsBtn.addEventListener('click', loadTechnicians);
    if (techSearchInput) {
        techSearchInput.addEventListener('input', () => {
            clearTimeout(techSearchInput._timer);
            techSearchInput._timer = setTimeout(() => renderTechniciansRoster(currentTechnicians), 250);
        });
    }
    if (techUnitFilter) {
        techUnitFilter.addEventListener('change', () => renderTechniciansRoster(currentTechnicians));
    }
    if (techLoadFilter) {
        techLoadFilter.addEventListener('change', () => renderTechniciansRoster(currentTechnicians));
    }

    if (closeInspectTechBtn && inspectTechDialog) {
        closeInspectTechBtn.addEventListener('click', () => inspectTechDialog.close());
    }
    if (xCloseInspectTechBtn && inspectTechDialog) {
        xCloseInspectTechBtn.addEventListener('click', () => inspectTechDialog.close());
    }
    if (inspectTechDialog) {
        inspectTechDialog.addEventListener('click', (e) => {
            const rect = inspectTechDialog.getBoundingClientRect();
            const isInDialog = (rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                rect.left <= e.clientX && e.clientX <= rect.left + rect.width);
            if (!isInDialog) {
                inspectTechDialog.close();
            }
        });
    }

    // Technician Work Subview Tab Switching
    if (tabTechRoster && tabTechReports) {
        const techTabs = [tabTechRoster, tabTechReports];
        const techPanels = [techSubviewRoster, techSubviewReports];
        const activateTechTab = (activeTab, moveFocus = false) => {
            const activeIndex = techTabs.indexOf(activeTab);
            techTabs.forEach((tab, index) => {
                const isActive = index === activeIndex;
                tab.classList.toggle('active', isActive);
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                tab.tabIndex = isActive ? 0 : -1;
                if (techPanels[index]) {
                    techPanels[index].hidden = !isActive;
                    techPanels[index].setAttribute('aria-hidden', isActive ? 'false' : 'true');
                }
            });
            if (moveFocus) activeTab.focus();
            if (activeTab === tabTechReports && !currentWorkReportData) loadTechnicianWorkReport();
        };

        techTabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activateTechTab(tab));
            tab.addEventListener('keydown', event => {
                if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                    event.preventDefault();
                    const direction = event.key === 'ArrowRight' ? 1 : -1;
                    const nextIndex = (index + direction + techTabs.length) % techTabs.length;
                    activateTechTab(techTabs[nextIndex], true);
                }
            });
        });
    }

    if (reportPresetBtns && reportPresetBtns.length > 0) {
        reportPresetBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const preset = btn.getAttribute('data-preset');
                if (preset) {
                    applyReportPreset(preset);
                    loadTechnicianWorkReport();
                }
            });
        });
    }

    if (generateWorkReportBtn) {
        generateWorkReportBtn.addEventListener('click', loadTechnicianWorkReport);
    }

    function printTechnicianWorkReport() {
        const printContainer = document.getElementById('tech-report-print-sheet');
        if (!printContainer) return;

        if (!currentWorkReportData || !Array.isArray(currentWorkReportData.technicians)) {
            showGlobalNotice('Generate the technician report before printing.');
            return;
        }

        const summary = currentWorkReportData.summary || {};
        const techs = currentWorkReportData.technicians || [];
        const startDate = (reportStartDateInput && reportStartDateInput.value) || currentWorkReportData.timeframe?.start_date || '—';
        const endDate = (reportEndDateInput && reportEndDateInput.value) || currentWorkReportData.timeframe?.end_date || '—';
        const selectedTechLabel = (reportTechSelect && reportTechSelect.selectedOptions && reportTechSelect.selectedOptions[0])
            ? reportTechSelect.selectedOptions[0].textContent.trim()
            : 'All Technical Personnel';
        const now = new Date();
        const generatedAt = `${now.toLocaleDateString('en-GB', { year: 'numeric', month: 'short', day: '2-digit' })} ${now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}`;

        const rowsHtml = techs.length === 0
            ? '<tr><td colspan="9" style="text-align: center; color: #6b7280; padding: 14px;">No technical personnel records found for the selected period.</td></tr>'
            : techs.map((item, idx) => {
                const t = item.technician || {};
                const m = item.metrics || {};
                const avgTurnaround = m.avg_turnaround_hours !== null && m.avg_turnaround_hours !== undefined
                    ? `${m.avg_turnaround_hours}h`
                    : '—';
                return `
                    <tr>
                        <td style="text-align: center; color: #6b7280;">${idx + 1}</td>
                        <td>
                            <div style="font-weight: 600; color: #111827;">${escapeHtml(t.full_name || '—')}</div>
                            <div class="report-sub-text">${escapeHtml(t.username || '')}${t.email ? ' · ' + escapeHtml(t.email) : ''}</div>
                        </td>
                        <td>${escapeHtml(t.unit_name || '—')}</td>
                        <td style="text-align: right; font-weight: 600;">${Number(m.assigned_count || 0)}</td>
                        <td style="text-align: right; font-weight: 600;">${Number(m.resolved_count || 0)}</td>
                        <td style="text-align: right;">${Number(m.in_progress_count || 0)}</td>
                        <td style="text-align: right;">${Number(m.visits_count || 0)}</td>
                        <td style="text-align: right;">${Number(m.reassignments_count || 0)}</td>
                        <td style="text-align: right;">${escapeHtml(avgTurnaround)}</td>
                    </tr>
                `;
            }).join('');

        printContainer.innerHTML = `
            <div class="report-print-sheet">
                <header class="report-gov-header">
                    <img src="img/slr_logo_transparent.png" alt="Sri Lanka Railways Official Crest" class="report-crest-logo">
                    <div class="report-gov-title">Sri Lanka Railways</div>
                    <div class="report-doc-title">Technician Performance Report</div>
                    <div class="report-livery-rule" aria-hidden="true"></div>
                    <div class="report-gov-ref-strip">
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Period Start</span>
                            <span class="report-ref-val">${escapeHtml(startDate)}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Period End</span>
                            <span class="report-ref-val">${escapeHtml(endDate)}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Personnel Scope</span>
                            <span class="report-ref-val">${escapeHtml(selectedTechLabel)}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Generated</span>
                            <span class="report-ref-val">${escapeHtml(generatedAt)}</span>
                        </div>
                    </div>
                </header>

                <section class="report-section">
                    <div class="tech-report-kpi-grid">
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Evaluated Personnel</span>
                            <span class="tech-report-kpi-value">${Number(summary.total_technicians || 0)}</span>
                        </div>
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Assigned Work</span>
                            <span class="tech-report-kpi-value">${Number(summary.total_tickets_assigned || 0)}</span>
                        </div>
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Completed Repairs</span>
                            <span class="tech-report-kpi-value">${Number(summary.total_repairs_completed || 0)}</span>
                        </div>
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Maintenance Visits</span>
                            <span class="tech-report-kpi-value">${Number(summary.total_visits_attended || 0)}</span>
                        </div>
                    </div>
                </section>

                <section class="report-section">
                    <div class="report-section-heading">
                        <span>Comparative Performance Matrix</span>
                        <span class="report-heading-sub">${techs.length} technician${techs.length === 1 ? '' : 's'}</span>
                    </div>
                    <table class="report-data-table">
                        <thead>
                            <tr>
                                <th style="width: 26px; text-align: center;">#</th>
                                <th>Technician</th>
                                <th>Operating Facility</th>
                                <th style="text-align: right;">Assigned</th>
                                <th style="text-align: right;">Resolved</th>
                                <th style="text-align: right;">In Progress</th>
                                <th style="text-align: right;">Visits</th>
                                <th style="text-align: right;">Reassigned</th>
                                <th style="text-align: right;">Avg Turnaround</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml}</tbody>
                    </table>
                </section>

                <footer class="report-footer">
                    <div>Sri Lanka Railways · Technician Performance Report</div>
                    <div>Printed ${escapeHtml(generatedAt)}</div>
                </footer>
            </div>
        `;

        document.body.classList.add('printing-tech-report');
        window.print();
        setTimeout(() => {
            document.body.classList.remove('printing-tech-report');
        }, 600);
    }

    if (printTechReportBtn) {
        printTechReportBtn.addEventListener('click', printTechnicianWorkReport);
    }

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-tech-report');
    });

    if (closeInspectActivityBtn && inspectActivityDialog) {
        closeInspectActivityBtn.addEventListener('click', () => {
            inspectActivityDialog.close();
        });
    }

    if (xCloseInspectActivityBtn && inspectActivityDialog) {
        xCloseInspectActivityBtn.addEventListener('click', () => {
            inspectActivityDialog.close();
        });
    }

    if (inspectActivityDialog) {
        inspectActivityDialog.addEventListener('click', (e) => {
            const rect = inspectActivityDialog.getBoundingClientRect();
            const isInDialog = (
                rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                rect.left <= e.clientX && e.clientX <= rect.left + rect.width
            );
            if (!isInDialog) {
                inspectActivityDialog.close();
            }
        });
    }

    applyReportPreset('last30');
    if (searchAssetsBtn) searchAssetsBtn.addEventListener('click', loadAssets);
    if (refreshAssetsBtn) refreshAssetsBtn.addEventListener('click', loadAssets);
    document.querySelector('#show-admin-permanent-transfers').addEventListener('click', () => {
        loadAdminAssetTransfers('permanent');
    });
    document.querySelector('#show-admin-temporary-transfers').addEventListener('click', () => {
        loadAdminAssetTransfers('temporary');
    });
    document.querySelector('#back-to-admin-assets').addEventListener('click', () => {
        assetTransfersPanel.hidden = true;
        assetRegistryPanel.hidden = false;
        document.querySelectorAll('#show-admin-permanent-transfers, #show-admin-temporary-transfers').forEach((btn) => {
            btn.classList.remove('is-active');
            btn.setAttribute('aria-pressed', 'false');
        });
        loadAssets();
    });
    if (assetsPagePrev) assetsPagePrev.addEventListener('click', () => {
        if (assetPage > 0) {
            assetPage -= 1;
            loadAssets(true);
        }
    });
    if (assetsPageNext) assetsPageNext.addEventListener('click', () => {
        if ((assetPage + 1) * pageSize < assetTotal) {
            assetPage += 1;
            loadAssets(true);
        }
    });
    if (assetConditionFilter) assetConditionFilter.addEventListener('change', loadAssets);
    if (assetLifecycleFilter) assetLifecycleFilter.addEventListener('change', loadAssets);
    if (assetSearch) {
        assetSearch.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadAssets();
            }
        });
        assetSearch.addEventListener('search', () => {
            loadAssets();
        });
    }

    // Sign out button
    const signoutBtn = document.querySelector('#signout-button');
    if (signoutBtn) {
        signoutBtn.addEventListener('click', async () => {
            try {
                await window.api.post('logout');
            } finally {
                window.location.assign('login.html?logged_out=1');
            }
        });
    }

    // -------------------------------------------------------------------------
    // Card vs Table View Layout Toggles (Tickets & Reassignments)
    // -------------------------------------------------------------------------
    function syncTicketViewToggleUI() {
        if (ticketsViewCardsBtn && ticketsViewTableBtn) {
            if (ticketsViewMode === 'table') {
                ticketsViewTableBtn.classList.add('active');
                ticketsViewTableBtn.setAttribute('aria-pressed', 'true');
                ticketsViewCardsBtn.classList.remove('active');
                ticketsViewCardsBtn.setAttribute('aria-pressed', 'false');
            } else {
                ticketsViewCardsBtn.classList.add('active');
                ticketsViewCardsBtn.setAttribute('aria-pressed', 'true');
                ticketsViewTableBtn.classList.remove('active');
                ticketsViewTableBtn.setAttribute('aria-pressed', 'false');
            }
        }
    }

    function syncReassignViewToggleUI() {
        if (reassignViewCardsBtn && reassignViewTableBtn) {
            if (reassignViewMode === 'table') {
                reassignViewTableBtn.classList.add('active');
                reassignViewTableBtn.setAttribute('aria-pressed', 'true');
                reassignViewCardsBtn.classList.remove('active');
                reassignViewCardsBtn.setAttribute('aria-pressed', 'false');
            } else {
                reassignViewCardsBtn.classList.add('active');
                reassignViewCardsBtn.setAttribute('aria-pressed', 'true');
                reassignViewTableBtn.classList.remove('active');
                reassignViewTableBtn.setAttribute('aria-pressed', 'false');
            }
        }
    }

    if (ticketsViewCardsBtn) {
        ticketsViewCardsBtn.addEventListener('click', () => {
            ticketsViewMode = 'cards';
            try { localStorage.setItem('slr_admin_tickets_view_mode_v2', 'cards'); } catch (e) { }
            syncTicketViewToggleUI();
            renderTicketsTable(currentTickets);
        });
    }

    if (ticketsViewTableBtn) {
        ticketsViewTableBtn.addEventListener('click', () => {
            ticketsViewMode = 'table';
            try { localStorage.setItem('slr_admin_tickets_view_mode_v2', 'table'); } catch (e) { }
            syncTicketViewToggleUI();
            renderTicketsTable(currentTickets);
        });
    }

    if (reassignViewCardsBtn) {
        reassignViewCardsBtn.addEventListener('click', () => {
            reassignViewMode = 'cards';
            try { localStorage.setItem('slr_admin_reassign_view_mode_v3', 'cards'); } catch (e) { }
            syncReassignViewToggleUI();
            applyReassignmentFilter(activeReassignFilter);
        });
    }

    if (reassignViewTableBtn) {
        reassignViewTableBtn.addEventListener('click', () => {
            reassignViewMode = 'table';
            try { localStorage.setItem('slr_admin_reassign_view_mode_v3', 'table'); } catch (e) { }
            syncReassignViewToggleUI();
            applyReassignmentFilter(activeReassignFilter);
        });
    }

    syncTicketViewToggleUI();
    syncReassignViewToggleUI();

    // -------------------------------------------------------------------------
    // Phase 4: Master Data, Audit Logs, CSV Exports & Ticket Logging on Behalf
    // -------------------------------------------------------------------------
    function downloadCsv(filename, rows) {
        if (!rows || !rows.length) {
            if (window.toast) window.toast('No data available to export.', 'warning');
            return;
        }
        const headers = Object.keys(rows[0]);
        const csvContent = [
            headers.join(','),
            ...rows.map(row => headers.map(header => {
                let cell = row[header] === null || row[header] === undefined ? '' : String(row[header]);
                cell = cell.replace(/"/g, '""');
                if (cell.includes(',') || cell.includes('"') || cell.includes('\n') || cell.includes('\r')) {
                    cell = `"${cell}"`;
                }
                return cell;
            }).join(','))
        ].join('\r\n');

        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    }

    // CSV Exports
    const adminExportTicketsBtn = document.querySelector('#admin-export-tickets-btn');
    if (adminExportTicketsBtn) {
        adminExportTicketsBtn.addEventListener('click', () => {
            const dataToExport = (currentTickets || []).map(t => ({
                ticket_number: t.ticket_number || '',
                status: t.status || '',
                severity: t.severity || '',
                problem: t.problem_name || t.manual_problem_description || '',
                serial_number: t.serial_number || '',
                asset_type: t.type_name || '',
                affected_worker: t.affected_worker_name || '',
                employee_no: t.affected_worker_employee_no || '',
                department: t.submitter_parent_unit_name || t.submitter_unit_name || '',
                contact_number: t.contact_number || '',
                assigned_technician: t.assigned_technician_name || 'Unassigned',
                created_at: t.created_at || '',
                resolved_at: t.resolved_at || '',
                closed_at: t.closed_at || ''
            }));
            downloadCsv(`slr_tickets_${new Date().toISOString().slice(0, 10)}.csv`, dataToExport);
        });
    }

    const adminExportAssetsBtn = document.querySelector('#admin-export-assets-btn');
    if (adminExportAssetsBtn) {
        adminExportAssetsBtn.addEventListener('click', () => {
            const dataToExport = (currentAssets || []).map(a => ({
                asset_id: a.asset_id || '',
                serial_number: a.serial_number || '',
                asset_type: a.type_name || '',
                brand: a.brand || '',
                model: a.model || '',
                department: a.parent_unit_name || a.unit_name || '',
                condition: a.asset_condition || a.current_condition || '',
                lifecycle_status: a.lifecycle_status || '',
                registered_date: a.registered_date || a.created_at || ''
            }));
            downloadCsv(`slr_assets_${new Date().toISOString().slice(0, 10)}.csv`, dataToExport);
        });
    }

    const adminExportWorkReportsBtn = document.querySelector('#admin-export-work-reports-btn');
    if (adminExportWorkReportsBtn) {
        adminExportWorkReportsBtn.addEventListener('click', () => {
            const dataToExport = (currentTechnicians || []).map(tech => ({
                technician_id: tech.user_id || tech.technician_id || '',
                name: tech.full_name || '',
                username: tech.username || '',
                email: tech.email || '',
                phone: tech.contact_number || '',
                status: tech.account_status || tech.status || '',
                active_tickets_count: tech.active_tickets_count ?? tech.assigned_tickets_count ?? 0,
                resolved_tickets_count: tech.resolved_tickets_count ?? 0
            }));
            downloadCsv(`slr_technicians_report_${new Date().toISOString().slice(0, 10)}.csv`, dataToExport);
        });
    }

    // Admin Ticket Creation on Behalf of Caller
    const adminOpenCreateTicketBtn = document.querySelector('#admin-open-create-ticket-btn');
    const adminCreateTicketDialog = document.querySelector('#admin-create-ticket-dialog');
    const adminCreateTicketForm = document.querySelector('#admin-create-ticket-form');
    const adminNewDeviceType = document.querySelector('#admin-new-device-type');
    const adminNewAssetId = document.querySelector('#admin-new-asset-id');
    const adminNewAssetSearch = document.querySelector('#admin-new-asset-search');
    const adminNewAssetResults = document.querySelector('#admin-new-asset-results');
    const adminNewAssetSearchWrap = document.querySelector('#admin-new-asset-search-wrap');
    const adminNewProblemType = document.querySelector('#admin-new-problem-type');
    const adminNewManualProblemWrap = document.querySelector('#admin-new-manual-problem-wrap');
    const adminNewManualProblem = document.querySelector('#admin-new-manual-problem');
    const adminCreateTicketCancel = document.querySelector('#admin-create-ticket-cancel');
    const adminCreateTicketMsg = document.querySelector('#admin-create-ticket-message');
    let adminTicketAssets = [];
    let adminTicketProblems = [];
    let confirmedAdminAssetId = '';
    const adminAssetConfirmation = new window.SLRAssetConfirmation(
        document.querySelector('#admin-ticket-asset-confirm-dialog'),
        async (assetId) => {
            const result = await window.api.get(`admin/assets/detail?id=${encodeURIComponent(assetId)}`);
            return result.asset;
        },
        (asset) => {
            confirmedAdminAssetId = String(asset.asset_id);
            adminNewAssetId.value = confirmedAdminAssetId;
            adminNewAssetSearch.setCustomValidity('');
        },
        () => {
            confirmedAdminAssetId = '';
            adminNewAssetId.value = '';
            adminNewAssetSearch.value = '';
            adminNewAssetSearch.setCustomValidity('Choose a matching serial number.');
            closeAdminTicketAssetResults();
            adminNewAssetSearch.focus();
        }
    );

    async function populateAdminCreateTicketAssets() {
        if (!adminNewAssetId || !adminNewDeviceType) return;
        const branchId = Number(currentUser.org_unit_id);
        if (!branchId) {
            adminTicketAssets = [];
            adminNewDeviceType.innerHTML = '<option value="">No branch is assigned to this account</option>';
            adminNewAssetId.value = '';
            adminNewAssetSearch.disabled = true;
            adminNewAssetSearch.placeholder = 'No serial numbers available';
            if (adminCreateTicketMsg) {
                adminCreateTicketMsg.textContent = 'A branch must be assigned to your account before you can create a ticket.';
                adminCreateTicketMsg.className = 'form-message error';
            }
            return;
        }
        try {
            const assets = [];
            let offset = 0;
            let total = 0;
            do {
                const data = await window.api.get(
                    `admin/assets?branch_id=${encodeURIComponent(branchId)}&limit=100&offset=${offset}`
                );
                assets.push(...(data.assets || []));
                total = Number(data.total) || 0;
                offset += (data.assets || []).length;
                if (!(data.assets || []).length) break;
            } while (offset < total);
            adminTicketAssets = assets;
            const deviceTypes = new Map();
            assets.forEach((asset) => deviceTypes.set(String(asset.asset_type_id), asset.type_name || 'Asset'));
            adminNewDeviceType.innerHTML = '<option value="">-- Choose a device type --</option>' +
                Array.from(deviceTypes.entries())
                    .sort((left, right) => left[1].localeCompare(right[1]))
                    .map(([typeId, typeName]) => `<option value="${escapeHtml(typeId)}">${escapeHtml(typeName)}</option>`)
                    .join('');
            updateAdminTicketSerialOptions();
            if (!assets.length && adminCreateTicketMsg) {
                adminCreateTicketMsg.textContent = 'No registered assets are available in your branch.';
                adminCreateTicketMsg.className = 'form-message info';
            }
        } catch (error) {
            adminTicketAssets = [];
            adminNewDeviceType.innerHTML = '<option value="">Unable to load device types</option>';
            adminNewAssetId.value = '';
            adminNewAssetSearch.disabled = true;
            adminNewAssetSearch.placeholder = 'Unable to load serial numbers';
            if (adminCreateTicketMsg) {
                adminCreateTicketMsg.textContent = `Unable to load assets for your branch: ${error.message}`;
                adminCreateTicketMsg.className = 'form-message error';
            }
        }
    }

    function updateAdminTicketSerialOptions() {
        if (!adminNewAssetSearch || !adminNewDeviceType) return;
        const typeId = adminNewDeviceType.value;
        adminNewAssetSearch.value = '';
        adminNewAssetId.value = '';
        adminNewAssetSearch.disabled = !typeId;
        adminNewAssetSearch.placeholder = typeId
            ? 'Type a serial number to search'
            : 'Select a device type first';
        adminNewAssetSearch.setCustomValidity('Choose a matching serial number.');
        closeAdminTicketAssetResults();
    }

    function closeAdminTicketAssetResults() {
        if (!adminNewAssetSearch || !adminNewAssetResults) return;
        adminNewAssetResults.hidden = true;
        adminNewAssetSearch.setAttribute('aria-expanded', 'false');
    }

    function selectAdminTicketAsset(asset) {
        if (!asset || !asset.asset_id) return;
        confirmedAdminAssetId = '';
        adminNewAssetId.value = String(asset.asset_id);
        adminNewAssetSearch.value = asset.serial_number || '';
        adminNewAssetSearch.setCustomValidity('Confirm this asset before logging the ticket.');
        closeAdminTicketAssetResults();
        adminAssetConfirmation.open(asset);
    }

    function renderAdminTicketAssetResults(query) {
        if (!adminNewAssetSearch || !adminNewAssetResults || !adminNewDeviceType) return;
        const normalizedQuery = query.trim().toLowerCase();
        adminNewAssetResults.replaceChildren();
        if (!adminNewDeviceType.value || !normalizedQuery) {
            closeAdminTicketAssetResults();
            return;
        }

        const matchingAssets = adminTicketAssets
            .filter((asset) =>
                String(asset.asset_type_id) === adminNewDeviceType.value
                && String(asset.serial_number || '').toLowerCase().includes(normalizedQuery)
            )
            .sort((left, right) => {
                const leftSerial = String(left.serial_number || '');
                const rightSerial = String(right.serial_number || '');
                const leftStartsWith = leftSerial.toLowerCase().startsWith(normalizedQuery);
                const rightStartsWith = rightSerial.toLowerCase().startsWith(normalizedQuery);
                if (leftStartsWith !== rightStartsWith) return leftStartsWith ? -1 : 1;
                return leftSerial.localeCompare(rightSerial);
            });

        if (matchingAssets.length === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.className = 'small-muted';
            emptyMessage.textContent = `No serial numbers match "${query.trim()}".`;
            adminNewAssetResults.append(emptyMessage);
        } else {
            matchingAssets.forEach((asset) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'asset-option';
                option.setAttribute('role', 'option');
                option.addEventListener('click', () => selectAdminTicketAsset(asset));

                const details = document.createElement('span');
                const serial = document.createElement('strong');
                serial.textContent = asset.serial_number || 'N/A';
                const metadata = document.createElement('small');
                metadata.textContent = [asset.type_name, asset.model, asset.current_location_name]
                    .filter(Boolean)
                    .join(' · ');
                details.append(serial, metadata);
                option.append(details);
                adminNewAssetResults.append(option);
            });
        }

        adminNewAssetResults.hidden = false;
        adminNewAssetSearch.setAttribute('aria-expanded', 'true');
    }

    function updateAdminManualProblemField() {
        const isOther = adminNewProblemType && adminNewProblemType.value === 'other';
        if (adminNewManualProblemWrap) adminNewManualProblemWrap.style.display = isOther ? 'block' : 'none';
        if (adminNewManualProblem) adminNewManualProblem.required = Boolean(isOther);
    }

    function renderAdminCreateTicketProblems() {
        if (!adminNewProblemType || !adminNewDeviceType) return;
        const selectedValue = adminNewProblemType.value;
        const selectedType = adminNewDeviceType.options[adminNewDeviceType.selectedIndex];
        const typeName = selectedType ? selectedType.textContent : '';
        const relevantProblems = window.SLRProblemCategoryFilter.filter(adminTicketProblems, typeName);
        adminNewProblemType.replaceChildren();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '-- Choose problem category --';
        adminNewProblemType.append(placeholder);
        relevantProblems.forEach((problem) => {
            const option = document.createElement('option');
            option.value = String(problem.common_problem_id);
            option.textContent = problem.problem_name;
            if (problem.description) option.title = problem.description;
            adminNewProblemType.append(option);
        });
        const otherOption = document.createElement('option');
        otherOption.value = 'other';
        otherOption.textContent = 'Other (Specify manually)';
        adminNewProblemType.append(otherOption);
        if (selectedValue === 'other' || relevantProblems.some((problem) => String(problem.common_problem_id) === selectedValue)) {
            adminNewProblemType.value = selectedValue;
        }
        updateAdminManualProblemField();
    }

    async function populateAdminCreateTicketProblems() {
        if (!adminNewProblemType) return;
        try {
            const res = await window.api.get('/api/admin/master-data/problems');
            adminTicketProblems = (res && res.problems) ? res.problems.filter(p => Number(p.is_active) === 1) : [];
            renderAdminCreateTicketProblems();
        } catch (e) {
            adminTicketProblems = [];
            renderAdminCreateTicketProblems();
            if (adminCreateTicketMsg) {
                adminCreateTicketMsg.textContent = `Unable to load problem categories: ${e.message}`;
                adminCreateTicketMsg.className = 'form-message error';
            }
        }
    }

    if (adminOpenCreateTicketBtn && adminCreateTicketDialog) {
        adminOpenCreateTicketBtn.addEventListener('click', async () => {
            if (adminCreateTicketForm) adminCreateTicketForm.reset();
            confirmedAdminAssetId = '';
            if (adminNewProblemType) adminNewProblemType.value = '';
            updateAdminTicketSerialOptions();
            updateAdminManualProblemField();
            if (adminCreateTicketMsg) adminCreateTicketMsg.textContent = '';
            await Promise.all([populateAdminCreateTicketAssets(), populateAdminCreateTicketProblems()]);
            adminCreateTicketDialog.showModal();
        });
    }

    if (adminNewProblemType) {
        adminNewProblemType.addEventListener('change', updateAdminManualProblemField);
    }

    if (adminNewDeviceType) {
        adminNewDeviceType.addEventListener('change', () => {
            confirmedAdminAssetId = '';
            updateAdminTicketSerialOptions();
            adminNewProblemType.value = '';
            renderAdminCreateTicketProblems();
            if (adminCreateTicketMsg && adminCreateTicketMsg.classList.contains('info')) {
                adminCreateTicketMsg.textContent = '';
                adminCreateTicketMsg.className = 'form-message';
            }
        });
    }

    if (adminNewAssetSearch && adminNewAssetResults) {
        adminNewAssetSearch.addEventListener('input', () => {
            confirmedAdminAssetId = '';
            adminNewAssetId.value = '';
            adminNewAssetSearch.setCustomValidity('Choose a matching serial number.');
            renderAdminTicketAssetResults(adminNewAssetSearch.value);
        });
        adminNewAssetSearch.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeAdminTicketAssetResults();
            } else if (event.key === 'ArrowDown' && !adminNewAssetResults.hidden) {
                const firstOption = adminNewAssetResults.querySelector('[role="option"]');
                if (firstOption) {
                    event.preventDefault();
                    firstOption.focus();
                }
            } else if (event.key === 'Enter' && !adminNewAssetResults.hidden) {
                const firstOption = adminNewAssetResults.querySelector('[role="option"]');
                if (firstOption) {
                    event.preventDefault();
                    firstOption.click();
                }
            }
        });
    }

    if (adminNewAssetSearchWrap) {
        adminNewAssetSearchWrap.addEventListener('focusout', (event) => {
            if (!adminNewAssetSearchWrap.contains(event.relatedTarget)) closeAdminTicketAssetResults();
        });
    }

    if (adminCreateTicketCancel && adminCreateTicketDialog) {
        adminCreateTicketCancel.addEventListener('click', () => {
            adminCreateTicketDialog.close();
        });
    }

    if (adminCreateTicketForm && adminCreateTicketDialog) {
        adminCreateTicketForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!adminCreateTicketForm.reportValidity()) return;
            if (!confirmedAdminAssetId || confirmedAdminAssetId !== adminNewAssetId.value) {
                if (adminCreateTicketMsg) {
                    adminCreateTicketMsg.textContent = 'Confirm the selected asset before logging this ticket.';
                    adminCreateTicketMsg.className = 'form-message error';
                }
                return;
            }
            const submitBtn = document.querySelector('#admin-create-ticket-submit');
            if (submitBtn) submitBtn.disabled = true;

            try {
                const selectedOptionText = (select) =>
                    select.options[select.selectedIndex]?.textContent.trim() || '';
                const isOther = adminNewProblemType && adminNewProblemType.value === 'other';
                const confirmed = await window.SLRTicketSubmissionConfirmation.confirm([
                    { label: 'Device type', value: selectedOptionText(adminNewDeviceType) },
                    { label: 'Serial number', value: adminNewAssetSearch.value.trim() },
                    { label: 'Problem / issue category', value: selectedOptionText(adminNewProblemType) },
                    ...(isOther
                        ? [{ label: 'Other category', value: adminNewManualProblem.value.trim() }]
                        : []),
                    { label: 'Issue description', value: document.querySelector('#admin-new-problem-details').value.trim(), wide: true },
                    { label: 'Priority', value: selectedOptionText(document.querySelector('#admin-new-severity')) },
                    { label: 'Affected staff member', value: document.querySelector('#admin-new-worker-name').value.trim() },
                    { label: 'Employee number', value: document.querySelector('#admin-new-worker-emp').value.trim() || 'Not provided' },
                    { label: 'Contact number', value: document.querySelector('#admin-new-contact').value.trim() },
                ], 'Confirm and Log Ticket');
                if (!confirmed) return;

                if (adminCreateTicketMsg) {
                    adminCreateTicketMsg.textContent = 'Submitting ticket...';
                    adminCreateTicketMsg.className = 'form-message info';
                }

                const payload = {
                    asset_id: Number(adminNewAssetId.value),
                    problem_source: isOther ? 'manual' : 'common',
                    common_problem_id: isOther ? '' : adminNewProblemType.value,
                    manual_problem_description: isOther && adminNewManualProblem ? adminNewManualProblem.value.trim() : '',
                    problem_details: document.querySelector('#admin-new-problem-details').value.trim(),
                    severity: document.querySelector('#admin-new-severity').value,
                    affected_worker_name: document.querySelector('#admin-new-worker-name').value.trim(),
                    affected_worker_employee_no: document.querySelector('#admin-new-worker-emp').value.trim(),
                    contact_number: document.querySelector('#admin-new-contact').value.trim()
                };

                const res = await window.api.post('/api/tickets', payload);
                if (res && res.ticket_number) {
                    if (adminCreateTicketMsg) {
                        adminCreateTicketMsg.textContent = `Ticket ${res.ticket_number} created successfully!`;
                        adminCreateTicketMsg.className = 'form-message success';
                    }
                    setTimeout(() => {
                        adminCreateTicketDialog.close();
                        loadTickets();
                        loadOverviewMetrics();
                    }, 800);
                } else {
                    if (adminCreateTicketMsg) {
                        adminCreateTicketMsg.textContent = res.message || 'Failed to create ticket.';
                        adminCreateTicketMsg.className = 'form-message error';
                    }
                }
            } catch (err) {
                if (adminCreateTicketMsg) {
                    adminCreateTicketMsg.textContent = 'Error: ' + (err.message || 'Submission failed');
                    adminCreateTicketMsg.className = 'form-message error';
                }
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }

    // -------------------------------------------------------------------------
    // Master Data Management
    // -------------------------------------------------------------------------
    let currentMasterProblems = [];
    let currentMasterAssetTypes = [];
    let currentMasterServiceTypes = [];

    // Master Data Tab Switching
    const masterTabProblems = document.querySelector('#tab-master-problems');
    const masterTabAssetTypes = document.querySelector('#tab-master-asset-types');
    const masterTabServiceTypes = document.querySelector('#tab-master-service-types');
    const masterPanelProblems = document.querySelector('#master-panel-problems');
    const masterPanelAssetTypes = document.querySelector('#master-panel-asset-types');
    const masterPanelServiceTypes = document.querySelector('#master-panel-service-types');

    function switchMasterTab(tabName) {
        [masterTabProblems, masterTabAssetTypes, masterTabServiceTypes].forEach(btn => {
            if (!btn) return;
            const active = btn.dataset.masterTab === tabName;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (masterPanelProblems) masterPanelProblems.style.display = tabName === 'problems' ? 'block' : 'none';
        if (masterPanelAssetTypes) masterPanelAssetTypes.style.display = tabName === 'asset-types' ? 'block' : 'none';
        if (masterPanelServiceTypes) masterPanelServiceTypes.style.display = tabName === 'service-types' ? 'block' : 'none';

        if (tabName === 'problems') loadMasterProblems();
        if (tabName === 'asset-types') loadMasterAssetTypes();
        if (tabName === 'service-types') loadMasterServiceTypes();
    }

    if (masterTabProblems) masterTabProblems.addEventListener('click', () => switchMasterTab('problems'));
    if (masterTabAssetTypes) masterTabAssetTypes.addEventListener('click', () => switchMasterTab('asset-types'));
    if (masterTabServiceTypes) masterTabServiceTypes.addEventListener('click', () => switchMasterTab('service-types'));

    // Master Problems
    const masterProblemsTbody = document.querySelector('#master-problems-tbody');
    const openCreateProblemBtn = document.querySelector('#open-create-problem-btn');
    const createProblemDialog = document.querySelector('#create-problem-dialog');
    const createProblemForm = document.querySelector('#create-problem-form');
    const cancelProblemBtn = document.querySelector('#cancel-problem-btn');
    const editProblemId = document.querySelector('#edit-problem-id');
    const problemNameInput = document.querySelector('#problem-name-input');
    const problemDescInput = document.querySelector('#problem-desc-input');
    const createProblemTitle = document.querySelector('#create-problem-title');

    async function deleteMasterDataRecord({ endpoint, payload, itemName, entityLabel, onSuccess }) {
        const confirmed = await requestAdminConfirmation({
            title: `Delete ${entityLabel}?`,
            message: `Permanently delete "${itemName}"? Items already referenced by historical records cannot be deleted and should be deactivated instead.`,
            acceptLabel: `Delete ${entityLabel}`,
            danger: true,
        });
        if (!confirmed) return;

        try {
            const res = await window.api.post(endpoint, payload);
            if (res && res.status === 'success') {
                showGlobalNotice(res.message || `${entityLabel} deleted successfully.`);
                if (typeof onSuccess === 'function') onSuccess();
            } else {
                const msg = (res && res.message) ? res.message : `Unable to delete ${entityLabel.toLowerCase()}.`;
                if (window.toast) window.toast(msg, 'danger');
                else showGlobalNotice(msg);
            }
        } catch (err) {
            const msg = err.message || 'Network error';
            if (window.toast) window.toast(msg, 'danger');
            else showGlobalNotice(msg);
        }
    }

    async function loadMasterProblems() {
        if (!masterProblemsTbody) return;
        try {
            const res = await window.api.get('/api/admin/master-data/problems');
            currentMasterProblems = (res && res.problems) ? res.problems : [];
            if (!currentMasterProblems.length) {
                masterProblemsTbody.innerHTML = '<tr><td colspan="4" style="text-align: center; padding: 24px;">No common problem categories found.</td></tr>';
                return;
            }
            masterProblemsTbody.innerHTML = currentMasterProblems.map(p => {
                const isActive = Number(p.is_active) === 1;
                return `
                    <tr>
                        <td><strong>${escapeHtml(p.problem_name)}</strong></td>
                        <td>${p.description ? escapeHtml(p.description) : '<span style="color: #9d9d9d; font-style: italic;">No description</span>'}</td>
                        <td><span class="status-badge ${isActive ? 'account-status-active' : 'account-status-inactive'}">${isActive ? 'Active' : 'Inactive'}</span></td>
                        <td class="col-actions">
                            <button type="button" class="btn-table-outline edit-problem-btn" data-id="${p.common_problem_id}">Edit</button>
                            <button type="button" class="${isActive ? 'btn-table-outline' : 'btn-table-primary'} toggle-problem-btn" data-id="${p.common_problem_id}">
                                ${isActive ? 'Deactivate' : 'Activate'}
                            </button>
                            <button type="button" class="btn-table-danger delete-problem-btn" data-id="${p.common_problem_id}">Delete</button>
                        </td>
                    </tr>
                `;
            }).join('');

            masterProblemsTbody.querySelectorAll('.edit-problem-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const p = currentMasterProblems.find(x => Number(x.common_problem_id) === id);
                    if (p && createProblemDialog) {
                        editProblemId.value = String(p.common_problem_id);
                        problemNameInput.value = p.problem_name;
                        problemDescInput.value = p.description || '';
                        createProblemTitle.textContent = 'Edit Problem Category';
                        createProblemDialog.showModal();
                    }
                });
            });

            masterProblemsTbody.querySelectorAll('.toggle-problem-btn').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.getAttribute('data-id'));
                    try {
                        const res = await window.api.post('/api/admin/master-data/problems/toggle', { common_problem_id: id });
                        if (res && res.status === 'success') {
                            loadMasterProblems();
                        } else {
                            if (window.toast) window.toast(res.message || 'Failed to toggle problem status.', 'danger');
                        }
                    } catch (err) {
                        if (window.toast) window.toast('Error: ' + (err.message || 'Network error'), 'danger');
                    }
                });
            });

            masterProblemsTbody.querySelectorAll('.delete-problem-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const p = currentMasterProblems.find(x => Number(x.common_problem_id) === id);
                    deleteMasterDataRecord({
                        endpoint: '/api/admin/master-data/problems/delete',
                        payload: { common_problem_id: id },
                        itemName: p ? p.problem_name : `#${id}`,
                        entityLabel: 'Problem Category',
                        onSuccess: () => loadMasterProblems(),
                    });
                });
            });
        } catch (err) {
            masterProblemsTbody.innerHTML = `<tr><td colspan="4" style="text-align: center; color: #b91c1c; padding: 24px;">Failed to load problem categories: ${escapeHtml(err.message)}</td></tr>`;
        }
    }

    if (openCreateProblemBtn && createProblemDialog) {
        openCreateProblemBtn.addEventListener('click', () => {
            if (createProblemForm) createProblemForm.reset();
            if (editProblemId) editProblemId.value = '';
            if (createProblemTitle) createProblemTitle.textContent = 'Add Common Problem Category';
            createProblemDialog.showModal();
        });
    }

    if (cancelProblemBtn && createProblemDialog) {
        cancelProblemBtn.addEventListener('click', () => createProblemDialog.close());
    }

    if (createProblemForm && createProblemDialog) {
        createProblemForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = editProblemId.value;
            const endpoint = id ? '/api/admin/master-data/problems/update' : '/api/admin/master-data/problems';
            const payload = {
                common_problem_id: id ? Number(id) : undefined,
                problem_name: problemNameInput.value.trim(),
                description: problemDescInput.value.trim()
            };
            try {
                const res = await window.api.post(endpoint, payload);
                if (res && res.status === 'success') {
                    createProblemDialog.close();
                    loadMasterProblems();
                } else {
                    if (window.toast) window.toast(res.message || 'Operation failed.', 'danger');
                }
            } catch (err) {
                if (window.toast) window.toast('Error: ' + (err.message || 'Network error'), 'danger');
            }
        });
    }

    // Master Asset Types
    const masterAssetTypesTbody = document.querySelector('#master-asset-types-tbody');
    const openCreateAssetTypeBtn = document.querySelector('#open-create-asset-type-btn');
    const createAssetTypeDialog = document.querySelector('#create-asset-type-dialog');
    const createAssetTypeForm = document.querySelector('#create-asset-type-form');
    const cancelAssetTypeBtn = document.querySelector('#cancel-asset-type-btn');
    const editAssetTypeId = document.querySelector('#edit-asset-type-id');
    const assetTypeNameInput = document.querySelector('#asset-type-name-input');
    const assetTypeDescInput = document.querySelector('#asset-type-desc-input');
    const createAssetTypeTitle = document.querySelector('#create-asset-type-title');

    async function loadMasterAssetTypes() {
        if (!masterAssetTypesTbody) return;
        try {
            const res = await window.api.get('/api/admin/master-data/asset-types');
            currentMasterAssetTypes = (res && res.asset_types) ? res.asset_types : [];
            if (!currentMasterAssetTypes.length) {
                masterAssetTypesTbody.innerHTML = '<tr><td colspan="4" style="text-align: center; padding: 24px;">No asset types found.</td></tr>';
                return;
            }
            masterAssetTypesTbody.innerHTML = currentMasterAssetTypes.map(t => {
                const isActive = Number(t.is_active) === 1;
                return `
                    <tr>
                        <td><strong>${escapeHtml(t.type_name)}</strong></td>
                        <td>${t.description ? escapeHtml(t.description) : '<span style="color: #9d9d9d; font-style: italic;">No description</span>'}</td>
                        <td><span class="status-badge ${isActive ? 'account-status-active' : 'account-status-inactive'}">${isActive ? 'Active' : 'Inactive'}</span></td>
                        <td class="col-actions">
                            <button type="button" class="btn-table-outline edit-asset-type-btn" data-id="${t.asset_type_id}">Edit</button>
                            <button type="button" class="${isActive ? 'btn-table-outline' : 'btn-table-primary'} toggle-asset-type-btn" data-id="${t.asset_type_id}">
                                ${isActive ? 'Deactivate' : 'Activate'}
                            </button>
                            <button type="button" class="btn-table-danger delete-asset-type-btn" data-id="${t.asset_type_id}">Delete</button>
                        </td>
                    </tr>
                `;
            }).join('');

            masterAssetTypesTbody.querySelectorAll('.edit-asset-type-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const item = currentMasterAssetTypes.find(x => Number(x.asset_type_id) === id);
                    if (item && createAssetTypeDialog) {
                        editAssetTypeId.value = String(item.asset_type_id);
                        assetTypeNameInput.value = item.type_name;
                        assetTypeDescInput.value = item.description || '';
                        createAssetTypeTitle.textContent = 'Edit Asset Type';
                        createAssetTypeDialog.showModal();
                    }
                });
            });

            masterAssetTypesTbody.querySelectorAll('.toggle-asset-type-btn').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.getAttribute('data-id'));
                    try {
                        const res = await window.api.post('/api/admin/master-data/asset-types/toggle', { asset_type_id: id });
                        if (res && res.status === 'success') {
                            loadMasterAssetTypes();
                            loadAssetTypes();
                        } else {
                            if (window.toast) window.toast(res.message || 'Failed to toggle asset type status.', 'danger');
                        }
                    } catch (err) {
                        if (window.toast) window.toast('Error: ' + (err.message || 'Network error'), 'danger');
                    }
                });
            });

            masterAssetTypesTbody.querySelectorAll('.delete-asset-type-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const item = currentMasterAssetTypes.find(x => Number(x.asset_type_id) === id);
                    deleteMasterDataRecord({
                        endpoint: '/api/admin/master-data/asset-types/delete',
                        payload: { asset_type_id: id },
                        itemName: item ? item.type_name : `#${id}`,
                        entityLabel: 'Asset Type',
                        onSuccess: () => {
                            loadMasterAssetTypes();
                            loadAssetTypes();
                        },
                    });
                });
            });
        } catch (err) {
            masterAssetTypesTbody.innerHTML = `<tr><td colspan="4" style="text-align: center; color: #b91c1c; padding: 24px;">Failed to load asset types: ${escapeHtml(err.message)}</td></tr>`;
        }
    }

    if (openCreateAssetTypeBtn && createAssetTypeDialog) {
        openCreateAssetTypeBtn.addEventListener('click', () => {
            if (createAssetTypeForm) createAssetTypeForm.reset();
            if (editAssetTypeId) editAssetTypeId.value = '';
            if (createAssetTypeTitle) createAssetTypeTitle.textContent = 'Add Hardware Asset Type';
            createAssetTypeDialog.showModal();
        });
    }

    if (cancelAssetTypeBtn && createAssetTypeDialog) {
        cancelAssetTypeBtn.addEventListener('click', () => createAssetTypeDialog.close());
    }

    if (createAssetTypeForm && createAssetTypeDialog) {
        createAssetTypeForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = editAssetTypeId.value;
            const endpoint = id ? '/api/admin/master-data/asset-types/update' : '/api/admin/master-data/asset-types';
            const payload = {
                asset_type_id: id ? Number(id) : undefined,
                type_name: assetTypeNameInput.value.trim(),
                description: assetTypeDescInput.value.trim()
            };
            try {
                const res = await window.api.post(endpoint, payload);
                if (res && res.status === 'success') {
                    createAssetTypeDialog.close();
                    loadMasterAssetTypes();
                    loadAssetTypes();
                } else {
                    if (window.toast) window.toast(res.message || 'Operation failed.', 'danger');
                }
            } catch (err) {
                if (window.toast) window.toast('Error: ' + (err.message || 'Network error'), 'danger');
            }
        });
    }

    // Master Service Types
    const masterServiceTypesTbody = document.querySelector('#master-service-types-tbody');
    const openCreateServiceTypeBtn = document.querySelector('#open-create-service-type-btn');
    const createServiceTypeDialog = document.querySelector('#create-service-type-dialog');
    const createServiceTypeForm = document.querySelector('#create-service-type-form');
    const cancelServiceTypeBtn = document.querySelector('#cancel-service-type-btn');
    const editServiceTypeId = document.querySelector('#edit-service-type-id');
    const serviceTypeNameInput = document.querySelector('#service-type-name-input');
    const createServiceTypeTitle = document.querySelector('#create-service-type-title');

    async function loadMasterServiceTypes() {
        if (!masterServiceTypesTbody) return;
        try {
            const res = await window.api.get('/api/admin/master-data/service-types');
            currentMasterServiceTypes = (res && res.service_types) ? res.service_types : [];
            if (!currentMasterServiceTypes.length) {
                masterServiceTypesTbody.innerHTML = '<tr><td colspan="3" style="text-align: center; padding: 24px;">No service types found.</td></tr>';
                return;
            }
            masterServiceTypesTbody.innerHTML = currentMasterServiceTypes.map(s => {
                const isActive = Number(s.is_active) === 1;
                return `
                    <tr>
                        <td><strong>${escapeHtml(s.service_name)}</strong></td>
                        <td><span class="status-badge ${isActive ? 'account-status-active' : 'account-status-inactive'}">${isActive ? 'Active' : 'Inactive'}</span></td>
                        <td class="col-actions">
                            <button type="button" class="btn-table-outline edit-service-type-btn" data-id="${s.service_type_id}">Edit</button>
                            <button type="button" class="${isActive ? 'btn-table-outline' : 'btn-table-primary'} toggle-service-type-btn" data-id="${s.service_type_id}">
                                ${isActive ? 'Deactivate' : 'Activate'}
                            </button>
                            <button type="button" class="btn-table-danger delete-service-type-btn" data-id="${s.service_type_id}">Delete</button>
                        </td>
                    </tr>
                `;
            }).join('');

            masterServiceTypesTbody.querySelectorAll('.edit-service-type-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const item = currentMasterServiceTypes.find(x => Number(x.service_type_id) === id);
                    if (item && createServiceTypeDialog) {
                        editServiceTypeId.value = String(item.service_type_id);
                        serviceTypeNameInput.value = item.service_name;
                        createServiceTypeTitle.textContent = 'Edit Service Type';
                        createServiceTypeDialog.showModal();
                    }
                });
            });

            masterServiceTypesTbody.querySelectorAll('.toggle-service-type-btn').forEach(btn => {
                btn.addEventListener('click', async () => {
                    const id = Number(btn.getAttribute('data-id'));
                    try {
                        const res = await window.api.post('/api/admin/master-data/service-types/toggle', { service_type_id: id });
                        if (res && res.status === 'success') {
                            loadMasterServiceTypes();
                        } else {
                            if (window.toast) window.toast(res.message || 'Failed to toggle service type status.', 'danger');
                        }
                    } catch (err) {
                        if (window.toast) window.toast('Error: ' + (err.message || 'Network error'), 'danger');
                    }
                });
            });

            masterServiceTypesTbody.querySelectorAll('.delete-service-type-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = Number(btn.getAttribute('data-id'));
                    const item = currentMasterServiceTypes.find(x => Number(x.service_type_id) === id);
                    deleteMasterDataRecord({
                        endpoint: '/api/admin/master-data/service-types/delete',
                        payload: { service_type_id: id },
                        itemName: item ? item.service_name : `#${id}`,
                        entityLabel: 'Service Type',
                        onSuccess: () => loadMasterServiceTypes(),
                    });
                });
            });
        } catch (err) {
            masterServiceTypesTbody.innerHTML = `<tr><td colspan="3" style="text-align: center; color: #b91c1c; padding: 24px;">Failed to load service types: ${escapeHtml(err.message)}</td></tr>`;
        }
    }

    if (openCreateServiceTypeBtn && createServiceTypeDialog) {
        openCreateServiceTypeBtn.addEventListener('click', () => {
            if (createServiceTypeForm) createServiceTypeForm.reset();
            if (editServiceTypeId) editServiceTypeId.value = '';
            if (createServiceTypeTitle) createServiceTypeTitle.textContent = 'Add Maintenance Service Type';
            createServiceTypeDialog.showModal();
        });
    }

    if (cancelServiceTypeBtn && createServiceTypeDialog) {
        cancelServiceTypeBtn.addEventListener('click', () => createServiceTypeDialog.close());
    }

    if (createServiceTypeForm && createServiceTypeDialog) {
        createServiceTypeForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = editServiceTypeId.value;
            const endpoint = id ? '/api/admin/master-data/service-types/update' : '/api/admin/master-data/service-types';
            const payload = {
                service_type_id: id ? Number(id) : undefined,
                service_name: serviceTypeNameInput.value.trim()
            };
            try {
                const res = await window.api.post(endpoint, payload);
                if (res && res.status === 'success') {
                    createServiceTypeDialog.close();
                    loadMasterServiceTypes();
                } else {
                    if (window.toast) window.toast(res.message || 'Operation failed.', 'danger');
                }
            } catch (err) {
                if (window.toast) window.toast('Error: ' + (err.message || 'Network error'), 'danger');
            }
        });
    }

    // -------------------------------------------------------------------------
    // Audit Logs Viewer
    // -------------------------------------------------------------------------
    const auditLogsTbody = document.querySelector('#audit-logs-tbody');
    const auditLogsSearch = document.querySelector('#audit-logs-search');
    const auditEventTypeFilter = document.querySelector('#audit-event-type-filter');
    const refreshAuditLogsBtn = document.querySelector('#refresh-audit-logs-btn');
    const auditLogsPagination = document.querySelector('#audit-logs-pagination');
    let auditLogOffset = 0;
    const auditLogLimit = 25;

    function formatEventTypeBadge(eventType) {
        const map = {
            'ticket_submitted': 'Submitted',
            'ticket_assigned': 'Assigned',
            'ticket_accepted': 'Accepted',
            'ticket_working': 'In Progress',
            'ticket_resolved': 'Resolved',
            'ticket_closed': 'Closed',
            'auto_closed': 'Auto Closed',
            'reopened': 'Reopened',
            'rejected': 'Rejected',
            'comment_added': 'User Comment',
            'admin_comment': 'Admin Comment',
            'reassignment_requested': 'Reassign Req',
            'reassignment_approved': 'Reassign Appr',
            'reassignment_rejected': 'Reassign Rej'
        };
        const label = map[eventType] || (eventType ? eventType.replace(/_/g, ' ') : 'Event');
        return `<span class="network-badge-pill" style="font-size: 11px;">${escapeHtml(label)}</span>`;
    }

    async function loadAuditLogs(offset = 0) {
        if (!auditLogsTbody) return;
        auditLogOffset = offset;
        const search = auditLogsSearch ? auditLogsSearch.value.trim() : '';
        const eventType = auditEventTypeFilter ? auditEventTypeFilter.value : '';

        auditLogsTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 24px;">Loading audit events...</td></tr>';

        try {
            const url = `/api/admin/audit-logs?limit=${auditLogLimit}&offset=${auditLogOffset}&search=${encodeURIComponent(search)}&event_type=${encodeURIComponent(eventType)}`;
            const res = await window.api.get(url);
            const events = (res && res.audit_logs) ? res.audit_logs : [];
            const total = res && res.total ? res.total : 0;

            if (!events.length) {
                auditLogsTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 24px; color: #7a7371;">No matching audit events recorded.</td></tr>';
                if (auditLogsPagination) auditLogsPagination.innerHTML = '';
                return;
            }

            auditLogsTbody.innerHTML = events.map(e => {
                const ts = e.occurred_at ? escapeHtml(String(e.occurred_at).replace('T', ' ').slice(0, 19)) : '—';
                const ticketNum = e.ticket_number ? `<code class="mono-code">${escapeHtml(e.ticket_number)}</code>` : '<span style="color: #9d9d9d;">General</span>';
                const actor = e.actor_name ? `${escapeHtml(e.actor_name)} <span style="color: #7a7371; font-size: 11px;">(@${escapeHtml(e.actor_username || 'user')})</span>` : '<span style="color: #9d9d9d; font-style: italic;">System</span>';
                const transition = (e.from_status || e.to_status) ? `${escapeHtml(e.from_status || '—')} &rarr; <strong>${escapeHtml(e.to_status || '—')}</strong>` : '<span style="color: #a8a29e;">—</span>';
                const details = e.event_details || e.reason || '—';

                return `
                    <tr>
                        <td style="font-size: 12px; white-space: nowrap;">${ts}</td>
                        <td>${ticketNum}</td>
                        <td>${actor}</td>
                        <td>${formatEventTypeBadge(e.event_type)}</td>
                        <td style="font-size: 12px;">${transition}</td>
                        <td style="font-size: 12px; max-width: 320px; word-break: break-word;">${escapeHtml(details)}</td>
                    </tr>
                `;
            }).join('');

            // Pagination Controls
            if (auditLogsPagination) {
                const totalPages = Math.ceil(total / auditLogLimit);
                const currentPage = Math.floor(auditLogOffset / auditLogLimit) + 1;
                auditLogsPagination.innerHTML = `
                    <div style="display: flex; gap: 8px; align-items: center; font-size: 12px;">
                        <span>Page ${currentPage} of ${totalPages || 1} (${total} total events)</span>
                        <button type="button" class="btn-table-outline" id="audit-prev-page" ${auditLogOffset === 0 ? 'disabled' : ''}>Previous</button>
                        <button type="button" class="btn-table-outline" id="audit-next-page" ${(auditLogOffset + auditLogLimit) >= total ? 'disabled' : ''}>Next</button>
                    </div>
                `;
                const prevBtn = auditLogsPagination.querySelector('#audit-prev-page');
                const nextBtn = auditLogsPagination.querySelector('#audit-next-page');
                if (prevBtn) prevBtn.addEventListener('click', () => loadAuditLogs(Math.max(0, auditLogOffset - auditLogLimit)));
                if (nextBtn) nextBtn.addEventListener('click', () => loadAuditLogs(auditLogOffset + auditLogLimit));
            }
        } catch (err) {
            auditLogsTbody.innerHTML = `<tr><td colspan="6" style="text-align: center; color: #b91c1c; padding: 24px;">Failed to load audit logs: ${escapeHtml(err.message)}</td></tr>`;
        }
    }

    if (auditEventTypeFilter) auditEventTypeFilter.addEventListener('change', () => loadAuditLogs(0));
    if (refreshAuditLogsBtn) refreshAuditLogsBtn.addEventListener('click', () => loadAuditLogs(auditLogOffset));
    if (auditLogsSearch) {
        let auditSearchTimer = null;
        auditLogsSearch.addEventListener('input', () => {
            clearTimeout(auditSearchTimer);
            auditSearchTimer = setTimeout(() => loadAuditLogs(0), 300);
        });
    }

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-ticket-summary');
    });

    // Handle initial route based on hash (e.g. #triage, #assets, #technicians, #users)
    window.addEventListener('hashchange', () => {
        const hash = window.location.hash.slice(1);
        switchView(hash || 'overview');
    });
    const initialHash = window.location.hash.slice(1);
    switchView(initialHash || 'overview');

    // -------------------------------------------------------------------------
    // 7. Initial Hydration
    // -------------------------------------------------------------------------
    await Promise.all([
        loadOverviewMetrics(),
        loadTickets(),
        loadReassignments(),
        loadTechnicians(),
        loadAssets(),
        loadAssetTypes(),
        loadMaintenanceVisits(),
        loadPersonnel(),
        loadOrgUnits(),
        loadOrganizations(),
        loadAdminTransferBadges(),
    ]);

    const urlParams = new URLSearchParams(window.location.search);
    const viewFromQuery = urlParams.get('view');
    const transferTypeFromQuery = urlParams.get('transfer_type');
    if (viewFromQuery) {
        switchView(viewFromQuery);
        if (viewFromQuery === 'assets' && (transferTypeFromQuery === 'permanent' || transferTypeFromQuery === 'temporary')) {
            await loadAdminAssetTransfers(transferTypeFromQuery);
        }
    }

    const ticketIdFromNotification = Number(urlParams.get('ticket_id'));
    if (Number.isSafeInteger(ticketIdFromNotification) && ticketIdFromNotification > 0) {
        const viewTicketButton = document.createElement('button');
        viewTicketButton.type = 'button';
        viewTicketButton.className = 'view-ticket-btn';
        viewTicketButton.dataset.id = String(ticketIdFromNotification);
        document.body.append(viewTicketButton);
        viewTicketButton.click();
        viewTicketButton.remove();
    }
});

/* --- Admin Ticket History Reports --- */
document.addEventListener('DOMContentLoaded', () => {
    const generateBtn = document.getElementById('report-generate-btn');
    if (!generateBtn) return;

    const typeSelect = document.getElementById('report-type-select');
    const presetSelect = document.getElementById('report-date-preset');
    const dateFromInput = document.getElementById('report-date-from');
    const dateToInput = document.getElementById('report-date-to');
    const statusSelect = document.getElementById('report-status-select');
    const severitySelect = document.getElementById('report-severity-select');
    const deptSelect = document.getElementById('report-dept-select');
    const branchSelect = document.getElementById('report-branch-select');
    const techSelect = document.getElementById('report-tech-select');
    const searchInput = document.getElementById('report-search-input');

    const exportCsvBtn = document.getElementById('report-export-csv-btn');
    const printBtn = document.getElementById('report-print-btn');
    const summaryStrip = document.getElementById('report-summary-strip');
    const kpiTotal = document.getElementById('report-kpi-total');
    const kpiOpen = document.getElementById('report-kpi-open');
    const kpiResolved = document.getElementById('report-kpi-resolved');
    const kpiAvg = document.getElementById('report-kpi-avg');
    const statusMsg = document.getElementById('report-status-msg');
    const tableEl = document.getElementById('report-results-table');
    const theadEl = document.getElementById('report-results-thead');
    const tbodyEl = document.getElementById('report-results-tbody');

    let lastReport = null;
    let filtersLoaded = false;

    function formatDateInput(date) {
        return date.toISOString().slice(0, 10);
    }

    function applyDatePreset(preset) {
        const now = new Date();
        if (preset === 'all') {
            dateFromInput.value = '';
            dateToInput.value = '';
        } else if (preset === '7d') {
            const from = new Date(now);
            from.setDate(from.getDate() - 7);
            dateFromInput.value = formatDateInput(from);
            dateToInput.value = formatDateInput(now);
        } else if (preset === '30d') {
            const from = new Date(now);
            from.setDate(from.getDate() - 30);
            dateFromInput.value = formatDateInput(from);
            dateToInput.value = formatDateInput(now);
        } else if (preset === 'month') {
            const from = new Date(now.getFullYear(), now.getMonth(), 1);
            dateFromInput.value = formatDateInput(from);
            dateToInput.value = formatDateInput(now);
        }
    }

    if (presetSelect) {
        presetSelect.addEventListener('change', () => applyDatePreset(presetSelect.value));
    }
    [dateFromInput, dateToInput].forEach((el) => {
        if (el) {
            el.addEventListener('change', () => {
                if (presetSelect) presetSelect.value = 'custom';
            });
        }
    });

    async function loadReportFilterOptions() {
        if (filtersLoaded || !window.api) return;
        filtersLoaded = true;
        try {
            const [orgRes, techRes] = await Promise.all([
                window.api.get('admin/org-units').catch(() => null),
                window.api.get('admin/technicians').catch(() => null),
            ]);
            const units = orgRes?.org_units || orgRes?.organizations || orgRes?.units || [];
            if (Array.isArray(units)) {
                const subDepts = units.filter((u) => !u.parent_org_unit_id || u.unit_type === 'department' || u.unit_type === 'sub_department');
                const branches = units.filter((u) => u.parent_org_unit_id && u.unit_type !== 'department' && u.unit_type !== 'sub_department');

                const renderBranches = (parentId) => {
                    if (!branchSelect) return;
                    branchSelect.innerHTML = '<option value="all">All Branches</option>';
                    const list = parentId && parentId !== 'all'
                        ? branches.filter((b) => String(b.parent_org_unit_id) === String(parentId))
                        : branches;
                    list.forEach((b) => {
                        const opt = document.createElement('option');
                        opt.value = String(b.org_unit_id);
                        opt.textContent = b.unit_name;
                        branchSelect.appendChild(opt);
                    });
                };

                if (deptSelect) {
                    subDepts.forEach((d) => {
                        const opt = document.createElement('option');
                        opt.value = String(d.org_unit_id);
                        opt.textContent = d.unit_name;
                        deptSelect.appendChild(opt);
                    });
                    deptSelect.addEventListener('change', () => renderBranches(deptSelect.value));
                }
                renderBranches('all');
            }
            const techs = techRes?.technicians || [];
            if (techSelect && Array.isArray(techs)) {
                techs.forEach((t) => {
                    const opt = document.createElement('option');
                    opt.value = String(t.user_id);
                    opt.textContent = t.full_name;
                    techSelect.appendChild(opt);
                });
            }
        } catch (err) {
            // Non-blocking
        }
    }

    const reportsNavBtn = document.querySelector('[data-view="reports"]');
    if (reportsNavBtn) {
        reportsNavBtn.addEventListener('click', loadReportFilterOptions);
    }
    if (window.location.hash === '#reports') {
        loadReportFilterOptions();
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;');
    }

    function getColumnsForType(reportType) {
        if (reportType === 'status_priority') {
            return [
                { key: 'status', label: 'Status' },
                { key: 'severity', label: 'Priority' },
                { key: 'count', label: 'Ticket Count' },
                { key: 'percentage', label: 'Share (%)' },
            ];
        }
        if (reportType === 'technician') {
            return [
                { key: 'technician_name', label: 'Technician' },
                { key: 'assigned', label: 'Assigned' },
                { key: 'resolved', label: 'Resolved' },
                { key: 'open', label: 'Open / Active' },
                { key: 'avg_resolution_hours', label: 'Avg Resolution (hrs)' },
            ];
        }
        if (reportType === 'branch') {
            return [
                { key: 'unit_name', label: 'Branch / Facility' },
                { key: 'total', label: 'Total Tickets' },
                { key: 'open', label: 'Open / Active' },
                { key: 'resolved', label: 'Resolved / Closed' },
            ];
        }
        return [
            { key: 'ticket_number', label: 'Ticket #' },
            { key: 'title', label: 'Subject' },
            { key: 'unit_name', label: 'Branch / Facility' },
            { key: 'severity', label: 'Priority' },
            { key: 'status', label: 'Status' },
            { key: 'technician_name', label: 'Technician' },
            { key: 'created_at', label: 'Created' },
            { key: 'resolution_hours', label: 'Resolution (hrs)' },
        ];
    }

    function renderReport(report) {
        lastReport = report;
        const summary = report.summary || {};
        const rows = Array.isArray(report.rows) ? report.rows : [];
        const cols = getColumnsForType(report.report_type);

        if (summaryStrip) summaryStrip.hidden = false;
        if (kpiTotal) kpiTotal.textContent = String(summary.total ?? 0);
        if (kpiOpen) kpiOpen.textContent = String(summary.open ?? 0);
        if (kpiResolved) kpiResolved.textContent = String(summary.resolved ?? 0);
        if (kpiAvg) kpiAvg.textContent = String(summary.avg_resolution_hours ?? 0);

        if (rows.length === 0) {
            tableEl.hidden = true;
            statusMsg.textContent = 'No tickets matched the selected filters.';
            exportCsvBtn.disabled = true;
            printBtn.disabled = true;
            return;
        }

        statusMsg.textContent = `Showing ${rows.length} row(s) for ${typeSelect.options[typeSelect.selectedIndex]?.text || 'Report'}.`;
        theadEl.innerHTML = `<tr>${cols.map((c) => `<th>${escapeHtml(c.label)}</th>`).join('')}</tr>`;
        tbodyEl.innerHTML = rows.map((row) => `
            <tr>
                ${cols.map((c) => {
                    const val = row[c.key];
                    return `<td>${val === null || val === undefined || val === '' ? '—' : escapeHtml(val)}</td>`;
                }).join('')}
            </tr>
        `).join('');

        tableEl.hidden = false;
        exportCsvBtn.disabled = false;
        printBtn.disabled = false;
    }

    generateBtn.addEventListener('click', async () => {
        generateBtn.disabled = true;
        statusMsg.textContent = 'Generating report...';
        try {
            const selectedOrgUnitId = (branchSelect && branchSelect.value !== 'all')
                ? branchSelect.value
                : ((deptSelect && deptSelect.value !== 'all') ? deptSelect.value : 'all');
            const params = new URLSearchParams({
                report_type: typeSelect.value,
                date_from: dateFromInput.value,
                date_to: dateToInput.value,
                status: statusSelect.value,
                severity: severitySelect.value,
                org_unit_id: selectedOrgUnitId,
                technician_id: techSelect.value,
                q: searchInput.value.trim(),
            });
            const res = await window.api.get(`admin/reports/tickets?${params.toString()}`);
            renderReport(res.report || {});
        } catch (err) {
            statusMsg.textContent = err.message || 'Unable to generate report.';
            tableEl.hidden = true;
        } finally {
            generateBtn.disabled = false;
        }
    });

    if (exportCsvBtn) {
        exportCsvBtn.addEventListener('click', () => {
            if (!lastReport || !Array.isArray(lastReport.rows) || !lastReport.rows.length) return;
            const cols = getColumnsForType(lastReport.report_type);
            const escapeCsv = (v) => `"${String(v ?? '').replaceAll('"', '""')}"`;
            const lines = [
                cols.map((c) => escapeCsv(c.label)).join(','),
                ...lastReport.rows.map((r) => cols.map((c) => escapeCsv(r[c.key])).join(',')),
            ];
            const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `ticket-report-${lastReport.report_type}-${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        });
    }

    function getSelectedText(selectEl, fallback) {
        if (!selectEl || selectEl.selectedIndex < 0) return fallback;
        return selectEl.options[selectEl.selectedIndex]?.textContent?.trim() || fallback;
    }

    function printTicketHistoryReport() {
        const printContainer = document.getElementById('ticket-history-report-print-sheet');
        if (!printContainer || !lastReport || !Array.isArray(lastReport.rows) || !lastReport.rows.length) {
            return;
        }

        const reportTypeLabel = getSelectedText(typeSelect, 'Ticket History Report');
        const dateFromVal = dateFromInput?.value || '';
        const dateToVal = dateToInput?.value || '';
        const dateRangeLabel = (dateFromVal || dateToVal)
            ? `${dateFromVal || 'Start'} to ${dateToVal || 'Present'}`
            : getSelectedText(presetSelect, 'All Time');
        const statusLabel = getSelectedText(statusSelect, 'All Statuses');
        const severityLabel = getSelectedText(severitySelect, 'All Priorities');
        const deptLabel = getSelectedText(deptSelect, 'All Sub-Departments');
        const branchLabel = getSelectedText(branchSelect, 'All Branches');
        const orgScopeLabel = (branchSelect && branchSelect.value !== 'all')
            ? `${deptLabel} / ${branchLabel}`
            : deptLabel;
        const techLabel = getSelectedText(techSelect, 'All Technicians');
        const searchVal = searchInput?.value?.trim() || '';
        const generatedAt = new Date().toLocaleString();

        const summary = lastReport.summary || {};
        const rows = lastReport.rows;
        const cols = getColumnsForType(lastReport.report_type);

        const theadHtml = `
            <tr>
                <th style="width: 28px; text-align: center;">#</th>
                ${cols.map((c) => `<th>${escapeHtml(c.label)}</th>`).join('')}
            </tr>
        `;
        const tbodyHtml = rows.map((row, idx) => `
            <tr>
                <td style="text-align: center; color: #6b7280;">${idx + 1}</td>
                ${cols.map((c) => {
                    const val = row[c.key];
                    return `<td>${val === null || val === undefined || val === '' ? '—' : escapeHtml(val)}</td>`;
                }).join('')}
            </tr>
        `).join('');

        printContainer.innerHTML = `
            <div class="report-print-sheet">
                <header class="report-gov-header">
                    <img src="img/slr_logo_transparent.png" alt="Sri Lanka Railways Official Crest" class="report-crest-logo">
                    <div class="report-gov-title">Sri Lanka Railways</div>
                    <div class="report-gov-sub">ICT Support &amp; Maintenance Management System</div>
                    <div class="report-doc-title">Ticket History Report — ${escapeHtml(reportTypeLabel)}</div>
                    <div class="report-livery-rule" aria-hidden="true"></div>
                    <div class="report-gov-ref-strip">
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Date Range</span>
                            <span class="report-ref-val">${escapeHtml(dateRangeLabel)}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Status / Priority</span>
                            <span class="report-ref-val">${escapeHtml(statusLabel)} · ${escapeHtml(severityLabel)}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Unit / Technician</span>
                            <span class="report-ref-val">${escapeHtml(orgScopeLabel)} · ${escapeHtml(techLabel)}</span>
                        </div>
                        <div class="report-ref-cell">
                            <span class="report-ref-label">Generated</span>
                            <span class="report-ref-val">${escapeHtml(generatedAt)}</span>
                        </div>
                    </div>
                    ${searchVal ? `<div class="report-meta-muted" style="text-align: left; margin-top: -6px; margin-bottom: 8px;">Search Filter: &ldquo;${escapeHtml(searchVal)}&rdquo;</div>` : ''}
                </header>

                <section class="report-section">
                    <div class="tech-report-kpi-grid">
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Total Tickets</span>
                            <span class="tech-report-kpi-value">${Number(summary.total ?? 0)}</span>
                        </div>
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Open / Active</span>
                            <span class="tech-report-kpi-value">${Number(summary.open ?? 0)}</span>
                        </div>
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Resolved / Closed</span>
                            <span class="tech-report-kpi-value">${Number(summary.resolved ?? 0)}</span>
                        </div>
                        <div class="tech-report-kpi-card">
                            <span class="tech-report-kpi-label">Avg Resolution (hrs)</span>
                            <span class="tech-report-kpi-value">${escapeHtml(summary.avg_resolution_hours ?? 0)}</span>
                        </div>
                    </div>
                </section>

                <section class="report-section">
                    <div class="report-section-heading">
                        <span>${escapeHtml(reportTypeLabel)}</span>
                        <span class="report-heading-sub">${rows.length} record${rows.length === 1 ? '' : 's'}</span>
                    </div>
                    <table class="report-data-table">
                        <thead>${theadHtml}</thead>
                        <tbody>${tbodyHtml}</tbody>
                    </table>
                </section>

                <footer class="report-footer">
                    <div>Sri Lanka Railways · ${escapeHtml(reportTypeLabel)} (${rows.length} row${rows.length === 1 ? '' : 's'})</div>
                    <div>Printed ${escapeHtml(generatedAt)}</div>
                </footer>
            </div>
        `;

        document.body.classList.add('printing-ticket-history-report');
        window.print();
        setTimeout(() => {
            document.body.classList.remove('printing-ticket-history-report');
        }, 600);
    }

    if (printBtn) {
        printBtn.addEventListener('click', printTicketHistoryReport);
    }

    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-ticket-history-report');
    });
});

/* --- Admin Bulk Asset CSV Import --- */
document.addEventListener('DOMContentLoaded', () => {
    const openBtn = document.getElementById('open-import-assets-btn');
    const dialog = document.getElementById('import-assets-dialog');
    if (!openBtn || !dialog) return;

    const closeBtn = document.getElementById('close-import-assets-btn');
    const cancelBtn = document.getElementById('cancel-import-assets-btn');
    const form = document.getElementById('import-assets-form');
    const fileInput = document.getElementById('import-assets-file');
    const previewEl = document.getElementById('import-assets-preview');
    const msgEl = document.getElementById('import-assets-message');
    const errorsEl = document.getElementById('import-assets-errors');
    const submitBtn = document.getElementById('submit-import-assets-btn');
    const sampleBtn = document.getElementById('download-sample-assets-csv-btn');

    let parsedRows = [];

    function parseCsvLine(line) {
        const result = [];
        let current = '';
        let inQuotes = false;
        for (let i = 0; i < line.length; i++) {
            const ch = line[i];
            if (ch === '"') {
                if (inQuotes && line[i + 1] === '"') {
                    current += '"';
                    i++;
                } else {
                    inQuotes = !inQuotes;
                }
            } else if (ch === ',' && !inQuotes) {
                result.push(current.trim());
                current = '';
            } else {
                current += ch;
            }
        }
        result.push(current.trim());
        return result;
    }

    function resetModal() {
        parsedRows = [];
        if (form) form.reset();
        if (previewEl) previewEl.textContent = '';
        if (msgEl) {
            msgEl.textContent = '';
            msgEl.className = 'form-message';
        }
        if (errorsEl) {
            errorsEl.innerHTML = '';
            errorsEl.hidden = true;
        }
        if (submitBtn) submitBtn.disabled = true;
    }

    openBtn.addEventListener('click', () => {
        resetModal();
        dialog.showModal();
    });
    if (closeBtn) closeBtn.addEventListener('click', () => dialog.close());
    if (cancelBtn) cancelBtn.addEventListener('click', () => dialog.close());

    if (sampleBtn) {
        sampleBtn.addEventListener('click', () => {
            const sample = [
                'serial_number,asset_type,manufacturer,model,home_unit,current_unit,acquisition_condition,operational_condition,lifecycle_status',
                'SLR-PC-1001,Desktop PC,Dell,OptiPlex 7090,ICT Branch,ICT Branch,brand_new,working,in_service',
                'SLR-MON-1002,Monitor,HP,E24 G4,ICT Branch,ICT Branch,brand_new,working,in_service',
            ].join('\r\n');
            const blob = new Blob(['\uFEFF' + sample], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'sample-assets-import.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        });
    }

    if (fileInput) {
        fileInput.addEventListener('change', async () => {
            parsedRows = [];
            if (errorsEl) {
                errorsEl.innerHTML = '';
                errorsEl.hidden = true;
            }
            if (msgEl) {
                msgEl.textContent = '';
                msgEl.className = 'form-message';
            }
            const file = fileInput.files && fileInput.files[0];
            if (!file) {
                if (previewEl) previewEl.textContent = '';
                if (submitBtn) submitBtn.disabled = true;
                return;
            }

            const text = (await file.text()).replace(/^\uFEFF/, '');
            const lines = text.split(/\r?\n/).filter((l) => l.trim() !== '');
            if (lines.length < 2) {
                if (previewEl) previewEl.textContent = 'CSV must include a header row and at least one data row.';
                if (submitBtn) submitBtn.disabled = true;
                return;
            }

            const headers = parseCsvLine(lines[0]).map((h) => h.toLowerCase().trim());
            if (!headers.includes('serial_number') || !headers.includes('asset_type')) {
                if (previewEl) previewEl.textContent = 'Invalid header: serial_number and asset_type columns are required.';
                if (submitBtn) submitBtn.disabled = true;
                return;
            }

            for (let i = 1; i < lines.length; i++) {
                const cols = parseCsvLine(lines[i]);
                const obj = {};
                headers.forEach((h, idx) => {
                    obj[h] = cols[idx] ?? '';
                });
                parsedRows.push(obj);
            }

            if (previewEl) previewEl.textContent = `Ready to import ${parsedRows.length} asset row(s).`;
            if (submitBtn) submitBtn.disabled = parsedRows.length === 0;
        });
    }

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!parsedRows.length || !window.api) return;
            submitBtn.disabled = true;
            msgEl.textContent = 'Importing assets...';
            msgEl.className = 'form-message';
            if (errorsEl) {
                errorsEl.innerHTML = '';
                errorsEl.hidden = true;
            }

            try {
                const res = await window.api.post('admin/assets/import', { rows: parsedRows });
                msgEl.textContent = res.message || `Imported ${res.imported || 0} asset(s).`;
                msgEl.className = 'form-message success-message';
                if (Array.isArray(res.errors) && res.errors.length > 0 && errorsEl) {
                    errorsEl.innerHTML = res.errors.map((err) => `<li>${err}</li>`).join('');
                    errorsEl.hidden = false;
                }
                const refreshBtn = document.getElementById('admin-assets-refresh-btn');
                if (refreshBtn) refreshBtn.click();
            } catch (err) {
                msgEl.textContent = err.message || 'Unable to import assets.';
                msgEl.className = 'form-message error-message';
            } finally {
                submitBtn.disabled = false;
            }
        });
    }
});
