document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    function closeSidebar() {
        sidebar?.classList.remove('is-open');
        backdrop?.classList.remove('is-visible');
    }

    toggle?.addEventListener('click', function () {
        sidebar?.classList.toggle('is-open');
        backdrop?.classList.toggle('is-visible');
    });

    backdrop?.addEventListener('click', closeSidebar);

    document.querySelectorAll('.admin-sidebar .nav-link').forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.innerWidth < 992) {
                closeSidebar();
            }
        });
    });

    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener('click', function (event) {
            const message = element.getAttribute('data-confirm') || 'Are you sure?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    window.setTimeout(function () {
        document.querySelectorAll('[data-auto-dismiss]').forEach(function (element) {
            element.classList.add('fade');
            element.classList.remove('show');
            window.setTimeout(function () {
                element.remove();
            }, 300);
        });
    }, 5000);
});
