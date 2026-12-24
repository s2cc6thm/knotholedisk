(function (window, document) {
    'use strict';

    var activeInstance = null;

    function createSvgChevron() {
        return '<svg class="cb-select-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>';
    }

    function createSvgCheck() {
        return '<svg class="cb-select-check" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
    }

    function closeActive(restoreFocus) {
        if (!activeInstance) return;
        var inst = activeInstance;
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
        var rect = inst.trigger.getBoundingClientRect();
        var viewportHeight = window.innerHeight || document.documentElement.clientHeight;
        var viewportWidth = window.innerWidth || document.documentElement.clientWidth;
        var gap = 6;
        var maxHeight = 260;

        inst.menu.style.display = 'block';
        inst.menu.style.visibility = 'hidden';
        inst.menu.style.minWidth = Math.max(rect.width, 140) + 'px';
        inst.menu.style.maxWidth = Math.min(viewportWidth - 16, Math.max(rect.width, 320)) + 'px';

        var menuHeight = Math.min(inst.menu.scrollHeight, maxHeight);
        var spaceBelow = viewportHeight - rect.bottom - gap - 8;
        var spaceAbove = rect.top - gap - 8;
        var openAbove = spaceBelow < Math.min(menuHeight, 160) && spaceAbove > spaceBelow;
        var availableHeight = Math.max(120, Math.min(maxHeight, openAbove ? spaceAbove : spaceBelow));

        inst.menu.style.maxHeight = availableHeight + 'px';

        var actualHeight = Math.min(inst.menu.scrollHeight, availableHeight);
        var top = openAbove ? (rect.top - actualHeight - gap) : (rect.bottom + gap);
        var menuWidth = inst.menu.offsetWidth;
        var left = rect.left;

        if (left + menuWidth > viewportWidth - 8) {
            left = Math.max(8, rect.right - menuWidth);
        }
        if (left < 8) {
            left = 8;
        }

        inst.menu.style.top = Math.round(top) + 'px';
        inst.menu.style.left = Math.round(left) + 'px';
        inst.menu.classList.toggle('is-above', openAbove);
        inst.menu.style.visibility = '';
    }

    function syncLabel(inst) {
        var selectedOption = inst.select.options[inst.select.selectedIndex];
        var text = selectedOption ? selectedOption.textContent : '';
        inst.label.textContent = text;
        inst.trigger.setAttribute('title', text.trim());

        var optionButtons = inst.menu.querySelectorAll('.cb-select-option');
        for (var i = 0; i < optionButtons.length; i++) {
            var isSelected = i === inst.select.selectedIndex;
            optionButtons[i].classList.toggle('is-selected', isSelected);
            optionButtons[i].setAttribute('aria-selected', isSelected ? 'true' : 'false');
        }
    }

    function rebuildOptions(inst) {
        inst.menu.innerHTML = '';
        var options = inst.select.options;
        for (var i = 0; i < options.length; i++) {
            (function (idx, opt) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'cb-select-option';
                btn.setAttribute('role', 'option');
                btn.setAttribute('data-index', String(idx));
                btn.disabled = !!opt.disabled;
                if (idx === inst.select.selectedIndex) {
                    btn.classList.add('is-selected');
                    btn.setAttribute('aria-selected', 'true');
                } else {
                    btn.setAttribute('aria-selected', 'false');
                }

                var textSpan = document.createElement('span');
                textSpan.className = 'cb-select-option-text';
                textSpan.textContent = opt.textContent;
                btn.appendChild(textSpan);

                var checkWrap = document.createElement('span');
                checkWrap.className = 'cb-select-option-mark';
                checkWrap.innerHTML = createSvgCheck();
                btn.appendChild(checkWrap);

                btn.addEventListener('click', function () {
                    if (opt.disabled) return;
                    var changed = inst.select.selectedIndex !== idx;
                    inst.select.selectedIndex = idx;
                    syncLabel(inst);
                    closeActive(true);
                    if (changed) {
                        var ev = document.createEvent('Event');
                        ev.initEvent('change', true, true);
                        inst.select.dispatchEvent(ev);
                    }
                });

                inst.menu.appendChild(btn);
            })(i, options[i]);
        }
        syncLabel(inst);
    }

    function focusOption(inst, targetIndex) {
        var buttons = inst.menu.querySelectorAll('.cb-select-option:not(:disabled)');
        if (!buttons.length) return;
        var safeIndex = Math.max(0, Math.min(buttons.length - 1, targetIndex));
        buttons[safeIndex].focus();
    }

    function getFocusedOptionIndex(inst) {
        var buttons = Array.prototype.slice.call(inst.menu.querySelectorAll('.cb-select-option:not(:disabled)'));
        var idx = buttons.indexOf(document.activeElement);
        if (idx !== -1) return idx;
        for (var i = 0; i < buttons.length; i++) {
            if (buttons[i].classList.contains('is-selected')) return i;
        }
        return 0;
    }

    function openMenu(inst) {
        if (inst.select.disabled) return;
        if (activeInstance && activeInstance !== inst) {
            closeActive(false);
        }
        rebuildOptions(inst);
        inst.isOpen = true;
        activeInstance = inst;
        inst.wrapper.classList.add('is-open');
        inst.trigger.setAttribute('aria-expanded', 'true');
        positionMenu(inst);
        inst.menu.classList.add('is-open');

        var selectedBtn = inst.menu.querySelector('.cb-select-option.is-selected');
        if (selectedBtn && typeof selectedBtn.scrollIntoView === 'function') {
            selectedBtn.scrollIntoView({ block: 'nearest' });
        }
    }

    function enhanceSelect(select) {
        if (!select || select.tagName !== 'SELECT') return;
        if (select.multiple || select.size > 1) return;
        if (select.getAttribute('data-cb-native') === '1') return;
        if (select._cbSelectInstance) {
            rebuildOptions(select._cbSelectInstance);
            return;
        }

        var wrapper = document.createElement('div');
        wrapper.className = 'cb-select';
        if (select.classList.contains('share-filter')) {
            wrapper.classList.add('cb-select--toolbar');
        } else if (select.classList.contains('ul-select')) {
            wrapper.classList.add('cb-select--grow');
        } else {
            wrapper.classList.add('cb-select--full');
        }

        var parent = select.parentNode;
        if (!parent) return;
        parent.insertBefore(wrapper, select);
        wrapper.appendChild(select);
        select.classList.add('cb-select-native');
        select.setAttribute('tabindex', '-1');
        select.setAttribute('aria-hidden', 'true');

        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'cb-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        if (select.id) {
            trigger.setAttribute('data-for', select.id);
        }
        if (select.disabled) {
            trigger.disabled = true;
        }

        var label = document.createElement('span');
        label.className = 'cb-select-label';
        trigger.appendChild(label);

        var chevronHolder = document.createElement('span');
        chevronHolder.className = 'cb-select-icon';
        chevronHolder.innerHTML = createSvgChevron();
        trigger.appendChild(chevronHolder);

        wrapper.appendChild(trigger);

        var menu = document.createElement('div');
        menu.className = 'cb-select-menu';
        menu.setAttribute('role', 'listbox');
        menu.style.display = 'none';
        document.body.appendChild(menu);

        var inst = {
            select: select,
            wrapper: wrapper,
            trigger: trigger,
            label: label,
            menu: menu,
            isOpen: false
        };

        select._cbSelectInstance = inst;
        rebuildOptions(inst);

        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (inst.isOpen) {
                closeActive(false);
            } else {
                openMenu(inst);
            }
        });

        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (!inst.isOpen) {
                    openMenu(inst);
                }
                var cur = getFocusedOptionIndex(inst);
                if (e.key === 'ArrowDown') {
                    focusOption(inst, cur + 1);
                } else if (e.key === 'ArrowUp') {
                    focusOption(inst, cur - 1);
                } else {
                    focusOption(inst, cur);
                }
            } else if (e.key === 'Escape' && inst.isOpen) {
                e.preventDefault();
                closeActive(true);
            }
        });

        menu.addEventListener('keydown', function (e) {
            var buttons = inst.menu.querySelectorAll('.cb-select-option:not(:disabled)');
            if (!buttons.length) return;
            var cur = getFocusedOptionIndex(inst);
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                focusOption(inst, (cur + 1) % buttons.length);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                focusOption(inst, (cur - 1 + buttons.length) % buttons.length);
            } else if (e.key === 'Home') {
                e.preventDefault();
                focusOption(inst, 0);
            } else if (e.key === 'End') {
                e.preventDefault();
                focusOption(inst, buttons.length - 1);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeActive(true);
            } else if (e.key === 'Tab') {
                closeActive(false);
            }
        });

        select.addEventListener('change', function () {
            syncLabel(inst);
        });
    }

    function cleanupDetachedMenus() {
        var menus = document.querySelectorAll('.cb-select-menu');
        for (var i = 0; i < menus.length; i++) {
            var m = menus[i];
            if (activeInstance && activeInstance.menu === m && !document.body.contains(activeInstance.wrapper)) {
                closeActive(false);
            }
        }
        var selects = document.querySelectorAll('select.cb-select-native');
        var liveMenus = [];
        for (var j = 0; j < selects.length; j++) {
            if (selects[j]._cbSelectInstance && selects[j]._cbSelectInstance.menu) {
                liveMenus.push(selects[j]._cbSelectInstance.menu);
            }
        }
        for (var k = 0; k < menus.length; k++) {
            if (liveMenus.indexOf(menus[k]) === -1 && menus[k].parentNode) {
                menus[k].parentNode.removeChild(menus[k]);
            }
        }
    }

    function initSelects(root) {
        var scope = root && root.querySelectorAll ? root : document;
        var selects = scope.querySelectorAll('select');
        for (var i = 0; i < selects.length; i++) {
            enhanceSelect(selects[i]);
        }
        cleanupDetachedMenus();
    }

    document.addEventListener('click', function (e) {
        if (!activeInstance) return;
        if (activeInstance.wrapper.contains(e.target) || activeInstance.menu.contains(e.target)) {
            return;
        }
        closeActive(false);
    });

    window.addEventListener('resize', function () {
        if (activeInstance) {
            positionMenu(activeInstance);
        }
    });

    window.addEventListener('scroll', function (e) {
        if (!activeInstance) return;
        if (e.target && activeInstance.menu.contains(e.target)) return;
        closeActive(false);
    }, true);

    if (typeof MutationObserver !== 'undefined') {
        var observer = new MutationObserver(function (mutations) {
            var needsInit = false;
            var needsCleanup = false;
            for (var i = 0; i < mutations.length; i++) {
                var added = mutations[i].addedNodes;
                for (var a = 0; a < added.length; a++) {
                    var node = added[a];
                    if (node.nodeType === 1) {
                        if (node.tagName === 'SELECT' || (node.querySelector && node.querySelector('select'))) {
                            needsInit = true;
                        }
                    }
                }
                if (mutations[i].removedNodes && mutations[i].removedNodes.length) {
                    needsCleanup = true;
                }
            }
            if (needsInit) {
                initSelects(document);
            } else if (needsCleanup) {
                cleanupDetachedMenus();
            }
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

    window.cbInitSelects = initSelects;
})(window, document);
