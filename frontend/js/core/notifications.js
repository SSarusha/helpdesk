/**
 * Sri Lanka Railways ICT Support & Maintenance Management System
 * Core Notifications Widget - Modern Floating Popover Architecture
 */

'use strict';

class NotificationWidget {
    constructor() {
        this.items = [];
        this.host = null;
        this.wrapper = null;
        this.trigger = null;
        this.popover = null;
        this.count = null;
        this.headerBadge = null;
        this.tabCountAll = null;
        this.tabCountUnread = null;
        this.tabButtons = [];
        this.list = null;
        this.loadMore = null;
        this.activeFilter = 'all'; // 'all' | 'unread'
        this.offset = 0;
        this.limit = 50;
        this.user = null;
        this.isOpen = false;
        this.onDocClick = this.onDocClick.bind(this);
        this.onKeyDown = this.onKeyDown.bind(this);
    }

    async init() {
        this.host = document.querySelector('.topbar-user');
        if (!this.host || !window.api || !window.auth) return;

        this.user = await window.auth.getSession();
        if (!this.user) return;

        this.addControls();
        await this.refresh();
        window.setInterval(() => this.refresh(), 60000);
    }

    addControls() {
        this.wrapper = document.createElement('div');
        this.wrapper.className = 'notification-widget';

        // 1. Trigger Bell Button
        this.trigger = document.createElement('button');
        this.trigger.type = 'button';
        this.trigger.className = 'notification-trigger';
        this.trigger.setAttribute('aria-haspopup', 'dialog');
        this.trigger.setAttribute('aria-expanded', 'false');
        this.trigger.setAttribute('aria-label', 'Notifications');
        this.trigger.innerHTML = `
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
            </svg>
            <span>Notifications</span>
        `;

        this.count = document.createElement('span');
        this.count.className = 'notification-count';
        this.count.setAttribute('aria-live', 'polite');
        this.count.hidden = true;
        this.trigger.append(this.count);

        // 2. Anchored Floating Popover Container
        this.popover = document.createElement('div');
        this.popover.className = 'notification-popover';
        this.popover.setAttribute('role', 'dialog');
        this.popover.setAttribute('aria-labelledby', 'notification-popover-title');
        this.popover.hidden = true;

        // Top accent line (hidden for authoritative Flat 2D architecture)
        const accent = document.createElement('div');
        accent.className = 'notification-popover-accent';
        accent.style.display = 'none';
        this.popover.append(accent);

        // Header
        const header = document.createElement('header');
        header.className = 'notification-popover-header';

        const titleGroup = document.createElement('div');
        titleGroup.className = 'notification-header-title';
        const title = document.createElement('h3');
        title.id = 'notification-popover-title';
        title.textContent = 'Notifications';
        this.headerBadge = document.createElement('span');
        this.headerBadge.className = 'notification-header-badge is-zero';
        this.headerBadge.textContent = 'All caught up';
        titleGroup.append(title, this.headerBadge);

        const actions = document.createElement('div');
        actions.className = 'notification-header-actions';

        const markAllBtn = document.createElement('button');
        markAllBtn.type = 'button';
        markAllBtn.className = 'notification-action-btn notification-mark-all';
        markAllBtn.title = 'Mark all as read';
        markAllBtn.innerHTML = `
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M18 6 7 17l-5-5M22 10l-7.5 7.5L13 16"/>
            </svg>
            <span>Mark all read</span>
        `;
        markAllBtn.addEventListener('click', () => this.markRead(null));

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'notification-close-btn';
        closeBtn.setAttribute('aria-label', 'Close notifications');
        closeBtn.innerHTML = `
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M18 6 6 18M6 6l12 12"/>
            </svg>
        `;
        closeBtn.addEventListener('click', () => {
            this.close();
            this.trigger.focus();
        });

        actions.append(markAllBtn, closeBtn);
        header.append(titleGroup, actions);
        this.popover.append(header);

        // Filter Tabs
        const filterBar = document.createElement('div');
        filterBar.className = 'notification-filter-tabs';
        filterBar.setAttribute('role', 'tablist');
        filterBar.setAttribute('aria-label', 'Filter notifications');

        const allTab = document.createElement('button');
        allTab.type = 'button';
        allTab.className = 'notification-tab is-active';
        allTab.dataset.filter = 'all';
        allTab.setAttribute('role', 'tab');
        allTab.setAttribute('aria-selected', 'true');
        allTab.innerHTML = 'All ';
        this.tabCountAll = document.createElement('span');
        this.tabCountAll.className = 'notification-tab-count';
        this.tabCountAll.textContent = '0';
        allTab.append(this.tabCountAll);

        const unreadTab = document.createElement('button');
        unreadTab.type = 'button';
        unreadTab.className = 'notification-tab';
        unreadTab.dataset.filter = 'unread';
        unreadTab.setAttribute('role', 'tab');
        unreadTab.setAttribute('aria-selected', 'false');
        unreadTab.innerHTML = 'Unread ';
        this.tabCountUnread = document.createElement('span');
        this.tabCountUnread.className = 'notification-tab-count';
        this.tabCountUnread.textContent = '0';
        unreadTab.append(this.tabCountUnread);

        this.tabButtons = [allTab, unreadTab];
        allTab.addEventListener('click', () => this.setFilter('all'));
        unreadTab.addEventListener('click', () => this.setFilter('unread'));

        filterBar.append(allTab, unreadTab);
        this.popover.append(filterBar);

        // Scrollable List
        this.list = document.createElement('div');
        this.list.className = 'notification-list';
        this.list.setAttribute('aria-live', 'polite');
        this.popover.append(this.list);

        // Footer / Load More
        const footer = document.createElement('footer');
        footer.className = 'notification-popover-footer';
        this.loadMore = document.createElement('button');
        this.loadMore.type = 'button';
        this.loadMore.className = 'notification-load-more-btn';
        this.loadMore.textContent = 'Load older notifications';
        this.loadMore.hidden = true;
        this.loadMore.addEventListener('click', () => this.loadOlder());
        footer.append(this.loadMore);
        this.popover.append(footer);

        // Assemble
        this.wrapper.append(this.trigger, this.popover);
        this.host.prepend(this.wrapper);

        // Trigger Click Listener
        this.trigger.addEventListener('click', () => this.toggle());
    }

