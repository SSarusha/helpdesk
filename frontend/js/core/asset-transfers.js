(() => {
    'use strict';

    let activeAsset = null;
    let completionHandler = null;
    let organizationUnits = null;

    const dialog = document.querySelector('#asset-transfer-dialog');
    const form = document.querySelector('#asset-transfer-form');
    const parentSelect = document.querySelector('#asset-transfer-parent');
    const branchSelect = document.querySelector('#asset-transfer-branch');
    const temporaryFields = document.querySelector('#asset-transfer-temporary-fields');
    const dueDateInput = document.querySelector('#asset-transfer-due-date');
    const message = document.querySelector('#asset-transfer-message');

    function getLocalDate(daysFromToday) {
        const date = new Date();
        date.setDate(date.getDate() + daysFromToday);
        const localDate = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
        return localDate.toISOString().slice(0, 10);
    }

    function getUnitLabel(unit) {
        return unit.parent_unit_name ? `${unit.parent_unit_name} — ${unit.unit_name}` : unit.unit_name;
    }

    async function loadOrganizationUnits() {
        if (organizationUnits) return organizationUnits;
        const result = await window.api.get('org-units');
        if (result.status !== 'success' || !Array.isArray(result.org_units)) {
            throw new Error(result.message || 'Unable to load destination branches.');
        }
        organizationUnits = result.org_units;
        return organizationUnits;
    }

    function populateParentOptions(units) {
        const branches = units.filter((unit) => unit.unit_type === 'branch');
        const parentIds = new Set(branches.map((unit) => Number(unit.parent_org_unit_id)).filter(Boolean));
        const parents = units.filter((unit) => parentIds.has(Number(unit.org_unit_id)));
        parentSelect.innerHTML = '<option value="">Select a department / sub-department</option>';
        parents.forEach((unit) => {
            const option = document.createElement('option');
            option.value = String(unit.org_unit_id);
            option.textContent = unit.unit_name;
            parentSelect.append(option);
        });
        parentSelect.onchange = () => populateBranchOptions(branches);
        populateBranchOptions(branches);
    }

    function populateBranchOptions(branches) {
        const parentId = Number(parentSelect.value);
        branchSelect.replaceChildren();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select destination branch';
        branchSelect.append(placeholder);
        branches
            .filter((branch) => Number(branch.parent_org_unit_id) === parentId)
            .forEach((branch) => {
                if (activeAsset && Number(branch.org_unit_id) === Number(activeAsset.home_org_unit_id)) return;
                const option = document.createElement('option');
                option.value = String(branch.org_unit_id);
                option.textContent = getUnitLabel(branch);
                branchSelect.append(option);
            });
    }

    function updateTypeFields() {
        const selected = form.querySelector('input[name="transfer_type"]:checked');
        const isTemporary = selected && selected.value === 'temporary';
        temporaryFields.hidden = !isTemporary;
        dueDateInput.required = Boolean(isTemporary);
    }

    async function open(asset, onComplete) {
        if (!dialog || !form) throw new Error('Asset transfer dialog is unavailable.');
        activeAsset = asset;
        completionHandler = onComplete;
        form.reset();
        message.textContent = '';
        dueDateInput.min = getLocalDate(1);
        dueDateInput.max = getLocalDate(14);
        dueDateInput.value = getLocalDate(7);
        try {
            populateParentOptions(await loadOrganizationUnits());
            updateTypeFields();
            dialog.showModal();
        } catch (error) {
            activeAsset = null;
            completionHandler = null;
            throw error;
        }
    }

    async function confirmReceipt(transfer, onComplete) {
        const confirmed = await window.confirmDialog({
            title: 'Confirm asset receipt',
            message: `Confirm that asset ${transfer.serial_number || ''} has arrived at your branch?`,
            confirmText: 'Confirm receipt'
        });
        if (!confirmed) return;
        const result = await window.api.post('assets/transfers/confirm-receipt', {
            asset_transfer_id: Number(transfer.asset_transfer_id)
        });
        if (typeof onComplete === 'function') await onComplete(result);
    }

    async function confirmReturn(transfer, asset, onComplete) {
        const confirmed = await window.confirmDialog({
            title: 'Confirm temporary asset return',
            message: `Confirm that asset ${asset.serial_number} has physically returned to its owning branch?`,
            confirmText: 'Confirm return'
        });
        if (!confirmed) return;
        const result = await window.api.post('assets/transfers/return', {
            asset_transfer_id: Number(transfer.asset_transfer_id)
        });
        if (typeof onComplete === 'function') await onComplete(result);
    }

    function ensureExtendDialog() {
        let extendDialog = document.querySelector('#extend-transfer-due-date-dialog');
        if (extendDialog) return extendDialog;
        extendDialog = document.createElement('dialog');
        extendDialog.id = 'extend-transfer-due-date-dialog';
        extendDialog.className = 'app-dialog';
        extendDialog.innerHTML = `
            <div class="dialog-header">
                <h2>Extend Return-By Date</h2>
                <button type="button" class="btn-inspect-close" id="close-extend-transfer-dialog" aria-label="Close dialog">&times;</button>
            </div>
            <form id="extend-transfer-due-date-form" class="dialog-form">
                <p id="extend-transfer-summary" class="small-muted"></p>
                <div class="form-group">
                    <label for="extend-transfer-new-date">New return-by date</label>
                    <input type="date" id="extend-transfer-new-date" class="form-control" required>
                </div>
                <p id="extend-transfer-message" class="form-message" aria-live="polite"></p>
                <div class="dialog-actions">
                    <button type="button" class="secondary-button" id="cancel-extend-transfer-dialog">Cancel</button>
                    <button type="submit" class="primary-button">Save New Date</button>
                </div>
            </form>
        `;
        document.body.append(extendDialog);
        extendDialog.querySelector('#close-extend-transfer-dialog').addEventListener('click', () => extendDialog.close());
        extendDialog.querySelector('#cancel-extend-transfer-dialog').addEventListener('click', () => extendDialog.close());
        return extendDialog;
    }

    function extendDueDate(transfer, onComplete) {
        const extendDialog = ensureExtendDialog();
        const extendForm = extendDialog.querySelector('#extend-transfer-due-date-form');
        const dateInput = extendDialog.querySelector('#extend-transfer-new-date');
        const summary = extendDialog.querySelector('#extend-transfer-summary');
        const msg = extendDialog.querySelector('#extend-transfer-message');

        const minDate = getLocalDate(1);
        const maxDate = getLocalDate(30);
        dateInput.min = minDate;
        dateInput.max = maxDate;
        dateInput.value = getLocalDate(7);
        summary.textContent = `Asset ${transfer.serial_number || ''} (current return-by: ${transfer.due_date || '—'})`;
        msg.textContent = '';

        extendForm.onsubmit = async (event) => {
            event.preventDefault();
            if (!extendForm.reportValidity()) return;
            const submit = extendForm.querySelector('[type="submit"]');
            submit.disabled = true;
            msg.textContent = 'Updating return-by date…';
            try {
                const result = await window.api.post('assets/transfers/extend', {
                    asset_transfer_id: Number(transfer.asset_transfer_id),
                    due_date: dateInput.value
                });
                extendDialog.close();
                if (typeof onComplete === 'function') await onComplete(result);
            } catch (error) {
                msg.textContent = error.message || 'Unable to extend return-by date.';
            } finally {
                submit.disabled = false;
            }
        };

        extendDialog.showModal();
    }

    if (form) {
        form.querySelectorAll('input[name="transfer_type"]').forEach((input) => {
            input.addEventListener('change', updateTypeFields);
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!activeAsset || !form.reportValidity()) return;
            const type = form.querySelector('input[name="transfer_type"]:checked').value;
            const destinationId = Number(branchSelect.value);
            const destination = organizationUnits.find((unit) => Number(unit.org_unit_id) === destinationId);
            if (!destination) {
                message.textContent = 'Select an active destination branch.';
                return;
            }
            if (type === 'permanent') {
                const confirmed = await window.confirmDialog({
                    title: 'Permanently transfer asset',
                    message: `Transfer ownership of ${activeAsset.serial_number} to ${getUnitLabel(destination)}? This cannot be undone from this screen.`,
                    confirmText: 'Transfer ownership'
                });
                if (!confirmed) return;
            }
            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            message.textContent = 'Saving transfer request…';
            const payload = {
                asset_id: Number(activeAsset.asset_id),
                destination_org_unit_id: destinationId,
                transfer_type: type
            };
            if (type === 'temporary') payload.due_date = dueDateInput.value;
            try {
                const result = await window.api.post('assets/transfers', payload);
                dialog.close();
                if (typeof completionHandler === 'function') await completionHandler(result);
            } catch (error) {
                message.textContent = error.message || 'Unable to transfer this asset.';
            } finally {
                submit.disabled = false;
            }
        });
    }

    document.querySelector('#close-asset-transfer-dialog')?.addEventListener('click', () => dialog.close());
    document.querySelector('#cancel-asset-transfer-dialog')?.addEventListener('click', () => dialog.close());

    window.assetTransferDialog = { open, confirmReceipt, confirmReturn, extendDueDate };
})();
