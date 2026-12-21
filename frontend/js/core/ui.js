/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Core UI Component Library: Toasts, Confirm Dialogs, Pagination, Empty States, SVG Icons
 */

'use strict';

(function () {
    // -------------------------------------------------------------------------
    // Helper: HTML escaping
    // -------------------------------------------------------------------------
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // -------------------------------------------------------------------------
    // 1. Icon Library (Clean 24x24 SVG Paths, stroke="currentColor", stroke-width="2")
    // -------------------------------------------------------------------------
    const ICONS = {
        'search': '<circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>',
        'check': '<polyline points="20 6 9 17 4 12"></polyline>',
        'x': '<line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line>',
        'alert-circle': '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line>',
        'alert-triangle': '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line>',
        'info': '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line>',
        'phone': '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>',
        'clock': '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        'tool': '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"></path>',
        'monitor': '<rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line>',
        'box': '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line>',
        'file-text': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline>',
        'inbox': '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"></polyline><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"></path>',
        'chevron-left': '<polyline points="15 18 9 12 15 6"></polyline>',
        'chevron-right': '<polyline points="9 18 15 12 9 6"></polyline>',
        'refresh-cw': '<polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>',
        'user': '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
        'settings': '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>',
        'lock': '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path>'
    };

    // Aliases for convenience
    ICONS['error'] = ICONS['alert-circle'];
    ICONS['warning'] = ICONS['alert-triangle'];
    ICONS['danger'] = ICONS['alert-circle'];
    ICONS['success'] = ICONS['check'];
    ICONS['close'] = ICONS['x'];

    function getIcon(name, size = 16, className = '') {
        const path = ICONS[name] || ICONS['info'];
        const classAttr = className ? ` class="${escapeHtml(className)}"` : '';
        return `<svg${classAttr} width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${path}</svg>`;
    }

    // -------------------------------------------------------------------------
    // 2. Toast Notifications
    // -------------------------------------------------------------------------
    function ensureToastContainer() {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.className = 'toast-container';
            container.setAttribute('aria-live', 'polite');
            container.setAttribute('aria-atomic', 'true');
            document.body.appendChild(container);
        }
        return container;
    }

    function toast(message, type = 'info', duration = 4000) {
        const container = ensureToastContainer();
        const validTypes = ['info', 'success', 'warning', 'danger'];
        const normalizedType = validTypes.includes(type) ? type : (type === 'error' ? 'danger' : 'info');

        const iconMap = {
            'info': 'info',
            'success': 'check',
            'warning': 'alert-triangle',
            'danger': 'alert-circle'
        };

        const isAlert = normalizedType === 'danger' || normalizedType === 'warning';
        const toastEl = document.createElement('div');
        toastEl.className = `toast toast--${normalizedType}`;
        // Accessible role="alert" for danger/warning, role="status" for info/success
        if (isAlert) {
            toastEl.setAttribute('role', 'alert');
        } else {
            toastEl.setAttribute('role', 'status');
        }

        toastEl.innerHTML = `
            <span class="toast__icon" aria-hidden="true">${getIcon(iconMap[normalizedType], 18, 'toast__svg')}</span>
            <div class="toast__message">${escapeHtml(message)}</div>
            <button type="button" class="toast__close" aria-label="Dismiss notification">
                ${getIcon('x', 14, 'toast__close-svg')}
            </button>
        `;

        let dismissed = false;
        let timer = null;

        function dismiss() {
            if (dismissed) return;
            dismissed = true;
            if (timer) clearTimeout(timer);
            toastEl.classList.add('toast--hiding');
            toastEl.style.opacity = '0';
            toastEl.style.transform = 'translateY(-6px)';
            toastEl.style.transition = 'opacity 200ms ease, transform 200ms ease';
            setTimeout(() => {
                if (toastEl.parentNode) {
                    toastEl.parentNode.removeChild(toastEl);
                }
            }, 220);
        }

        const closeBtn = toastEl.querySelector('.toast__close');
        if (closeBtn) {
            closeBtn.addEventListener('click', dismiss);
        }

        container.appendChild(toastEl);

        // Animate entrance
        requestAnimationFrame(() => {
            toastEl.classList.add('toast--visible');
        });

        if (duration > 0) {
            timer = setTimeout(dismiss, duration);
        }

        return { dismiss, element: toastEl };
    }

    // -------------------------------------------------------------------------
    // 3. Confirm Dialog (Accessible Modal returning Promise<boolean>)
    // -------------------------------------------------------------------------
    function confirmDialog({
        title = 'Confirmation Required',
        message = 'Are you sure you want to proceed?',
        confirmText = 'Confirm',
        cancelText = 'Cancel',
        danger = false
    } = {}) {
        return new Promise((resolve) => {
            const dialog = document.createElement('dialog');
            dialog.className = 'dialog dialog--sm app-dialog';
            dialog.setAttribute('aria-modal', 'true');
            dialog.setAttribute('aria-labelledby', 'slr-confirm-title');
            dialog.setAttribute('aria-describedby', 'slr-confirm-message');

            const confirmBtnClass = danger ? 'btn btn--danger' : 'btn btn--primary';

            dialog.innerHTML = `
                <div class="dialog__header dialog-header">
                    <h3 id="slr-confirm-title" class="dialog__title" style="margin:0;font-size:var(--text-md, 16px);font-weight:700;color:var(--slr-maroon-dark, #772221);">${escapeHtml(title)}</h3>
                    <button type="button" class="dialog__close" aria-label="Close dialog" style="background:none;border:none;cursor:pointer;padding:4px;color:var(--slr-text-muted, #706b67);display:inline-flex;align-items:center;">
                        ${getIcon('x', 16)}
                    </button>
                </div>
                <div class="dialog__body dialog-body" style="padding:16px 20px;">
                    <p id="slr-confirm-message" class="dialog__message" style="margin:0;font-size:var(--text-base, 14px);line-height:1.5;color:var(--slr-text, #2b2524);">${escapeHtml(message)}</p>
                </div>
                <div class="dialog__footer dialog-actions" style="display:flex;justify-content:flex-end;gap:8px;padding:12px 20px;border-top:1px solid var(--slr-border-soft, #eeebe7);">
                    <button type="button" class="btn btn--secondary dialog__btn-cancel">${escapeHtml(cancelText)}</button>
                    <button type="button" class="${confirmBtnClass} dialog__btn-confirm">${escapeHtml(confirmText)}</button>
                </div>
            `;

            document.body.appendChild(dialog);

            let resolved = false;
            function finish(result) {
                if (resolved) return;
                resolved = true;
                try {
                    if (typeof dialog.close === 'function' && dialog.open) {
                        dialog.close();
                    }
                } catch (e) {
                    // Ignore
                }
                if (dialog.parentNode) {
                    dialog.parentNode.removeChild(dialog);
                }
                resolve(result);
            }

            const cancelBtn = dialog.querySelector('.dialog__btn-cancel');
            const confirmBtn = dialog.querySelector('.dialog__btn-confirm');
            const closeBtn = dialog.querySelector('.dialog__close');

            if (cancelBtn) cancelBtn.addEventListener('click', () => finish(false));
            if (closeBtn) closeBtn.addEventListener('click', () => finish(false));
            if (confirmBtn) confirmBtn.addEventListener('click', () => finish(true));

            // Native <dialog> cancel event (ESC key)
            dialog.addEventListener('cancel', (e) => {
                e.preventDefault();
                finish(false);
            });

            // Backdrop click handling
            dialog.addEventListener('click', (e) => {
                const rect = dialog.getBoundingClientRect();
                const clickedOutside =
                    e.clientX < rect.left ||
                    e.clientX > rect.right ||
                    e.clientY < rect.top ||
                    e.clientY > rect.bottom;
                if (clickedOutside) {
                    finish(false);
                }
            });

            // Fallback keydown for ESC
            dialog.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    finish(false);
                }
            });

            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }

            // Focus the confirm button
            if (confirmBtn) {
                setTimeout(() => confirmBtn.focus(), 50);
            }
        });
    }

    // -------------------------------------------------------------------------
    // 4. Pagination Component
    // -------------------------------------------------------------------------
    function renderPagination({
        currentPage = 1,
        totalPages = null,
        totalItems = null,
        pageSize = 10,
        onPageChange = null
    } = {}) {
        let pages = totalPages;
        if (pages === null && totalItems !== null && pageSize > 0) {
            pages = Math.ceil(totalItems / pageSize);
        }
        if (!pages || pages < 1) pages = 1;

        const cur = Math.max(1, Math.min(currentPage, pages));

        const container = document.createElement('nav');
        container.className = 'pagination';
        container.setAttribute('aria-label', 'Pagination Navigation');

        const prevDisabled = cur <= 1;
        const nextDisabled = cur >= pages;

        let pagesHtml = '';
        const maxButtons = 7;

        if (pages <= maxButtons) {
            for (let i = 1; i <= pages; i++) {
                pagesHtml += `<button type="button" class="pagination__btn pagination__num btn btn--sm ${i === cur ? 'pagination__btn--active btn--primary' : 'btn--secondary'}" data-page="${i}" ${i === cur ? 'aria-current="page"' : ''}>${i}</button>`;
            }
        } else {
            // First page
            pagesHtml += `<button type="button" class="pagination__btn pagination__num btn btn--sm ${1 === cur ? 'pagination__btn--active btn--primary' : 'btn--secondary'}" data-page="1" ${1 === cur ? 'aria-current="page"' : ''}>1</button>`;

            let start = Math.max(2, cur - 1);
            let end = Math.min(pages - 1, cur + 1);

            if (cur <= 3) {
                end = 4;
            } else if (cur >= pages - 2) {
                start = pages - 3;
            }

            if (start > 2) {
                pagesHtml += `<span class="pagination__ellipsis" aria-hidden="true">&hellip;</span>`;
            }

            for (let i = start; i <= end; i++) {
                pagesHtml += `<button type="button" class="pagination__btn pagination__num btn btn--sm ${i === cur ? 'pagination__btn--active btn--primary' : 'btn--secondary'}" data-page="${i}" ${i === cur ? 'aria-current="page"' : ''}>${i}</button>`;
            }

            if (end < pages - 1) {
                pagesHtml += `<span class="pagination__ellipsis" aria-hidden="true">&hellip;</span>`;
            }

            // Last page
            pagesHtml += `<button type="button" class="pagination__btn pagination__num btn btn--sm ${pages === cur ? 'pagination__btn--active btn--primary' : 'btn--secondary'}" data-page="${pages}" ${pages === cur ? 'aria-current="page"' : ''}>${pages}</button>`;
        }

        container.innerHTML = `
            <div class="pagination__controls" style="display:flex;align-items:center;justify-content:center;gap:6px;flex-wrap:wrap;">
                <button type="button" class="pagination__btn pagination__prev btn btn--secondary btn--sm" data-page="${cur - 1}" ${prevDisabled ? 'disabled aria-disabled="true"' : ''} aria-label="Previous page">
                    ${getIcon('chevron-left', 14)} Prev
                </button>
                <div class="pagination__pages" style="display:inline-flex;align-items:center;gap:4px;">
                    ${pagesHtml}
                </div>
                <button type="button" class="pagination__btn pagination__next btn btn--secondary btn--sm" data-page="${cur + 1}" ${nextDisabled ? 'disabled aria-disabled="true"' : ''} aria-label="Next page">
                    Next ${getIcon('chevron-right', 14)}
                </button>
            </div>
            ${totalItems !== null ? `<div class="pagination__summary" style="font-size:var(--text-xs, 12px);color:var(--slr-text-muted, #706b67);margin-top:4px;text-align:center;">Showing page ${cur} of ${pages} (${totalItems} items)</div>` : ''}
        `;

        if (typeof onPageChange === 'function') {
            container.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-page]');
                if (btn && !btn.hasAttribute('disabled')) {
                    const targetPage = parseInt(btn.getAttribute('data-page'), 10);
                    if (targetPage && targetPage !== cur && targetPage >= 1 && targetPage <= pages) {
                        onPageChange(targetPage);
                    }
                }
            });
        }

        // Allow both DOM element usage and template literal string coercion
        container.toString = function () {
            return container.outerHTML;
        };

        return container;
    }

    // -------------------------------------------------------------------------
    // 5. Empty State Component
    // -------------------------------------------------------------------------
    function renderEmptyState({
        icon = 'inbox',
        title = 'No records found',
        message = '',
        actionText = null,
        onAction = null
    } = {}) {
        const container = document.createElement('div');
        container.className = 'empty-state';

        container.innerHTML = `
            <div class="empty-state__icon" style="margin-bottom:12px;color:var(--slr-ochre, #db7d39);">${getIcon(icon, 36, 'empty-state__svg')}</div>
            <h4 class="empty-state__title" style="margin:0 0 6px;font-size:var(--text-base, 14px);font-weight:600;color:var(--slr-maroon-dark, #772221);">${escapeHtml(title)}</h4>
            ${message ? `<p class="empty-state__message" style="margin:0 0 12px;font-size:var(--text-sm, 13px);color:var(--slr-text-muted, #706b67);max-width:380px;">${escapeHtml(message)}</p>` : ''}
            ${actionText ? `<button type="button" class="btn btn--secondary btn--sm empty-state__action">${escapeHtml(actionText)}</button>` : ''}
        `;

        if (actionText && typeof onAction === 'function') {
            const btn = container.querySelector('.empty-state__action');
            if (btn) {
                btn.addEventListener('click', onAction);
            }
        }

        container.toString = function () {
            return container.outerHTML;
        };

        return container;
    }

    // -------------------------------------------------------------------------
    // Self-contained Baseline Styles for Toasts
    // -------------------------------------------------------------------------
    if (typeof document !== 'undefined') {
        const styleId = 'slr-ui-toast-fallback-styles';
        if (!document.getElementById(styleId)) {
            const style = document.createElement('style');
            style.id = styleId;
            style.textContent = `
                .toast-container {
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    z-index: var(--z-toast, 1000);
                    display: flex;
                    flex-direction: column;
                    gap: 10px;
                    max-width: min(420px, calc(100vw - 32px));
                    pointer-events: none;
                }
                .toast {
                    pointer-events: auto;
                    display: flex;
                    align-items: flex-start;
                    gap: 12px;
                    padding: 12px 14px;
                    border-radius: var(--radius-md, 6px);
                    background: #ffffff;
                    border: 1px solid var(--slr-border, #dfdbd6);
                    box-shadow: 0 4px 16px rgba(43, 37, 36, 0.12);
                    font-size: var(--text-sm, 13px);
                    line-height: 1.45;
                    color: var(--slr-text, #2b2524);
                    transition: all 200ms ease;
                    opacity: 0;
                    transform: translateY(-8px);
                }
                .toast.toast--visible {
                    opacity: 1;
                    transform: translateY(0);
                }
                .toast__icon {
                    flex-shrink: 0;
                    display: inline-flex;
                    margin-top: 1px;
                }
                .toast__message {
                    flex: 1;
                    word-break: break-word;
                }
                .toast__close {
                    flex-shrink: 0;
                    background: none;
                    border: none;
                    cursor: pointer;
                    padding: 2px;
                    color: var(--slr-slate, #9d9d9d);
                    border-radius: var(--radius-sm, 4px);
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                }
                .toast__close:hover {
                    color: var(--slr-text, #2b2524);
                }
                .toast--info {
                    border-left: 4px solid var(--color-info, #1565c0);
                }
                .toast--info .toast__icon {
                    color: var(--color-info, #1565c0);
                }
                .toast--success {
                    border-left: 4px solid var(--color-success, #2e7d32);
                }
                .toast--success .toast__icon {
                    color: var(--color-success, #2e7d32);
                }
                .toast--warning {
                    border-left: 4px solid var(--color-warning, #b78103);
                }
                .toast--warning .toast__icon {
                    color: var(--color-warning, #b78103);
                }
                .toast--danger {
                    border-left: 4px solid var(--color-danger, #c62828);
                }
                .toast--danger .toast__icon {
                    color: var(--color-danger, #c62828);
                }
            `;
            document.head.appendChild(style);
        }
    }

    // -------------------------------------------------------------------------
    // Global Registrations
    // -------------------------------------------------------------------------
    const SLR_UI = {
        toast,
        confirmDialog,
        renderPagination,
        renderEmptyState,
        getIcon,
        escapeHtml
    };

    window.SLR_UI = SLR_UI;
    window.toast = toast;
    window.confirmDialog = confirmDialog;
    window.escapeHtml = window.escapeHtml || escapeHtml;
})();
