/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Core Shared Ticket Detail & Dossier Renderer
 * 
 * Provides unified ticket rendering across Admin, Technician, Officer, and Subject portals.
 */

'use strict';

(function (global) {
    /**
     * Get ticket attachment URL.
     * @param {number|string} attachmentId 
     * @returns {string}
     */
    function getAttachmentUrl(attachmentId) {
        if (!attachmentId) return '#';
        const apiBase = window.api ? window.api.baseUrl : '/api/';
        return `${apiBase}attachments?id=${encodeURIComponent(attachmentId)}`;
    }

    /**
     * Check if attachment is an image.
     * @param {Object} attachment 
     * @returns {boolean}
     */
    function isImageAttachment(attachment) {
        const mimeType = String(attachment.mime_type || '').toLowerCase();
        const fileName = String(attachment.file_name || '');
        return mimeType.startsWith('image/') || /\.(?:jpe?g|png|gif|webp)$/i.test(fileName);
    }

    /**
     * Render HTML for ticket attachments.
     * @param {Array} attachments 
     * @returns {string}
     */
    function renderAttachments(attachments) {
        if (!Array.isArray(attachments) || attachments.length === 0) {
            return `
                <div class="ticket-inspect-section">
                    <h3 class="ticket-inspect-section-title">Attachments</h3>
                    <p class="empty-muted">No attachments uploaded with this ticket.</p>
                </div>
            `;
        }

        const images = attachments.filter(isImageAttachment);
        const files = attachments.filter((att) => !isImageAttachment(att));

        let html = '<div class="ticket-inspect-section"><h3 class="ticket-inspect-section-title">Attachments</h3>';

        if (images.length > 0) {
            html += '<div class="ticket-inspect-gallery">';
            images.forEach((att) => {
                const id = Number(att.attachment_id);
                const name = window.escapeHtml(att.file_name || 'Ticket image');
                const url = window.escapeHtml(getAttachmentUrl(id));
                html += `
                    <a class="ticket-inline-image-link" href="${url}" target="_blank" rel="noopener noreferrer" title="View ${name}">
                        <img class="ticket-inline-image" src="${url}" alt="${name}" loading="lazy">
                        <span>${name}</span>
                    </a>
                `;
            });
            html += '</div>';
        }

        if (files.length > 0) {
            html += '<ul class="ticket-file-list">';
            files.forEach((att) => {
                const id = Number(att.attachment_id);
                const name = window.escapeHtml(att.file_name || 'Document');
                const url = window.escapeHtml(getAttachmentUrl(id));
                const sizeKb = att.file_size ? `${Math.round(att.file_size / 1024)} KB` : '';
                const icon = window.SLR_UI ? window.SLR_UI.getIcon('file-text', 16) : '';
                html += `
                    <li class="ticket-file-item">
                        <a href="${url}" target="_blank" rel="noopener noreferrer" class="ticket-file-link">
                            ${icon}
                            <span class="ticket-file-name">${name}</span>
                            ${sizeKb ? `<span class="ticket-file-size">(${sizeKb})</span>` : ''}
                        </a>
                    </li>
                `;
            });
            html += '</ul>';
        }

        html += '</div>';
        return html;
    }

    /**
     * Render the canonical ticket summary grid.
     * @param {Object} ticket 
     * @returns {string}
     */
    function renderSummaryGrid(ticket) {
        if (!ticket) return '';

        const empNo = ticket.affected_worker_employee_no
            ? `<span class="field-emp-no">(${window.escapeHtml(ticket.affected_worker_employee_no)})</span>`
            : '';
        const dept = ticket.submitter_parent_unit_name || ticket.submitter_unit_name || ticket.department_name || 'Railway Department';
        const branch = ticket.submitter_parent_unit_name
            ? ticket.submitter_unit_name
            : (ticket.submitter_unit_type === 'sub_department' ? 'Main Headquarters' : ticket.submitter_unit_name || 'Operating Facility');
        const phone = ticket.contact_number || ticket.submitter_contact_number || '';
        const prob = ticket.problem_name || ticket.manual_problem_description || 'General Fault';
        const phoneIcon = window.SLR_UI ? window.SLR_UI.getIcon('phone', 14) : '';

        return `
            <div class="ticket-inspect-grid">
                <div class="inspect-field">
                    <span class="inspect-field-label">Affected Staff</span>
                    <span class="inspect-field-val"><strong>${window.escapeHtml(ticket.affected_worker_name || 'Not specified')}</strong> ${empNo}</span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Contact Phone</span>
                    <span class="inspect-field-val">
                        ${phone ? `<a href="tel:${window.escapeHtml(phone)}" class="ticket-phone-link">${phoneIcon} ${window.escapeHtml(phone)}</a>` : '<span class="inspect-muted">Not recorded</span>'}
                    </span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Department</span>
                    <span class="inspect-field-val"><strong>${window.escapeHtml(dept)}</strong></span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Branch / Facility</span>
                    <span class="inspect-field-val">${window.escapeHtml(branch)}</span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Asset</span>
                    <span class="inspect-field-val">
                        <code>${window.escapeHtml(ticket.serial_number || 'N/A')}</code>
                        <span class="inspect-muted">(${window.escapeHtml(ticket.type_name || 'Equipment')}${ticket.model ? ` · ${window.escapeHtml(ticket.model)}` : ''})</span>
                    </span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Problem Category</span>
                    <span class="inspect-field-val">${window.escapeHtml(prob)}</span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Submitted By</span>
                    <span class="inspect-field-val">${window.escapeHtml(ticket.submitter_name || ticket.submitted_by_name || 'Staff Officer')}</span>
                </div>
                <div class="inspect-field">
                    <span class="inspect-field-label">Submitted At</span>
                    <span class="inspect-field-val">${window.formatDateTime(ticket.created_at)}</span>
                </div>
                ${ticket.assigned_technician_name ? `
                <div class="inspect-field">
                    <span class="inspect-field-label">Assigned Technician</span>
                    <span class="inspect-field-val">
                        <strong>${window.escapeHtml(ticket.assigned_technician_name)}</strong>
                        ${ticket.assigned_technician_contact ? `<span class="inspect-muted">(${window.escapeHtml(ticket.assigned_technician_contact)})</span>` : ''}
                    </span>
                </div>
                ` : ''}
            </div>

            <div class="ticket-inspect-section">
                <h3 class="ticket-inspect-section-title">Problem Description</h3>
                <div class="ticket-inspect-text-box">${window.escapeHtml(ticket.problem_details || 'No detailed problem description provided.')}</div>
            </div>

            ${renderAttachments(ticket.attachments)}

            ${ticket.resolution_summary ? `
            <div class="ticket-inspect-section">
                <h3 class="ticket-inspect-section-title">Technician Resolution</h3>
                <div class="ticket-inspect-resolution-box">
                    <p>${window.escapeHtml(ticket.resolution_summary)}</p>
                    ${ticket.resolved_at ? `<small class="inspect-muted">Resolved at: ${window.formatDateTime(ticket.resolved_at)}</small>` : ''}
                </div>
            </div>
            ` : ''}
        `;
    }

    /**
     * Render event timeline history.
     * @param {Array} events 
     * @returns {string}
     */
    function renderEventTimeline(events) {
        if (!Array.isArray(events) || events.length === 0) {
            return '<p class="empty-muted">No timeline activity recorded.</p>';
        }

        let html = '<ul class="ticket-event-timeline">';
        events.forEach((ev) => {
            const time = window.formatDateTime(ev.occurred_at || ev.created_at);
            const actor = window.escapeHtml(ev.actor_name || ev.created_by_name || 'System');
            const type = window.escapeHtml(String(ev.event_type || '').replace(/_/g, ' '));
            const notes = ev.notes || ev.reason ? `<p class="event-notes">${window.escapeHtml(ev.notes || ev.reason)}</p>` : '';

            html += `
                <li class="ticket-event-item">
                    <div class="event-meta">
                        <strong class="event-actor">${actor}</strong>
                        <span class="event-type">${type}</span>
                        <time class="event-time">${time}</time>
                    </div>
                    ${notes}
                </li>
            `;
        });
        html += '</ul>';
        return html;
    }

    /**
     * Open right-side sliding drawer for ticket inspection.
     * Replaces multi-level stacked modals with a responsive drawer.
     * 
     * @param {Object} ticket Ticket record with details, attachments, and events
     * @param {string|HTMLElement} [actionsHtml] Optional action buttons HTML for footer
     * @param {Function} [onComment] Optional callback when user posts a comment
     */
    function openDrawer(ticket, actionsHtml = '', onComment = null) {
        let backdrop = document.querySelector('#ticket-drawer-backdrop');
        let drawer = document.querySelector('#ticket-drawer');

        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.id = 'ticket-drawer-backdrop';
            backdrop.className = 'drawer-backdrop';
            document.body.appendChild(backdrop);
        }

        if (!drawer) {
            drawer = document.createElement('aside');
            drawer.id = 'ticket-drawer';
            drawer.className = 'ticket-drawer';
            drawer.setAttribute('role', 'dialog');
            drawer.setAttribute('aria-modal', 'true');
            drawer.setAttribute('aria-label', 'Ticket detail drawer');
            document.body.appendChild(drawer);
        }

        const sevBadge = window.statusTone
            ? `<span class="badge ${window.statusTone(ticket.severity)}">${window.escapeHtml(ticket.severity || 'Normal')}</span>`
            : `<span class="badge">${window.escapeHtml(ticket.severity || 'Normal')}</span>`;

        const statusLabel = window.statusLabel ? window.statusLabel(ticket.status) : ticket.status;
        const statusClass = window.statusTone ? window.statusTone(ticket.status) : '';

        drawer.innerHTML = `
            <div class="ticket-drawer-header">
                <div>
                    <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 4px;">
                        <span class="badge ${statusClass}">${window.escapeHtml(statusLabel)}</span>
                        ${sevBadge}
                    </div>
                    <h2 style="margin: 0; font-size: 18px; color: var(--slr-maroon-dark, #772221);">Ticket ${window.escapeHtml(ticket.ticket_number)}</h2>
                </div>
                <button type="button" class="btn btn--ghost btn--sm" id="ticket-drawer-close-btn" aria-label="Close drawer" style="font-size: 18px; padding: 4px 8px;">✕</button>
            </div>
            <div class="ticket-drawer-body">
                ${renderSummaryGrid(ticket)}
                
                <div class="ticket-inspect-section">
                    <h3 class="ticket-inspect-section-title">Operational Notes &amp; Activity</h3>
                    <div id="drawer-events-container">
                        ${renderEventTimeline(ticket.events)}
                    </div>
                    <form id="drawer-comment-form" class="ticket-comment-form" style="margin-top: 12px;">
                        <div style="display: flex; gap: 8px;">
                            <input type="text" id="drawer-comment-input" class="form-input" placeholder="Add an operational note or question..." maxlength="2000" style="flex: 1;" required>
                            <button type="submit" class="btn btn--primary btn--sm" id="drawer-comment-submit-btn">Post</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="ticket-drawer-footer">
                <div id="drawer-actions-container" style="display: flex; gap: 8px; align-items: center; flex: 1;">
                    ${typeof actionsHtml === 'string' ? actionsHtml : ''}
                </div>
                <button type="button" class="btn btn--secondary btn--sm" id="ticket-drawer-footer-close">Close</button>
            </div>
        `;

        if (actionsHtml instanceof HTMLElement) {
            const container = drawer.querySelector('#drawer-actions-container');
            if (container) container.appendChild(actionsHtml);
        }

        const closeDrawer = () => {
            backdrop.classList.remove('active');
            drawer.classList.remove('open');
            document.removeEventListener('keydown', handleEsc);
        };

        const handleEsc = (e) => {
            if (e.key === 'Escape') closeDrawer();
        };

        backdrop.onclick = closeDrawer;
        drawer.querySelector('#ticket-drawer-close-btn').onclick = closeDrawer;
        drawer.querySelector('#ticket-drawer-footer-close').onclick = closeDrawer;
        document.addEventListener('keydown', handleEsc);

        // Wire comment submit
        const commentForm = drawer.querySelector('#drawer-comment-form');
        const commentInput = drawer.querySelector('#drawer-comment-input');
        if (commentForm && commentInput) {
            commentForm.onsubmit = async (e) => {
                e.preventDefault();
                const text = commentInput.value.trim();
                if (!text) return;
                const submitBtn = drawer.querySelector('#drawer-comment-submit-btn');
                submitBtn.disabled = true;
                try {
                    if (onComment) {
                        await onComment(ticket.ticket_id, text);
                    } else if (window.api) {
                        await window.api.post('tickets/comment', {
                            ticket_id: ticket.ticket_id,
                            comment: text,
                        });
                        if (window.toast) window.toast('Note posted successfully.', 'success');
                    }
                    commentInput.value = '';
                    if (!ticket.events) ticket.events = [];
                    ticket.events.push({
                        event_details: text,
                        event_type: 'comment_added',
                        actor_name: 'You',
                        occurred_at: new Date().toISOString(),
                    });
                    const container = drawer.querySelector('#drawer-events-container');
                    if (container) container.innerHTML = renderEventTimeline(ticket.events);
                } catch (err) {
                    if (window.toast) window.toast(err.message, 'danger');
                    else alert(err.message);
                } finally {
                    submitBtn.disabled = false;
                }
            };
        }

        // Show drawer with transition
        requestAnimationFrame(() => {
            backdrop.classList.add('active');
            drawer.classList.add('open');
        });
    }

    function closeDrawer() {
        const backdrop = document.querySelector('#ticket-drawer-backdrop');
        const drawer = document.querySelector('#ticket-drawer');
        if (backdrop) backdrop.classList.remove('active');
        if (drawer) drawer.classList.remove('open');
    }

    const SLR_TicketDetail = {
        getAttachmentUrl,
        isImageAttachment,
        renderAttachments,
        renderSummaryGrid,
        renderEventTimeline,
        openDrawer,
        closeDrawer,
    };

    global.SLR_TicketDetail = SLR_TicketDetail;
})(typeof window !== 'undefined' ? window : globalThis);
