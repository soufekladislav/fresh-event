/* Fresh Event browser: taxonomy/date/keyword filters in one first-party component. */
(function () {
    'use strict';
    function normalize(value) {
        var str = String(value || '').toLocaleLowerCase('cs-CZ');
        return str.normalize ? str.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : str;
    }
    function initBrowser(root) {
        if (root.dataset.feInitialized === '1') return;
        root.dataset.feInitialized = '1';
        var form = root.querySelector('.fe-browser-toolbar');
        var grid = root.querySelector('[data-fe-event-list]');
        if (!form || !grid) return;
        var query = form.querySelector('[name="fe_search"]');
        var category = form.querySelector('[name="fe_category"]');
        var day = form.querySelector('[name="fe_day"]');
        var reset = form.querySelector('.fe-browser-reset');
        var count = root.querySelector('.fe-browser-count');
        var empty = root.querySelector('.fe-browser-empty');
        var cards = Array.prototype.slice.call(grid.querySelectorAll('.fresh-event-card'));
        var serverEmpty = Array.prototype.slice.call(grid.children).filter(function (el) {
            return el.tagName === 'P';
        });
        var locale = document.documentElement.lang || 'cs-CZ';
        function formatNumber(count) {
            try { return count.toLocaleString(locale); }
            catch (e) { return String(count); }
        }
        function apply() {
            var text = normalize(query.value.trim());
            var selectedCategory = category.value;
            var selectedDay = day.value;
            var visible = 0;
            cards.forEach(function (card) {
                var haystack = normalize([
                    card.querySelector('h3') && card.querySelector('h3').textContent,
                    card.querySelector('.fe-event-location') && card.querySelector('.fe-event-location').textContent,
                    card.querySelector('.fe-community-organizer-copy strong') && card.querySelector('.fe-community-organizer-copy strong').textContent
                ].filter(Boolean).join(' '));
                var cardCats = (card.getAttribute('data-cat') || '').split(/\s+/);
                var start = card.getAttribute('data-start') || '';
                var end = card.getAttribute('data-end') || start;
                // Date inputs use ISO yyyy-mm-dd, matching PHP data attributes.
                var match = (!text || haystack.indexOf(text) !== -1)
                    && (!selectedCategory || cardCats.indexOf(selectedCategory) !== -1)
                    && (!selectedDay || (start && start <= selectedDay && selectedDay <= end));
                card.hidden = !match;
                if (match) visible++;
            });
            if (empty) empty.hidden = visible > 0;
            serverEmpty.forEach(function (node) { node.hidden = visible === 0 ? true : node.hidden; });
            if (count) count.textContent = visible === 1
                ? '1 událost'
                : formatNumber(visible) + ' událostí';
            if (reset) reset.hidden = !(query.value || category.value || day.value);
        }
        [query, category, day].forEach(function (field) {
            field.addEventListener(field === query ? 'input' : 'change', apply);
        });
        if (reset) {
            reset.addEventListener('click', function () {
                query.value = '';
                category.value = '';
                day.value = '';
                // Reset server-filtered subsets by navigating to the unfiltered archive.
                var url = new URL(window.location.href);
                ['fe_search','fe_category','fe_day'].forEach(function (key) { url.searchParams.delete(key); });
                var serverFiltered = new URLSearchParams(window.location.search);
                if (['fe_search','fe_category','fe_day'].some(function (key) { return serverFiltered.has(key); })) {
                    window.location.href = url.toString();
                    return;
                }
                apply();
                query.focus();
            });
        }
        // Real GET form submission intentionally remains in place. It retrieves matching
        // events from the WP database even when outside the 100 items loaded on this page.
        apply();
    }
    function initAll() {
        document.querySelectorAll('[data-fe-browser]').forEach(initBrowser);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
}());