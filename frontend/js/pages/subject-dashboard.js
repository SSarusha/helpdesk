/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Subject Ticketing Portal Page Controller
 */

'use strict';

document.addEventListener('DOMContentLoaded', async () => {
    const user = await window.auth.requireUser('SUBJECT');
    if (!user) return;

    window.layout.bindUserMeta(user);
    window.layout.bindProfile(user);
    window.layout.bindLogout();

    const form = document.querySelector('#subject-ticket-form');
    const assetRegistrationForm = document.querySelector('#subject-asset-registration-form');
    const assetRegistrationType = document.querySelector('#subject-register-asset-type');
    const assetRegistrationComputerSpecs = document.querySelector('#subject-register-computer-specs');
    const assetRegistrationPrinterSpecs = document.querySelector('#subject-register-printer-specs');
    const assetRegistrationPhoto = document.querySelector('#subject-register-asset-photo');
    const assetRegistrationMessage = document.querySelector('#subject-asset-registration-message');
    const assetRegistrationSubmit = document.querySelector('#subject-register-asset-submit');
    const deviceTypeSelect = document.querySelector('#subject-device-type');
    const assetSerialSelect = document.querySelector('#subject-asset-serial');
    const assetResults = document.querySelector('#subject-asset-results');
    const assetSearchWrap = document.querySelector('#subject-asset-search-wrap');
    const assetId = document.querySelector('#subject-asset-id');
    const assetConfirmation = new window.SLRAssetConfirmation(
        document.querySelector('#subject-asset-confirm-dialog'),
        async (selectedAssetId) => {
            const result = await window.api.get('assets/detail', { id: selectedAssetId });
            return result.asset;
        },
        (asset) => {
            assetId.value = String(asset.asset_id);
            assetSerialSelect.setCustomValidity('');
        },
        () => {
            assetSerialSelect.value = '';
            assetId.value = '';
            assetSerialSelect.setCustomValidity('Choose a matching serial number.');
            closeSubjectAssetResults();
            assetSerialSelect.focus();
        }
    );
    const ticketList = document.querySelector('#subject-ticket-list');
    const problemSelect = document.querySelector('#subject-common-problem');
    const ticketPrioritySelect = document.querySelector('#subject-ticket-priority');
    const ticketContactNumberInput = document.querySelector('#subject-ticket-contact-number');
    const manualProblemWrap = document.querySelector('#subject-manual-problem-wrap');
    const manualProblemInput = document.querySelector('#subject-manual-problem');
    const message = document.querySelector('#global-message');
    const reviewDialog = document.querySelector('#subject-review-dialog');
    const reviewMessage = document.querySelector('#subject-review-message');
    const ticketDetailDialog = document.querySelector('#subject-ticket-detail-dialog');
    const ticketDetailFields = document.querySelector('#subject-ticket-detail-fields');
    const ticketDetailExtra = document.querySelector('#subject-ticket-detail-extra');
    const ticketDetailAttachments = document.querySelector('#subject-ticket-detail-attachments');
    const ticketDetailHistory = document.querySelector('#subject-ticket-detail-history');
    const ticketDetailActions = document.querySelector('#subject-ticket-detail-actions');
    let ticketAssets = [];
    let commonProblems = [];
    const ticketState = {
        offset: 0,
        searchColumn: 'ticket_number',
        searchTerm: '',
    };
    let selectedTicket = null;
    let viewedTicket = null;
    let editingTicketId = null;

    function setMessage(text, success = false) {
        message.textContent = text;
        message.classList.toggle('success-message', success);
        if (text && window.toast) {
            window.toast(text, success ? 'success' : 'danger');
        }
    }

    function textElement(tag, className, text) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        element.textContent = text;
        return element;
    }

    function createTicketActionButton(action, ticket, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `ticket-icon-button ticket-icon-${action}`;
        button.setAttribute('aria-label', `${action === 'edit' ? 'Edit' : 'Delete'} ticket ${ticket.ticket_number}`);
        button.title = action === 'edit' ? 'Edit ticket' : 'Delete ticket';
        button.innerHTML = action === 'edit'
            ? '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>'
            : '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="m19 6-1 14H6L5 6"/><path d="M10 11v5m4-5v5"/></svg>';
        button.addEventListener('click', onClick);
        return button;
    }

    function switchView(viewName, updateHash = true) {
        const allowedViews = ['track-tickets', 'create-ticket', 'register-asset'];
        const targetView = allowedViews.includes(viewName) ? viewName : 'track-tickets';

        document.querySelectorAll('[data-view-panel]').forEach((panel) => {
            const isActive = panel.dataset.viewPanel === targetView;
            panel.hidden = !isActive;
            panel.classList.toggle('active', isActive);
        });
        document.querySelectorAll('#subject-sidebar-nav [data-view]').forEach((button) => {
            const isActive = button.dataset.view === targetView;
            button.classList.toggle('active', isActive);
            if (isActive) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
        });

        const activeLabel = document.querySelector(
            `#subject-sidebar-nav [data-view="${targetView}"] span:not(.nav-badge)`
        );
        const title = document.querySelector('#topbar-active-title');
        if (activeLabel && title) title.textContent = activeLabel.textContent.trim();

        if (updateHash && window.location.hash.slice(1) !== targetView) {
            history.replaceState(null, '', `#${targetView}`);
        }
    }

    function updateAssetSerialOptions() {
        const typeId = deviceTypeSelect.value;
        assetSerialSelect.value = '';
        assetSerialSelect.disabled = !typeId;
        assetSerialSelect.placeholder = typeId
            ? 'Type a serial number to search'
            : 'Select a device type first';
        assetSerialSelect.setCustomValidity('Choose a matching serial number.');
        assetId.value = '';
        closeSubjectAssetResults();
    }

    function closeSubjectAssetResults() {
        assetResults.hidden = true;
        assetSerialSelect.setAttribute('aria-expanded', 'false');
    }

    function renderSubjectAssetResults(query) {
        const normalizedQuery = query.trim().toLowerCase();
        assetResults.replaceChildren();
        if (!deviceTypeSelect.value || !normalizedQuery) {
            closeSubjectAssetResults();
            return;
        }

        const matchingAssets = ticketAssets
            .filter((asset) =>
                String(asset.asset_type_id) === deviceTypeSelect.value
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
            assetResults.append(emptyMessage);
        } else {
            matchingAssets.forEach((asset) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'asset-option';
                option.setAttribute('role', 'option');
                option.addEventListener('click', () => selectAsset(asset));

                const details = document.createElement('span');
                const serial = document.createElement('strong');
                serial.textContent = asset.serial_number || 'N/A';
                const metadata = document.createElement('small');
                metadata.textContent = [asset.type_name, asset.model, asset.current_location_name]
                    .filter(Boolean)
                    .join(' · ');
                details.append(serial, metadata);
                option.append(details);
                assetResults.append(option);
            });
        }

        assetResults.hidden = false;
        assetSerialSelect.setAttribute('aria-expanded', 'true');
    }

    function updateSubjectProblemSource() {
        const isOther = problemSelect.value === 'other';
        document.querySelector('[name="problem_source"]').value = isOther ? 'manual' : 'common';
        manualProblemWrap.hidden = !isOther;
        manualProblemInput.required = isOther;
    }

    function renderSubjectProblemOptions() {
        const selectedValue = problemSelect.value;
        const selectedType = deviceTypeSelect.options[deviceTypeSelect.selectedIndex];
        const typeName = selectedType ? selectedType.textContent : '';
        const relevantProblems = window.SLRProblemCategoryFilter.filter(commonProblems, typeName);
        problemSelect.replaceChildren();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Choose a problem category';
        problemSelect.append(placeholder);
        relevantProblems.forEach((problem) => {
            const option = document.createElement('option');
            option.value = String(problem.common_problem_id);
            option.textContent = problem.problem_name;
            if (problem.description) option.title = problem.description;
            problemSelect.append(option);
        });
        const otherOption = document.createElement('option');
        otherOption.value = 'other';
        otherOption.textContent = 'Other';
        problemSelect.append(otherOption);
        if (selectedValue === 'other' || relevantProblems.some((problem) => String(problem.common_problem_id) === selectedValue)) {
            problemSelect.value = selectedValue;
        }
        updateSubjectProblemSource();
    }

    function selectAsset(asset, alreadyConfirmed = false) {
        deviceTypeSelect.value = String(asset.asset_type_id);
        updateAssetSerialOptions();
        renderSubjectProblemOptions();
        assetSerialSelect.value = asset.serial_number || '';
        assetId.value = alreadyConfirmed ? String(asset.asset_id) : '';
        assetSerialSelect.setCustomValidity(
            alreadyConfirmed ? '' : 'Confirm this asset before submitting the ticket.'
        );
        closeSubjectAssetResults();
        if (!alreadyConfirmed) assetConfirmation.open(asset);
    }

    async function loadTicketAssets() {
        try {
            const assets = [];
            let offset = 0;
            let hasMore = true;
            while (hasMore) {
                const result = await window.api.get('assets', { limit: 100, offset, search: '' });
                assets.push(...result.assets);
                offset += result.assets.length;
                hasMore = result.has_more && result.assets.length > 0;
            }
            ticketAssets = assets;
            const deviceTypes = new Map();
            assets.forEach((asset) => deviceTypes.set(String(asset.asset_type_id), asset.type_name));
            deviceTypeSelect.replaceChildren();
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Choose a device type';
            deviceTypeSelect.append(placeholder);
            Array.from(deviceTypes.entries())
                .sort((left, right) => left[1].localeCompare(right[1]))
                .forEach(([typeId, typeName]) => {
                    const option = document.createElement('option');
                    option.value = typeId;
                    option.textContent = typeName;
                    deviceTypeSelect.append(option);
                });
            updateAssetSerialOptions();
            if (!assets.length) {
                setMessage('No registered assets are available in your branch.');
            }
        } catch (error) {
            ticketAssets = [];
            assetId.value = '';
            deviceTypeSelect.replaceChildren();
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'Unable to load device types';
            deviceTypeSelect.append(option);
            assetSerialSelect.value = '';
            assetSerialSelect.disabled = true;
            assetSerialSelect.placeholder = 'Unable to load serial numbers';
            closeSubjectAssetResults();
            setMessage(`Unable to load assets in your branch: ${error.message}`);
        }
    }

    function updateAssetRegistrationTypeFields() {
        const typeName = assetRegistrationType.selectedOptions[0]?.textContent.toLowerCase() || '';
        const isComputer = /\b(pc|desktop|laptop|notebook)\b/.test(typeName);
        const isPrinter = typeName.includes('printer');
        assetRegistrationComputerSpecs.hidden = !isComputer;
        assetRegistrationPrinterSpecs.hidden = !isPrinter;
        [
            document.querySelector('#subject-register-asset-ram'),
            document.querySelector('#subject-register-asset-processor'),
        ].forEach((input) => {
            if (!input) return;
            input.required = isComputer;
            if (!isComputer) input.value = '';
        });
        if (!isComputer) {
            const ddrEl = document.querySelector('#subject-register-asset-ram-ddr');
            const genEl = document.querySelector('#subject-register-asset-processor-gen');
            if (ddrEl) ddrEl.value = '';
            if (genEl) genEl.value = '';
        }
        const storageListEl = document.querySelector('#subject-register-asset-storage-list');
        if (window.AssetSpecsUI && storageListEl) {
            window.AssetSpecsUI.setStorageRequired(storageListEl, isComputer);
        }
        [
            document.querySelector('#subject-register-printer-color-mode'),
            document.querySelector('#subject-register-printer-duplex'),
        ].forEach((input) => {
            input.required = isPrinter;
            if (!isPrinter) input.value = '';
        });
    }

    async function loadAssetRegistrationTypes() {
        try {
            const result = await window.api.get('asset-types');
            assetRegistrationType.replaceChildren();
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Choose an active asset type';
            assetRegistrationType.append(placeholder);
            (result.asset_types || []).forEach((type) => {
                const option = document.createElement('option');
                option.value = String(type.asset_type_id);
                option.textContent = type.type_name;
                assetRegistrationType.append(option);
            });
            if (window.AssetSpecsUI) {
                window.AssetSpecsUI.mountStorageList(document.querySelector('#subject-register-asset-storage-list'), [], false);
            }
            if (window.AssetDeskGroupUI) {
                window.AssetDeskGroupUI.populateGroupSelect(
                    document.querySelector('#subject-register-asset-desk-group'),
                    0,
                    '',
                    document.querySelector('#subject-register-asset-desk-group-new')
                );
            }
            updateAssetRegistrationTypeFields();
        } catch (error) {
            assetRegistrationMessage.textContent = `Unable to load asset types: ${error.message}`;
        }
    }

    async function registerSubjectAsset(event) {
        event.preventDefault();
        assetRegistrationMessage.textContent = '';
        if (!assetRegistrationForm.reportValidity()) return;
        if (assetRegistrationPhoto.files[0]?.size > 2 * 1024 * 1024) {
            assetRegistrationMessage.textContent = 'Asset photos must be no larger than 2 MB.';
            assetRegistrationPhoto.focus();
            return;
        }

        assetRegistrationSubmit.disabled = true;
        try {
            const formData = new FormData(assetRegistrationForm);
            const storageListEl = document.querySelector('#subject-register-asset-storage-list');
            if (window.AssetSpecsUI && storageListEl && !assetRegistrationComputerSpecs.hidden) {
                const drives = window.AssetSpecsUI.readStorageDrives(storageListEl);
                if (drives.length > 0) {
                    formData.set('storage_type', drives[0].storage_type);
                    formData.set('storage_drives', JSON.stringify(drives));
                }
            }
            if (formData.get('desk_group_id') === '__new__') {
                formData.delete('desk_group_id');
            } else {
                formData.delete('desk_group_name');
            }
            const result = await window.api.postForm('assets', formData);
            assetRegistrationMessage.textContent = result.message || 'Asset registered successfully.';
            assetRegistrationForm.reset();
            if (window.AssetSpecsUI && storageListEl) {
                window.AssetSpecsUI.mountStorageList(storageListEl, [], false);
            }
            if (window.AssetDeskGroupUI) {
                window.AssetDeskGroupUI.populateGroupSelect(
                    document.querySelector('#subject-register-asset-desk-group'),
                    0,
                    '',
                    document.querySelector('#subject-register-asset-desk-group-new')
                );
            }
            updateAssetRegistrationTypeFields();
            updateSubjectRegisterWarrantyPreview();
            await loadTicketAssets();
        } catch (error) {
            assetRegistrationMessage.textContent = error.message || 'Unable to register this asset.';
        } finally {
            assetRegistrationSubmit.disabled = false;
        }
    }

    async function loadCommonProblems() {
        try {
            const problems = await window.api.get('common-problems');
            commonProblems = problems.common_problems || [];
            renderSubjectProblemOptions();
            if (commonProblems.length === 0) {
                setMessage('No standard problem categories are available. Choose Other and describe the issue.');
            }
        } catch (error) {
            setMessage(`Unable to load problem types: ${error.message}`);
        }
    }

    function formatStatusBadgeText(status) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.statusLabel(status) : String(status || 'Submitted');
    }

    function reviewStatusLabel(ticket) {
        if (ticket.department_review_status === 'pending') return 'Awaiting AO/BO review';
        if (ticket.department_review_status === 'rejected') return 'Returned by AO/BO';
        if (ticket.status === 'submitted' && ticket.department_review_status === 'accepted') return 'Forwarded to administrator';
        if (ticket.status === 'resolved') return 'Awaiting Fix Confirmation';
        return formatStatusBadgeText(ticket.status);
    }

    function openResolutionReview(ticket) {
        ticketDetailDialog.close();
        viewedTicket = null;
        selectedTicket = ticket;
        document.querySelector('#subject-review-title').textContent = `Ticket ${ticket.ticket_number}`;
        document.querySelector('#subject-review-summary').textContent =
            ticket.resolution_summary || 'No resolution summary was provided.';
        document.querySelector('#subject-reopen-reason').value = '';
        reviewMessage.textContent = '';
        reviewDialog.showModal();
    }

    function canManageTicket(ticket) {
        return Number(ticket.submitted_by_id) === Number(user.user_id)
            && ticket.status === 'submitted'
            && ['pending', 'not_required'].includes(ticket.department_review_status);
    }

    function cancelTicketEdit() {
        editingTicketId = null;
        form.reset();
        assetId.value = '';
        updateAssetSerialOptions();
        document.querySelector('#subject-worker-name').value = '';
        if (ticketPrioritySelect) ticketPrioritySelect.disabled = false;
        document.querySelector('#subject-ticket-attachments').disabled = false;
        document.querySelector('#subject-submit-ticket').textContent = 'Submit for AO/BO Review';
        document.querySelector('#subject-cancel-ticket-edit').hidden = true;
        problemSelect.value = '';
        manualProblemInput.value = '';
        renderSubjectProblemOptions();
    }

    function editTicket(ticket) {
        editingTicketId = Number(ticket.ticket_id);
        switchView('create-ticket');
        const ticketAsset = ticketAssets.find((asset) => String(asset.asset_id) === String(ticket.asset_id));
        if (ticketAsset) {
            selectAsset(ticketAsset, true);
        } else {
            assetId.value = '';
            setMessage('The ticket asset is no longer available in your branch.');
        }
        renderSubjectProblemOptions();
        if (ticket.common_problem_id) {
            const problemId = String(ticket.common_problem_id);
            if (!problemSelect.querySelector(`option[value="${problemId}"]`)) {
                const option = document.createElement('option');
                option.value = problemId;
                option.textContent = ticket.problem_name || 'Previously selected category';
                problemSelect.insertBefore(option, problemSelect.querySelector('option[value="other"]'));
            }
            problemSelect.value = problemId;
        } else {
            problemSelect.value = 'other';
            manualProblemInput.value = ticket.manual_problem_description || '';
        }
        updateSubjectProblemSource();
        document.querySelector('#subject-problem-details').value = ticket.problem_details || '';
        document.querySelector('#subject-worker-name').value = ticket.affected_worker_name || '';
        document.querySelector('#subject-worker-number').value = ticket.affected_worker_employee_no || '';
        if (ticketPrioritySelect) {
            ticketPrioritySelect.value = ticket.severity || 'medium';
            ticketPrioritySelect.disabled = true;
        }
        document.querySelector('#subject-submit-ticket').textContent = 'Save ticket changes';
        document.querySelector('#subject-cancel-ticket-edit').hidden = false;
        document.querySelector('#subject-ticket-attachments').disabled = true;
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function deleteTicket(ticket) {
        const confirmed = await window.confirmDialog({
            title: 'Hide Ticket',
            message: `Hide ticket ${ticket.ticket_number}? It will disappear from all ticket views, while its record and history are retained.`,
            confirmText: 'Hide Ticket',
            danger: true
        });
        if (!confirmed) return;
        try {
            const result = await window.api.post('tickets/delete', { ticket_id: ticket.ticket_id });
            if (Number(viewedTicket?.ticket_id) === Number(ticket.ticket_id)) {
                ticketDetailDialog.close();
                viewedTicket = null;
            }
            await loadTickets();
            setMessage(result.message, true);
        } catch (error) {
            setMessage(error.message);
        }
    }

    async function sendResolutionReview(action, reason = '') {
        if (!selectedTicket) return;
        const acceptButton = document.querySelector('#subject-accept-resolution');
        const reopenButton = document.querySelector('#subject-reopen-ticket');
        acceptButton.disabled = true;
        reopenButton.disabled = true;
        reviewMessage.textContent = 'Saving your decision…';
        try {
            const result = await window.api.post('tickets/review', {
                ticket_id: selectedTicket.ticket_id,
                action,
                reason,
            });
            reviewDialog.close();
            await loadTickets();
            setMessage(result.message, true);
        } catch (error) {
            reviewMessage.textContent = error.message;
        } finally {
            acceptButton.disabled = false;
            reopenButton.disabled = false;
        }
    }

    function appendTicketDetail(label, value) {
        ticketDetailFields.append(
            textElement('dt', '', label),
            textElement('dd', '', value === null || value === undefined || value === '' ? '—' : String(value))
        );
    }

    function openTicketDetails(ticket) {
        viewedTicket = ticket;
        document.querySelector('#subject-ticket-detail-title').textContent = `Ticket ${ticket.ticket_number}`;
        ticketDetailFields.replaceChildren();
        ticketDetailExtra.replaceChildren();
        ticketDetailAttachments.replaceChildren();
        ticketDetailHistory.replaceChildren();
        ticketDetailActions.replaceChildren();

        const status = textElement('span', `status-badge status-${ticket.status}`, reviewStatusLabel(ticket));
        const statusContainer = textElement('dd', '', '');
        statusContainer.append(status);
        ticketDetailFields.append(textElement('dt', '', 'Status'), statusContainer);
        appendTicketDetail('Ticket number', ticket.ticket_number);
        appendTicketDetail('Problem category', ticket.problem_name || ticket.manual_problem_description || 'ICT problem');
        appendTicketDetail('Problem details', ticket.problem_details || 'No problem details were provided.');
        appendTicketDetail('Priority', ticket.severity === 'medium' ? 'Normal' : String(ticket.severity || '—').replaceAll('_', ' '));
        appendTicketDetail('Affected staff member', ticket.affected_worker_name);
        appendTicketDetail('Employee number', ticket.affected_worker_employee_no);
        appendTicketDetail('Branch mobile number', ticket.contact_number);
        appendTicketDetail('Asset type', ticket.type_name);
        appendTicketDetail('Asset serial number', ticket.serial_number);
        appendTicketDetail('Asset model', ticket.model);
        appendTicketDetail('Submitted', ticket.created_at ? window.formatDateTime(ticket.created_at) : '—');
        appendTicketDetail('AO/BO review status', ticket.department_review_status);
        appendTicketDetail('Technician', ticket.assigned_technician_name);
        appendTicketDetail('Assignment status', ticket.assignment_status);
        appendTicketDetail('Assigned at', ticket.assigned_at ? window.formatDateTime(ticket.assigned_at) : null);
        appendTicketDetail('Work started at', ticket.work_started_at ? window.formatDateTime(ticket.work_started_at) : null);
        appendTicketDetail('Resolution summary', ticket.resolution_summary);
        appendTicketDetail('Resolved at', ticket.resolved_at ? window.formatDateTime(ticket.resolved_at) : null);
        appendTicketDetail('Last updated', ticket.updated_at ? window.formatDateTime(ticket.updated_at) : null);

        const printValue = (selector, value) => {
            const el = document.querySelector(selector);
            if (el) el.textContent = value || '—';
        };
        const priorityLabel = ticket.severity === 'medium'
            ? 'Normal'
            : (window.formatSeverityBadgeText ? window.formatSeverityBadgeText(ticket.severity) : (ticket.severity ? String(ticket.severity).replaceAll('_', ' ') : '—'));
        printValue('#print-ticket-number', ticket.ticket_number);
        printValue('#print-ticket-status', reviewStatusLabel(ticket));
        printValue('#print-ticket-priority', priorityLabel);
        printValue('#print-ticket-submitted', ticket.created_at ? (window.formatDateTime ? window.formatDateTime(ticket.created_at) : ticket.created_at) : '—');
        printValue(
            '#print-ticket-asset',
            `${ticket.type_name || 'Asset'} · ${ticket.serial_number || '—'}${ticket.model ? ` · ${ticket.model}` : ''}`
        );
        printValue('#print-ticket-serial', ticket.serial_number || '—');
        printValue('#print-ticket-type', ticket.type_name || 'Hardware Asset');
        printValue('#print-ticket-model', ticket.model || 'Standard Configuration');
        printValue(
            '#print-ticket-worker',
            `${ticket.affected_worker_name || '—'}${ticket.affected_worker_employee_no ? ` (${ticket.affected_worker_employee_no})` : ''}`
        );
        printValue('#print-ticket-contact', ticket.contact_number || '—');
        printValue('#print-ticket-submitter', ticket.submitted_by_name || (user?.full_name || 'Department Staff'));
        const deptDisplay = [ticket.department_name, ticket.sub_department_name, ticket.branch_name].filter(Boolean).join(' · ') || (user?.department_name || 'Operating Facility');
        printValue('#print-ticket-department', deptDisplay);
        printValue('#print-ticket-technician', ticket.assigned_technician_name || 'Pending assignment');
        printValue('#print-ticket-technician-contact', ticket.assigned_technician_contact || '—');
        printValue('#print-ticket-assigned', ticket.assigned_at ? (window.formatDateTime ? window.formatDateTime(ticket.assigned_at) : ticket.assigned_at) : 'Not yet assigned');
        printValue('#print-ticket-handling', ticket.assigned_technician_name ? 'Designated Technical Officer' : 'Queued for Assignment');
        printValue('#print-ticket-reason', ticket.problem_name || ticket.manual_problem_description || 'ICT problem');
        printValue('#print-ticket-description', ticket.problem_details || 'No detailed problem description provided.');
        
        const isResolved = Boolean(ticket.status === 'resolved' || ticket.status === 'closed' || ticket.resolution_summary);
        printValue('#print-ticket-resolution-status', isResolved ? `Resolved (${ticket.status})` : 'Pending technician resolution');
        printValue('#print-ticket-resolution-notes', ticket.resolution_summary || (isResolved ? 'Issue resolved and verified working.' : 'No technical resolution recorded yet. Work or diagnostics pending.'));
        
        // Equipment Transport & Workshop Handover Details on Print Sheet
        const handovers = Array.isArray(ticket.handovers) ? ticket.handovers : [];
        const latestH = handovers.length > 0 ? handovers[handovers.length - 1] : (ticket.latest_handover || null);
        const handoverCard = document.querySelector('#print-ticket-handover-card');
        if (handoverCard) {
            const hasHandover = Boolean(latestH || ['handover_requested', 'device_in_transit', 'device_received', 'ready_to_collect'].includes(ticket.status));
            if (hasHandover) {
                handoverCard.style.display = 'block';
                printValue('#print-ticket-destination', latestH?.expected_recipient_name || 'SLR Central ICT Workshop, GMR Office ICT Branch');
                printValue('#print-ticket-carrier', latestH?.carrier_name || 'Pending Carrier Assignment');
                printValue('#print-ticket-carrier-contact', latestH?.carrier_contact || '—');
                printValue('#print-ticket-dispatched-date', latestH?.dispatched_at ? (window.formatDateTime ? window.formatDateTime(latestH.dispatched_at) : latestH.dispatched_at) : (latestH?.handover_at ? (window.formatDateTime ? window.formatDateTime(latestH.handover_at) : latestH.handover_at) : 'Pending Dispatch'));
                printValue('#print-ticket-workshop-status', reviewStatusLabel(ticket));
                printValue('#print-ticket-received-by', latestH?.received_by_name || 'Pending Workshop Arrival');
                printValue('#print-ticket-received-date', latestH?.received_confirmed_at ? (window.formatDateTime ? window.formatDateTime(latestH.received_confirmed_at) : latestH.received_confirmed_at) : '—');
                printValue('#print-ticket-transport-notes', latestH?.notes || 'Hardware for workshop bench repair');
            } else {
                handoverCard.style.display = 'none';
            }
        }

        printValue('#print-ticket-generated-date', new Date().toLocaleString());
        printValue('#print-ticket-sign-worker', latestH?.handed_over_by_name || ticket.affected_worker_name || ticket.submitted_by_name || (user?.full_name || 'Authorized Staff'));
        printValue('#print-ticket-sign-tech', latestH?.received_by_name || ticket.assigned_technician_name || 'Central ICT Desk');

        if (ticket.department_review_reason) {
            ticketDetailExtra.append(
                textElement('h3', '', 'AO/BO review reason'),
                textElement('p', 'event-reason', ticket.department_review_reason)
            );
        }
        if (ticket.attachments && ticket.attachments.length > 0) {
            ticketDetailAttachments.append(textElement('h3', '', 'Attachments'));
            const files = document.createElement('div');
            files.className = 'ticket-files';
            ticket.attachments.forEach((attachment) => {
                const link = document.createElement('a');
                link.href = window.api.baseUrl + `attachments?id=${encodeURIComponent(attachment.attachment_id)}`;
                link.textContent = attachment.file_name;
                link.target = '_blank';
                link.rel = 'noopener';
                files.append(link);
            });
            ticketDetailAttachments.append(files);
        }
        if (ticket.events && ticket.events.length > 0) {
            ticketDetailHistory.append(
                textElement('h3', '', `Ticket history (${ticket.events.length})`)
            );
            const events = document.createElement('ol');
            events.className = 'event-list';
            ticket.events.forEach((event) => {
                const item = document.createElement('li');
                item.append(
                    textElement('strong', '', event.event_details || event.event_type.replaceAll('_', ' ')),
                    textElement('small', '', `${event.actor_name || 'System'} · ${new Date(event.occurred_at.replace(' ', 'T')).toLocaleString()}`)
                );
                if (event.reason) item.append(textElement('p', 'event-reason', `Reason: ${event.reason}`));
                events.append(item);
            });
            ticketDetailHistory.append(events);
        }

        if (ticket.status === 'resolved') {
            const reviewButton = textElement('button', 'btn btn--primary', 'Review resolution');
            reviewButton.type = 'button';
            reviewButton.addEventListener('click', () => openResolutionReview(ticket));
            ticketDetailActions.append(reviewButton);
        }
        if (canManageTicket(ticket)) {
            ticketDetailActions.append(
                createTicketActionButton('edit', ticket, () => {
                    ticketDetailDialog.close();
                    viewedTicket = null;
                    editTicket(ticket);
                }),
                createTicketActionButton('delete', ticket, () => deleteTicket(ticket))
            );
        }
        ticketDetailDialog.showModal();
    }

    function renderTickets(tickets, append = false) {
        if (!append) ticketList.replaceChildren();
        if (tickets.length === 0 && !append) {
            const row = document.createElement('tr');
            const cell = textElement('td', 'empty-state', 'No tickets found.');
            cell.colSpan = 6;
            row.append(cell);
            ticketList.append(row);
            return;
        }

        tickets.forEach((ticket) => {
            const row = document.createElement('tr');
            row.dataset.ticketId = String(ticket.ticket_id);
            row.append(
                textElement('td', 'ticket-table-number', ticket.ticket_number),
                textElement('td', '', ticket.problem_name || ticket.manual_problem_description || 'ICT problem'),
                textElement('td', '', ticket.affected_worker_name || '—'),
                textElement('td', '', `${ticket.type_name || 'Asset'} · ${ticket.serial_number || '—'}${ticket.model ? ` · ${ticket.model}` : ''}`)
            );
            const statusCell = document.createElement('td');
            statusCell.append(textElement('span', `status-badge status-${ticket.status}`, reviewStatusLabel(ticket)));
            row.append(statusCell);
            const actions = document.createElement('td');
            const viewButton = textElement('button', 'secondary-button compact-button', 'View');
            viewButton.type = 'button';
            viewButton.addEventListener('click', () => openTicketDetails(ticket));
            actions.append(viewButton);
            row.append(actions);
            ticketList.append(row);
        });
    }

    async function loadTickets(append = false) {
        const moreButton = document.querySelector('#subject-load-more-tickets');
        if (!append) {
            ticketState.offset = 0;
            const row = document.createElement('tr');
            const cell = textElement('td', 'small-muted', 'Loading…');
            cell.colSpan = 6;
            row.append(cell);
            ticketList.replaceChildren(row);
        } else {
            moreButton.disabled = true;
            moreButton.textContent = 'Loading…';
        }
        try {
            const result = await window.api.get('tickets', {
                limit: 50,
                offset: ticketState.offset,
                search_column: ticketState.searchTerm ? ticketState.searchColumn : '',
                search: ticketState.searchTerm,
            });
            renderTickets(result.tickets, append);
            ticketState.offset += result.tickets.length;
            moreButton.hidden = !result.has_more;
        } catch (error) {
            if (!append) ticketList.replaceChildren();
            const row = document.createElement('tr');
            const cell = textElement('td', 'form-message', error.message);
            cell.colSpan = 6;
            row.append(cell);
            ticketList.append(row);
            moreButton.hidden = true;
        } finally {
            moreButton.disabled = false;
            moreButton.textContent = 'Load more tickets';
        }
    }

    async function focusTicketFromQuery() {
        const ticketId = Number(new URLSearchParams(window.location.search).get('ticket_id'));
        if (!Number.isSafeInteger(ticketId) || ticketId <= 0) return;

        switchView('track-tickets');
        let target = ticketList.querySelector(`[data-ticket-id="${ticketId}"]`);
        if (!target) {
            try {
                const result = await window.api.get('tickets', { ticket_id: ticketId, limit: 1 });
                const ticket = result.tickets && result.tickets[0];
                if (ticket) {
                    renderTickets([ticket], true);
                    target = ticketList.querySelector(`[data-ticket-id="${ticketId}"]`);
                }
            } catch (error) {
                setMessage(`Unable to open the requested ticket: ${error.message}`);
                return;
            }
        }

        if (!target) {
            setMessage('That ticket is not available to your account.');
            return;
        }
        target.classList.add('notification-target');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.setTimeout(() => target.classList.remove('notification-target'), 2500);
    }

    document.querySelectorAll('#subject-sidebar-nav [data-view]').forEach((button) => {
        button.addEventListener('click', () => switchView(button.dataset.view));
    });
    document.querySelector('#subject-refresh-tickets').addEventListener('click', loadTickets);
    document.querySelector('#subject-search-tickets').addEventListener('click', () => {
        ticketState.searchColumn = document.querySelector('#subject-ticket-search-column').value;
        ticketState.searchTerm = document.querySelector('#subject-ticket-search-term').value.trim();
        loadTickets();
    });
    document.querySelector('#subject-clear-ticket-search').addEventListener('click', () => {
        document.querySelector('#subject-ticket-search-term').value = '';
        ticketState.searchTerm = '';
        loadTickets();
    });
    document.querySelector('#subject-ticket-search-term').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            document.querySelector('#subject-search-tickets').click();
        }
    });
    document.querySelector('#subject-load-more-tickets').addEventListener('click', () => loadTickets(true));

    const newTicketBtn = document.querySelector('#subject-new-ticket-btn');
    if (newTicketBtn) {
        newTicketBtn.addEventListener('click', () => switchView('create-ticket'));
    }

    const statusExplainerDialog = document.querySelector('#subject-status-explainer-dialog');
    const statusExplainerBtn = document.querySelector('#subject-status-explainer-btn');
    const closeStatusExplainerBtn = document.querySelector('#subject-close-status-explainer');
    if (statusExplainerBtn && statusExplainerDialog) {
        statusExplainerBtn.addEventListener('click', () => statusExplainerDialog.showModal());
    }
    if (closeStatusExplainerBtn && statusExplainerDialog) {
        closeStatusExplainerBtn.addEventListener('click', () => statusExplainerDialog.close());
    }

    const commentForm = document.querySelector('#subject-comment-form');
    const commentInput = document.querySelector('#subject-comment-input');
    if (commentForm && commentInput) {
        commentForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!viewedTicket) return;
            const text = commentInput.value.trim();
            if (!text) return;
            const submitBtn = document.querySelector('#subject-comment-submit-btn');
            submitBtn.disabled = true;
            try {
                await window.api.post('tickets/comment', {
                    ticket_id: viewedTicket.ticket_id,
                    comment: text,
                });
                commentInput.value = '';
                if (window.toast) window.toast('Note posted successfully.', 'success');
                if (!viewedTicket.events) viewedTicket.events = [];
                viewedTicket.events.push({
                    event_details: text,
                    event_type: 'comment_added',
                    actor_name: user.full_name || 'Subject',
                    occurred_at: new Date().toISOString(),
                });
                ticketDetailHistory.replaceChildren();
                ticketDetailHistory.append(textElement('h3', '', `Ticket history (${viewedTicket.events.length})`));
                const events = document.createElement('ol');
                events.className = 'event-list';
                viewedTicket.events.forEach((event) => {
                    const item = document.createElement('li');
                    item.append(
                        textElement('strong', '', event.event_details || event.event_type.replaceAll('_', ' ')),
                        textElement('small', '', `${event.actor_name || 'System'} · ${new Date((event.occurred_at || '').replace(' ', 'T')).toLocaleString()}`)
                    );
                    events.append(item);
                });
                ticketDetailHistory.append(events);
            } catch (err) {
                if (window.toast) window.toast(err.message, 'danger');
                else setMessage(err.message);
            } finally {
                submitBtn.disabled = false;
            }
        });
    }
    deviceTypeSelect.addEventListener('change', () => {
        assetSerialSelect.value = '';
        assetId.value = '';
        updateAssetSerialOptions();
        problemSelect.value = '';
        renderSubjectProblemOptions();
    });
    assetSerialSelect.addEventListener('input', () => {
        assetId.value = '';
        assetSerialSelect.setCustomValidity('Choose a matching serial number.');
        renderSubjectAssetResults(assetSerialSelect.value);
    });
    assetSerialSelect.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeSubjectAssetResults();
        } else if (event.key === 'ArrowDown' && !assetResults.hidden) {
            const firstOption = assetResults.querySelector('[role="option"]');
            if (firstOption) {
                event.preventDefault();
                firstOption.focus();
            }
        } else if (event.key === 'Enter' && !assetResults.hidden) {
            const firstOption = assetResults.querySelector('[role="option"]');
            if (firstOption) {
                event.preventDefault();
                firstOption.click();
            }
        }
    });
    assetSearchWrap.addEventListener('focusout', (event) => {
        if (!assetSearchWrap.contains(event.relatedTarget)) closeSubjectAssetResults();
    });
    document.querySelector('#subject-cancel-review').addEventListener('click', () => reviewDialog.close());
    document.querySelector('#subject-print-ticket-btn')?.addEventListener('click', () => {
        if (!viewedTicket) return;
        const genDateEl = document.querySelector('#print-ticket-generated-date');
        if (genDateEl) genDateEl.textContent = new Date().toLocaleString();
        document.body.classList.add('printing-ticket-summary');
        window.print();
    });
    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-ticket-summary');
    });
    document.querySelector('#subject-close-ticket-detail').addEventListener('click', () => {
        ticketDetailDialog.close();
        viewedTicket = null;
    });
    document.querySelector('#subject-accept-resolution').addEventListener('click', () => sendResolutionReview('accept'));
    document.querySelector('#subject-cancel-ticket-edit').addEventListener('click', cancelTicketEdit);
    assetRegistrationType.addEventListener('change', updateAssetRegistrationTypeFields);
    assetRegistrationForm.addEventListener('submit', registerSubjectAsset);
    [
        '#subject-register-asset-purchasing-date',
        '#subject-register-asset-branch-received-date',
        '#subject-register-asset-warranty-value',
        '#subject-register-asset-warranty-unit',
    ].forEach((selector) => {
        const el = document.querySelector(selector);
        if (el) {
            el.addEventListener('input', updateSubjectRegisterWarrantyPreview);
            el.addEventListener('change', updateSubjectRegisterWarrantyPreview);
        }
    });
    problemSelect.addEventListener('change', () => {
        updateSubjectProblemSource();
    });
    document.querySelector('#subject-review-form').addEventListener('submit', (event) => {
        event.preventDefault();
        const reason = document.querySelector('#subject-reopen-reason').value.trim();
        if (!reason) {
            reviewMessage.textContent = 'Enter a reason before reopening the ticket.';
            return;
        }
        sendResolutionReview('reopen', reason);
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        setMessage('');
        if (!assetId.value) {
            setMessage('Select a device type and matching serial number before submitting the ticket.');
            (deviceTypeSelect.value ? assetSerialSelect : deviceTypeSelect).focus();
            return;
        }
        if (!form.reportValidity()) return;

        const button = document.querySelector('#subject-submit-ticket');
        const wasEditing = editingTicketId !== null;
        button.disabled = true;
        try {
            if (!wasEditing) {
                const selectedOptionText = (select) =>
                    select.options[select.selectedIndex]?.textContent.trim() || '';
                const isOther = problemSelect.value === 'other';
                const attachmentNames = Array.from(document.querySelector('#subject-ticket-attachments')?.files || [])
                    .map((file) => file.name);
                const confirmed = await window.SLRTicketSubmissionConfirmation.confirm([
                    { label: 'Device type', value: selectedOptionText(deviceTypeSelect) },
                    { label: 'Serial number', value: assetSerialSelect?.value?.trim() || '' },
                    { label: 'Problem / issue category', value: selectedOptionText(problemSelect) },
                    ...(isOther
                        ? [{ label: 'Other category', value: manualProblemInput?.value?.trim() || '' }]
                        : []),
                    { label: 'Issue description', value: document.querySelector('#subject-problem-details')?.value?.trim() || '', wide: true },
                    { label: 'Priority', value: selectedOptionText(ticketPrioritySelect) },
                    { label: 'Reporter Name', value: document.querySelector('#subject-worker-name')?.value?.trim() || '' },
                    { label: 'Employee number', value: document.querySelector('#subject-worker-number')?.value?.trim() || 'Not provided' },
                    { label: 'Branch contact number', value: ticketContactNumberInput?.value?.trim() || '' },
                    { label: 'Attachments', value: attachmentNames.join(', ') || 'None', wide: true },
                ], 'Confirm and Submit for AO/BO Review');
                if (!confirmed) return;
            }

            const formData = new FormData(form);
            const isOther = problemSelect.value === 'other';
            formData.set('problem_source', isOther ? 'manual' : 'common');
            if (isOther) {
                formData.delete('common_problem_id');
            } else {
                formData.delete('manual_problem_description');
            }
            const route = editingTicketId ? 'tickets/update' : 'tickets';
            if (editingTicketId) formData.set('ticket_id', String(editingTicketId));
            const result = await window.api.postForm(route, formData);
            cancelTicketEdit();
            await loadTickets();
            setMessage(wasEditing
                ? `Ticket ${result.ticket_number} was updated.`
                : `Ticket ${result.ticket_number} was sent to your department AO/BO for review.`, true);
        } catch (error) {
            setMessage(error.message);
        } finally {
            button.disabled = false;
        }
    });
    document.querySelector('#subject-worker-name').value = '';

    function updateSubjectRegisterWarrantyPreview() {
        const display = document.querySelector('#subject-register-asset-warranty-display');
        if (!display) return;
        const purchasingDate = document.querySelector('#subject-register-asset-purchasing-date')?.value || '';
        const branchReceivedDate = document.querySelector('#subject-register-asset-branch-received-date')?.value || '';
        const periodValue = document.querySelector('#subject-register-asset-warranty-value')?.value || '';
        const periodUnit = document.querySelector('#subject-register-asset-warranty-unit')?.value || 'years';
        display.value = computeWarrantyExpiryDate(purchasingDate, branchReceivedDate, periodValue, periodUnit) || 'N/A';
    }

    window.addEventListener('hashchange', () => {
        const view = window.location.hash.slice(1);
        switchView(view, false);
    });
    const initialHash = window.location.hash.slice(1);
    if (initialHash) {
        switchView(initialHash, false);
    }

    await Promise.all([loadTicketAssets(), loadAssetRegistrationTypes(), loadCommonProblems(), loadTickets()]);
    await focusTicketFromQuery();
});
