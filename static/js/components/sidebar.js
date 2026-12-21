/* static/js/components/sidebar.js */
const sidebar = document.getElementById('sidebar');

if (sidebar && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    let hoverTimer;

    sidebar.addEventListener('mouseenter', () => {
        hoverTimer = window.setTimeout(() => sidebar.classList.add('hover-expanded'), 500);
    });

    sidebar.addEventListener('mouseleave', () => {
        window.clearTimeout(hoverTimer);
        sidebar.classList.remove('hover-expanded');
    });
}

const userProfileBtn = document.getElementById('user-profile-btn');
const userDropdown = document.getElementById('user-dropdown');

if (userProfileBtn && userDropdown) {
    userProfileBtn.addEventListener('click', (event) => {
        event.stopPropagation();
        userDropdown.classList.toggle('show');
    });

    document.addEventListener('click', (event) => {
        if (
            userDropdown.classList.contains('show') &&
            !userProfileBtn.contains(event.target) &&
            !userDropdown.contains(event.target)
        ) {
            userDropdown.classList.remove('show');
        }
    });
}

/* =========================================
   ACORDEÓN DE REPORTES EN SIDEBAR
   ========================================= */
const reportesGroup = document.getElementById('reportes-group');
const btnToggleReportes = document.getElementById('btn-toggle-reportes');

if (reportesGroup && btnToggleReportes) {
    const closeReportesOnMobile = () => {
        if (window.innerWidth > 768) return;
        reportesGroup.classList.remove('open');
        btnToggleReportes.setAttribute('aria-expanded', 'false');
    };

    if (reportesGroup.querySelector('.sidebar-sublink.active')) {
        closeReportesOnMobile();
    }

    btnToggleReportes.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        const isOpen = reportesGroup.classList.toggle('open');
        btnToggleReportes.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    reportesGroup.querySelectorAll('.sidebar-sublink').forEach(link => {
        link.addEventListener('click', closeReportesOnMobile);
    });

    document.addEventListener('click', (event) => {
        if (
            window.innerWidth <= 768 &&
            reportesGroup.classList.contains('open') &&
            !reportesGroup.contains(event.target)
        ) {
            reportesGroup.classList.remove('open');
            btnToggleReportes.setAttribute('aria-expanded', 'false');
        }
    });
}
