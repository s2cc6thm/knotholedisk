(function (window, document) {
    'use strict';
    const KD = window.KD = window.KD || {};
    let activeInstance = null;
    const SVG_CHEVRON = '<svg class="cb-select-chevron" width="16" height="16" viewBox="0 0 24 24" ' +
        'fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" ' +
        'stroke-linejoin="round" aria-hidden="true">' +
        '<polyline points="6 9 12 15 18 9"></polyline></svg>';
    const SVG_CHECK = '<svg class="cb-select-check" width="15" height="15" viewBox="0 0 24 24" ' +
        'fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" ' +
        'stroke-linejoin="round" aria-hidden="true">' +
        '<polyline points="20 6 9 17 4 12"></polyline></svg>';
    function closeActive(restoreFocus) {
        if (!activeInstance) return;
        const inst = activeInstance;
        activeInstance = null;
        inst.isOpen = false;
        inst.wrapper.classList.remove('is-open');
        inst.trigger.setAttribute('aria-expanded', 'false');
        inst.menu.classList.remove('is-open', 'is-above');
        inst.menu.style.display = 'none';
        if (restoreFocus && document.body.contains(inst.trigger)) {
            inst.trigger.focus();
        }
    }
    function positionMenu(inst) {
        const rect = inst.trigger.getBoundingClientRect();
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight;
        const viewportWidth = window.innerWidth || document.documentElement.clientWidth;
        const gap = 6;
        const maxHeight = 260;
        inst.menu.style.display = 'block';
        inst.menu.style.visibility = 'hidden';
        inst.menu.style.minWidth = Math.max(rect.width, 140) + 'px';
        inst.menu.style.maxWidth = Math.min(viewportWidth - 16, Math.max(rect.width, 320)) + 'px';
        const menuHeight = Math.min(inst.menu.scrollHeight, maxHeight);
        const spaceBelow = viewportHeight - rect.bottom - gap - 8;
        const spaceAbove = rect.top - gap - 8;
        const openAbove = spaceBelow < Math.min(menuHeight, 160) && spaceAbove > spaceBelow;
        const availableHeight = Math.max(120, Math.min(maxHeight, openAbove ? spaceAbove : spaceBelow));
        inst.menu.style.maxHeight = availableHeight + 'px';
        const actualHeight = Math.min(inst.menu.scrollHeight, availableHeight);
        const top = openAbove ? (rect.top - actualHeight - gap) : (rect.bottom + gap);
        const menuWidth = inst.menu.offsetWidth;
        let left = rect.left;
        if (left + menuWidth > viewportWidth - 8) left = Math.max(8, rect.right - menuWidth);
        if (left < 8) left = 8;
        inst.menu.style.top = Math.round(top) + 'px';
        inst.menu.style.left = Math.round(left) + 'px';
        inst.menu.classList.toggle('is-above', openAbove);
        inst.menu.style.visibility = '';
    }
    function syncLabel(inst) {
        const selectedOption = inst.select.options[inst.select.selectedIndex];
        const text = selectedOption ? selectedOption.textContent : '';
        inst.label.textContent = text;
        inst.trigger.setAttribute('title', text.trim());
        const optionButtons = inst.menu.querySelectorAll('.cb-select-option');
        for (let i = 0; i < optionButtons.length; i++) {
            const isSelected = i === inst.select.selectedIndex;
            optionButtons[i].classList.toggle('is-selected', isSelected);
            optionButtons[i].setAttribute('aria-selected', isSelected ? 'true' : 'false');
        }
    }
    function createOptionButton(inst, idx, opt) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'cb-select-option' + (idx === inst.select.selectedIndex ? ' is-selected' : '');
        btn.setAttribute('role', 'option');
        btn.setAttribute('data-index', String(idx));
        btn.setAttribute('aria-selected', idx === inst.select.selectedIndex ? 'true' : 'false');
        btn.disabled = !!opt.disabled;
        const textSpan = document.createElement('span');
        textSpan.className = 'cb-select-option-text';
        textSpan.textContent = opt.textContent;
        btn.appendChild(textSpan);
        const checkWrap = document.createElement('span');
        checkWrap.className = 'cb-select-option-mark';
        checkWrap.innerHTML = SVG_CHECK;
        btn.appendChild(checkWrap);
        btn.addEventListener('click', function () {
            if (opt.disabled) return;
            const changed = inst.select.selectedIndex !== idx;
            inst.select.selectedIndex = idx;
            syncLabel(inst);
            closeActive(true);
            if (changed) {
                const ev = document.createEvent('Event');
                ev.initEvent('change', true, true);
                inst.select.dispatchEvent(ev);
            }
        });
        return btn;
    }
    function rebuildOptions(inst) {
        inst.menu.innerHTML = '';
        const options = inst.select.options;
        for (let i = 0; i < options.length; i++) {
            inst.menu.appendChild(createOptionButton(inst, i, options[i]));
        }
        syncLabel(inst);
    }
    function focusOption(inst, targetIndex) {
        const buttons = inst.menu.querySelectorAll('.cb-select-option:not(:disabled)');
        if (!buttons.length) return;
        const safeIndex = Math.max(0, Math.min(buttons.length - 1, targetIndex));
        buttons[safeIndex].focus();
    }
    function getFocusedOptionIndex(inst) {
        const buttons = Array.prototype.slice.call(inst.menu.querySelectorAll('.cb-select-option:not(:disabled)'));
        const idx = buttons.indexOf(document.activeElement);
        if (idx !== -1) return idx;
        for (let i = 0; i < buttons.length; i++) {
            if (buttons[i].classList.contains('is-selected')) return i;
        }
        return 0;
    }
    function openMenu(inst) {
        if (inst.select.disabled) return;
        if (activeInstance && activeInstance !== inst) closeActive(false);
        rebuildOptions(inst);
        inst.isOpen = true;
        activeInstance = inst;
        inst.wrapper.classList.add('is-open');
        inst.trigger.setAttribute('aria-expanded', 'true');
        positionMenu(inst);
        inst.menu.classList.add('is-open');
        const selectedBtn = inst.menu.querySelector('.cb-select-option.is-selected');
        if (selectedBtn && typeof selectedBtn.scrollIntoView === 'function') {
            selectedBtn.scrollIntoView({ block: 'nearest' });
        }
    }
    function bindSelectEvents(inst) {
        inst.trigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (inst.isOpen) closeActive(false);
            else openMenu(inst);
        });
        inst.trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (!inst.isOpen) openMenu(inst);
                const cur = getFocusedOptionIndex(inst);
                if (e.key === 'ArrowDown') focusOption(inst, cur + 1);
                else if (e.key === 'ArrowUp') focusOption(inst, cur - 1);
                else focusOption(inst, cur);
            } else if (e.key === 'Escape' && inst.isOpen) {
                e.preventDefault();
                closeActive(true);
            }
        });
        inst.menu.addEventListener('keydown', function (e) {
            const buttons = inst.menu.querySelectorAll('.cb-select-option:not(:disabled)');
            if (!buttons.length) return;
            const cur = getFocusedOptionIndex(inst);
            if (e.key === 'ArrowDown') { e.preventDefault(); focusOption(inst, (cur + 1) % buttons.length); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); focusOption(inst, (cur - 1 + buttons.length) % buttons.length); }
            else if (e.key === 'Home') { e.preventDefault(); focusOption(inst, 0); }
            else if (e.key === 'End') { e.preventDefault(); focusOption(inst, buttons.length - 1); }
            else if (e.key === 'Escape') { e.preventDefault(); closeActive(true); }
            else if (e.key === 'Tab') { closeActive(false); }
        });
        inst.select.addEventListener('change', function () {
            syncLabel(inst);
        });
    }
    function enhanceSelect(select) {
        if (!select || select.tagName !== 'SELECT' || select.multiple || select.size > 1) return;
        if (select.getAttribute('data-cb-native') === '1') return;
        if (select._cbSelectInstance) {
            rebuildOptions(select._cbSelectInstance);
            return;
        }
        const parent = select.parentNode;
        if (!parent) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'cb-select ' + (
            select.classList.contains('share-filter') ? 'cb-select--toolbar' :
                (select.classList.contains('ul-select') ? 'cb-select--grow' : 'cb-select--full')
        );
        parent.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        select.classList.add('cb-select-native');
        select.setAttribute('tabindex', '-1');
        select.setAttribute('aria-hidden', 'true');
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'cb-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        if (select.id) trigger.setAttribute('data-for', select.id);
        if (select.disabled) trigger.disabled = true;
        const label = document.createElement('span');
        label.className = 'cb-select-label';
        trigger.appendChild(label);
        const chevronHolder = document.createElement('span');
        chevronHolder.className = 'cb-select-icon';
        chevronHolder.innerHTML = SVG_CHEVRON;
        trigger.appendChild(chevronHolder);
        wrapper.appendChild(trigger);
        const menu = document.createElement('div');
        menu.className = 'cb-select-menu';
        menu.setAttribute('role', 'listbox');
        menu.style.display = 'none';
        document.body.appendChild(menu);
        const inst = { select: select, wrapper: wrapper, trigger: trigger, label: label, menu: menu, isOpen: false };
        select._cbSelectInstance = inst;
        rebuildOptions(inst);
        bindSelectEvents(inst);
    }
    function cleanupDetachedMenus() {
        const menus = document.querySelectorAll('.cb-select-menu');
        for (let i = 0; i < menus.length; i++) {
            if (activeInstance && activeInstance.menu === menus[i] && !document.body.contains(activeInstance.wrapper)) {
                closeActive(false);
            }
        }
        const selects = document.querySelectorAll('select.cb-select-native');
        const liveMenus = [];
        for (let j = 0; j < selects.length; j++) {
            if (selects[j]._cbSelectInstance && selects[j]._cbSelectInstance.menu) {
                liveMenus.push(selects[j]._cbSelectInstance.menu);
            }
        }
        for (let k = 0; k < menus.length; k++) {
            if (liveMenus.indexOf(menus[k]) === -1 && menus[k].parentNode) {
                menus[k].parentNode.removeChild(menus[k]);
            }
        }
    }
    function initSelects(root) {
        const scope = root && root.querySelectorAll ? root : document;
        const selects = scope.querySelectorAll('select');
        for (let i = 0; i < selects.length; i++) {
            enhanceSelect(selects[i]);
        }
        cleanupDetachedMenus();
    }
    document.addEventListener('click', function (e) {
        if (!activeInstance) return;
        if (activeInstance.wrapper.contains(e.target) || activeInstance.menu.contains(e.target)) return;
        closeActive(false);
    });
    window.addEventListener('resize', function () {
        if (activeInstance) positionMenu(activeInstance);
    });
    window.addEventListener('scroll', function (e) {
        if (!activeInstance) return;
        if (e.target && activeInstance.menu.contains(e.target)) return;
        closeActive(false);
    }, true);
    if (typeof MutationObserver !== 'undefined') {
        const observer = new MutationObserver(function (mutations) {
            let needsInit = false;
            let needsCleanup = false;
            for (let i = 0; i < mutations.length; i++) {
                const added = mutations[i].addedNodes;
                for (let a = 0; a < added.length; a++) {
                    const node = added[a];
                    if (node.nodeType === 1 && (node.tagName === 'SELECT' || (node.querySelector && node.querySelector('select')))) {
                        needsInit = true;
                    }
                }
                if (mutations[i].removedNodes && mutations[i].removedNodes.length) {
                    needsCleanup = true;
                }
            }
            if (needsInit) initSelects(document);
            else if (needsCleanup) cleanupDetachedMenus();
        });
        document.addEventListener('DOMContentLoaded', function () {
            initSelects(document);
            observer.observe(document.body, { childList: true, subtree: true });
        });
    } else {
        document.addEventListener('DOMContentLoaded', function () {
            initSelects(document);
        });
    }
    if (document.readyState !== 'loading') {
        initSelects(document);
    }
    KD.cbInitSelects = initSelects;
})(window, document);
