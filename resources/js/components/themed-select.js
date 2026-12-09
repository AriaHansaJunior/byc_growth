/**
 * BYC GROWTH — Universal Themed Select Dropdown
 * Converts standard HTML selects into smooth, glitch-free, organic BYC Growth themed dropdowns.
 * Supports searchable combobox mode via `data-searchable="true"`.
 */
export function initThemedSelects() {
    const selects = document.querySelectorAll('select.form-input, select.input-field, .roles-filter-form select, .admin-filter-bar select');

    selects.forEach(select => {
        // Skip hidden, multiple, native-forced, or already initialized selects
        if (select.dataset.themedSelectInitialized === 'true' ||
            select.dataset.native === 'true' ||
            select.getAttribute('tabindex') === '-1' ||
            select.multiple ||
            select.closest('.byc-custom-select-wrap')) {
            return;
        }

        const isSearchable = select.dataset.searchable === 'true';

        // Save original inline dimensions BEFORE hiding native select
        const originalHeight = select.style.height || (select.classList.contains('input-sm') ? '34px' : '40px');
        const originalFontSize = select.style.fontSize || '13.5px';

        // Mark as initialized
        select.dataset.themedSelectInitialized = 'true';

        // Create wrap
        const wrap = document.createElement('div');
        wrap.className = 'byc-custom-select-wrap' + (isSearchable ? ' is-searchable' : '');
        if (select.style.width) wrap.style.width = select.style.width;

        // Hide native select visually while keeping it in the DOM and form-submittable
        select.style.position = 'absolute';
        select.style.width = '1px';
        select.style.height = '1px';
        select.style.opacity = '0';
        select.style.pointerEvents = 'none';
        select.style.margin = '-1px';
        select.style.clip = 'rect(0,0,0,0)';
        select.style.overflow = 'hidden';

        // Insert wrap before select and move select inside wrap
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);

        // Build Options Menu
        const menu = document.createElement('div');
        menu.className = 'byc-custom-select-menu';
        menu.setAttribute('role', 'listbox');

        function closeOtherOpenDropdowns() {
            document.querySelectorAll('.byc-custom-select-wrap.is-open').forEach(w => {
                if (w !== wrap) {
                    if (typeof w._bycClose === 'function') {
                        w._bycClose();
                    } else {
                        w.classList.remove('is-open');
                        const btn = w.querySelector('.byc-custom-select-trigger');
                        if (btn) btn.setAttribute('aria-expanded', 'false');
                    }
                }
            });
        }

        function portalMenu(anchorEl) {
            const rect = anchorEl.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom - 12;
            const spaceAbove = rect.top - 12;
            const openUp = spaceBelow < 200 && spaceAbove > spaceBelow;

            document.body.appendChild(menu);
            menu.classList.add('is-portal-open');
            menu.style.position = 'fixed';
            menu.style.zIndex = '99999';
            menu.style.minWidth = `${rect.width}px`;
            menu.style.maxWidth = `${Math.min(Math.max(rect.width, 340), window.innerWidth - 16)}px`;
            menu.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - Math.max(rect.width, 220) - 8))}px`;

            if (openUp) {
                wrap.classList.add('opens-up');
                menu.style.top = 'auto';
                menu.style.bottom = `${window.innerHeight - rect.top + 4}px`;
                menu.style.maxHeight = `${Math.max(120, Math.min(240, spaceAbove))}px`;
            } else {
                wrap.classList.remove('opens-up');
                menu.style.bottom = 'auto';
                menu.style.top = `${rect.bottom + 4}px`;
                menu.style.maxHeight = `${Math.max(120, Math.min(240, spaceBelow))}px`;
            }
        }

        function unportalMenu() {
            menu.classList.remove('is-portal-open');
            menu.style.position = '';
            menu.style.zIndex = '';
            menu.style.minWidth = '';
            menu.style.maxWidth = '';
            menu.style.left = '';
            menu.style.top = '';
            menu.style.bottom = '';
            menu.style.maxHeight = '';
            if (menu.parentNode !== wrap) {
                wrap.appendChild(menu);
            }
        }

        function createCheckIcon() {
            const check = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            check.setAttribute('class', 'byc-custom-select-check');
            check.setAttribute('viewBox', '0 0 24 24');
            check.setAttribute('fill', 'none');
            check.setAttribute('stroke', 'currentColor');
            check.setAttribute('stroke-width', '2.6');
            check.setAttribute('stroke-linecap', 'round');
            check.setAttribute('stroke-linejoin', 'round');
            check.innerHTML = '<polyline points="20 6 9 17 4 12"></polyline>';
            return check;
        }

        function createChevronIcon() {
            const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            chevron.setAttribute('class', 'byc-custom-select-chevron');
            chevron.setAttribute('viewBox', '0 0 24 24');
            chevron.setAttribute('fill', 'none');
            chevron.setAttribute('stroke', 'currentColor');
            chevron.setAttribute('stroke-width', '2.4');
            chevron.setAttribute('stroke-linecap', 'round');
            chevron.setAttribute('stroke-linejoin', 'round');
            chevron.innerHTML = '<polyline points="6 9 12 15 18 9"></polyline>';
            return chevron;
        }

        if (isSearchable) {
            // =====================================================================
            // SEARCHABLE COMBOBOX MODE (Search + Dropdown in one unified field)
            // =====================================================================
            const control = document.createElement('div');
            control.className = 'byc-custom-select-control';
            control.style.minHeight = originalHeight;
            control.style.height = originalHeight;

            const searchIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            searchIcon.setAttribute('class', 'byc-custom-select-search-icon');
            searchIcon.setAttribute('viewBox', '0 0 24 24');
            searchIcon.setAttribute('fill', 'none');
            searchIcon.setAttribute('stroke', 'currentColor');
            searchIcon.setAttribute('stroke-width', '2.2');
            searchIcon.setAttribute('stroke-linecap', 'round');
            searchIcon.setAttribute('stroke-linejoin', 'round');
            searchIcon.innerHTML = '<circle cx="11" cy="11" r="7"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>';

            const searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'byc-custom-select-search-input';
            searchInput.autocomplete = 'off';
            searchInput.spellcheck = false;
            searchInput.setAttribute('role', 'combobox');
            searchInput.setAttribute('aria-autocomplete', 'list');
            searchInput.setAttribute('aria-expanded', 'false');
            if (originalFontSize) searchInput.style.fontSize = originalFontSize;

            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'byc-custom-select-clear';
            clearBtn.tabIndex = -1;
            clearBtn.setAttribute('aria-label', 'Clear search or selection');
            clearBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';

            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'byc-custom-select-toggle';
            toggleBtn.tabIndex = -1;
            toggleBtn.setAttribute('aria-label', 'Toggle dropdown');
            toggleBtn.appendChild(createChevronIcon());

            control.appendChild(searchIcon);
            control.appendChild(searchInput);
            control.appendChild(clearBtn);
            control.appendChild(toggleBtn);
            wrap.appendChild(control);
            wrap.appendChild(menu);

            const searchPlaceholder = select.dataset.searchPlaceholder || 'Search...';
            const emptyText = select.dataset.emptyText || 'No matching options found.';
            let activeIndex = -1;
            let visibleOptionEls = [];

            function getPlaceholderOption() {
                return Array.from(select.options).find(opt => opt.value === '') || null;
            }

            function getDefaultPlaceholderText() {
                const emptyOpt = getPlaceholderOption();
                return emptyOpt ? emptyOpt.text.trim() : searchPlaceholder;
            }

            function getSelectedOption() {
                return select.options[select.selectedIndex] || null;
            }

            function updateClearButtonVisibility() {
                const isOpen = wrap.classList.contains('is-open');
                const hasQuery = searchInput.value.trim().length > 0;
                const hasSelectedValue = select.value !== '' && Boolean(getPlaceholderOption());
                const shouldShow = (isOpen && hasQuery) || (!isOpen && hasSelectedValue);
                clearBtn.classList.toggle('is-visible', shouldShow);
            }

            function appendHighlightedText(container, text, tokens) {
                if (!tokens || tokens.length === 0) {
                    container.textContent = text;
                    return;
                }
                const escaped = tokens
                    .filter(Boolean)
                    .map(t => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
                if (escaped.length === 0) {
                    container.textContent = text;
                    return;
                }
                const regex = new RegExp(`(${escaped.join('|')})`, 'gi');
                const parts = text.split(regex);
                parts.forEach(part => {
                    if (!part) return;
                    if (tokens.some(t => part.toLowerCase() === t)) {
                        const mark = document.createElement('mark');
                        mark.className = 'byc-custom-select-match';
                        mark.textContent = part;
                        container.appendChild(mark);
                    } else {
                        container.appendChild(document.createTextNode(part));
                    }
                });
            }

            function setActiveOption(idx) {
                visibleOptionEls.forEach(el => el.classList.remove('is-active'));
                if (idx >= 0 && idx < visibleOptionEls.length) {
                    activeIndex = idx;
                    const activeEl = visibleOptionEls[activeIndex];
                    activeEl.classList.add('is-active');
                    activeEl.scrollIntoView({ block: 'nearest' });
                } else {
                    activeIndex = -1;
                }
            }

            function renderOptions(query = '') {
                menu.innerHTML = '';
                visibleOptionEls = [];
                activeIndex = -1;

                const normalizedQuery = query.trim().toLowerCase();
                const tokens = normalizedQuery ? normalizedQuery.split(/\s+/).filter(Boolean) : [];
                const currentVal = String(select.value);

                Array.from(select.options).forEach((opt) => {
                    const labelText = opt.text.trim();
                    const isEmptyOpt = opt.value === '';

                    // While user is actively typing a search query, hide the empty placeholder option
                    if (tokens.length > 0) {
                        if (isEmptyOpt) return;
                        const haystack = labelText.toLowerCase();
                        const matchesAll = tokens.every(token => haystack.includes(token));
                        if (!matchesAll) return;
                    }

                    const isSelected = String(opt.value) === currentVal;
                    const optEl = document.createElement('div');
                    optEl.className = 'byc-custom-select-option' + (isSelected ? ' is-selected' : '');
                    optEl.dataset.value = opt.value;
                    optEl.setAttribute('role', 'option');
                    optEl.setAttribute('aria-selected', String(isSelected));

                    const optText = document.createElement('span');
                    optText.className = 'byc-custom-select-option-text';
                    appendHighlightedText(optText, labelText, tokens);
                    optEl.appendChild(optText);
                    optEl.appendChild(createCheckIcon());

                    // Prevent input blur before click registers on desktop
                    optEl.addEventListener('mousedown', (e) => {
                        e.preventDefault();
                    });

                    optEl.addEventListener('click', (e) => {
                        e.stopPropagation();
                        selectOption(opt.value);
                    });

                    optEl.addEventListener('mouseenter', () => {
                        const idx = visibleOptionEls.indexOf(optEl);
                        if (idx !== -1) {
                            visibleOptionEls.forEach(el => el.classList.remove('is-active'));
                            activeIndex = idx;
                            optEl.classList.add('is-active');
                        }
                    });

                    menu.appendChild(optEl);
                    visibleOptionEls.push(optEl);
                });

                if (visibleOptionEls.length === 0) {
                    const emptyEl = document.createElement('div');
                    emptyEl.className = 'byc-custom-select-empty';
                    emptyEl.textContent = emptyText;
                    menu.appendChild(emptyEl);
                } else if (tokens.length > 0) {
                    setActiveOption(0);
                }
            }

            function syncDisplayFromSelect() {
                const selectedOpt = getSelectedOption();
                if (selectedOpt && selectedOpt.value !== '') {
                    searchInput.value = selectedOpt.text.trim();
                    searchInput.placeholder = getDefaultPlaceholderText();
                    searchInput.classList.remove('is-placeholder');
                } else {
                    searchInput.value = '';
                    searchInput.placeholder = getDefaultPlaceholderText();
                    searchInput.classList.add('is-placeholder');
                }
                updateClearButtonVisibility();
            }

            function open() {
                if (wrap.classList.contains('is-open')) return;
                closeOtherOpenDropdowns();

                const selectedOpt = getSelectedOption();
                // Show all options on open and let user type right away without having to clear the previous name
                searchInput.value = '';
                if (selectedOpt && selectedOpt.value !== '') {
                    searchInput.placeholder = `${selectedOpt.text.trim()} — ${searchPlaceholder}`;
                } else {
                    searchInput.placeholder = searchPlaceholder;
                }

                renderOptions('');
                wrap.classList.add('is-open');
                portalMenu(control);
                searchInput.setAttribute('aria-expanded', 'true');
                updateClearButtonVisibility();

                // Scroll selected item into view if present
                const selectedEl = menu.querySelector('.byc-custom-select-option.is-selected');
                if (selectedEl) {
                    selectedEl.scrollIntoView({ block: 'nearest' });
                }
            }

            function close() {
                if (!wrap.classList.contains('is-open')) return;
                wrap.classList.remove('is-open');
                unportalMenu();
                searchInput.setAttribute('aria-expanded', 'false');
                syncDisplayFromSelect();
            }

            function selectOption(val) {
                select.value = val;
                close();
                searchInput.blur();

                // Dispatch input and change events for forms / auto-filtering
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }

            wrap._bycClose = close;

            control.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!wrap.classList.contains('is-open')) {
                    open();
                }
                searchInput.focus();
            });

            toggleBtn.addEventListener('mousedown', (e) => {
                e.preventDefault();
            });

            toggleBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (wrap.classList.contains('is-open')) {
                    close();
                    searchInput.blur();
                } else {
                    open();
                    searchInput.focus();
                }
            });

            clearBtn.addEventListener('mousedown', (e) => {
                e.preventDefault();
            });

            clearBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (wrap.classList.contains('is-open') && searchInput.value.trim() !== '') {
                    searchInput.value = '';
                    renderOptions('');
                    updateClearButtonVisibility();
                    searchInput.focus();
                    return;
                }
                // Reset to empty option if available
                if (getPlaceholderOption()) {
                    select.value = '';
                    syncDisplayFromSelect();
                    if (wrap.classList.contains('is-open')) {
                        renderOptions('');
                    }
                    select.dispatchEvent(new Event('input', { bubbles: true }));
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            searchInput.addEventListener('focus', () => {
                if (!wrap.classList.contains('is-open')) {
                    open();
                }
            });

            searchInput.addEventListener('input', () => {
                if (!wrap.classList.contains('is-open')) {
                    wrap.classList.add('is-open');
                    searchInput.setAttribute('aria-expanded', 'true');
                }
                renderOptions(searchInput.value);
                updateClearButtonVisibility();
            });

            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (!wrap.classList.contains('is-open')) {
                        open();
                        if (visibleOptionEls.length > 0) setActiveOption(0);
                    } else if (visibleOptionEls.length > 0) {
                        setActiveOption((activeIndex + 1) % visibleOptionEls.length);
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!wrap.classList.contains('is-open')) {
                        open();
                        if (visibleOptionEls.length > 0) setActiveOption(visibleOptionEls.length - 1);
                    } else if (visibleOptionEls.length > 0) {
                        const prev = activeIndex <= 0 ? visibleOptionEls.length - 1 : activeIndex - 1;
                        setActiveOption(prev);
                    }
                } else if (e.key === 'Enter') {
                    if (wrap.classList.contains('is-open')) {
                        e.preventDefault();
                        const targetEl = activeIndex >= 0
                            ? visibleOptionEls[activeIndex]
                            : visibleOptionEls[0];
                        if (targetEl) {
                            selectOption(targetEl.dataset.value);
                        }
                    }
                } else if (e.key === 'Escape') {
                    if (wrap.classList.contains('is-open')) {
                        e.preventDefault();
                        e.stopPropagation();
                        close();
                        searchInput.blur();
                    }
                } else if (e.key === 'Tab') {
                    close();
                }
            });

            // Forward focus from hidden native select (e.g. clicking <label for="..."> or validation focus)
            select.addEventListener('focus', () => {
                searchInput.focus();
            });

            // Sync if select value changed externally (e.g. form reset, shortcut JS, edit modal open)
            select.addEventListener('change', () => {
                if (!wrap.classList.contains('is-open')) {
                    syncDisplayFromSelect();
                }
            });

            select.addEventListener('themed-select:sync', () => {
                if (wrap.classList.contains('is-open')) {
                    close();
                } else {
                    syncDisplayFromSelect();
                }
            });

            if (select.form) {
                select.form.addEventListener('reset', () => {
                    setTimeout(() => {
                        close();
                        syncDisplayFromSelect();
                    }, 0);
                });
            }

            syncDisplayFromSelect();
            renderOptions('');
            return;
        }

        // =====================================================================
        // STANDARD THEMED SELECT MODE
        // =====================================================================
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'byc-custom-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        // Apply original height and font size properly
        trigger.style.height = originalHeight;
        trigger.style.minHeight = originalHeight;
        if (originalFontSize) trigger.style.fontSize = originalFontSize;

        const label = document.createElement('span');
        label.className = 'byc-custom-select-label';

        trigger.appendChild(label);
        trigger.appendChild(createChevronIcon());
        wrap.appendChild(trigger);
        wrap.appendChild(menu);

        function renderOptions() {
            menu.innerHTML = '';
            Array.from(select.options).forEach((opt) => {
                const optEl = document.createElement('div');
                optEl.className = 'byc-custom-select-option' + (opt.selected ? ' is-selected' : '');
                optEl.dataset.value = opt.value;
                optEl.setAttribute('role', 'option');
                optEl.setAttribute('aria-selected', String(opt.selected));

                const optText = document.createElement('span');
                optText.textContent = opt.text;
                optEl.appendChild(optText);
                optEl.appendChild(createCheckIcon());

                optEl.addEventListener('click', (e) => {
                    e.stopPropagation();
                    selectOption(opt.value);
                });

                menu.appendChild(optEl);
            });

            const selectedOpt = select.options[select.selectedIndex];
            label.textContent = selectedOpt ? selectedOpt.text : (select.options[0] ? select.options[0].text : '');
        }

        function syncStandardFromSelect() {
            const selectedOpt = select.options[select.selectedIndex];
            if (selectedOpt) {
                label.textContent = selectedOpt.text;
                menu.querySelectorAll('.byc-custom-select-option').forEach(el => {
                    const isMatch = el.dataset.value === String(select.value);
                    el.classList.toggle('is-selected', isMatch);
                    el.setAttribute('aria-selected', String(isMatch));
                });
            }
        }

        function selectOption(val) {
            select.value = val;
            syncStandardFromSelect();
            close();

            // Dispatch input and change events for forms / auto-filtering
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function open() {
            closeOtherOpenDropdowns();
            wrap.classList.add('is-open');
            portalMenu(trigger);
            trigger.setAttribute('aria-expanded', 'true');
        }

        function close() {
            wrap.classList.remove('is-open');
            unportalMenu();
            trigger.setAttribute('aria-expanded', 'false');
        }

        function toggle() {
            if (wrap.classList.contains('is-open')) {
                close();
            } else {
                open();
            }
        }

        wrap._bycClose = close;

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            toggle();
        });

        select.addEventListener('focus', () => {
            trigger.focus();
        });

        // Sync if select value changed externally (e.g. form reset, JS)
        select.addEventListener('change', syncStandardFromSelect);
        select.addEventListener('themed-select:sync', syncStandardFromSelect);

        if (select.form) {
            select.form.addEventListener('reset', () => {
                setTimeout(syncStandardFromSelect, 0);
            });
        }

        renderOptions();
    });

    // Close on outside click & Escape
    if (!window._bycThemedSelectDocClickBound) {
        window._bycThemedSelectDocClickBound = true;
        document.addEventListener('click', (e) => {
            if (!e.target.closest('.byc-custom-select-wrap') && !e.target.closest('.byc-custom-select-menu.is-portal-open')) {
                document.querySelectorAll('.byc-custom-select-wrap.is-open').forEach(w => {
                    if (typeof w._bycClose === 'function') {
                        w._bycClose();
                    } else {
                        w.classList.remove('is-open');
                        const btn = w.querySelector('.byc-custom-select-trigger');
                        if (btn) btn.setAttribute('aria-expanded', 'false');
                    }
                });
            }
        });

        window.addEventListener('resize', () => {
            document.querySelectorAll('.byc-custom-select-wrap.is-open').forEach(w => {
                if (typeof w._bycClose === 'function') w._bycClose();
            });
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                const openWraps = document.querySelectorAll('.byc-custom-select-wrap.is-open');
                if (openWraps.length > 0) {
                    openWraps.forEach(w => {
                        if (typeof w._bycClose === 'function') {
                            w._bycClose();
                        } else {
                            w.classList.remove('is-open');
                        }
                        const btn = w.querySelector('.byc-custom-select-trigger');
                        if (btn) {
                            btn.setAttribute('aria-expanded', 'false');
                            btn.focus();
                        }
                    });
                }
            }
        });
    }
}
