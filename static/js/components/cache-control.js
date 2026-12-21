/* static/js/cache-control.js */
window.addEventListener('pageshow', function(event) {
    if (event.persisted) {
        window.location.reload();
        return;
    }

    document.documentElement.style.removeProperty('visibility');
});

window.addEventListener('pagehide', function() {
    document.documentElement.style.visibility = 'hidden';
});