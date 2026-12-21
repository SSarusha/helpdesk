'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const serviceProviders = [
        ['slt', 'SLT'],
        ['dialog', 'Dialog'],
        ['mobitel', 'Mobitel'],
        ['hutch', 'Hutch'],
    ];

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        })[char]);
    }

    function setMessage(element, message, isError = false) {
        if (!element) return;
        element.textContent = message;
        element.classList.toggle('is-error', isError);
        element.classList.toggle('is-success', !isError && Boolean(message));
    }

    function currentDateText() {
        const now = new Date();
        return [
            now.getFullYear(),
            String(now.getMonth() + 1).padStart(2, '0'),
            String(now.getDate()).padStart(2, '0'),
        ].join('-');
    }

    function isExpiredConnection(conn) {
        return Boolean(conn && conn.expiry_date && conn.expiry_date < currentDateText());
    }

    function formatTimestamp(value, user = '') {
        if (!value) return 'Not recorded';
        return `${value.replace('T', ' ').slice(0, 16)}${user ? ` by ${user}` : ''}`;
    }

    function formatPrice(value) {
        if (value === null || value === undefined || value === '') return '—';
        const num = Number(value);
        if (Number.isNaN(num)) return '—';
        return `LKR ${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    function buildRenewalDraft(record) {
        return {
            connection_number: record.connection_number || '',
            service_provider: record.service_provider || '',
            package_name: record.package_name || '',
            package_price: record.package_price !== null && record.package_price !== undefined ? record.package_price : '',
            reload_date: currentDateText(),
            expiry_date: '',
        };
    }

    function providerLabel(value) {
        const key = String(value || '').toLowerCase();
        return serviceProviders.find(([code]) => code === key)?.[1] || value || '';
    }

    function formatBranchContact(branch) {
        const parts = [];
        if (branch.contact_phone) parts.push(`Landline: ${branch.contact_phone}`);
        if (branch.intercom_extension) parts.push(`Ext: ${branch.intercom_extension}`);
        return parts.length ? parts.join(' · ') : 'Not recorded';
    }

    function makeProviderOptions(selectedValue = '') {
        const selected = String(selectedValue || '').toLowerCase();
        return `<option value="">Select provider</option>${serviceProviders.map(([value, label]) => (
            `<option value="${value}"${selected === value ? ' selected' : ''}>${label}</option>`
        )).join('')}`;
    }

    function openDialog(dialog) {
        if (!dialog) return;
        if (typeof dialog.showModal === 'function') {
            if (!dialog.open) dialog.showModal();
        } else {
            dialog.setAttribute('open', 'open');
        }
    }

    function closeDialog(dialog) {
        if (!dialog) return;
        if (typeof dialog.close === 'function') {
            if (dialog.open) dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }

    function createConnectionRow(conn = {}, index = 0, allowRemove = true) {
        const row = document.createElement('div');
        row.className = 'network-connection-row';
        row.dataset.connectionId = conn.connection_id ? String(conn.connection_id) : '';
        const priceVal = conn.package_price !== null && conn.package_price !== undefined ? String(conn.package_price) : '';
        row.innerHTML = `
            <div class="network-connection-row-header">
                <span class="network-connection-row-title">Connection #${index + 1}</span>
                ${allowRemove ? '<button type="button" class="network-delete-button" data-remove-connection>Remove</button>' : ''}
            </div>
            <div class="network-connection-grid">
                <label class="network-field">
                    <span>Connection Number <strong aria-hidden="true">*</strong></span>
                    <input type="text" name="connection_number" maxlength="100" required placeholder="e.g. 0112345678 / Circuit ID" value="${escapeHtml(conn.connection_number || '')}">
                </label>
                <label class="network-field">
                    <span>Service Provider <strong aria-hidden="true">*</strong></span>
                    <select name="service_provider" required>
                        ${makeProviderOptions(conn.service_provider)}
                    </select>
                </label>
                <label class="network-field">
                    <span>Package Name <strong aria-hidden="true">*</strong></span>
                    <input type="text" name="package_name" maxlength="255" required placeholder="Package name or plan" value="${escapeHtml(conn.package_name || '')}">
                </label>
                <label class="network-field">
                    <span>Package Price (LKR) <strong aria-hidden="true">*</strong></span>
                    <input type="number" name="package_price" min="0" max="9999999.99" step="0.01" required placeholder="e.g. 2500.00" value="${escapeHtml(priceVal)}">
                </label>
                <label class="network-field">
                    <span>Reload Date <strong aria-hidden="true">*</strong></span>
                    <input type="date" name="reload_date" required value="${escapeHtml(conn.reload_date || '')}">
                </label>
                <label class="network-field">
                    <span>Expiry Date <strong aria-hidden="true">*</strong></span>
                    <input type="date" name="expiry_date" required value="${escapeHtml(conn.expiry_date || '')}">
                </label>
            </div>
        `;
        return row;
    }

    function syncConnectionRowTitles(container) {
        const rows = Array.from(container.querySelectorAll('.network-connection-row'));
        rows.forEach((row, idx) => {
            const title = row.querySelector('.network-connection-row-title');
            if (title) title.textContent = `Connection #${idx + 1}`;
            const removeBtn = row.querySelector('[data-remove-connection]');
            if (removeBtn) removeBtn.hidden = rows.length <= 1;
        });
    }

    function setConnectionRows(container, connections = []) {
        container.replaceChildren();
        const list = connections.length ? connections : [{}];
        list.forEach((conn, idx) => {
            container.appendChild(createConnectionRow(conn, idx, true));
        });
        syncConnectionRowTitles(container);
    }

    function collectConnections(container, messageEl) {
        const rows = Array.from(container.querySelectorAll('.network-connection-row'));
        const payload = [];
        for (const row of rows) {
            const connectionNumber = row.querySelector('[name="connection_number"]').value.trim();
            const serviceProvider = row.querySelector('[name="service_provider"]').value.trim();
            const packageName = row.querySelector('[name="package_name"]').value.trim();
            const packagePrice = row.querySelector('[name="package_price"]').value;
            const reloadDate = row.querySelector('[name="reload_date"]').value;
            const expiryDateEl = row.querySelector('[name="expiry_date"]');
            const expiryDate = expiryDateEl.value;
            if (expiryDate < reloadDate) {
                setMessage(messageEl, 'The expiry date cannot be before the reload date.', true);
                expiryDateEl.focus();
                return null;
            }
            const item = {
                connection_number: connectionNumber,
                service_provider: serviceProvider,
                package_name: packageName,
                package_price: packagePrice,
                reload_date: reloadDate,
                expiry_date: expiryDate,
            };
            if (row.dataset.connectionId) {
                item.connection_id = Number(row.dataset.connectionId);
            }
            payload.push(item);
        }
        return payload;
    }

    // -------------------------------------------------------------------------
    // Officer / Branch View
    // -------------------------------------------------------------------------
    const officerDialog = document.querySelector('#branch-network-dialog');
    const officerDialogTitle = document.querySelector('#branch-network-dialog-title');
    const officerOpenModalBtn = document.querySelector('#open-branch-network-modal');
    const officerForm = document.querySelector('#branch-network-form');
    const officerMessage = document.querySelector('#branch-network-message');
    const officerModalMessage = document.querySelector('#branch-network-modal-message');
    const officerTableBody = document.querySelector('#branch-network-records');
    const officerHistoryBody = document.querySelector('#branch-network-expired-records');
    const officerBranchName = document.querySelector('#branch-network-unit-name');
    const officerLandline = document.querySelector('#branch-network-landline');
    const officerIntercom = document.querySelector('#branch-network-intercom');
    const officerConnectionsList = document.querySelector('#branch-network-connections-list');
    const officerAddConnBtn = document.querySelector('#branch-add-connection-btn');
    const officerSaveButton = document.querySelector('#branch-network-save');
    const officerCancelButton = document.querySelector('#branch-network-cancel');
    let officerNetwork = null;
    let officerHistory = [];
    let officerEditingConnectionId = null;

    function setOfficerBranchMeta(network) {
        if (officerBranchName) {
            const contactText = formatBranchContact(network);
            officerBranchName.textContent = network.unit_name
                ? `Branch: ${network.unit_name} (${contactText})`
                : 'Your branch';
        }
        if (officerLandline) officerLandline.value = network.contact_phone || '';
        if (officerIntercom) officerIntercom.value = network.intercom_extension || '';
    }

    function openOfficerModal(conn = null, titleOverride = '') {
        setMessage(officerModalMessage, '');
        if (officerNetwork) setOfficerBranchMeta(officerNetwork);
        if (conn && conn.connection_id) {
            officerEditingConnectionId = Number(conn.connection_id);
            if (officerDialogTitle) officerDialogTitle.textContent = titleOverride || 'Edit Network Connection';
            setConnectionRows(officerConnectionsList, [conn]);
            if (officerAddConnBtn) officerAddConnBtn.hidden = false;
            if (officerSaveButton) officerSaveButton.textContent = 'Save Changes';
        } else {
            officerEditingConnectionId = null;
            if (officerDialogTitle) officerDialogTitle.textContent = titleOverride || 'Add Network Connection';
            setConnectionRows(officerConnectionsList, [conn || {}]);
            if (officerAddConnBtn) officerAddConnBtn.hidden = false;
            if (officerSaveButton) officerSaveButton.textContent = 'Save Network Details';
        }
        openDialog(officerDialog);
    }

    function renderOfficerNetwork(network, history = []) {
        if (!officerTableBody) return;
        const connections = Array.isArray(network.connections) ? network.connections : [];
        if (!connections.length) {
            officerTableBody.innerHTML = '<tr><td colspan="9" class="network-empty-cell">No network connections saved for this branch.</td></tr>';
        } else {
            officerTableBody.innerHTML = connections.map((conn) => {
                const updatedText = formatTimestamp(conn.updated_at, conn.updated_by_name);
                const expired = isExpiredConnection(conn);
                const actions = expired
                    ? '<span class="network-readonly-label">Read only</span>'
                    : `<div class="network-row-actions">
                        <button type="button" class="network-secondary-button" data-network-action="edit" data-connection-id="${escapeHtml(conn.connection_id)}">Edit</button>
                        <button type="button" class="network-delete-button" data-network-action="delete" data-connection-id="${escapeHtml(conn.connection_id)}">Delete</button>
                    </div>`;
                return `
                    <tr>
                        <td>${escapeHtml(conn.connection_number || '')}</td>
                        <td>${escapeHtml(providerLabel(conn.service_provider))}</td>
                        <td>${escapeHtml(conn.package_name || '')}</td>
                        <td>${escapeHtml(formatPrice(conn.package_price))}</td>
                        <td>${escapeHtml(conn.reload_date || '')}</td>
                        <td>${escapeHtml(conn.expiry_date || '')}</td>
                        <td class="network-updated-cell">${escapeHtml(updatedText)}</td>
                        <td><span class="network-record-status${expired ? ' is-expired' : ''}">${expired ? 'Expired' : 'Current'}</span></td>
                        <td>${actions}</td>
                    </tr>`;
            }).join('');
        }

        if (officerHistoryBody) {
            officerHistoryBody.innerHTML = history.length ? history.map((record) => {
                const updatedText = formatTimestamp(record.updated_at, record.updated_by_name);
                const archivedText = formatTimestamp(record.archived_at);
                return `
                    <tr>
                        <td>${escapeHtml(record.connection_number || '—')}</td>
                        <td>${escapeHtml(providerLabel(record.service_provider) || record.connection_type || '—')}</td>
                        <td>${escapeHtml(record.package_name || '')}</td>
                        <td>${escapeHtml(formatPrice(record.package_price))}</td>
                        <td>${escapeHtml(record.reload_date || '')}</td>
                        <td>${escapeHtml(record.expiry_date || '')}</td>
                        <td class="network-updated-cell">${escapeHtml(updatedText)}</td>
                        <td>${escapeHtml(archivedText)}</td>
                        <td>
                            <button type="button" class="network-secondary-button" data-network-action="renew" data-history-id="${escapeHtml(record.history_id)}">Renew</button>
                        </td>
                    </tr>`;
            }).join('') : '<tr><td colspan="9" class="network-empty-cell">No expired packages for this branch.</td></tr>';
        }
    }

    async function refreshOfficer() {
        if (!officerTableBody) return;
        setMessage(officerMessage, 'Loading branch network details...');
        try {
            const response = await window.api.get('network');
            officerNetwork = response.network || {};
            officerHistory = response.history || [];
            setOfficerBranchMeta(officerNetwork);
            renderOfficerNetwork(officerNetwork, officerHistory);
            setMessage(officerMessage, '');
        } catch (error) {
            const unitNameEl = document.querySelector('#branch-network-unit-name');
            if (unitNameEl) unitNameEl.textContent = 'Unavailable for this organizational unit.';
            if (officerTableBody) officerTableBody.innerHTML = '<tr><td colspan="6" class="empty-cell">No network connections available.</td></tr>';
            if (officerHistoryBody) officerHistoryBody.innerHTML = '<tr><td colspan="4" class="empty-cell">No expired packages.</td></tr>';
            if (officerOpenModalBtn) officerOpenModalBtn.disabled = true;
            setMessage(officerMessage, error.message || 'Unable to load branch network details.', true);
        }
    }

    if (officerForm && officerConnectionsList) {
        if (officerOpenModalBtn) {
            officerOpenModalBtn.addEventListener('click', () => openOfficerModal(null));
        }
        if (officerCancelButton) {
            officerCancelButton.addEventListener('click', () => closeDialog(officerDialog));
        }

        if (officerAddConnBtn) {
            officerAddConnBtn.addEventListener('click', () => {
                const count = officerConnectionsList.querySelectorAll('.network-connection-row').length;
                officerConnectionsList.appendChild(createConnectionRow({}, count, true));
                syncConnectionRowTitles(officerConnectionsList);
            });
        }

        officerConnectionsList.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('[data-remove-connection]');
            if (!removeBtn) return;
            const row = removeBtn.closest('.network-connection-row');
            if (row && officerConnectionsList.querySelectorAll('.network-connection-row').length > 1) {
                row.remove();
                syncConnectionRowTitles(officerConnectionsList);
            }
        });

        officerForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!officerForm.reportValidity()) return;

            const connections = collectConnections(officerConnectionsList, officerModalMessage);
            if (!connections) return;

            officerSaveButton.disabled = true;
            setMessage(officerModalMessage, officerEditingConnectionId ? 'Updating connection...' : 'Saving network connections...');
            try {
                const response = await window.api.post('network', {
                    contact_phone: officerLandline ? officerLandline.value.trim() : '',
                    intercom_extension: officerIntercom ? officerIntercom.value.trim() : '',
                    connections,
                });
                officerNetwork = response.network || {};
                officerHistory = response.history || [];
                setOfficerBranchMeta(officerNetwork);
                renderOfficerNetwork(officerNetwork, officerHistory);
                closeDialog(officerDialog);
                setMessage(officerMessage, response.message || 'Branch network connections saved.');
            } catch (error) {
                if (/expired/i.test(error.message || '')) {
                    await refreshOfficer();
                }
                setMessage(officerModalMessage, error.message || 'Unable to save branch network details.', true);
            } finally {
                officerSaveButton.disabled = false;
            }
        });

        const refreshButton = document.querySelector('#refresh-branch-network');
        if (refreshButton) refreshButton.addEventListener('click', refreshOfficer);

        if (officerTableBody) {
            officerTableBody.addEventListener('click', async (event) => {
                const button = event.target.closest('[data-network-action]');
                if (!button || !officerNetwork) return;

                const connectionId = Number(button.dataset.connectionId);
                const conn = (officerNetwork.connections || []).find((c) => Number(c.connection_id) === connectionId);
                if (!conn) return;

                if (button.dataset.networkAction === 'edit') {
                    if (isExpiredConnection(conn)) {
                        await refreshOfficer();
                        setMessage(officerMessage, 'This package has expired and is read-only.', true);
                        return;
                    }
                    openOfficerModal(conn);
                    return;
                }

                if (isExpiredConnection(conn)) {
                    await refreshOfficer();
                    setMessage(officerMessage, 'This package has expired and cannot be deleted.', true);
                    return;
                }
                const confirmed = await window.confirmDialog({
                    title: 'Delete Network Connection',
                    message: `Delete connection ${conn.connection_number || ''} (${providerLabel(conn.service_provider)}) for ${officerNetwork.unit_name || 'your branch'}?`,
                    confirmText: 'Delete Connection',
                    danger: true,
                });
                if (!confirmed) return;

                button.disabled = true;
                setMessage(officerMessage, 'Deleting network connection...');
                try {
                    const response = await window.api.post('network/delete', { connection_id: connectionId });
                    officerNetwork = response.network || {};
                    officerHistory = response.history || [];
                    setOfficerBranchMeta(officerNetwork);
                    renderOfficerNetwork(officerNetwork, officerHistory);
                    setMessage(officerMessage, response.message || 'Branch network connection deleted.');
                } catch (error) {
                    if (/expired/i.test(error.message || '')) {
                        await refreshOfficer();
                    }
                    setMessage(officerMessage, error.message || 'Unable to delete branch network connection.', true);
                    button.disabled = false;
                }
            });
        }

        if (officerHistoryBody) {
            officerHistoryBody.addEventListener('click', (event) => {
                const button = event.target.closest('[data-network-action="renew"]');
                if (!button) return;
                const historyId = Number(button.dataset.historyId);
                const record = officerHistory.find((item) => Number(item.history_id) === historyId);
                if (!record) return;
                openOfficerModal(buildRenewalDraft(record), 'Renew Network Package');
            });
        }

        if (window.location.hash === '#branch-network') {
            refreshOfficer();
        }
        window.addEventListener('hashchange', () => {
            if (window.location.hash === '#branch-network') {
                refreshOfficer();
            }
        });
        document.querySelectorAll('[data-view="branch-network"], a[href="#branch-network"]').forEach((el) => {
            el.addEventListener('click', () => {
                refreshOfficer();
            });
        });
    }

    // -------------------------------------------------------------------------
    // Admin View
    // -------------------------------------------------------------------------
    const adminDialog = document.querySelector('#admin-network-dialog');
    const adminDialogTitle = document.querySelector('#admin-network-dialog-title');
    const adminOpenModalBtn = document.querySelector('#open-admin-network-modal');
    const adminBody = document.querySelector('#admin-network-branches');
    const adminHistoryBody = document.querySelector('#admin-network-expired-records');
    const adminForm = document.querySelector('#admin-network-form');
    const adminMessage = document.querySelector('#admin-network-message');
    const adminModalMessage = document.querySelector('#admin-network-modal-message');
    const adminSearch = document.querySelector('#admin-network-search');
    const adminCount = document.querySelector('#admin-network-count');
    const adminDepartment = document.querySelector('#admin-network-department');
    const adminBranch = document.querySelector('#admin-network-branch');
    const adminLandline = document.querySelector('#admin-network-landline');
    const adminIntercom = document.querySelector('#admin-network-intercom');
    const adminConnectionsList = document.querySelector('#admin-network-connections-list');
    const adminAddConnBtn = document.querySelector('#admin-add-connection-btn');
    const adminSelectedBranch = document.querySelector('#admin-network-selected-branch');
    const adminSaveButton = document.querySelector('#save-admin-network');
    const adminCancelButton = document.querySelector('#cancel-admin-network');
    const adminRefreshButton = document.querySelector('#refresh-admin-network');
    const noDepartmentValue = '__no_department__';
    let adminBranches = [];
    let adminHistory = [];
    let editingBranchId = null;
    let editingConnectionId = null;

    function populateAdminDepartments(selectedId = adminDepartment.value) {
        const departments = new Map();
        adminBranches.forEach((branch) => {
            const id = branch.parent_org_unit_id === null ? noDepartmentValue : String(branch.parent_org_unit_id);
            const name = branch.parent_unit_name || 'No sub-department assigned';
            departments.set(id, name);
        });
        const selected = departments.has(selectedId) ? selectedId : '';
        adminDepartment.innerHTML = `<option value="">Select sub-department</option>${Array.from(departments.entries())
            .sort((a, b) => a[1].localeCompare(b[1]))
            .map(([id, name]) => `<option value="${escapeHtml(id)}"${id === selected ? ' selected' : ''}>${escapeHtml(name)}</option>`)
            .join('')}`;
        populateAdminBranchOptions();
    }

    function populateAdminBranchOptions(selectedId = '') {
        const departmentId = adminDepartment.value;
        const matches = adminBranches.filter((branch) => (
            departmentId === ''
                ? false
                : (branch.parent_org_unit_id === null ? noDepartmentValue : String(branch.parent_org_unit_id)) === departmentId
        ));
        adminBranch.innerHTML = `<option value="">Select branch</option>${matches.map((branch) => (
            `<option value="${escapeHtml(branch.org_unit_id)}"${String(branch.org_unit_id) === String(selectedId) ? ' selected' : ''}>${escapeHtml(branch.unit_name || 'Branch')}</option>`
        )).join('')}`;
        adminBranch.disabled = matches.length === 0 || editingBranchId !== null;
    }

    function openAdminModal(branch = null, conn = null, titleOverride = '') {
        setMessage(adminModalMessage, '');
        adminForm.reset();
        if (branch) {
            editingBranchId = String(branch.org_unit_id);
            editingConnectionId = conn && conn.connection_id ? Number(conn.connection_id) : null;
            adminDepartment.value = branch.parent_org_unit_id === null ? noDepartmentValue : String(branch.parent_org_unit_id);
            populateAdminBranchOptions(editingBranchId);
            adminDepartment.disabled = true;
            adminBranch.disabled = true;
            if (adminLandline) adminLandline.value = branch.contact_phone || '';
            if (adminIntercom) adminIntercom.value = branch.intercom_extension || '';
            adminSelectedBranch.textContent = `${branch.parent_unit_name || 'No sub-department assigned'} / ${branch.unit_name || 'Branch'}`;
            if (conn && conn.connection_id) {
                if (adminDialogTitle) adminDialogTitle.textContent = titleOverride || 'Edit Network Connection';
                setConnectionRows(adminConnectionsList, [conn]);
                if (adminAddConnBtn) adminAddConnBtn.hidden = false;
                adminSaveButton.textContent = 'Save Changes';
            } else {
                if (adminDialogTitle) adminDialogTitle.textContent = titleOverride || 'Add Network Connection';
                setConnectionRows(adminConnectionsList, [conn || {}]);
                if (adminAddConnBtn) adminAddConnBtn.hidden = false;
                adminSaveButton.textContent = 'Save Network Details';
            }
        } else {
            editingBranchId = null;
            editingConnectionId = null;
            adminDepartment.disabled = false;
            adminBranch.disabled = true;
            if (adminLandline) adminLandline.value = '';
            if (adminIntercom) adminIntercom.value = '';
            if (adminDialogTitle) adminDialogTitle.textContent = 'Add Network Connection';
            adminSelectedBranch.textContent = 'Select a sub-department and branch.';
            populateAdminDepartments('');
            setConnectionRows(adminConnectionsList, [{}]);
            if (adminAddConnBtn) adminAddConnBtn.hidden = false;
            adminSaveButton.textContent = 'Save Network Details';
        }
        openDialog(adminDialog);
    }

    function renderAdminBranches(branches, history = []) {
        adminBranches = branches;
        adminHistory = history;
        populateAdminDepartments();

        let totalConnections = 0;
        const grouped = new Map();
        branches.forEach((branch) => {
            const deptName = branch.parent_unit_name || 'No sub-department assigned';
            if (!grouped.has(deptName)) grouped.set(deptName, []);
            grouped.get(deptName).push(branch);
        });

        const rows = [];
        grouped.forEach((deptBranches, deptName) => {
            const deptKey = deptName.toLowerCase();
            rows.push(`
                <tr class="network-dept-group-row" data-dept-group="${escapeHtml(deptKey)}">
                    <td colspan="3">${escapeHtml(deptName)} (${deptBranches.length} ${deptBranches.length === 1 ? 'branch' : 'branches'})</td>
                </tr>`);

            deptBranches.forEach((branch) => {
                const branchId = String(branch.org_unit_id);
                const contactText = formatBranchContact(branch);
                const connections = Array.isArray(branch.connections) ? branch.connections : [];
                totalConnections += connections.length;

                const connSearchParts = connections.map((conn) => (
                    `${conn.connection_number || ''} ${providerLabel(conn.service_provider)} ${conn.package_name || ''}`
                )).join(' ');
                const searchText = `${branch.unit_name || ''} ${deptName} ${branch.contact_phone || ''} ${branch.intercom_extension || ''} ${connSearchParts}`.toLowerCase();

                const connCountLabel = connections.length === 0
                    ? 'No connections'
                    : `${connections.length} ${connections.length === 1 ? 'connection' : 'connections'}`;

                const connectionsHtml = !connections.length
                    ? '<span class="network-muted">No connections configured</span>'
                    : `<div class="network-branch-conn-stack">${connections.map((conn) => {
                        const expired = isExpiredConnection(conn);
                        const updatedText = formatTimestamp(conn.updated_at, conn.updated_by_name);
                        const actions = !expired
                            ? `<div class="network-row-actions">
                                <button type="button" class="network-secondary-button" data-admin-network-action="edit" data-connection-id="${escapeHtml(conn.connection_id)}">Edit</button>
                                <button type="button" class="network-delete-button" data-admin-network-action="delete" data-connection-id="${escapeHtml(conn.connection_id)}">Delete</button>
                            </div>`
                            : '<span class="network-readonly-label">Read only</span>';
                        return `
                            <div class="network-conn-item">
                                <div class="network-conn-main">
                                    <div class="network-conn-top">
                                        <span class="network-provider-badge">${escapeHtml(providerLabel(conn.service_provider))}</span>
                                        <strong>${escapeHtml(conn.connection_number || '')}</strong>
                                        <span>· ${escapeHtml(conn.package_name || '')}</span>
                                        <span>· <strong>${escapeHtml(formatPrice(conn.package_price))}</strong></span>
                                        <span class="network-record-status${expired ? ' is-expired' : ''}">${expired ? 'Expired' : 'Current'}</span>
                                    </div>
                                    <div class="network-conn-meta">
                                        <span>Reload: ${escapeHtml(conn.reload_date || '—')}</span>
                                        <span>Expiry: ${escapeHtml(conn.expiry_date || '—')}</span>
                                        <span>Updated: ${escapeHtml(updatedText)}</span>
                                    </div>
                                </div>
                                ${actions}
                            </div>`;
                    }).join('')}</div>`;

                rows.push(`
                    <tr class="network-branch-row" data-org-unit-id="${escapeHtml(branchId)}" data-dept-key="${escapeHtml(deptKey)}" data-search="${escapeHtml(searchText)}">
                        <th scope="row" class="network-branch-cell">
                            <div class="network-branch-name">${escapeHtml(branch.unit_name || 'Branch')}</div>
                            <div class="network-branch-contact">${escapeHtml(contactText)}</div>
                            <span class="network-branch-conn-count">${escapeHtml(connCountLabel)}</span>
                        </th>
                        <td>${connectionsHtml}</td>
                        <td style="vertical-align: top;">
                            <button type="button" class="network-secondary-button" data-admin-network-action="add" aria-label="Add connection for ${escapeHtml(branch.unit_name || 'branch')}">+ Add</button>
                        </td>
                    </tr>`);
            });
        });

        adminCount.textContent = `${branches.length} active branches · ${totalConnections} active connections · ${history.length} expired packages`;
        adminBody.innerHTML = rows.length ? rows.join('') : '<tr><td colspan="3" class="network-empty-cell">No active branches were found.</td></tr>';

        const historyRows = history.map((record) => {
            const updatedText = formatTimestamp(record.updated_at, record.updated_by_name);
            const archivedText = formatTimestamp(record.archived_at);
            const searchText = `${record.unit_name || ''} ${record.parent_unit_name || ''} ${record.connection_number || ''} ${providerLabel(record.service_provider)} ${record.package_name || ''}`.toLowerCase();
            return `
                <tr data-search="${escapeHtml(searchText)}">
                    <td>${escapeHtml(record.parent_unit_name || 'No sub-department assigned')}</td>
                    <th scope="row" class="network-branch-name">${escapeHtml(record.unit_name || 'Branch')}</th>
                    <td>${escapeHtml(record.connection_number || '—')}</td>
                    <td>${escapeHtml(providerLabel(record.service_provider) || record.connection_type || '—')}</td>
                    <td>${escapeHtml(record.package_name || '')}</td>
                    <td>${escapeHtml(formatPrice(record.package_price))}</td>
                    <td>${escapeHtml(record.reload_date || '')}</td>
                    <td>${escapeHtml(record.expiry_date || '')}</td>
                    <td class="network-updated-cell">${escapeHtml(updatedText)}</td>
                    <td>${escapeHtml(archivedText)}</td>
                    <td>
                        <button type="button" class="network-secondary-button" data-admin-network-action="renew" data-history-id="${escapeHtml(record.history_id)}">Renew</button>
                    </td>
                </tr>`;
        }).join('');
        adminHistoryBody.innerHTML = historyRows || '<tr><td colspan="11" class="network-empty-cell">No expired packages are recorded.</td></tr>';
        filterAdminBranches();
    }

    function filterAdminBranches() {
        const term = adminSearch.value.trim().toLowerCase();
        const visibleDepts = new Set();
        adminBody.querySelectorAll('tr[data-search]').forEach((row) => {
            const matches = row.dataset.search.includes(term);
            row.hidden = !matches;
            if (matches && row.dataset.deptKey) {
                visibleDepts.add(row.dataset.deptKey);
            }
        });
        adminBody.querySelectorAll('tr[data-dept-group]').forEach((groupRow) => {
            groupRow.hidden = !visibleDepts.has(groupRow.dataset.deptGroup);
        });
        adminHistoryBody.querySelectorAll('tr[data-search]').forEach((row) => {
            row.hidden = !row.dataset.search.includes(term);
        });
    }

    async function refreshAdmin() {
        if (!adminBody) return;
        setMessage(adminMessage, 'Loading branch network details...');
        adminRefreshButton.disabled = true;
        try {
            const response = await window.api.get('admin/network');
            renderAdminBranches(response.branches || [], response.history || []);
            setMessage(adminMessage, '');
        } catch (error) {
            setMessage(adminMessage, error.message || 'Unable to load branch network details.', true);
        } finally {
            adminRefreshButton.disabled = false;
        }
    }

    if (adminBody && adminForm && adminConnectionsList) {
        if (adminOpenModalBtn) {
            adminOpenModalBtn.addEventListener('click', () => openAdminModal(null, null));
        }
        if (adminCancelButton) {
            adminCancelButton.addEventListener('click', () => closeDialog(adminDialog));
        }

        if (adminAddConnBtn) {
            adminAddConnBtn.addEventListener('click', () => {
                const count = adminConnectionsList.querySelectorAll('.network-connection-row').length;
                adminConnectionsList.appendChild(createConnectionRow({}, count, true));
                syncConnectionRowTitles(adminConnectionsList);
            });
        }

        adminConnectionsList.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('[data-remove-connection]');
            if (!removeBtn) return;
            const row = removeBtn.closest('.network-connection-row');
            if (row && adminConnectionsList.querySelectorAll('.network-connection-row').length > 1) {
                row.remove();
                syncConnectionRowTitles(adminConnectionsList);
            }
        });

        adminSearch.addEventListener('input', filterAdminBranches);
        adminRefreshButton.addEventListener('click', refreshAdmin);
        adminDepartment.addEventListener('change', () => {
            populateAdminBranchOptions();
            adminSelectedBranch.textContent = adminDepartment.selectedOptions[0]?.textContent || 'Select a sub-department and branch.';
        });
        adminBranch.addEventListener('change', () => {
            const branch = adminBranches.find((item) => String(item.org_unit_id) === adminBranch.value);
            if (!branch) {
                adminSelectedBranch.textContent = 'Select a sub-department and branch.';
                if (adminLandline) adminLandline.value = '';
                if (adminIntercom) adminIntercom.value = '';
                return;
            }
            if (adminLandline) adminLandline.value = branch.contact_phone || '';
            if (adminIntercom) adminIntercom.value = branch.intercom_extension || '';
            adminSelectedBranch.textContent = `${branch.parent_unit_name || 'No sub-department assigned'} / ${branch.unit_name || 'Branch'}`;
        });

        adminForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!adminForm.reportValidity()) return;

            const branchId = editingBranchId || adminBranch.value;
            if (!branchId) {
                setMessage(adminModalMessage, 'Select a branch before saving network details.', true);
                adminBranch.focus();
                return;
            }

            const connections = collectConnections(adminConnectionsList, adminModalMessage);
            if (!connections) return;

            adminSaveButton.disabled = true;
            adminRefreshButton.disabled = true;
            setMessage(adminModalMessage, editingConnectionId ? 'Updating connection...' : 'Saving network connections...');
            try {
                const response = await window.api.post('admin/network', {
                    org_unit_id: Number(branchId),
                    contact_phone: adminLandline ? adminLandline.value.trim() : '',
                    intercom_extension: adminIntercom ? adminIntercom.value.trim() : '',
                    connections,
                });
                closeDialog(adminDialog);
                renderAdminBranches(response.branches || [], response.history || []);
                setMessage(adminMessage, response.message || 'Branch network connections saved.');
            } catch (error) {
                if (/expired/i.test(error.message || '')) {
                    await refreshAdmin();
                }
                setMessage(adminModalMessage, error.message || 'Unable to save branch network details.', true);
            } finally {
                adminSaveButton.disabled = false;
                adminRefreshButton.disabled = false;
            }
        });

        adminBody.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-admin-network-action]');
            if (!button) return;

            const row = button.closest('tr[data-org-unit-id]');
            const branch = adminBranches.find((item) => String(item.org_unit_id) === row.dataset.orgUnitId);
            if (!branch) return;

            const action = button.dataset.adminNetworkAction;
            if (action === 'add') {
                openAdminModal(branch, null);
                return;
            }

            const connectionId = Number(button.dataset.connectionId);
            const conn = (branch.connections || []).find((c) => Number(c.connection_id) === connectionId);
            if (!conn) return;

            if (action === 'edit') {
                if (isExpiredConnection(conn)) {
                    await refreshAdmin();
                    setMessage(adminMessage, 'This package has expired and is read-only.', true);
                    return;
                }
                openAdminModal(branch, conn);
                return;
            }

            if (isExpiredConnection(conn)) {
                await refreshAdmin();
                setMessage(adminMessage, 'This package has expired and cannot be deleted.', true);
                return;
            }
            const confirmed = await window.confirmDialog({
                title: 'Delete Network Connection',
                message: `Delete connection ${conn.connection_number || ''} (${providerLabel(conn.service_provider)}) for ${branch.unit_name || 'this branch'}?`,
                confirmText: 'Delete Connection',
                danger: true,
            });
            if (!confirmed) return;

            button.disabled = true;
            adminSaveButton.disabled = true;
            adminRefreshButton.disabled = true;
            setMessage(adminMessage, `Deleting connection for ${branch.unit_name || 'branch'}...`);
            try {
                const response = await window.api.post('admin/network/delete', {
                    org_unit_id: Number(branch.org_unit_id),
                    connection_id: connectionId,
                });
                renderAdminBranches(response.branches || [], response.history || []);
                setMessage(adminMessage, response.message || 'Branch network connection deleted.');
            } catch (error) {
                if (/expired/i.test(error.message || '')) {
                    await refreshAdmin();
                }
                setMessage(adminMessage, error.message || 'Unable to delete branch network connection.', true);
                button.disabled = false;
            } finally {
                adminSaveButton.disabled = false;
                adminRefreshButton.disabled = false;
            }
        });

        if (adminHistoryBody) {
            adminHistoryBody.addEventListener('click', (event) => {
                const button = event.target.closest('[data-admin-network-action="renew"]');
                if (!button) return;
                const historyId = Number(button.dataset.historyId);
                const record = adminHistory.find((item) => Number(item.history_id) === historyId);
                if (!record) return;
                const branch = adminBranches.find((item) => Number(item.org_unit_id) === Number(record.org_unit_id));
                if (!branch) return;
                openAdminModal(branch, buildRenewalDraft(record), 'Renew Network Package');
            });
        }

        if (window.location.hash === '#network') {
            refreshAdmin();
        }
        window.addEventListener('hashchange', () => {
            if (window.location.hash === '#network') {
                refreshAdmin();
            }
        });
    }

    window.branchNetworkUI = {
        refreshOfficer,
        refreshAdmin,
    };
});
