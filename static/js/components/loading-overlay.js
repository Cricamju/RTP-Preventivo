(() => {
    const overlay = document.getElementById('rtp-loading-overlay');
    if (!overlay) return;

    const activeLoads = new Set();

    const show = () => {
        overlay.hidden = false;
        overlay.setAttribute('aria-hidden', 'false');
    };

    const reset = () => {
        activeLoads.forEach(load => window.clearTimeout(load.timer));
        activeLoads.clear();
        overlay.hidden = true;
        overlay.setAttribute('aria-hidden', 'true');
    };

    const start = (delayMs) => {
        const load = {
            timer: window.setTimeout(show, delayMs)
        };
        activeLoads.add(load);

        return () => {
            window.clearTimeout(load.timer);
            activeLoads.delete(load);
            if (activeLoads.size === 0) reset();
        };
    };

    const databaseRoutes = new Set([
        '/odometro',
        '/ordenes-reparacion',
        '/correctivo',
        '/orden-reparacion',
        '/gsp',
        '/gestion-usuarios',
        '/reportes',
        '/reportes/servicios-preventivos',
        '/reportes/historicos-km-preventivos',
        '/reportes/historicos-dia-dia'
    ]);

    const track = (request, delayMs = 200) => {
        const finish = start(delayMs);
        return Promise.resolve(request).finally(finish);
    };

    window.RtpLoadingOverlay = { track };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;

        let destination;
        try {
            destination = new URL(link.href, window.location.href);
        } catch {
            return;
        }

        if (destination.origin !== window.location.origin
            || !['http:', 'https:'].includes(destination.protocol)
            || (destination.pathname === window.location.pathname
                && destination.search === window.location.search
                && destination.hash)) {
            return;
        }

        const finishNavigation = start(databaseRoutes.has(destination.pathname) ? 200 : 500);
        window.setTimeout(() => {
            if (event.defaultPrevented) finishNavigation();
        }, 0);
    }, true);

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) reset();
    });
})();
