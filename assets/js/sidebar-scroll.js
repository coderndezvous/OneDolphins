document.addEventListener("DOMContentLoaded", function () {

    const sidebar = document.querySelector(
        ".student-sidebar, .admin-sidebar"
    );

    if (!sidebar) return;

    const nav = sidebar.querySelector(".sidebar-nav");

    if (!nav) return;

    // Keep student and admin scroll positions separate.
    const storageKey = sidebar.classList.contains("org-sidebar") ? "organizationSidebarScroll" : sidebar.classList.contains("admin-sidebar")
        ? "adminSidebarScroll"
        : "studentSidebarScroll";

    function restorePosition() {
        try {
            nav.scrollTop = Number(
                sessionStorage.getItem(storageKey) || 0
            );
        } catch (error) {
            // Continue normally if storage is unavailable.
        }
    }

    function savePosition() {
        if (nav.scrollHeight <= nav.clientHeight) return;

        try {
            sessionStorage.setItem(
                storageKey,
                String(nav.scrollTop)
            );
        } catch (error) {
            // Continue normally if storage is unavailable.
        }
    }

    // Restore the previous sidebar position.
    restorePosition();

    // Save whenever the sidebar scrolls.
    nav.addEventListener("scroll", savePosition, {
        passive: true
    });

    // Save before navigating to another page.
    nav.querySelectorAll("a").forEach(function (link) {
        link.addEventListener("click", savePosition);
    });

    window.addEventListener("pagehide", savePosition);

    window.addEventListener("pageshow", function (event) {
        if (event.persisted) {
            restorePosition();
        }
    });

});