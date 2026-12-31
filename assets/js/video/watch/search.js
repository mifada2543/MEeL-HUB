(function () {
    'use strict';

    function openMobileSearch() {
        var overlay = document.getElementById('mobile-search-overlay');
        var trigger = document.getElementById('navbar-search-icon-btn');
        if (!overlay) return;
        overlay.classList.add('open');
        if (trigger) trigger.setAttribute('aria-expanded', 'true');
        var input = document.getElementById('v-search-mobile');
        if (input) {
            input.focus();
            input.select();
        }
    }

    function closeMobileSearch() {
        var overlay = document.getElementById('mobile-search-overlay');
        var trigger = document.getElementById('navbar-search-icon-btn');
        if (!overlay) return;
        overlay.classList.remove('open');
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            trigger.focus();
        }
    }

    window.meelOpenMobileSearch = openMobileSearch;
    window.meelCloseMobileSearch = closeMobileSearch;

    function wireMobileSearch() {
        var trigger = document.getElementById('navbar-search-icon-btn');
        var close = document.getElementById('mobile-search-close');
        if (trigger && trigger.dataset.meelSearchBound !== '1') {
            trigger.dataset.meelSearchBound = '1';
            trigger.addEventListener('click', openMobileSearch);
        }
        if (close && close.dataset.meelSearchBound !== '1') {
            close.dataset.meelSearchBound = '1';
            close.addEventListener('click', closeMobileSearch);
        }
    }

    document.addEventListener('DOMContentLoaded', wireMobileSearch);
    if (document.readyState !== 'loading') wireMobileSearch();

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        var overlay = document.getElementById('mobile-search-overlay');
        if (overlay && overlay.classList.contains('open')) closeMobileSearch();
    });
})();

/* reference build: MEeL-C10H12N2O [2c987f42554271e0] */