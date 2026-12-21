/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Technician Workspace Controller
 */

'use strict';

document.addEventListener('DOMContentLoaded', async () => {
    // 1. Guard & Authenticate
    const user = await window.auth.requireUser(['TECHNICIAN']);
    if (!user) return;

    // Populate user profile badge
    const nameEl = document.querySelector('#technician-user-name');
    const unitEl = document.querySelector('#technician-org-unit');
    if (nameEl) nameEl.textContent = user.full_name || user.username;
    if (unitEl) {
        const fullUnit = user.parent_unit_name 
            ? `${user.parent_unit_name} / ${user.organization_unit || user.unit_name}`
            : (user.organization_unit || user.unit_name || 'Workshop / Field Operations');
        unitEl.textContent = fullUnit;
    }
    if (window.layout && typeof window.layout.bindProfile === 'function') {
        window.layout.bindProfile(user);
    }
    const signoutBtn = document.querySelector('#signout-button');
    if (signoutBtn) {
        signoutBtn.addEventListener('click', () => window.auth.logout());
    }

    // State
    let currentTicketTab = 'active';
    let currentMaintTab = 'all';
    let activeSessionTimerInterval = null;
    let currentWorkingSession = null;
    let currentDossierTicketId = null;
    let currentConsoleVisitId = null;
    let currentConsoleVisitOrgUnitId = null;
    let activeScanner = null;
    let allServiceTypes = [];

    // Helper: Message banner
    const globalMsg = document.querySelector('#technician-global-message');
    function showGlobalMessage(msg, isSuccess = true) {
        if (window.toast) {
            window.toast(msg, isSuccess ? 'success' : 'danger');
        }
        if (!globalMsg) return;
        globalMsg.textContent = msg;
        globalMsg.className = 'global-message ' + (isSuccess ? 'success-message' : 'error-message');
        globalMsg.hidden = false;
        setTimeout(() => {
            if (globalMsg) globalMsg.hidden = true;
        }, 5000);
    }

    // Helper: Elapsed time formatter (safe ISO-8601 normalization)
    function formatElapsedTime(isoString) {
        if (!isoString) return '00:00:00';
        const s = String(isoString).trim();
        const iso = s.includes(' ') && !s.includes('T') ? s.replace(' ', 'T') : s;
        const start = new Date(iso).getTime();
        if (isNaN(start)) return '00:00:00';
        const now = Date.now();
        const diffSecs = Math.max(0, Math.floor((now - start) / 1000));
        const hours = String(Math.floor(diffSecs / 3600)).padStart(2, '0');
        const minutes = String(Math.floor((diffSecs % 3600) / 60)).padStart(2, '0');
        const seconds = String(diffSecs % 60).padStart(2, '0');
        return `${hours}:${minutes}:${seconds}`;
    }

    // Helper: Total duration between start and end timestamps
    function formatDuration(startStr, endStr) {
        if (!startStr || !endStr) return null;
        const sIso = String(startStr).trim().replace(' ', 'T');
        const eIso = String(endStr).trim().replace(' ', 'T');
        const start = new Date(sIso).getTime();
        const end = new Date(eIso).getTime();
        if (isNaN(start) || isNaN(end) || end < start) return null;
        const diffSecs = Math.max(0, Math.floor((end - start) / 1000));
        const hours = String(Math.floor(diffSecs / 3600)).padStart(2, '0');
        const minutes = String(Math.floor((diffSecs % 3600) / 60)).padStart(2, '0');
        const seconds = String(diffSecs % 60).padStart(2, '0');
        return `${hours}:${minutes}:${seconds}`;
    }

    // Helper: Escape HTML
    function escapeHtml(str) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.escapeHtml(str) : String(str || '');
    }

    // Helper: Format Date
    function formatDate(str) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.formatDate(str) : String(str || '—');
    }

    // Helper: Condition Chip Formatter
    function formatConditionChip(cond) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.renderConditionBadge(cond) : `<span class="condition-chip">${escapeHtml(cond || 'Working')}</span>`;
    }

    // Helper: Lifecycle Chip Formatter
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

    // Helper: Status Badge Formatter
    function formatStatusBadge(status) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.renderStatusBadge(status) : `<span class="status-badge">${escapeHtml(status || '')}</span>`;
    }

    function formatReassignmentBadge(ticket) {
        if (Number(ticket.has_pending_reassignment) !== 1) return '';
        return '<span class="status-badge status-reassignment-pending" title="Awaiting administrator review">Reassignment Requested</span>';
    }

    // Helper: Severity Badge Formatter
    function formatSeverityBadge(sev) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.renderSeverityBadge(sev) : `<span class="ticket-severity-badge">${escapeHtml(sev || '')}</span>`;
    }


    // =========================================================================
    // VIEW SWITCHER NAVIGATION
    // =========================================================================
    const navButtons = document.querySelectorAll('#technician-sidebar-nav .sidebar-nav-item');
    const viewPanels = document.querySelectorAll('.admin-view-panel');

    function switchView(viewName, updateHash = true) {
        const allowedViews = ['overview', 'tickets', 'maintenance', 'assets', 'reassignments'];
        const targetView = allowedViews.includes(viewName) ? viewName : 'overview';

        navButtons.forEach(btn => {
            const isMatch = btn.getAttribute('data-view') === targetView;
            btn.classList.toggle('active', isMatch);
            if (isMatch) btn.setAttribute('aria-current', 'page');
            else btn.removeAttribute('aria-current');
        });

        viewPanels.forEach(panel => {
            const isMatch = panel.id === `view-${targetView}`;
            panel.classList.toggle('active', isMatch);
        });

        const activeLabel = document.querySelector(
            `#technician-sidebar-nav [data-view="${targetView}"] span:not(.nav-badge-pill):not(.nav-badge)`
        );
        const title = document.querySelector('#topbar-active-title');
        if (activeLabel && title) title.textContent = activeLabel.textContent.trim();

        if (updateHash && window.location.hash.slice(1) !== targetView) {
            history.replaceState(null, '', `#${targetView}`);
        }

        // Trigger view-specific loads
        if (targetView === 'overview') loadOverview();
        if (targetView === 'tickets') loadTickets();
        if (targetView === 'maintenance') loadMaintenance();
        if (targetView === 'assets') loadAssets();
        if (targetView === 'reassignments') loadReassignments();
    }

    navButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            const view = btn.getAttribute('data-view');
            switchView(view);
        });
    });

    window.addEventListener('hashchange', () => {
        const view = window.location.hash.slice(1);
        switchView(view, false);
    });

    // Drilldowns from KPI cards
    document.querySelectorAll('[data-drilldown]').forEach(card => {
        card.addEventListener('click', () => {
            const target = card.getAttribute('data-drilldown');
            if (target.startsWith('tickets')) {
                const subtab = target.replace('tickets-', '');
                currentTicketTab = subtab;
                switchView('tickets');
                updateTicketSubnavTabs();
            } else if (target === 'maintenance') {
                switchView('maintenance');
            }
        });
        card.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                card.click();
            }
        });
    });

    // =========================================================================
    // VIEW 1: DESK OVERVIEW & WORK SESSION TIMER
    // =========================================================================
    async function loadOverview() {
        try {
            const res = await window.api.get('technician/overview');
            if (res.status === 'success' && res.summary) {
                const s = res.summary;
                const statPendingAck = document.querySelector('#stat-pending-ack');
                const statWorking = document.querySelector('#stat-working-repairs');
                const statActive = document.querySelector('#stat-active-tickets');
                const statMaint = document.querySelector('#stat-scheduled-visits');
                const statCompleted = document.querySelector('#stat-completed-repairs');

                if (statPendingAck) statPendingAck.textContent = s.pending_ack_count || 0;
                if (statWorking) statWorking.textContent = s.in_progress_count || 0;
                if (statActive) statActive.textContent = s.active_tickets_count || 0;
                if (statMaint) statMaint.textContent = s.scheduled_visits_count || 0;
                if (statCompleted) statCompleted.textContent = s.completed_repairs_count || 0;

                const inTransitCount = parseInt(s.in_transit_count, 10) || 0;
                const updateTabCount = (selector, val) => {
                    const el = document.querySelector(selector);
                    if (el) el.textContent = val || 0;
                };
                updateTabCount('#tab-count-active', s.active_tickets_count);
                updateTabCount('#tab-count-assigned', s.pending_ack_count);
                updateTabCount('#in-transit-tab-count', inTransitCount);
                updateTabCount('#tab-count-in_transit', inTransitCount);
                updateTabCount('#tab-count-working', s.in_progress_count);
                updateTabCount('#tab-count-completed', s.completed_repairs_count);
                updateTabCount('#tab-count-all', s.total_assigned_count || (parseInt(s.active_tickets_count, 10) + parseInt(s.completed_repairs_count, 10)));

                const techInTransitPill = document.querySelector('#tech-in-transit-pill');
                const techInTransitCount = document.querySelector('#tech-in-transit-count');
                if (techInTransitPill && techInTransitCount) {
                    techInTransitCount.textContent = inTransitCount;
                    techInTransitPill.style.display = inTransitCount > 0 ? 'inline-flex' : 'none';
                }

                // Sidebar badge for pending ack
                const navPendingBadge = document.querySelector('#nav-pending-ack-badge');
                if (navPendingBadge) {
                    if (s.pending_ack_count > 0) {
                        navPendingBadge.textContent = s.pending_ack_count;
                        navPendingBadge.style.display = 'inline-block';
                    } else {
                        navPendingBadge.style.display = 'none';
                    }
                }

                // Sidebar badge for scheduled visits
                const navMaintBadge = document.querySelector('#nav-maint-badge');
                if (navMaintBadge) {
                    if (s.scheduled_visits_count > 0) {
                        navMaintBadge.textContent = s.scheduled_visits_count;
                        navMaintBadge.style.display = 'inline-block';
                    } else {
                        navMaintBadge.style.display = 'none';
                    }
                }

                // Handle active working session banner
                const banner = document.querySelector('#active-work-session-card');
                if (s.active_session && s.active_session.ticket_id) {
                    currentWorkingSession = s.active_session;
                    if (banner) banner.style.display = 'block';

                    const tktNumEl = document.querySelector('#active-session-ticket-number');
                    const detailsEl = document.querySelector('#active-session-details');
                    if (tktNumEl) tktNumEl.textContent = s.active_session.ticket_number;
                    if (detailsEl) {
                        detailsEl.textContent = `${s.active_session.serial_number} (${s.active_session.asset_type_name || 'Asset'}) · ${s.active_session.problem_details.substring(0, 70)}…`;
                    }

                    // Start ticking timer
                    if (activeSessionTimerInterval) clearInterval(activeSessionTimerInterval);
                    const timerEl = document.querySelector('#active-session-timer');
                    const updateTimer = () => {
                        if (timerEl) timerEl.textContent = formatElapsedTime(s.active_session.work_started_at);
                    };
                    updateTimer();
                    activeSessionTimerInterval = setInterval(updateTimer, 1000);

                    const openBtn = document.querySelector('#active-session-open-btn');
                    if (openBtn) {
                        openBtn.onclick = () => openTicketDossier(s.active_session.ticket_id);
                    }
                } else {
                    currentWorkingSession = null;
                    if (banner) banner.style.display = 'none';
                    if (activeSessionTimerInterval) {
                        clearInterval(activeSessionTimerInterval);
                        activeSessionTimerInterval = null;
                    }
                }
            }

            // Load feed snapshots
            loadOverviewFeeds();
        } catch (e) {
            console.error('Failed to load overview summary:', e);
        }
    }

    async function loadOverviewFeeds() {
        // Tickets snapshot
        try {
            const tRes = await window.api.get('technician/tickets?status=active');
            const feedContainer = document.querySelector('#overview-tickets-feed');
            const countPill = document.querySelector('#overview-tickets-count-pill');

            if (tRes.status === 'success' && tRes.tickets) {
                if (countPill) countPill.textContent = `${tRes.tickets.length} Active`;
                if (feedContainer) {
                    if (tRes.tickets.length === 0) {
                        feedContainer.innerHTML = '<div style="padding: 24px; text-align: center; color: #7a7371;">No active assigned tickets. All caught up!</div>';
                    } else {
                        feedContainer.innerHTML = tRes.tickets.slice(0, 5).map(t => `
                            <div class="overview-feed-item" style="padding: 12px 16px; border-bottom: 1px solid #f0eae6; display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 2px;">
                                        <strong style="color: var(--slr-maroon-dark);">${escapeHtml(t.ticket_number)}</strong>
                                        ${formatSeverityBadge(t.severity)}
                                        ${formatStatusBadge(t.assignment_status)}
                                    </div>
                                    <div style="font-size: 13px; color: #444;">${escapeHtml(t.serial_number)} · ${escapeHtml(t.affected_worker_name)}</div>
                                </div>
                                <button type="button" class="btn-action-outline btn-action-compact open-dossier-btn" data-id="${t.ticket_id}">Open</button>
                            </div>
                        `).join('');

                        feedContainer.querySelectorAll('.open-dossier-btn').forEach(btn => {
                            btn.addEventListener('click', () => openTicketDossier(btn.getAttribute('data-id')));
                        });
                    }
                }
            }
        } catch (e) {
            console.error('Failed to load tickets feed:', e);
        }

        // Maintenance visits snapshot
        try {
            const mRes = await window.api.get('technician/maintenance');
            const mList = document.querySelector('#overview-visits-list');
            const mCountPill = document.querySelector('#overview-visits-count-pill');

            if (mRes.status === 'success' && mRes.visits) {
                const upcomingVisits = mRes.visits.filter(v => v.status === 'in_progress' || v.status === 'scheduled');
                if (mCountPill) mCountPill.textContent = `${upcomingVisits.length} Scheduled`;
                if (mList) {
                    if (upcomingVisits.length === 0) {
                        mList.innerHTML = '<div style="padding: 24px; text-align: center; color: #7a7371;">No upcoming maintenance visits scheduled.</div>';
                    } else {
                        mList.innerHTML = upcomingVisits.slice(0, 4).map(v => `
                            <div style="padding: 12px 16px; border-bottom: 1px solid #f0eae6; display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 2px;">
                                        <strong style="color: var(--slr-maroon-dark); font-size: 14px;">${escapeHtml(v.location_unit_name)}</strong>
                                        ${formatStatusBadge(v.status)}
                                    </div>
                                    <div style="font-size: 12px; color: #7a7371;">Date: ${formatDate(v.visit_date)} | Jobs: ${v.service_jobs_count || 0}</div>
                                </div>
                                <button type="button" class="btn-table-outline open-console-btn" data-id="${v.visit_id}">Console</button>
                            </div>
                        `).join('');

                        mList.querySelectorAll('.open-console-btn').forEach(btn => {
                            btn.addEventListener('click', () => openMaintenanceConsole(btn.getAttribute('data-id')));
                        });
                    }
                }
            }
        } catch (e) {
            console.error('Failed to load visits feed:', e);
        }
    }

    const refreshOverviewBtn = document.querySelector('#overview-refresh-btn');
    if (refreshOverviewBtn) {
        refreshOverviewBtn.addEventListener('click', () => {
            loadOverview();
            const refEl = document.querySelector('#overview-last-refreshed');
            if (refEl) refEl.textContent = 'Updated ' + new Date().toLocaleTimeString();
        });
    }

    // =========================================================================
    // VIEW 2: MY ASSIGNED TICKETS
    // =========================================================================
    function updateTicketSubnavTabs() {
        document.querySelectorAll('#technician-ticket-tabs .btn-filter-tab, #technician-ticket-tabs .tech-subnav-tab').forEach(tab => {
            tab.classList.toggle('active', tab.getAttribute('data-tab') === currentTicketTab);
        });
    }

    document.querySelectorAll('#technician-ticket-tabs .btn-filter-tab, #technician-ticket-tabs .tech-subnav-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            currentTicketTab = tab.getAttribute('data-tab');
            updateTicketSubnavTabs();
            loadTickets();
        });
    });

    const techInTransitPill = document.querySelector('#tech-in-transit-pill');
    if (techInTransitPill) {
        techInTransitPill.addEventListener('click', () => {
            currentTicketTab = 'in_transit';
            switchView('tickets');
            updateTicketSubnavTabs();
            loadTickets();
        });
    }

    const ticketSearchInput = document.querySelector('#technician-ticket-search');
    if (ticketSearchInput) {
        let debounce = null;
        ticketSearchInput.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(loadTickets, 300);
        });
    }

    const refreshTicketsBtn = document.querySelector('#refresh-tickets-btn');
    if (refreshTicketsBtn) {
        refreshTicketsBtn.addEventListener('click', loadTickets);
    }

    let currentTechnicianTickets = [];
    let technicianTicketsPage = 1;
    const technicianTicketsPerPage = 10;

    function renderTechnicianTicketsPage() {
        const tbody = document.querySelector('#technician-tickets-tbody');
        const paginationEl = document.querySelector('#technician-tickets-pagination');
        if (!tbody) return;

        if (!currentTechnicianTickets || currentTechnicianTickets.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #7a7371; padding: 32px;">No tickets found matching this filter.</td></tr>';
            if (paginationEl) paginationEl.innerHTML = '';
            return;
        }

        const totalTickets = currentTechnicianTickets.length;
        const totalPages = Math.ceil(totalTickets / technicianTicketsPerPage);
        if (technicianTicketsPage > totalPages) technicianTicketsPage = totalPages;
        if (technicianTicketsPage < 1) technicianTicketsPage = 1;

        const startIndex = (technicianTicketsPage - 1) * technicianTicketsPerPage;
        const pageTickets = currentTechnicianTickets.slice(startIndex, startIndex + technicianTicketsPerPage);

        tbody.innerHTML = pageTickets.map(t => {
            const statusClass = t.assignment_status === 'working' ? 'style="background: #db7d39; color: #fff;"' :
                (t.assignment_status === 'acknowledged' ? 'style="background: #2e7d32; color: #fff;"' : '');

            let actionHtml = '';
            if (t.status === 'device_in_transit') {
                actionHtml = `
                    <button type="button" class="btn-table-primary btn-info rcv-tkt-btn" data-id="${t.ticket_id}" style="margin-right: 4px;" title="Confirm hardware receipt at workshop">Confirm Receipt</button>
                    <button type="button" class="btn-table-outline view-tkt-btn" data-id="${t.ticket_id}">Workspace</button>
                `;
            } else if (t.assignment_status === 'assigned') {
                actionHtml = `
                    <button type="button" class="btn-table-primary ack-btn" data-id="${t.ticket_id}" style="margin-right: 4px;">Ack</button>
                    <button type="button" class="btn-table-outline view-tkt-btn" data-id="${t.ticket_id}">Open</button>
                `;
            } else if (t.assignment_status === 'acknowledged') {
                actionHtml = `
                    <button type="button" class="btn-table-start start-btn" data-id="${t.ticket_id}" style="margin-right: 4px;">Start</button>
                    <button type="button" class="btn-table-outline view-tkt-btn" data-id="${t.ticket_id}">Open</button>
                `;
            } else {
                actionHtml = `
                    <button type="button" class="btn-table-outline view-tkt-btn" data-id="${t.ticket_id}">Open Workspace</button>
                `;
            }
            if (Number(t.has_pending_reassignment) === 1) {
                actionHtml += '<span class="reassignment-pending-note">Awaiting admin review</span>';
            }

            let timerDisplay = '—';
            if (t.assignment_status === 'working' && t.work_started_at) {
                timerDisplay = `<span class="live-ticket-timer" data-started="${escapeHtml(t.work_started_at)}" style="color: var(--slr-maroon-dark); font-weight: 600; font-family: monospace;">${formatElapsedTime(t.work_started_at)}</span>`;
            } else if (t.work_ended_at && t.work_started_at) {
                const totalDur = formatDuration(t.work_started_at, t.work_ended_at);
                timerDisplay = totalDur
                    ? `<span style="font-family: monospace; font-weight: 600; color: #334155;" title="Total session duration: ${totalDur}">${totalDur}</span> <span style="font-size: 11px; color: #64748b;">(Done)</span>`
                    : '<span style="color: #64748b; font-size: 12px;">Concluded</span>';
            } else if (t.assignment_status === 'assigned' || t.assignment_status === 'acknowledged') {
                timerDisplay = `<span style="color: #64748b; font-size: 12px;" title="Assigned on ${escapeHtml(t.assigned_at || '')}">Not Started</span>`;
            } else if (t.work_ended_at) {
                timerDisplay = '<span style="color: #64748b; font-size: 12px;">Concluded</span>';
            } else {
                timerDisplay = `<span style="color: #64748b; font-size: 12px;">${formatDate(t.assigned_at)}</span>`;
            }

            return `
                <tr>
                    <td>
                        <div><strong style="color: var(--slr-maroon-dark);">${escapeHtml(t.ticket_number)}</strong></div>
                        ${formatSeverityBadge(t.severity)}
                    </td>
                    <td>
                        <div style="font-weight: 600; color: #1e293b; font-size: 13px;">${escapeHtml(t.problem_name || t.manual_problem_description || t.problem_details || 'Diagnostic Fault')}</div>
                        <div style="font-size: 12px; color: #64748b; margin-top: 3px;">
                            ${window.SLR_UI.getIcon('user', 13)} ${escapeHtml(t.affected_worker_name || 'Staff')}
                            ${t.affected_worker_employee_no ? `<span style="font-size: 11px; color: #94a3b8;">(${escapeHtml(t.affected_worker_employee_no)})</span>` : ''}
                            ${t.contact_number ? ` · <a href="tel:${escapeHtml(t.contact_number)}" style="color: #2e6644; font-weight: 600; text-decoration: none;" title="Call contact number">${window.SLR_UI.getIcon('phone', 12)} ${escapeHtml(t.contact_number)}</a>` : ''}
                        </div>
                    </td>
                    <td>
                        <div style="font-family: monospace; font-size: 13px;">${escapeHtml(t.serial_number || '-')}</div>
                        <div style="font-size: 11px; color: #7a7371;">${escapeHtml(t.asset_type_name || 'Hardware')}</div>
                    </td>
                    <td style="font-size: 13px;">${escapeHtml(t.location_unit_name || t.current_location_name || t.facility_name || '-')}</td>
                    <td>
                        ${formatStatusBadge(t.status || t.assignment_status || 'assigned')}
                        ${formatReassignmentBadge(t)}
                    </td>
                    <td style="font-size: 13px;">${timerDisplay}</td>
                    <td class="col-actions">${actionHtml}</td>
                </tr>
            `;
        }).join('');

        // Bind quick action buttons
        tbody.querySelectorAll('.ack-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const tId = btn.getAttribute('data-id');
                try {
                    btn.disabled = true;
                    btn.textContent = '...';
                    const ackRes = await window.api.post('technician/tickets/acknowledge', { ticket_id: tId });
                    if (ackRes.status === 'success') {
                        showGlobalMessage('Ticket assignment acknowledged.');
                        loadTickets();
                        loadOverview();
                    }
                } catch (err) {
                    window.toast(err.message, 'danger');
                } finally {
                    btn.disabled = false;
                }
            });
        });

        tbody.querySelectorAll('.start-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const tId = btn.getAttribute('data-id');
                try {
                    btn.disabled = true;
                    btn.textContent = '...';
                    const sRes = await window.api.post('technician/tickets/start-work', { ticket_id: tId });
                    if (sRes.status === 'success') {
                        showGlobalMessage('Work session started.');
                        loadTickets();
                        loadOverview();
                    }
                } catch (err) {
                    window.toast(err.message, 'danger');
                } finally {
                    btn.disabled = false;
                }
            });
        });

        tbody.querySelectorAll('.rcv-tkt-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                currentDossierTicketId = Number(btn.getAttribute('data-id'));
                openConfirmReceivedModal();
            });
        });

        tbody.querySelectorAll('.view-tkt-btn').forEach(btn => {
            btn.addEventListener('click', () => openTicketDossier(btn.getAttribute('data-id')));
        });

        // Render pagination controls
        if (paginationEl) {
            if (totalPages <= 1) {
                paginationEl.innerHTML = '';
            } else {
                paginationEl.innerHTML = `
                    <div style="display: flex; gap: 8px; align-items: center; font-size: 12px;">
                        <span>Page ${technicianTicketsPage} of ${totalPages} (${totalTickets} tickets)</span>
                        <button type="button" class="btn-table-outline" id="tech-tkt-prev" ${technicianTicketsPage === 1 ? 'disabled' : ''}>Previous</button>
                        <button type="button" class="btn-table-outline" id="tech-tkt-next" ${technicianTicketsPage === totalPages ? 'disabled' : ''}>Next</button>
                    </div>
                `;
                const prevBtn = paginationEl.querySelector('#tech-tkt-prev');
                const nextBtn = paginationEl.querySelector('#tech-tkt-next');
                if (prevBtn) prevBtn.addEventListener('click', () => {
                    technicianTicketsPage--;
                    renderTechnicianTicketsPage();
                });
                if (nextBtn) nextBtn.addEventListener('click', () => {
                    technicianTicketsPage++;
                    renderTechnicianTicketsPage();
                });
            }
        }

        startTableTimerInterval();
    }

    let tableTimerInterval = null;
    function startTableTimerInterval() {
        if (tableTimerInterval) {
            clearInterval(tableTimerInterval);
            tableTimerInterval = null;
        }
        const liveTimers = document.querySelectorAll('.live-ticket-timer');
        if (liveTimers.length === 0) return;

        tableTimerInterval = setInterval(() => {
            const currentTimers = document.querySelectorAll('.live-ticket-timer');
            if (currentTimers.length === 0) {
                clearInterval(tableTimerInterval);
                tableTimerInterval = null;
                return;
            }
            currentTimers.forEach(el => {
                const started = el.getAttribute('data-started');
                if (started) {
                    el.textContent = formatElapsedTime(started);
                }
            });
        }, 1000);
    }

    async function loadTickets() {
        const tbody = document.querySelector('#technician-tickets-tbody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #7a7371; padding: 32px;">Loading…</td></tr>';

        const search = ticketSearchInput ? ticketSearchInput.value.trim() : '';

        try {
            const url = `technician/tickets?status=${encodeURIComponent(currentTicketTab)}&search=${encodeURIComponent(search)}`;
            const res = await window.api.get(url);

            if (res.status === 'success' && res.tickets) {
                if (res.tickets.length === 0 && search !== '' && currentTicketTab !== 'all') {
                    // Check if matching tickets exist in other tabs
                    try {
                        const allRes = await window.api.get(`technician/tickets?status=all&search=${encodeURIComponent(search)}`);
                        if (allRes.status === 'success' && allRes.tickets && allRes.tickets.length > 0) {
                            const tabNames = {
                                active: 'Active Repairs',
                                assigned: 'Awaiting Acknowledgement',
                                in_transit: 'In Transit',
                                working: 'In Progress (Working)',
                                completed: 'Resolved / Completed',
                            };
                            const currentName = tabNames[currentTicketTab] || currentTicketTab;
                            tbody.innerHTML = `
                                <tr>
                                    <td colspan="7" style="text-align: center; color: #475569; padding: 32px;">
                                        <div style="font-size: 14px;">No tickets matching "<strong>${escapeHtml(search)}</strong>" in <em>${escapeHtml(currentName)}</em>.</div>
                                        <div style="margin-top: 6px; font-size: 13px; color: #64748b;">Found <strong>${allRes.tickets.length}</strong> matching ticket(s) in other queues.</div>
                                        <button type="button" class="btn-table-primary" id="search-switch-all-btn" style="margin-top: 12px; background: var(--slr-maroon); border-color: var(--slr-maroon); cursor: pointer;">
                                            View in All Assigned (${allRes.tickets.length})
                                        </button>
                                    </td>
                                </tr>
                            `;
                            const switchBtn = tbody.querySelector('#search-switch-all-btn');
                            if (switchBtn) {
                                switchBtn.addEventListener('click', () => {
                                    currentTicketTab = 'all';
                                    updateTicketSubnavTabs();
                                    currentTechnicianTickets = allRes.tickets;
                                    technicianTicketsPage = 1;
                                    renderTechnicianTicketsPage();
                                });
                            }
                            const paginationEl = document.querySelector('#technician-tickets-pagination');
                            if (paginationEl) paginationEl.innerHTML = '';
                            return;
                        }
                    } catch (_) {}
                }

                currentTechnicianTickets = res.tickets;
                technicianTicketsPage = 1;
                renderTechnicianTicketsPage();
                if (search === '') {
                    if (currentTicketTab === 'active') {
                        const activeTabCount = document.querySelector('#tab-count-active');
                        if (activeTabCount) activeTabCount.textContent = res.tickets.length;
                    } else if (currentTicketTab === 'in_transit') {
                        const inTransitTabCount = document.querySelector('#in-transit-tab-count');
                        if (inTransitTabCount) inTransitTabCount.textContent = res.tickets.length;
                    }
                }
            }
        } catch (e) {
            console.error('Failed to load technician tickets:', e);
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #b71c1c; padding: 32px;">Error loading assigned tickets.</td></tr>';
        }
    }

    // =========================================================================
    // TICKET DOSSIER WORKSPACE DIALOG
    // =========================================================================
    const dossierDialog = document.querySelector('#ticket-dossier-dialog');
    const closeDossierTopBtn = document.querySelector('#close-dossier-top-btn');
    const closeDossierBtn = document.querySelector('#close-dossier-btn');
    const dossierMoreActionsToggle = document.querySelector('#dossier-more-actions-toggle');
    const dossierMoreDropdown = document.querySelector('#dossier-more-dropdown');

    if (closeDossierTopBtn) closeDossierTopBtn.addEventListener('click', () => {
        if (dossierMoreDropdown) dossierMoreDropdown.style.display = 'none';
        dossierDialog.close();
    });
    if (closeDossierBtn) closeDossierBtn.addEventListener('click', () => {
        if (dossierMoreDropdown) dossierMoreDropdown.style.display = 'none';
        dossierDialog.close();
    });

    if (dossierMoreActionsToggle && dossierMoreDropdown) {
        dossierMoreActionsToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = dossierMoreDropdown.style.display === 'flex';
            dossierMoreDropdown.style.display = isOpen ? 'none' : 'flex';
            dossierMoreActionsToggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        });

        document.addEventListener('click', (e) => {
            if (!dossierMoreDropdown.contains(e.target) && e.target !== dossierMoreActionsToggle) {
                dossierMoreDropdown.style.display = 'none';
                dossierMoreActionsToggle.setAttribute('aria-expanded', 'false');
            }
        });

        dossierMoreDropdown.querySelectorAll('button').forEach(btn => {
            btn.addEventListener('click', () => {
                dossierMoreDropdown.style.display = 'none';
                dossierMoreActionsToggle.setAttribute('aria-expanded', 'false');
            });
        });
    }

    const dossierPrintBtn = document.querySelector('#dossier-print-btn');
    if (dossierPrintBtn) {
        dossierPrintBtn.addEventListener('click', () => {
            const genDateEl = document.querySelector('#print-ticket-generated-date');
            if (genDateEl) genDateEl.textContent = new Date().toLocaleString();
            document.body.classList.add('printing-ticket-summary');
            window.print();
        });
        window.addEventListener('afterprint', () => {
            document.body.classList.remove('printing-ticket-summary');
        });
    }

    function switchDossierTab(tabKey) {
        document.querySelectorAll('.dossier-module-card').forEach(card => {
            const isActive = card.getAttribute('data-tab') === tabKey;
            card.classList.toggle('active', isActive);
            card.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        document.querySelectorAll('.dossier-panel').forEach(panel => {
            panel.classList.toggle('active', panel.id === `dossier-panel-${tabKey}`);
        });
    }

    document.querySelectorAll('.dossier-module-card').forEach(card => {
        card.addEventListener('click', () => {
            const tabKey = card.getAttribute('data-tab');
            if (tabKey) switchDossierTab(tabKey);
        });
        card.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                const tabKey = card.getAttribute('data-tab');
                if (tabKey) switchDossierTab(tabKey);
            }
        });
    });

    document.querySelector('#hub-confirm-rcv-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        openConfirmReceivedModal();
    });

    document.querySelector('#hub-add-inspection-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        switchDossierTab('inspections');
        openInspectionModal();
    });

    document.querySelector('#hub-new-remote-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        switchDossierTab('remote');
        openRemoteSessionModal();
    });

    document.querySelector('#hub-req-handover-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        switchDossierTab('handover');
        openRequestHandoverModal();
    });

    document.querySelector('#hub-add-dep-btn')?.addEventListener('click', (e) => {
        e.stopPropagation();
        switchDossierTab('dependencies');
        openDependencyModal();
    });

    let dossierTimerInterval = null;

    function updateDossierStepper(status) {
        const s = String(status || '').toLowerCase();
        const steps = {
            1: document.querySelector('#step-assigned'),
            2: document.querySelector('#step-accepted'),
            3: document.querySelector('#step-working'),
            4: document.querySelector('#step-resolved'),
        };
        const conns = {
            1: document.querySelector('#conn-1'),
            2: document.querySelector('#conn-2'),
            3: document.querySelector('#conn-3'),
        };

        Object.values(steps).forEach(st => st && st.classList.remove('active', 'completed'));
        Object.values(conns).forEach(cn => cn && cn.classList.remove('active'));

        if (s === 'assigned') {
            steps[1]?.classList.add('active');
        } else if (s === 'acknowledged') {
            steps[1]?.classList.add('completed');
            conns[1]?.classList.add('active');
            steps[2]?.classList.add('active');
        } else if (s === 'resolved' || s === 'closed') {
            for (let i = 1; i <= 4; i++) steps[i]?.classList.add('completed');
            for (let i = 1; i <= 3; i++) conns[i]?.classList.add('active');
        } else {
            // in_progress / under_inspection / handover / workshop / reopened
            steps[1]?.classList.add('completed');
            conns[1]?.classList.add('active');
            steps[2]?.classList.add('completed');
            conns[2]?.classList.add('active');
            steps[3]?.classList.add('active');
        }
    }

    function updateDossierActionBanner(t, a, handovers, remoteSessions, pendingReassignment, closedAsUnrepairable) {
        const iconEl = document.querySelector('#dossier-banner-icon');
        const titleEl = document.querySelector('#dossier-banner-title');
        const subEl = document.querySelector('#dossier-banner-sub');

        const acceptStartBtn = document.querySelector('#dossier-accept-start-btn');
        const ackBtn = document.querySelector('#dossier-ack-btn');
        const startWorkBtn = document.querySelector('#dossier-start-work-btn');
        const beginInspBtn = document.querySelector('#dossier-begin-insp-btn');
        const concludeInspBtn = document.querySelector('#dossier-conclude-insp-btn');
        const reqHandoverBtn = document.querySelector('#dossier-req-handover-btn');
        const confirmRcvBtn = document.querySelector('#dossier-confirm-rcv-btn');
        const readyCollectBtn = document.querySelector('#dossier-ready-collect-btn');
        const resolveBtn = document.querySelector('#dossier-resolve-btn');
        const remoteBtn = document.querySelector('#dossier-remote-btn');
        const endRemoteBtn = document.querySelector('#dossier-end-remote-btn');
        const timerWrap = document.querySelector('#dossier-timer-wrap');
        const timerText = document.querySelector('#dossier-timer-text');

        const hubConfirmRcvBtn = document.querySelector('#hub-confirm-rcv-btn');
        [acceptStartBtn, ackBtn, startWorkBtn, beginInspBtn, concludeInspBtn, reqHandoverBtn, confirmRcvBtn, readyCollectBtn, resolveBtn, remoteBtn, endRemoteBtn, timerWrap, hubConfirmRcvBtn].forEach(btn => {
            if (btn) btn.style.display = 'none';
        });

        const status = (t.status || '').toLowerCase();
        const assignStatus = (a ? a.assignment_status : '').toLowerCase();
        const activeRemote = Array.isArray(remoteSessions) ? remoteSessions.find(s => s.outcome === 'ongoing') : null;

        if (assignStatus === 'working' && a && a.work_started_at) {
            if (timerWrap) timerWrap.style.display = 'inline-block';
            if (dossierTimerInterval) clearInterval(dossierTimerInterval);
            const updateDossierTimer = () => {
                if (timerText) timerText.textContent = formatElapsedTime(a.work_started_at);
            };
            updateDossierTimer();
            dossierTimerInterval = setInterval(updateDossierTimer, 1000);
        } else {
            if (dossierTimerInterval) {
                clearInterval(dossierTimerInterval);
                dossierTimerInterval = null;
            }
        }

        if (status === 'reopened') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('refresh-cw', 20);
            if (titleEl) titleEl.textContent = 'Ticket Reopened by Department Officer';
            if (subEl) subEl.textContent = 'The ground worker / officer indicated the issue remains unresolved. Review notes below and resume active work.';
            if (acceptStartBtn) {
                acceptStartBtn.innerHTML = `${window.SLR_UI.getIcon('tool', 14)} Resume Active Work`;
                acceptStartBtn.style.display = 'inline-block';
            }
        } else if (assignStatus === 'assigned' || assignStatus === 'acknowledged') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('file-text', 20);
            if (titleEl) titleEl.textContent = 'Assignment Ready — Accept to Begin Work';
            if (subEl) subEl.textContent = 'Accept this work order to commence diagnostic testing, remote assistance, or physical repair.';
            if (acceptStartBtn) {
                acceptStartBtn.innerHTML = `${window.SLR_UI.getIcon('check', 14)} Accept & Start Work`;
                acceptStartBtn.style.display = 'inline-block';
            }
        } else if (activeRemote) {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('monitor', 20);
            const codeStr = activeRemote.session_code ? ` (ID: ${escapeHtml(activeRemote.session_code)})` : '';
            if (titleEl) titleEl.textContent = `Remote Assistance in Progress — ${escapeHtml(activeRemote.tool_name)}${codeStr}`;
            if (subEl) subEl.textContent = 'A remote desktop support session is currently open. When finished troubleshooting, conclude the session to record findings.';
            if (endRemoteBtn) {
                endRemoteBtn.setAttribute('data-session-id', activeRemote.session_id);
                endRemoteBtn.style.display = 'inline-block';
            }
            if (resolveBtn) resolveBtn.style.display = 'inline-block';
        } else if (status === 'under_inspection') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('search', 20);
            if (titleEl) titleEl.textContent = 'Active Diagnostic Inspection in Progress';
            if (subEl) subEl.textContent = 'You are currently conducting an inspection. Complete inspection when done, launch remote assistance, request workshop handover, or mark fixed.';
            if (concludeInspBtn) concludeInspBtn.style.display = 'inline-block';
            if (remoteBtn) remoteBtn.style.display = 'inline-block';
            if (reqHandoverBtn) reqHandoverBtn.style.display = 'inline-block';
            if (resolveBtn) resolveBtn.style.display = 'inline-block';
        } else if (status === 'handover_requested') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('box', 20);
            if (titleEl) titleEl.textContent = 'Workshop Handover Requested';
            if (subEl) subEl.textContent = 'Waiting for Department Officer (AO/BO) to dispatch device to the Central Workshop with a carrier.';
        } else if (status === 'device_in_transit') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('box', 20);
            if (titleEl) titleEl.textContent = 'Equipment Dispatched & In Transit';
            const latestH = (t && t.latest_handover) || (Array.isArray(handovers) && handovers.length > 0 ? handovers[handovers.length - 1] : null);
            let carrierStr = '';
            if (latestH && latestH.carrier_name) {
                const phoneHtml = latestH.carrier_contact 
                    ? ` (${window.SLR_UI ? window.SLR_UI.getIcon('phone', 14) : ''} <a href="tel:${escapeHtml(latestH.carrier_contact)}" style="color: inherit; text-decoration: underline;">${escapeHtml(latestH.carrier_contact)}</a>)` 
                    : '';
                carrierStr = ` Carrier: <strong>${escapeHtml(latestH.carrier_name)}</strong>${phoneHtml}.`;
            }
            if (subEl) subEl.innerHTML = `The device is on its way to the workshop.${carrierStr} Confirm receipt when physically arrived.`;
            if (confirmRcvBtn) {
                confirmRcvBtn.innerHTML = `${window.SLR_UI ? window.SLR_UI.getIcon('box', 16) : ''} Confirm Device Received`;
                confirmRcvBtn.style.display = 'inline-flex';
                confirmRcvBtn.style.alignItems = 'center';
                confirmRcvBtn.style.gap = '6px';
                confirmRcvBtn.style.color = '#ffffff';
            }
            if (hubConfirmRcvBtn) {
                hubConfirmRcvBtn.innerHTML = `${window.SLR_UI ? window.SLR_UI.getIcon('box', 14) : ''} Confirm Device Received`;
                hubConfirmRcvBtn.style.display = 'inline-flex';
                hubConfirmRcvBtn.style.alignItems = 'center';
                hubConfirmRcvBtn.style.gap = '6px';
                hubConfirmRcvBtn.style.color = '#ffffff';
            }
        } else if (status === 'device_received') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('tool', 20);
            if (titleEl) titleEl.textContent = 'Device Received at Central Workshop — Bench Repair';
            if (subEl) subEl.textContent = 'Hardware is on the workshop bench. Perform component repair, testing, and mark as ready for collection.';
            if (readyCollectBtn) readyCollectBtn.style.display = 'inline-block';
            if (beginInspBtn) beginInspBtn.style.display = 'inline-block';
        } else if (status === 'ready_to_collect') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('check', 20);
            if (titleEl) titleEl.textContent = 'Repaired & Verified — Ready for Collection';
            if (subEl) subEl.textContent = 'Equipment has been marked repaired and tested. Waiting for AO/BO to collect the device and verify working order.';
        } else if (status === 'resolved') {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('clock', 20);
            if (titleEl) titleEl.textContent = 'Ticket Fixed — Awaiting Officer Sign-Off';
            if (subEl) subEl.textContent = 'Resolution submitted. The ticket will close automatically once the department officer verifies working order.';
        } else if (status === 'closed') {
            if (closedAsUnrepairable) {
                if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('alert-triangle', 20);
                if (titleEl) titleEl.textContent = 'Ticket Closed — Asset Cannot Be Repaired';
                if (subEl) subEl.textContent = 'Administration closed this ticket and recorded the asset condition as not working.';
            } else {
                if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('check', 20);
                if (titleEl) titleEl.textContent = 'Ticket Closed & Verified Operational';
                if (subEl) subEl.textContent = 'Repair workflow completed and verified by station personnel.';
            }
        } else {
            // in_progress / general
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('settings', 20);
            if (titleEl) titleEl.textContent = 'Active Repair Session';
            if (subEl) subEl.textContent = 'Carry out on-site diagnostics, start a remote session, record findings, or mark ticket as fixed.';
            if (resolveBtn) resolveBtn.style.display = 'inline-block';
            if (remoteBtn) remoteBtn.style.display = 'inline-block';
            if (beginInspBtn) beginInspBtn.style.display = 'inline-block';
            if (reqHandoverBtn) reqHandoverBtn.style.display = 'inline-block';
        }

        if (pendingReassignment) {
            if (iconEl) iconEl.innerHTML = window.SLR_UI.getIcon('alert-triangle', 20);
            if (titleEl) titleEl.textContent = 'Repair Work Paused — Admin Review Pending';
            if (subEl) subEl.textContent = 'Work actions are paused while an administrator reviews your reassignment request.';
            document.querySelectorAll('#dossier-banner-actions button:not(#dossier-end-remote-btn)').forEach(button => {
                button.style.display = 'none';
            });
            if (timerWrap) timerWrap.style.display = 'none';
            if (dossierTimerInterval) {
                clearInterval(dossierTimerInterval);
                dossierTimerInterval = null;
            }
            if (dossierMoreDropdown) dossierMoreDropdown.style.display = 'none';
        }
    }

    function setDossierPendingReassignment(pending) {
        if (!dossierDialog) return;
        const pauseTitle = 'Disabled while an administrator reviews the reassignment request.';
        const allowedIds = new Set([
            'close-dossier-top-btn',
            'close-dossier-btn',
            'dossier-print-btn',
            'dossier-end-remote-btn',
        ]);

        dossierDialog.querySelectorAll('button').forEach(button => {
            const canEndRemoteSession = button.classList.contains('end-specific-remote-btn');
            if (pending && !allowedIds.has(button.id) && !canEndRemoteSession) {
                if (!button.hasAttribute('data-reassignment-disabled')) {
                    button.dataset.reassignmentDisabled = button.disabled ? 'true' : 'false';
                    button.dataset.reassignmentTitle = button.getAttribute('title') || '';
                }
                button.disabled = true;
                button.title = pauseTitle;
            } else if (!pending && button.hasAttribute('data-reassignment-disabled')) {
                button.disabled = button.dataset.reassignmentDisabled === 'true';
                const originalTitle = button.dataset.reassignmentTitle || '';
                if (originalTitle) {
                    button.title = originalTitle;
                } else {
                    button.removeAttribute('title');
                }
                delete button.dataset.reassignmentDisabled;
                delete button.dataset.reassignmentTitle;
            }
        });
    }

    function renderDossierCustody(handovers, ticket) {
        const container = document.querySelector('#dossier-custody-content');
        if (!container) return;

        const hasHandovers = Array.isArray(handovers) && handovers.length > 0;
        const status = (ticket.status || '').toLowerCase();
        const isInHandoverFlow = ['handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect'].includes(status) || hasHandovers;

        if (!isInHandoverFlow) {
            container.innerHTML = `
                <div style="padding: 16px; background: #faf8f6; border-radius: 6px; border: 1px dashed #dcd7d2; text-align: center; color: #7a7371; font-size: 13px;">
                    Hardware remains on-site at <strong>${escapeHtml(ticket.location_unit_name || 'department')}</strong>. If workshop diagnostic, board soldering, or advanced testing is required, click <strong>Request Handover</strong> above.
                </div>
            `;
            return;
        }

        const latest = (ticket && ticket.latest_handover) || (hasHandovers ? handovers[handovers.length - 1] : null);
        let timelineHtml = '<div class="custody-timeline">';

        // Stage 1: Request
        timelineHtml += `
            <div class="custody-step active">
                <div class="custody-step-marker">✓</div>
                <div class="custody-step-body">
                    <strong>Workshop Handover Requested</strong>
                    <p class="small-muted" style="margin: 2px 0 0 0;">Destination: ${escapeHtml(latest?.expected_recipient_name || 'SLR Central ICT Workshop')}</p>
                </div>
            </div>
        `;

        // Stage 2: Dispatch / Transit
        const isDispatched = ['device_in_transit', 'device_received', 'ready_to_collect', 'resolved', 'closed'].includes(status) || (latest && latest.dispatch_status !== 'pending_dispatch');
        timelineHtml += `
            <div class="custody-step ${isDispatched ? 'active' : ''}">
                <div class="custody-step-marker">${isDispatched ? '✓' : '2'}</div>
                <div class="custody-step-body">
                    <strong>${isDispatched ? 'Dispatched with Carrier' : 'Awaiting AO/BO Dispatch'}</strong>
                    ${latest && latest.carrier_name ? `
                        <p class="small-muted" style="margin: 2px 0 0 0;">
                            Carrier: <strong>${escapeHtml(latest.carrier_name)}</strong> ${latest.carrier_contact ? `(${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(latest.carrier_contact)})` : ''}
                            ${latest.dispatched_at ? ` &bull; ${formatDate(latest.dispatched_at)}` : ''}
                        </p>
                    ` : '<p class="small-muted" style="margin: 2px 0 0 0;">Waiting for department officer to hand over equipment to carrier.</p>'}
                </div>
            </div>
        `;

        // Stage 3: Received at Workshop
        const isReceived = ['device_received', 'ready_to_collect', 'resolved', 'closed'].includes(status) || (latest && (latest.dispatch_status === 'received' || latest.dispatch_status === 'returned'));
        timelineHtml += `
            <div class="custody-step ${isReceived ? 'active' : ''}">
                <div class="custody-step-marker">${isReceived ? '✓' : '3'}</div>
                <div class="custody-step-body">
                    <strong>${isReceived ? 'Received at Workshop' : 'Awaiting Workshop Receipt'}</strong>
                    ${latest && latest.received_by_name ? `
                        <p class="small-muted" style="margin: 2px 0 0 0;">
                            Received by: <strong>${escapeHtml(latest.received_by_name)}</strong> ${latest.received_confirmed_at ? ` &bull; ${formatDate(latest.received_confirmed_at)}` : ''}
                        </p>
                    ` : '<p class="small-muted" style="margin: 2px 0 0 0;">Workshop technician or admin confirms physical receipt upon arrival.</p>'}
                </div>
            </div>
        `;

        // Stage 4: Collection / Return
        const isReadyOrReturned = ['ready_to_collect', 'resolved', 'closed'].includes(status);
        timelineHtml += `
            <div class="custody-step ${isReadyOrReturned ? 'active' : ''}">
                <div class="custody-step-marker">${isReadyOrReturned ? '✓' : '4'}</div>
                <div class="custody-step-body">
                    <strong>${status === 'ready_to_collect' ? 'Ready for Department Collection' : (status === 'closed' || status === 'resolved' ? 'Returned & Verified Operational' : 'Return to Department')}</strong>
                    <p class="small-muted" style="margin: 2px 0 0 0;">
                        ${status === 'ready_to_collect' ? 'Repairs verified. AO/BO notified to collect device.' : (status === 'closed' ? 'Equipment returned to station and confirmed working.' : 'Pending repair completion.')}
                    </p>
                </div>
            </div>
        `;

        timelineHtml += '</div>';

        if (status === 'device_in_transit') {
            timelineHtml += `
                <div style="margin-top: 14px; padding: 12px 16px; background: #f0f7ff; border: 1px solid #c8e1ff; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <div>
                        <strong style="color: #0369a1; font-size: 13px;">Equipment In Transit — Arrived at GMR Office ICT Branch?</strong>
                        <p class="small-muted" style="margin: 2px 0 0 0;">Carrier: <strong>${escapeHtml(latest?.carrier_name || 'Carrier')}</strong> ${latest?.carrier_contact ? `(${escapeHtml(latest.carrier_contact)})` : ''}</p>
                    </div>
                    <button type="button" class="btn-action-primary" id="panel-confirm-rcv-btn" style="background: #0369a1; white-space: nowrap; color: #ffffff;">Confirm Device Received</button>
                </div>
            `;
        }

        let tableHtml = '';
        if (hasHandovers) {
            tableHtml = `
                <div class="admin-table-container" style="margin-top: 14px;">
                    <table class="admin-data-table">
                        <thead>
                            <tr>
                                <th>Type / Status</th>
                                <th>Carrier / Sender</th>
                                <th>Received By</th>
                                <th>Condition</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${handovers.map(h => `
                                <tr>
                                    <td>${formatStatusBadge(h.dispatch_status || h.handover_type)}</td>
                                    <td>${escapeHtml(h.carrier_name || h.handed_over_by_name || '-')} ${h.carrier_contact ? `(${escapeHtml(h.carrier_contact)})` : ''}</td>
                                    <td>${escapeHtml(h.received_by_name || '-')}</td>
                                    <td>${escapeHtml(h.device_condition || '-')}</td>
                                    <td>${formatDate(h.handover_at || h.dispatched_at || h.created_at)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            `;
        }

        container.innerHTML = timelineHtml + tableHtml;

        const panelConfirmBtn = container.querySelector('#panel-confirm-rcv-btn');
        if (panelConfirmBtn) {
            panelConfirmBtn.addEventListener('click', openConfirmReceivedModal);
        }
    }

    function renderDossierAttachments(attachments) {
        const countEl = document.querySelector('#dossier-attachments-count');
        const container = document.querySelector('#dossier-attachments-container');
        if (!container) return;

        if (!Array.isArray(attachments) || attachments.length === 0) {
            if (countEl) countEl.textContent = '0 files';
            container.innerHTML = '<p style="font-size: 13px; color: #7a7371; margin: 0;">No attachments uploaded with this ticket.</p>';
            return;
        }

        if (countEl) {
            countEl.textContent = `${attachments.length} ${attachments.length === 1 ? 'file' : 'files'}`;
        }

        const cards = attachments.map((att) => {
            const attId = Number(att.attachment_id);
            if (!Number.isInteger(attId) || attId <= 0) return '';

            const fileName = escapeHtml(att.file_name || 'Attachment');
            const url = escapeHtml(window.api.baseUrl + 'attachments?id=' + encodeURIComponent(attId));
            const isImage = String(att.mime_type || '').startsWith('image/');

            return `
                <a class="ticket-attachment-card" href="${url}" target="_blank" rel="noopener noreferrer" title="${fileName}">
                    ${isImage
                        ? `<img class="ticket-attachment-preview" src="${url}" alt="${fileName}" loading="lazy">`
                        : '<span class="ticket-attachment-file" aria-hidden="true">FILE</span>'}
                    <span class="ticket-attachment-name">${fileName}</span>
                    <span class="ticket-attachment-action">${isImage ? `${window.SLR_UI.getIcon('search', 14)} View full image` : `${window.SLR_UI.getIcon('file-text', 14)} Download file`}</span>
                </a>
            `;
        }).filter(Boolean).join('');

        container.innerHTML = cards ? `<div class="ticket-attachments-grid">${cards}</div>` : '<p style="font-size: 13px; color: #7a7371; margin: 0;">No attachments uploaded with this ticket.</p>';
    }

    function renderDossierInspections(inspections, ticketId, ticket) {
        const countEl = document.querySelector('#dossier-inspections-count');
        const container = document.querySelector('#dossier-inspections-list');
        if (!container) return;

        if (countEl) {
            countEl.textContent = Array.isArray(inspections) ? inspections.length : 0;
        }

        if (!Array.isArray(inspections) || inspections.length === 0) {
            container.innerHTML = `
                <div style="text-align: center; color: #7a7371; padding: 24px; background: #faf9f7; border-radius: 6px; border: 1px dashed #dcd7d2;">
                    No diagnostic inspections recorded yet. Click <strong>+ Log Inspection</strong> to record an on-site visit or diagnostic check.
                </div>
            `;
            return;
        }

        const typeLabels = {
            on_site: 'On-Site Visit',
            workshop: 'Workshop Diagnostic',
            remote: 'Remote Diagnostic',
            follow_up: 'Follow-Up Inspection',
        };

        const cards = inspections.map((insp) => {
            const inspId = Number(insp.inspection_id);
            const typeKey = insp.inspection_type || 'on_site';
            const typeTitle = typeLabels[typeKey] || 'Inspection';
            const cond = (insp.observed_condition || 'faulty').toLowerCase();
            const dateStr = insp.inspected_at ? formatDate(insp.inspected_at) : '';
            const locationStr = insp.location_name ? escapeHtml(insp.location_name) : '';
            const techName = insp.technician_name ? escapeHtml(insp.technician_name) : 'Technician';
            const techPhone = insp.technician_contact ? escapeHtml(insp.technician_contact) : '';
            const findings = escapeHtml(insp.findings || '');
            const comments = insp.comments ? escapeHtml(insp.comments) : '';
            const notes = Array.isArray(insp.notes) ? insp.notes : [];

            const notesHtml = notes.map((note) => {
                const noteDate = note.created_at ? formatDate(note.created_at) : '';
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
                            ${locationStr ? `<span class="inspection-location-tag">${window.SLR_UI.getIcon('map-pin', 14)} ${locationStr}</span>` : ''}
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
                            <span>Inspected by: <strong>${techName}</strong> ${techPhone ? `(${window.SLR_UI.getIcon('phone', 14)} ${techPhone})` : ''}</span>
                        </div>
                    </div>

                    <div class="inspection-notes-section">
                        <div class="inspection-notes-header">
                            <span class="inspection-notes-title">Follow-Up Comments &amp; Notes (${notes.length})</span>
                            <button type="button" class="btn-action-outline btn-action-compact btn-add-inspection-note" data-inspection-id="${inspId}" data-ticket-id="${ticketId}" data-type="${typeTitle}">+ Add Note</button>
                        </div>
                        ${notes.length > 0 ? `<div class="inspection-notes-thread">${notesHtml}</div>` : '<p class="small-muted" style="margin: 4px 0 0 0; font-size: 12px;">No follow-up notes added yet.</p>'}
                    </div>
                </div>
            `;
        }).join('');

        container.innerHTML = cards;
    }

    async function openTicketDossier(ticketId) {
        currentDossierTicketId = ticketId;
        if (!dossierDialog) return;
        dossierDialog.showModal();

        try {
            const res = await window.api.get(`technician/tickets/detail?id=${ticketId}`);
            if (res.status === 'success') {
                const t = res.ticket;
                const a = res.assignment;
                const pendingReassignment = Array.isArray(res.reassignments)
                    && res.reassignments.some(request => request.request_status === 'pending');
                const closedAsUnrepairable = Array.isArray(res.events)
                    && res.events.some(event => event.event_type === 'ticket_closed_unrepairable');

                const titleEl = document.querySelector('#dossier-ticket-title');
                const subEl = document.querySelector('#dossier-ticket-subtitle');
                const sevBadge = document.querySelector('#dossier-ticket-severity');
                const statBadge = document.querySelector('#dossier-ticket-status');

                if (titleEl) titleEl.textContent = `Ticket ${t.ticket_number}`;
                if (subEl) subEl.textContent = `Created on ${formatDate(t.created_at)} by ${t.submitter_name || 'Staff'}`;
                if (sevBadge) {
                    sevBadge.className = `badge badge-${t.severity}`;
                    sevBadge.textContent = formatSeverityBadgeText(t.severity);
                }
                if (statBadge) {
                    const st = (t.status || (a ? a.assignment_status : 'assigned')).toLowerCase();
                    statBadge.className = `status-badge status-${st}`;
                    statBadge.textContent = formatStatusBadgeText(st);
                }

                // Problem & Hardware Details
                const probCat = document.querySelector('#dossier-problem-category');
                if (probCat) probCat.textContent = t.problem_name || t.manual_problem_description || 'Fault';
                const probDet = document.querySelector('#dossier-problem-details');
                if (probDet) probDet.textContent = t.problem_details || '';
                const contact = t.contact_number || t.submitter_contact_number || t.location_contact_phone || '';
                const affWorker = document.querySelector('#dossier-affected-worker');
                if (affWorker) affWorker.innerHTML = `${escapeHtml(t.affected_worker_name || '-')} ${t.affected_worker_employee_no ? '(' + escapeHtml(t.affected_worker_employee_no) + ')' : ''}${contact ? ' • ' + window.SLR_UI.getIcon('phone', 14) + ' ' + escapeHtml(contact) : ''}`;
                const assetSerial = document.querySelector('#dossier-asset-serial');
                if (assetSerial) assetSerial.textContent = t.serial_number || '-';
                const assetType = document.querySelector('#dossier-asset-type');
                if (assetType) assetType.textContent = t.asset_type_name || 'Hardware';
                const assetDesc = document.querySelector('#dossier-asset-desc');
                if (assetDesc) assetDesc.textContent = t.asset_description || '';
                const locPath = t.location_parent_unit_name ? `${t.location_parent_unit_name} / ${t.location_unit_name}` : (t.location_unit_name || t.current_location_name || t.facility_name || '-');
                const assetLoc = document.querySelector('#dossier-asset-location');
                if (assetLoc) assetLoc.textContent = locPath;
                const assetCond = document.querySelector('#dossier-asset-condition');
                if (assetCond) assetCond.textContent = formatTitleCase(t.asset_condition || 'unknown');

                // 1. Update Stepper
                updateDossierStepper(t.status || (a ? a.assignment_status : 'assigned'));

                // 2. Update Context Action Banner
                updateDossierActionBanner(
                    t,
                    a,
                    res.handovers || [],
                    res.remote_sessions || [],
                    pendingReassignment,
                    closedAsUnrepairable
                );

                // 3. Attachments & evidence images
                renderDossierAttachments(res.attachments || []);

                // 4. Multi-stage inspections & diagnostics
                renderDossierInspections(res.inspections || [], ticketId, t);

                // 5. Custody & Handover Timeline
                renderDossierCustody(res.handovers || [], t);

                // 5B. Remote Assistance Sessions
                renderDossierRemoteSessions(res.remote_sessions || [], t);

                // Dependencies list
                const deps = res.dependencies || [];
                const depCountEl = document.querySelector('#dossier-dep-count');
                if (depCountEl) depCountEl.textContent = deps.length;
                const depTbody = document.querySelector('#dossier-deps-tbody');
                if (depTbody) {
                    if (deps.length === 0) {
                        depTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 20px;">No repair dependencies recorded.</td></tr>';
                    } else {
                        depTbody.innerHTML = deps.map(d => `
                            <tr>
                                <td><span class="status-badge status-assigned">${escapeHtml(formatTitleCase(d.dependency_type))}</span></td>
                                <td>${escapeHtml(d.description)}</td>
                                <td>${escapeHtml(d.vendor_name || '-')} ${d.reference_number ? '(' + escapeHtml(d.reference_number) + ')' : ''}</td>
                                <td>${formatStatusBadge(d.dependency_status)}</td>
                                <td>${formatDate(d.recorded_at)}</td>
                                <td>
                                    ${d.dependency_status !== 'resolved' ? `<button type="button" class="btn-action-outline btn-action-compact resolve-dep-btn" data-dep-id="${d.dependency_id}">Mark Resolved</button>` : '—'}
                                </td>
                            </tr>
                        `).join('');

                        depTbody.querySelectorAll('.resolve-dep-btn').forEach(b => {
                            b.addEventListener('click', async () => {
                                const depId = b.getAttribute('data-dep-id');
                                const match = deps.find(x => String(x.dependency_id) === String(depId));
                                if (!match) return;
                                try {
                                    b.disabled = true;
                                    await window.api.post('technician/tickets/dependency', {
                                        ticket_id: ticketId,
                                        dependency_id: depId,
                                        dependency_type: match.dependency_type,
                                        description: match.description,
                                        vendor_name: match.vendor_name,
                                        reference_number: match.reference_number,
                                        dependency_status: 'resolved',
                                    });
                                    openTicketDossier(ticketId);
                                } catch (err) {
                                    window.toast(err.message, 'danger');
                                } finally {
                                    b.disabled = false;
                                }
                            });
                        });
                    }
                }

                // Event timeline
                const events = res.events || [];
                const timelineContainer = document.querySelector('#dossier-events-timeline');
                if (timelineContainer) {
                    timelineContainer.innerHTML = events.map(ev => `
                        <div style="padding: 10px 14px; border-left: 3px solid var(--slr-maroon); margin-bottom: 10px; background: #faf9f7; border-radius: 0 4px 4px 0;">
                            <div style="display: flex; justify-content: space-between; font-size: 12px; color: #7a7371;">
                                <strong>${escapeHtml(ev.actor_name || 'System')} (${escapeHtml(ev.actor_role || '-')})</strong>
                                <span>${new Date(ev.occurred_at).toLocaleString()}</span>
                            </div>
                            <div style="font-weight: 600; font-size: 13px; color: var(--slr-maroon-dark); margin: 2px 0;">${escapeHtml(formatTitleCase(ev.event_type))}</div>
                            <div style="font-size: 13px; color: #333;">${escapeHtml(ev.event_details || '')}</div>
                            ${ev.reason ? `<div style="font-size: 12px; color: #555; font-style: italic; margin-top: 2px;">Reason: ${escapeHtml(ev.reason)}</div>` : ''}
                        </div>
                    `).join('');
                }

                // Condition history
                const condList = res.condition_history || [];
                const cTbody = document.querySelector('#dossier-condition-tbody');
                if (cTbody) {
                    if (condList.length === 0) {
                        cTbody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: #7a7371; padding: 20px;">No prior condition verifications recorded.</td></tr>';
                    } else {
                        cTbody.innerHTML = condList.map(c => `
                            <tr>
                                <td>${formatConditionChip(c.condition_value)}</td>
                                <td>${escapeHtml(c.verification_method || '-')}</td>
                                <td>${escapeHtml(c.observations || '-')}</td>
                                <td>${escapeHtml(c.verified_by_name || 'Technician')}</td>
                                <td>${formatDate(c.verified_at)}</td>
                            </tr>
                        `).join('');
                    }
                }
                setDossierPendingReassignment(pendingReassignment);

                // Update Hub badges and Tab counters
                const inspCount = (res.inspections || []).length;
                const remoteCount = (res.remote_sessions || []).length;
                const depCount = deps.length;
                const eventCount = events.length;
                const condCount = condList.length;

                const hubInspCountEl = document.querySelector('#hub-insp-count');
                if (hubInspCountEl) hubInspCountEl.textContent = `${inspCount} ${inspCount === 1 ? 'Log' : 'Logs'}`;
                const tabInspCountEl = document.querySelector('#tab-insp-count');
                if (tabInspCountEl) tabInspCountEl.textContent = inspCount;

                const hubRemoteCountEl = document.querySelector('#hub-remote-count');
                if (hubRemoteCountEl) hubRemoteCountEl.textContent = `${remoteCount} ${remoteCount === 1 ? 'Session' : 'Sessions'}`;
                const tabRemoteCountEl = document.querySelector('#tab-remote-count');
                if (tabRemoteCountEl) tabRemoteCountEl.textContent = remoteCount;

                const hubDepCountEl = document.querySelector('#hub-dep-count');
                if (hubDepCountEl) hubDepCountEl.textContent = `${depCount} ${depCount === 1 ? 'Blocker' : 'Blockers'}`;
                const tabDepCountEl = document.querySelector('#tab-dep-count');
                if (tabDepCountEl) tabDepCountEl.textContent = depCount;

                const hubEventCountEl = document.querySelector('#hub-event-count');
                if (hubEventCountEl) hubEventCountEl.textContent = `${eventCount} ${eventCount === 1 ? 'Event' : 'Events'}`;
                const tabEventCountEl = document.querySelector('#tab-event-count');
                if (tabEventCountEl) tabEventCountEl.textContent = eventCount;

                const hubCondCountEl = document.querySelector('#hub-cond-count');
                if (hubCondCountEl) hubCondCountEl.textContent = `${condCount} ${condCount === 1 ? 'Record' : 'Records'}`;
                const tabCondCountEl = document.querySelector('#tab-cond-count');
                if (tabCondCountEl) tabCondCountEl.textContent = condCount;

                const custodyStatusEl = document.querySelector('#hub-custody-status');
                if (custodyStatusEl) {
                    const st = (t.status || '').toLowerCase();
                    if (st === 'handover_requested') {
                        custodyStatusEl.className = 'module-status-pill pill-warning';
                        custodyStatusEl.textContent = 'Requested';
                    } else if (st === 'device_in_transit') {
                        custodyStatusEl.className = 'module-status-pill pill-active';
                        custodyStatusEl.textContent = 'In Transit';
                    } else if (st === 'device_received') {
                        custodyStatusEl.className = 'module-status-pill pill-active';
                        custodyStatusEl.textContent = 'At Workshop';
                    } else if (st === 'ready_to_collect') {
                        custodyStatusEl.className = 'module-status-pill pill-success';
                        custodyStatusEl.textContent = 'Ready to Collect';
                    } else {
                        custodyStatusEl.className = 'module-status-pill';
                        custodyStatusEl.textContent = 'On Site';
                    }
                }

                // Default to details tab
                switchDossierTab('details');

                // Populate print summary sheet
                const printValue = (selector, value) => {
                    const el = document.querySelector(selector);
                    if (el) el.textContent = value || '—';
                };
                printValue('#print-ticket-number', t.ticket_number);
                printValue('#print-ticket-status', formatStatusBadgeText(t.status || 'assigned'));
                printValue('#print-ticket-priority', formatSeverityBadgeText(t.severity));
                printValue('#print-ticket-submitted', formatDate(t.created_at));
                printValue('#print-ticket-assigned', formatDate(a ? a.assigned_at : t.assigned_at));
                printValue('#print-ticket-department', locPath);
                printValue('#print-ticket-worker', t.affected_worker_name || 'Staff');
                printValue('#print-ticket-contact', contact);
                printValue('#print-ticket-submitter', t.submitter_name || 'Department Officer');
                printValue('#print-ticket-asset', `${t.asset_type_name || 'Asset'} · ${t.serial_number || '—'}`);
                printValue('#print-ticket-serial', t.serial_number || '—');
                printValue('#print-ticket-type', t.asset_type_name || 'Hardware Asset');
                printValue('#print-ticket-model', t.asset_model || t.asset_description || 'Standard Configuration');
                printValue('#print-ticket-technician', a?.technician_name || 'Assigned Technician');
                printValue('#print-ticket-technician-contact', a?.technician_phone || '—');
                printValue('#print-ticket-handling', 'Diagnostic / Workshop Maintenance');
                printValue('#print-ticket-reason', t.problem_name || t.manual_problem_description || 'Hardware Issue');
                printValue('#print-ticket-description', t.problem_details || 'No detailed problem description provided.');
                printValue(
                    '#print-ticket-resolution-status',
                    closedAsUnrepairable ? 'Closed — Asset cannot be repaired'
                        : (t.status === 'resolved' || t.status === 'closed') ? `Resolved (${t.status})` : 'Under technical maintenance'
                );
                printValue('#print-ticket-resolution-notes', t.resolution_summary || 'Diagnostic inspection and technical maintenance underway.');

                // Equipment Transport & Workshop Handover Details on Print Sheet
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
                printValue('#print-ticket-sign-tech', latestH?.received_by_name || a?.technician_name || 'ICT Technical Officer');
            }
        } catch (e) {
            console.error('Failed to load ticket dossier:', e);
            window.toast('Failed to load ticket details: ' + e.message, 'danger');
        }
    }

    // Accept & Start Work from dossier (Unified single step)
    const dossierAcceptStartBtn = document.querySelector('#dossier-accept-start-btn');
    if (dossierAcceptStartBtn) {
        dossierAcceptStartBtn.addEventListener('click', async () => {
            if (!currentDossierTicketId) return;
            try {
                dossierAcceptStartBtn.disabled = true;
                await window.api.post('technician/tickets/accept', { ticket_id: currentDossierTicketId });
                showGlobalMessage('Ticket assignment accepted. Active work session commenced.');
                openTicketDossier(currentDossierTicketId);
                loadTickets();
                loadOverview();
            } catch (e) {
                window.toast(e.message, 'danger');
            } finally {
                dossierAcceptStartBtn.disabled = false;
            }
        });
    }

    // Acknowledge from dossier (Fallback compatibility)
    const dossierAckBtn = document.querySelector('#dossier-ack-btn');
    if (dossierAckBtn) {
        dossierAckBtn.addEventListener('click', async () => {
            if (!currentDossierTicketId) return;
            try {
                dossierAckBtn.disabled = true;
                await window.api.post('technician/tickets/acknowledge', { ticket_id: currentDossierTicketId });
                showGlobalMessage('Ticket acknowledged.');
                openTicketDossier(currentDossierTicketId);
                loadTickets();
                loadOverview();
            } catch (e) {
                window.toast(e.message, 'danger');
            } finally {
                dossierAckBtn.disabled = false;
            }
        });
    }

    // Start work from dossier
    const dossierStartBtn = document.querySelector('#dossier-start-work-btn');
    if (dossierStartBtn) {
        dossierStartBtn.addEventListener('click', async () => {
            if (!currentDossierTicketId) return;
            try {
                dossierStartBtn.disabled = true;
                await window.api.post('technician/tickets/start-work', { ticket_id: currentDossierTicketId });
                showGlobalMessage('Work session started.');
                openTicketDossier(currentDossierTicketId);
                loadTickets();
                loadOverview();
            } catch (e) {
                window.toast(e.message, 'danger');
            } finally {
                dossierStartBtn.disabled = false;
            }
        });
    }

    // Start / Conclude Inspection from dossier
    const dossierBeginInspBtn = document.querySelector('#dossier-begin-insp-btn');
    if (dossierBeginInspBtn) {
        dossierBeginInspBtn.addEventListener('click', async () => {
            if (!currentDossierTicketId) return;
            try {
                dossierBeginInspBtn.disabled = true;
                const res = await window.api.post('technician/tickets/inspection-start', { ticket_id: currentDossierTicketId });
                if (res.status === 'success') {
                    showGlobalMessage('Diagnostic inspection started. Ticket marked UNDER INSPECTION.');
                    openTicketDossier(currentDossierTicketId);
                    loadTickets();
                    loadOverview();
                }
            } catch (err) {
                window.toast(err.message, 'danger');
            } finally {
                dossierBeginInspBtn.disabled = false;
            }
        });
    }

    const dossierConcludeInspBtn = document.querySelector('#dossier-conclude-insp-btn');
    if (dossierConcludeInspBtn) {
        dossierConcludeInspBtn.addEventListener('click', async () => {
            if (!currentDossierTicketId) return;
            try {
                dossierConcludeInspBtn.disabled = true;
                const res = await window.api.post('technician/tickets/inspection-end', { ticket_id: currentDossierTicketId });
                if (res.status === 'success') {
                    showGlobalMessage('Diagnostic inspection concluded. Ticket returned to active in-progress status.');
                    openTicketDossier(currentDossierTicketId);
                    loadTickets();
                    loadOverview();
                }
            } catch (err) {
                window.toast(err.message, 'danger');
            } finally {
                dossierConcludeInspBtn.disabled = false;
            }
        });
    }

    // Modal: Request Equipment Handover to Workshop
    const requestHandoverDialog = document.querySelector('#request-handover-dialog');
    const requestHandoverForm = document.querySelector('#request-handover-form');
    const closeReqHandoverBtn = document.querySelector('#close-req-handover-btn');
    const dossierReqHandoverBtn = document.querySelector('#dossier-req-handover-btn');

    function openRequestHandoverModal() {
        if (!requestHandoverDialog || !currentDossierTicketId) return;
        document.querySelector('#req-handover-ticket-id').value = currentDossierTicketId;
        requestHandoverForm.reset();
        const destEl = document.querySelector('#req-handover-dest');
        if (destEl) destEl.value = 'GMR Office ICT Branch';
        const msgEl = document.querySelector('#req-handover-modal-msg');
        if (msgEl) msgEl.style.display = 'none';
        requestHandoverDialog.showModal();
    }

    if (dossierReqHandoverBtn) dossierReqHandoverBtn.addEventListener('click', openRequestHandoverModal);
    if (closeReqHandoverBtn) closeReqHandoverBtn.addEventListener('click', () => requestHandoverDialog.close());

    if (requestHandoverForm) {
        requestHandoverForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#req-handover-modal-msg');
            if (msgEl) msgEl.style.display = 'none';
            const submitBtn = document.querySelector('#submit-req-handover-btn');
            try {
                submitBtn.disabled = true;
                const destVal = document.querySelector('#req-handover-dest')?.value?.trim() || 'GMR Office ICT Branch';
                const condVal = document.querySelector('#req-handover-condition')?.value?.trim() || 'Requires workshop bench repair';
                const res = await window.api.post('technician/tickets/request-handover', {
                    ticket_id: currentDossierTicketId,
                    reason: document.querySelector('#req-handover-reason').value.trim(),
                    device_condition: condVal,
                    destination: destVal,
                    expected_recipient_name: destVal,
                });
                if (res.status === 'success') {
                    requestHandoverDialog.close();
                    showGlobalMessage('Workshop handover requested. Department officer (AO/BO) notified.');
                    openTicketDossier(currentDossierTicketId);
                    loadTickets();
                    loadOverview();
                }
            } catch (err) {
                if (msgEl) {
                    msgEl.textContent = err.message;
                    msgEl.style.display = 'block';
                } else {
                    window.toast(err.message, 'danger');
                }
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

    // Modal: Confirm Device Received at Workshop
    const confirmReceivedDialog = document.querySelector('#confirm-received-dialog');
    const confirmReceivedForm = document.querySelector('#confirm-received-form');
    const closeConfirmRcvBtn = document.querySelector('#close-confirm-rcv-btn');
    const dossierConfirmRcvBtn = document.querySelector('#dossier-confirm-rcv-btn');

    async function openConfirmReceivedModal() {
        if (!confirmReceivedDialog || !currentDossierTicketId) return;
        document.querySelector('#confirm-rcv-ticket-id').value = currentDossierTicketId;
        confirmReceivedForm.reset();
        const msgEl = document.querySelector('#confirm-rcv-modal-msg');
        if (msgEl) msgEl.style.display = 'none';

        const user = window.auth ? (window.auth.currentUser || (typeof window.auth.getUser === 'function' ? window.auth.getUser() : null)) : null;
        if (user) {
            const nameInput = document.querySelector('#confirm-rcv-name');
            const empInput = document.querySelector('#confirm-rcv-emp');
            if (nameInput) nameInput.value = user.full_name || user.username || '';
            if (empInput) empInput.value = user.employee_number || '';
        }

        if (typeof confirmReceivedDialog.showModal === 'function' && !confirmReceivedDialog.open) {
            confirmReceivedDialog.showModal();
        }

        const carrierInfoBox = document.querySelector('#confirm-rcv-carrier-info');
        if (carrierInfoBox) {
            carrierInfoBox.textContent = 'Loading dispatch records...';
            try {
                const res = await window.api.get(`technician/tickets/detail?id=${currentDossierTicketId}`);
                const latest = res.latest_handover || (Array.isArray(res.handovers) && res.handovers.length > 0 ? res.handovers[res.handovers.length - 1] : null);
                if (res.status === 'success' && latest) {
                    carrierInfoBox.innerHTML = `
                        <strong>Dispatched from Department:</strong> ${escapeHtml(latest.handed_over_by_name || 'Officer')}<br>
                        <strong>Destination Workshop:</strong> ${escapeHtml(latest.expected_recipient_name || 'GMR Office ICT Branch')}<br>
                        <strong>Carrier / Staff:</strong> ${escapeHtml(latest.carrier_name || 'Courier')} ${latest.carrier_contact ? `(${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(latest.carrier_contact)})` : ''}<br>
                        <strong>Dispatched At:</strong> ${formatDate(latest.dispatched_at || latest.handover_at)}<br>
                        <strong>Package Contents &amp; Notes:</strong> ${escapeHtml(latest.notes || 'Hardware in box')}
                    `;
                } else {
                    carrierInfoBox.textContent = 'Hardware dispatched for Central Workshop bench repair.';
                }
            } catch (_) {
                carrierInfoBox.textContent = 'Confirm physical equipment arrival at Central Workshop.';
            }
        }
    }

    if (dossierConfirmRcvBtn) dossierConfirmRcvBtn.addEventListener('click', openConfirmReceivedModal);
    if (closeConfirmRcvBtn) closeConfirmRcvBtn.addEventListener('click', () => confirmReceivedDialog.close());

    if (confirmReceivedForm) {
        confirmReceivedForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#confirm-rcv-modal-msg');
            if (msgEl) msgEl.style.display = 'none';
            const submitBtn = document.querySelector('#submit-confirm-rcv-btn');
            try {
                submitBtn.disabled = true;
                const notes = document.querySelector('#confirm-rcv-notes').value.trim();
                const res = await window.api.post('technician/tickets/confirm-device-received', {
                    ticket_id: currentDossierTicketId,
                    received_by_name: document.querySelector('#confirm-rcv-name').value.trim(),
                    received_by_employee_no: document.querySelector('#confirm-rcv-emp').value.trim(),
                    receipt_notes: notes,
                    condition_notes: notes,
                });
                if (res.status === 'success') {
                    confirmReceivedDialog.close();
                    showGlobalMessage('Equipment receipt confirmed. Asset marked under repair.');
                    openTicketDossier(currentDossierTicketId);
                    loadTickets();
                    loadOverview();
                }
            } catch (err) {
                if (msgEl) {
                    msgEl.textContent = err.message;
                    msgEl.style.display = 'block';
                } else {
                    window.toast(err.message, 'danger');
                }
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

    // Modal: Mark Repaired & Ready for Collection
    const readyToCollectDialog = document.querySelector('#ready-to-collect-dialog');
    const readyToCollectForm = document.querySelector('#ready-to-collect-form');
    const closeReadyCollectBtn = document.querySelector('#close-ready-collect-btn');
    const dossierReadyCollectBtn = document.querySelector('#dossier-ready-collect-btn');

    function openReadyToCollectModal() {
        if (!readyToCollectDialog || !currentDossierTicketId) return;
        document.querySelector('#ready-collect-ticket-id').value = currentDossierTicketId;
        readyToCollectForm.reset();
        document.querySelector('#ready-collect-condition').value = 'working';
        document.querySelector('#ready-collect-method').value = 'Physical bench diagnostic & burn-in test';
        const msgEl = document.querySelector('#ready-collect-modal-msg');
        if (msgEl) msgEl.style.display = 'none';
        readyToCollectDialog.showModal();
    }

    if (dossierReadyCollectBtn) dossierReadyCollectBtn.addEventListener('click', openReadyToCollectModal);
    if (closeReadyCollectBtn) closeReadyCollectBtn.addEventListener('click', () => readyToCollectDialog.close());

    if (readyToCollectForm) {
        readyToCollectForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#ready-collect-modal-msg');
            if (msgEl) msgEl.style.display = 'none';
            const submitBtn = document.querySelector('#submit-ready-collect-btn');
            try {
                submitBtn.disabled = true;
                const res = await window.api.post('technician/tickets/mark-ready-to-collect', {
                    ticket_id: currentDossierTicketId,
                    resolution_summary: document.querySelector('#ready-collect-summary').value.trim(),
                    verified_condition: document.querySelector('#ready-collect-condition').value,
                    verification_method: document.querySelector('#ready-collect-method').value.trim(),
                    observations: document.querySelector('#ready-collect-observations').value.trim(),
                });
                if (res.status === 'success') {
                    readyToCollectDialog.close();
                    showGlobalMessage('Ticket marked ready for collection. AO/BO notified.');
                    openTicketDossier(currentDossierTicketId);
                    loadTickets();
                    loadOverview();
                }
            } catch (err) {
                if (msgEl) {
                    msgEl.textContent = err.message;
                    msgEl.style.display = 'block';
                } else {
                    window.toast(err.message, 'danger');
                }
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: RECORD HANDOVER
    // =========================================================================
    const handoverDialog = document.querySelector('#handover-dialog');
    const handoverForm = document.querySelector('#handover-form');
    const cancelHandoverBtn = document.querySelector('#cancel-handover-btn');

    function openHandoverModal() {
        if (!handoverDialog || !currentDossierTicketId) return;
        document.querySelector('#handover-ticket-id').value = currentDossierTicketId;
        document.querySelector('#handover-form').reset();
        document.querySelector('#handover-modal-message').textContent = '';
        handoverDialog.showModal();
    }

    const dossierHandoverBtn = document.querySelector('#dossier-handover-btn');
    const dossierAddHandoverBtn = document.querySelector('#dossier-add-handover-btn');
    const dossierHandoverDialogBtn = document.querySelector('#dossier-handover-dialog-btn');
    if (dossierHandoverBtn) dossierHandoverBtn.addEventListener('click', openHandoverModal);
    if (dossierAddHandoverBtn) dossierAddHandoverBtn.addEventListener('click', openHandoverModal);
    if (dossierHandoverDialogBtn) dossierHandoverDialogBtn.addEventListener('click', openHandoverModal);
    if (cancelHandoverBtn) cancelHandoverBtn.addEventListener('click', () => handoverDialog.close());

    if (handoverForm) {
        handoverForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#handover-modal-message');
            msgEl.textContent = '';

            const payload = {
                ticket_id: document.querySelector('#handover-ticket-id').value,
                handover_type: document.querySelector('#handover-type').value,
                handed_over_by_name: document.querySelector('#handover-by-name').value.trim(),
                handed_over_by_employee_no: document.querySelector('#handover-by-emp').value.trim(),
                received_by_name: document.querySelector('#handover-rec-name').value.trim(),
                received_by_employee_no: document.querySelector('#handover-rec-emp').value.trim(),
                device_condition: document.querySelector('#handover-condition').value.trim(),
                notes: document.querySelector('#handover-notes').value.trim(),
                recipient_acknowledged: document.querySelector('#handover-recipient-ack').checked,
            };

            try {
                const subBtn = document.querySelector('#submit-handover-btn');
                subBtn.disabled = true;
                const res = await window.api.post('technician/tickets/handover', payload);
                if (res.status === 'success') {
                    handoverDialog.close();
                    showGlobalMessage('Equipment handover recorded.');
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                }
            } catch (err) {
                msgEl.textContent = err.message;
            } finally {
                document.querySelector('#submit-handover-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: LOG REPAIR DEPENDENCY
    // =========================================================================
    const depDialog = document.querySelector('#dependency-dialog');
    const depForm = document.querySelector('#dependency-form');
    const cancelDepBtn = document.querySelector('#cancel-dependency-btn');

    function openDependencyModal() {
        if (!depDialog || !currentDossierTicketId) return;
        document.querySelector('#dependency-ticket-id').value = currentDossierTicketId;
        document.querySelector('#dependency-id').value = '';
        document.querySelector('#dependency-form').reset();
        document.querySelector('#dependency-modal-message').textContent = '';
        depDialog.showModal();
    }

    const dossierDepBtn = document.querySelector('#dossier-dependency-btn');
    const dossierAddDepBtn = document.querySelector('#dossier-add-dep-btn');
    if (dossierDepBtn) dossierDepBtn.addEventListener('click', openDependencyModal);
    if (dossierAddDepBtn) dossierAddDepBtn.addEventListener('click', openDependencyModal);
    if (cancelDepBtn) cancelDepBtn.addEventListener('click', () => depDialog.close());

    if (depForm) {
        depForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#dependency-modal-message');
            msgEl.textContent = '';

            const payload = {
                ticket_id: document.querySelector('#dependency-ticket-id').value,
                dependency_id: document.querySelector('#dependency-id').value || null,
                dependency_type: document.querySelector('#dependency-type').value,
                description: document.querySelector('#dependency-description').value.trim(),
                vendor_name: document.querySelector('#dependency-vendor').value.trim(),
                reference_number: document.querySelector('#dependency-ref').value.trim(),
                dependency_status: document.querySelector('#dependency-status').value,
            };

            try {
                const subBtn = document.querySelector('#submit-dependency-btn');
                subBtn.disabled = true;
                const res = await window.api.post('technician/tickets/dependency', payload);
                if (res.status === 'success') {
                    depDialog.close();
                    showGlobalMessage('Repair dependency saved.');
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                }
            } catch (err) {
                msgEl.textContent = err.message;
            } finally {
                document.querySelector('#submit-dependency-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: REQUEST REASSIGNMENT
    // =========================================================================
    const reassignDialog = document.querySelector('#reassign-dialog');
    const reassignForm = document.querySelector('#technician-reassign-form');
    const cancelReassignBtn = document.querySelector('#cancel-tech-reassign-btn');

    async function openReassignmentModal() {
        if (!reassignDialog || !currentDossierTicketId) return;
        document.querySelector('#technician-reassign-ticket-id').value = currentDossierTicketId;
        document.querySelector('#technician-reassign-form').reset();
        document.querySelector('#technician-reassign-message').textContent = '';

        // Load peer technicians
        try {
            const pRes = await window.api.get('technician/peers');
            const propSelect = document.querySelector('#technician-reassign-proposed');
            if (propSelect && pRes.status === 'success' && pRes.peers) {
                propSelect.innerHTML = '<option value="">-- Let Administration Choose --</option>' +
                    pRes.peers.map(p => `<option value="${p.technician_id}">${escapeHtml(p.full_name)} (${escapeHtml(p.unit_name)})</option>`).join('');
            }
        } catch (e) {
            console.error('Failed to load peers:', e);
        }

        reassignDialog.showModal();
    }

    const dossierReassignBtn = document.querySelector('#dossier-reassign-btn');
    if (dossierReassignBtn) dossierReassignBtn.addEventListener('click', openReassignmentModal);
    if (cancelReassignBtn) cancelReassignBtn.addEventListener('click', () => reassignDialog.close());

    if (reassignForm) {
        reassignForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#technician-reassign-message');
            msgEl.textContent = '';

            const payload = {
                ticket_id: document.querySelector('#technician-reassign-ticket-id').value,
                reason: document.querySelector('#technician-reassign-reason').value.trim(),
                proposed_technician_id: document.querySelector('#technician-reassign-proposed').value || null,
            };

            try {
                const subBtn = document.querySelector('#submit-tech-reassign-btn');
                subBtn.disabled = true;
                const res = await window.api.post('technician/tickets/reassign', payload);
                if (res.status === 'success') {
                    reassignDialog.close();
                    showGlobalMessage('Reassignment request submitted for administrative review.');
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                    loadOverview();
                    loadTickets();
                }
            } catch (err) {
                msgEl.textContent = err.message;
            } finally {
                document.querySelector('#submit-tech-reassign-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: COMPLETE REPAIR & RECORD RESOLUTION
    // =========================================================================
    const resolveDialog = document.querySelector('#resolve-ticket-dialog');
    const resolveForm = document.querySelector('#resolve-ticket-form');
    const cancelResolveBtn = document.querySelector('#cancel-resolve-btn');

    function openResolveModal() {
        if (!resolveDialog || !currentDossierTicketId) return;
        document.querySelector('#resolve-ticket-id').value = currentDossierTicketId;
        document.querySelector('#resolve-ticket-form').reset();
        document.querySelector('#resolve-modal-message').textContent = '';
        resolveDialog.showModal();
    }

    const dossierResolveBtn = document.querySelector('#dossier-resolve-btn');
    if (dossierResolveBtn) dossierResolveBtn.addEventListener('click', openResolveModal);
    if (cancelResolveBtn) cancelResolveBtn.addEventListener('click', () => resolveDialog.close());

    if (resolveForm) {
        resolveForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#resolve-modal-message');
            msgEl.textContent = '';

            const payload = {
                ticket_id: document.querySelector('#resolve-ticket-id').value,
                resolution_summary: document.querySelector('#resolve-summary').value.trim(),
                repair_outcome: document.querySelector('#resolve-outcome').value,
                verified_condition: document.querySelector('#resolve-condition').value,
                verification_method: document.querySelector('#resolve-method').value.trim(),
                observations: document.querySelector('#resolve-observations').value.trim(),
            };

            try {
                const subBtn = document.querySelector('#submit-resolve-btn');
                subBtn.disabled = true;
                const res = await window.api.post('technician/tickets/resolve', payload);
                if (res.status === 'success') {
                    resolveDialog.close();
                    showGlobalMessage('Ticket marked as fixed. Submitted for Department Officer verification.');
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                    loadOverview();
                    loadTickets();
                }
            } catch (err) {
                msgEl.textContent = err.message;
            } finally {
                document.querySelector('#submit-resolve-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: REMOTE ASSISTANCE SESSIONS (AnyDesk / TeamViewer / RDP)
    // =========================================================================
    const remoteSessionDialog = document.querySelector('#remote-session-dialog');
    const remoteSessionForm = document.querySelector('#remote-session-form');
    const closeRemoteSessionBtn = document.querySelector('#close-remote-session-btn');
    const dossierRemoteBtn = document.querySelector('#dossier-remote-btn');
    const dossierNewRemoteBtn = document.querySelector('#dossier-new-remote-session-btn');

    const endRemoteDialog = document.querySelector('#end-remote-dialog');
    const endRemoteForm = document.querySelector('#end-remote-form');
    const closeEndRemoteBtn = document.querySelector('#close-end-remote-btn');
    const dossierEndRemoteBtn = document.querySelector('#dossier-end-remote-btn');

    function openRemoteSessionModal() {
        if (!remoteSessionDialog || !currentDossierTicketId) return;
        document.querySelector('#remote-session-ticket-id').value = currentDossierTicketId;
        if (remoteSessionForm) remoteSessionForm.reset();
        const msgEl = document.querySelector('#remote-session-modal-msg');
        if (msgEl) msgEl.style.display = 'none';
        remoteSessionDialog.showModal();
    }

    if (dossierRemoteBtn) dossierRemoteBtn.addEventListener('click', openRemoteSessionModal);
    if (dossierNewRemoteBtn) dossierNewRemoteBtn.addEventListener('click', openRemoteSessionModal);
    if (closeRemoteSessionBtn) closeRemoteSessionBtn.addEventListener('click', () => remoteSessionDialog.close());

    if (remoteSessionForm) {
        remoteSessionForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#remote-session-modal-msg');
            if (msgEl) msgEl.style.display = 'none';
            const subBtn = document.querySelector('#submit-remote-session-btn');

            try {
                subBtn.disabled = true;
                const toolName = document.querySelector('#remote-tool-name').value;
                const sessionCode = document.querySelector('#remote-session-code').value.trim();
                const sessionNotes = document.querySelector('#remote-session-notes').value.trim();

                const res = await window.api.post('technician/tickets/remote-session/start', {
                    ticket_id: currentDossierTicketId,
                    tool_name: toolName,
                    session_code: sessionCode,
                    session_notes: sessionNotes,
                });

                if (res.status === 'success') {
                    remoteSessionDialog.close();
                    showGlobalMessage(`Remote session via ${toolName} commenced.`);
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                    loadTickets();
                    loadOverview();
                }
            } catch (err) {
                if (msgEl) {
                    msgEl.textContent = err.message;
                    msgEl.style.display = 'block';
                } else {
                    window.toast(err.message, 'danger');
                }
            } finally {
                subBtn.disabled = false;
            }
        });
    }

    function openEndRemoteModal(sessionId) {
        if (!endRemoteDialog) return;
        document.querySelector('#end-remote-session-id').value = sessionId || '';
        if (endRemoteForm) endRemoteForm.reset();
        const msgEl = document.querySelector('#end-remote-modal-msg');
        if (msgEl) msgEl.style.display = 'none';
        endRemoteDialog.showModal();
    }

    if (dossierEndRemoteBtn) {
        dossierEndRemoteBtn.addEventListener('click', () => {
            const sid = dossierEndRemoteBtn.getAttribute('data-session-id');
            openEndRemoteModal(sid);
        });
    }
    if (closeEndRemoteBtn) closeEndRemoteBtn.addEventListener('click', () => endRemoteDialog.close());

    if (endRemoteForm) {
        endRemoteForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#end-remote-modal-msg');
            if (msgEl) msgEl.style.display = 'none';
            const subBtn = document.querySelector('#submit-end-remote-btn');

            try {
                subBtn.disabled = true;
                const sessionId = document.querySelector('#end-remote-session-id').value;
                const outcome = document.querySelector('#end-remote-outcome').value;
                const notes = document.querySelector('#end-remote-notes').value.trim();
                const markFixed = document.querySelector('#remote-mark-fixed-check')?.checked;

                const res = await window.api.post('technician/tickets/remote-session/end', {
                    session_id: sessionId,
                    outcome,
                    session_notes: notes,
                });

                if (res.status === 'success') {
                    endRemoteDialog.close();
                    if (markFixed && outcome === 'resolved') {
                        // Open the resolve dialog prefilled with the remote fix notes!
                        openResolveModal();
                        const sumEl = document.querySelector('#resolve-summary');
                        const methEl = document.querySelector('#resolve-method');
                        const condEl = document.querySelector('#resolve-condition');
                        if (sumEl) sumEl.value = `Resolved remotely: ${notes}`;
                        if (methEl) methEl.value = `Remote reconfiguration via ${res.session?.tool_name || 'Remote Assistance'}`;
                        if (condEl) condEl.value = 'working';
                    } else {
                        showGlobalMessage('Remote assistance session recorded and concluded.');
                        if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                        loadTickets();
                        loadOverview();
                    }
                }
            } catch (err) {
                if (msgEl) {
                    msgEl.textContent = err.message;
                    msgEl.style.display = 'block';
                } else {
                    window.toast(err.message, 'danger');
                }
            } finally {
                subBtn.disabled = false;
            }
        });
    }

    function renderDossierRemoteSessions(sessions, ticket) {
        const countEl = document.querySelector('#dossier-remote-sessions-count');
        const container = document.querySelector('#dossier-remote-sessions-list');
        if (!container) return;

        const list = Array.isArray(sessions) ? sessions : [];
        if (countEl) countEl.textContent = list.length;

        if (list.length === 0) {
            container.innerHTML = `
                <div style="text-align: center; color: #7a7371; padding: 18px; background: #faf9f7; border-radius: 6px; border: 1px dashed #dcd7d2; font-size: 13px;">
                    No remote assistance sessions logged for this ticket.
                </div>
            `;
            return;
        }

        container.innerHTML = list.map(s => {
            const isOngoing = s.outcome === 'ongoing';
            const badgeClass = isOngoing ? 'status-in-progress' : (s.outcome === 'resolved' ? 'status-closed' : 'status-assigned');
            const outcomeText = isOngoing ? 'Active Session' : formatTitleCase(s.outcome);
            const durationText = s.duration_minutes ? `Duration: <strong>${s.duration_minutes} min</strong>` : (isOngoing ? '<em>In progress</em>' : '-');

            return `
                <div style="padding: 12px 14px; border-left: 3px solid ${isOngoing ? '#0284c7' : '#982c2b'}; background: #ffffff; border-radius: 0 6px 6px 0; border-top: 1px solid #f0eee9; border-right: 1px solid #f0eee9; border-bottom: 1px solid #f0eee9; margin-bottom: 8px;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 6px; flex-wrap: wrap; gap: 6px;">
                        <div>
                            <strong style="font-size: 14px; color: var(--slr-maroon-dark);">${window.SLR_UI.getIcon('monitor', 14)} ${escapeHtml(s.tool_name)}</strong>
                            ${s.session_code ? `<span style="font-family: monospace; background: #f0f7ff; color: #0369a1; padding: 2px 6px; border-radius: 4px; font-size: 12px; margin-left: 6px;">ID: ${escapeHtml(s.session_code)}</span>` : ''}
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span class="status-badge ${badgeClass}" style="font-size: 10px;">${outcomeText}</span>
                            ${isOngoing ? `<button type="button" class="btn-action-primary btn-action-compact end-specific-remote-btn" data-session-id="${s.session_id}" style="background: #0284c7; padding: 2px 8px; font-size: 11px;">End Session</button>` : ''}
                        </div>
                    </div>
                    <div style="font-size: 12px; color: #524a48; margin-bottom: 4px;">
                        ${durationText} &bull; Started: <strong>${formatDate(s.initiated_at)}</strong> by <strong>${escapeHtml(s.technician_name || 'Technician')}</strong>
                    </div>
                    ${s.session_notes ? `<div style="font-size: 12px; color: #333; background: #fdfcfb; padding: 6px 8px; border-radius: 4px; border: 1px solid #f5f2ed;">${escapeHtml(s.session_notes)}</div>` : ''}
                </div>
            `;
        }).join('');

        container.querySelectorAll('.end-specific-remote-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const sid = btn.getAttribute('data-session-id');
                openEndRemoteModal(sid);
            });
        });
    }

    // =========================================================================
    // MODAL: RECORD EQUIPMENT INSPECTION
    // =========================================================================
    const inspectionDialog = document.querySelector('#inspection-dialog');
    const inspectionForm = document.querySelector('#inspection-form');
    const cancelInspectionBtn = document.querySelector('#cancel-inspection-btn');
    const dossierAddInspectionBtn = document.querySelector('#dossier-add-inspection-btn');

    function openInspectionModal() {
        if (!inspectionDialog || !currentDossierTicketId) return;
        document.querySelector('#inspection-ticket-id').value = currentDossierTicketId;
        inspectionForm.reset();
        document.querySelector('#inspection-modal-message').textContent = '';

        // Default time to now in local format YYYY-MM-DDTHH:MM
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const localNow = `${year}-${month}-${day}T${hours}:${minutes}`;
        document.querySelector('#inspection-time').value = localNow;

        // Pre-fill location from ticket if available
        const locEl = document.querySelector('#dossier-asset-location');
        if (locEl && locEl.textContent && locEl.textContent !== '-') {
            document.querySelector('#inspection-location').value = locEl.textContent.trim();
        }

        inspectionDialog.showModal();
    }

    if (dossierAddInspectionBtn) dossierAddInspectionBtn.addEventListener('click', openInspectionModal);
    if (cancelInspectionBtn) cancelInspectionBtn.addEventListener('click', () => inspectionDialog.close());

    if (inspectionForm) {
        inspectionForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#inspection-modal-message');
            msgEl.textContent = '';

            const findings = document.querySelector('#inspection-findings').value.trim();
            if (!findings) {
                msgEl.textContent = 'Technical findings are required.';
                return;
            }

            const rawTime = document.querySelector('#inspection-time').value;
            const formattedTime = rawTime ? rawTime.replace('T', ' ') + ':00' : '';

            const payload = {
                ticket_id: document.querySelector('#inspection-ticket-id').value,
                inspection_type: document.querySelector('#inspection-type').value,
                observed_condition: document.querySelector('#inspection-observed-condition').value,
                location_name: document.querySelector('#inspection-location').value.trim(),
                inspected_at: formattedTime,
                findings: findings,
                comments: document.querySelector('#inspection-comments').value.trim(),
            };

            try {
                const saveBtn = document.querySelector('#save-inspection-btn');
                saveBtn.disabled = true;
                const res = await window.api.post('technician/tickets/inspections/create', payload);
                if (res.status === 'success') {
                    inspectionDialog.close();
                    showGlobalMessage('Inspection recorded successfully.');
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                }
            } catch (err) {
                msgEl.textContent = err.message || 'Unable to record inspection.';
            } finally {
                document.querySelector('#save-inspection-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: ADD INSPECTION COMMENT / NOTE
    // =========================================================================
    const inspectionCommentDialog = document.querySelector('#inspection-comment-dialog');
    const inspectionCommentForm = document.querySelector('#inspection-comment-form');
    const cancelInspectionCommentBtn = document.querySelector('#cancel-inspection-comment-btn');

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-add-inspection-note');
        if (!btn) return;
        const inspId = btn.getAttribute('data-inspection-id');
        const tktId = btn.getAttribute('data-ticket-id');
        const inspType = btn.getAttribute('data-type') || 'Inspection';

        if (!inspectionCommentDialog || !inspId || !tktId) return;

        document.querySelector('#comment-inspection-id').value = inspId;
        document.querySelector('#comment-inspection-ticket-id').value = tktId;
        document.querySelector('#inspection-comment-subtitle').textContent = `Append follow-up comment to ${inspType} (#${inspId})`;
        document.querySelector('#inspection-comment-text').value = '';
        document.querySelector('#inspection-comment-modal-message').textContent = '';
        inspectionCommentDialog.showModal();
    });

    if (cancelInspectionCommentBtn) cancelInspectionCommentBtn.addEventListener('click', () => inspectionCommentDialog.close());

    if (inspectionCommentForm) {
        inspectionCommentForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#inspection-comment-modal-message');
            msgEl.textContent = '';

            const comment = document.querySelector('#inspection-comment-text').value.trim();
            if (!comment) {
                msgEl.textContent = 'Comment text is required.';
                return;
            }

            const payload = {
                inspection_id: document.querySelector('#comment-inspection-id').value,
                ticket_id: document.querySelector('#comment-inspection-ticket-id').value,
                comment: comment,
            };

            try {
                const saveBtn = document.querySelector('#save-inspection-comment-btn');
                saveBtn.disabled = true;
                const res = await window.api.post('technician/tickets/inspections/comment', payload);
                if (res.status === 'success') {
                    inspectionCommentDialog.close();
                    showGlobalMessage('Inspection comment added.');
                    if (currentDossierTicketId) openTicketDossier(currentDossierTicketId);
                }
            } catch (err) {
                msgEl.textContent = err.message || 'Unable to add comment.';
            } finally {
                document.querySelector('#save-inspection-comment-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // VIEW 3: SCHEDULED MAINTENANCE VIEW & CONSOLE
    // =========================================================================
    document.querySelectorAll('#technician-maintenance-tabs .btn-filter-tab, #technician-maintenance-tabs .tech-subnav-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            currentMaintTab = tab.getAttribute('data-tab');
            document.querySelectorAll('#technician-maintenance-tabs .btn-filter-tab, #technician-maintenance-tabs .tech-subnav-tab').forEach(t => t.classList.toggle('active', t === tab));
            loadMaintenance();
        });
    });

    const maintSearchInput = document.querySelector('#technician-maint-search');
    if (maintSearchInput) {
        let debounce = null;
        maintSearchInput.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(loadMaintenance, 300);
        });
    }

    const refreshMaintBtn = document.querySelector('#refresh-maintenance-btn');
    if (refreshMaintBtn) refreshMaintBtn.addEventListener('click', loadMaintenance);

    let currentTechnicianVisits = [];
    let technicianVisitsPage = 1;
    const technicianVisitsPerPage = 10;

    function renderTechnicianMaintenancePage() {
        const tbody = document.querySelector('#technician-maintenance-tbody');
        const paginationEl = document.querySelector('#technician-maintenance-pagination');
        if (!tbody) return;

        if (!currentTechnicianVisits || currentTechnicianVisits.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 32px;">No maintenance visits scheduled.</td></tr>';
            if (paginationEl) paginationEl.innerHTML = '';
            return;
        }

        const totalVisits = currentTechnicianVisits.length;
        const totalPages = Math.ceil(totalVisits / technicianVisitsPerPage);
        if (technicianVisitsPage > totalPages) technicianVisitsPage = totalPages;
        if (technicianVisitsPage < 1) technicianVisitsPage = 1;

        const startIndex = (technicianVisitsPage - 1) * technicianVisitsPerPage;
        const pageVisits = currentTechnicianVisits.slice(startIndex, startIndex + technicianVisitsPerPage);

        tbody.innerHTML = pageVisits.map(v => {
            const statusPill = formatStatusBadge(v.status);

            let actionsHtml = '';
            if (v.status === 'scheduled') {
                actionsHtml = `
                    <button type="button" class="btn-table-start start-visit-btn" data-id="${v.visit_id}" style="margin-right: 4px;">Start</button>
                    <button type="button" class="btn-table-outline open-console-btn" data-id="${v.visit_id}">Console</button>
                `;
            } else {
                actionsHtml = `
                    <button type="button" class="btn-table-outline open-console-btn" data-id="${v.visit_id}">Execution Console</button>
                `;
            }

            return `
                <tr>
                    <td>
                        <div><strong>${formatDate(v.visit_date)}</strong></div>
                        <span style="font-size: 11px; color: #7a7371;">Visit #${v.visit_id}</span>
                    </td>
                    <td>
                        <div><strong>${escapeHtml(v.location_unit_name)}</strong></div>
                        <span style="font-size: 11px; color: #7a7371;">${escapeHtml(v.location_unit_type || 'Operating Unit')}</span>
                    </td>
                    <td style="font-size: 13px; max-width: 200px;">${escapeHtml(v.attendees_list || '-')}</td>
                    <td style="font-size: 14px; font-weight: 600;">${v.service_jobs_count || 0}</td>
                    <td>${statusPill}</td>
                    <td class="col-actions">${actionsHtml}</td>
                </tr>
            `;
        }).join('');

        tbody.querySelectorAll('.start-visit-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const vId = btn.getAttribute('data-id');
                try {
                    btn.disabled = true;
                    await window.api.post('technician/maintenance/start', { visit_id: vId });
                    showGlobalMessage('Maintenance visit started.');
                    loadMaintenance();
                    loadOverview();
                    openMaintenanceConsole(vId);
                } catch (err) {
                    window.toast(err.message, 'danger');
                } finally {
                    btn.disabled = false;
                }
            });
        });

        tbody.querySelectorAll('.open-console-btn').forEach(btn => {
            btn.addEventListener('click', () => openMaintenanceConsole(btn.getAttribute('data-id')));
        });

        // Render pagination controls
        if (paginationEl) {
            if (totalPages <= 1) {
                paginationEl.innerHTML = '';
            } else {
                paginationEl.innerHTML = `
                    <div style="display: flex; gap: 8px; align-items: center; font-size: 12px;">
                        <span>Page ${technicianVisitsPage} of ${totalPages} (${totalVisits} visits)</span>
                        <button type="button" class="btn-table-outline" id="tech-maint-prev" ${technicianVisitsPage === 1 ? 'disabled' : ''}>Previous</button>
                        <button type="button" class="btn-table-outline" id="tech-maint-next" ${technicianVisitsPage === totalPages ? 'disabled' : ''}>Next</button>
                    </div>
                `;
                const prevBtn = paginationEl.querySelector('#tech-maint-prev');
                const nextBtn = paginationEl.querySelector('#tech-maint-next');
                if (prevBtn) prevBtn.addEventListener('click', () => {
                    technicianVisitsPage--;
                    renderTechnicianMaintenancePage();
                });
                if (nextBtn) nextBtn.addEventListener('click', () => {
                    technicianVisitsPage++;
                    renderTechnicianMaintenancePage();
                });
            }
        }
    }

    async function loadMaintenance() {
        const tbody = document.querySelector('#technician-maintenance-tbody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 32px;">Loading…</td></tr>';

        const search = maintSearchInput ? maintSearchInput.value.trim() : '';

        try {
            const url = `technician/maintenance?status=${encodeURIComponent(currentMaintTab)}&search=${encodeURIComponent(search)}`;
            const res = await window.api.get(url);

            if (res.status === 'success' && res.visits) {
                currentTechnicianVisits = res.visits;
                technicianVisitsPage = 1;
                renderTechnicianMaintenancePage();
            }
        } catch (e) {
            console.error('Failed to load maintenance visits:', e);
            tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #b71c1c; padding: 32px;">Error loading maintenance visits.</td></tr>';
        }
    }

    // =========================================================================
    // MAINTENANCE VISIT EXECUTION CONSOLE
    // =========================================================================
    const maintConsoleDialog = document.querySelector('#maintenance-console-dialog');
    const closeMaintTopBtn = document.querySelector('#close-maint-top-btn');
    const closeMaintBtn = document.querySelector('#close-maint-btn');

    if (closeMaintTopBtn) closeMaintTopBtn.addEventListener('click', () => maintConsoleDialog.close());
    if (closeMaintBtn) closeMaintBtn.addEventListener('click', () => maintConsoleDialog.close());

    async function openMaintenanceConsole(visitId) {
        currentConsoleVisitId = visitId;
        if (!maintConsoleDialog) return;
        maintConsoleDialog.showModal();

        // Reset service job form view
        const composer = document.querySelector('#service-job-composer');
        if (composer) composer.style.display = 'none';

        try {
            const res = await window.api.get(`technician/maintenance/detail?id=${visitId}`);
            if (res.status === 'success') {
                const v = res.visit;
                currentConsoleVisitOrgUnitId = v.location_org_unit_id;
                const jobs = res.service_jobs || [];

                document.querySelector('#maint-console-title').textContent = `Maintenance Visit #${v.visit_id}`;
                document.querySelector('#maint-console-facility').textContent = `Inspection rounds at ${v.location_unit_name}`;
                document.querySelector('#maint-facility-name').textContent = v.location_unit_name;
                document.querySelector('#maint-visit-date').textContent = formatDate(v.visit_date);
                document.querySelector('#maint-scheduled-by').textContent = v.scheduled_by_name || 'Admin';

                const statusEl = document.querySelector('#maint-console-status');
                if (statusEl) {
                    statusEl.className = `status-badge status-${v.status}`;
                    statusEl.textContent = formatStatusBadgeText(v.status);
                    statusEl.style.background = '';
                    statusEl.style.color = '';
                }

                // Attendees chips
                const attendees = res.attendees || [];
                const attChipsEl = document.querySelector('#maint-attendees-chips');
                if (attChipsEl) {
                    attChipsEl.innerHTML = attendees.map(a => `<span class="attendee-chip">${escapeHtml(a.full_name)}</span>`).join('');
                }

                // Start / Complete buttons
                const startBtn = document.querySelector('#maint-start-btn');
                const compBtn = document.querySelector('#maint-complete-btn');
                const logJobBtn = document.querySelector('#maint-open-log-job-btn');
                if (logJobBtn) {
                    logJobBtn.style.display = (v.status === 'in_progress') ? 'inline-block' : 'none';
                }

                if (startBtn) {
                    startBtn.style.display = v.status === 'scheduled' ? 'inline-block' : 'none';
                    startBtn.onclick = async () => {
                        try {
                            startBtn.disabled = true;
                            await window.api.post('technician/maintenance/start', { visit_id: visitId });
                            openMaintenanceConsole(visitId);
                            loadMaintenance();
                            loadOverview();
                        } catch (err) {
                            window.toast(err.message, 'danger');
                        } finally {
                            startBtn.disabled = false;
                        }
                    };
                }

                if (compBtn) {
                    compBtn.style.display = v.status === 'in_progress' ? 'inline-block' : 'none';
                    compBtn.onclick = async () => {
                        const confirmed = await window.confirmDialog({
                            title: 'Complete Maintenance Visit',
                            message: 'Are you sure you want to conclude and complete this maintenance visit?',
                            confirmText: 'Complete Visit',
                            danger: false
                        });
                        if (!confirmed) return;
                        try {
                            compBtn.disabled = true;
                            await window.api.post('technician/maintenance/complete', { visit_id: visitId });
                            showGlobalMessage('Maintenance visit completed successfully.');
                            openMaintenanceConsole(visitId);
                            loadMaintenance();
                            loadOverview();
                        } catch (err) {
                            window.toast(err.message, 'danger');
                        } finally {
                            compBtn.disabled = false;
                        }
                    };
                }

                // Render service jobs
                document.querySelector('#maint-jobs-count').textContent = jobs.length;
                const jobsTbody = document.querySelector('#maint-jobs-tbody');
                if (jobsTbody) {
                    if (jobs.length === 0) {
                        jobsTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 20px;">No service jobs logged yet for this visit.</td></tr>';
                    } else {
                        jobsTbody.innerHTML = jobs.map(j => {
                            let fUpHtml = '';
                            if (j.follow_up_ticket_number) {
                                fUpHtml = `<span style="font-size: 11px; color: #2e7d32; display: block; margin-top: 2px;">Linked Ticket: <strong>${escapeHtml(j.follow_up_ticket_number)}</strong></span>`;
                            } else if (j.current_condition === 'faulty' || j.current_condition === 'unrepairable' || j.current_condition === 'beyond_repair') {
                                fUpHtml = `<button type="button" class="btn-action-outline btn-action-compact open-follow-up-btn" data-job-id="${j.job_id}" style="color: var(--slr-maroon); border-color: var(--slr-maroon); margin-top: 4px;">Log Ticket</button>`;
                            }

                            return `
                                <tr>
                                    <td><strong>${escapeHtml(j.job_number)}</strong></td>
                                    <td>
                                        <div style="font-family: monospace;">${escapeHtml(j.serial_number)}</div>
                                        <span style="font-size: 11px; color: #7a7371;">${escapeHtml(j.asset_type_name)}</span>
                                    </td>
                                    <td style="font-size: 12px; max-width: 180px;">${escapeHtml(j.service_types_list || 'General Service')}</td>
                                    <td>${formatConditionChip(j.current_condition)}</td>
                                    <td style="font-size: 12px; max-width: 220px;">${escapeHtml(j.comments || '-')}</td>
                                    <td class="col-actions">${fUpHtml}</td>
                                </tr>
                            `;
                        }).join('');

                        jobsTbody.querySelectorAll('.open-follow-up-btn').forEach(b => {
                            b.addEventListener('click', () => openFollowUpTicketModal(b.getAttribute('data-job-id')));
                        });
                    }
                }
            }
        } catch (e) {
            console.error('Failed to load visit console:', e);
            window.toast('Failed to load visit details: ' + e.message, 'danger');
        }
    }

    // Toggle service job composer
    const openLogJobBtn = document.querySelector('#maint-open-log-job-btn');
    const cancelServiceJobBtn = document.querySelector('#cancel-service-job-btn');
    const cancelServiceJobBtnBottom = document.querySelector('#cancel-service-job-btn-bottom');
    const serviceJobComposer = document.querySelector('#service-job-composer');

    function closeServiceJobComposer() {
        if (serviceJobComposer) {
            serviceJobComposer.style.display = 'none';
        }
        const serialInput = document.querySelector('#job-asset-serial');
        if (serialInput) serialInput.value = '';
        const feedback = document.querySelector('#job-asset-feedback');
        if (feedback) feedback.textContent = '';
        const assetIdInput = document.querySelector('#job-asset-id');
        if (assetIdInput) assetIdInput.value = '';
    }

    if (openLogJobBtn) {
        openLogJobBtn.addEventListener('click', async () => {
            if (!serviceJobComposer) return;

            const isAlreadyOpen = serviceJobComposer.style.display !== 'none';
            if (isAlreadyOpen) {
                serviceJobComposer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                const serialInput = document.querySelector('#job-asset-serial');
                if (serialInput) serialInput.focus();
                return;
            }

            serviceJobComposer.style.display = 'block';
            serviceJobComposer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

            const form = document.querySelector('#service-job-form');
            if (form) form.reset();
            const feedback = document.querySelector('#job-asset-feedback');
            if (feedback) {
                feedback.textContent = 'Enter hardware serial number or use camera scanner.';
                feedback.style.color = '#7a7371';
            }
            const assetIdInput = document.querySelector('#job-asset-id');
            if (assetIdInput) assetIdInput.value = '';

            // Load service types checklist
            if (allServiceTypes.length === 0) {
                try {
                    const stRes = await window.api.get('technician/service-types');
                    if (stRes.status === 'success' && stRes.service_types) {
                        allServiceTypes = stRes.service_types;
                    }
                } catch (e) {
                    console.error('Failed to load service types:', e);
                }
            }

            const checklistEl = document.querySelector('#job-service-types-checklist');
            if (checklistEl) {
                checklistEl.innerHTML = allServiceTypes.map(st => `
                    <label class="dialog-checkbox-item">
                        <input type="checkbox" name="service_types" value="${st.service_type_id}">
                        <span>${escapeHtml(st.service_name)}</span>
                    </label>
                `).join('');
            }

            setTimeout(() => {
                const serialInput = document.querySelector('#job-asset-serial');
                if (serialInput) serialInput.focus();
            }, 100);
        });
    }

    if (cancelServiceJobBtn) {
        cancelServiceJobBtn.addEventListener('click', closeServiceJobComposer);
    }
    if (cancelServiceJobBtnBottom) {
        cancelServiceJobBtnBottom.addEventListener('click', closeServiceJobComposer);
    }

    // Asset serial lookup in service job composer
    const jobSerialInput = document.querySelector('#job-asset-serial');
    if (jobSerialInput) {
        jobSerialInput.addEventListener('change', async () => {
            const serial = jobSerialInput.value.trim();
            const feedback = document.querySelector('#job-asset-feedback');
            const assetIdInput = document.querySelector('#job-asset-id');
            if (!serial) {
                if (feedback) feedback.textContent = '';
                if (assetIdInput) assetIdInput.value = '';
                return;
            }

            if (feedback) {
                feedback.textContent = 'Verifying serial number…';
                feedback.style.color = '#7a7371';
            }

            try {
                const res = await window.api.get(`technician/assets?search=${encodeURIComponent(serial)}`);
                if (res.status === 'success' && res.assets && res.assets.length > 0) {
                    const match = res.assets.find(a => a.serial_number.toLowerCase() === serial.toLowerCase()) || res.assets[0];
                    assetIdInput.value = match.asset_id;
                    if (feedback) {
                        feedback.textContent = `✓ Verified: ${match.type_name || 'Hardware'} (${match.serial_number}) at ${match.location_unit_name || 'Depot'}`;
                        feedback.style.color = '#2e7d32';
                    }
                } else {
                    assetIdInput.value = '';
                    if (feedback) {
                        feedback.innerHTML = `
                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-top: 6px; padding: 8px 12px; background: #fff8f6; border: 1px solid #f0dede; border-radius: 6px;">
                                <span style="color: #c62828; font-size: 12px;">Asset <strong>"${escapeHtml(serial)}"</strong> is not registered in the system.</span>
                                <button type="button" class="btn-action-primary btn-action-compact" id="job-quick-register-btn" style="background: var(--slr-maroon); font-size: 12px; padding: 4px 10px;">
                                    + Register Device On-Site
                                </button>
                            </div>
                        `;
                        const quickRegBtn = feedback.querySelector('#job-quick-register-btn');
                        if (quickRegBtn) {
                            quickRegBtn.addEventListener('click', () => {
                                openRegisterAssetModal(serial, currentConsoleVisitOrgUnitId, (newAsset) => {
                                    jobSerialInput.value = newAsset.serial_number;
                                    assetIdInput.value = newAsset.asset_id;
                                    feedback.innerHTML = `<span style="color: #2e7d32; font-size: 12px;">✓ Verified &amp; Registered: <strong>${escapeHtml(newAsset.type_name || 'Hardware')}</strong> (${escapeHtml(newAsset.serial_number)}) at ${escapeHtml(newAsset.location_unit_name || 'Operating Facility')}</span>`;
                                    if (newAsset.current_condition) {
                                        const condSel = document.querySelector('#job-verified-condition');
                                        if (condSel) condSel.value = newAsset.current_condition;
                                    }
                                });
                            });
                        }
                    }
                }
            } catch (e) {
                if (feedback) {
                    feedback.textContent = 'Lookup error: ' + e.message;
                    feedback.style.color = '#c62828';
                }
            }
        });
    }

    // Save service job
    const serviceJobForm = document.querySelector('#service-job-form');
    if (serviceJobForm) {
        serviceJobForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const assetId = document.querySelector('#job-asset-id').value;
            if (!assetId) {
                window.toast('Please enter and verify a registered asset serial number first.', 'warning');
                return;
            }

            const checkedTypes = Array.from(document.querySelectorAll('input[name="service_types"]:checked')).map(cb => parseInt(cb.value, 10));
            if (checkedTypes.length === 0) {
                window.toast('Please select at least one service operation performed.', 'warning');
                return;
            }

            const payload = {
                visit_id: currentConsoleVisitId,
                asset_id: parseInt(assetId, 10),
                service_type_ids: checkedTypes,
                verified_condition: document.querySelector('#job-verified-condition').value,
                comments: document.querySelector('#job-comments').value.trim(),
            };

            try {
                const subBtn = document.querySelector('#save-service-job-btn');
                subBtn.disabled = true;
                const res = await window.api.post('technician/maintenance/jobs', payload);
                if (res.status === 'success') {
                    showGlobalMessage('Preventive service job logged.');
                    if (serviceJobComposer) serviceJobComposer.style.display = 'none';
                    if (currentConsoleVisitId) openMaintenanceConsole(currentConsoleVisitId);
                    loadMaintenance();
                }
            } catch (err) {
                window.toast(err.message, 'danger');
            } finally {
                document.querySelector('#save-service-job-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // MODAL: GENERATE FOLLOW-UP TICKET
    // =========================================================================
    const followUpDialog = document.querySelector('#follow-up-ticket-dialog');
    const followUpForm = document.querySelector('#follow-up-ticket-form');
    const cancelFollowUpBtn = document.querySelector('#cancel-follow-up-btn');

    function openFollowUpTicketModal(serviceJobId) {
        if (!followUpDialog) return;
        document.querySelector('#follow-up-job-id').value = serviceJobId;
        document.querySelector('#follow-up-ticket-form').reset();
        document.querySelector('#follow-up-modal-message').textContent = '';
        followUpDialog.showModal();
    }

    if (cancelFollowUpBtn) cancelFollowUpBtn.addEventListener('click', () => followUpDialog.close());

    if (followUpForm) {
        followUpForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#follow-up-modal-message');
            msgEl.textContent = '';

            const payload = {
                service_job_id: document.querySelector('#follow-up-job-id').value,
                affected_worker_name: document.querySelector('#follow-up-worker-name').value.trim(),
                affected_worker_employee_no: document.querySelector('#follow-up-worker-emp').value.trim(),
                contact_number: document.querySelector('#follow-up-contact') ? document.querySelector('#follow-up-contact').value.trim() : '',
                severity: document.querySelector('#follow-up-severity').value,
                problem_details: document.querySelector('#follow-up-details').value.trim(),
            };

            try {
                const subBtn = document.querySelector('#submit-follow-up-btn');
                subBtn.disabled = true;
                const res = await window.api.post('technician/maintenance/jobs/follow-up-ticket', payload);
                if (res.status === 'success') {
                    followUpDialog.close();
                    showGlobalMessage(`Follow-up ticket ${res.ticket_number} created successfully.`);
                    if (currentConsoleVisitId) openMaintenanceConsole(currentConsoleVisitId);
                    loadOverview();
                    loadTickets();
                }
            } catch (err) {
                msgEl.textContent = err.message;
            } finally {
                document.querySelector('#submit-follow-up-btn').disabled = false;
            }
        });
    }

    // =========================================================================
    // VIEW 4: ASSETS & LIVE SCANNER
    // =========================================================================
    const assetSearchInput = document.querySelector('#technician-asset-search');
    const assetConditionFilter = document.querySelector('#technician-asset-condition-filter');
    const refreshAssetsBtn = document.querySelector('#refresh-assets-btn');

    if (assetSearchInput) {
        let debounce = null;
        assetSearchInput.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(loadAssets, 300);
        });
    }

    if (assetConditionFilter) assetConditionFilter.addEventListener('change', loadAssets);
    if (refreshAssetsBtn) refreshAssetsBtn.addEventListener('click', loadAssets);

    async function loadAssets() {
        const tbody = document.querySelector('#technician-assets-tbody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 32px;">Loading…</td></tr>';

        const search = assetSearchInput ? assetSearchInput.value.trim() : '';
        const condition = assetConditionFilter ? assetConditionFilter.value : 'all';

        try {
            const url = `technician/assets?search=${encodeURIComponent(search)}&condition=${encodeURIComponent(condition)}`;
            const res = await window.api.get(url);

            if (res.status === 'success' && res.assets) {
                if (res.assets.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #7a7371; padding: 32px;">No equipment records found matching query.</td></tr>';
                    return;
                }

                tbody.innerHTML = res.assets.map(a => `
                    <tr>
                        <td><strong style="font-family: monospace; color: var(--slr-maroon-dark);">${escapeHtml(a.serial_number)}</strong></td>
                        <td>
                            <div>${escapeHtml(a.type_name || 'Hardware')}</div>
                            <span style="font-size: 11px; color: #7a7371;">${escapeHtml(a.model || a.description || '')}</span>
                        </td>
                        <td style="font-size: 13px;">${escapeHtml(a.location_unit_name || a.current_location_name || a.home_unit_name || '-')}</td>
                        <td>${formatConditionChip(a.current_condition)}</td>
                        <td>${formatLifecycleChip(a.lifecycle_status)}</td>
                        <td class="col-actions">
                            <button type="button" class="btn-table-outline search-tkt-asset-btn" data-serial="${escapeHtml(a.serial_number)}">Find Tickets</button>
                        </td>
                    </tr>
                `).join('');

                tbody.querySelectorAll('.search-tkt-asset-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const serial = btn.getAttribute('data-serial');
                        if (ticketSearchInput) ticketSearchInput.value = serial;
                        currentTicketTab = 'all';
                        switchView('tickets');
                        updateTicketSubnavTabs();
                        loadTickets();
                    });
                });
            }
        } catch (e) {
            console.error('Failed to load assets:', e);
            tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: #b71c1c; padding: 32px;">Error loading assets registry.</td></tr>';
        }
    }

    // Camera QR / Barcode Scanner Modal
    const scannerDialog = document.querySelector('#scanner-dialog');
    const closeScannerBtn = document.querySelector('#close-scanner-btn');
    const openScannerBtn = document.querySelector('#open-camera-scanner-btn');
    const jobScanQrBtn = document.querySelector('#job-scan-qr-btn');
    let scannerTargetCallback = null;

    if (closeScannerBtn) {
        closeScannerBtn.addEventListener('click', () => {
            if (activeScanner) {
                activeScanner.stop();
                activeScanner = null;
            }
            scannerDialog.close();
        });
    }

    function launchScanner(onDetected) {
        if (!scannerDialog) return;
        scannerTargetCallback = onDetected;
        scannerDialog.showModal();

        const videoEl = document.querySelector('#scanner-video');
        const statusEl = document.querySelector('#scanner-status-message');

        activeScanner = new BarcodeScannerWidget();
        activeScanner.start(videoEl, statusEl, (detectedCode) => {
            if (activeScanner) {
                activeScanner.stop();
                activeScanner = null;
            }
            scannerDialog.close();
            if (typeof scannerTargetCallback === 'function') {
                scannerTargetCallback(detectedCode);
            }
        });
    }

    if (openScannerBtn) {
        openScannerBtn.addEventListener('click', () => {
            launchScanner((code) => {
                showGlobalMessage(`Scanned barcode: ${code}`);
                if (assetSearchInput) {
                    assetSearchInput.value = code;
                    loadAssets();
                }
            });
        });
    }

    if (jobScanQrBtn) {
        jobScanQrBtn.addEventListener('click', () => {
            launchScanner((code) => {
                if (jobSerialInput) {
                    jobSerialInput.value = code;
                    jobSerialInput.dispatchEvent(new Event('change'));
                }
            });
        });
    }

    // =========================================================================
    // MODAL: ON-SITE HARDWARE ASSET REGISTRATION
    // =========================================================================
    const techRegAssetDialog = document.querySelector('#technician-register-asset-dialog');
    const techRegAssetForm = document.querySelector('#technician-register-asset-form');
    const closeTechRegTopBtn = document.querySelector('#close-tech-reg-top-btn');
    const cancelTechRegAssetBtn = document.querySelector('#cancel-tech-reg-asset-btn');
    const techRegAssetModalMsg = document.querySelector('#tech-reg-asset-modal-msg');
    const openRegisterAssetBtn = document.querySelector('#open-register-asset-btn');
    const techRegScanBtn = document.querySelector('#tech-reg-scan-btn');

    let cachedAssetTypes = [];
    let cachedOrgUnits = [];
    let techRegAssetCallback = null;

    async function ensureAssetTypesLoaded() {
        if (cachedAssetTypes.length > 0) return cachedAssetTypes;
        try {
            const res = await window.api.get('technician/asset-types');
            if (res.status === 'success' && Array.isArray(res.asset_types)) {
                cachedAssetTypes = res.asset_types;
            }
        } catch (e) {
            console.error('Failed to load asset types:', e);
        }
        return cachedAssetTypes;
    }

    async function ensureOrgUnitsLoaded() {
        if (cachedOrgUnits.length > 0) return cachedOrgUnits;
        try {
            const res = await window.api.get('org-units');
            if (res.status === 'success' && Array.isArray(res.org_units)) {
                cachedOrgUnits = res.org_units;
            }
        } catch (e) {
            console.error('Failed to load org units:', e);
        }
        return cachedOrgUnits;
    }

    async function openRegisterAssetModal(initialSerial = '', defaultFacilityId = null, onRegistered = null) {
        if (!techRegAssetDialog) return;

        if (techRegAssetForm) techRegAssetForm.reset();
        if (techRegAssetModalMsg) {
            techRegAssetModalMsg.style.display = 'none';
            techRegAssetModalMsg.textContent = '';
        }

        const serialInput = document.querySelector('#tech-reg-asset-serial');
        if (serialInput) serialInput.value = initialSerial || '';

        const submitBtn = document.querySelector('#submit-tech-reg-asset-btn');
        if (submitBtn) {
            submitBtn.textContent = onRegistered ? 'Register & Select Asset' : 'Register Hardware Asset';
        }

        // Load asset types and org units in parallel
        const [types, units] = await Promise.all([
            ensureAssetTypesLoaded(),
            ensureOrgUnitsLoaded()
        ]);

        const typeSelect = document.querySelector('#tech-reg-asset-type');
        if (typeSelect) {
            typeSelect.innerHTML = '<option value="">-- Select Asset Category --</option>' +
                types.map(t => `<option value="${t.asset_type_id}">${escapeHtml(t.type_name)}</option>`).join('');
        }

        const facilitySelect = document.querySelector('#tech-reg-asset-facility');
        if (facilitySelect) {
            facilitySelect.innerHTML = '<option value="">-- Select Railway Facility --</option>' +
                units.map(u => `<option value="${u.org_unit_id}">${escapeHtml(u.unit_name)}</option>`).join('');
            if (defaultFacilityId) {
                facilitySelect.value = String(defaultFacilityId);
            }
        }

        techRegAssetCallback = onRegistered;
        techRegAssetDialog.showModal();
    }

    if (closeTechRegTopBtn) {
        closeTechRegTopBtn.addEventListener('click', () => techRegAssetDialog.close());
    }
    if (cancelTechRegAssetBtn) {
        cancelTechRegAssetBtn.addEventListener('click', () => techRegAssetDialog.close());
    }

    if (openRegisterAssetBtn) {
        openRegisterAssetBtn.addEventListener('click', () => {
            openRegisterAssetModal('', null, (newAsset) => {
                showGlobalMessage(`Hardware asset "${newAsset.serial_number}" registered successfully.`);
                loadAssets();
                loadOverview();
            });
        });
    }

    if (techRegScanBtn) {
        techRegScanBtn.addEventListener('click', () => {
            launchScanner((code) => {
                const serialInput = document.querySelector('#tech-reg-asset-serial');
                if (serialInput) serialInput.value = code;
            });
        });
    }

    if (techRegAssetForm) {
        techRegAssetForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (techRegAssetModalMsg) {
                techRegAssetModalMsg.style.display = 'none';
                techRegAssetModalMsg.textContent = '';
            }

            const serial = document.querySelector('#tech-reg-asset-serial').value.trim();
            const typeId = document.querySelector('#tech-reg-asset-type').value;
            const facilityId = document.querySelector('#tech-reg-asset-facility').value;
            const condition = document.querySelector('#tech-reg-asset-condition').value;
            const make = document.querySelector('#tech-reg-asset-make').value.trim();
            const model = document.querySelector('#tech-reg-asset-model').value.trim();
            const desc = document.querySelector('#tech-reg-asset-desc').value.trim();

            if (!serial || !typeId || !facilityId) {
                if (techRegAssetModalMsg) {
                    techRegAssetModalMsg.style.display = 'block';
                    techRegAssetModalMsg.className = 'form-message error-message';
                    techRegAssetModalMsg.textContent = 'Serial number, asset category, and facility are required.';
                }
                return;
            }

            const payload = {
                serial_number: serial,
                asset_type_id: parseInt(typeId, 10),
                home_org_unit_id: parseInt(facilityId, 10),
                current_location_org_unit_id: parseInt(facilityId, 10),
                current_condition: condition,
                lifecycle_status: 'in_service',
                manufacturer: make || null,
                model: model || null,
                description: desc || null
            };

            const submitBtn = document.querySelector('#submit-tech-reg-asset-btn');
            try {
                if (submitBtn) submitBtn.disabled = true;
                const res = await window.api.post('technician/assets', payload);
                if (res.status === 'success') {
                    techRegAssetDialog.close();
                    showGlobalMessage(`Hardware asset "${serial}" registered in master registry.`);
                    loadAssets();
                    loadOverview();

                    if (typeof techRegAssetCallback === 'function') {
                        const typeSelect = document.querySelector('#tech-reg-asset-type');
                        const facilitySelect = document.querySelector('#tech-reg-asset-facility');
                        const assetObj = res.asset || {
                            asset_id: res.asset_id,
                            serial_number: serial,
                            current_condition: condition,
                            type_name: typeSelect ? typeSelect.options[typeSelect.selectedIndex]?.text : 'Hardware',
                            location_unit_name: facilitySelect ? facilitySelect.options[facilitySelect.selectedIndex]?.text : 'Operating Facility'
                        };
                        techRegAssetCallback(assetObj);
                        techRegAssetCallback = null;
                    }
                }
            } catch (err) {
                if (techRegAssetModalMsg) {
                    techRegAssetModalMsg.style.display = 'block';
                    techRegAssetModalMsg.className = 'form-message error-message';
                    techRegAssetModalMsg.textContent = err.message;
                }
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }

    // =========================================================================
    // VIEW 5: REASSIGNMENT REQUESTS
    // =========================================================================
    let currentReassignments = [];
    let currentReassignTab = 'all';

    function filterAndRenderReassignments() {
        const tbody = document.querySelector('#technician-reassignments-tbody');
        if (!tbody) return;

        const searchInput = document.querySelector('#technician-reassign-search');
        const q = searchInput ? searchInput.value.trim().toLowerCase() : '';

        let filtered = currentReassignments || [];

        if (currentReassignTab !== 'all') {
            filtered = filtered.filter(r => (r.request_status || 'pending').toLowerCase() === currentReassignTab);
        }

        if (q) {
            filtered = filtered.filter(r => {
                const tNum = (r.ticket_number || '').toLowerCase();
                const serial = (r.serial_number || '').toLowerCase();
                const reason = (r.reason || '').toLowerCase();
                const proposed = (r.proposed_technician_name || '').toLowerCase();
                return tNum.includes(q) || serial.includes(q) || reason.includes(q) || proposed.includes(q);
            });
        }

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #7a7371; padding: 32px;">No matching reassignment requests found.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(r => {
            const statusBadge = formatStatusBadge(r.request_status || 'pending');

            return `
                <tr>
                    <td>
                        <div><strong style="color: var(--slr-maroon-dark);">${escapeHtml(r.ticket_number)}</strong></div>
                        <span style="font-size: 11px; color: #7a7371;">Request #${r.request_id}</span>
                    </td>
                    <td style="font-family: monospace; font-size: 13px;">${escapeHtml(r.serial_number || '-')}</td>
                    <td style="font-size: 13px; max-width: 250px;">${escapeHtml(r.reason)}</td>
                    <td style="font-size: 13px;">${escapeHtml(r.proposed_technician_name || 'Administration Choice')}</td>
                    <td style="font-size: 13px;">${formatDate(r.requested_at)}</td>
                    <td>
                        ${statusBadge}
                        ${r.reviewer_name ? `<div style="font-size: 11px; color: #7a7371; margin-top: 2px;">By: ${escapeHtml(r.reviewer_name)}</div>` : ''}
                    </td>
                    <td style="font-size: 12px; max-width: 200px; color: #555;">${escapeHtml(r.review_notes || '—')}</td>
                </tr>
            `;
        }).join('');
    }

    async function loadReassignments() {
        const tbody = document.querySelector('#technician-reassignments-tbody');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #7a7371; padding: 32px;">Loading reassignment requests...</td></tr>';

        try {
            const res = await window.api.get('technician/reassignments');
            if (res.status === 'success' && res.reassignments) {
                currentReassignments = res.reassignments;
                filterAndRenderReassignments();
            }
        } catch (e) {
            console.error('Failed to load reassignments:', e);
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: #b71c1c; padding: 32px;">Error loading reassignment requests.</td></tr>';
        }
    }

    // Reassignments tab switching & search triggers
    document.querySelectorAll('#technician-reassign-tabs .btn-filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('#technician-reassign-tabs .btn-filter-tab').forEach(t => t.classList.toggle('active', t === tab));
            currentReassignTab = tab.getAttribute('data-tab') || 'all';
            filterAndRenderReassignments();
        });
    });

    const techReassignSearch = document.querySelector('#technician-reassign-search');
    if (techReassignSearch) {
        techReassignSearch.addEventListener('input', filterAndRenderReassignments);
    }

    const refreshReassignBtn = document.querySelector('#refresh-reassignments-btn');
    if (refreshReassignBtn) {
        refreshReassignBtn.addEventListener('click', loadReassignments);
    }

    const ticketIdFromNotification = Number(new URLSearchParams(window.location.search).get('ticket_id'));
    if (Number.isSafeInteger(ticketIdFromNotification) && ticketIdFromNotification > 0) {
        switchView('tickets');
        await openTicketDossier(ticketIdFromNotification);
    } else {
        const initialHash = window.location.hash.slice(1);
        switchView(initialHash || 'overview', false);
    }
});
