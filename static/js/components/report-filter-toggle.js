document.addEventListener('click', event => {
    const button = event.target.closest('[data-report-filter-toggle]');
    if (!button) return;

    const filters = document.getElementById(button.getAttribute('aria-controls'));
    if (!filters) return;

    const isExpanded = button.getAttribute('aria-expanded') === 'true';
    button.setAttribute('aria-expanded', String(!isExpanded));
    button.textContent = isExpanded ? '🔎 Filtros' : '✖ Ocultar filtros';
    filters.hidden = isExpanded;
});
