(function () {
    const config = window.tradAdvanceSearch || {};
    const endpoint = config.restUrl || '/wp-json/wp/v2/search';

    // REST titles contain HTML entities (&#8217; etc.): turn them into plain text.
    const decode = (html) => new DOMParser().parseFromString(String(html || ''), 'text/html').documentElement.textContent;

    const fetchSearchData = async (query) => {
        try {
            const url = new URL(endpoint, window.location.origin);
            url.searchParams.set('search', query);
            const response = await fetch(url.toString());
            const data = response.ok ? await response.json() : [];
            return Array.isArray(data) ? data : [];
        } catch (error) {
            return [];
        }
    };

    const initSearch = (widget) => {
        const searchInput = widget.querySelector('.trad-advance-search-bar-box');
        const resultContainer = widget.parentElement && widget.parentElement.querySelector('.trad-advance-search-results-container');

        if (!searchInput || !resultContainer || widget.dataset.tradReady) {
            return;
        }
        widget.dataset.tradReady = '1';

        let timer = null;
        let requestId = 0;

        const showResults = async (query) => {
            const current = ++requestId;
            const results = await fetchSearchData(query);

            // A newer search has started, or the field was cleared.
            if (current !== requestId) return;

            resultContainer.textContent = '';
            resultContainer.style.display = 'block';

            if (!results.length) {
                const empty = document.createElement('div');
                empty.className = 'trad-advance-search-no-results';
                empty.textContent = config.noResults || 'No results found';
                resultContainer.appendChild(empty);
                return;
            }

            results.forEach((item) => {
                const resultItem = document.createElement('div');
                resultItem.classList.add('trad-advance-search-result-item');
                resultItem.textContent = decode(item.title);
                resultItem.dataset.url = item.url;

                resultItem.addEventListener('click', () => {
                    try {
                        const parsedUrl = new URL(item.url, window.location.origin);
                        if (parsedUrl.origin === window.location.origin) {
                            window.location.href = parsedUrl.href;
                        }
                    } catch (e) {
                        // Ignore invalid URLs.
                    }
                });

                resultContainer.appendChild(resultItem);
            });
        };

        searchInput.addEventListener('input', () => {
            const query = searchInput.value.trim();
            clearTimeout(timer);

            if (!query) {
                requestId++;
                resultContainer.classList.add('trad-advance-search-hidden');
                resultContainer.textContent = '';
                resultContainer.style.border = 'none';
                return;
            }

            resultContainer.classList.remove('trad-advance-search-hidden');
            resultContainer.style.border = '';
            timer = setTimeout(() => showResults(query), 250);
        });
    };

    const initAll = (root) => root.querySelectorAll('.trad-advance-search-widget').forEach(initSearch);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initAll(document));
    } else {
        initAll(document);
    }

    // Editor: the widget is rendered again after every change.
    if (window.jQuery) {
        window.jQuery(window).on('elementor/frontend/init', () => {
            window.elementorFrontend.hooks.addAction('frontend/element_ready/trad-advance-search.default', ($scope) => initAll($scope[0]));
        });
    }
})();
