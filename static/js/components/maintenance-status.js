window.RtpMaintenanceStatus = (() => {
    const normalizeText = value => String(value ?? '')
        .trim()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

    function getProfile(model, catalog = []) {
        const name = normalizeText(model);
        if (!name) return null;

        return catalog.find(profile => {
            const matchesAlias = (profile.alias || [])
                .some(alias => name.includes(normalizeText(alias)));
            if (!matchesAlias) return false;
            if ((profile.requiere || []).some(value => !name.includes(normalizeText(value)))) {
                return false;
            }
            if (profile.requiereUno?.length
                && !profile.requiereUno.some(value => name.includes(normalizeText(value)))) {
                return false;
            }
            return !(profile.excluye || []).some(value => name.includes(normalizeText(value)));
        }) || null;
    }

    function unavailableStatus() {
        return {
            disponible: false,
            color: 'gris',
            texto: 'Datos no disponibles o sin registrar',
            servicioTexto: 'Datos no disponibles o sin registrar',
            metaKm: null,
            numLetras: 0,
            prioridad: 99
        };
    }

    function getServiceAtMileage(km, profile) {
        const letters = Object.entries(profile.servicios || {})
            .filter(([, interval]) => Number.isFinite(Number(interval))
                && Number(interval) > 0
                && km > 0
                && km % Number(interval) === 0)
            .map(([letter]) => letter);

        return {
            letters,
            serviceText: letters.join(' + ')
        };
    }

    function calculate(kmAccumulated, profile, dataAvailable = true) {
        const km = Number(String(kmAccumulated ?? '').replace(/,/g, ''));
        const intervals = Object.values(profile?.servicios || {}).map(Number);
        if (!profile || !dataAvailable || kmAccumulated === null || kmAccumulated === undefined
            || kmAccumulated === '' || !Number.isFinite(km) || km < 0
            || intervals.length === 0 || intervals.some(interval => !Number.isFinite(interval) || interval <= 0)) {
            return unavailableStatus();
        }

        const baseInterval = Math.min(...intervals);
        const lastMilestone = Math.floor(km / baseInterval) * baseInterval;
        const nextMilestone = lastMilestone + baseInterval;
        const tolerance = 500;
        let milestone;
        let color;
        let state;
        let priority;

        if (lastMilestone === 0) {
            milestone = nextMilestone;
            if (milestone - km <= tolerance) {
                color = 'amarillo';
                state = 'Próximo';
                priority = 2;
            } else {
                color = 'verde';
                state = 'Seguro';
                priority = 3;
            }
        } else if (nextMilestone - km <= tolerance) {
            milestone = nextMilestone;
            color = 'amarillo';
            state = 'Próximo';
            priority = 2;
        } else {
            milestone = lastMilestone;
            if (km - milestone <= tolerance) {
                color = 'amarillo';
                state = 'Próximo';
                priority = 2;
            } else {
                color = 'rojo';
                state = 'Vencido';
                priority = 1;
            }
        }

        const service = getServiceAtMileage(milestone, profile);
        return {
            disponible: true,
            color,
            texto: `${state} (${service.serviceText})`,
            servicioTexto: service.serviceText,
            metaKm: milestone,
            numLetras: service.letters.length,
            prioridad: priority
        };
    }

    function createCell(status) {
        const cell = document.createElement('td');
        const badge = document.createElement('span');
        const color = ['verde', 'amarillo', 'rojo', 'gris'].includes(status?.color)
            ? status.color
            : 'gris';

        cell.className = 'maintenance-status-cell';
        badge.className = `semaforo-badge-cell ${color}`;
        badge.textContent = `● ${status?.texto || 'Datos no disponibles o sin registrar'}`;
        cell.appendChild(badge);
        return cell;
    }

    return { calculate, createCell, getProfile };
})();

