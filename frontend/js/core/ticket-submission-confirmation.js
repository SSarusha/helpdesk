'use strict';

(function () {
    const dialog = document.querySelector('#ticket-submission-confirmation-dialog');
    if (!dialog) return;

    const details = dialog.querySelector('#ticket-submission-confirmation-details');
    const cancelButton = dialog.querySelector('#ticket-submission-confirmation-cancel');
    const confirmButton = dialog.querySelector('#ticket-submission-confirmation-confirm');
    let resolveConfirmation = null;

    function finish(confirmed) {
        if (!resolveConfirmation) return;
        const resolve = resolveConfirmation;
        resolveConfirmation = null;
        if (dialog.open) dialog.close();
        resolve(confirmed);
    }

    cancelButton.addEventListener('click', () => finish(false));
    confirmButton.addEventListener('click', () => finish(true));
    dialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        finish(false);
    });

    window.SLRTicketSubmissionConfirmation = {
        confirm(fields, confirmText = 'Confirm and Submit Ticket') {
            if (resolveConfirmation) {
                throw new Error('A ticket submission confirmation is already open.');
            }
            if (!Array.isArray(fields)) {
                throw new TypeError('Ticket confirmation details must be an array.');
            }

            details.replaceChildren();
            fields.forEach(({ label, value, wide = false }) => {
                const row = document.createElement('div');
                if (wide) row.className = 'ticket-detail-wide';

                const term = document.createElement('dt');
                term.textContent = label;
                const description = document.createElement('dd');
                description.textContent = value === null || value === undefined || value === ''
                    ? 'Not provided'
                    : String(value);
                row.append(term, description);
                details.append(row);
            });

            confirmButton.textContent = confirmText;
            return new Promise((resolve, reject) => {
                resolveConfirmation = resolve;
                try {
                    dialog.showModal();
                    cancelButton.focus();
                } catch (error) {
                    resolveConfirmation = null;
                    reject(error);
                }
            });
        },
    };
}());
