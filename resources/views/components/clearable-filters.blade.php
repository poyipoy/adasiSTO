<style>
    .sto-clearable-wrap {
        position: relative;
        display: block;
        width: 100%;
    }

    .sto-clearable-dt-wrap {
        display: inline-block;
        width: auto;
        min-width: 180px;
    }

    .sto-clearable-dt-wrap > input[type="search"],
    .sto-clearable-dt-wrap > input[type="text"] {
        width: 100%;
    }

    .sto-clearable-wrap input[type="search"]::-webkit-search-cancel-button {
        -webkit-appearance: none;
        appearance: none;
    }

    .sto-clearable-wrap.is-clearable-active > input[type="text"],
    .sto-clearable-wrap.is-clearable-active > input[type="search"],
    .sto-clearable-wrap.is-clearable-active > button.srch-filter-trigger {
        padding-right: 30px !important;
    }

    .sto-clearable-wrap.is-clearable-active > select:not(.sto-location-select-native),
    .sto-clearable-wrap.is-clearable-active > button.sto-location-select-trigger {
        padding-right: 46px !important;
    }

    .sto-clearable-wrap.is-clearable-active > input[type="date"] {
        padding-right: 50px !important;
    }

    .sto-filter-clear-btn {
        position: absolute;
        top: 50%;
        right: 5px;
        transform: translateY(-50%);
        z-index: 4;
        display: none;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        padding: 0;
        border: 0;
        border-radius: 2px;
        background: transparent;
        color: var(--text-secondary, #5c5c5c);
        font-size: 15px;
        font-weight: 700;
        line-height: 1;
        cursor: pointer;
    }

    .sto-clearable-wrap.is-clearable-active > .sto-filter-clear-btn {
        display: inline-flex;
    }

    .sto-clearable-wrap[data-clear-kind="select"] > .sto-filter-clear-btn,
    .sto-clearable-wrap[data-clear-kind="location-select"] > .sto-filter-clear-btn {
        right: 22px;
    }

    .sto-clearable-wrap[data-clear-kind="date"] > .sto-filter-clear-btn {
        right: 28px;
    }

    .sto-filter-clear-btn:hover {
        background: var(--row-hover, #ebebeb);
        color: var(--danger, #861111);
    }

    .sto-filter-clear-btn:focus-visible {
        outline: 2px solid var(--primary, #2578a9);
        outline-offset: 1px;
        color: var(--primary, #2578a9);
    }

    @media (max-width: 768px) {
        .sto-clearable-dt-wrap {
            width: 100%;
        }

        [data-filter-panel] .form-control,
        [data-filter-panel] .sto-location-select-trigger,
        [data-filter-panel] .srch-filter-trigger {
            min-height: 40px;
        }

        .sto-filter-clear-btn {
            width: 28px;
            height: 28px;
        }
    }
</style>

<script>
    (() => {
        if (window.StoClearableFilters) return;

        const fieldStateMap = new WeakMap();
        const reloadHooks = [];

        function resolveFieldLabel(control, trigger) {
            const group = (trigger || control).closest('div');
            const labelEl = group ? group.querySelector('label') : null;
            if (labelEl && labelEl.textContent.trim()) {
                return labelEl.textContent.trim();
            }
            if (control.getAttribute('aria-label')) {
                return control.getAttribute('aria-label');
            }
            if (control.closest('.dataTables_filter')) {
                return 'pencarian tabel';
            }
            return 'filter';
        }

        function detectKind(control, trigger) {
            if (trigger && trigger.classList.contains('sto-location-select-trigger')) {
                return 'location-select';
            }
            if (trigger && trigger.classList.contains('srch-filter-trigger')) {
                return 'srch-trigger';
            }
            if (control.tagName === 'SELECT') {
                return 'select';
            }
            if (control.type === 'date') {
                return 'date';
            }
            return 'text';
        }

        function hasControlValue(state) {
            if (state.trigger && state.trigger.classList.contains('srch-filter-trigger')) {
                return state.control.value !== '' || state.trigger.classList.contains('has-value');
            }
            return String(state.control.value || '').trim() !== '';
        }

        function syncState(state) {
            const active = hasControlValue(state);
            state.wrapper.classList.toggle('is-clearable-active', active);
            state.button.hidden = !active;
        }

        function syncAll() {
            document.querySelectorAll('.sto-clearable-wrap').forEach(wrap => {
                const control = wrap.querySelector('input, select');
                const state = control ? fieldStateMap.get(control) : null;
                if (state) syncState(state);
            });
        }

        function triggerReloadForPanel(control) {
            const panel = control.closest('[data-filter-panel]');
            if (panel) {
                for (const hook of reloadHooks) {
                    if (hook.panel === panel) {
                        hook.callback(control);
                        return;
                    }
                }
                const fnName = panel.getAttribute('data-filter-reload');
                if (fnName && typeof window[fnName] === 'function') {
                    window[fnName](control);
                    return;
                }
            }

            if (typeof window.jQuery !== 'undefined' && window.jQuery.fn?.dataTable) {
                const dtWrapper = control.closest('.dataTables_wrapper');
                if (dtWrapper) {
                    const tableEl = dtWrapper.querySelector('table.dataTable');
                    if (tableEl) {
                        window.jQuery(tableEl).DataTable().search('').draw();
                        return;
                    }
                }
                const visibleTables = window.jQuery.fn.dataTable.tables({ api: true });
                if (visibleTables && visibleTables.context && visibleTables.context.length === 1) {
                    visibleTables.ajax.reload(null, true);
                    return;
                }
            }

            if (typeof window.reloadTable === 'function') {
                window.reloadTable();
            }
        }

        function clearControl(state) {
            const { control, trigger, kind } = state;

            if (kind === 'srch-trigger') {
                control.value = '';
                const defaultLabel = trigger.getAttribute('data-clear-label') || 'All';
                trigger.textContent = defaultLabel;
                trigger.classList.remove('has-value');
                control.dispatchEvent(new Event('change', { bubbles: true }));
            } else if (kind === 'location-select') {
                control.value = '';
                control.dispatchEvent(new Event('change', { bubbles: true }));
                window.StoSearchableLocationSelect?.refresh(control);
            } else {
                const isSearchInput = Boolean(control.closest('.dataTables_filter'));
                control.value = '';
                control.dispatchEvent(new Event('input', { bubbles: true }));
                control.dispatchEvent(new Event('change', { bubbles: true }));
                if (isSearchInput) {
                    syncState(state);
                    triggerReloadForPanel(control);
                    control.focus();
                    return;
                }
            }

            syncAll();
            triggerReloadForPanel(control);

            const focusTarget = (trigger && !trigger.disabled && trigger.offsetParent !== null)
                ? trigger
                : control;
            focusTarget.focus();
        }

        function attachControl(control, isDataTableSearch = false) {
            if (!control || fieldStateMap.has(control)) return;
            if (control.hasAttribute('data-no-clear') || control.classList.contains('inline-field')) return;

            let trigger = null;
            const next = control.nextElementSibling;
            if (next && (next.classList.contains('sto-location-select-trigger') || next.classList.contains('srch-filter-trigger'))) {
                trigger = next;
            } else if (control.classList.contains('sto-location-select-native')) {
                return;
            }

            const wrapper = document.createElement('div');
            const kind = detectKind(control, trigger);
            wrapper.className = 'sto-clearable-wrap' + (isDataTableSearch ? ' sto-clearable-dt-wrap' : '');
            wrapper.setAttribute('data-clear-kind', kind);

            const parent = control.parentNode;
            if (!parent) return;

            parent.insertBefore(wrapper, control);
            wrapper.appendChild(control);
            if (trigger) {
                if (!trigger.getAttribute('data-clear-label')) {
                    const emptyOption = Array.from(control.options || []).find(opt => opt.value === '');
                    trigger.setAttribute('data-clear-label', emptyOption ? emptyOption.textContent.trim() : 'All');
                }
                wrapper.appendChild(trigger);
            }

            const label = resolveFieldLabel(control, trigger);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'sto-filter-clear-btn';
            button.setAttribute('aria-label', `Hapus filter ${label}`);
            button.setAttribute('title', 'Hapus filter');
            button.innerHTML = '&times;';
            wrapper.appendChild(button);

            const state = { control, trigger, wrapper, button, kind };
            fieldStateMap.set(control, state);

            button.addEventListener('click', event => {
                event.preventDefault();
                event.stopPropagation();
                clearControl(state);
            });

            control.addEventListener('input', () => syncState(state));
            control.addEventListener('change', () => {
                setTimeout(() => syncAll(), 0);
            });

            if (trigger) {
                const observer = new MutationObserver(() => syncState(state));
                observer.observe(trigger, { attributes: true, childList: true, characterData: true, subtree: true });
            }

            syncState(state);
        }

        function init(root = document) {
            root.querySelectorAll('[data-filter-panel]').forEach(panel => {
                panel.querySelectorAll('select, input[type="text"], input[type="search"], input[type="date"]').forEach(el => {
                    attachControl(el, false);
                });
            });

            root.querySelectorAll('.dataTables_filter input[type="search"], .dataTables_filter input[type="text"]').forEach(el => {
                attachControl(el, true);
            });

            syncAll();
        }

        function register(panelSelectorOrEl, callback) {
            const panel = typeof panelSelectorOrEl === 'string'
                ? document.querySelector(panelSelectorOrEl)
                : panelSelectorOrEl;
            if (panel && typeof callback === 'function') {
                reloadHooks.push({ panel, callback });
            }
        }

        window.StoClearableFilters = { init, syncAll, register };

        const boot = () => {
            init(document);
            if (typeof window.jQuery !== 'undefined') {
                window.jQuery(document).on('init.dt draw.dt', () => init(document));
            }
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', boot);
        } else {
            boot();
        }
    })();
</script>
