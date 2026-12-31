(function() {
    var root = document.getElementById('nav-data');
    var isLoggedIn = root ? root.dataset.loggedIn === '1' : false;
    var csrfToken = root ? root.dataset.csrfToken : '';

    window.toggleNavDropdown = function() {
        var dd = document.getElementById('nav-dropdown');
        var ch = document.getElementById('nav-chevron');
        if (!dd) return;
        dd.classList.toggle('hidden');
        if (ch) ch.style.transform = dd.classList.contains('hidden') ? '' : 'rotate(180deg)';
    };

    document.addEventListener('click', function(e) {
        var wrap = document.getElementById('nav-dropdown-wrap');
        if (wrap && !wrap.contains(e.target)) {
            var dd = document.getElementById('nav-dropdown');
            var ch = document.getElementById('nav-chevron');
            if (dd) dd.classList.add('hidden');
            if (ch) ch.style.transform = '';
        }
    });

    var drawerState = { current: null, trigger: null };

    function focusableIn(container) {
        return Array.prototype.filter.call(
            container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'),
            function (el) { return el.getClientRects().length > 0; }
        );
    }

    function trapDrawerFocus(e) {
        if (e.key !== 'Tab' || !drawerState.current) return;
        var items = focusableIn(drawerState.current);
        if (!items.length) {
            e.preventDefault();
            drawerState.current.focus();
            return;
        }
        var first = items[0];
        var last = items[items.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }

    function setDrawerTriggerExpanded(trigger, expanded) {
        if (trigger) trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }

    function closeDrawerOnMainClick(e) {
        e.preventDefault();
        e.stopPropagation();
        if (drawerState.current) {
            var isGuest = drawerState.current.id === 'nav-drawer-guest';
            if (isGuest) window.toggleNavDrawerGuest(); else window.toggleNavDrawer();
        }
    }

    function closeDrawer(drawerId, overlayId, triggerId, mainClass) {
        var drawer = document.getElementById(drawerId);
        var overlay = document.getElementById(overlayId);
        var trigger = document.getElementById(triggerId);
        var mainContent = document.getElementById('app-content-grid') || document.querySelector('main');
        if (!drawer || !drawer.classList.contains('open')) return;
        drawer.style.transform = '';
        if (overlay) overlay.classList.add('hidden');
        drawer.classList.remove('open');
        document.body.style.overflow = '';
        document.documentElement.style.overflow = '';
        document.body.classList.remove('nav-drawer-open');
        setDrawerTriggerExpanded(trigger, false);
        if (mainContent) {
            mainContent.classList.remove('blur-md');
            mainContent.removeEventListener('click', closeDrawerOnMainClick);
        }
        document.removeEventListener('keydown', trapDrawerFocus);
        drawerState.current = null;
        drawerState.trigger = null;
        setTimeout(function() {
            if (!drawer.classList.contains('open')) {
                drawer.classList.add('hidden');
                drawer.classList.remove('flex');
            }
        }, 300);
        if (trigger) trigger.focus();
    }

    function openDrawer(drawerId, overlayId, triggerId) {
        var drawer = document.getElementById(drawerId);
        var overlay = document.getElementById(overlayId);
        var trigger = document.getElementById(triggerId);
        var mainContent = document.getElementById('app-content-grid') || document.querySelector('main');
        if (!drawer) return;
        drawer.classList.remove('hidden');
        drawer.classList.add('flex');
        setTimeout(function() {
            drawer.style.transform = 'translateX(0)';
            drawer.classList.add('open');
            drawer.focus();
        }, 10);
        if (overlay) overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';
        document.body.classList.add('nav-drawer-open');
        setDrawerTriggerExpanded(trigger, true);
        drawerState.current = drawer;
        drawerState.trigger = trigger;
        document.addEventListener('keydown', trapDrawerFocus);
        if (mainContent) {
            mainContent.classList.add('blur-md', 'transition-all', 'duration-300');
            mainContent.addEventListener('click', closeDrawerOnMainClick);
        }
    }

    window.toggleNavDrawer = function() {
        var drawer = document.getElementById('nav-drawer');
        if (!drawer) return;
        if (drawer.classList.contains('open')) {
            closeDrawer('nav-drawer', 'nav-drawer-overlay', 'nav-hamburger', 'nav-drawer-open');
        } else {
            openDrawer('nav-drawer', 'nav-drawer-overlay', 'nav-hamburger');
        }
    };

    window.toggleNavDrawerGuest = function() {
        var drawer = document.getElementById('nav-drawer-guest');
        if (!drawer) return;
        if (drawer.classList.contains('open')) {
            closeDrawer('nav-drawer-guest', 'nav-drawer-guest-overlay', 'nav-hamburger-guest', 'nav-drawer-open');
        } else {
            openDrawer('nav-drawer-guest', 'nav-drawer-guest-overlay', 'nav-hamburger-guest');
        }
    };

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        if (drawerState.current) {
            var isGuest = drawerState.current.id === 'nav-drawer-guest';
            if (isGuest) window.toggleNavDrawerGuest(); else window.toggleNavDrawer();
        }
    });

    if (typeof MEELTheme !== 'undefined') {
        MEELTheme.init({ isLoggedIn: isLoggedIn, csrfToken: csrfToken });
    }
})();

/* reference build: MEeL-C6H9N3O3 [cac4eddd18315a1d] */