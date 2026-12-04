// Each student menu is independent; parent links still open their pages.
(function () {
    "use strict";
    document.querySelectorAll(".student-sidebar [data-student-menu]").forEach(function (menu) {
        const link = menu.querySelector("[data-student-menu-link]");
        const toggle = menu.querySelector("[data-student-menu-toggle]");
        const submenu = toggle && document.getElementById(toggle.getAttribute("aria-controls"));
        if (!link || !toggle || !submenu || !menu.contains(submenu)) return;

        function setExpanded(expanded) {
            submenu.hidden = !expanded;
            toggle.setAttribute("aria-expanded", String(expanded));
            toggle.setAttribute("aria-label", (expanded ? "Collapse" : "Expand") + " " + menu.dataset.studentMenu + " menu");
        }
        toggle.addEventListener("click", function () {
            setExpanded(submenu.hidden);
        });
        link.addEventListener("click", function (event) {
            // Preserve modifier keys, normal navigation and opening in a new tab.
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey ||
                event.metaKey || event.shiftKey || event.altKey) return;
            if (window.location.pathname.toLowerCase() === new URL(link.href).pathname.toLowerCase()) {
                event.preventDefault();
                setExpanded(submenu.hidden);
            }
        });
    });
})();
