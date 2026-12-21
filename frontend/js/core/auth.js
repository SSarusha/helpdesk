/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Core Auth Client: Session Checking & Authentication State
 */

'use strict';

class AuthManager {
    constructor() {
        this.currentUser = null;
        this.logoutInProgress = false;
    }

    /**
     * Map a role name to its canonical dashboard URL.
     * @param {string} role 
     * @returns {string}
     */
    static getRoleDashboard(role) {
        switch (role) {
            case 'SUPER_ADMIN':
                return 'admin-dashboard.html?workspace=super-admin';
            case 'ADMIN':
                return 'admin-dashboard.html';
            case 'TECHNICIAN':
                return 'technician-dashboard.html';
            case 'SYSTEM_USER':
                return 'officer-dashboard.html';
            case 'SUBJECT':
                return 'subject-dashboard.html';
            default:
                return 'login.html';
        }
    }

    getUser() {
        return this.currentUser;
    }

    async getSession() {
        try {
            const data = await window.api.get('session');
            if (data.status === 'success' && data.user) {
                this.currentUser = data.user;
                if (data.csrf_token) {
                    window.api.setCsrfToken(data.csrf_token);
                }
                return data.user;
            }
            return null;
        } catch (e) {
            return null;
        }
    }

    async requireUser(allowedRole = 'SYSTEM_USER') {
        try {
            const data = await window.api.get('session');
            if (!data || data.status !== 'success' || !data.user) {
                window.location.replace('login.html');
                return null;
            }

            const allowedRoles = Array.isArray(allowedRole) ? allowedRole : [allowedRole];
            if (allowedRole && !allowedRoles.includes(data.user.role_name)) {
                // Wrong-role redirect: route user directly to their own workspace instead of login loop
                const target = AuthManager.getRoleDashboard(data.user.role_name);
                window.location.replace(target);
                return null;
            }

            this.currentUser = data.user;
            if (data.csrf_token) {
                window.api.setCsrfToken(data.csrf_token);
            }
            this.startSessionMonitor();
            return data.user;
        } catch (e) {
            window.location.replace('login.html');
            return null;
        }
    }

    /**
     * Preserved as a benign no-op for backwards compatibility.
     * Hostile back-button interception has been removed to allow natural browser history navigation.
     */
    protectBackNavigation() {
        // No-op: Browser back/forward navigation is respected alongside hash view routing.
    }

    async logout() {
        if (this.logoutInProgress) return;
        this.logoutInProgress = true;
        try {
            await window.api.post('logout');
        } catch (e) {
            // Ignore failure and redirect anyway
        } finally {
            this.currentUser = null;
            window.location.replace('login.html?logged_out=1');
        }
    }

    /**
     * Start session idle timer. Displays warning dialog 2 minutes before expiration.
     */
    startSessionMonitor(timeoutMinutes = 30) {
        if (this.sessionTimer) clearInterval(this.sessionTimer);
        const warningTimeMs = (timeoutMinutes - 2) * 60 * 1000;
        const expireTimeMs = timeoutMinutes * 60 * 1000;
        let lastActivity = Date.now();

        const recordActivity = () => {
            lastActivity = Date.now();
        };

        window.addEventListener('mousemove', recordActivity, { passive: true });
        window.addEventListener('keydown', recordActivity, { passive: true });
        window.addEventListener('click', recordActivity, { passive: true });

        const ensureWarningDialog = () => {
            let dialog = document.querySelector('#session-warning-dialog');
            if (!dialog) {
                document.body.insertAdjacentHTML('beforeend', `
                    <dialog id="session-warning-dialog" class="review-dialog" aria-labelledby="session-warning-title">
                        <div class="dialog-header">
                            <span class="dialog-badge" style="background:#db7d39;color:#fff;">Session Security</span>
                            <h2 id="session-warning-title">Session Expiring Soon</h2>
                            <p class="small-muted">You will be signed out in 2 minutes due to inactivity.</p>
                        </div>
                        <div class="dialog-body">
                            <p>To protect sensitive railway asset and ticket records, inactive sessions are automatically terminated. Would you like to stay signed in?</p>
                        </div>
                        <div class="dialog-actions">
                            <button type="button" class="secondary-button" id="session-warning-signout">Sign Out</button>
                            <button type="button" class="primary-button" id="session-warning-extend">Stay Signed In</button>
                        </div>
                    </dialog>
                `);
                dialog = document.querySelector('#session-warning-dialog');
                document.querySelector('#session-warning-signout')?.addEventListener('click', () => {
                    dialog.close();
                    this.logout();
                });
                document.querySelector('#session-warning-extend')?.addEventListener('click', async () => {
                    dialog.close();
                    try {
                        await window.api.get('session');
                        lastActivity = Date.now();
                        if (window.toast) window.toast('Session extended.', 'success');
                    } catch (_) {
                        window.location.replace('login.html');
                    }
                });
            }
            return dialog;
        };

        this.sessionTimer = setInterval(() => {
            const idleMs = Date.now() - lastActivity;
            if (idleMs >= expireTimeMs) {
                clearInterval(this.sessionTimer);
                if (window.ApiClient) window.ApiClient.saveActiveDraft();
                window.location.replace('login.html?expired=1');
            } else if (idleMs >= warningTimeMs) {
                const dialog = ensureWarningDialog();
                if (!dialog.open) dialog.showModal();
            }
        }, 30000);
    }
}

window.auth = new AuthManager();