    open() {
        if (this.isOpen) return;
        this.isOpen = true;
        this.popover.hidden = false;
        this.trigger.setAttribute('aria-expanded', 'true');
        document.addEventListener('pointerdown', this.onDocClick);
        document.addEventListener('keydown', this.onKeyDown);
        this.refresh();
    }

    close() {
        if (!this.isOpen) return;
        this.isOpen = false;
        this.popover.hidden = true;
        this.trigger.setAttribute('aria-expanded', 'false');
        document.removeEventListener('pointerdown', this.onDocClick);
        document.removeEventListener('keydown', this.onKeyDown);
    }

    toggle() {
        if (this.isOpen) {
            this.close();
        } else {
            this.open();
        }
    }

    onDocClick(event) {
        if (!this.wrapper.contains(event.target)) {
            this.close();
        }
    }

    onKeyDown(event) {
        if (event.key === 'Escape' || event.key === 'Esc') {
            this.close();
            this.trigger.focus();
        }
    }

    setFilter(filter) {
        if (this.activeFilter === filter) return;
        this.activeFilter = filter;
        for (const tab of this.tabButtons) {
            const isActive = tab.dataset.filter === filter;
            tab.classList.toggle('is-active', isActive);
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
        }
        this.render();
    }

    formatRelativeTime(dateString) {
        if (!dateString) return { relative: '', full: '' };
        const date = new Date(dateString.replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) {
            return { relative: dateString, full: dateString };
        }
        const now = new Date();
        const diffMs = now.getTime() - date.getTime();
        const diffSec = Math.max(0, Math.floor(diffMs / 1000));
        const diffMin = Math.floor(diffSec / 60);
        const diffHour = Math.floor(diffMin / 60);
        const diffDay = Math.floor(diffHour / 24);

        const full = date.toLocaleString(undefined, {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });

        let relative = '';
        if (diffSec < 45) {
            relative = 'just now';
        } else if (diffMin < 60) {
            relative = `${diffMin}m ago`;
        } else if (diffHour < 24) {
            relative = `${diffHour}h ago`;
        } else if (diffDay === 1) {
            relative = 'Yesterday';
        } else if (diffDay < 7) {
            relative = `${diffDay}d ago`;
        } else {
            relative = date.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
        }

        return { relative, full };
    }

