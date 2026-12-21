/**
 * Shared UI helpers for extended computer hardware specs (multiple storage drives,
 * RAM DDR, processor generation) and Desk / Unit grouping of multiple separate assets.
 */
'use strict';

(function () {
    const STORAGE_CAPACITIES = [
        { gb: 120, label: '120 GB' },
        { gb: 128, label: '128 GB' },
        { gb: 240, label: '240 GB' },
        { gb: 256, label: '256 GB' },
        { gb: 500, label: '500 GB' },
        { gb: 512, label: '512 GB' },
        { gb: 1000, label: '1 TB' },
        { gb: 2000, label: '2 TB' },
        { gb: 4000, label: '4 TB' },
    ];

    function esc(val) {
        if (typeof window.escapeHtml === 'function') return window.escapeHtml(val);
        return String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function ensureDeskGroupStyles() {
        if (document.querySelector('#slr-desk-group-styles')) return;
        const style = document.createElement('style');
        style.id = 'slr-desk-group-styles';
        style.textContent = `
            .desk-group-pill {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                margin-top: 4px;
                padding: 2px 7px !important;
                min-height: 0 !important;
                height: auto !important;
                font-size: 11px !important;
                font-weight: 600;
                line-height: 1.3 !important;
                color: #772221;
                background: #f9f3f2;
                border: 1px solid #e2c8c7;
                border-radius: 4px !important;
                cursor: pointer;
                white-space: nowrap;
                transition: background-color 0.15s ease, border-color 0.15s ease;
            }
            .desk-group-pill:hover {
                background: #f2e4e3;
                border-color: #982c2b;
            }
            .asset-selection-bar {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 10px 14px;
                margin-bottom: 12px;
                background: #fdf9f5;
                border: 1px solid #e7d8cb;
                border-left: 4px solid #982c2b;
                border-radius: 8px;
            }
            .asset-selection-bar[hidden] {
                display: none !important;
            }
            .asset-selection-summary {
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 13px;
                color: #3e3836;
            }
            .asset-selection-count {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 24px;
                height: 24px;
                padding: 0 7px;
                border-radius: 999px;
                background: #772221;
                color: #ffffff;
                font-size: 12px;
                font-weight: 700;
            }
            .asset-selection-actions {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 8px;
            }
            .desk-device-chips {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin-top: 6px;
                max-height: 140px;
                overflow-y: auto;
                padding: 2px 0;
            }
            .desk-device-chip {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 4px 10px;
                background: #f2f0ed;
                border: 1px solid #d9d3cf;
                border-radius: 6px;
                font-size: 12px;
                color: #2f2a28;
            }
            .desk-device-chip code {
                font-size: 11px;
                color: #772221;
                font-weight: 600;
            }
            .desk-mode-tabs {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 8px;
                margin-bottom: 14px;
            }
            .desk-mode-tab {
                padding: 8px 12px;
                border: 1px solid #d9d3cf;
                border-radius: 6px;
                background: #ffffff;
                color: #4f4845;
                font-size: 13px;
                font-weight: 600;
                cursor: pointer;
                text-align: center;
            }
            .desk-mode-tab.active {
                background: #772221;
                border-color: #772221;
                color: #ffffff;
            }
            .desk-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 13px;
            }
            .desk-table th {
                text-align: left;
                padding: 8px 10px;
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #6e6764;
                border-bottom: 1px solid #ded8d4;
                background: #faf8f6;
            }
            .desk-table td {
                padding: 9px 10px;
                border-bottom: 1px solid #efebe8;
                vertical-align: middle;
                color: #2b2523;
            }
            .desk-table tr:last-child td {
                border-bottom: none;
            }
            .desk-table tr:hover td {
                background: #faf8f6;
            }
            .desk-link-btn {
                background: none !important;
                border: none !important;
                padding: 0 !important;
                min-height: 0 !important;
                height: auto !important;
                color: #772221;
                font-weight: 600;
                font-size: 13px;
                cursor: pointer;
                text-align: left;
            }
            .desk-link-btn:hover {
                text-decoration: underline;
            }
            .desk-action-link {
                background: none !important;
                border: none !important;
                padding: 2px 6px !important;
                min-height: 0 !important;
                height: auto !important;
                font-size: 12px !important;
                font-weight: 600;
                color: #982c2b;
                cursor: pointer;
                border-radius: 4px !important;
            }
            .desk-action-link:hover {
                background: #fdf2f2 !important;
                text-decoration: underline;
            }
            .desk-toolbar-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                margin-bottom: 10px;
            }
            .desk-search-input {
                flex: 1;
                padding: 7px 10px;
                border: 1px solid #d5ceca;
                border-radius: 5px;
                font-size: 13px;
            }
        `;
        document.head.append(style);
    }

    function formatCapacity(gb) {
        const num = Number(gb);
        if (!Number.isFinite(num) || num <= 0) return '';
        if (num >= 1000 && num % 1000 === 0) return `${num / 1000} TB`;
        if (num >= 1024 && num % 1024 === 0) return `${num / 1024} TB`;
        return `${num} GB`;
    }

    function createStorageRow(drive = {}, allowRemove = true, required = false) {
        const row = document.createElement('div');
        row.className = 'storage-drive-row';
        row.style.cssText = 'display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; align-items: center; margin-bottom: 8px;';

        const typeSelect = document.createElement('select');
        typeSelect.className = 'form-control storage-drive-type';
        typeSelect.required = required;
        typeSelect.innerHTML = `
            <option value="">Storage type</option>
            <option value="hdd">HDD</option>
            <option value="ssd">SSD</option>
            <option value="nvme">NVMe</option>
        `;
        if (drive.storage_type) typeSelect.value = String(drive.storage_type).toLowerCase();

        const capSelect = document.createElement('select');
        capSelect.className = 'form-control storage-drive-capacity';
        capSelect.required = required;
        capSelect.innerHTML = '<option value="">Capacity</option>' +
            STORAGE_CAPACITIES.map((c) => `<option value="${c.gb}">${c.label}</option>`).join('');
        if (drive.capacity_gb) {
            const capVal = String(drive.capacity_gb);
            if (!Array.from(capSelect.options).some((opt) => opt.value === capVal)) {
                const customOpt = document.createElement('option');
                customOpt.value = capVal;
                customOpt.textContent = formatCapacity(capVal);
                capSelect.append(customOpt);
            }
            capSelect.value = capVal;
        }

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'secondary-button compact-button storage-drive-remove';
        removeBtn.textContent = 'Remove';
        removeBtn.hidden = !allowRemove;
        removeBtn.addEventListener('click', () => {
            const parent = row.parentElement;
            row.remove();
            if (parent) refreshRemoveButtons(parent);
        });

        row.append(typeSelect, capSelect, removeBtn);
        return row;
    }

    function refreshRemoveButtons(listEl) {
        const rows = Array.from(listEl.querySelectorAll('.storage-drive-row'));
        rows.forEach((row, index) => {
            const btn = row.querySelector('.storage-drive-remove');
            if (btn) btn.hidden = rows.length <= 1 && index === 0;
        });
    }

    function mountStorageList(containerEl, initialDrives = [], required = false) {
        if (!containerEl) return;
        containerEl.innerHTML = '';
        const listEl = document.createElement('div');
        listEl.className = 'storage-drives-rows';

        const drives = Array.isArray(initialDrives) && initialDrives.length > 0
            ? initialDrives
            : [{ storage_type: '', capacity_gb: '' }];

        drives.forEach((drive, idx) => {
            listEl.append(createStorageRow(drive, drives.length > 1, required && idx === 0));
        });

        const addBtn = document.createElement('button');
        addBtn.type = 'button';
        addBtn.className = 'secondary-button compact-button';
        addBtn.textContent = '+ Add Storage Drive';
        addBtn.addEventListener('click', () => {
            listEl.append(createStorageRow({}, true, false));
            refreshRemoveButtons(listEl);
        });

        containerEl.append(listEl, addBtn);
        containerEl.dataset.required = required ? '1' : '0';
        refreshRemoveButtons(listEl);
    }

    function setStorageRequired(containerEl, required) {
        if (!containerEl) return;
        containerEl.dataset.required = required ? '1' : '0';
        const firstRow = containerEl.querySelector('.storage-drive-row');
        if (firstRow) {
            const t = firstRow.querySelector('.storage-drive-type');
            const c = firstRow.querySelector('.storage-drive-capacity');
            if (t) t.required = required;
            if (c) c.required = required;
        }
    }

    function readStorageDrives(containerEl) {
        if (!containerEl) return [];
        const rows = Array.from(containerEl.querySelectorAll('.storage-drive-row'));
        const drives = [];
        for (const row of rows) {
            const type = row.querySelector('.storage-drive-type')?.value || '';
            const cap = row.querySelector('.storage-drive-capacity')?.value || '';
            if (!type && !cap) continue;
            if (!type || !cap) {
                throw new Error('Please choose both storage type and capacity for each storage drive.');
            }
            drives.push({
                storage_type: type,
                capacity_gb: Number(cap),
            });
        }
        return drives;
    }

    function formatStorageSummary(asset) {
        if (Array.isArray(asset?.storage_drives) && asset.storage_drives.length > 0) {
            return asset.storage_drives
                .map((d) => `${formatCapacity(d.capacity_gb)} ${String(d.storage_type || '').toUpperCase()}`.trim())
                .join(' + ');
        }
        return asset?.storage_type ? String(asset.storage_type).toUpperCase() : '';
    }

    function formatComputerSpecsSummary(asset) {
        const parts = [];
        if (asset?.processor_type) {
            const procLabel = asset.processor_type === 'amd_ryzen' ? 'AMD Ryzen' : 'Intel';
            parts.push(asset.processor_generation ? `${procLabel} (${asset.processor_generation})` : procLabel);
        }
        if (asset?.ram_gb) {
            const ddr = asset.ram_ddr ? ` ${String(asset.ram_ddr).toUpperCase()}` : '';
            parts.push(`${asset.ram_gb} GB${ddr} RAM`);
        }
        const storage = formatStorageSummary(asset);
        if (storage) parts.push(storage);
        return parts.join(' • ');
    }

    // =========================================================================
    // Desk / Unit Group UI Helpers
    // =========================================================================
    async function fetchDeskGroups(orgUnitId = 0) {
        const params = orgUnitId > 0 ? { org_unit_id: orgUnitId } : {};
        const res = await window.api.get('asset-groups', params);
        return Array.isArray(res?.groups) ? res.groups : [];
    }

    async function populateGroupSelect(selectEl, orgUnitId = 0, selectedGroupId = '', newInputEl = null) {
        if (!selectEl) return;
        const currentVal = selectedGroupId ? String(selectedGroupId) : '';
        selectEl.innerHTML = '<option value="">Standalone (No Desk Group)</option>';
        try {
            const groups = await fetchDeskGroups(orgUnitId);
            groups.forEach((g) => {
                const opt = document.createElement('option');
                opt.value = String(g.desk_group_id);
                opt.textContent = g.desk_location
                    ? `${g.group_name} (${g.desk_location}) — ${g.asset_count} device(s)`
                    : `${g.group_name} — ${g.asset_count} device(s)`;
                selectEl.append(opt);
            });
        } catch (err) {
            console.warn('Unable to load desk groups:', err);
        }
        const newOpt = document.createElement('option');
        newOpt.value = '__new__';
        newOpt.textContent = '+ Create New Desk / Unit Group...';
        selectEl.append(newOpt);
        selectEl.value = currentVal;

        if (newInputEl) {
            newInputEl.hidden = selectEl.value !== '__new__';
            if (!selectEl.dataset.deskBound) {
                selectEl.dataset.deskBound = '1';
                selectEl.addEventListener('change', () => {
                    newInputEl.hidden = selectEl.value !== '__new__';
                    if (newInputEl.hidden) newInputEl.value = '';
                });
            }
        }
    }

    function ensureGroupModal() {
        ensureDeskGroupStyles();
        let dialog = document.querySelector('#shared-desk-group-dialog');
        if (dialog) return dialog;
        document.body.insertAdjacentHTML('beforeend', `
            <dialog class="app-dialog" id="shared-desk-group-dialog" aria-labelledby="shared-desk-group-title">
                <div class="dialog-content">
                    <div class="dialog-header">
                        <h2 id="shared-desk-group-title">Group Devices into Desk / Unit</h2>
                        <p class="dialog-sub">Each device stays a separate asset with its own serial number and ticket history, linked under one desk or workstation.</p>
                    </div>
                    <form id="shared-desk-group-form">
                        <div class="dialog-body">
                            <div class="form-group">
                                <label>Selected Devices (<span id="shared-desk-group-count">0</span>)</label>
                                <div id="shared-desk-group-devices" class="desk-device-chips"></div>
                            </div>
                            <div class="desk-mode-tabs" role="tablist" aria-label="Desk grouping mode">
                                <button type="button" class="desk-mode-tab active" data-mode="new">Create New Desk Unit</button>
                                <button type="button" class="desk-mode-tab" data-mode="existing">Add to Existing Desk</button>
                            </div>
                            <div id="shared-desk-group-new-fields">
                                <div class="form-group">
                                    <label for="shared-desk-group-name">Desk / Unit Name *</label>
                                    <input type="text" id="shared-desk-group-name" class="form-control" maxlength="120" placeholder="e.g. Desk 01 - Accounts, Counter 2 Workstation">
                                </div>
                                <div class="form-group">
                                    <label for="shared-desk-group-location">Room / Seat Note <span class="optional-label">(optional)</span></label>
                                    <input type="text" id="shared-desk-group-location" class="form-control" maxlength="150" placeholder="e.g. 2nd Floor, Room 14">
                                </div>
                            </div>
                            <div id="shared-desk-group-existing-fields" hidden>
                                <div class="form-group">
                                    <label for="shared-desk-group-select">Existing Desk / Unit Group *</label>
                                    <select id="shared-desk-group-select" class="form-control"></select>
                                </div>
                            </div>
                            <p class="form-message" id="shared-desk-group-msg" role="status" aria-live="polite"></p>
                        </div>
                        <div class="dialog-actions">
                            <button type="button" class="secondary-button" id="shared-desk-group-cancel">Cancel</button>
                            <button type="submit" class="primary-button" id="shared-desk-group-submit">Save Desk Group</button>
                        </div>
                    </form>
                </div>
            </dialog>
        `);
        dialog = document.querySelector('#shared-desk-group-dialog');
        const tabs = dialog.querySelectorAll('.desk-mode-tab');
        const newFields = dialog.querySelector('#shared-desk-group-new-fields');
        const existingFields = dialog.querySelector('#shared-desk-group-existing-fields');
        tabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                tabs.forEach((t) => t.classList.remove('active'));
                tab.classList.add('active');
                const isNew = tab.dataset.mode === 'new';
                dialog.dataset.mode = tab.dataset.mode;
                newFields.hidden = !isNew;
                existingFields.hidden = isNew;
            });
        });
        dialog.dataset.mode = 'new';
        dialog.querySelector('#shared-desk-group-cancel').addEventListener('click', () => dialog.close());
        return dialog;
    }

    async function openGroupDevicesModal({ assets = [], orgUnitId = 0, onSaved = null }) {
        if (!Array.isArray(assets) || assets.length === 0) return;
        const dialog = ensureGroupModal();
        const chipsEl = dialog.querySelector('#shared-desk-group-devices');
        const countEl = dialog.querySelector('#shared-desk-group-count');
        const tabs = dialog.querySelectorAll('.desk-mode-tab');
        const newFields = dialog.querySelector('#shared-desk-group-new-fields');
        const existingFields = dialog.querySelector('#shared-desk-group-existing-fields');
        const nameInput = dialog.querySelector('#shared-desk-group-name');
        const locInput = dialog.querySelector('#shared-desk-group-location');
        const existingSelect = dialog.querySelector('#shared-desk-group-select');
        const msgEl = dialog.querySelector('#shared-desk-group-msg');
        const form = dialog.querySelector('#shared-desk-group-form');
        const submitBtn = dialog.querySelector('#shared-desk-group-submit');

        countEl.textContent = String(assets.length);
        chipsEl.innerHTML = assets.map((a) => `
            <span class="desk-device-chip">
                <strong>${esc(a.type_name || 'Device')}</strong>
                <code>${esc(a.serial_number || '')}</code>
            </span>
        `).join('');

        dialog.dataset.mode = 'new';
        tabs.forEach((t) => t.classList.toggle('active', t.dataset.mode === 'new'));
        newFields.hidden = false;
        existingFields.hidden = true;
        nameInput.value = '';
        locInput.value = '';
        msgEl.textContent = '';
        msgEl.className = 'form-message';

        existingSelect.innerHTML = '<option value="">Choose an existing desk group</option>';
        try {
            const groups = await fetchDeskGroups(orgUnitId);
            groups.forEach((g) => {
                const opt = document.createElement('option');
                opt.value = String(g.desk_group_id);
                opt.textContent = `${g.group_name} (${g.asset_count} device(s))`;
                existingSelect.append(opt);
            });
        } catch (_) {}

        form.onsubmit = async (e) => {
            e.preventDefault();
            msgEl.textContent = '';
            submitBtn.disabled = true;
            const assetIds = assets.map((a) => Number(a.asset_id));
            try {
                let res;
                if (dialog.dataset.mode === 'new') {
                    const groupName = nameInput.value.trim();
                    if (groupName.length < 2) {
                        throw new Error('Please enter a Desk / Unit Name (at least 2 characters).');
                    }
                    res = await window.api.post('asset-groups', {
                        group_name: groupName,
                        desk_location: locInput.value.trim(),
                        org_unit_id: orgUnitId || undefined,
                        asset_ids: assetIds,
                    });
                } else {
                    const gid = Number(existingSelect.value);
                    if (!gid) {
                        throw new Error('Please select an existing Desk / Unit Group.');
                    }
                    res = await window.api.post('asset-groups/assign', {
                        desk_group_id: gid,
                        asset_ids: assetIds,
                    });
                }
                dialog.close();
                if (typeof onSaved === 'function') await onSaved(res);
            } catch (err) {
                msgEl.textContent = err.message || 'Unable to save desk group.';
                msgEl.className = 'form-message error-message';
            } finally {
                submitBtn.disabled = false;
            }
        };

        dialog.showModal();
    }

    function ensureManageDeskGroupsModal() {
        ensureDeskGroupStyles();
        let dialog = document.querySelector('#shared-manage-desk-groups-dialog');
        if (dialog) return dialog;
        document.body.insertAdjacentHTML('beforeend', `
            <dialog class="app-dialog" id="shared-manage-desk-groups-dialog" aria-labelledby="shared-manage-desk-title">
                <div class="dialog-content" style="max-width: 660px;">
                    <div class="dialog-header" style="display: block;">
                        <h2 id="shared-manage-desk-title">Desk Units</h2>
                        <p class="dialog-sub" id="shared-manage-desk-sub"></p>
                    </div>
                    <div class="dialog-body">
                        <div class="desk-toolbar-row" id="shared-manage-desk-toolbar" hidden>
                            <input type="search" id="shared-manage-desk-search" class="desk-search-input" placeholder="Filter by desk name, branch, or serial number...">
                        </div>
                        <p class="form-message" id="shared-manage-desk-msg" role="status" aria-live="polite"></p>
                        <div id="shared-manage-desk-list"></div>
                    </div>
                    <div class="dialog-actions" style="justify-content: space-between;">
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="secondary-button" id="shared-manage-desk-show-all" hidden>All Desk Units</button>
                            <button type="button" class="desk-action-link" id="shared-manage-desk-dissolve" hidden>Dissolve Desk Group</button>
                        </div>
                        <button type="button" class="secondary-button" id="shared-manage-desk-close">Close</button>
                    </div>
                </div>
            </dialog>
        `);
        dialog = document.querySelector('#shared-manage-desk-groups-dialog');
        dialog.querySelector('#shared-manage-desk-close').addEventListener('click', () => dialog.close());
        return dialog;
    }

    async function openManageDeskGroupsModal({ orgUnitId = 0, focusGroupId = 0, onChanged = null } = {}) {
        const dialog = ensureManageDeskGroupsModal();
        const titleEl = dialog.querySelector('#shared-manage-desk-title');
        const subEl = dialog.querySelector('#shared-manage-desk-sub');
        const toolbarEl = dialog.querySelector('#shared-manage-desk-toolbar');
        const searchEl = dialog.querySelector('#shared-manage-desk-search');
        const showAllBtn = dialog.querySelector('#shared-manage-desk-show-all');
        const dissolveBtn = dialog.querySelector('#shared-manage-desk-dissolve');
        const listEl = dialog.querySelector('#shared-manage-desk-list');
        const msgEl = dialog.querySelector('#shared-manage-desk-msg');
        msgEl.textContent = '';
        msgEl.className = 'form-message';

        let activeFocusId = Number(focusGroupId) || 0;
        let cachedGroups = [];
        let deskPage = 0;
        const DESK_PAGE_SIZE = 25;

        if (searchEl) {
            searchEl.value = '';
            searchEl.oninput = () => {
                deskPage = 0;
                draw();
            };
        }
        if (showAllBtn) {
            showAllBtn.onclick = () => {
                activeFocusId = 0;
                msgEl.textContent = '';
                draw();
            };
        }

        function draw() {
            if (activeFocusId > 0) {
                const focused = cachedGroups.find((g) => Number(g.desk_group_id) === activeFocusId);
                if (toolbarEl) toolbarEl.hidden = true;
                if (showAllBtn) showAllBtn.hidden = false;
                if (!focused) {
                    titleEl.textContent = 'Desk Unit';
                    subEl.textContent = 'This desk unit was dissolved or has no assigned devices.';
                    if (dissolveBtn) dissolveBtn.hidden = true;
                    listEl.innerHTML = '<p class="small-muted" style="padding: 12px 0;">No devices in this desk unit.</p>';
                    return;
                }
                const members = Array.isArray(focused.assets) ? focused.assets : [];
                titleEl.textContent = focused.group_name;
                subEl.textContent = [focused.unit_name, focused.desk_location, `${members.length} device(s)`].filter(Boolean).join(' • ');
                if (dissolveBtn) {
                    dissolveBtn.hidden = false;
                    dissolveBtn.onclick = async () => {
                        if (typeof window.confirmDialog === 'function') {
                            const ok = await window.confirmDialog({
                                title: 'Dissolve Desk Group',
                                message: `Remove "${focused.group_name}"? All devices will remain in the asset register as standalone assets.`,
                                confirmText: 'Dissolve',
                                danger: true,
                            });
                            if (!ok) return;
                        }
                        dissolveBtn.disabled = true;
                        try {
                            const res = await window.api.post('asset-groups/delete', { desk_group_id: Number(focused.desk_group_id) });
                            msgEl.textContent = res.message || 'Desk group dissolved.';
                            msgEl.className = 'form-message success-message';
                            activeFocusId = 0;
                            await reload();
                            if (typeof onChanged === 'function') await onChanged();
                        } catch (err) {
                            msgEl.textContent = err.message || 'Unable to dissolve desk group.';
                            msgEl.className = 'form-message error-message';
                        } finally {
                            dissolveBtn.disabled = false;
                        }
                    };
                }

                const addRowHtml = `
                    <div class="desk-toolbar-row" style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #efebe8;">
                        <select id="desk-add-candidate-select" class="form-control" style="flex: 1; font-size: 13px;">
                            <option value="">Loading available devices...</option>
                        </select>
                        <button type="button" id="desk-add-candidate-btn" class="primary-button compact-button" disabled>Add to Desk</button>
                    </div>
                `;

                if (members.length === 0) {
                    listEl.innerHTML = '<p class="small-muted" style="padding: 8px 0;">No devices assigned to this desk.</p>' + addRowHtml;
                } else {
                    listEl.innerHTML = `
                        <table class="desk-table">
                            <thead>
                                <tr>
                                    <th>Device</th>
                                    <th>Serial Number</th>
                                    <th>Model</th>
                                    <th style="text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${members.map((m) => `
                                    <tr>
                                        <td><strong>${esc(m.type_name)}</strong></td>
                                        <td><code class="serial-tag">${esc(m.serial_number)}</code></td>
                                        <td>${esc([m.manufacturer, m.model].filter(Boolean).join(' ') || '—')}</td>
                                        <td style="text-align: right;">
                                            <button type="button" class="desk-action-link" data-action="remove-member" data-asset-id="${m.asset_id}">Remove</button>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    ` + addRowHtml;
                }

                const addSelect = listEl.querySelector('#desk-add-candidate-select');
                const addBtn = listEl.querySelector('#desk-add-candidate-btn');
                if (addSelect && addBtn) {
                    window.api.get('asset-groups/candidates', { desk_group_id: Number(focused.desk_group_id) })
                        .then((res) => {
                            const candidates = Array.isArray(res?.assets) ? res.assets : [];
                            if (candidates.length === 0) {
                                addSelect.innerHTML = '<option value="">No other devices available in this branch</option>';
                                addBtn.disabled = true;
                                return;
                            }
                            addSelect.innerHTML = '<option value="">Select a device from this branch to add...</option>' +
                                candidates.map((c) => {
                                    const modelText = [c.manufacturer, c.model].filter(Boolean).join(' ');
                                    const currentDesk = c.desk_group_name ? ` [In: ${c.desk_group_name}]` : '';
                                    return `<option value="${c.asset_id}">${esc(c.type_name)} — ${esc(c.serial_number)}${modelText ? ` (${esc(modelText)})` : ''}${esc(currentDesk)}</option>`;
                                }).join('');
                            addBtn.disabled = false;
                        })
                        .catch(() => {
                            addSelect.innerHTML = '<option value="">Unable to load branch devices</option>';
                            addBtn.disabled = true;
                        });

                    addBtn.addEventListener('click', async () => {
                        const selectedAssetId = Number(addSelect.value);
                        if (!selectedAssetId) {
                            msgEl.textContent = 'Select a device to add to this desk.';
                            msgEl.className = 'form-message error-message';
                            return;
                        }
                        addBtn.disabled = true;
                        try {
                            const res = await window.api.post('asset-groups/assign', {
                                desk_group_id: Number(focused.desk_group_id),
                                asset_ids: [selectedAssetId],
                            });
                            msgEl.textContent = res.message || 'Device added to desk.';
                            msgEl.className = 'form-message success-message';
                            await reload();
                            if (typeof onChanged === 'function') await onChanged();
                        } catch (err) {
                            msgEl.textContent = err.message || 'Unable to add device to desk.';
                            msgEl.className = 'form-message error-message';
                            addBtn.disabled = false;
                        }
                    });
                }

                listEl.querySelectorAll('[data-action="remove-member"]').forEach((btn) => {
                    btn.addEventListener('click', async () => {
                        const aid = Number(btn.getAttribute('data-asset-id'));
                        btn.disabled = true;
                        try {
                            const res = await window.api.post('asset-groups/assign', {
                                desk_group_id: null,
                                asset_ids: [aid],
                            });
                            msgEl.textContent = res.message || 'Device removed from desk.';
                            msgEl.className = 'form-message success-message';
                            await reload();
                            if (typeof onChanged === 'function') await onChanged();
                        } catch (err) {
                            msgEl.textContent = err.message || 'Unable to remove device.';
                            msgEl.className = 'form-message error-message';
                            btn.disabled = false;
                        }
                    });
                });
                return;
            }

            // All Desk Units view
            titleEl.textContent = 'Desk Units';
            subEl.textContent = 'Click a desk name to view or remove its assigned devices.';
            if (toolbarEl) toolbarEl.hidden = cachedGroups.length === 0;
            if (showAllBtn) showAllBtn.hidden = true;
            if (dissolveBtn) dissolveBtn.hidden = true;

            const q = (searchEl?.value || '').trim().toLowerCase();
            const filtered = q
                ? cachedGroups.filter((g) => {
                    const hay = [
                        g.group_name,
                        g.unit_name,
                        g.desk_location,
                        ...(Array.isArray(g.assets) ? g.assets.map((m) => `${m.type_name} ${m.serial_number}`) : []),
                    ].join(' ').toLowerCase();
                    return hay.includes(q);
                })
                : cachedGroups;

            if (filtered.length === 0) {
                listEl.innerHTML = cachedGroups.length === 0
                    ? '<p class="small-muted" style="padding: 12px 0;">No desk units created yet. Select devices in the asset table and click <strong>Group as Desk / Unit</strong>.</p>'
                    : '<p class="small-muted" style="padding: 12px 0;">No desk units match your filter.</p>';
                return;
            }

            const totalFiltered = filtered.length;
            const totalPages = Math.max(1, Math.ceil(totalFiltered / DESK_PAGE_SIZE));
            if (deskPage >= totalPages) deskPage = totalPages - 1;
            const startIdx = deskPage * DESK_PAGE_SIZE;
            const pageItems = filtered.slice(startIdx, startIdx + DESK_PAGE_SIZE);

            listEl.innerHTML = `
                <table class="desk-table">
                    <thead>
                        <tr>
                            <th>Desk Name</th>
                            <th>Branch / Location</th>
                            <th>Devices</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${pageItems.map((g) => {
                            const count = Array.isArray(g.assets) ? g.assets.length : Number(g.asset_count || 0);
                            const loc = [g.unit_name, g.desk_location].filter(Boolean).join(' • ') || '—';
                            return `
                                <tr>
                                    <td>
                                        <button type="button" class="desk-link-btn" data-action="open-desk" data-group-id="${g.desk_group_id}">${esc(g.group_name)}</button>
                                    </td>
                                    <td>${esc(loc)}</td>
                                    <td>${count} device(s)</td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <button type="button" class="desk-action-link" data-action="open-desk" data-group-id="${g.desk_group_id}">View</button>
                                        <button type="button" class="desk-action-link" data-action="dissolve-group" data-group-id="${g.desk_group_id}" data-group-name="${esc(g.group_name)}">Dissolve</button>
                                    </td>
                                </tr>
                            `;
                        }).join('')}
                    </tbody>
                </table>
                ${totalFiltered > DESK_PAGE_SIZE ? `
                    <div class="table-pagination" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 12px; padding-top: 10px; border-top: 1px solid #efebe8;">
                        <span class="small-muted">Showing ${startIdx + 1}–${Math.min(startIdx + DESK_PAGE_SIZE, totalFiltered)} of ${totalFiltered}</span>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="secondary-button compact-button" data-action="desk-prev-page" ${deskPage <= 0 ? 'disabled' : ''}>Previous</button>
                            <button type="button" class="secondary-button compact-button" data-action="desk-next-page" ${deskPage >= totalPages - 1 ? 'disabled' : ''}>Next</button>
                        </div>
                    </div>
                ` : ''}
            `;

            const prevBtn = listEl.querySelector('[data-action="desk-prev-page"]');
            const nextBtn = listEl.querySelector('[data-action="desk-next-page"]');
            if (prevBtn) {
                prevBtn.addEventListener('click', () => {
                    if (deskPage > 0) {
                        deskPage -= 1;
                        draw();
                    }
                });
            }
            if (nextBtn) {
                nextBtn.addEventListener('click', () => {
                    if (deskPage < totalPages - 1) {
                        deskPage += 1;
                        draw();
                    }
                });
            }

            listEl.querySelectorAll('[data-action="open-desk"]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    activeFocusId = Number(btn.getAttribute('data-group-id'));
                    msgEl.textContent = '';
                    draw();
                });
            });

            listEl.querySelectorAll('[data-action="dissolve-group"]').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const gid = Number(btn.getAttribute('data-group-id'));
                    const gname = btn.getAttribute('data-group-name') || 'this desk';
                    if (typeof window.confirmDialog === 'function') {
                        const ok = await window.confirmDialog({
                            title: 'Dissolve Desk Group',
                            message: `Remove "${gname}"? All devices will remain in the asset register as standalone assets.`,
                            confirmText: 'Dissolve',
                            danger: true,
                        });
                        if (!ok) return;
                    }
                    btn.disabled = true;
                    try {
                        const res = await window.api.post('asset-groups/delete', { desk_group_id: gid });
                        msgEl.textContent = res.message || 'Desk group dissolved.';
                        msgEl.className = 'form-message success-message';
                        await reload();
                        if (typeof onChanged === 'function') await onChanged();
                    } catch (err) {
                        msgEl.textContent = err.message || 'Unable to dissolve desk group.';
                        msgEl.className = 'form-message error-message';
                        btn.disabled = false;
                    }
                });
            });
        }

        async function reload() {
            listEl.innerHTML = '<p class="small-muted" style="padding: 12px 0;">Loading...</p>';
            try {
                cachedGroups = await fetchDeskGroups(orgUnitId);
                draw();
            } catch (err) {
                listEl.innerHTML = `<p class="form-message error-message">${esc(err.message || 'Unable to load desk units.')}</p>`;
            }
        }

        if (!dialog.open) dialog.showModal();
        await reload();
    }

    function createDeskBadge(groupName, groupId, onClick) {
        ensureDeskGroupStyles();
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'desk-group-pill';
        btn.title = `View or manage desk unit: ${groupName}`;
        btn.textContent = `Desk: ${groupName}`;
        if (typeof onClick === 'function') {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                onClick(Number(groupId));
            });
        }
        return btn;
    }

    ensureDeskGroupStyles();

    window.AssetSpecsUI = {
        mountStorageList,
        setStorageRequired,
        readStorageDrives,
        formatCapacity,
        formatStorageSummary,
        formatComputerSpecsSummary,
    };

    window.AssetDeskGroupUI = {
        fetchDeskGroups,
        populateGroupSelect,
        openGroupDevicesModal,
        openManageDeskGroupsModal,
        createDeskBadge,
    };
})();
