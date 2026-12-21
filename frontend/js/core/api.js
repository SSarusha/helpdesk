/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Core API Client: Fetch Wrapper, CSRF Handling & Error Management
 */

'use strict';

class ApiClient {
    constructor() {
        this.csrfToken = '';
        this.baseUrl = this.detectBaseUrl();
    }

    /**
     * Intelligently determine API base URL depending on deployment context
     */
    detectBaseUrl() {
        // Keep API requests relative to the application when deployed in a subfolder.
        if (window.location.pathname.includes('/frontend/')) {
            return '../api/';
        }
        return '/api/';
    }

    setCsrfToken(token) {
        if (token && typeof token === 'string') {
            this.csrfToken = token;
        }
    }

    getCsrfToken() {
        return this.csrfToken;
    }

    /**
     * Generic HTTP request executor
     */
    async request(endpoint, options = {}) {
        const cleanEndpoint = endpoint.replace(/^\/?(api\/)?/, '');
        const url = this.baseUrl + cleanEndpoint;

        const headers = new Headers(options.headers || {});
        if (this.csrfToken && options.method && options.method !== 'GET') {
            headers.set('X-CSRF-Token', this.csrfToken);
        }

        const fetchOptions = {
            ...options,
            headers,
            credentials: 'same-origin',
        };

        const response = await fetch(url, fetchOptions);
        const isLoginRequest = cleanEndpoint === 'login' || cleanEndpoint === 'login.php';

        if (response.status === 401 && !isLoginRequest) {
            ApiClient.saveActiveDraft();
            window.location.replace('login.html');
            throw new Error('Your session has expired. Please sign in again.');
        }

        // Handle binary file downloads (e.g. attachments)
        const contentType = response.headers.get('content-type') || '';
        if (contentType.includes('application/pdf') || contentType.includes('image/') || contentType.includes('application/octet-stream')) {
            return response;
        }

        // ⚠️ TEMP DEBUG — Read raw text so non-JSON PHP/Apache errors are preserved
        const rawText = await response.text();
        let result = {};
        let jsonParseFailed = false;
        try {
            result = rawText ? JSON.parse(rawText) : {};
        } catch (_) {
            result = {};
            jsonParseFailed = Boolean(rawText && rawText.trim() !== '');
        }

        if (!response.ok || jsonParseFailed) {
            const fallbackMsg = rawText
                ? `HTTP ${response.status}: ${rawText.slice(0, 300)}`
                : `Request failed with status ${response.status}`;
            const error = new Error(result.message || fallbackMsg);
            error.status = response.status;
            error.data = result;
            error.rawText = rawText;
            throw error;
        }
        // ⚠️ END TEMP DEBUG

        // Automatically capture CSRF token if returned in response
        if (result.csrf_token) {
            this.setCsrfToken(result.csrf_token);
        }

        return result;
    }

    get(endpoint, params = {}) {
        const query = new URLSearchParams();
        for (const [k, v] of Object.entries(params)) {
            if (v !== null && v !== undefined && v !== '') {
                query.set(k, String(v));
            }
        }
        const qs = query.toString();
        const url = qs ? `${endpoint}?${qs}` : endpoint;
        return this.request(url, { method: 'GET' });
    }

    post(endpoint, body = {}) {
        return this.request(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
    }

    postForm(endpoint, formData) {
        let body = formData;
        if (formData && !(formData instanceof FormData) && typeof formData === 'object') {
            const fd = new FormData();
            for (const [k, v] of Object.entries(formData)) {
                if (v !== undefined && v !== null) {
                    fd.append(k, String(v));
                }
            }
            body = fd;
        }
        return this.request(endpoint, {
            method: 'POST',
            body,
        });
    }

    /**
     * Save active form fields to sessionStorage upon session expiration (HTTP 401).
     */
    static saveActiveDraft() {
        try {
            const form = document.querySelector('form:not(#login-form):not(#profile-photo-form):not(#profile-password-form)');
            if (!form) return;
            const draft = {};
            const inputs = form.querySelectorAll('input:not([type="password"]):not([type="file"]), select, textarea');
            inputs.forEach((input) => {
                if (input.name && input.value) {
                    draft[input.name] = input.value;
                }
            });
            if (Object.keys(draft).length > 0) {
                sessionStorage.setItem('slr_draft_form_data', JSON.stringify({
                    formId: form.id || '',
                    data: draft,
                    savedAt: Date.now(),
                }));
            }
        } catch (_) {}
    }

    /**
     * Restore saved draft into active form fields.
     */
    static restoreDraft() {
        try {
            const stored = sessionStorage.getItem('slr_draft_form_data');
            if (!stored) return;
            const parsed = JSON.parse(stored);
            if (!parsed || !parsed.data) return;
            if (Date.now() - parsed.savedAt > 24 * 60 * 60 * 1000) {
                sessionStorage.removeItem('slr_draft_form_data');
                return;
            }
            const form = parsed.formId ? document.querySelector('#' + parsed.formId) : document.querySelector('form:not(#login-form)');
            if (!form) return;
            let restored = 0;
            Object.entries(parsed.data).forEach(([key, val]) => {
                const el = form.querySelector(`[name="${key}"]`);
                if (el && !el.value) {
                    el.value = val;
                    restored++;
                }
            });
            sessionStorage.removeItem('slr_draft_form_data');
            if (restored > 0 && window.toast) {
                window.toast('Your unsaved form draft was restored.', 'info');
            }
        } catch (_) {}
    }
}

// Export singleton instance globally
window.api = new ApiClient();

// Auto-restore form draft if available
document.addEventListener('DOMContentLoaded', () => {
    setTimeout(() => ApiClient.restoreDraft(), 300);
});