    getTypeConfig(item) {
        const type = (item.notification_type || '').toLowerCase();
        if (type.startsWith('ticket_') || item.ticket_id) {
            return {
                category: item.ticket_id ? `Ticket #${item.ticket_id}` : 'Ticket',
                cssClass: 'type-ticket',
                iconSvg: '<svg viewBox="0 0 24 24"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2M9 5h6m-6 9 2 2 4-4"/></svg>',
            };
        }
        if (type.startsWith('network_')) {
            return {
                category: type === 'network_expired' ? 'Network Expired' : 'Network Expiring',
                cssClass: 'type-maintenance',
                iconSvg: '<svg viewBox="0 0 24 24"><path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/></svg>',
            };
        }
        if (type.startsWith('maintenance_') || item.visit_id) {
            return {
                category: item.visit_id ? `Maintenance #${item.visit_id}` : 'Maintenance',
                cssClass: 'type-maintenance',
                iconSvg: '<svg viewBox="0 0 24 24"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>',
            };
        }
        if (type.startsWith('asset_transfer') || type.startsWith('asset_')) {
            return {
                category: 'Asset Transfer',
                cssClass: 'type-asset',
                iconSvg: '<svg viewBox="0 0 24 24"><path d="M17 3 21 7l-4 4M21 7H3M7 21l-4-4 4-4M3 17h18"/></svg>',
            };
        }
        if (type === 'security_alert' || type.includes('security') || type.includes('password')) {
            return {
                category: 'Security Alert',
                cssClass: 'type-security',
                iconSvg: '<svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            };
        }
        return {
            category: 'Notification',
            cssClass: 'type-system',
            iconSvg: '<svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
        };
    }

    async refresh() {
        try {
            this.offset = 0;
            const result = await window.api.get('notifications', { limit: this.limit, offset: this.offset });
            this.items = Array.isArray(result.items) ? result.items : [];
            this.updateCounts(Number(result.unread_count) || 0);
            this.updateLoadMore(Boolean(result.has_more));
            this.render();
        } catch (error) {
            if (this.list && this.isOpen && this.items.length === 0) {
                this.renderError('Notifications could not be loaded. Please refresh to try again.');
            }
        }
    }

    async loadOlder() {
        try {
            const result = await window.api.get('notifications', {
                limit: this.limit,
                offset: this.offset + this.items.length,
            });
            const older = Array.isArray(result.items) ? result.items : [];
            this.items = this.items.concat(older);
            this.updateCounts();
            this.updateLoadMore(Boolean(result.has_more));
            this.render();
        } catch (error) {
            if (this.loadMore) {
                const originalText = this.loadMore.textContent;
                this.loadMore.textContent = error.message || 'Older notifications could not be loaded.';
                window.setTimeout(() => {
                    if (this.loadMore) this.loadMore.textContent = originalText;
                }, 3000);
            }
        }
    }

    updateLoadMore(hasMore) {
        if (this.loadMore) this.loadMore.hidden = !hasMore;
    }

    updateCounts(unreadTotal) {
        const totalCount = this.items.length;
        const unreadCount = Number.isSafeInteger(unreadTotal)
            ? unreadTotal
            : this.items.filter(it => !it.read_at).length;

        // Trigger bell badge
        if (this.count) {
            this.count.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
            this.count.hidden = unreadCount === 0;
        }

        // Header unread pill
        if (this.headerBadge) {
            this.headerBadge.textContent = unreadCount === 0 ? 'All caught up' : `${unreadCount} unread`;
            this.headerBadge.classList.toggle('is-zero', unreadCount === 0);
        }

        // Tab counts
        if (this.tabCountAll) {
            this.tabCountAll.textContent = totalCount > 99 ? '99+' : String(totalCount);
        }
        if (this.tabCountUnread) {
            this.tabCountUnread.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
        }
    }

    renderError(message) {
        this.list.replaceChildren();
        const emptyWrap = document.createElement('div');
        emptyWrap.className = 'notification-empty-state';
        const title = document.createElement('h4');
        title.className = 'notification-empty-title';
        title.textContent = 'Notice';
        const desc = document.createElement('p');
        desc.className = 'notification-empty-desc is-error';
        desc.textContent = message;
        emptyWrap.append(title, desc);
        this.list.append(emptyWrap);
    }

    render() {
        if (!this.list) return;
        this.list.replaceChildren();

        const filteredItems = this.activeFilter === 'unread'
            ? this.items.filter(item => !item.read_at)
            : this.items;

        if (!filteredItems.length) {
            const emptyWrap = document.createElement('div');
            emptyWrap.className = 'notification-empty-state';

            const iconBox = document.createElement('div');
            iconBox.className = 'notification-empty-icon';
            iconBox.innerHTML = '<svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0M9 11l2 2 4-4"/></svg>';

            const title = document.createElement('h4');
            title.className = 'notification-empty-title';
            title.textContent = this.activeFilter === 'unread' ? 'No unread notifications' : 'All caught up!';

            const desc = document.createElement('p');
            desc.className = 'notification-empty-desc';
            desc.textContent = this.activeFilter === 'unread'
                ? 'You have addressed all pending updates.'
                : 'There are no active notifications to show right now.';

            emptyWrap.append(iconBox, title, desc);
            this.list.append(emptyWrap);
            return;
        }

        for (const item of filteredItems) {
            const isUnread = !item.read_at;
            const targetUrl = this.getNotificationUrl(item);
            const typeConfig = this.getTypeConfig(item);
            const timeInfo = this.formatRelativeTime(item.created_at);

            const card = document.createElement('article');
            card.className = `notification-card${isUnread ? ' is-unread' : ''}`;
            card.dataset.id = String(item.notification_id || '');

            // Type Icon
            const iconDiv = document.createElement('div');
            iconDiv.className = `notification-type-icon ${typeConfig.cssClass}`;
            iconDiv.setAttribute('aria-hidden', 'true');
            iconDiv.innerHTML = typeConfig.iconSvg;

            // Body
            const bodyDiv = document.createElement('div');
            bodyDiv.className = 'notification-body';

            const metaDiv = document.createElement('div');
            metaDiv.className = 'notification-meta';

            const catSpan = document.createElement('span');
            catSpan.className = 'notification-category-badge';
            catSpan.textContent = typeConfig.category;

            const timeEl = document.createElement('time');
            timeEl.className = 'notification-time';
            timeEl.dateTime = item.created_at || '';
            timeEl.title = timeInfo.full;
            timeEl.textContent = timeInfo.relative;

            metaDiv.append(catSpan, timeEl);

            const textP = document.createElement('p');
            textP.className = 'notification-text';
            textP.textContent = item.message || 'System update';

            bodyDiv.append(metaDiv, textP);
            card.append(iconDiv, bodyDiv);

            // Item action: mark read button
            if (isUnread) {
                const actionsDiv = document.createElement('div');
                actionsDiv.className = 'notification-card-actions';

                const markBtn = document.createElement('button');
                markBtn.type = 'button';
                markBtn.className = 'notification-mark-read-btn';
                markBtn.title = 'Mark as read';
                markBtn.setAttribute('aria-label', 'Mark as read');
                markBtn.innerHTML = '<svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>';
                markBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    await this.markRead(Number(item.notification_id));
                });
                actionsDiv.append(markBtn);
                card.append(actionsDiv);
            }

            // Click on card navigates if targetUrl is present
            if (targetUrl) {
                card.style.cursor = 'pointer';
                card.tabIndex = 0;
                card.setAttribute('role', 'link');
                card.setAttribute('aria-label', `${typeConfig.category}: ${item.message || 'System update'}`);

                const navigateAction = async (event) => {
                    event.preventDefault();
                    if (isUnread) {
                        await this.markRead(Number(item.notification_id));
                    }
                    window.location.assign(targetUrl);
                };

                card.addEventListener('click', navigateAction);
                card.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        navigateAction(e);
                    }
                });
            }

            this.list.append(card);
        }
    }

    getNotificationUrl(item) {
        if (!item || !this.user) return null;
        if (item.ticket_id) {
            return this.getTicketUrl(item.ticket_id);
        }
        const type = (item.notification_type || '').toLowerCase();
        const role = this.user.role_name;

        if (type.startsWith('asset_transfer')) {
            const isTemporary = /temporary|loan|due back/i.test(item.message || '');
            const transferType = isTemporary ? 'temporary' : 'permanent';
            if (role === 'ADMIN' || role === 'SUPER_ADMIN') {
                const params = new URLSearchParams({ view: 'assets', transfer_type: transferType });
                if (role === 'SUPER_ADMIN') params.set('workspace', 'super-admin');
                return `admin-dashboard.html?${params}`;
            }
            if (role === 'SYSTEM_USER') {
                const params = new URLSearchParams({ view: 'department-assets', transfer_type: transferType });
                return `officer-dashboard.html?${params}#department-assets`;
            }
        }

        if (type.startsWith('network_')) {
            if (role === 'ADMIN' || role === 'SUPER_ADMIN') {
                const params = new URLSearchParams({ view: 'network' });
                if (role === 'SUPER_ADMIN') params.set('workspace', 'super-admin');
                return `admin-dashboard.html?${params}`;
            }
            if (role === 'SYSTEM_USER') {
                const params = new URLSearchParams({ view: 'branch-network' });
                return `officer-dashboard.html?${params}#branch-network`;
            }
        }

        return null;
    }

    getTicketUrl(rawTicketId) {
        const ticketId = Number(rawTicketId);
        if (!Number.isSafeInteger(ticketId) || ticketId <= 0 || !this.user) return null;

        const params = new URLSearchParams({ ticket_id: String(ticketId) });
        switch (this.user.role_name) {
            case 'SUPER_ADMIN':
                params.set('workspace', 'super-admin');
                return `admin-dashboard.html?${params}`;
            case 'ADMIN':
                return `admin-dashboard.html?${params}`;
            case 'SYSTEM_USER':
                return `officer-dashboard.html?${params}#unit-tickets`;
            case 'SUBJECT':
                return `subject-dashboard.html?${params}#track-tickets`;
            case 'TECHNICIAN':
                return `technician-dashboard.html?${params}#tickets`;
            default:
                return null;
        }
    }

    async markRead(notificationId) {
        // Optimistic UI updates
        const nowStr = new Date().toISOString().slice(0, 19).replace('T', ' ');
        if (notificationId === null) {
            for (const item of this.items) {
                item.read_at = item.read_at || nowStr;
            }
            this.updateCounts(0);
            this.render();
        } else {
            const target = this.items.find(it => Number(it.notification_id) === notificationId);
            if (target && !target.read_at) {
                target.read_at = nowStr;
            }
            const remainingUnread = this.items.filter(it => !it.read_at).length;
            this.updateCounts(remainingUnread);

            // In-place card update to preserve scroll position
            const cardEl = this.list?.querySelector(`.notification-card[data-id="${notificationId}"]`);
            if (cardEl) {
                if (this.activeFilter === 'unread') {
                    cardEl.style.transition = 'opacity 0.2s ease, transform 0.2s ease';
                    cardEl.style.opacity = '0';
                    cardEl.style.transform = 'translateX(10px)';
                    window.setTimeout(() => {
                        cardEl.remove();
                        if (!this.items.some(it => !it.read_at)) {
                            this.render();
                        }
                    }, 200);
                } else {
                    cardEl.classList.remove('is-unread');
                    const actionBox = cardEl.querySelector('.notification-card-actions');
                    if (actionBox) actionBox.remove();
                }
            }
        }

        try {
            await window.api.post(
                'notifications/read',
                notificationId === null ? {} : { notification_id: notificationId }
            );
        } catch (error) {
            console.error('Notification mark read error:', error);
            await this.refresh();
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const widget = new NotificationWidget();
    widget.init();
});
