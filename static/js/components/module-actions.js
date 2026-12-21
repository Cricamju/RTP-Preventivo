document.querySelectorAll('.module-sticky-header, .gsp-sticky-header, .correctivo-sticky-header').forEach(header => {
    const title = header.querySelector('.inline-title');
    if (!title) return;

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'module-actions-toggle';
    button.setAttribute('aria-expanded', 'false');
    button.textContent = 'Acciones';
    title.appendChild(button);

    button.addEventListener('click', () => {
        const isOpen = header.classList.toggle('module-actions-open');
        button.setAttribute('aria-expanded', String(isOpen));
        button.textContent = isOpen ? 'Cerrar' : 'Acciones';
    });
});
