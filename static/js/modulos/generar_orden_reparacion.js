/* static/js/modulos/generar_orden_reparacion.js */
document.addEventListener('DOMContentLoaded', function() {
    const formOrden = document.getElementById('form-guardar-orden');

    if (!formOrden) return;

    const maintenanceSections = Array.from(formOrden.querySelectorAll('.maintenance-letter'));
    const adminDialog = formOrden.querySelector('[data-maintenance-admin-dialog]');
    const adminPassword = formOrden.querySelector('#maintenance-admin-password');
    const adminError = formOrden.querySelector('[data-maintenance-admin-error]');
    const adminSubmit = formOrden.querySelector('[data-maintenance-admin-submit]');
    const maintenanceSelection = formOrden.querySelector('.maintenance-selection');
    const repairOrderCard = formOrden.closest('.management-card');
    const pageFooter = document.querySelector('footer.glass-panel');
    const csrfToken = formOrden.querySelector('input[name="csrf_token"]')?.value ?? '';
    const formToken = formOrden.querySelector('input[name="form_token"]')?.value ?? '';
    const dateDisplayInput = formOrden.querySelector('#fecha-alta-display');
    const dateValueInput = formOrden.querySelector('#fecha-alta');
    const datePickerInput = formOrden.querySelector('#fecha-alta-picker');
    let sectionToAuthorize = null;
    let orderSubmissionInProgress = false;
    let footerVisible = false;

    const getIsoDateFromDisplay = (displayValue) => {
        const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(displayValue.trim());
        if (!match) return null;

        const [, dayText, monthText, yearText] = match;
        const day = Number(dayText);
        const month = Number(monthText);
        const year = Number(yearText);
        if (year < 1000) return null;

        const date = new Date(year, month - 1, day);
        if (
            date.getFullYear() !== year ||
            date.getMonth() !== month - 1 ||
            date.getDate() !== day
        ) {
            return null;
        }

        return `${yearText}-${monthText}-${dayText}`;
    };

    const syncOrderDate = () => {
        if (!dateDisplayInput || !dateValueInput) return;

        const isoDate = getIsoDateFromDisplay(dateDisplayInput.value);
        if (!isoDate) {
            dateValueInput.value = '';
            dateDisplayInput.setCustomValidity('Ingresa una fecha válida en formato DD/MM/AAAA.');
            return;
        }
        if (datePickerInput?.min && isoDate < datePickerInput.min) {
            dateValueInput.value = '';
            dateDisplayInput.setCustomValidity('La fecha debe ser hoy o una fecha posterior.');
            return;
        }

        dateValueInput.value = isoDate;
        dateDisplayInput.setCustomValidity('');
        if (datePickerInput && datePickerInput.value !== isoDate) {
            datePickerInput.value = isoDate;
        }
    };

    dateDisplayInput?.addEventListener('input', syncOrderDate);
    datePickerInput?.addEventListener('change', () => {
        if (!dateDisplayInput || !datePickerInput.value) return;
        const [year, month, day] = datePickerInput.value.split('-');
        dateDisplayInput.value = `${day}/${month}/${year}`;
        syncOrderDate();
    });
    syncOrderDate();

    formOrden.querySelectorAll('[data-clear-pending-unit]').forEach((link) => {
        link.addEventListener('click', () => {
            const economicoPendiente = link.dataset.clearPendingUnit;
            if (!economicoPendiente) return;

            try {
                const pendingUnits = JSON.parse(localStorage.getItem('rtp_unidades_en_reparacion')) || [];
                localStorage.setItem(
                    'rtp_unidades_en_reparacion',
                    JSON.stringify(pendingUnits.filter(economico => economico !== economicoPendiente))
                );
            } catch (error) {
                console.error('No se pudo restaurar la unidad pendiente en el odómetro.', error);
            }
        });
    });

    const syncScrollLayout = () => {
        const scrollTop = maintenanceSelection?.scrollTop ?? 0;
        repairOrderCard?.classList.toggle('is-compact', scrollTop > 2);

        if (!maintenanceSelection || !pageFooter) return;
        const distanceToEnd = maintenanceSelection.scrollHeight
            - maintenanceSelection.clientHeight
            - maintenanceSelection.scrollTop;

        if (distanceToEnd <= 2) {
            footerVisible = true;
        } else if (distanceToEnd > 80) {
            footerVisible = false;
        }

        document.body.classList.toggle('repair-footer-visible', footerVisible);
    };

    maintenanceSelection?.addEventListener('scroll', syncScrollLayout, { passive: true });
    window.addEventListener('resize', syncScrollLayout);

    const updateSectionCount = (section) => {
        const selectedCount = section.querySelectorAll('[data-maintenance-item]:checked').length;
        const countLabel = section.querySelector('.maintenance-selected-count');
        if (countLabel) {
            countLabel.textContent = `Seleccionadas: ${selectedCount}`;
        }
        if (selectedCount > 0) {
            setExpanded(section, true);
        }
    };

    const setExpanded = (section, expanded) => {
        const toggle = section.querySelector('.maintenance-letter-toggle');
        const content = section.querySelector('.maintenance-letter-content');
        if (!toggle || !content) return;
        toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        content.hidden = !expanded;
        syncScrollLayout();
    };

    maintenanceSections.forEach((section) => {
        const toggle = section.querySelector('.maintenance-letter-toggle');
        toggle?.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            const hasSelection = section.querySelector('[data-maintenance-item]:checked') !== null;
            if (expanded && hasSelection) return;

            if (!expanded) {
                maintenanceSections.forEach((otherSection) => {
                    if (otherSection !== section && !otherSection.querySelector('[data-maintenance-item]:checked')) {
                        setExpanded(otherSection, false);
                    }
                });
            }
            setExpanded(section, !expanded);
        });

        section.querySelectorAll('[data-maintenance-item]').forEach((checkbox) => {
            checkbox.addEventListener('change', () => updateSectionCount(section));
        });

        const unlockButton = section.querySelector('[data-maintenance-unlock]');
        unlockButton?.addEventListener('click', () => {
            if (!adminDialog || !adminPassword) return;
            sectionToAuthorize = section;
            adminError.hidden = true;
            adminError.textContent = '';
            adminPassword.value = '';
            adminDialog.showModal();
            adminPassword.focus();
        });

        updateSectionCount(section);
    });

    syncScrollLayout();

    formOrden.querySelector('[data-maintenance-select-assigned]')?.addEventListener('click', () => {
        maintenanceSections
            .filter(section => section.dataset.maintenanceAssigned === 'true')
            .forEach((section) => {
                section.querySelectorAll('[data-maintenance-item]:not(:disabled)').forEach((checkbox) => {
                    checkbox.checked = true;
                    checkbox.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
    });

    formOrden.querySelector('[data-maintenance-clear]')?.addEventListener('click', () => {
        formOrden.querySelectorAll('[data-maintenance-item]:checked').forEach((checkbox) => {
            checkbox.checked = false;
            checkbox.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });

    formOrden.querySelector('[data-maintenance-collapse-all]')?.addEventListener('click', () => {
        maintenanceSections.forEach((section) => setExpanded(section, false));
    });

    formOrden.querySelector('[data-maintenance-admin-cancel]')?.addEventListener('click', () => {
        adminDialog?.close();
    });

    adminPassword?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            adminSubmit?.click();
        }
    });

    adminSubmit?.addEventListener('click', async () => {
        if (!sectionToAuthorize || !adminPassword || !adminDialog) return;
        if (!adminPassword.value) {
            adminError.textContent = 'Escribe la contraseña administrativa.';
            adminError.hidden = false;
            adminPassword.focus();
            return;
        }

        const password = adminPassword.value;
        adminPassword.value = '';
        adminSubmit.disabled = true;
        adminError.hidden = true;
        try {
            const response = await fetch('/autorizar-mantenimiento', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                body: new URLSearchParams({
                    csrf_token: csrfToken,
                    form_token: formToken,
                    letra: sectionToAuthorize.dataset.maintenanceLetter,
                    admin_password: password
                })
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') {
                throw new Error(result.mensaje || 'No se pudo validar la autorización.');
            }

            sectionToAuthorize.dataset.maintenanceAuthorized = 'true';
            sectionToAuthorize.classList.remove('is-locked');
            sectionToAuthorize.querySelectorAll('[data-maintenance-item]').forEach((checkbox) => {
                checkbox.disabled = false;
            });
            const unlockButton = sectionToAuthorize.querySelector('[data-maintenance-unlock]');
            const lockStatus = sectionToAuthorize.querySelector('[data-maintenance-lock-status]');
            if (unlockButton) unlockButton.hidden = true;
            if (lockStatus) lockStatus.textContent = 'Autorización administrativa concedida para esta orden.';
            setExpanded(sectionToAuthorize, true);
            adminDialog.close();
        } catch (error) {
            adminError.textContent = error instanceof Error
                ? error.message
                : 'No se pudo verificar la autorización. Intenta de nuevo.';
            adminError.hidden = false;
        } finally {
            adminSubmit.disabled = false;
        }
    });

    if (formOrden) {
        formOrden.addEventListener('submit', function(event) {
            event.preventDefault();
            if (orderSubmissionInProgress) return;

            orderSubmissionInProgress = true;
            const saveButton = formOrden.querySelector('button[type="submit"]');
            const originalButtonText = saveButton?.textContent ?? '';
            if (saveButton) {
                saveButton.disabled = true;
                saveButton.textContent = '⏳ Guardando...';
            }
            if (typeof showToast === 'function') {
                showToast('⏳ Guardando la orden y sus refacciones...', 'info', 3000);
            }

            fetch(formOrden.action, {
                method: 'POST',
                body: new FormData(formOrden),
                credentials: 'same-origin'
            }).then(async response => {
                if (response.ok && response.redirected) {
                    window.location.assign(response.url);
                    return;
                }

                const responseBody = await response.text();
                const responseMessage = response.headers.get('content-type')?.includes('text/html')
                    ? new DOMParser().parseFromString(responseBody, 'text/html').body.textContent
                    : responseBody;
                throw new Error(
                    responseMessage?.trim().slice(0, 320)
                    || `El servidor no confirmó el guardado (HTTP ${response.status}).`
                );
            }).catch(error => {
                orderSubmissionInProgress = false;
                if (saveButton) {
                    saveButton.disabled = false;
                    saveButton.textContent = originalButtonText;
                }
                const message = error instanceof Error
                    ? error.message
                    : 'No se pudo guardar la orden. Intenta de nuevo.';
                if (typeof showToast === 'function') {
                    const escapedMessage = message.replace(/[&<>"']/g, character => ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#39;'
                    })[character]);
                    showToast(`⚠️ ${escapedMessage}`, 'error', 10000);
                } else {
                    window.alert(message);
                }
            });
        });
    }
});