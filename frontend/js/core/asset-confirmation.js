'use strict';

(function () {
    class AssetConfirmationDialog {
        constructor(dialog, loadAsset, onConfirm, onReselect) {
            this.dialog = dialog;
            this.loadAsset = loadAsset;
            this.onConfirm = onConfirm;
            this.onReselect = onReselect;
            this.requestId = 0;
            this.pendingAsset = null;
            this.assetDetails = null;
            this.title = dialog.querySelector('[data-asset-confirm-title]');
            this.status = dialog.querySelector('[data-asset-confirm-status]');
            this.question = dialog.querySelector('[data-asset-confirm-question]');
            this.photo = dialog.querySelector('[data-asset-confirm-photo]');
            this.photoNote = dialog.querySelector('[data-asset-confirm-photo-note]');
            this.specifications = dialog.querySelector('[data-asset-confirm-specifications]');
            this.confirmButton = dialog.querySelector('[data-asset-confirm-yes]');
            this.confirmButton.addEventListener('click', () => this.confirm());
            dialog.querySelector('[data-asset-confirm-no]').addEventListener('click', () => this.reselect());
            dialog.addEventListener('cancel', (event) => {
                event.preventDefault();
                this.reselect();
            });
        }

        async open(asset) {
            if (!asset) return;
            const requestId = ++this.requestId;
            this.pendingAsset = asset;
            this.assetDetails = null;
            this.title.textContent = `Confirm ${asset.serial_number}`;
            this.status.textContent = 'Loading complete asset details…';
            this.status.className = 'asset-confirmation-status';
            this.question.hidden = true;
            this.specifications.replaceChildren();
            this.photo.hidden = true;
            this.photo.onerror = null;
            this.photo.removeAttribute('src');
            this.photoNote.hidden = false;
            this.photoNote.textContent = 'No reference photo is on file.';
            this.confirmButton.disabled = true;
            if (!this.dialog.open) this.dialog.showModal();

            try {
                const details = await this.loadAsset(asset.asset_id);
                if (requestId !== this.requestId) return;
                if (!details || Number(details.asset_id) !== Number(asset.asset_id)) {
                    throw new Error('Complete asset details were not returned.');
                }
                this.assetDetails = details;
                this.renderDetails(details);
                this.status.textContent = '';
                this.question.hidden = false;
                this.confirmButton.disabled = false;
            } catch (error) {
                if (requestId !== this.requestId) return;
                this.status.textContent = `Unable to load full asset details: ${error.message}`;
                this.status.classList.add('asset-confirmation-status--error');
            }
        }

        renderDetails(asset) {
            const photoRequestId = this.requestId;
            const formatLabel = (value) => String(value)
                .replace(/_/g, ' ')
                .replace(/\b\w/g, (letter) => letter.toUpperCase());
            const values = [
                ['Device type', asset.type_name],
                ['Serial number', asset.serial_number],
                ['Brand / manufacturer', asset.manufacturer],
                ['Model', asset.model],
                ['Description', asset.description],
                ['Memory', asset.ram_gb ? `${asset.ram_gb} GB` : null],
                ['Processor', asset.processor_type ? formatLabel(asset.processor_type) : null],
                ['Storage', asset.storage_type ? formatLabel(asset.storage_type) : null],
                ['Printer color mode', asset.printer_color_mode ? formatLabel(asset.printer_color_mode) : null],
                ['Duplex printing', asset.printer_duplex === null || asset.printer_duplex === undefined
                    ? null
                    : (Number(asset.printer_duplex) === 1 ? 'Yes' : 'No')],
                ['Warranty expiry', asset.warranty_expiry_date],
                ['Condition', asset.current_condition ? formatLabel(asset.current_condition) : null],
                ['Lifecycle status', asset.lifecycle_status ? formatLabel(asset.lifecycle_status) : null],
                ['Branch / home unit', [asset.home_parent_unit_name, asset.home_unit_name].filter(Boolean).join(' / ')],
                ['Current location', [asset.location_parent_unit_name, asset.current_location_name].filter(Boolean).join(' / ')],
            ];

            values.forEach(([label, value]) => {
                const term = document.createElement('dt');
                term.textContent = label;
                const description = document.createElement('dd');
                description.textContent = value === null || value === undefined || value === ''
                    ? 'Not recorded'
                    : String(value);
                this.specifications.append(term, description);
            });

            const hasReferencePhoto = [true, 1, '1'].includes(asset.reference_photo_available);
            const photoUrl = asset.reference_photo_url
                || asset.asset_photo_url
                || asset.photo_url
                || asset.image_url
                || (hasReferencePhoto && window.api
                    ? `${window.api.baseUrl}assets/photo?id=${encodeURIComponent(asset.asset_id)}`
                    : null);
            if (!photoUrl) return;

            try {
                const url = new URL(photoUrl, window.location.href);
                if (url.origin !== window.location.origin) {
                    this.photoNote.textContent = 'The reference photo is not available from this site.';
                    return;
                }
                this.photo.src = url.href;
                this.photo.alt = `Reference photo of ${asset.type_name} serial number ${asset.serial_number}`;
                this.photo.hidden = false;
                this.photoNote.hidden = true;
                this.photo.onerror = () => {
                    if (photoRequestId !== this.requestId) return;
                    this.photo.hidden = true;
                    this.photoNote.textContent = 'The reference photo could not be loaded.';
                    this.photoNote.hidden = false;
                };
            } catch (error) {
                this.photoNote.textContent = 'The reference photo is not available.';
            }
        }

        confirm() {
            if (!this.pendingAsset || !this.assetDetails) return;
            this.onConfirm(this.assetDetails);
            this.finish();
        }

        reselect() {
            this.finish();
            this.onReselect();
        }

        finish() {
            this.requestId += 1;
            this.pendingAsset = null;
            this.assetDetails = null;
            this.confirmButton.disabled = true;
            if (this.dialog.open) this.dialog.close();
        }
    }

    window.SLRAssetConfirmation = AssetConfirmationDialog;
}());
