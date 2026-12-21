if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/service-worker.js')
            .catch(error => console.error('No fue posible activar el caché de la aplicación:', error));
    });
}
