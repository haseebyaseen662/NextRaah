/**
 * Client-side filtering for the public admissions browse page.
 * @param {HTMLElement} root
 */
export function initAdmissionDashboard(root) {
    const today = root.dataset.today || '1970-01-01';

    const grid = document.getElementById('university-grid');
    const emptyState = document.getElementById('empty-state');
    const emptyTitle = document.getElementById('empty-title');
    const emptyDesc = document.getElementById('empty-desc');
    const countEl = document.getElementById('result-count');
    const searchInput = document.getElementById('filter-search');
    const sortSelect = document.getElementById('filter-sort');
    const citySelect = document.getElementById('filter-city');
    const tierSelect = document.getElementById('filter-tier');
    const upcomingToggle = document.getElementById('filter-upcoming');
    const clearBtn = document.getElementById('clear-filters');
    const inlineClear = root.querySelector('[data-clear-inline]');

    if (!grid || !searchInput || !sortSelect) {
        return;
    }

    const CHIP_BASE = 'chip rounded-full border px-3 py-1.5 text-xs font-medium transition';
    const CHIP_ON = 'bg-orange-600 border-orange-600 text-white shadow-sm shadow-orange-500/30';
    const CHIP_OFF = 'bg-white border-orange-200 text-stone-600 hover:border-orange-300 hover:text-stone-800';
    const CAP = 6;

    const state = {
        q: '',
        type: 'all',
        status: 'all',
        city: 'all',
        tier: 'all',
        sort: 'smart',
        upcoming: false,
    };

    const cards = Array.from(root.querySelectorAll('.uni-card')).map((el) => {
        const rows = Array.from(el.querySelectorAll('.event-row')).map((rowEl) => ({
            el: rowEl,
            type: rowEl.dataset.type || '',
            status: rowEl.dataset.status || '',
            date: rowEl.dataset.date || '',
            search: rowEl.dataset.search || '',
        }));
        const dates = rows.map((r) => r.date).filter(Boolean).sort();

        return {
            el,
            id: el.dataset.uniId || '',
            name: el.dataset.name || '',
            total: Number(el.dataset.total || 0),
            rows,
            cities: (el.dataset.cities || '')
                .split(',')
                .map((city) => city.trim())
                .filter(Boolean),
            tier: el.dataset.tier || '',
            moreBtn: el.querySelector('[data-show-more]'),
            expanded: false,
            key: dates.find((d) => d >= today) ?? (dates.length ? dates[dates.length - 1] : null),
        };
    });

    const allChips = Array.from(root.querySelectorAll('.chip'));

    function paintChips() {
        allChips.forEach((chip) => {
            const group = chip.dataset.group;
            const value = group === 'type' ? state.type : state.status;
            const on = chip.dataset[group === 'type' ? 'typeChip' : 'statusChip'] === value;
            chip.className = on ? `${CHIP_BASE} ${CHIP_ON}` : `${CHIP_BASE} ${CHIP_OFF}`;
            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function isDefaultView() {
        return (
            state.q === '' &&
            state.type === 'all' &&
            state.status === 'all' &&
            state.city === 'all' &&
            state.tier === 'all' &&
            state.sort === 'smart' &&
            !state.upcoming
        );
    }

    function compareDates(a, b, mode) {
        if (!a && !b) return 0;
        if (!a) return 1;
        if (!b) return -1;
        if (mode === 'smart') {
            if (a >= today && b >= today) return a < b ? -1 : a > b ? 1 : 0;
            if (a >= today) return -1;
            if (b >= today) return 1;
            return a > b ? -1 : a < b ? 1 : 0;
        }
        return a < b ? -1 : a > b ? 1 : 0;
    }

    function sortRows(rows, mode) {
        if (mode === 'name' || mode === 'events') mode = 'smart';
        return rows.slice().sort((a, b) => compareDates(a.date, b.date, mode));
    }

    function rowMatches(row, card) {
        if (state.type !== 'all' && row.type !== state.type) return false;
        if (state.status !== 'all' && row.status !== state.status) return false;
        if (state.city !== 'all' && !card.cities.includes(state.city)) return false;
        if (state.tier !== 'all' && card.tier !== state.tier) return false;
        if (state.upcoming && (!row.date || row.date < today)) return false;
        if (state.q && !row.search.includes(state.q)) return false;
        return true;
    }

    function anyFilterActive() {
        return !isDefaultView();
    }

    function apply() {
        const mode = state.sort;
        let visibleUniversities = 0;
        let visibleEvents = 0;

        const ordered = cards.slice().sort((a, b) => {
            if (mode === 'name') return a.name.localeCompare(b.name);
            if (mode === 'events') return b.total - a.total || a.name.localeCompare(b.name);
            return compareDates(a.key, b.key, mode === 'oldest' ? 'oldest' : 'smart');
        });
        const fragment = document.createDocumentFragment();
        ordered.forEach((card) => fragment.appendChild(card.el));
        grid.appendChild(fragment);

        ordered.forEach((card) => {
            const sorted = sortRows(card.rows, mode);
            const rowFragment = document.createDocumentFragment();
            sorted.forEach((row) => rowFragment.appendChild(row.el));
            const list = card.el.querySelector('ul');
            if (list) list.appendChild(rowFragment);

            const matched = sorted.filter((row) => rowMatches(row, card));
            const filtersActive = anyFilterActive();
            let showCard = matched.length > 0;

            if (!filtersActive && card.total === 0) showCard = true;
            if (!showCard && card.total === 0 && state.q === '' && state.type === 'all' && state.status === 'all' && !state.upcoming) {
                const cityOk = state.city === 'all' || card.el.dataset.city === state.city;
                const tierOk = state.tier === 'all' || card.el.dataset.tier === state.tier;
                showCard = cityOk && tierOk;
            }

            card.el.hidden = !showCard;
            if (!showCard) return;

            visibleUniversities++;
            visibleEvents += matched.length;

            const expandable = matched.length > CAP;
            const shown = card.expanded || !expandable ? matched.length : CAP;

            sorted.forEach((row) => {
                row.el.hidden = true;
            });
            matched.slice(0, shown).forEach((row) => {
                row.el.hidden = false;
            });

            if (card.moreBtn) {
                const hiddenCount = matched.length - shown;
                const collapsible = card.expanded && matched.length > CAP;
                card.moreBtn.hidden = hiddenCount <= 0 && !collapsible;
                card.moreBtn.textContent = card.expanded
                    ? 'Show less'
                    : `Show ${hiddenCount} more event${hiddenCount === 1 ? '' : 's'}`;
            }
        });

        if (countEl) {
            countEl.textContent =
                visibleUniversities === 0
                    ? 'No matching events'
                    : `Showing ${visibleEvents} event${visibleEvents === 1 ? '' : 's'} across ${visibleUniversities} universit${visibleUniversities === 1 ? 'y' : 'ies'}`;
        }

        const none = visibleUniversities === 0;
        if (emptyTitle && emptyDesc && inlineClear) {
            if (none && cards.length === 0) {
                emptyTitle.textContent = 'No admission data yet';
                emptyDesc.textContent = 'The scraper has not found published dates on any official university page yet.';
                inlineClear.hidden = true;
            } else {
                emptyTitle.textContent = 'No events match your filters';
                emptyDesc.textContent = 'Try a different search term, or reset the filters to see everything.';
                inlineClear.hidden = false;
            }
        }
        if (emptyState) emptyState.classList.toggle('hidden', !none);
        grid.classList.toggle('hidden', none);
        if (clearBtn) clearBtn.hidden = isDefaultView();
    }

    searchInput.addEventListener('input', () => {
        state.q = searchInput.value.trim().toLowerCase();
        apply();
    });

    sortSelect.addEventListener('change', () => {
        state.sort = sortSelect.value;
        apply();
    });

    if (citySelect) {
        citySelect.addEventListener('change', () => {
            state.city = citySelect.value;
            apply();
        });
    }

    if (tierSelect) {
        tierSelect.addEventListener('change', () => {
            state.tier = tierSelect.value;
            apply();
        });
    }

    if (upcomingToggle) {
        upcomingToggle.addEventListener('change', () => {
            state.upcoming = upcomingToggle.checked;
            apply();
        });
    }

    root.addEventListener('click', (event) => {
        const chip = event.target.closest('.chip');
        if (chip) {
            const value = chip.dataset[chip.dataset.group === 'type' ? 'typeChip' : 'statusChip'];
            if (chip.dataset.group === 'type') state.type = value;
            else state.status = value;
            paintChips();
            apply();
            return;
        }

        const more = event.target.closest('[data-show-more]');
        if (more) {
            const card = cards.find((c) => c.id === more.dataset.showMore);
            if (card) {
                card.expanded = !card.expanded;
                apply();
            }
            return;
        }

        if (event.target.closest('#clear-filters') || event.target.closest('[data-clear-inline]')) {
            reset();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && document.activeElement !== searchInput && !event.metaKey && !event.ctrlKey) {
            const tag = (document.activeElement && document.activeElement.tagName) || '';
            if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
                event.preventDefault();
                searchInput.focus();
            }
        }
    });

    function reset() {
        state.q = '';
        state.type = 'all';
        state.status = 'all';
        state.city = 'all';
        state.tier = 'all';
        state.sort = 'smart';
        state.upcoming = false;

        searchInput.value = '';
        sortSelect.value = 'smart';
        if (citySelect) citySelect.value = 'all';
        if (tierSelect) tierSelect.value = 'all';
        if (upcomingToggle) upcomingToggle.checked = false;
        cards.forEach((card) => {
            card.expanded = false;
        });

        paintChips();
        apply();
    }

    paintChips();
    apply();
}
