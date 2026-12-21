/**
 * Sri Lanka Railways ICT Support & Maintenance System
 * Core Formatter & Content Consistency Library
 * 
 * Provides canonical string escaping, date/time formatting, status & severity
 * badges, and unified user-facing labels across all roles and workspaces.
 */

'use strict';

(function (global) {
    /**
     * Escape special HTML characters to prevent XSS.
     * @param {*} str 
     * @returns {string}
     */
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Safely parse a date string or timestamp into a Date object.
     * Handles MySQL DATETIME ("YYYY-MM-DD HH:MM:SS") across all browsers.
     * @param {*} val 
     * @returns {Date|null}
     */
    function parseDate(val) {
        if (!val) return null;
        if (val instanceof Date) {
            return isNaN(val.getTime()) ? null : val;
        }
        const s = String(val).trim();
        if (!s || s.startsWith('0000-00-00')) return null;

        // Convert "YYYY-MM-DD HH:MM:SS" to standard ISO format
        const iso = s.includes(' ') && !s.includes('T') ? s.replace(' ', 'T') : s;
        const d = new Date(iso);
        return isNaN(d.getTime()) ? null : d;
    }

    /**
     * Format a date value to standard "YYYY-MM-DD" or locale date string.
     * @param {*} val 
     * @param {string} fallback 
     * @returns {string}
     */
    function formatDate(val, fallback = '—') {
        const d = parseDate(val);
        if (!d) return fallback;
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    /**
     * Format date to "YYYY-MM-DD" for HTML date inputs.
     * @param {Date|string} d 
     * @returns {string}
     */
    function formatDateYMD(d) {
        const parsed = parseDate(d);
        if (!parsed) return '';
        const year = parsed.getFullYear();
        const month = String(parsed.getMonth() + 1).padStart(2, '0');
        const day = String(parsed.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    /**
     * Format a date value to standard "YYYY-MM-DD HH:mm" or locale date-time.
     * @param {*} val 
     * @param {string} fallback 
     * @returns {string}
     */
    function formatDateTime(val, fallback = '—') {
        const d = parseDate(val);
        if (!d) return fallback;
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        const hours = String(d.getHours()).padStart(2, '0');
        const minutes = String(d.getMinutes()).padStart(2, '0');
        return `${year}-${month}-${day} ${hours}:${minutes}`;
    }

    // =========================================================================
    // CANONICAL STATUS & VOCABULARY MAPPINGS
    // =========================================================================

    const STATUS_MAP = {
        submitted: { label: 'Submitted', tone: 'neutral' },
        under_review: { label: 'Under Review', tone: 'info' },
        dept_rejected: { label: 'Rejected by Department', tone: 'danger' },
        admin_rejected: { label: 'Rejected by ICT', tone: 'danger' },
        assigned: { label: 'Assigned', tone: 'info' },
        accepted: { label: 'Accepted', tone: 'info' },
        in_progress: { label: 'In Progress', tone: 'info' },
        under_inspection: { label: 'Under Inspection', tone: 'warning' },
        handover_requested: { label: 'Handover Requested', tone: 'warning' },
        device_in_transit: { label: 'In Transit', tone: 'warning' },
        device_received: { label: 'Received at Workshop', tone: 'info' },
        ready_to_collect: { label: 'Ready to Collect', tone: 'success' },
        collected: { label: 'Collected', tone: 'info' },
        resolved: { label: 'Awaiting Acceptance', tone: 'warning' },
        closed: { label: 'Closed', tone: 'success' },
        reopened: { label: 'Reopened', tone: 'danger' },
        unrepairable: { label: 'Unrepairable', tone: 'danger' },
        beyond_repair: { label: 'Unrepairable', tone: 'danger' },
        cancelled: { label: 'Cancelled', tone: 'neutral' },
    };

    const SEVERITY_MAP = {
        low: { label: 'Low', tone: 'neutral' },
        medium: { label: 'Normal', tone: 'info' },
        high: { label: 'High', tone: 'warning' },
        critical: { label: 'Critical', tone: 'danger' },
    };

    const CONDITION_MAP = {
        working: { label: 'Working', tone: 'success' },
        faulty: { label: 'Faulty', tone: 'warning' },
        minor_fault: { label: 'Minor Fault', tone: 'warning' },
        major_fault: { label: 'Major Fault', tone: 'danger' },
        unrepairable: { label: 'Unrepairable', tone: 'danger' },
        beyond_repair: { label: 'Unrepairable', tone: 'danger' },
        unknown: { label: 'Unknown', tone: 'neutral' },
    };

    /**
     * Return the canonical human-readable label for a ticket status.
     * @param {string} status 
     * @returns {string}
     */
    function statusLabel(status) {
        if (!status) return 'Submitted';
        const key = String(status).toLowerCase().trim().replace(/[\s-]+/g, '_');
        if (STATUS_MAP[key]) return STATUS_MAP[key].label;
        // Fallback title-case
        return key.replace(/_/g, ' ').replace(/\b[a-z]/g, c => c.toUpperCase());
    }

    /**
     * Return the canonical semantic badge tone ('neutral'|'info'|'success'|'warning'|'danger').
     * @param {string} status 
     * @returns {string}
     */
    function statusTone(status) {
        if (!status) return 'neutral';
        const key = String(status).toLowerCase().trim().replace(/[\s-]+/g, '_');
        if (STATUS_MAP[key]) return STATUS_MAP[key].tone;
        return 'neutral';
    }

    /**
     * Return canonical HTML badge for a ticket status.
     * Includes backwards-compatible status classes.
     * @param {string} status 
     * @param {string|null} customLabel 
     * @returns {string}
     */
    function renderStatusBadge(status, customLabel = null) {
        const rawKey = String(status || 'submitted').toLowerCase().trim().replace(/[\s-]+/g, '_');
        const label = customLabel || statusLabel(rawKey);
        const tone = statusTone(rawKey);
        return `<span class="badge badge--${tone} status-badge status-${escapeHtml(rawKey)}">${escapeHtml(label)}</span>`;
    }

    /**
     * Return canonical severity label ('Normal', 'Critical', etc.)
     * @param {string} severity 
     * @returns {string}
     */
    function severityLabel(severity) {
        if (!severity) return 'Normal';
        const key = String(severity).toLowerCase().trim();
        if (SEVERITY_MAP[key]) return SEVERITY_MAP[key].label;
        return key.charAt(0).toUpperCase() + key.slice(1);
    }

    /**
     * Return canonical severity badge tone.
     * @param {string} severity 
     * @returns {string}
     */
    function severityTone(severity) {
        if (!severity) return 'info';
        const key = String(severity).toLowerCase().trim();
        if (SEVERITY_MAP[key]) return SEVERITY_MAP[key].tone;
        return 'neutral';
    }

    /**
     * Return canonical HTML badge for severity.
     * @param {string} severity 
     * @returns {string}
     */
    function renderSeverityBadge(severity) {
        const key = String(severity || 'medium').toLowerCase().trim();
        const label = severityLabel(key);
        const tone = severityTone(key);
        return `<span class="badge badge--${tone} ticket-severity-badge severity-${escapeHtml(key)}">${escapeHtml(label)}</span>`;
    }

    /**
     * Return canonical asset condition label.
     * @param {string} condition 
     * @returns {string}
     */
    function conditionLabel(condition) {
        if (!condition) return 'Working';
        const key = String(condition).toLowerCase().trim().replace(/[\s-]+/g, '_');
        if (CONDITION_MAP[key]) return CONDITION_MAP[key].label;
        return key.replace(/_/g, ' ').replace(/\b[a-z]/g, c => c.toUpperCase());
    }

    /**
     * Return canonical asset condition badge tone.
     * @param {string} condition 
     * @returns {string}
     */
    function conditionTone(condition) {
        if (!condition) return 'success';
        const key = String(condition).toLowerCase().trim().replace(/[\s-]+/g, '_');
        if (CONDITION_MAP[key]) return CONDITION_MAP[key].tone;
        return 'neutral';
    }

    /**
     * Return canonical HTML badge for asset condition.
     * @param {string} condition 
     * @returns {string}
     */
    function renderConditionBadge(condition) {
        const key = String(condition || 'working').toLowerCase().trim().replace(/[\s-]+/g, '_');
        const label = conditionLabel(key);
        const tone = conditionTone(key);
        return `<span class="badge badge--${tone} condition-badge condition-${escapeHtml(key)}">${escapeHtml(label)}</span>`;
    }

    function normalizeWarrantyMonths(periodValue, periodUnit = 'years') {
        const num = Number.parseInt(String(periodValue || '').trim(), 10);
        if (!Number.isFinite(num) || num <= 0) return null;
        return String(periodUnit).toLowerCase() === 'months' ? num : num * 12;
    }

    function computeWarrantyExpiryDate(purchasingDate, branchReceivedDate, periodValue, periodUnit = 'years') {
        const months = normalizeWarrantyMonths(periodValue, periodUnit);
        const baseStr = String(purchasingDate || '').trim() || String(branchReceivedDate || '').trim();
        if (!months || !/^\d{4}-\d{2}-\d{2}$/.test(baseStr)) return null;
        const [y, m, d] = baseStr.split('-').map(Number);
        const totalMonths = (m - 1) + months;
        const targetYear = y + Math.floor(totalMonths / 12);
        const targetMonth = (totalMonths % 12) + 1;
        const maxDay = new Date(Date.UTC(targetYear, targetMonth, 0)).getUTCDate();
        const targetDay = Math.min(d, maxDay);
        return `${String(targetYear).padStart(4, '0')}-${String(targetMonth).padStart(2, '0')}-${String(targetDay).padStart(2, '0')}`;
    }

    function splitWarrantyPeriodMonths(months) {
        const num = Number.parseInt(String(months || ''), 10);
        if (!Number.isFinite(num) || num <= 0) return { value: '', unit: 'years' };
        if (num % 12 === 0) return { value: String(num / 12), unit: 'years' };
        return { value: String(num), unit: 'months' };
    }

    function formatWarrantyPeriod(months) {
        const num = Number.parseInt(String(months || ''), 10);
        if (!Number.isFinite(num) || num <= 0) return 'N/A';
        if (num % 12 === 0) {
            const years = num / 12;
            return `${years} ${years === 1 ? 'Year' : 'Years'}`;
        }
        return `${num} ${num === 1 ? 'Month' : 'Months'}`;
    }

    // Export namespace
    const SLR_FORMAT = {
        escapeHtml,
        parseDate,
        formatDate,
        formatDateYMD,
        formatDateTime,
        statusLabel,
        statusTone,
        renderStatusBadge,
        severityLabel,
        severityTone,
        renderSeverityBadge,
        conditionLabel,
        conditionTone,
        renderConditionBadge,
        normalizeWarrantyMonths,
        computeWarrantyExpiryDate,
        splitWarrantyPeriodMonths,
        formatWarrantyPeriod,
        STATUS_MAP,
        SEVERITY_MAP,
        CONDITION_MAP,
    };

    global.SLR_FORMAT = SLR_FORMAT;

    // Global utility aliases for frictionless developer ergonomics
    global.escapeHtml = escapeHtml;
    global.formatDate = formatDate;
    global.formatDateYMD = formatDateYMD;
    global.formatDateTime = formatDateTime;
    global.statusLabel = statusLabel;
    global.statusTone = statusTone;
    global.renderStatusBadge = renderStatusBadge;
    global.severityLabel = severityLabel;
    global.severityTone = severityTone;
    global.renderSeverityBadge = renderSeverityBadge;
    global.conditionLabel = conditionLabel;
    global.conditionTone = conditionTone;
    global.renderConditionBadge = renderConditionBadge;
    global.normalizeWarrantyMonths = normalizeWarrantyMonths;
    global.computeWarrantyExpiryDate = computeWarrantyExpiryDate;
    global.splitWarrantyPeriodMonths = splitWarrantyPeriodMonths;
    global.formatWarrantyPeriod = formatWarrantyPeriod;

})(typeof window !== 'undefined' ? window : globalThis);
