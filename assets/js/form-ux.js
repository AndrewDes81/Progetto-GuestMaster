(() => {
    const formsInScope = '.modal form, #formImpostazioni, form.form-ux';
    const inviiAttivi = new WeakMap();
    let prossimoIdValidazione = 0;
    document.querySelectorAll(formsInScope).forEach(form => {
        form.noValidate = true;
    });

    function messaggioValidazione(campo) {
        const validita = campo.validity;
        if (validita.valueMissing) return 'Questo campo è obbligatorio.';
        if (validita.typeMismatch && campo.type === 'email') return 'Inserisci un indirizzo email valido.';
        if (validita.tooShort) return `Inserisci almeno ${campo.minLength} caratteri.`;
        if (validita.tooLong) return `Inserisci al massimo ${campo.maxLength} caratteri.`;
        if (validita.rangeUnderflow) return `Inserisci un valore pari o superiore a ${campo.min}.`;
        if (validita.rangeOverflow) return `Inserisci un valore pari o inferiore a ${campo.max}.`;
        if (validita.patternMismatch) return 'Il formato inserito non è valido.';
        if (validita.stepMismatch) return 'Inserisci un valore nel formato richiesto.';
        return 'Controlla il valore inserito.';
    }

    function aggiornaFeedback(campo, mostra) {
        if (!(campo instanceof HTMLElement) || !campo.matches('input, select, textarea')) return;

        const form = campo.closest('form');
        if (!form?.matches(formsInScope)) return;

        let idCampo = campo.id || campo.dataset.validationControlId;
        if (!idCampo) {
            idCampo = `campo-${++prossimoIdValidazione}`;
            campo.dataset.validationControlId = idCampo;
        }
        let feedback = [...form.querySelectorAll('[data-validation-for]')]
            .find(elemento => elemento.dataset.validationFor === idCampo);
        if (mostra) {
            campo.classList.add('is-invalid');
            campo.setAttribute('aria-invalid', 'true');

            if (!feedback) {
                feedback = document.createElement('div');
                feedback.className = 'invalid-feedback d-block';
                feedback.dataset.validationFor = idCampo;
                feedback.id = `form-validation-${++prossimoIdValidazione}`;
                const contenitore = campo.closest('.position-relative, .input-group') || campo;
                contenitore.insertAdjacentElement('afterend', feedback);

                const descrizioni = new Set((campo.getAttribute('aria-describedby') || '').split(' ').filter(Boolean));
                descrizioni.add(feedback.id);
                campo.setAttribute('aria-describedby', [...descrizioni].join(' '));
            }

            feedback.textContent = messaggioValidazione(campo);
            return;
        }

        campo.classList.remove('is-invalid');
        campo.removeAttribute('aria-invalid');
        if (feedback) {
            const descrizioni = (campo.getAttribute('aria-describedby') || '')
                .split(' ')
                .filter(id => id && id !== feedback.id);
            if (descrizioni.length) {
                campo.setAttribute('aria-describedby', descrizioni.join(' '));
            } else {
                campo.removeAttribute('aria-describedby');
            }
            feedback.remove();
        }
    }

    document.addEventListener('invalid', event => {
        const campo = event.target;
        const form = campo instanceof HTMLElement ? campo.closest('form') : null;
        if (!form?.matches(formsInScope)) return;

        event.preventDefault();
        aggiornaFeedback(campo, true);
        if (form.dataset.validazioneFocus !== 'attiva') {
            form.dataset.validazioneFocus = 'attiva';
            requestAnimationFrame(() => {
                campo.focus();
                delete form.dataset.validazioneFocus;
            });
        }
    }, true);

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches(formsInScope)) return;

        let primoCampoNonValido = null;
        form.querySelectorAll('input, select, textarea').forEach(campo => {
            if (!campo.willValidate) return;
            if (campo.checkValidity()) {
                if (campo.classList.contains('is-invalid')) aggiornaFeedback(campo, false);
            } else {
                aggiornaFeedback(campo, true);
                if (!primoCampoNonValido) primoCampoNonValido = campo;
            }
        });

        if (primoCampoNonValido) {
            event.preventDefault();
            event.stopImmediatePropagation();
            primoCampoNonValido.focus();
        }
    }, true);

    ['input', 'change'].forEach(tipoEvento => {
        document.addEventListener(tipoEvento, event => {
            const campo = event.target;
            if (campo instanceof HTMLElement && campo.matches('input.is-invalid, select.is-invalid, textarea.is-invalid')
                && campo.checkValidity()) {
                aggiornaFeedback(campo, false);
            }
        });
    });

    window.impostaStatoInvioForm = (form, inInvio, etichetta = 'Salvataggio in corso…') => {
        if (!(form instanceof HTMLFormElement)) {
            throw new TypeError('È necessario specificare un form valido.');
        }

        if (inInvio) {
            if (inviiAttivi.has(form)) return false;
            const selettoriInvio = 'button[type="submit"], button:not([type]), input[type="submit"]';
            const pulsante = form.querySelector(selettoriInvio)
                || Array.from(form.ownerDocument.querySelectorAll(selettoriInvio))
                    .find(elemento => elemento.form === form);
            inviiAttivi.set(form, pulsante ? {
                pulsante,
                contenuto: pulsante.innerHTML,
                disabilitato: pulsante.disabled,
                etichetta: pulsante.getAttribute('aria-label')
            } : null);
            form.setAttribute('aria-busy', 'true');
            if (pulsante) {
                pulsante.disabled = true;
                pulsante.setAttribute('aria-label', etichetta);
                pulsante.replaceChildren();
                const spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm me-2';
                spinner.setAttribute('aria-hidden', 'true');
                const testo = document.createElement('span');
                testo.textContent = etichetta;
                pulsante.append(spinner, testo);
            }
            return true;
        }

        const stato = inviiAttivi.get(form);
        if (!inviiAttivi.has(form)) return;
        inviiAttivi.delete(form);
        form.removeAttribute('aria-busy');
        if (stato?.pulsante) {
            stato.pulsante.innerHTML = stato.contenuto;
            stato.pulsante.disabled = stato.disabilitato;
            if (stato.etichetta === null) {
                stato.pulsante.removeAttribute('aria-label');
            } else {
                stato.pulsante.setAttribute('aria-label', stato.etichetta);
            }
        }
        return true;
    };

    const formImpostazioni = document.getElementById('formImpostazioni');
    formImpostazioni?.addEventListener('submit', event => {
        if (!window.impostaStatoInvioForm(formImpostazioni, true, 'Salvataggio in corso…')) {
            event.preventDefault();
        }
    });

    document.querySelectorAll('form.form-ux').forEach(form => {
        form.addEventListener('submit', event => {
            const azione = form.querySelector('[name="azione"]')?.value;
            const etichetta = azione === 'login' ? 'Accesso in corso…' : 'Creazione account…';
            if (!window.impostaStatoInvioForm(form, true, etichetta)) {
                event.preventDefault();
            }
        });
    });
})();
