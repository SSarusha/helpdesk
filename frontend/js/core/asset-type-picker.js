(function () {
    'use strict';

    const COMMON_DEVICES = [
        {
            key: 'desktop',
            label: 'Desktop PC',
            patterns: ['desktop', 'workstation', 'pc', 'system unit', 'cpu'],
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 6h4"/><path d="M10 10h4"/><circle cx="12" cy="17" r="1"/></svg>'
        },
        {
            key: 'monitor',
            label: 'Monitor',
            patterns: ['monitor', 'display', 'screen'],
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/></svg>'
        },
        {
            key: 'keyboard',
            label: 'Keyboard',
            patterns: ['keyboard'],
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M6 14h12"/></svg>'
        },
        {
            key: 'mouse',
            label: 'Mouse',
            patterns: ['mouse'],
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="3" width="10" height="18" rx="5"/><path d="M12 7v4"/></svg>'
        },
        {
            key: 'ups',
            label: 'UPS',
            patterns: ['ups', 'uninterruptible'],
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M13 7l-3 5h4l-3 5"/></svg>'
        },
        {
            key: 'laptop',
            label: 'Laptop',
            patterns: ['laptop', 'notebook'],
            icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="16" height="11" rx="2"/><path d="M2 19h20"/></svg>'
        }
    ];

    const OTHER_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>';

    function findMatchingOptionValue(selectEl, patterns) {
        const options = Array.from(selectEl.options || []);
        for (const pattern of patterns) {
            const match = options.find((opt) => {
                if (!opt.value) return false;
                const text = (opt.textContent || '').toLowerCase();
                const val = (opt.value || '').toLowerCase();
                return text.includes(pattern) || val.includes(pattern);
            });
            if (match) return match.value;
        }
        return '';
    }

    function initAssetTypePicker(selectEl) {
        if (!selectEl || selectEl.dataset.pickerInitialized === 'true') return;
        selectEl.dataset.pickerInitialized = 'true';

        const pickerRoot = document.createElement('div');
        pickerRoot.className = 'asset-type-picker';

        const cardsGrid = document.createElement('div');
        cardsGrid.className = 'asset-type-cards';
        cardsGrid.setAttribute('role', 'group');
        cardsGrid.setAttribute('aria-label', 'Common device types');

        const otherWrap = document.createElement('div');
        otherWrap.className = 'asset-type-other-wrap';
        otherWrap.hidden = true;

        selectEl.parentNode.insertBefore(pickerRoot, selectEl);
        pickerRoot.appendChild(cardsGrid);
        pickerRoot.appendChild(otherWrap);
        otherWrap.appendChild(selectEl);

        const cardButtons = new Map();
        let otherBtn = null;
        let isOtherMode = false;

        function setOtherOptionsFilter(hideCommon) {
            const commonValues = new Set();
            if (hideCommon) {
                COMMON_DEVICES.forEach((device) => {
                    const val = findMatchingOptionValue(selectEl, device.patterns);
                    if (val) commonValues.add(val);
                });
            }

            Array.from(selectEl.options || []).forEach((opt) => {
                const shouldHide = hideCommon && opt.value && commonValues.has(opt.value);
                opt.hidden = shouldHide;
                opt.disabled = shouldHide;
            });

            if (hideCommon && selectEl.value && commonValues.has(selectEl.value)) {
                selectEl.value = '';
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        function setActiveCard(activeKey) {
            cardButtons.forEach((btn, key) => {
                const active = key === activeKey;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            if (otherBtn) {
                const otherActive = activeKey === 'other';
                otherBtn.classList.toggle('is-active', otherActive);
                otherBtn.setAttribute('aria-pressed', otherActive ? 'true' : 'false');
            }
        }

        function syncFromSelect() {
            const currentVal = selectEl.value;
            if (!currentVal) {
                if (!isOtherMode) {
                    setActiveCard(null);
                    otherWrap.hidden = true;
                }
                return;
            }

            let matchedKey = null;
            for (const device of COMMON_DEVICES) {
                const mappedVal = findMatchingOptionValue(selectEl, device.patterns);
                if (mappedVal && mappedVal === currentVal) {
                    matchedKey = device.key;
                    break;
                }
            }

            if (matchedKey && !isOtherMode) {
                setOtherOptionsFilter(false);
                setActiveCard(matchedKey);
                otherWrap.hidden = true;
            } else {
                isOtherMode = true;
                setOtherOptionsFilter(true);
                setActiveCard('other');
                otherWrap.hidden = false;
            }
        }

        function buildCards() {
            cardsGrid.innerHTML = '';
            cardButtons.clear();

            COMMON_DEVICES.forEach((device) => {
                const mappedVal = findMatchingOptionValue(selectEl, device.patterns);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'asset-type-card';
                btn.dataset.deviceKey = device.key;
                btn.setAttribute('aria-pressed', 'false');
                btn.innerHTML = `${device.icon}<span class="asset-type-card-label">${device.label}</span>`;

                if (!mappedVal) {
                    btn.hidden = true;
                }

                btn.addEventListener('click', () => {
                    const val = findMatchingOptionValue(selectEl, device.patterns);
                    if (!val) return;
                    isOtherMode = false;
                    setOtherOptionsFilter(false);
                    selectEl.value = val;
                    otherWrap.hidden = true;
                    setActiveCard(device.key);
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                });

                cardsGrid.appendChild(btn);
                cardButtons.set(device.key, btn);
            });

            otherBtn = document.createElement('button');
            otherBtn.type = 'button';
            otherBtn.className = 'asset-type-card asset-type-card-other';
            otherBtn.dataset.deviceKey = 'other';
            otherBtn.setAttribute('aria-pressed', 'false');
            otherBtn.innerHTML = `${OTHER_ICON}<span class="asset-type-card-label">Other</span>`;
            otherBtn.addEventListener('click', () => {
                isOtherMode = true;
                setOtherOptionsFilter(true);
                otherWrap.hidden = false;
                setActiveCard('other');
                selectEl.focus();
            });
            cardsGrid.appendChild(otherBtn);

            syncFromSelect();
        }

        buildCards();

        selectEl.addEventListener('change', () => {
            if (isOtherMode && selectEl.value) {
                setActiveCard('other');
                otherWrap.hidden = false;
                return;
            }
            syncFromSelect();
        });

        const form = selectEl.closest('form');
        if (form) {
            form.addEventListener('reset', () => {
                isOtherMode = false;
                setTimeout(syncFromSelect, 0);
            });
        }

        const observer = new MutationObserver(() => {
            buildCards();
        });
        observer.observe(selectEl, { childList: true });
    }

    function initAll() {
        document.querySelectorAll('select[data-asset-type-picker="true"]').forEach(initAssetTypePicker);
    }

    window.initAssetTypePicker = initAssetTypePicker;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
