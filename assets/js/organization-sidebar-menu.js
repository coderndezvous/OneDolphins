(function () {
    "use strict";
    const menu = document.querySelector('.org-sidebar [data-org-events-menu]');
    if (!menu) return;
    const toggle = menu.querySelector('[data-org-events-toggle]');
    const link = menu.querySelector('[data-org-events-link]');
    const submenu = menu.querySelector('#org-events-submenu');
    if (!toggle || !link || !submenu) return;
    function setExpanded(open) {
        submenu.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', (open ? 'Collapse' : 'Expand') + ' Manage Events menu');
    }
    toggle.addEventListener('click', function () { setExpanded(submenu.hidden); });
    link.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        // Tab URLs share a pathname; only intercept when Events is the active tab.
        if (link.getAttribute('aria-current') === 'page') {
            event.preventDefault();
            setExpanded(submenu.hidden);
        }
    });
})();
