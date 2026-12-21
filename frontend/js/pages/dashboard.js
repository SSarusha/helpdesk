/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * AO/BO Support Desk Page Controller
 */

'use strict';

document.addEventListener('DOMContentLoaded', async () => {
    // Enforce authentication guard
    const user = await window.auth.requireUser('SYSTEM_USER');
    if (!user) return;

    // Bind layout & user details
    window.layout.bindUserMeta(user);
    window.layout.bindProfile(user);
    window.layout.bindLogout();

    const ticketPrioritySelect = document.querySelector('#ticket-priority');

    const sidebarNav = document.querySelector('#ao-bo-sidebar-nav');
    const sidebarButtons = sidebarNav ? Array.from(sidebarNav.querySelectorAll('[data-view]')) : [];
    const viewPanels = Array.from(document.querySelectorAll('[data-view-panel]'));
    const allowedViews = new Set(sidebarButtons.map((button) => button.dataset.view));

    function populateSubjectOrgFields() {
        const branchLabel = user && user.parent_unit_name
            ? `${user.parent_unit_name} / ${user.organization_unit || user.unit_name}`
            : ((user && (user.organization_unit || user.unit_name)) || 'Your Branch');

        const subjectAssignedBranch = document.querySelector('#subject-assigned-branch');
        if (subjectAssignedBranch) {
            subjectAssignedBranch.value = branchLabel;
        }

        const editSubjectOrgUnit = document.querySelector('#edit-subject-org-unit');
        if (editSubjectOrgUnit) {
            editSubjectOrgUnit.value = branchLabel;
        }
    }

    function switchView(viewName, updateHash = true) {
        const targetView = allowedViews.has(viewName) ? viewName : 'unit-tickets';

        viewPanels.forEach((panel) => {
            const isActive = panel.dataset.viewPanel === targetView;
            panel.hidden = !isActive;
            panel.classList.toggle('active', isActive);
        });

        sidebarButtons.forEach((button) => {
            const isActive = button.dataset.view === targetView;
            button.classList.toggle('active', isActive);
            if (isActive) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
        });
        if (sidebarNav) {
            const activeLabel = sidebarNav.querySelector(
                `[data-view="${targetView}"] span:not(.nav-badge-pill):not(.nav-badge)`
            );
            const title = document.querySelector('#topbar-active-title');
            if (activeLabel && title) title.textContent = activeLabel.textContent.trim();
        }

        if (targetView === 'user-management') {
            loadSubjectAccounts().catch((error) => {
                const count = document.querySelector('#subject-account-count');
                if (count) count.textContent = error.message;
            });
        }

        if (targetView === 'create-subject') {
            populateSubjectOrgFields();
        }

        if (updateHash && window.location.hash.slice(1) !== targetView) {
            history.replaceState(null, '', `#${targetView}`);
        }
    }

    if (sidebarNav) {
        sidebarNav.addEventListener('click', (event) => {
            const button = event.target.closest('[data-view]');
            if (!button || !sidebarNav.contains(button)) return;
            switchView(button.dataset.view);
            if (button.dataset.view === 'user-management') {
                loadSubjectAccounts().catch((error) => {
                    const count = document.querySelector('#subject-account-count');
                    if (count) count.textContent = error.message;
                });
            }
        });

        window.addEventListener('hashchange', () => {
            const view = window.location.hash.slice(1);
            switchView(view, false);
            if (view === 'pending-review') openPendingReviews();
        });
        switchView(window.location.hash.slice(1) || 'unit-tickets', false);
    }

    const state = {
        selectedTicket: null,
        ticketAssets: [],
        commonProblems: [],
        departmentAssetOffset: 0,
        departmentAssetSearch: '',
        departmentAssets: [],
        departmentTransferType: 'permanent',
        departmentTransferDirection: 'from',
        editingAssetId: null,
        subjectAccountsLoaded: false,
        subjectAccountsLoading: false,
        subjectAccounts: [],
        ticketOffset: 0,
        ticketFilter: 'all',
        ticketSearchColumn: 'ticket_number',
        ticketSearchTerm: '',
        pendingReviewOffset: 0,
        pendingReviewLoadPromise: null,
    };

    const globalMessage = document.querySelector('#global-message');
    const ticketDeviceType = document.querySelector('#ticket-device-type');
    const ticketAssetSerial = document.querySelector('#ticket-asset-serial');
    const ticketAssetResults = document.querySelector('#ticket-asset-results');
    const ticketAssetSearchWrap = document.querySelector('#ticket-asset-search-wrap');
    const ticketAssetId = document.querySelector('#asset-id');
    const ticketAssetLoadMessage = document.querySelector('#ticket-asset-load-message');
    const ticketAssetConfirmation = new window.SLRAssetConfirmation(
        document.querySelector('#ticket-asset-confirm-dialog'),
        async (assetId) => {
            const result = await window.api.get('assets/detail', { id: assetId });
            return result.asset;
        },
        (asset) => {
            ticketAssetId.value = String(asset.asset_id);
            ticketAssetSerial.setCustomValidity('');
        },
        () => {
            ticketAssetSerial.value = '';
            ticketAssetId.value = '';
            ticketAssetSerial.setCustomValidity('Choose a matching serial number.');
            closeTicketAssetResults();
            ticketAssetSerial.focus();
        }
    );
    const departmentAssetList = document.querySelector('#department-asset-list');
    const departmentAssetCount = document.querySelector('#department-asset-count');
    const departmentAssetInventorySection = document.querySelector('#department-assets .inventory-section-card');
    const departmentAssetPrintBody = document.querySelector('#department-assets-print-body');
    const departmentAssetPrintMeta = document.querySelector('#department-assets-print-meta');
    const departmentAssetTransfersPanel = document.querySelector('#department-asset-transfers-panel');
    const departmentAssetTransfersList = document.querySelector('#department-asset-transfers-list');
    const departmentAssetTransfersTitle = document.querySelector('#department-asset-transfers-title');
    const departmentAssetTransfersMessage = document.querySelector('#department-asset-transfers-message');
    const departmentAssetDetailDialog = document.querySelector('#department-asset-detail-dialog');
    const editDepartmentAssetDetailButton = document.querySelector('#edit-department-asset-detail');
    const deleteDepartmentAssetDetailButton = document.querySelector('#delete-department-asset-detail');
    const transferDepartmentAssetButton = document.querySelector('#transfer-department-asset');
    const returnDepartmentAssetButton = document.querySelector('#return-department-asset');
    let departmentAssetDetailRequest = 0;
    let departmentAssetDetailAsset = null;
    const ticketList = document.querySelector('#ticket-list');
    const departmentReviewList = document.querySelector('#department-review-list');
    const ticketForm = document.querySelector('#ticket-form');
    let editingTicketId = null;
    const ticketDetailDialog = document.querySelector('#ticket-detail-dialog');
    const ticketDetailBody = ticketDetailDialog.querySelector('.dialog-body');
    const printTicketSummaryButton = document.querySelector('#print-ticket-summary');
    const ticketDetailReviewButton = document.querySelector('#review-ticket-detail');
    const ticketDetailDepartmentRejectButton = document.querySelector('#ticket-detail-department-reject');
    const ticketDetailDepartmentAcceptButton = document.querySelector('#ticket-detail-department-accept');
    const reviewDialog = document.querySelector('#review-dialog');
    const departmentRejectDialog = document.querySelector('#department-reject-dialog');
    const departmentRejectForm = document.querySelector('#department-reject-form');
    const departmentRejectTicketInfo = document.querySelector('#department-reject-ticket-info');
    const departmentRejectReason = document.querySelector('#department-reject-reason');
    const departmentRejectMessage = document.querySelector('#department-reject-message');
    const confirmDepartmentReject = document.querySelector('#confirm-department-reject');
    let departmentRejectTicketId = null;
    const reviewMessage = document.querySelector('#review-message');
    const scannerDialog = document.querySelector('#scanner-dialog');
    const scannerVideo = document.querySelector('#scanner-video');
    const scannerMessage = document.querySelector('#scanner-message');

    function setGlobalMessage(text, isSuccess = false) {
        if (!globalMessage) return;
        globalMessage.textContent = text;
        globalMessage.classList.toggle('success-message', isSuccess);
        if (text && window.toast) {
            window.toast(text, isSuccess ? 'success' : 'danger');
        }
    }

    function addOption(select, value, label) {
        const option = document.createElement('option');
        option.value = String(value);
        option.textContent = label;
        select.append(option);
    }

    function createTextElement(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        el.textContent = text;
        return el;
    }

    function getAssetConditionLabel(asset) {
        if (Number(asset.has_open_ticket) === 1) return 'Under repair';
        const condition = String(asset.current_condition || 'unknown');
        return condition === 'faulty' ? 'Not Working' : condition.replaceAll('_', ' ');
    }

    function getAssetConditionClass(asset) {
        return Number(asset.has_open_ticket) === 1
            ? 'condition-under-repair'
            : `condition-${String(asset.current_condition || 'unknown')}`;
    }

    function getWarrantyStatus(expiryDate) {
        if (!expiryDate) return 'Not recorded';
        const today = new Date();
        const todayLocal = new Date(today.getTime() - today.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        return String(expiryDate).slice(0, 10) >= todayLocal ? 'Within warranty' : 'Out of warranty';
    }

    function renderAssetDetailList(target, items, renderItem, emptyMessage) {
        target.replaceChildren();
        if (!items.length) {
            target.append(createTextElement('li', 'small-muted', emptyMessage));
            return;
        }
        items.forEach((item) => target.append(renderItem(item)));
    }

    async function viewDepartmentAsset(asset) {
        const requestId = ++departmentAssetDetailRequest;
        departmentAssetDetailAsset = asset;
        [editDepartmentAssetDetailButton, deleteDepartmentAssetDetailButton].forEach((button) => {
            button.disabled = true;
        });
        const title = document.querySelector('#department-asset-detail-title');
        const subtitle = document.querySelector('#department-asset-detail-subtitle');
        const conditionBadge = document.querySelector('#department-asset-detail-condition');
        const lifecycleBadge = document.querySelector('#department-asset-detail-lifecycle');
        const message = document.querySelector('#department-asset-detail-message');
        const fields = document.querySelector('#department-asset-detail-fields');
        const repairHistoryEl = document.querySelector('#department-asset-repair-history');
        const repairCountEl = document.querySelector('#department-asset-repair-count');
        title.textContent = `Asset ${asset.serial_number}`;
        subtitle.textContent = [asset.type_name, asset.manufacturer, asset.model].filter(Boolean).join(' · ');
        conditionBadge.textContent = '';
        lifecycleBadge.textContent = '';
        message.textContent = 'Loading asset details…';
        fields.replaceChildren();
        if (repairHistoryEl) repairHistoryEl.replaceChildren();
        if (repairCountEl) repairCountEl.textContent = '0';
        [editDepartmentAssetDetailButton, deleteDepartmentAssetDetailButton, transferDepartmentAssetButton]
            .forEach((button) => { button.disabled = true; });
        returnDepartmentAssetButton.hidden = true;
        departmentAssetDetailDialog.showModal();

        try {
            const detail = await window.api.get('assets/detail', { id: asset.asset_id });
            if (requestId !== departmentAssetDetailRequest) return;
            const record = detail.asset;
            departmentAssetDetailAsset = { ...asset, ...record };
            const transferResult = await window.api.get('assets/transfers', { asset_id: asset.asset_id });
            if (requestId !== departmentAssetDetailRequest) return;
            const activeTransfer = transferResult.active_transfer || null;
            const isOwner = Number(record.home_org_unit_id) === Number(user.org_unit_id);
            departmentAssetDetailAsset = {
                ...departmentAssetDetailAsset,
                active_transfer_id: activeTransfer ? Number(activeTransfer.asset_transfer_id) : null,
            };
            const assetCondition = {
                ...record,
                has_open_ticket: Number(asset.has_open_ticket),
            };
            const condition = getAssetConditionLabel(assetCondition);
            title.textContent = `Asset ${record.serial_number}`;
            subtitle.textContent = [record.type_name, record.manufacturer, record.model].filter(Boolean).join(' · ');
            conditionBadge.textContent = condition;
            conditionBadge.className = `condition-chip ${getAssetConditionClass(assetCondition)}`;
            const lifecycleLabels = {
                in_service: 'On-Site',
                under_repair: 'In Workshop',
                in_storage: 'In Storage',
                retired: 'Retired',
            };
            const lifecycleKey = String(record.lifecycle_status || 'unknown').toLowerCase();
            const lifecycleDisplay = lifecycleLabels[lifecycleKey] || lifecycleKey.replaceAll('_', ' ');
            lifecycleBadge.textContent = lifecycleDisplay;
            lifecycleBadge.className = `asset-status-chip status-${lifecycleKey.replaceAll('_', '-')}`;
            editDepartmentAssetDetailButton.disabled = !isOwner;
            deleteDepartmentAssetDetailButton.disabled = !isOwner || Boolean(activeTransfer);
            transferDepartmentAssetButton.disabled = !isOwner || Boolean(activeTransfer);
            returnDepartmentAssetButton.hidden = !activeTransfer;
            const warrantyExpiry = record.warranty_expiry_date ? String(record.warranty_expiry_date).slice(0, 10) : '';
            const typeKey = `${record.type_code || ''} ${record.type_name || ''}`.toLowerCase();
            const isComputer = /pc|desktop|laptop|notebook|workstation|computer|server/.test(typeKey)
                || Boolean(record.ram_gb || record.processor_type || record.processor_generation || record.storage_type);
            const isPrinter = /printer|mfp|multifunction/.test(typeKey)
                || Boolean(record.printer_color_mode || (record.printer_duplex !== null && record.printer_duplex !== undefined));
            const processorDisplay = [
                record.processor_type ? String(record.processor_type).replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : '',
                record.processor_generation || '',
            ].filter(Boolean).join(' · ');

            const values = [
                ['Asset type', record.type_name],
                ['Serial number', record.serial_number],
                ['Manufacturer', record.manufacturer],
                ['Model', record.model],
                ['Description', record.description],
                ...(isComputer ? [
                    ['RAM', record.ram_gb ? `${record.ram_gb} GB` : null],
                    ['Processor', processorDisplay || null],
                    ['Storage', record.storage_type ? String(record.storage_type).toUpperCase() : null],
                ] : []),
                ...(isPrinter ? [
                    ['Printer color mode', record.printer_color_mode ? String(record.printer_color_mode).replaceAll('_', ' ') : null],
                    ['Printer duplex', record.printer_duplex === null || record.printer_duplex === undefined ? null : (Number(record.printer_duplex) === 1 ? 'Yes' : 'No')],
                ] : []),
                ['Purchasing date', record.purchasing_date ? String(record.purchasing_date).slice(0, 10) : 'N/A'],
                ['Warranty period', formatWarrantyPeriod(record.warranty_period_months)],
                ['Branch received date', record.branch_received_date ? String(record.branch_received_date).slice(0, 10) : 'N/A'],
                ['Warranty expiry', warrantyExpiry || 'N/A'],
                ['Warranty', getWarrantyStatus(warrantyExpiry)],
                ['Remark / Acquisition source', record.acquisition_remark],
                ['Condition', getAssetConditionLabel(assetCondition)],
                ['Lifecycle', lifecycleDisplay],
                ['Transfer access', isOwner
                    ? 'Owned by this branch'
                    : `Temporary loan from another branch${activeTransfer && activeTransfer.due_date ? ` · Due ${activeTransfer.due_date}` : ''}`],
                ['Home unit', [record.home_parent_unit_name, record.home_unit_name].filter(Boolean).join(' · ')],
                ['Current location', [record.location_parent_unit_name, record.current_location_name].filter(Boolean).join(' · ')],
                ['Registered', record.registered_at],
                ['Registered by', record.registered_by_name],
                ['Last updated', record.updated_at],
            ];
            values.forEach(([label, value]) => {
                fields.append(
                    createTextElement('dt', '', label),
                    createTextElement('dd', '', value === null || value === undefined || value === '' ? '—' : String(value))
                );
            });
            const repairHistory = Array.isArray(detail.repair_history) ? detail.repair_history : [];
            if (repairCountEl) repairCountEl.textContent = String(repairHistory.length);
            if (repairHistoryEl) {
                repairHistoryEl.replaceChildren();
                if (!repairHistory.length) {
                    repairHistoryEl.appendChild(createTextElement('p', 'small-muted', 'No repair or maintenance history recorded for this asset.'));
                } else {
                    repairHistory.forEach((item) => {
                        const card = document.createElement('article');
                        card.className = 'repair-history-item';

                        const top = document.createElement('div');
                        top.className = 'repair-history-top';
                        const refText = `${item.entry_type === 'maintenance' ? 'Maintenance' : 'Ticket'} ${item.reference_number || ''}`.trim();
                        top.appendChild(createTextElement('strong', 'repair-history-ref', refText));
                        const dateStr = item.resolved_date
                            ? `Resolved: ${String(item.resolved_date).slice(0, 10)}`
                            : (item.event_date ? String(item.event_date).slice(0, 10) : '—');
                        top.appendChild(createTextElement('span', 'repair-history-date', dateStr));
                        card.appendChild(top);

                        const issueRow = document.createElement('div');
                        issueRow.className = 'repair-history-issue';
                        issueRow.textContent = item.issue || 'Support / Maintenance';
                        if (item.technician_name) {
                            issueRow.textContent += ` · Tech: ${item.technician_name}`;
                        }
                        card.appendChild(issueRow);

                        if (item.problem_details) {
                            card.appendChild(createTextElement('p', 'repair-history-details', item.problem_details));
                        }
                        if (item.resolution_notes) {
                            card.appendChild(createTextElement('p', 'repair-history-notes', `Resolution notes: ${item.resolution_notes}`));
                        }

                        repairHistoryEl.appendChild(card);
                    });
                }
            }
            message.textContent = '';
        } catch (error) {
            if (requestId !== departmentAssetDetailRequest) return;
            message.textContent = error.message || 'Unable to retrieve asset details.';
        }
    }

    function selectAsset(asset, alreadyConfirmed = false) {
        ticketDeviceType.value = String(asset.asset_type_id);
        updateTicketSerialOptions();
        renderCommonProblemOptions();
        ticketAssetSerial.value = asset.serial_number || '';
        ticketAssetId.value = alreadyConfirmed ? String(asset.asset_id) : '';
        ticketAssetSerial.setCustomValidity(
            alreadyConfirmed ? '' : 'Confirm this asset before submitting the ticket.'
        );
        closeTicketAssetResults();
        if (!alreadyConfirmed) ticketAssetConfirmation.open(asset);
    }

    function updateTicketSerialOptions() {
        const typeId = ticketDeviceType.value;
        ticketAssetSerial.value = '';
        ticketAssetSerial.disabled = !typeId;
        ticketAssetSerial.placeholder = typeId
            ? 'Type a serial number to search'
            : 'Select a device type first';
        ticketAssetSerial.setCustomValidity('Choose a matching serial number.');
        ticketAssetId.value = '';
        closeTicketAssetResults();
    }

    function closeTicketAssetResults() {
        ticketAssetResults.hidden = true;
        ticketAssetSerial.setAttribute('aria-expanded', 'false');
    }

    function renderTicketAssetResults(query) {
        const normalizedQuery = query.trim().toLowerCase();
        ticketAssetResults.replaceChildren();
        if (!ticketDeviceType.value || !normalizedQuery) {
            closeTicketAssetResults();
            return;
        }

        const matchingAssets = state.ticketAssets
            .filter((asset) =>
                String(asset.asset_type_id) === ticketDeviceType.value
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
            ticketAssetResults.append(emptyMessage);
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
                ticketAssetResults.append(option);
            });
        }

        ticketAssetResults.hidden = false;
        ticketAssetSerial.setAttribute('aria-expanded', 'true');
    }

    async function loadAssets() {
        const selectedAssetId = ticketAssetId.value;
        ticketDeviceType.disabled = true;
        ticketAssetSerial.disabled = true;
        ticketAssetLoadMessage.textContent = 'Loading assets for your organizational unit…';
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
            state.ticketAssets = assets;
            const deviceTypes = new Map();
            assets.forEach((asset) => deviceTypes.set(String(asset.asset_type_id), asset.type_name));
            const selectedTypeId = ticketDeviceType.value;
            ticketDeviceType.replaceChildren();
            addOption(ticketDeviceType, '', 'Choose a device type');
            Array.from(deviceTypes.entries())
                .sort((left, right) => left[1].localeCompare(right[1]))
                .forEach(([typeId, typeName]) => addOption(ticketDeviceType, typeId, typeName));
            ticketDeviceType.value = deviceTypes.has(selectedTypeId) ? selectedTypeId : '';
            updateTicketSerialOptions();
            const previouslySelectedAsset = assets.find((asset) => String(asset.asset_id) === selectedAssetId);
            if (previouslySelectedAsset) selectAsset(previouslySelectedAsset, true);
            else {
                ticketAssetId.value = '';
                ticketAssetSerial.setCustomValidity('Choose a matching serial number.');
            }
            ticketAssetLoadMessage.textContent = assets.length
                ? ''
                : 'No registered assets are available in your organizational unit.';
        } catch (error) {
            state.ticketAssets = [];
            ticketDeviceType.replaceChildren();
            addOption(ticketDeviceType, '', 'Unable to load device types');
            ticketAssetResults.replaceChildren();
            ticketAssetSerial.value = '';
            ticketAssetSerial.placeholder = 'Unable to load serial numbers';
            closeTicketAssetResults();
            ticketAssetLoadMessage.textContent = `Unable to load assets: ${error.message}`;
            ticketAssetId.value = '';
        } finally {
            ticketDeviceType.disabled = false;
            ticketAssetSerial.disabled = !ticketDeviceType.value;
        }
    }

    function updateDepartmentAssetSelectionButtons() {
        const bar = document.querySelector('#department-asset-selection-bar');
        const countEl = document.querySelector('#department-asset-selection-count');
        const labelEl = document.querySelector('#department-asset-selection-label');
        const ungroupBtn = document.querySelector('#department-ungroup-assets-btn');
        const checked = Array.from(document.querySelectorAll('.dept-asset-select-cb:checked'));
        if (bar) bar.hidden = checked.length === 0;
        if (countEl) countEl.textContent = String(checked.length);
        if (labelEl) {
            const types = checked.slice(0, 3).map((cb) => {
                const found = state.departmentAssets.find((item) => Number(item.asset_id) === Number(cb.value));
                return found ? found.type_name : '';
            }).filter(Boolean);
            const suffix = checked.length > 3 ? ` +${checked.length - 3} more` : '';
            labelEl.textContent = types.length
                ? `device(s) selected (${types.join(', ')}${suffix})`
                : 'device(s) selected';
        }
        if (ungroupBtn) {
            const hasGrouped = checked.some((cb) => {
                const aid = Number(cb.value);
                const found = state.departmentAssets.find((item) => Number(item.asset_id) === aid);
                return Boolean(found && found.desk_group_id);
            });
            ungroupBtn.hidden = !hasGrouped;
        }
    }

    function renderDepartmentAssets() {
        departmentAssetList.replaceChildren();
        const selectAll = document.querySelector('#department-assets-select-all');
        if (selectAll) selectAll.checked = false;
        departmentAssetCount.textContent = state.departmentAssetSearch
            ? `${state.departmentAssets.length} matching asset${state.departmentAssets.length === 1 ? '' : 's'}`
            : `${state.departmentAssets.length} registered asset${state.departmentAssets.length === 1 ? '' : 's'}`;

        if (state.departmentAssets.length === 0) {
            const row = document.createElement('tr');
            row.append(createTextElement(
                'td',
                '',
                state.departmentAssetSearch
                    ? 'No matching assets found.'
                    : 'No assets are currently available in your department inventory.'
            ));
            row.firstElementChild.colSpan = 9;
            departmentAssetList.append(row);
        } else {
            state.departmentAssets.forEach((asset) => {
                const row = document.createElement('tr');
                const selectCell = document.createElement('td');
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.className = 'dept-asset-select-cb';
                cb.value = String(asset.asset_id);
                cb.setAttribute('aria-label', `Select ${asset.serial_number}`);
                cb.addEventListener('change', updateDepartmentAssetSelectionButtons);
                selectCell.append(cb);

                const typeCell = createTextElement('td', '', asset.type_name);
                if (Number(asset.is_temporary_borrowed) === 1) {
                    typeCell.append(createTextElement('span', 'asset-temporary-loan-label', 'Temporary loan'));
                }
                if (asset.desk_group_name) {
                    const deskBtn = window.AssetDeskGroupUI?.createDeskBadge
                        ? window.AssetDeskGroupUI.createDeskBadge(asset.desk_group_name, asset.desk_group_id, (gid) => {
                            window.AssetDeskGroupUI.openManageDeskGroupsModal({
                                focusGroupId: gid,
                                onChanged: async () => { await loadDepartmentAssets(state.departmentAssetSearch); },
                            });
                        })
                        : createTextElement('span', 'asset-temporary-loan-label', `Desk: ${asset.desk_group_name}`);
                    typeCell.append(document.createElement('br'), deskBtn);
                }
                const conditionCell = document.createElement('td');
                conditionCell.append(createTextElement(
                    'span',
                    `condition-chip ${getAssetConditionClass(asset)}`,
                    getAssetConditionLabel(asset)
                ));
                const warrantyStatus = getWarrantyStatus(asset.warranty_expiry_date);
                const warrantyClass = warrantyStatus === 'Within warranty'
                    ? 'warranty-within'
                    : (warrantyStatus === 'Out of warranty' ? 'warranty-out' : 'warranty-unrecorded');
                const warrantyCell = document.createElement('td');
                warrantyCell.append(createTextElement('span', `warranty-chip ${warrantyClass}`, warrantyStatus));
                const serialCell = createTextElement('td', 'asset-inventory-serial', asset.serial_number);
                row.append(
                    selectCell,
                    typeCell,
                    serialCell,
                    createTextElement('td', '', asset.manufacturer || '—'),
                    createTextElement('td', '', asset.model || '—'),
                    warrantyCell,
                    conditionCell,
                    createTextElement('td', '', asset.registered_at ? String(asset.registered_at).slice(0, 10) : '—')
                );
                serialCell.tabIndex = 0;
                serialCell.setAttribute('role', 'button');
                serialCell.setAttribute('aria-label', `Select asset serial number ${asset.serial_number}`);
                serialCell.addEventListener('click', () => selectAsset(asset));
                serialCell.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        selectAsset(asset);
                    }
                });
                const actions = document.createElement('td');
                const viewButton = createTextElement('button', 'secondary-button compact-button', 'View');
                viewButton.type = 'button';
                viewButton.addEventListener('click', () => viewDepartmentAsset(asset));
                actions.append(viewButton);
                row.append(actions);
                departmentAssetList.append(row);
            });
        }
        updateDepartmentAssetSelectionButtons();
    }

    async function loadDepartmentAssets(search = state.departmentAssetSearch, append = false) {
        const moreButton = document.querySelector('#load-more-department-assets');
        if (!append) {
            state.departmentAssetSearch = search;
            state.departmentAssetOffset = 0;
            state.departmentAssets = [];
            departmentAssetCount.textContent = '';
            departmentAssetList.replaceChildren();
            const row = document.createElement('tr');
            row.append(createTextElement('td', '', 'Loading department assets…'));
            row.firstElementChild.colSpan = 8;
            departmentAssetList.append(row);
        } else {
            moreButton.disabled = true;
            moreButton.textContent = 'Loading…';
        }

        try {
            const result = await window.api.get('assets', {
                limit: 100,
                offset: state.departmentAssetOffset,
                search: search || '',
                include_temporary: '1',
            });

            state.departmentAssets.push(...result.assets);
            renderDepartmentAssets();

            state.departmentAssetOffset += result.assets.length;
            moreButton.hidden = !result.has_more;
            moreButton.disabled = false;
            moreButton.textContent = 'Load more assets';
        } catch (error) {
            if (!append) departmentAssetList.replaceChildren();
            state.departmentAssets = [];
            departmentAssetCount.textContent = '';
            const row = document.createElement('tr');
            row.append(createTextElement('td', 'form-message', error.message));
            row.firstElementChild.colSpan = 8;
            departmentAssetList.append(row);
            moreButton.hidden = true;
            moreButton.disabled = false;
            moreButton.textContent = 'Load more assets';
        }
    }

    async function getAllDepartmentAssets(search) {
        const assets = [];
        let offset = 0;
        let hasMore = true;

        while (hasMore) {
            const result = await window.api.get('assets', {
                limit: 100,
                offset,
                search: search || '',
                include_temporary: '1',
            });
            if (!Array.isArray(result.assets)) {
                throw new Error('The asset list response was invalid.');
            }
            if (result.has_more && result.assets.length === 0) {
                throw new Error('Unable to continue loading assets for export.');
            }
            assets.push(...result.assets);
            offset += result.assets.length;
            hasMore = Boolean(result.has_more);
        }

        return assets;
    }

    function downloadDepartmentAssetsCsv(assets) {
        const headers = [
            'Asset ID',
            'Type',
            'Serial number',
            'Manufacturer',
            'Model',
            'Current location',
            'Condition',
            'Lifecycle status',
            'Warranty expiry',
            'Registered',
            'Temporary loan',
        ];
        const rows = assets.map((asset) => [
            asset.asset_id,
            asset.type_name,
            asset.serial_number,
            asset.manufacturer,
            asset.model,
            asset.current_location,
            getAssetConditionLabel(asset),
            asset.lifecycle_status,
            asset.warranty_expiry_date,
            asset.registered_at,
            Number(asset.is_temporary_borrowed) === 1 ? 'Yes' : 'No',
        ]);
        const csvValue = (value) => {
            let cell = value === null || value === undefined ? '' : String(value);
            if (/^[=+\-@\t\r]/.test(cell)) cell = `'${cell}`;
            cell = cell.replace(/"/g, '""');
            return /[",\r\n]/.test(cell) ? `"${cell}"` : cell;
        };
        const csvContent = '\uFEFF' + [headers, ...rows]
            .map((row) => row.map(csvValue).join(','))
            .join('\r\n');
        const url = URL.createObjectURL(new Blob([csvContent], { type: 'text/csv;charset=utf-8;' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = `slr_department_assets_${new Date().toISOString().slice(0, 10)}.csv`;
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    function printDepartmentAssets(assets) {
        if (!departmentAssetPrintBody || !departmentAssetPrintMeta) {
            throw new Error('The asset PDF report could not be prepared.');
        }

        departmentAssetPrintBody.replaceChildren();
        assets.forEach((asset) => {
            const row = document.createElement('tr');
            const typeName = `${asset.type_name || '—'}${Number(asset.is_temporary_borrowed) === 1 ? ' (Temporary loan)' : ''}`;
            [
                typeName,
                asset.serial_number || '—',
                asset.manufacturer || '—',
                asset.model || '—',
                asset.warranty_expiry_date || 'Not recorded',
                getAssetConditionLabel(asset),
                String(asset.lifecycle_status || '—').replaceAll('_', ' '),
                asset.registered_at ? String(asset.registered_at).slice(0, 10) : '—',
            ].forEach((value) => row.append(createTextElement('td', '', value)));
            departmentAssetPrintBody.append(row);
        });

        const unit = document.querySelector('#department-asset-unit')?.textContent.trim() || 'Your department';
        departmentAssetPrintMeta.textContent = `${unit} · ${assets.length} asset${assets.length === 1 ? '' : 's'} · Generated ${new Date().toLocaleString()}${state.departmentAssetSearch ? ` · Filter: ${state.departmentAssetSearch}` : ''}`;
        window.addEventListener('afterprint', () => {
            document.body.classList.remove('printing-department-assets');
        }, { once: true });
        document.body.classList.add('printing-department-assets');
        window.print();
    }

    async function exportDepartmentAssets(format) {
        const csvButton = document.querySelector('#export-department-assets-csv');
        const pdfButton = document.querySelector('#export-department-assets-pdf');
        [csvButton, pdfButton].forEach((button) => {
            button.disabled = true;
        });

        try {
            const assets = await getAllDepartmentAssets(state.departmentAssetSearch);
            if (!assets.length) {
                if (window.toast) window.toast('No assets are available to export.', 'warning');
                return;
            }

            if (format === 'csv') {
                downloadDepartmentAssetsCsv(assets);
                setGlobalMessage('Department assets exported as CSV.', true);
                return;
            }

            printDepartmentAssets(assets);
            setGlobalMessage('Choose Save as PDF in the print dialog to download the report.', true);
        } catch (error) {
            setGlobalMessage(error.message || 'Unable to export department assets.');
        } finally {
            [csvButton, pdfButton].forEach((button) => {
                button.disabled = false;
            });
        }
    }

    const navDeptAssetsBadge = document.querySelector('#nav-dept-assets-badge');
    const deptPermTransferBadge = document.querySelector('#dept-perm-transfer-badge');
    const deptTempTransferBadge = document.querySelector('#dept-temp-transfer-badge');

    function setTransferBadge(el, count) {
        if (!el) return;
        const n = Number(count) || 0;
        el.textContent = String(n);
        el.style.display = n > 0 ? 'inline-flex' : 'none';
    }

    async function loadDepartmentTransferBadges() {
        try {
            const [permRes, tempRes] = await Promise.all([
                window.api.get('assets/transfers/list', { transfer_type: 'permanent', direction: 'to' }),
                window.api.get('assets/transfers/list', { transfer_type: 'temporary', direction: 'to' }),
            ]);
            const permPending = (permRes.transfers || []).filter((t) => t.status === 'pending_receipt').length;
            const tempPending = (tempRes.transfers || []).filter((t) => t.status === 'pending_receipt').length;
            setTransferBadge(deptPermTransferBadge, permPending);
            setTransferBadge(deptTempTransferBadge, tempPending);
            setTransferBadge(navDeptAssetsBadge, permPending + tempPending);
        } catch (ignored) {
        }
    }

    async function loadDepartmentAssetTransfers(type, direction = state.departmentTransferDirection) {
        state.departmentTransferType = type;
        state.departmentTransferDirection = direction;
        departmentAssetInventorySection.hidden = true;
        departmentAssetTransfersPanel.hidden = false;
        const permBtn = document.querySelector('#show-department-permanent-transfers');
        const tempBtn = document.querySelector('#show-department-temporary-transfers');
        if (permBtn) {
            permBtn.classList.toggle('is-active', type === 'permanent');
            permBtn.setAttribute('aria-pressed', String(type === 'permanent'));
        }
        if (tempBtn) {
            tempBtn.classList.toggle('is-active', type === 'temporary');
            tempBtn.setAttribute('aria-pressed', String(type === 'temporary'));
        }
        departmentAssetTransfersTitle.textContent = type === 'permanent'
            ? 'Permanent Asset Transfers'
            : 'Temporary Asset Transfers';
        document.querySelectorAll('.asset-transfer-direction-button').forEach((button) => {
            const isActive = button.dataset.direction === direction;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', String(isActive));
        });
        departmentAssetTransfersMessage.textContent = 'Loading transfers…';
        departmentAssetTransfersList.replaceChildren();
        try {
            const result = await window.api.get('assets/transfers/list', {
                transfer_type: type,
                direction
            });
            if (result.status !== 'success' || !Array.isArray(result.transfers)) {
                throw new Error(result.message || 'Unable to load asset transfers.');
            }
            loadDepartmentTransferBadges();
            const directionLabel = direction === 'from' ? 'from your branch' : 'to your branch';
            departmentAssetTransfersMessage.textContent = result.transfers.length
                ? `${result.transfers.length} ${type} transfer${result.transfers.length === 1 ? '' : 's'} ${directionLabel}.`
                : `No ${type} transfers ${directionLabel}.`;
            if (result.transfers.length === 0) {
                const row = document.createElement('tr');
                const cell = createTextElement('td', 'small-muted', 'No transfers found for this direction.');
                cell.colSpan = 9;
                row.append(cell);
                departmentAssetTransfersList.append(row);
            }
            const todayIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
            result.transfers.forEach((transfer) => {
                const row = document.createElement('tr');
                const source = [transfer.source_parent_name, transfer.source_unit_name].filter(Boolean).join(' · ');
                const destination = [transfer.destination_parent_name, transfer.destination_unit_name].filter(Boolean).join(' · ');
                const status = String(transfer.status || '').replaceAll('_', ' ');
                const actionCell = document.createElement('td');
                if (transfer.status === 'pending_receipt' && Number(transfer.destination_org_unit_id) === Number(user.org_unit_id)) {
                    const receiptButton = createTextElement('button', 'primary-button compact-button asset-transfer-confirm-receipt', 'Confirm Receipt');
                    receiptButton.type = 'button';
                    receiptButton.addEventListener('click', async () => {
                        try {
                            await window.assetTransferDialog.confirmReceipt(transfer, async (updated) => {
                                setGlobalMessage(updated.message || 'Asset receipt confirmed.', true);
                                await Promise.all([
                                    loadDepartmentAssetTransfers(type, direction),
                                    loadDepartmentAssets(state.departmentAssetSearch),
                                ]);
                            });
                        } catch (error) {
                            setGlobalMessage(error.message || 'Unable to confirm asset receipt.');
                        }
                    });
                    actionCell.append(receiptButton);
                } else if (transfer.status === 'pending_receipt') {
                    actionCell.append(createTextElement('span', 'small-muted', 'Authorized to dispatch · Awaiting destination receipt'));
                } else if (type === 'temporary' && transfer.status === 'active') {
                    const actionWrap = document.createElement('div');
                    actionWrap.className = 'asset-transfer-review-actions';
                    const extendButton = createTextElement('button', 'secondary-button compact-button asset-transfer-extend-date', 'Extend Date');
                    extendButton.type = 'button';
                    extendButton.addEventListener('click', () => {
                        window.assetTransferDialog.extendDueDate(transfer, async (updated) => {
                            setGlobalMessage(updated.message || 'Return-by date extended.', true);
                            await loadDepartmentAssetTransfers(type, direction);
                        });
                    });
                    const returnButton = createTextElement('button', 'secondary-button compact-button asset-transfer-confirm-return', 'Confirm Return');
                    returnButton.type = 'button';
                    returnButton.addEventListener('click', async () => {
                        try {
                            await window.assetTransferDialog.confirmReturn(
                                transfer,
                                { serial_number: transfer.serial_number },
                                async (updated) => {
                                    setGlobalMessage(updated.message || 'Asset return confirmed.', true);
                                    await loadDepartmentAssetTransfers(type, direction);
                                }
                            );
                        } catch (error) {
                            setGlobalMessage(error.message || 'Unable to confirm asset return.');
                        }
                    });
                    actionWrap.append(extendButton, returnButton);
                    actionCell.append(actionWrap);
                } else {
                    actionCell.textContent = '—';
                }
                const statusCell = document.createElement('td');
                const rawStatus = String(transfer.status || '');
                const statusLabel = rawStatus
                    ? rawStatus.replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase())
                    : '—';
                const statusBadge = createTextElement('span', `asset-transfer-status-badge status-${rawStatus}`, statusLabel);
                statusCell.append(statusBadge);

                const isOverdue = type === 'temporary' && transfer.status === 'active' && transfer.due_date && transfer.due_date < todayIso;
                const dueCell = createTextElement('td', 'asset-transfer-date', transfer.due_date || '—');
                if (isOverdue) {
                    dueCell.append(createTextElement('span', 'asset-transfer-overdue-tag', 'Overdue'));
                }
                const transferredAtRaw = transfer.transferred_at || transfer.requested_at || '';
                const transferredDisplay = transferredAtRaw ? String(transferredAtRaw).slice(0, 16) : '—';
                const actualReceivedRaw = transfer.returned_at || (type === 'permanent' ? transfer.transferred_at : '');
                const actualReceivedDisplay = actualReceivedRaw ? String(actualReceivedRaw).slice(0, 16) : '—';
                const formatCompactDateCell = (raw) => {
                    const str = raw ? String(raw) : '';
                    const cell = createTextElement('td', 'asset-transfer-date', str ? str.slice(0, 10) : '—');
                    if (str.length >= 16) {
                        cell.append(createTextElement('span', 'asset-transfer-date-time', str.slice(11, 16)));
                    }
                    return cell;
                };
                row.append(
                    createTextElement('td', 'asset-inventory-serial asset-transfer-serial', transfer.serial_number),
                    createTextElement('td', 'asset-transfer-col-asset', [transfer.type_name, transfer.manufacturer, transfer.model].filter(Boolean).join(' · ')),
                    createTextElement('td', 'asset-transfer-col-branch', source),
                    createTextElement('td', 'asset-transfer-col-branch', destination),
                    formatCompactDateCell(transferredAtRaw),
                    dueCell,
                    formatCompactDateCell(actualReceivedRaw),
                    statusCell,
                    actionCell
                );
                departmentAssetTransfersList.append(row);
            });
        } catch (error) {
            departmentAssetTransfersMessage.textContent = error.message || 'Unable to load asset transfers.';
            const row = document.createElement('tr');
            const cell = createTextElement('td', 'form-message', departmentAssetTransfersMessage.textContent);
            cell.colSpan = 9;
            row.append(cell);
            departmentAssetTransfersList.append(row);
        }
    }

    async function loadAssetTypes() {
        const select = document.querySelector('#new-asset-type');
        const createButton = document.querySelector('#create-asset-button');
        const message = document.querySelector('#asset-type-message');
        try {
            const result = await window.api.get('asset-types');
            result.asset_types.forEach((type) => addOption(select, type.asset_type_id, type.type_name));
            if (result.asset_types.length === 0) {
                select.disabled = true;
                createButton.disabled = true;
                message.textContent = 'No asset types are configured. Contact a system administrator.';
            } else {
                select.disabled = false;
                createButton.disabled = false;
                message.textContent = '';
            }
        } catch (e) {
            console.error('Failed to load asset types', e);
            select.disabled = true;
            createButton.disabled = true;
            message.textContent = 'Unable to load asset types. Reload the page or contact a system administrator.';
        }
    }

    function updateAssetTypeFields() {
        const typeSelect = document.querySelector('#new-asset-type');
        const typeName = typeSelect.selectedOptions[0]?.textContent.toLowerCase() || '';
        const isComputer = /\b(pc|desktop|laptop|notebook)\b/.test(typeName);
        const isPrinter = typeName.includes('printer');
        const computerFields = document.querySelector('#new-computer-specs');
        const printerFields = document.querySelector('#new-printer-specs');
        const computerInputs = [
            document.querySelector('#new-asset-ram'),
            document.querySelector('#new-asset-processor'),
        ];
        const printerInputs = [
            document.querySelector('#new-printer-color-mode'),
            document.querySelector('#new-printer-duplex'),
        ];
        computerFields.hidden = !isComputer;
        printerFields.hidden = !isPrinter;
        computerInputs.forEach((input) => {
            if (!input) return;
            input.required = isComputer;
            if (!isComputer) input.value = '';
        });
        if (!isComputer) {
            const ddrEl = document.querySelector('#new-asset-ram-ddr');
            const genEl = document.querySelector('#new-asset-processor-gen');
            if (ddrEl) ddrEl.value = '';
            if (genEl) genEl.value = '';
        }
        const storageListEl = document.querySelector('#new-asset-storage-list');
        if (window.AssetSpecsUI && storageListEl) {
            window.AssetSpecsUI.setStorageRequired(storageListEl, isComputer);
        }
        printerInputs.forEach((input) => {
            input.required = isPrinter;
            if (!isPrinter) input.value = '';
        });
    }

    function updateAssetConditionLabel() {
        const toggle = document.querySelector('#new-asset-working-toggle');
        document.querySelector('#new-asset-condition-label').textContent = toggle.checked ? 'Working' : 'Not working';
    }

    function updateBranchWarrantyPreview() {
        const display = document.querySelector('#new-asset-warranty-expiry-display');
        if (!display) return;
        const purchasingDate = document.querySelector('#new-asset-purchasing-date')?.value || '';
        const branchReceivedDate = document.querySelector('#new-asset-branch-received-date')?.value || '';
        const periodValue = document.querySelector('#new-asset-warranty-period-value')?.value || '';
        const periodUnit = document.querySelector('#new-asset-warranty-period-unit')?.value || 'years';
        display.value = computeWarrantyExpiryDate(purchasingDate, branchReceivedDate, periodValue, periodUnit) || 'N/A';
    }

    function renderCommonProblemOptions() {
        const select = document.querySelector('#common-problem');
        const selectedValue = select.value;
        const selectedType = ticketDeviceType.options[ticketDeviceType.selectedIndex];
        const typeName = selectedType ? selectedType.textContent : '';
        const relevantProblems = window.SLRProblemCategoryFilter.filter(state.commonProblems, typeName);
        select.replaceChildren();
        addOption(select, '', 'Choose a problem category');
        relevantProblems.forEach((problem) => {
            addOption(select, problem.common_problem_id, problem.problem_name);
            const option = select.lastElementChild;
            if (problem.description) option.title = problem.description;
        });
        addOption(select, 'other', 'Other');
        if (selectedValue === 'other' || relevantProblems.some((problem) => String(problem.common_problem_id) === selectedValue)) {
            select.value = selectedValue;
        }
        updateProblemSource();
    }

    async function loadCommonProblems() {
        const status = document.querySelector('#problem-category-message');
        try {
            const result = await window.api.get('common-problems');
            state.commonProblems = result.common_problems || [];
            renderCommonProblemOptions();
        } catch (e) {
            console.error('Failed to load common problems', e);
            status.textContent = `Unable to load problem categories: ${e.message}`;
            renderCommonProblemOptions();
        }
    }

    function statusLabel(status) {
        const labels = {
            submitted: 'Submitted',
            rejected: 'Rejected',
            accepted: 'Accepted',
            assigned: 'Assigned',
            in_progress: 'In progress',
            under_inspection: 'Under Inspection',
            handover_requested: 'Handover Requested',
            device_in_transit: 'Device in Transit',
            device_received: 'Device at Workshop',
            ready_to_collect: 'Ready to Collect',
            resolved: 'Awaiting Fix Confirmation',
            reopened: 'Reopened',
            closed: 'Closed',
        };
        return labels[status] || status.replaceAll('_', ' ');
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

    function ticketStatusInfo(ticket) {
        if (ticket.status === 'closed' && ['faulty', 'unrepairable'].includes(ticket.asset_condition)) {
            return { label: 'Closed', className: 'status-closed-not-working' };
        }
        if (ticket.status === 'rejected' || ticket.department_review_status === 'rejected') {
            return { label: 'Rejected', className: 'status-rejected' };
        }
        if (ticket.department_review_status === 'pending') {
            return { label: 'Pending Review', className: 'status-submitted' };
        }
        if (ticket.status === 'submitted' || ticket.status === 'accepted') {
            return { label: 'Submitted', className: 'status-submitted' };
        }
        return { label: statusLabel(ticket.status), className: `status-${ticket.status}` };
    }

    function updateTicketSummary(result) {
        const statusCounts = Array.isArray(result.status_counts)
            ? result.status_counts
            : result.tickets.map((ticket) => ({
                status: ticket.status,
                department_review_status: ticket.department_review_status,
                count: 1,
            }));
        const summary = {
            active: 0,
            closed: 0,
            rejectedDepartment: 0,
            rejectedAdmin: 0,
            pendingReview: 0,
            waitingAdmin: 0,
            reopened: 0,
        };

        statusCounts.forEach((item) => {
            const count = Number(item.count) || 0;
            if ([
                'assigned',
                'in_progress',
                'under_inspection',
                'handover_requested',
                'device_in_transit',
                'device_received',
                'ready_to_collect',
            ].includes(item.status)) summary.active += count;
            if (item.status === 'resolved' || item.status === 'closed') summary.closed += count;
            if (item.department_review_status === 'rejected') summary.rejectedDepartment += count;
            if (
                item.status === 'rejected'
                && ['not_required', 'accepted'].includes(item.department_review_status)
            ) summary.rejectedAdmin += count;
            if (item.department_review_status === 'pending') summary.pendingReview += count;
            if (
                item.status === 'accepted'
                || (item.status === 'submitted' && !['pending', 'rejected'].includes(item.department_review_status))
            ) summary.waitingAdmin += count;
            if (item.status === 'reopened') summary.reopened += count;
        });

        document.querySelector('#stat-total').textContent = String(Number(result.total_count ?? result.tickets.length) || 0);
        document.querySelector('#stat-active').textContent = String(summary.active);
        document.querySelector('#stat-closed').textContent = String(summary.closed);
        document.querySelector('#stat-rejected-department').textContent = String(summary.rejectedDepartment);
        document.querySelector('#stat-rejected-admin').textContent = String(summary.rejectedAdmin);
        document.querySelector('#stat-pending-review').textContent = String(summary.pendingReview);
        document.querySelector('#stat-waiting-admin').textContent = String(summary.waitingAdmin);
        document.querySelector('#stat-reopened').textContent = String(summary.reopened);
    }

    function formatTicketDate(value) {
        return window.SLR_FORMAT ? window.SLR_FORMAT.formatDateTime(value) : (value ? String(value) : '—');
    }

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

    function renderInlineTicketImages(attachments) {
        if (!Array.isArray(attachments)) return '';

        return attachments
            .filter((attachment) => String(attachment.mime_type || '').startsWith('image/'))
            .map((attachment) => {
                const attachmentId = Number(attachment.attachment_id);
                if (!Number.isInteger(attachmentId) || attachmentId <= 0) return '';

                const fileName = escapeHtml(attachment.file_name || 'Ticket image');
                const url = escapeHtml(window.api.baseUrl + 'attachments?id=' + encodeURIComponent(attachmentId));
                return `
                    <a class="ticket-inline-image-link" href="${url}" target="_blank" rel="noopener noreferrer" title="View ${fileName}">
                        <img class="ticket-inline-image" src="${url}" alt="${fileName}" loading="lazy">
                        <span>View image</span>
                    </a>
                `;
            })
            .join('');
    }

    function renderTicketAttachments(attachments) {
        if (!Array.isArray(attachments) || attachments.length === 0) {
            return '<p class="small-muted" style="margin: 0;">No attachments uploaded with this ticket.</p>';
        }

        const cards = attachments.map((attachment) => {
            const attachmentId = Number(attachment.attachment_id);
            if (!Number.isInteger(attachmentId) || attachmentId <= 0) return '';

            const fileName = escapeHtml(attachment.file_name || 'Ticket attachment');
            const url = escapeHtml(window.api.baseUrl + 'attachments?id=' + encodeURIComponent(attachmentId));
            const isImage = String(attachment.mime_type || '').startsWith('image/');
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

        return cards ? `<div class="ticket-attachments-grid">${cards}</div>` : '<p class="small-muted" style="margin: 0;">No attachments uploaded with this ticket.</p>';
    }

    function renderAOBOTicketInspections(inspections) {
        if (!Array.isArray(inspections) || inspections.length === 0) {
            return '<p class="small-muted" style="margin: 0;">No technician inspections recorded for this ticket yet.</p>';
        }

        const typeLabels = {
            on_site: 'On-Site Visit',
            workshop: 'Workshop Diagnostic',
            remote: 'Remote Diagnostic',
            follow_up: 'Follow-Up Inspection',
        };

        return inspections.map((insp) => {
            const typeKey = insp.inspection_type || 'on_site';
            const typeTitle = typeLabels[typeKey] || 'Inspection';
            const cond = (insp.observed_condition || 'faulty').toLowerCase();
            const dateStr = formatTicketDate(insp.inspected_at);
            const locationStr = insp.location_name ? escapeHtml(insp.location_name) : '';
            const techName = insp.technician_name ? escapeHtml(insp.technician_name) : 'Technician';
            const techPhone = insp.technician_contact ? escapeHtml(insp.technician_contact) : '';
            const findings = escapeHtml(insp.findings || '');
            const comments = insp.comments ? escapeHtml(insp.comments) : '';
            const notes = Array.isArray(insp.notes) ? insp.notes : [];

            const notesHtml = notes.map((note) => {
                const noteDate = formatTicketDate(note.created_at);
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
                <div class="inspection-card" style="margin-bottom: 10px;">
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
                                <span class="inspection-field-title">Remarks &amp; Advice</span>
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
                                <span class="inspection-notes-title">Follow-Up Comments (${notes.length})</span>
                            </div>
                            <div class="inspection-notes-thread">${notesHtml}</div>
                        </div>
                    ` : ''}
                </div>
            `;
        }).join('');
    }

    function renderAOBORemoteSessions(sessions) {
        if (!Array.isArray(sessions) || sessions.length === 0) {
            return '<p class="small-muted" style="margin: 0;">No remote assistance sessions recorded for this ticket.</p>';
        }

        return sessions.map((sess) => {
            const tool = escapeHtml(sess.tool_name || 'Remote Session');
            const code = sess.session_code ? escapeHtml(sess.session_code) : null;
            const tech = escapeHtml(sess.technician_name || 'Technician');
            const start = sess.started_at ? formatTicketDate(sess.started_at) : '—';
            const end = sess.ended_at ? formatTicketDate(sess.ended_at) : 'In progress';
            const duration = sess.duration_minutes ? `${sess.duration_minutes} min` : (sess.status === 'in_progress' ? 'Active' : '—');
            const status = sess.status || 'completed';
            const statusBadge = status === 'completed'
                ? '<span class="status-badge" style="background:#e8f5e9; color:#2e7d32; border:1px solid #c8e6c9;">Completed</span>'
                : (status === 'in_progress'
                    ? '<span class="status-badge" style="background:#fff3e0; color:#e65100; border:1px solid #ffe0b2;">Active</span>'
                    : '<span class="status-badge" style="background:#f5f5f5; color:#616161;">Ended</span>');
            const notes = sess.notes ? `<p style="margin: 6px 0 0; font-size: 0.9rem; color: #374151;">${escapeHtml(sess.notes)}</p>` : '';

            return `
                <div class="inspection-card" style="margin-bottom: 10px; border-left: 3px solid var(--slr-ochre, #db7d39);">
                    <div class="inspection-card-header">
                        <div class="inspection-header-left">
                            <span class="inspection-type-pill" style="background:#fff8e1; color:#b78103; font-weight:600;">${window.SLR_UI.getIcon('monitor', 14)} ${tool}</span>
                            ${code ? `<span class="small-muted" style="font-family:monospace; font-size:12px; background:#f0f0f0; padding:2px 6px; border-radius:3px;">ID: ${code}</span>` : ''}
                            ${statusBadge}
                        </div>
                        <div class="inspection-header-right">
                            <span class="inspection-date">${window.SLR_UI.getIcon('clock', 14)} Duration: ${duration}</span>
                        </div>
                    </div>
                    <div class="inspection-card-body" style="padding-top: 8px;">
                        <p class="small-muted" style="margin: 0; font-size: 0.85rem;">Conducted by <strong>${tech}</strong> &bull; Started: ${start} &bull; Concluded: ${end}</p>
                        ${notes}
                    </div>
                </div>
            `;
        }).join('');
    }

    function renderTickets(tickets, append = false) {
        if (!append) ticketList.replaceChildren();
        if (tickets.length === 0 && !append) {
            const row = document.createElement('tr');
            const searchEl = document.querySelector('#ticket-search-term, #track-tickets input[type="search"]');
            const hasActiveSearch = Boolean(
                (searchEl && searchEl.value.trim()) ||
                (typeof activeFilter !== 'undefined' && activeFilter && activeFilter !== 'all')
            );
            const emptyMsg = hasActiveSearch
                ? 'No tickets match your search or filter.'
                : 'No tickets have been submitted from your department yet.';
            const cell = createTextElement('td', 'empty-state', emptyMsg);
            cell.colSpan = 6;
            row.append(cell);
            ticketList.append(row);
            return;
        }

        tickets.forEach((ticket) => {
            const row = document.createElement('tr');
            row.dataset.ticketId = String(ticket.ticket_id);
            const status = ticketStatusInfo(ticket);
            const prob = ticket.problem_name || ticket.manual_problem_description || 'ICT Problem';
            const createdDate = formatTicketDate(ticket.created_at);
            const workerInfo = ticket.affected_worker_name || 'Staff Member';
            const workerEmp = ticket.affected_worker_employee_no ? ` (${escapeHtml(ticket.affected_worker_employee_no)})` : '';
            const contactPhone = ticket.contact_number || '';
            const sev = String(ticket.severity || 'medium').toLowerCase();
            const isEditable = Number(ticket.submitted_by_id) === Number(user.user_id)
                && ticket.status === 'submitted'
                && ticket.department_review_status === 'not_required';

            // 1. Ticket # & Submitted Date
            const codeCell = document.createElement('td');
            codeCell.innerHTML = `
                <div class="ticket-table-code mono-code">${escapeHtml(ticket.ticket_number)}</div>
                <div class="ticket-table-time">${escapeHtml(createdDate)}</div>
            `;

            // 2. Problem Summary, Hardware Asset & Inline Images
            const probCell = document.createElement('td');
            probCell.innerHTML = `
                <div class="ticket-cell-title">${escapeHtml(prob)}</div>
                <div class="ticket-table-asset">
                    <code class="serial-tag">${escapeHtml(ticket.serial_number || 'N/A')}</code>
                    <span class="ticket-asset-type">${escapeHtml(ticket.type_name || 'Asset')}${ticket.model ? ` &middot; ${escapeHtml(ticket.model)}` : ''}</span>
                </div>
                ${renderInlineTicketImages(ticket.attachments)}
            `;

            // 3. Affected Staff & Direct Contact
            const workerCell = document.createElement('td');
            workerCell.innerHTML = `
                <div class="ticket-cell-primary ticket-cell-primary--icon">${window.SLR_UI.getIcon('user', 14)} <span>${escapeHtml(workerInfo)}${workerEmp}</span></div>
                ${contactPhone ? `<div class="ticket-cell-contact"><a href="tel:${escapeHtml(contactPhone)}" class="ticket-phone-link" title="Call contact number">${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(contactPhone)}</a></div>` : ''}
            `;

            // 4. Severity Badge
            const sevCell = document.createElement('td');
            sevCell.innerHTML = `
                <span class="ticket-severity-badge severity-${escapeHtml(sev)}">
                    <span class="severity-dot"></span>${escapeHtml(formatSeverityBadgeText(sev))}
                </span>
            `;

            // 5. Lifecycle Status Badge
            const statusCell = document.createElement('td');
            statusCell.innerHTML = `
                <span class="status-badge ${escapeHtml(status.className)}">${escapeHtml(status.label)}</span>
            `;

            // 6. Actions Column
            const actionCell = document.createElement('td');
            actionCell.className = 'col-actions';
            const viewButton = createTextElement('button', 'secondary-button compact-button', 'View');
            viewButton.type = 'button';
            viewButton.setAttribute('aria-label', `View ticket ${ticket.ticket_number}`);
            viewButton.addEventListener('click', () => openTicketDetails(ticket));
            actionCell.append(viewButton);

            if (isEditable) {
                const editButton = createTicketActionButton('edit', ticket, () => editTicket(ticket));
                const deleteButton = createTicketActionButton('delete', ticket, () => deleteTicket(ticket));
                actionCell.append(editButton, deleteButton);
            }

            row.append(codeCell, probCell, workerCell, sevCell, statusCell, actionCell);
            ticketList.append(row);
        });
    }

    function openTicketDetails(ticket) {
        state.selectedTicket = ticket;
        const status = ticketStatusInfo(ticket);
        const setValue = (selector, value) => {
            document.querySelector(selector).textContent = value || '—';
        };
        const departmentReviewLabels = {
            pending: 'Awaiting department review',
            accepted: 'Accepted and sent to administrators',
            rejected: 'Rejected by department',
            not_required: 'Not required',
        };
        const statusElement = document.querySelector('#ticket-detail-status');
        statusElement.className = `status-badge ${status.className}`;
        statusElement.textContent = status.label;
        document.querySelector('#ticket-detail-title').textContent = `Ticket ${ticket.ticket_number}`;
        document.querySelector('#ticket-detail-subtitle').textContent = `${ticket.type_name || 'Asset'} · ${ticket.serial_number || '—'}`;
        setValue('#ticket-detail-number', ticket.ticket_number);
        setValue('#ticket-detail-reason', ticket.problem_name || ticket.manual_problem_description || 'ICT problem');
        setValue('#ticket-detail-asset', `${ticket.type_name || 'Asset'} · ${ticket.serial_number || '—'}${ticket.model ? ` · ${ticket.model}` : ''}`);
        setValue('#ticket-detail-worker', ticket.affected_worker_name);
        setValue('#ticket-detail-employee', ticket.affected_worker_employee_no);
        setValue('#ticket-detail-contact', ticket.contact_number || '—');
        setValue('#ticket-detail-submitter', `${ticket.submitted_by_name || 'Unknown'}${ticket.submitted_by_role ? ` (${ticket.submitted_by_role.replaceAll('_', ' ')})` : ''}`);
        setValue('#ticket-detail-severity', ticket.severity);
        setValue('#ticket-detail-date', formatTicketDate(ticket.created_at));
        setValue('#ticket-detail-department-review', departmentReviewLabels[ticket.department_review_status] || '—');
        const hasTechnicianAssignment = Boolean(ticket.assigned_technician_name && ticket.assigned_at);
        printTicketSummaryButton.hidden = !hasTechnicianAssignment;
        printTicketSummaryButton.hidden = false; // AO/BO can print ticket at any stage

        const printValue = (selector, value) => {
            const el = document.querySelector(selector);
            if (el) el.textContent = value || '—';
        };
        const priorityLabel = ticket.severity === 'medium'
            ? 'Normal'
            : formatSeverityBadgeText(ticket.severity);
        printValue('#print-ticket-number', ticket.ticket_number);
        printValue('#print-ticket-status', status.label);
        printValue('#print-ticket-priority', priorityLabel);
        printValue('#print-ticket-submitted', formatTicketDate(ticket.created_at));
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
        printValue('#print-ticket-submitter', ticket.submitted_by_name ? `${ticket.submitted_by_name}${ticket.submitted_by_role ? ` (${ticket.submitted_by_role.replaceAll('_', ' ')})` : ''}` : 'Department Staff');
        const deptDisplay = [ticket.department_name, ticket.sub_department_name, ticket.branch_name].filter(Boolean).join(' · ') || (state.user?.department_name || 'Operating Facility');
        printValue('#print-ticket-department', deptDisplay);
        printValue('#print-ticket-technician', ticket.assigned_technician_name || 'Pending assignment');
        printValue('#print-ticket-technician-contact', ticket.assigned_technician_contact || '—');
        printValue('#print-ticket-assigned', ticket.assigned_at ? formatTicketDate(ticket.assigned_at) : 'Not yet assigned');
        printValue('#print-ticket-handling', ticket.assigned_technician_name ? 'Designated Technical Officer' : 'Queued for Assignment');
        printValue('#print-ticket-reason', ticket.problem_name || ticket.manual_problem_description || 'ICT problem');
        printValue('#print-ticket-description', ticket.problem_details || 'No detailed problem description provided.');
        
        const isResolved = Boolean(ticket.status === 'resolved' || ticket.status === 'closed' || ticket.resolution_summary);
        printValue('#print-ticket-resolution-status', isResolved ? `Resolved (${ticket.status})` : 'Pending technician resolution');
        printValue('#print-ticket-resolution-notes', ticket.resolution_summary || (isResolved ? 'Issue resolved and verified working.' : 'No technical resolution recorded yet. Work or diagnostics pending.'));
        
        // Equipment Transport & Workshop Handover Section on Ticket Print Sheet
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
                printValue('#print-ticket-dispatched-date', latestH?.dispatched_at ? formatTicketDate(latestH.dispatched_at) : (latestH?.handover_at ? formatTicketDate(latestH.handover_at) : 'Pending Dispatch'));
                printValue('#print-ticket-workshop-status', status.label || 'In Handover');
                printValue('#print-ticket-received-by', latestH?.received_by_name || 'Pending Workshop Arrival');
                printValue('#print-ticket-received-date', latestH?.received_confirmed_at ? formatTicketDate(latestH.received_confirmed_at) : '—');
                printValue('#print-ticket-transport-notes', latestH?.notes || 'Hardware for workshop bench repair');
            } else {
                handoverCard.style.display = 'none';
            }
        }

        printValue('#print-ticket-generated-date', new Date().toLocaleString());
        printValue('#print-ticket-sign-worker', latestH?.handed_over_by_name || ticket.affected_worker_name || ticket.submitted_by_name || 'Authorized Officer');
        printValue('#print-ticket-sign-tech', latestH?.received_by_name || ticket.assigned_technician_name || 'Central ICT Desk');

        // Assigned technician & progress details
        if (ticket.assigned_technician_name) {
            setValue('#ticket-detail-technician', ticket.assigned_technician_name);
            const techContactEl = document.querySelector('#ticket-detail-technician-contact');
            if (techContactEl) {
                techContactEl.replaceChildren();
                if (ticket.assigned_technician_contact) {
                    const phoneLink = document.createElement('a');
                    phoneLink.href = `tel:${encodeURIComponent(ticket.assigned_technician_contact)}`;
                    phoneLink.innerHTML = `${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(ticket.assigned_technician_contact)}`;
                    phoneLink.style.color = 'var(--slr-maroon, #982c2b)';
                    phoneLink.style.fontWeight = '600';
                    phoneLink.style.textDecoration = 'none';
                    techContactEl.append(phoneLink);
                } else {
                    techContactEl.textContent = '—';
                }
            }
            const assignLabels = {
                assigned: 'Assigned (Pending acknowledgment)',
                acknowledged: 'Acknowledged by technician',
                working: 'In Progress (Active work started)',
                completed: 'Completed (Ready for verification)',
                reassigned: 'Reassigned',
            };
            const assignStatusEl = document.querySelector('#ticket-detail-assignment-status');
            if (assignStatusEl) {
                assignStatusEl.replaceChildren();
                const badge = createTextElement(
                    'span',
                    `status-badge status-${ticket.assignment_status || 'assigned'}`,
                    assignLabels[ticket.assignment_status] || formatStatusBadgeText(ticket.assignment_status || 'Assigned')
                );
                assignStatusEl.append(badge);
            }
            setValue('#ticket-detail-assigned-at', formatTicketDate(ticket.assigned_at));
            setValue('#ticket-detail-work-started', ticket.work_started_at ? formatTicketDate(ticket.work_started_at) : 'Not yet started');
        } else {
            setValue('#ticket-detail-technician', 'Not yet assigned');
            setValue('#ticket-detail-technician-contact', '—');
            setValue('#ticket-detail-assignment-status', 'Pending administrator assignment');
            setValue('#ticket-detail-assigned-at', '—');
            setValue('#ticket-detail-work-started', '—');
        }

        setValue('#ticket-detail-description', ticket.problem_details);
        setValue('#ticket-detail-resolution', ticket.resolution_summary || 'No technician resolution has been recorded.');

        const rejectionReason = ticket.department_review_reason
            || (ticket.department_review_status === 'rejected' ? 'No rejection reason was recorded.' : '');
        document.querySelector('#ticket-detail-rejection-wrap').hidden = rejectionReason === '';
        setValue('#ticket-detail-rejection', rejectionReason);

        const attachmentsContainer = document.querySelector('#ticket-detail-attachments');
        if (attachmentsContainer) {
            attachmentsContainer.innerHTML = renderTicketAttachments(ticket.attachments || []);
        }

        const inspectionsContainer = document.querySelector('#ticket-detail-inspections');
        if (inspectionsContainer) {
            inspectionsContainer.innerHTML = renderAOBOTicketInspections(ticket.inspections || []);
        }

        const remoteContainer = document.querySelector('#ticket-detail-remote-sessions');
        const remoteSection = document.querySelector('#ticket-detail-remote-sessions-section');
        const remoteSessions = Array.isArray(ticket.remote_sessions) ? ticket.remote_sessions : [];
        if (remoteContainer) {
            remoteContainer.innerHTML = renderAOBORemoteSessions(remoteSessions);
        }
        if (remoteSection) {
            remoteSection.hidden = remoteSessions.length === 0;
        }

        const resolvedBanner = document.querySelector('#ticket-detail-resolved-banner');
        if (resolvedBanner) {
            resolvedBanner.style.display = ticket.status === 'resolved' ? 'block' : 'none';
        }

        // Equipment Handover & Dispatch lifecycle panel for AO/BO
        const handoverPanel = document.querySelector('#ticket-handover-panel');
        const dispatchDeviceBtn = document.querySelector('#dispatch-device-action-btn');
        const confirmCollectBtn = document.querySelector('#confirm-collect-action-btn');

        if (dispatchDeviceBtn) {
            dispatchDeviceBtn.style.display = 'none';
            dispatchDeviceBtn.onclick = () => openDispatchModal(ticket);
        }
        if (confirmCollectBtn) {
            confirmCollectBtn.style.display = 'none';
            confirmCollectBtn.onclick = () => openConfirmCollectionModal(ticket);
        }

        if (handoverPanel) {
            const st = ticket.status;
            if (st === 'handover_requested') {
                handoverPanel.style.display = 'block';
                handoverPanel.innerHTML = `
                    <div class="handover-alert-box alert-warning">
                        <div class="handover-alert-icon">${window.SLR_UI.getIcon('alert-triangle', 20)}</div>
                        <div class="handover-alert-content">
                            <strong>Equipment Handover Requested by Technician</strong>
                            <p>The technician diagnosed this asset and requested physical transfer to <strong>GMR Office ICT Branch</strong> for bench repair.</p>
                            ${latestH && latestH.notes ? `<p class="handover-note"><em>Handover Reason:</em> ${escapeHtml(latestH.notes)}</p>` : ''}
                        </div>
                    </div>
                `;
                if (dispatchDeviceBtn) dispatchDeviceBtn.style.display = 'inline-block';
            } else if (st === 'device_in_transit') {
                handoverPanel.style.display = 'block';
                const carrierStr = latestH && latestH.carrier_name
                    ? `Carrier: <strong>${escapeHtml(latestH.carrier_name)}</strong> ${latestH.carrier_contact ? `(${window.SLR_UI.getIcon('phone', 14)} ${escapeHtml(latestH.carrier_contact)})` : ''}`
                    : 'Dispatched with carrier';
                handoverPanel.innerHTML = `
                    <div class="handover-alert-box alert-info">
                        <div class="handover-alert-icon">${window.SLR_UI.getIcon('box', 20)}</div>
                        <div class="handover-alert-content">
                            <strong>Equipment Dispatched &amp; In Transit to ICT Workshop</strong>
                            <p>${carrierStr}. Transporting to <strong>GMR Office ICT Branch</strong>. The workshop team will confirm receipt upon arrival.</p>
                        </div>
                    </div>
                `;
            } else if (st === 'device_received') {
                handoverPanel.style.display = 'block';
                const rcvStr = latestH && latestH.received_by_name
                    ? `Received by <strong>${escapeHtml(latestH.received_by_name)}</strong> on ${formatTicketDate(latestH.received_confirmed_at || latestH.handover_at)}.`
                    : 'Arrived at workshop.';
                handoverPanel.innerHTML = `
                    <div class="handover-alert-box alert-success">
                        <div class="handover-alert-icon">${window.SLR_UI.getIcon('tool', 20)}</div>
                        <div class="handover-alert-content">
                            <strong>Equipment at Central Workshop — Under Active Repair</strong>
                            <p>${rcvStr} Hardware is currently undergoing bench repair and testing at GMR Office ICT Branch.</p>
                        </div>
                    </div>
                `;
            } else if (st === 'ready_to_collect') {
                handoverPanel.style.display = 'block';
                handoverPanel.innerHTML = `
                    <div class="handover-alert-box alert-ready">
                        <div class="handover-alert-icon">${window.SLR_UI.getIcon('box', 20)}</div>
                        <div class="handover-alert-content">
                            <strong>Repair Complete — Equipment Ready for Collection</strong>
                            <p>Bench repair is completed and verified operational by the workshop technician. Please arrange collection of the equipment from GMR Office ICT Branch and verify working order.</p>
                            ${ticket.resolution_summary ? `<p class="handover-note"><em>Technician Work:</em> ${escapeHtml(ticket.resolution_summary)}</p>` : ''}
                        </div>
                    </div>
                `;
                if (confirmCollectBtn) confirmCollectBtn.style.display = 'inline-block';
            } else if (st === 'under_inspection') {
                handoverPanel.style.display = 'block';
                handoverPanel.innerHTML = `
                    <div class="handover-alert-box alert-info">
                        <div class="handover-alert-icon">${window.SLR_UI.getIcon('search', 20)}</div>
                        <div class="handover-alert-content">
                            <strong>Diagnostic Inspection in Progress</strong>
                            <p>An assigned technician is currently conducting a diagnostic evaluation of this equipment.</p>
                        </div>
                    </div>
                `;
            } else {
                handoverPanel.style.display = 'none';
                handoverPanel.replaceChildren();
            }
        }

        const events = document.querySelector('#ticket-detail-events');
        events.replaceChildren();
        (ticket.events || []).forEach((event) => {
            const item = document.createElement('li');
            const transition = event.to_status
                ? `${event.from_status ? `${statusLabel(event.from_status)} / ` : ''}${statusLabel(event.to_status)}`
                : event.event_type.replaceAll('_', ' ');
            item.append(
                createTextElement('strong', '', transition),
                createTextElement('small', '', `${event.actor_name || 'System'} · ${formatTicketDate(event.occurred_at)}`)
            );
            if (event.event_details) item.append(createTextElement('p', '', event.event_details));
            if (event.reason) item.append(createTextElement('p', 'event-reason', `Reason: ${event.reason}`));
            events.append(item);
        });
        if (events.childElementCount === 0) events.append(createTextElement('li', 'small-muted', 'No history recorded.'));

        const canReviewOrReopen = (ticket.submitted_by_role !== 'SUBJECT' && Number(ticket.submitted_by_id) === Number(user.user_id))
            || user.role_name === 'SYSTEM_USER'
            || user.role_name === 'ADMIN'
            || user.role_name === 'SUPER_ADMIN';

        const canReviewDepartmentTicket = user.role_name === 'SYSTEM_USER'
            && ticket.submitted_by_role === 'SUBJECT'
            && ticket.department_review_status === 'pending';
        ticketDetailDepartmentRejectButton.hidden = !canReviewDepartmentTicket;
        ticketDetailDepartmentAcceptButton.hidden = !canReviewDepartmentTicket;

        ticketDetailReviewButton.hidden = !(ticket.status === 'resolved' && canReviewOrReopen);

        const reopenClosedBtn = document.querySelector('#reopen-closed-ticket-btn');
        if (reopenClosedBtn) {
            reopenClosedBtn.style.display = (ticket.status === 'closed' && canReviewOrReopen) ? 'inline-block' : 'none';
        }

        ticketDetailDialog.scrollTop = 0;
        ticketDetailBody.scrollTop = 0;
        ticketDetailDialog.showModal();
        ticketDetailDialog.scrollTop = 0;
        ticketDetailBody.scrollTop = 0;
    }

    function renderDepartmentReviews(tickets, append = false, hasMore = false) {
        if (!append) departmentReviewList.replaceChildren();
        else departmentReviewList.querySelector('.empty-state')?.remove();
        const pending = tickets.filter((ticket) =>
            ticket.submitted_by_role === 'SUBJECT' && ticket.department_review_status === 'pending'
        );

        if (pending.length === 0 && departmentReviewList.childElementCount === 0) {
            const message = hasMore
                ? 'No pending review tickets on this page. Load more to continue.'
                : 'No subject tickets are waiting for department review.';
            departmentReviewList.append(createTextElement('div', 'empty-state', message));
            return;
        }

        pending.forEach((ticket) => {
            const card = document.createElement('article');
            card.className = 'ticket-card department-review-ticket';
            card.dataset.ticketId = String(ticket.ticket_id);
            const details = document.createElement('div');
            details.className = 'department-review-ticket-details';
            const head = document.createElement('div');
            head.className = 'ticket-card-head';
            head.append(
                createTextElement('strong', 'ticket-number', ticket.ticket_number),
                createTextElement('span', 'status-badge status-submitted', 'Awaiting your review')
            );
            details.append(
                head,
                createTextElement('p', 'ticket-date', `Submitted by ${ticket.submitted_by_name}`),
                createTextElement('p', 'ticket-date', `Affected staff: ${ticket.affected_worker_name || 'Not provided'}${ticket.affected_worker_employee_no ? ` · ${ticket.affected_worker_employee_no}` : ''}`),
                createTextElement('p', 'ticket-problem', ticket.problem_name || ticket.manual_problem_description || 'ICT problem'),
                createTextElement('p', 'ticket-asset', `${ticket.type_name} · ${ticket.serial_number}${ticket.model ? ` · ${ticket.model}` : ''}`),
                createTextElement('p', 'ticket-details', ticket.problem_details || '')
            );
            if (ticket.attachments && ticket.attachments.length > 0) {
                const files = document.createElement('div');
                files.className = 'ticket-files';
                ticket.attachments.forEach((attachment) => {
                    const link = document.createElement('a');
                    link.href = window.api.baseUrl + `attachments?id=${encodeURIComponent(attachment.attachment_id)}`;
                    link.textContent = `↳ ${attachment.file_name}`;
                    link.target = '_blank';
                    files.append(link);
                });
                details.append(files);
            }

            const actions = document.createElement('div');
            actions.className = 'department-review-ticket-actions';
            const viewButton = createTextElement('button', 'btn btn--secondary', 'View');
            viewButton.type = 'button';
            viewButton.addEventListener('click', () => openTicketDetails(ticket));
            const rejectButton = createTextElement('button', 'btn btn--danger', 'Reject');
            rejectButton.type = 'button';
            rejectButton.addEventListener('click', () => openDepartmentRejectDialog(ticket));
            const acceptButton = createTextElement('button', 'btn btn--primary', 'Accept and send to admin');
            acceptButton.type = 'button';
            acceptButton.addEventListener('click', () => {
                if (window.confirm(`Accept ticket ${ticket.ticket_number} and forward it to ICT Administrators?`)) {
                    reviewDepartmentTicket(ticket.ticket_id, 'accept');
                }
            });
            actions.append(viewButton, rejectButton, acceptButton);
            card.append(details, actions);
            departmentReviewList.append(card);
        });
    }

    function openDepartmentRejectDialog(ticket) {
        departmentRejectTicketId = Number(ticket.ticket_id);
        departmentRejectTicketInfo.textContent =
            `Reject ticket ${ticket.ticket_number}, submitted by ${ticket.submitted_by_name}.`;
        departmentRejectReason.value = '';
        departmentRejectMessage.textContent = '';
        departmentRejectDialog.showModal();
        departmentRejectReason.focus();
    }

    async function reviewDepartmentTicket(ticketId, action, reason = '') {
        try {
            const result = await window.api.post('tickets/department-review', {
                ticket_id: ticketId,
                action,
                reason,
            });
            if (action === 'reject') {
                departmentRejectDialog.close();
                departmentRejectTicketId = null;
            }
            await Promise.all([loadTickets(), loadPendingReviews()]);
            setGlobalMessage(result.message, true);
        } catch (error) {
            if (action === 'reject') departmentRejectMessage.textContent = error.message;
            else setGlobalMessage(error.message);
        }
    }

    async function focusTicketFromQuery() {
        const ticketId = Number(new URLSearchParams(window.location.search).get('ticket_id'));
        if (!Number.isSafeInteger(ticketId) || ticketId <= 0) return;

        let ticket;
        try {
            const result = await window.api.get('tickets', { ticket_id: ticketId, limit: 1 });
            ticket = result.tickets && result.tickets[0];
        } catch (error) {
            setGlobalMessage(`Unable to open the requested ticket: ${error.message}`);
            return;
        }

        if (!ticket) {
            setGlobalMessage('That ticket is not available in your department.');
            return;
        }

        const isPendingDepartmentReview =
            ticket.submitted_by_role === 'SUBJECT' && ticket.department_review_status === 'pending';
        const view = 'unit-tickets';
        document.querySelector(`#ao-bo-sidebar-nav [data-view="${view}"]`).click();
        if (isPendingDepartmentReview) {
            await openPendingReviews();
        }

        let target = document.querySelector(`#${isPendingDepartmentReview ? 'department-review-list' : 'ticket-list'} [data-ticket-id="${ticketId}"]`);
        if (!target) {
            if (isPendingDepartmentReview) renderDepartmentReviews([ticket], true);
            else renderTickets([ticket], true);
            target = document.querySelector(`#${isPendingDepartmentReview ? 'department-review-list' : 'ticket-list'} [data-ticket-id="${ticketId}"]`);
        }
        if (!target) {
            setGlobalMessage('That ticket is not available in your department.');
            return;
        }
        target.classList.add('notification-target');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        window.setTimeout(() => target.classList.remove('notification-target'), 2500);
    }

    async function loadTickets(append = false) {
        if (!append) {
            state.ticketOffset = 0;
            const row = document.createElement('tr');
            const cell = createTextElement('td', 'small-muted', 'Loading tickets…');
            cell.colSpan = 6;
            row.append(cell);
            ticketList.replaceChildren(row);
        } else {
            document.querySelector('#load-more-tickets').disabled = true;
            document.querySelector('#load-more-tickets').textContent = 'Loading…';
        }

        try {
            const result = await window.api.get('tickets', {
                limit: 50,
                offset: state.ticketOffset,
                status_group: state.ticketFilter,
                search_column: state.ticketSearchTerm ? state.ticketSearchColumn : '',
                search: state.ticketSearchTerm,
            });
            updateTicketSummary(result);
            renderTickets(result.tickets, append);
            state.ticketOffset += result.tickets.length;
            const moreButton = document.querySelector('#load-more-tickets');
            moreButton.hidden = !result.has_more;
            moreButton.disabled = false;
            moreButton.textContent = 'Load more tickets';
        } catch (error) {
            if (!append) ticketList.replaceChildren();
            const row = document.createElement('tr');
            const cell = createTextElement('td', 'form-message', error.message);
            cell.colSpan = 6;
            row.append(cell);
            ticketList.append(row);
            const moreButton = document.querySelector('#load-more-tickets');
            moreButton.hidden = true;
            moreButton.disabled = false;
            moreButton.textContent = 'Load more tickets';
        }
    }

    async function loadPendingReviews(append = false) {
        const moreButton = document.querySelector('#load-more-reviews');
        if (!append) {
            state.pendingReviewOffset = 0;
            departmentReviewList.replaceChildren(createTextElement('p', 'small-muted', 'Loading pending reviews…'));
        } else {
            moreButton.disabled = true;
            moreButton.textContent = 'Loading…';
        }

        try {
            const result = await window.api.get('tickets', {
                limit: 50,
                offset: state.pendingReviewOffset,
                status_group: 'all',
            });
            renderDepartmentReviews(result.tickets, append, result.has_more);
            state.pendingReviewOffset += result.tickets.length;
            moreButton.hidden = !result.has_more;
        } catch (error) {
            if (!append) departmentReviewList.replaceChildren();
            departmentReviewList.append(createTextElement('p', 'form-message', error.message));
            moreButton.hidden = true;
        } finally {
            moreButton.disabled = false;
            moreButton.textContent = 'Load more reviews';
        }
    }

    function requestPendingReviews() {
        state.pendingReviewLoadPromise = loadPendingReviews();
        return state.pendingReviewLoadPromise;
    }

    async function openPendingReviews() {
        const queue = document.querySelector('#pending-review-queue');
        await requestPendingReviews();
        queue.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function updateProblemSource() {
        const commonSelect = document.querySelector('#common-problem');
        const isOther = commonSelect.value === 'other';
        const manualWrap = document.querySelector('#manual-problem-wrap');
        const manualDescription = document.querySelector('#manual-problem-description');
        document.querySelector('#problem-source').value = isOther ? 'manual' : 'common';
        manualWrap.hidden = !isOther;
        manualDescription.required = isOther;
    }

    function cancelTicketEdit() {
        editingTicketId = null;
        ticketForm.reset();
        const contactInput = document.querySelector('#ticket-contact-number');
        if (contactInput && user && user.contact_number) {
            contactInput.value = user.contact_number;
        }
        ticketAssetId.value = '';
        ticketDeviceType.value = '';
        updateTicketSerialOptions();
        renderCommonProblemOptions();
        document.querySelector('#ticket-attachments').disabled = false;
        if (ticketPrioritySelect) ticketPrioritySelect.disabled = false;
        document.querySelector('#submit-ticket span').textContent = 'Submit Ticket';
        document.querySelector('#cancel-ticket-edit').hidden = true;
        updateProblemSource();
    }

    function editTicket(ticket) {
        editingTicketId = Number(ticket.ticket_id);
        document.querySelector('#ao-bo-sidebar-nav [data-view="create-ticket"]').click();
        const ticketAsset = state.ticketAssets.find((asset) => String(asset.asset_id) === String(ticket.asset_id));
        if (ticketAsset) {
            selectAsset(ticketAsset, true);
        } else {
            ticketAssetId.value = '';
            setGlobalMessage('The ticket asset is no longer available in your organizational unit.');
        }

        const problemSource = document.querySelector('#problem-source');
        const commonProblem = document.querySelector('#common-problem');
        renderCommonProblemOptions();
        if (ticket.common_problem_id) {
            const problemId = String(ticket.common_problem_id);
            if (!commonProblem.querySelector(`option[value="${problemId}"]`)) {
                addOption(commonProblem, problemId, ticket.problem_name || 'Previously selected category');
            }
            problemSource.value = 'common';
            commonProblem.value = problemId;
        } else {
            commonProblem.value = 'other';
            document.querySelector('#manual-problem-description').value = ticket.manual_problem_description || '';
        }
        updateProblemSource();
        document.querySelector('#problem-details').value = ticket.problem_details || '';
        document.querySelector('#worker-name').value = ticket.affected_worker_name || '';
        document.querySelector('#worker-number').value = ticket.affected_worker_employee_no || '';
        if (ticketPrioritySelect) {
            ticketPrioritySelect.value = ticket.severity || 'medium';
            ticketPrioritySelect.disabled = true;
        }
        document.querySelector('#ticket-attachments').disabled = true;
        document.querySelector('#submit-ticket span').textContent = 'Save ticket changes';
        document.querySelector('#cancel-ticket-edit').hidden = false;
        ticketForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
            await loadTickets();
            setGlobalMessage(result.message, true);
        } catch (error) {
            setGlobalMessage(error.message);
        }
    }

    function openReview(ticket) {
        state.selectedTicket = ticket;
        document.querySelector('#review-title').textContent = `Ticket ${ticket.ticket_number}`;
        document.querySelector('#review-summary').textContent = ticket.resolution_summary || 'No resolution summary was provided.';
        document.querySelector('#reopen-reason').value = '';
        reviewMessage.textContent = '';
        reviewDialog.showModal();
    }

    async function sendResolutionReview(action, reason = '') {
        if (!state.selectedTicket) return;

        document.querySelector('#accept-resolution').disabled = true;
        document.querySelector('#reopen-ticket').disabled = true;
        reviewMessage.textContent = 'Saving your decision…';
        try {
            const result = await window.api.post('tickets/review', {
                ticket_id: state.selectedTicket.ticket_id,
                action,
                reason,
            });
            reviewDialog.close();
            setGlobalMessage(result.message, true);
            await loadTickets();
        } catch (error) {
            reviewMessage.textContent = error.message;
        } finally {
            document.querySelector('#accept-resolution').disabled = false;
            document.querySelector('#reopen-ticket').disabled = false;
        }
    }

    async function registerAsset() {
        const typeSelect = document.querySelector('#new-asset-type');
        const serialInput = document.querySelector('#new-serial');
        const manufacturerInput = document.querySelector('#new-manufacturer');
        const modelInput = document.querySelector('#new-model');
        if (!typeSelect.reportValidity() || !serialInput.reportValidity()
            || !manufacturerInput.reportValidity() || !modelInput.reportValidity()
            || !document.querySelector('#new-asset-ram').reportValidity()
            || !document.querySelector('#new-asset-processor').reportValidity()
            || !document.querySelector('#new-printer-color-mode').reportValidity()
            || !document.querySelector('#new-printer-duplex').reportValidity()) {
            return;
        }
        const storageListEl = document.querySelector('#new-asset-storage-list');
        const computerSpecsHidden = document.querySelector('#new-computer-specs')?.hidden;
        if (!computerSpecsHidden && storageListEl) {
            const invalidStorage = Array.from(storageListEl.querySelectorAll('.storage-drive-type, .storage-drive-capacity'))
                .some((el) => !el.reportValidity());
            if (invalidStorage) return;
        }

        const typeId = typeSelect.value;
        const serial = serialInput.value.trim();
        const button = document.querySelector('#create-asset-button');
        const photoInput = document.querySelector('#new-asset-photo');
        if (photoInput.files[0]?.size > 2 * 1024 * 1024) {
            setGlobalMessage('Asset photos must be no larger than 2 MB.');
            photoInput.focus();
            return;
        }
        button.disabled = true;
        try {
            const wasEditing = state.editingAssetId !== null;
            const purchasingDate = document.querySelector('#new-asset-purchasing-date')?.value || null;
            const branchReceivedDate = document.querySelector('#new-asset-branch-received-date')?.value || null;
            const periodValue = document.querySelector('#new-asset-warranty-period-value')?.value || null;
            const periodUnit = document.querySelector('#new-asset-warranty-period-unit')?.value || 'years';
            const storageDrives = (window.AssetSpecsUI && storageListEl && !computerSpecsHidden)
                ? window.AssetSpecsUI.readStorageDrives(storageListEl)
                : [];
            const deskGroupSelect = document.querySelector('#new-asset-desk-group');
            const deskGroupNew = document.querySelector('#new-asset-desk-group-new');
            const deskGroupVal = deskGroupSelect ? deskGroupSelect.value : '';
            const payload = {
                asset_type_id: Number(typeId),
                serial_number: serial,
                manufacturer: document.querySelector('#new-manufacturer').value.trim(),
                model: document.querySelector('#new-model').value.trim(),
                purchasing_date: purchasingDate,
                warranty_period_months: normalizeWarrantyMonths(periodValue, periodUnit),
                warranty_period_value: periodValue,
                warranty_period_unit: periodUnit,
                branch_received_date: branchReceivedDate,
                ram_gb: document.querySelector('#new-asset-ram').value || null,
                ram_ddr: document.querySelector('#new-asset-ram-ddr')?.value || null,
                processor_type: document.querySelector('#new-asset-processor').value || null,
                processor_generation: document.querySelector('#new-asset-processor-gen')?.value.trim() || null,
                storage_type: storageDrives[0]?.storage_type || null,
                storage_drives: storageDrives.length ? JSON.stringify(storageDrives) : null,
                desk_group_id: (deskGroupVal && deskGroupVal !== '__new__') ? deskGroupVal : null,
                desk_group_name: (deskGroupVal === '__new__' && deskGroupNew) ? (deskGroupNew.value.trim() || null) : null,
                printer_color_mode: document.querySelector('#new-printer-color-mode').value || null,
                printer_duplex: document.querySelector('#new-printer-duplex').value || null,
                current_condition: wasEditing
                    && document.querySelector('#new-asset-working-toggle').checked === (state.editingAssetCondition === 'working')
                    ? state.editingAssetCondition
                    : (document.querySelector('#new-asset-working-toggle').checked ? 'working' : 'faulty'),
            };
            const formData = new FormData();
            Object.entries(payload).forEach(([key, value]) => {
                if (value !== null) formData.append(key, String(value));
            });
            if (photoInput.files[0]) formData.append('asset_photo', photoInput.files[0]);
            if (wasEditing) formData.append('asset_id', String(state.editingAssetId));
            const result = wasEditing
                ? await window.api.postForm('assets/update', formData)
                : await window.api.postForm('assets', formData);

            await loadDepartmentAssets('');
            await loadAssets();
            state.editingAssetId = null;
            state.editingAssetCondition = null;
            button.textContent = 'Register Asset';
            document.querySelector('#cancel-asset-edit').hidden = true;
            document.querySelector('#register-asset-heading').textContent = 'Register Department Asset';
            document.querySelector('#new-asset-type').value = '';
            document.querySelector('#new-serial').value = '';
            document.querySelector('#new-manufacturer').value = '';
            document.querySelector('#new-model').value = '';
            document.querySelector('#new-asset-purchasing-date').value = '';
            document.querySelector('#new-asset-warranty-period-value').value = '';
            document.querySelector('#new-asset-warranty-period-unit').value = 'years';
            document.querySelector('#new-asset-branch-received-date').value = '';
            updateBranchWarrantyPreview();
            photoInput.value = '';
            document.querySelector('#new-asset-ram').value = '';
            if (document.querySelector('#new-asset-ram-ddr')) document.querySelector('#new-asset-ram-ddr').value = '';
            document.querySelector('#new-asset-processor').value = '';
            if (document.querySelector('#new-asset-processor-gen')) document.querySelector('#new-asset-processor-gen').value = '';
            if (window.AssetSpecsUI && storageListEl) window.AssetSpecsUI.mountStorageList(storageListEl, [], false);
            if (window.AssetDeskGroupUI && deskGroupSelect) {
                window.AssetDeskGroupUI.populateGroupSelect(deskGroupSelect, 0, '', deskGroupNew);
            }
            document.querySelector('#new-printer-color-mode').value = '';
            document.querySelector('#new-printer-duplex').value = '';
            document.querySelector('#new-asset-working-toggle').checked = true;
            updateAssetConditionLabel();
            updateAssetTypeFields();
            setGlobalMessage(result.message, true);
            if (wasEditing) {
                document.querySelector('#ao-bo-sidebar-nav [data-view="department-assets"]').click();
            }
        } catch (error) {
            setGlobalMessage(error.message);
        } finally {
            button.disabled = false;
        }
    }

    function editDepartmentAsset(asset) {
        state.editingAssetId = Number(asset.asset_id);
        state.editingAssetCondition = asset.current_condition || 'unknown';
        document.querySelector('#new-asset-photo').value = '';
        document.querySelector('#new-asset-type').value = String(asset.asset_type_id);
        document.querySelector('#new-serial').value = asset.serial_number || '';
        document.querySelector('#new-manufacturer').value = asset.manufacturer || '';
        document.querySelector('#new-model').value = asset.model || '';
        document.querySelector('#new-asset-purchasing-date').value = asset.purchasing_date ? String(asset.purchasing_date).slice(0, 10) : '';
        document.querySelector('#new-asset-branch-received-date').value = asset.branch_received_date ? String(asset.branch_received_date).slice(0, 10) : '';
        const splitPeriod = splitWarrantyPeriodMonths(asset.warranty_period_months);
        document.querySelector('#new-asset-warranty-period-value').value = splitPeriod.value;
        document.querySelector('#new-asset-warranty-period-unit').value = splitPeriod.unit;
        updateBranchWarrantyPreview();
        document.querySelector('#new-asset-ram').value = asset.ram_gb || '';
        if (document.querySelector('#new-asset-ram-ddr')) document.querySelector('#new-asset-ram-ddr').value = asset.ram_ddr || '';
        document.querySelector('#new-asset-processor').value = asset.processor_type || '';
        if (document.querySelector('#new-asset-processor-gen')) document.querySelector('#new-asset-processor-gen').value = asset.processor_generation || '';
        const storageListEl = document.querySelector('#new-asset-storage-list');
        if (window.AssetSpecsUI && storageListEl) {
            const initialDrives = Array.isArray(asset.storage_drives) && asset.storage_drives.length > 0
                ? asset.storage_drives
                : (asset.storage_type ? [{ storage_type: asset.storage_type, capacity_gb: '' }] : []);
            window.AssetSpecsUI.mountStorageList(storageListEl, initialDrives, false);
        }
        if (window.AssetDeskGroupUI) {
            window.AssetDeskGroupUI.populateGroupSelect(
                document.querySelector('#new-asset-desk-group'),
                0,
                asset.desk_group_id || '',
                document.querySelector('#new-asset-desk-group-new')
            );
        }
        document.querySelector('#new-printer-color-mode').value = asset.printer_color_mode || '';
        document.querySelector('#new-printer-duplex').value =
            asset.printer_duplex === null || asset.printer_duplex === undefined ? '' : String(asset.printer_duplex);
        document.querySelector('#new-asset-working-toggle').checked = asset.current_condition === 'working';
        updateAssetConditionLabel();
        updateAssetTypeFields();
        document.querySelector('#create-asset-button').textContent = 'Save asset changes';
        document.querySelector('#cancel-asset-edit').hidden = false;
        document.querySelector('#register-asset-heading').textContent = 'Edit Department Asset';
        document.querySelector('#ao-bo-sidebar-nav [data-view="register-asset"]').click();
        document.querySelector('#new-serial').focus();
    }

    function cancelAssetEdit() {
        state.editingAssetId = null;
        state.editingAssetCondition = null;
        document.querySelector('#new-asset-photo').value = '';
        document.querySelector('#new-asset-type').value = '';
        document.querySelector('#new-serial').value = '';
        document.querySelector('#new-manufacturer').value = '';
        document.querySelector('#new-model').value = '';
        document.querySelector('#new-asset-purchasing-date').value = '';
        document.querySelector('#new-asset-warranty-period-value').value = '';
        document.querySelector('#new-asset-warranty-period-unit').value = 'years';
        document.querySelector('#new-asset-branch-received-date').value = '';
        updateBranchWarrantyPreview();
        document.querySelector('#new-asset-ram').value = '';
        if (document.querySelector('#new-asset-ram-ddr')) document.querySelector('#new-asset-ram-ddr').value = '';
        document.querySelector('#new-asset-processor').value = '';
        if (document.querySelector('#new-asset-processor-gen')) document.querySelector('#new-asset-processor-gen').value = '';
        const storageListEl = document.querySelector('#new-asset-storage-list');
        if (window.AssetSpecsUI && storageListEl) window.AssetSpecsUI.mountStorageList(storageListEl, [], false);
        if (window.AssetDeskGroupUI) {
            window.AssetDeskGroupUI.populateGroupSelect(
                document.querySelector('#new-asset-desk-group'),
                0,
                '',
                document.querySelector('#new-asset-desk-group-new')
            );
        }
        document.querySelector('#new-printer-color-mode').value = '';
        document.querySelector('#new-printer-duplex').value = '';
        document.querySelector('#new-asset-working-toggle').checked = true;
        updateAssetConditionLabel();
        updateAssetTypeFields();
        document.querySelector('#create-asset-button').textContent = 'Register Asset';
        document.querySelector('#cancel-asset-edit').hidden = true;
        document.querySelector('#register-asset-heading').textContent = 'Register Department Asset';
    }

    async function deleteDepartmentAsset(asset) {
        const confirmed = await window.confirmDialog({
            title: 'Delete Asset',
            message: `Permanently delete asset ${asset.serial_number}? This is only allowed if it has no tickets, maintenance jobs, or operational condition history.`,
            confirmText: 'Delete Asset',
            danger: true
        });
        if (!confirmed) return;
        try {
            const result = await window.api.post('assets/delete', { asset_id: Number(asset.asset_id) });
            if (Number(departmentAssetDetailAsset?.asset_id) === Number(asset.asset_id)) {
                departmentAssetDetailRequest += 1;
                departmentAssetDetailAsset = null;
                departmentAssetDetailDialog.close();
            }

            await Promise.all([loadDepartmentAssets(), loadAssets()]);
            setGlobalMessage(result.message, true);
        } catch (error) {
            setGlobalMessage(error.message);
        }
    }

    transferDepartmentAssetButton.addEventListener('click', async () => {
        if (!departmentAssetDetailAsset || transferDepartmentAssetButton.disabled) return;
        try {
            await window.assetTransferDialog.open(departmentAssetDetailAsset, async (result) => {
                departmentAssetDetailDialog.close();
                setGlobalMessage(result.message || 'Asset transfer recorded.', true);
                await Promise.all([loadDepartmentAssets(), loadAssets()]);
            });
        } catch (error) {
            setGlobalMessage(error.message || 'Unable to open asset transfer.');
        }
    });

    returnDepartmentAssetButton.addEventListener('click', async () => {
        if (!departmentAssetDetailAsset || !departmentAssetDetailAsset.active_transfer_id) return;
        try {
            await window.assetTransferDialog.confirmReturn(
                { asset_transfer_id: departmentAssetDetailAsset.active_transfer_id },
                departmentAssetDetailAsset,
                async (result) => {
                    departmentAssetDetailDialog.close();
                    setGlobalMessage(result.message || 'Asset return confirmed.', true);
                    await Promise.all([loadDepartmentAssets(), loadAssets()]);
                }
            );
        } catch (error) {
            setGlobalMessage(error.message || 'Unable to confirm asset return.');
        }
    });

    async function createSubjectAccount(event) {
        event.preventDefault();
        const form = event.currentTarget;
        if (!form.reportValidity()) return;

        const button = document.querySelector('#create-subject-button');
        const message = document.querySelector('#subject-account-message');
        button.disabled = true;
        message.textContent = '';
        try {
            const values = Object.fromEntries(new FormData(form).entries());
            const result = await window.api.post('subject-accounts', values);
            form.reset();
            populateSubjectOrgFields();
            message.textContent = `${result.message} Username: ${result.account.username}`;
            message.classList.add('success-message');
            loadSubjectAccounts(true).catch((error) => {
                document.querySelector('#subject-account-count').textContent = error.message;
            });
        } catch (error) {
            message.textContent = error.message;
            message.classList.remove('success-message');
        } finally {
            button.disabled = false;
        }
    }

    async function loadSubjectAccounts(refresh = false) {
        if (state.subjectAccountsLoading || (state.subjectAccountsLoaded && !refresh)) return;

        const list = document.querySelector('#subject-account-list');
        const count = document.querySelector('#subject-account-count');
        state.subjectAccountsLoading = true;
        count.textContent = 'Loading subject accounts…';
        list.replaceChildren();

        try {
            const result = await window.api.get('subject-accounts');
            const accounts = Array.isArray(result.accounts) ? result.accounts : [];
            state.subjectAccounts = accounts;
            count.textContent = `${accounts.length} subject account${accounts.length === 1 ? '' : 's'}`;

            if (accounts.length === 0) {
                const row = document.createElement('tr');
                const cell = createTextElement('td', '', 'No subject accounts are registered in your organization unit yet.');
                cell.colSpan = 5;
                row.append(cell);
                list.append(row);
            } else {
                accounts.forEach((account) => {
                    const row = document.createElement('tr');
                    const isActive = account.account_status === 'active';
                    const status = createTextElement(
                        'span',
                        `subject-account-status ${isActive ? 'is-active' : 'is-inactive'}`,
                        isActive ? 'Active' : 'Inactive'
                    );
                    const statusCell = document.createElement('td');
                    statusCell.append(status);
                    const actionsCell = document.createElement('td');
                    const actions = document.createElement('div');
                    actions.className = 'subject-account-actions';
                    const editButton = createTextElement('button', 'btn btn--secondary btn--sm', 'Edit');
                    editButton.type = 'button';
                    editButton.dataset.subjectAction = 'edit';
                    const resetButton = createTextElement('button', 'btn btn--secondary btn--sm', 'Reset password');
                    resetButton.type = 'button';
                    resetButton.dataset.subjectAction = 'reset-password';
                    const deactivateButton = createTextElement(
                        'button',
                        isActive ? 'btn btn--danger btn--sm' : 'btn btn--secondary btn--sm',
                        isActive ? 'Deactivate' : 'Deactivated'
                    );
                    deactivateButton.type = 'button';
                    deactivateButton.dataset.subjectAction = 'deactivate';
                    deactivateButton.disabled = !isActive;
                    actions.append(editButton, resetButton, deactivateButton);
                    actionsCell.append(actions);
                    row.dataset.subjectAccountId = String(account.user_id);
                    row.append(
                        createTextElement('td', '', account.full_name),
                        createTextElement('td', '', account.username),
                        createTextElement('td', '', account.email),
                        statusCell,
                        actionsCell
                    );
                    list.append(row);
                });
            }
            state.subjectAccountsLoaded = true;
        } catch (error) {
            count.textContent = error.message;
            const row = document.createElement('tr');
            const cell = createTextElement('td', '', 'Unable to load subject accounts.');
            cell.colSpan = 5;
            row.append(cell);
            list.append(row);
            throw error;
        } finally {
            state.subjectAccountsLoading = false;
        }
    }

    function openSubjectAccountAction(action, account) {
        if (action === 'edit') {
            document.querySelector('#edit-subject-account-id').value = String(account.user_id);
            document.querySelector('#edit-subject-full-name').value = account.full_name;
            document.querySelector('#edit-subject-username').value = account.username;
            document.querySelector('#edit-subject-email').value = account.email;
            populateSubjectOrgFields();
            const message = document.querySelector('#edit-subject-account-message');
            message.textContent = '';
            message.classList.remove('success-message');
            document.querySelector('#edit-subject-account-dialog').showModal();
            return;
        }
        if (action === 'reset-password') {
            document.querySelector('#reset-subject-password-id').value = String(account.user_id);
            document.querySelector('#reset-subject-password-user').textContent = `Set a new password for ${account.full_name} (${account.username}).`;
            document.querySelector('#reset-subject-password').value = '';
            const message = document.querySelector('#reset-subject-password-message');
            message.textContent = '';
            message.classList.remove('success-message');
            document.querySelector('#reset-subject-password-dialog').showModal();
            document.querySelector('#reset-subject-password').focus();
            return;
        }
        document.querySelector('#deactivate-subject-account-id').value = String(account.user_id);
        document.querySelector('#deactivate-subject-account-user').textContent = `Deactivate ${account.full_name} (${account.username})?`;
        const message = document.querySelector('#deactivate-subject-account-message');
        message.textContent = '';
        message.classList.remove('success-message');
        document.querySelector('#deactivate-subject-account-dialog').showModal();
    }

    async function submitSubjectAccountAction(form, endpoint, messageSelector, buttonSelector, closeDialogSelector) {
        if (!form.reportValidity()) return;
        const button = document.querySelector(buttonSelector);
        const message = document.querySelector(messageSelector);
        button.disabled = true;
        message.textContent = '';
        message.classList.remove('success-message');
        try {
            const values = Object.fromEntries(new FormData(form).entries());
            const result = await window.api.post(endpoint, values);
            message.textContent = result.message;
            message.classList.add('success-message');
            try {
                await loadSubjectAccounts(true);
            } catch (refreshError) {
                document.querySelector('#subject-account-count').textContent =
                    `Saved, but the account list could not be refreshed: ${refreshError.message}`;
            }
            window.setTimeout(() => document.querySelector(closeDialogSelector).close(), 500);
        } catch (error) {
            message.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    }

    // Event Listeners
    document.querySelector('#subject-account-form').addEventListener('submit', createSubjectAccount);
    document.querySelector('#subject-account-list').addEventListener('click', (event) => {
        const button = event.target.closest('[data-subject-action]');
        if (!button || button.disabled) return;
        const row = button.closest('[data-subject-account-id]');
        const accountId = Number(row && row.dataset.subjectAccountId);
        const account = state.subjectAccounts.find((item) => Number(item.user_id) === accountId);
        if (account) openSubjectAccountAction(button.dataset.subjectAction, account);
    });
    document.querySelector('#edit-subject-account-form').addEventListener('submit', (event) => {
        event.preventDefault();
        submitSubjectAccountAction(
            event.currentTarget,
            'subject-accounts/update',
            '#edit-subject-account-message',
            '#save-subject-account',
            '#edit-subject-account-dialog'
        );
    });
    document.querySelector('#reset-subject-password-form').addEventListener('submit', (event) => {
        event.preventDefault();
        submitSubjectAccountAction(
            event.currentTarget,
            'subject-accounts/reset-password',
            '#reset-subject-password-message',
            '#save-subject-password',
            '#reset-subject-password-dialog'
        );
    });
    document.querySelector('#deactivate-subject-account-form').addEventListener('submit', (event) => {
        event.preventDefault();
        submitSubjectAccountAction(
            event.currentTarget,
            'subject-accounts/deactivate',
            '#deactivate-subject-account-message',
            '#confirm-deactivate-subject-account',
            '#deactivate-subject-account-dialog'
        );
    });
    document.querySelector('#cancel-edit-subject-account').addEventListener('click', () => {
        document.querySelector('#edit-subject-account-dialog').close();
    });
    document.querySelector('#cancel-reset-subject-password').addEventListener('click', () => {
        document.querySelector('#reset-subject-password-dialog').close();
    });
    document.querySelector('#cancel-deactivate-subject-account').addEventListener('click', () => {
        document.querySelector('#deactivate-subject-account-dialog').close();
    });
    document.querySelector('#refresh-subject-accounts').addEventListener('click', () => {
        loadSubjectAccounts(true).catch((error) => {
            document.querySelector('#subject-account-count').textContent = error.message;
        });
    });
    if (window.location.hash.slice(1) === 'user-management') {
        loadSubjectAccounts().catch((error) => {
            document.querySelector('#subject-account-count').textContent = error.message;
        });
    }

    ticketForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        setGlobalMessage('');

        if (!document.querySelector('#asset-id').value) {
            setGlobalMessage('Select a device type and matching serial number before submitting the ticket.');
            (ticketDeviceType.value ? ticketAssetSerial : ticketDeviceType).focus();
            return;
        }
        if (!ticketForm.reportValidity()) return;

        const submitButton = document.querySelector('#submit-ticket');
        const wasEditing = editingTicketId !== null;
        submitButton.disabled = true;
        try {
            if (!wasEditing) {
                const selectedOptionText = (selector) => {
                    const select = document.querySelector(selector);
                    return select?.options?.[select.selectedIndex]?.textContent.trim() || '';
                };
                const isOther = document.querySelector('#common-problem')?.value === 'other';
                const attachmentNames = Array.from(document.querySelector('#ticket-attachments')?.files || [])
                    .map((file) => file.name);
                const confirmed = await window.SLRTicketSubmissionConfirmation.confirm([
                    { label: 'Device type', value: selectedOptionText('#ticket-device-type') },
                    { label: 'Serial number', value: ticketAssetSerial?.value?.trim() || '' },
                    { label: 'Problem / issue category', value: selectedOptionText('#common-problem') },
                    ...(isOther
                        ? [{ label: 'Other category', value: document.querySelector('#manual-problem-description')?.value?.trim() || '' }]
                        : []),
                    { label: 'Issue description', value: document.querySelector('#problem-details')?.value?.trim() || '', wide: true },
                    { label: 'Priority', value: selectedOptionText('#ticket-priority') },
                    { label: 'Affected staff member', value: document.querySelector('#worker-name')?.value?.trim() || '' },
                    { label: 'Employee number', value: document.querySelector('#worker-number')?.value?.trim() || 'Not provided' },
                    { label: 'Branch contact number', value: document.querySelector('#ticket-contact-number')?.value?.trim() || '' },
                    { label: 'Attachments', value: attachmentNames.join(', ') || 'None', wide: true },
                ]);
                if (!confirmed) return;
            }

            const formData = new FormData(ticketForm);
            const isOther = document.querySelector('#common-problem').value === 'other';
            formData.set('problem_source', isOther ? 'manual' : 'common');
            if (isOther) {
                formData.delete('common_problem_id');
            } else {
                formData.delete('manual_problem_description');
            }
            const route = wasEditing ? 'tickets/update' : 'tickets';
            if (wasEditing) formData.set('ticket_id', String(editingTicketId));
            const result = await window.api.postForm(route, formData);
            if (wasEditing) cancelTicketEdit();
            else {
                ticketForm.reset();
                const contactInput = document.querySelector('#ticket-contact-number');
                if (contactInput && user && user.contact_number) {
                    contactInput.value = user.contact_number;
                }
                ticketAssetId.value = '';
                updateTicketSerialOptions();
                renderCommonProblemOptions();
                updateProblemSource();
            }
            await Promise.all([
                loadAssets(),
                loadTickets(),
                ...(!wasEditing ? [loadDepartmentAssets()] : []),
            ]);
            setGlobalMessage(
                wasEditing ? `Ticket ${result.ticket_number} was updated.` : `Ticket ${result.ticket_number} was submitted.`,
                true
            );
        } catch (error) {
            setGlobalMessage(error.message);
        } finally {
            submitButton.disabled = false;
        }
    });

    ticketDeviceType.addEventListener('change', () => {
        ticketAssetSerial.value = '';
        updateTicketSerialOptions();
        ticketAssetId.value = '';
        ticketAssetLoadMessage.textContent = '';
        document.querySelector('#common-problem').value = '';
        renderCommonProblemOptions();
    });

    document.querySelector('#scan-serial').addEventListener('click', () => {
        if (!ticketDeviceType.value) {
            setGlobalMessage('Select a device type before scanning a serial number.');
            ticketDeviceType.focus();
            return;
        }
        scannerDialog.showModal();
        window.scannerWidget.start(scannerVideo, scannerMessage, async (serial) => {
            const asset = state.ticketAssets.find((item) =>
                String(item.asset_type_id) === ticketDeviceType.value
                && item.serial_number.toLowerCase() === serial.toLowerCase()
            );
            scannerDialog.close();
            ticketAssetSerial.value = '';
            ticketAssetId.value = '';
            if (asset) {
                selectAsset(asset);
            } else {
                setGlobalMessage(`Scanned serial "${serial}", but no matching asset of the selected device type was found in your organizational unit.`);
            }
        });
    });

    document.querySelector('#close-scanner').addEventListener('click', () => {
        window.scannerWidget.stop(scannerVideo);
        scannerDialog.close();
    });

    scannerDialog.addEventListener('close', () => window.scannerWidget.stop(scannerVideo));
    window.addEventListener('pagehide', () => window.scannerWidget.stop(scannerVideo));

    ticketAssetSerial.addEventListener('input', () => {
        ticketAssetId.value = '';
        ticketAssetSerial.setCustomValidity('Choose a matching serial number.');
        renderTicketAssetResults(ticketAssetSerial.value);
    });
    ticketAssetSerial.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeTicketAssetResults();
        } else if (event.key === 'ArrowDown' && !ticketAssetResults.hidden) {
            const firstOption = ticketAssetResults.querySelector('[role="option"]');
            if (firstOption) {
                event.preventDefault();
                firstOption.focus();
            }
        } else if (event.key === 'Enter' && !ticketAssetResults.hidden) {
            const firstOption = ticketAssetResults.querySelector('[role="option"]');
            if (firstOption) {
                event.preventDefault();
                firstOption.click();
            }
        }
    });
    ticketAssetSearchWrap.addEventListener('focusout', (event) => {
        if (!ticketAssetSearchWrap.contains(event.relatedTarget)) closeTicketAssetResults();
    });

    document.querySelector('#search-department-assets').addEventListener('click', () => {
        loadDepartmentAssets(document.querySelector('#department-asset-search').value.trim());
    });

    document.querySelector('#show-permanent-asset-transfers').addEventListener('click', () => {
        loadDepartmentAssetTransfers('permanent', 'from');
    });
    document.querySelector('#show-temporary-asset-transfers').addEventListener('click', () => {
        loadDepartmentAssetTransfers('temporary', 'from');
    });
    document.querySelector('#department-transfer-direction-from').addEventListener('click', () => {
        loadDepartmentAssetTransfers(state.departmentTransferType, 'from');
    });
    document.querySelector('#department-transfer-direction-to').addEventListener('click', () => {
        loadDepartmentAssetTransfers(state.departmentTransferType, 'to');
    });
    document.querySelector('#back-to-department-assets').addEventListener('click', () => {
        departmentAssetTransfersPanel.hidden = true;
        departmentAssetInventorySection.hidden = false;
        document.querySelectorAll('#show-department-permanent-transfers, #show-department-temporary-transfers').forEach((btn) => {
            btn.classList.remove('is-active');
            btn.setAttribute('aria-pressed', 'false');
        });
        loadDepartmentAssets(state.departmentAssetSearch);
    });

    document.querySelector('#close-department-asset-detail').addEventListener('click', () => {
        departmentAssetDetailRequest += 1;
        departmentAssetDetailAsset = null;
        departmentAssetDetailDialog.close();
    });
    document.querySelector('#x-close-department-asset-detail').addEventListener('click', () => {
        departmentAssetDetailRequest += 1;
        departmentAssetDetailAsset = null;
        departmentAssetDetailDialog.close();
    });
    editDepartmentAssetDetailButton.addEventListener('click', () => {
        if (!departmentAssetDetailAsset) return;
        const asset = departmentAssetDetailAsset;
        departmentAssetDetailRequest += 1;
        departmentAssetDetailAsset = null;
        departmentAssetDetailDialog.close();
        editDepartmentAsset(asset);
    });
    deleteDepartmentAssetDetailButton.addEventListener('click', () => {
        if (departmentAssetDetailAsset) deleteDepartmentAsset(departmentAssetDetailAsset);
    });
    departmentAssetDetailDialog.addEventListener('click', (event) => {
        if (event.target === departmentAssetDetailDialog) {
            event.preventDefault();
            event.stopPropagation();
        }
    });

    document.querySelector('#refresh-department-assets').addEventListener('click', () => {
        loadDepartmentAssets(state.departmentAssetSearch);
    });

    document.querySelector('#export-department-assets-csv').addEventListener('click', () => {
        exportDepartmentAssets('csv');
    });

    document.querySelector('#export-department-assets-pdf').addEventListener('click', () => {
        exportDepartmentAssets('pdf');
    });

    document.querySelector('#load-more-department-assets').addEventListener('click', () => {
        loadDepartmentAssets(state.departmentAssetSearch, true);
    });

    document.querySelector('#department-asset-search').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            loadDepartmentAssets(document.querySelector('#department-asset-search').value.trim());
        }
    });

    document.querySelector('#common-problem').addEventListener('change', updateProblemSource);
    document.querySelector('#cancel-ticket-edit').addEventListener('click', cancelTicketEdit);

    document.querySelector('#create-asset-button').addEventListener('click', registerAsset);
    document.querySelector('#cancel-asset-edit').addEventListener('click', cancelAssetEdit);
    document.querySelector('#new-asset-type').addEventListener('change', updateAssetTypeFields);
    const deptSelectAll = document.querySelector('#department-assets-select-all');
    if (deptSelectAll) {
        deptSelectAll.addEventListener('change', () => {
            departmentAssetList?.querySelectorAll('.dept-asset-select-cb').forEach((cb) => {
                cb.checked = deptSelectAll.checked;
            });
            updateDepartmentAssetSelectionButtons();
        });
    }
    const deptGroupBtn = document.querySelector('#department-group-assets-btn');
    if (deptGroupBtn) {
        deptGroupBtn.addEventListener('click', () => {
            const selectedIds = Array.from(document.querySelectorAll('.dept-asset-select-cb:checked')).map((cb) => Number(cb.value));
            const selectedAssets = state.departmentAssets.filter((a) => selectedIds.includes(Number(a.asset_id)));
            if (!selectedAssets.length || !window.AssetDeskGroupUI) return;
            window.AssetDeskGroupUI.openGroupDevicesModal({
                assets: selectedAssets,
                orgUnitId: 0,
                onSaved: async (res) => {
                    setGlobalMessage(res?.message || 'Devices grouped into desk unit.', true);
                    await loadDepartmentAssets(state.departmentAssetSearch);
                    if (window.AssetDeskGroupUI) {
                        window.AssetDeskGroupUI.populateGroupSelect(
                            document.querySelector('#new-asset-desk-group'),
                            0,
                            '',
                            document.querySelector('#new-asset-desk-group-new')
                        );
                    }
                },
            });
        });
    }
    const deptClearBtn = document.querySelector('#department-clear-asset-selection-btn');
    if (deptClearBtn) {
        deptClearBtn.addEventListener('click', () => {
            if (deptSelectAll) deptSelectAll.checked = false;
            departmentAssetList?.querySelectorAll('.dept-asset-select-cb').forEach((cb) => { cb.checked = false; });
            updateDepartmentAssetSelectionButtons();
        });
    }
    const deptManageDeskBtn = document.querySelector('#department-manage-desk-groups-btn');
    if (deptManageDeskBtn) {
        deptManageDeskBtn.addEventListener('click', () => {
            if (window.AssetDeskGroupUI) {
                window.AssetDeskGroupUI.openManageDeskGroupsModal({
                    onChanged: async () => { await loadDepartmentAssets(state.departmentAssetSearch); },
                });
            }
        });
    }
    const deptUngroupBtn = document.querySelector('#department-ungroup-assets-btn');
    if (deptUngroupBtn) {
        deptUngroupBtn.addEventListener('click', async () => {
            const selectedIds = Array.from(document.querySelectorAll('.dept-asset-select-cb:checked')).map((cb) => Number(cb.value));
            if (!selectedIds.length) return;
            try {
                const res = await window.api.post('asset-groups/assign', {
                    desk_group_id: null,
                    asset_ids: selectedIds,
                });
                setGlobalMessage(res.message || 'Selected devices ungrouped.', true);
                await loadDepartmentAssets(state.departmentAssetSearch);
            } catch (err) {
                setGlobalMessage(err.message || 'Unable to ungroup selected devices.');
            }
        });
    }
    document.querySelector('#new-asset-working-toggle').addEventListener('change', updateAssetConditionLabel);
    [
        '#new-asset-purchasing-date',
        '#new-asset-branch-received-date',
        '#new-asset-warranty-period-value',
        '#new-asset-warranty-period-unit',
    ].forEach((selector) => {
        const el = document.querySelector(selector);
        if (el) {
            el.addEventListener('input', updateBranchWarrantyPreview);
            el.addEventListener('change', updateBranchWarrantyPreview);
        }
    });

    document.querySelector('#refresh-tickets').addEventListener('click', async () => {
        try {
            await loadTickets();
            setGlobalMessage('Ticket list refreshed.', true);
        } catch (error) {
            setGlobalMessage(error.message);
        }
    });

    document.querySelector('#ao-bo-add-asset-btn')?.addEventListener('click', () => {
        cancelAssetEdit();
        switchView('register-asset');
    });
    document.querySelector('#ao-bo-add-subject-btn')?.addEventListener('click', () => {
        switchView('create-subject');
    });
    document.querySelector('#ao-bo-new-ticket-btn')?.addEventListener('click', () => {
        switchView('create-ticket');
    });
    document.querySelector('#ao-bo-needs-review-filter-btn')?.addEventListener('click', () => {
        document.querySelector('[data-action="show-pending-reviews"]')?.click();
        const pendingQueue = document.querySelector('#pending-review-queue');
        if (pendingQueue) {
            pendingQueue.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
    document.querySelector('#search-tickets').addEventListener('click', () => {
        state.ticketSearchColumn = document.querySelector('#ticket-search-column').value;
        state.ticketSearchTerm = document.querySelector('#ticket-search-term').value.trim();
        loadTickets().catch((error) => setGlobalMessage(error.message));
    });
    document.querySelector('#clear-ticket-search').addEventListener('click', () => {
        document.querySelector('#ticket-search-term').value = '';
        state.ticketSearchTerm = '';
        loadTickets().catch((error) => setGlobalMessage(error.message));
    });
    document.querySelector('#ticket-search-term').addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            document.querySelector('#search-tickets').click();
        }
    });

    document.querySelector('#refresh-pending-reviews').addEventListener('click', () => {
        requestPendingReviews();
    });
    document.querySelector('#load-more-reviews').addEventListener('click', () => {
        loadPendingReviews(true);
    });

    const ticketSummaryGrid = document.querySelector('.ticket-summary-section .kpi-grid');
    const ticketFilterCards = Array.from(ticketSummaryGrid.querySelectorAll('[data-ticket-filter]'));
    const pendingReviewCard = ticketSummaryGrid.querySelector('[data-action="show-pending-reviews"]');
    const showPendingReviews = () => {
        openPendingReviews();
    };
    pendingReviewCard.addEventListener('click', showPendingReviews);
    pendingReviewCard.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            showPendingReviews();
        }
    });

    const selectTicketFilter = (filter) => {
        if (!ticketFilterCards.some((card) => card.dataset.ticketFilter === filter)) return;
        state.ticketFilter = filter;
        ticketFilterCards.forEach((card) => {
            const isSelected = card.dataset.ticketFilter === filter;
            card.classList.toggle('active', isSelected);
            card.setAttribute('aria-pressed', String(isSelected));
        });
        loadTickets().catch((error) => setGlobalMessage(error.message));
    };

    ticketSummaryGrid.addEventListener('click', (event) => {
        const card = event.target.closest('[data-ticket-filter]');
        if (card) selectTicketFilter(card.dataset.ticketFilter);
    });
    ticketSummaryGrid.addEventListener('keydown', (event) => {
        const card = event.target.closest('[data-ticket-filter]');
        if (card && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            selectTicketFilter(card.dataset.ticketFilter);
        }
    });

    document.querySelector('#load-more-tickets').addEventListener('click', () => {
        loadTickets(true).catch((error) => setGlobalMessage(error.message));
    });

    // =========================================================================
    // AO/BO EQUIPMENT DISPATCH, COLLECTION & PRINTABLE DOCKET MODALS
    // =========================================================================
    const dispatchDeviceDialog = document.querySelector('#dispatch-device-dialog');
    const dispatchDeviceForm = document.querySelector('#dispatch-device-form');
    const cancelDispatchBtn = document.querySelector('#cancel-dispatch-device');

    function openDispatchModal(ticket) {
        if (!dispatchDeviceDialog) return;
        document.querySelector('#dispatch-ticket-id').value = ticket.ticket_id;
        dispatchDeviceForm.reset();
        document.querySelector('#dispatch-dialog-message').textContent = '';

        const summaryBox = document.querySelector('#dispatch-handover-summary');
        if (summaryBox) {
            summaryBox.innerHTML = `
                <strong>Ticket:</strong> ${escapeHtml(ticket.ticket_number)} &bull; <strong>Asset:</strong> ${escapeHtml(ticket.serial_number)} (${escapeHtml(ticket.type_name || 'Hardware')})<br>
                <strong>Destination:</strong> GMR Office ICT Branch<br>
                <strong>Technician:</strong> ${escapeHtml(ticket.assigned_technician_name || 'Assigned Workshop Technician')}
            `;
        }
        dispatchDeviceDialog.showModal();
    }

    if (cancelDispatchBtn) cancelDispatchBtn.addEventListener('click', () => dispatchDeviceDialog.close());

    if (dispatchDeviceForm) {
        dispatchDeviceForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#dispatch-dialog-message');
            msgEl.textContent = '';
            const submitBtn = document.querySelector('#confirm-dispatch-device');
            const ticketId = Number(document.querySelector('#dispatch-ticket-id').value);

            try {
                submitBtn.disabled = true;
                const carrierName = document.querySelector('#dispatch-carrier-name').value.trim();
                const carrierPhone = document.querySelector('#dispatch-carrier-phone').value.trim();
                const notes = document.querySelector('#dispatch-notes').value.trim();

                const res = await window.api.post('tickets/dispatch-device', {
                    ticket_id: ticketId,
                    carrier_name: carrierName,
                    carrier_contact: carrierPhone,
                    carrier_phone: carrierPhone,
                    notes: notes,
                });
                if (res.status === 'success') {
                    dispatchDeviceDialog.close();

                    const officerName = user?.full_name || user?.username || 'Department Officer';
                    if (state.selectedTicket && Number(state.selectedTicket.ticket_id) === ticketId) {
                        state.selectedTicket.status = 'device_in_transit';
                        state.selectedTicket.ticket_status = 'device_in_transit';
                        if (!Array.isArray(state.selectedTicket.handovers)) {
                            state.selectedTicket.handovers = [];
                        }
                        const newHandover = {
                            expected_recipient_name: 'GMR Office ICT Branch',
                            carrier_name: carrierName,
                            carrier_contact: carrierPhone,
                            notes: notes,
                            dispatched_at: new Date().toISOString(),
                            handed_over_by_name: officerName,
                            dispatch_status: 'dispatched'
                        };
                        state.selectedTicket.handovers.push(newHandover);
                        state.selectedTicket.latest_handover = newHandover;
                        openTicketDetails(state.selectedTicket);
                    }

                    setGlobalMessage('Equipment dispatched successfully. Click "Print Ticket" below if you need a paper copy.');
                    await loadTickets();
                }
            } catch (err) {
                msgEl.textContent = err.message || 'Unable to record dispatch.';
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

    const confirmCollectionDialog = document.querySelector('#confirm-collection-dialog');
    const confirmCollectionForm = document.querySelector('#confirm-collection-form');
    const cancelConfirmCollectionBtn = document.querySelector('#cancel-confirm-collection');
    const collectionStatusSelect = document.querySelector('#collect-is-working');
    const collectionNotesInput = document.querySelector('#collect-notes');
    const collectionNotesRequired = document.querySelector('#collect-notes-required');
    const submitCollectionBtn = document.querySelector('#submit-confirm-collection');

    function updateCollectionOutcome() {
        const isWorking = collectionStatusSelect.value === 'yes';
        collectionNotesInput.required = !isWorking;
        collectionNotesRequired.hidden = isWorking;
        submitCollectionBtn.textContent = isWorking
            ? '✓ Confirm Collection & Close Ticket'
            : 'Reopen Ticket for Repair';
        submitCollectionBtn.style.background = isWorking ? '#2e7d32' : 'var(--slr-maroon, #772221)';
    }

    if (collectionStatusSelect) {
        collectionStatusSelect.addEventListener('change', updateCollectionOutcome);
    }

    function openConfirmCollectionModal(ticket) {
        if (!confirmCollectionDialog) return;
        document.querySelector('#collect-ticket-id').value = ticket.ticket_id;
        confirmCollectionForm.reset();
        updateCollectionOutcome();
        document.querySelector('#collect-dialog-message').textContent = '';

        if (user) {
            document.querySelector('#collect-received-by').value = user.full_name || '';
            document.querySelector('#collect-employee-no').value = user.employee_number || '';
        }

        const summaryBox = document.querySelector('#collect-ticket-summary');
        if (summaryBox) {
            summaryBox.innerHTML = `
                <strong>Ticket:</strong> ${escapeHtml(ticket.ticket_number)} &bull; <strong>Asset:</strong> ${escapeHtml(ticket.serial_number)}<br>
                <strong>Technician Resolution:</strong> ${escapeHtml(ticket.resolution_summary || 'Repaired and bench tested operational')}
            `;
        }
        confirmCollectionDialog.showModal();
    }

    if (cancelConfirmCollectionBtn) cancelConfirmCollectionBtn.addEventListener('click', () => confirmCollectionDialog.close());

    if (confirmCollectionForm) {
        confirmCollectionForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const msgEl = document.querySelector('#collect-dialog-message');
            msgEl.textContent = '';
            const submitBtn = submitCollectionBtn;
            const ticketId = Number(document.querySelector('#collect-ticket-id').value);

            try {
                submitBtn.disabled = true;
                const isWorking = collectionStatusSelect.value === 'yes';
                const res = await window.api.post('tickets/confirm-collected', {
                    ticket_id: ticketId,
                    collector_name: document.querySelector('#collect-received-by').value.trim(),
                    collector_employee_no: document.querySelector('#collect-employee-no').value.trim(),
                    is_working: isWorking,
                    notes: collectionNotesInput.value.trim(),
                });
                if (res.status === 'success') {
                    confirmCollectionDialog.close();
                    ticketDetailDialog.close();
                    setGlobalMessage(isWorking
                        ? 'Device collection confirmed. Ticket closed.'
                        : 'Device collection recorded. Ticket reopened for further repair.');
                    await loadTickets();
                }
            } catch (err) {
                msgEl.textContent = err.message || 'Unable to confirm collection.';
            } finally {
                submitBtn.disabled = false;
            }
        });
    }

    function triggerOfficialTicketPrint(ticket) {
        if (!ticket) return;
        openTicketDetails(ticket);
        const genDateEl = document.querySelector('#print-ticket-generated-date');
        if (genDateEl) genDateEl.textContent = new Date().toLocaleString();
        document.body.classList.add('printing-ticket-summary');
        window.print();
    }

    document.querySelector('#cancel-review').addEventListener('click', () => reviewDialog.close());
    document.querySelector('#close-ticket-detail').addEventListener('click', () => ticketDetailDialog.close());
    ticketDetailDepartmentRejectButton.addEventListener('click', () => {
        const ticket = state.selectedTicket;
        if (!ticket) return;
        ticketDetailDialog.close();
        openDepartmentRejectDialog(ticket);
    });
    ticketDetailDepartmentAcceptButton.addEventListener('click', () => {
        const ticket = state.selectedTicket;
        if (!ticket) return;
        ticketDetailDialog.close();
        void reviewDepartmentTicket(ticket.ticket_id, 'accept');
    });
    printTicketSummaryButton.addEventListener('click', () => {
        if (!state.selectedTicket) return;
        triggerOfficialTicketPrint(state.selectedTicket);
    });
    window.addEventListener('afterprint', () => {
        document.body.classList.remove('printing-ticket-summary');
    });
    ticketDetailReviewButton.addEventListener('click', () => {
        const ticket = state.selectedTicket;
        ticketDetailDialog.close();
        if (ticket) openReview(ticket);
    });
    document.querySelector('#cancel-department-reject').addEventListener('click', () => {
        departmentRejectDialog.close();
        departmentRejectTicketId = null;
    });
    departmentRejectForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const reason = departmentRejectReason.value.trim();
        if (!departmentRejectTicketId || reason.length < 5 || reason.length > 2000) {
            departmentRejectMessage.textContent = 'Enter a rejection reason between 5 and 2,000 characters.';
            return;
        }
        confirmDepartmentReject.disabled = true;
        void reviewDepartmentTicket(departmentRejectTicketId, 'reject', reason)
            .finally(() => { confirmDepartmentReject.disabled = false; });
    });
    document.querySelector('#accept-resolution').addEventListener('click', () => sendResolutionReview('accept'));

    document.querySelector('#review-form').addEventListener('submit', (event) => {
        event.preventDefault();
        const reason = document.querySelector('#reopen-reason').value.trim();
        if (!reason) {
            reviewMessage.textContent = 'Enter a reason before reopening the ticket.';
            return;
        }
        sendResolutionReview('reopen', reason);
    });

    const reopenClosedDialog = document.querySelector('#reopen-closed-dialog');
    const reopenClosedForm = document.querySelector('#reopen-closed-form');
    const reopenClosedReason = document.querySelector('#reopen-closed-reason');
    const reopenClosedMessage = document.querySelector('#reopen-closed-message');
    const cancelReopenClosed = document.querySelector('#cancel-reopen-closed');
    const reopenClosedTicketBtn = document.querySelector('#reopen-closed-ticket-btn');

    function openReopenClosedModal(ticket) {
        state.selectedTicket = ticket;
        if (reopenClosedReason) reopenClosedReason.value = '';
        if (reopenClosedMessage) reopenClosedMessage.textContent = '';
        if (ticketDetailDialog && ticketDetailDialog.open) ticketDetailDialog.close();
        if (reopenClosedDialog) reopenClosedDialog.showModal();
    }

    if (reopenClosedTicketBtn) {
        reopenClosedTicketBtn.addEventListener('click', () => {
            if (state.selectedTicket) openReopenClosedModal(state.selectedTicket);
        });
    }

    if (cancelReopenClosed && reopenClosedDialog) {
        cancelReopenClosed.addEventListener('click', () => reopenClosedDialog.close());
    }

    if (reopenClosedForm) {
        reopenClosedForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!state.selectedTicket) return;
            const reason = reopenClosedReason ? reopenClosedReason.value.trim() : '';
            if (!reason) {
                if (reopenClosedMessage) reopenClosedMessage.textContent = 'Enter a reason before reopening this ticket.';
                return;
            }
            const submitBtn = document.querySelector('#confirm-reopen-closed');
            if (submitBtn) submitBtn.disabled = true;
            if (reopenClosedMessage) reopenClosedMessage.textContent = 'Reopening ticket…';
            try {
                const result = await window.api.post('tickets/reopen', {
                    ticket_id: state.selectedTicket.ticket_id,
                    reason,
                });
                if (reopenClosedDialog) reopenClosedDialog.close();
                setGlobalMessage(result.message || 'Ticket reopened successfully.', true);
                await loadTickets();
            } catch (err) {
                if (reopenClosedMessage) reopenClosedMessage.textContent = err.message || 'Failed to reopen ticket.';
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }

    // Initial data hydration
    const deptAssetUnit = document.querySelector('#department-asset-unit');
    if (deptAssetUnit) {
        deptAssetUnit.textContent = user.parent_unit_name 
            ? `${user.parent_unit_name} / ${user.organization_unit || user.unit_name}`
            : (user.organization_unit || user.unit_name || 'your department');
    }
    populateSubjectOrgFields();
    updateProblemSource();
    await Promise.all([
        loadAssets(),
        loadDepartmentAssets(),
        loadAssetTypes(),
        loadCommonProblems(),
        loadTickets(),
        loadPendingReviews(),
        loadDepartmentTransferBadges(),
    ]);
    const urlParams = new URLSearchParams(window.location.search);
    const viewFromQuery = urlParams.get('view');
    const transferTypeFromQuery = urlParams.get('transfer_type');
    if (viewFromQuery && allowedViews.has(viewFromQuery)) {
        switchView(viewFromQuery);
        if (viewFromQuery === 'department-assets' && (transferTypeFromQuery === 'permanent' || transferTypeFromQuery === 'temporary')) {
            await loadDepartmentAssetTransfers(transferTypeFromQuery, 'to');
        }
    }
    if (window.location.hash === '#pending-review') await openPendingReviews();
    if (window.AssetSpecsUI) {
        window.AssetSpecsUI.mountStorageList(document.querySelector('#new-asset-storage-list'), [], false);
    }
    if (window.AssetDeskGroupUI) {
        window.AssetDeskGroupUI.populateGroupSelect(
            document.querySelector('#new-asset-desk-group'),
            0,
            '',
            document.querySelector('#new-asset-desk-group-new')
        );
    }
    updateAssetTypeFields();
    await focusTicketFromQuery();
});
