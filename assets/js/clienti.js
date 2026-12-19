document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('formCliente');
    if (!form) return;

    const nomeCliente = document.getElementById('nome');
    const cognomeCliente = document.getElementById('cognome');
    const erroreNomeCognome = document.getElementById('erroreNomeCognome');
    const pulisciErroreNomeCognome = () => {
        [nomeCliente, cognomeCliente].forEach(campo => {
            campo?.classList.remove('is-invalid');
            campo?.setAttribute('aria-invalid', 'false');
        });
        erroreNomeCognome?.classList.add('d-none');
    };
    const validaNomeCognome = () => {
        const valido = Boolean(nomeCliente?.value.trim() || cognomeCliente?.value.trim());
        [nomeCliente, cognomeCliente].forEach(campo => {
            campo?.classList.toggle('is-invalid', !valido);
            campo?.setAttribute('aria-invalid', String(!valido));
        });
        erroreNomeCognome?.classList.toggle('d-none', valido);
        return valido;
    };
    [nomeCliente, cognomeCliente].forEach(campo => {
        campo?.addEventListener('input', () => {
            if (nomeCliente?.value.trim() || cognomeCliente?.value.trim()) {
                pulisciErroreNomeCognome();
            }
        });
    });
    form.addEventListener('reset', pulisciErroreNomeCognome);

    const statoAutocomplete = document.getElementById('comuniAutocompleteStatus');
    const campiLocalita = [
        {
            comune: document.getElementById('luogo_nascita'),
            provincia: document.getElementById('provincia_nascita'),
            suggerimenti: document.getElementById('suggerimentiLuogoNascita')
        },
        {
            comune: document.getElementById('citta'),
            provincia: document.getElementById('provincia_residenza'),
            suggerimenti: document.getElementById('suggerimentiCitta')
        }
    ].filter(campo => campo.comune && campo.provincia && campo.suggerimenti);
    const campiTestuali = form.querySelectorAll('input[type="text"], textarea');
    let comuniItaliani = [];
    let caricamentoComuni = Promise.resolve();

    function maiuscolo(value) {
        return value.toLocaleUpperCase('it-IT');
    }

    function normalizzaComune(value) {
        return maiuscolo(value.trim().normalize('NFD').replace(/[\u0300-\u036f]/g, ''));
    }

    function cercaComuneEsatto(value) {
        const query = normalizzaComune(value);
        return comuniItaliani.filter(comune => normalizzaComune(comune.comune) === query);
    }

    function codiceNomeCognome(value, isNome) {
        const lettere = value
            .trim()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleUpperCase('it-IT')
            .replace(/[^A-Z]/g, '');
        const consonanti = lettere.replace(/[AEIOU]/g, '');
        const vocali = lettere.replace(/[^AEIOU]/g, '');
        const consonantiCodice = isNome && consonanti.length >= 4
            ? `${consonanti[0]}${consonanti[2]}${consonanti[3]}`
            : consonanti;

        return `${consonantiCodice}${vocali}XXX`.slice(0, 3);
    }

    function calcolaCodiceFiscale(nome, cognome, sesso, dataNascita, codiceComune) {
        const data = new Date(`${dataNascita}T00:00:00.000Z`);
        if (!Number.isFinite(data.getTime()) || data.toISOString().slice(0, 10) !== dataNascita) {
            throw new Error('Inserisci una data di nascita valida.');
        }
        if (dataNascita > new Date().toISOString().slice(0, 10)) {
            throw new Error('La data di nascita non può essere futura.');
        }
        if (!/^[A-Z]\d{3}$/.test(codiceComune)) {
            throw new Error('Non è disponibile il codice catastale del comune selezionato.');
        }

        const [anno, mese, giorno] = dataNascita.split('-');
        const mesiCodice = 'ABCDEHLMPRST';
        const giornoCodice = Number(giorno) + (sesso === 'F' ? 40 : 0);
        const codiceParziale = [
            codiceNomeCognome(cognome, false),
            codiceNomeCognome(nome, true),
            anno.slice(-2),
            mesiCodice[Number(mese) - 1],
            String(giornoCodice).padStart(2, '0'),
            codiceComune
        ].join('');
        const valoriDispari = {
            '0': 1, '1': 0, '2': 5, '3': 7, '4': 9, '5': 13, '6': 15, '7': 17, '8': 19, '9': 21,
            A: 1, B: 0, C: 5, D: 7, E: 9, F: 13, G: 15, H: 17, I: 19, J: 21, K: 2, L: 4, M: 18,
            N: 20, O: 11, P: 3, Q: 6, R: 8, S: 12, T: 14, U: 16, V: 10, W: 22, X: 25, Y: 24, Z: 23
        };
        let somma = 0;

        for (let indice = 0; indice < codiceParziale.length; indice += 1) {
            const carattere = codiceParziale[indice];
            if (indice % 2 === 0) {
                somma += valoriDispari[carattere];
            } else {
                somma += /\d/.test(carattere)
                    ? Number(carattere)
                    : carattere.charCodeAt(0) - 'A'.charCodeAt(0);
            }
        }

        return `${codiceParziale}${String.fromCharCode('A'.charCodeAt(0) + (somma % 26))}`;
    }

    function applicaMaiuscolo(campo) {
        const valoreAttuale = campo.value;
        const inizio = campo.selectionStart;
        const fine = campo.selectionEnd;
        const nuovoValore = maiuscolo(valoreAttuale);

        if (nuovoValore !== valoreAttuale) {
            const nuovoInizio = inizio === null ? null : maiuscolo(valoreAttuale.slice(0, inizio)).length;
            const nuovaFine = fine === null ? null : maiuscolo(valoreAttuale.slice(0, fine)).length;
            campo.value = nuovoValore;
            if (document.activeElement === campo && nuovoInizio !== null && nuovaFine !== null) {
                campo.setSelectionRange(nuovoInizio, nuovaFine);
            }
        }
    }

    campiTestuali.forEach(campo => {
        campo.style.textTransform = 'uppercase';
        campo.addEventListener('input', () => applicaMaiuscolo(campo));
    });

    function nascondiSuggerimenti(campo) {
        campo.suggerimenti.classList.add('d-none');
        campo.comune.setAttribute('aria-expanded', 'false');
    }

    function selezionaSuggerimento(campo, comune) {
        campo.comune.value = comune.comune;
        campo.provincia.value = comune.provincia;
        nascondiSuggerimenti(campo);
    }

    function aggiornaSuggerimenti(campo, query) {
        const lista = campo.suggerimenti;

        while (lista.firstChild) {
            lista.removeChild(lista.firstChild);
        }

        if (query.length < 2) {
            nascondiSuggerimenti(campo);
            return;
        }

        const suggerimenti = comuniItaliani
            .filter(comune => normalizzaComune(comune.comune).startsWith(query))
            .slice(0, 12);

        suggerimenti.forEach(comune => {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'list-group-item list-group-item-action py-2';
            option.setAttribute('role', 'option');
            option.textContent = `${comune.comune} (${comune.provincia})`;
            option.addEventListener('mousedown', event => event.preventDefault());
            option.addEventListener('click', () => selezionaSuggerimento(campo, comune));
            option.addEventListener('keydown', event => {
                if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp' && event.key !== 'Escape') return;
                event.preventDefault();
                if (event.key === 'Escape') {
                    nascondiSuggerimenti(campo);
                    campo.comune.focus();
                    return;
                }

                const opzioni = Array.from(lista.querySelectorAll('button'));
                const indice = opzioni.indexOf(option);
                const passo = event.key === 'ArrowDown' ? 1 : -1;
                const prossimoIndice = (indice + passo + opzioni.length) % opzioni.length;
                opzioni[prossimoIndice].focus();
            });
            lista.appendChild(option);
        });

        campo.comune.setAttribute('aria-expanded', suggerimenti.length ? 'true' : 'false');
        lista.classList.toggle('d-none', suggerimenti.length === 0);
    }

    function aggiornaProvincia(campo) {
        const valore = campo.comune.value.trim();
        const query = normalizzaComune(valore);
        campo.provincia.value = '';
        if (!query) {
            aggiornaSuggerimenti(campo, '');
            return;
        }

        const corrispondenzeEsatte = cercaComuneEsatto(valore);
        if (corrispondenzeEsatte.length === 1) {
            campo.provincia.value = corrispondenzeEsatte[0].provincia;
        }

        aggiornaSuggerimenti(campo, query);
    }

    campiLocalita.forEach(campo => {
        campo.comune.addEventListener('input', () => aggiornaProvincia(campo));
        campo.comune.addEventListener('change', () => aggiornaProvincia(campo));
        campo.comune.addEventListener('focus', () => {
            aggiornaSuggerimenti(campo, normalizzaComune(campo.comune.value));
        });
        campo.comune.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' && !campo.suggerimenti.classList.contains('d-none')) {
                event.preventDefault();
                campo.suggerimenti.querySelector('button')?.focus();
            }
        });
    });

    document.addEventListener('click', event => {
        campiLocalita.forEach(campo => {
            if (!campo.comune.parentElement.contains(event.target)) {
                nascondiSuggerimenti(campo);
            }
        });
    });

    if (campiLocalita.length) {
        caricamentoComuni = fetch('assets/data/comuni_italiani.json?v=codici-catastali-1')
            .then(response => {
                if (!response.ok) {
                    throw new Error(`Errore HTTP ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (!Array.isArray(data.comuni) || data.comuni.length === 0) {
                    throw new Error('Elenco dei comuni non valido.');
                }
                comuniItaliani = data.comuni;
                campiLocalita.forEach(campo => {
                    if (!campo.comune.value.trim()) return;
                    const corrispondenzeEsatte = cercaComuneEsatto(campo.comune.value);
                    if (!campo.provincia.value.trim() && corrispondenzeEsatte.length === 1) {
                        campo.provincia.value = corrispondenzeEsatte[0].provincia;
                    }
                    if (document.activeElement === campo.comune) {
                        aggiornaProvincia(campo);
                    }
                });
                if (statoAutocomplete) {
                    statoAutocomplete.textContent = 'Scrivi almeno due lettere e seleziona il comune per completare la provincia.';
                }
            })
            .catch(error => {
                console.error('Errore caricamento comuni italiani:', error);
                if (statoAutocomplete) {
                    statoAutocomplete.textContent = 'Autocompletamento dei comuni non disponibile.';
                    statoAutocomplete.classList.replace('text-muted', 'text-danger');
                }
            });
    }

    const btnCalcolaCodiceFiscale = document.getElementById('btnCalcolaCodiceFiscale');
    const esitoCalcoloCodiceFiscale = document.getElementById('esitoCalcoloCodiceFiscale');
    if (btnCalcolaCodiceFiscale) {
        btnCalcolaCodiceFiscale.addEventListener('click', async () => {
            await caricamentoComuni;

            const nome = document.getElementById('nome').value.trim();
            const cognome = document.getElementById('cognome').value.trim();
            const sesso = document.getElementById('sesso').value;
            const dataNascita = document.getElementById('data_nascita').value;
            const luogoNascita = document.getElementById('luogo_nascita').value;
            const provinciaNascita = document.getElementById('provincia_nascita').value.trim().toUpperCase();
            const inputCf = document.getElementById('codice_fiscale');
            const campiCompleti = nome && cognome && sesso && dataNascita
                && luogoNascita.trim() && provinciaNascita;

            if (!campiCompleti) {
                esitoCalcoloCodiceFiscale.textContent = 'Compila nome, cognome, sesso, data e luogo di nascita e provincia.';
                esitoCalcoloCodiceFiscale.className = 'form-text text-danger';
                return;
            }

            const comune = comuniItaliani.find(campo =>
                normalizzaComune(campo.comune) === normalizzaComune(luogoNascita)
                && campo.provincia.toUpperCase() === provinciaNascita
            );
            if (!comune) {
                esitoCalcoloCodiceFiscale.textContent = "Seleziona un comune italiano valido dall'elenco. Per nascite all'estero inserisci il codice fiscale manualmente.";
                esitoCalcoloCodiceFiscale.className = 'form-text text-danger';
                return;
            }

            try {
                inputCf.value = calcolaCodiceFiscale(
                    nome,
                    cognome,
                    sesso,
                    dataNascita,
                    comune.codice_catastale
                );
                inputCf.dispatchEvent(new Event('input', { bubbles: true }));
                esitoCalcoloCodiceFiscale.textContent = 'Codice calcolato: verifica che i dati corrispondano al documento.';
                esitoCalcoloCodiceFiscale.className = 'form-text text-success';
            } catch (error) {
                esitoCalcoloCodiceFiscale.textContent = error.message;
                esitoCalcoloCodiceFiscale.className = 'form-text text-danger';
            }
        });
    }

    const modalClienteElement = document.getElementById('clienteModal');
    modalClienteElement?.addEventListener('show.bs.modal', () => {
        const infoAnagrafica = document.getElementById('infoAnagraficaPrenotazione');
        if (!infoAnagrafica) return;
        infoAnagrafica.classList.toggle(
            'd-none',
            form.getAttribute('data-provenienza') !== 'prenotazione'
        );
    });

    // Intercettiamo i click sui link o pulsanti che aprono la modale cliente
    document.querySelectorAll('[data-bs-target="#clienteModal"]').forEach(btn => {
        btn.addEventListener('click', function() {
            if (this.getAttribute('data-flusso') === 'prenotazione') {
                form.setAttribute('data-provenienza', 'prenotazione');
                window.resetFormPrenotazione?.();
                const hiddenId = document.getElementById('clienteIdModale');
                if (hiddenId) hiddenId.value = '';
                form.reset();
            }
        });
    });

    // --- AGGIUNTA: Ricerca live automatica per Codice Fiscale ---
    const inputCf = document.getElementById('codice_fiscale');
    if (inputCf) {
        let timeoutCf = null;
        inputCf.addEventListener('input', function() {
            clearTimeout(timeoutCf);
            let cf = this.value.trim();

            if (cf.length >= 10) { // Inizia la ricerca quando il CF è quasi completo
                timeoutCf = setTimeout(() => {
                    fetch(`php/clienti/cerca_per_cf.php?cf=${encodeURIComponent(cf)}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data.success && data.trovato) {
                                // Autocompila i campi con i dati trovati nel DB
                                document.getElementById('nome').value = data.cliente.nome || '';
                                document.getElementById('cognome').value = data.cliente.cognome || '';
                                const luogoNascitaField = document.getElementById('luogo_nascita');
                                if (luogoNascitaField) luogoNascitaField.value = data.cliente.luogo_nascita || '';
                                const provinciaNascitaField = document.getElementById('provincia_nascita');
                                if (provinciaNascitaField) provinciaNascitaField.value = data.cliente.provincia_nascita || '';
                                
                                const emailField = document.getElementById('email');
                                if (emailField) emailField.value = data.cliente.email || '';
                                
                                const cellulareField = document.getElementById('cellulare') || document.getElementById('telefono');
                                if (cellulareField) cellulareField.value = data.cliente.cellulare || data.cliente.telefono || '';
                                
                                const indirizzoField = document.getElementById('indirizzo');
                                if (indirizzoField) indirizzoField.value = data.cliente.indirizzo || '';
                                
                                const cittaField = document.getElementById('citta');
                                if (cittaField) cittaField.value = data.cliente.citta || '';
                                const provinciaResidenzaField = document.getElementById('provincia_residenza');
                                if (provinciaResidenzaField) provinciaResidenzaField.value = data.cliente.provincia_residenza || '';
                                
                                const noteField = document.getElementById('note');
                                if (noteField) noteField.value = data.cliente.note || '';

                                // Imposta l'ID cliente trovato sia nel form che nell'hidden della prenotazione se esiste
                                const inputClienteId = document.getElementById('prenotazione_cliente_id');
                                if (inputClienteId) {
                                    inputClienteId.value = data.cliente.id;
                                }
                                
                                const hiddenIdModale = document.getElementById('clienteIdModale');
                                if (hiddenIdModale) {
                                    hiddenIdModale.value = data.cliente.id;
                                }

                                // Feedback visivo immediato
                                const esitoDiv = document.getElementById('esitoCliente');
                                if (esitoDiv) {
                                    esitoDiv.innerHTML = `<div class="alert alert-info py-2 mb-2">Cliente trovato nel database! Dati caricati in automatico.</div>`;
                                }
                            }
                        })
                        .catch(err => console.error("Errore ricerca live cliente:", err));
                }, 400);
            }
        });
    }
    // -----------------------------------------------------------

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!validaNomeCognome()) {
            nomeCliente?.focus();
            return;
        }
        if (!window.impostaStatoInvioForm(this, true, 'Salvataggio…')) return;

        try {
            await caricamentoComuni;
            campiTestuali.forEach(applicaMaiuscolo);
            campiLocalita.forEach(campo => {
                const corrispondenzeEsatte = cercaComuneEsatto(campo.comune.value);
                if (corrispondenzeEsatte.length === 1) {
                    campo.provincia.value = corrispondenzeEsatte[0].provincia;
                }
            });

            const formData = new FormData(this);

            const response = await fetch('php/clienti/salva_cliente.php', {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // 1. Estrae i dati del cliente restituiti dal PHP
                const clienteId = result.cliente.id;
                const nomeCompleto = [result.cliente.nome, result.cliente.cognome]
                    .filter(valore => valore && String(valore).trim())
                    .join(' ');
                const giaEsistente = result.cliente_esistente;

                // 2. Associa l'ID al campo nascosto della modale prenotazione
                const inputClienteId = document.getElementById('prenotazione_cliente_id');
                if (inputClienteId) {
                    inputClienteId.value = clienteId;
                }

                // 3. Aggiorna la label descrittiva nella modale prenotazione
                const infoCliente = document.getElementById('infoClienteSelezionato');
                if (infoCliente) {
                    const tipo = giaEsistente ? 'Cliente Aggiornato/Esistente' : 'Nuovo Cliente';
                    infoCliente.value = `${tipo}: ${nomeCompleto} (ID: ${clienteId})`;
                }

                // 4. Mostra un feedback visivo nel div esito
                const esitoDiv = document.getElementById('esitoCliente');
                if (esitoDiv) {
                    const messaggioTesto = giaEsistente
                        ? 'Dati cliente salvati/aggiornati correttamente!'
                        : 'Nuovo cliente registrato correttamente!';
                    esitoDiv.innerHTML = `<div class="alert alert-success py-2 mb-2">${messaggioTesto}</div>`;
                }

                // 5. Abilita tutti i pulsanti prenotazione
                const btnPrenotazioni = document.querySelectorAll('.btn-prenotazione-trigger');
                btnPrenotazioni.forEach(btn => {
                    btn.disabled = false;
                    btn.removeAttribute('disabled');
                });

                // 6. Rilascia il focus dal pulsante
                if (document.activeElement) {
                    document.activeElement.blur();
                }

                const provenienza = form.getAttribute('data-provenienza');
                const modalClienteEl = document.getElementById('clienteModal');
                const completaChiusuraCliente = () => {
                    form.reset();
                    const hiddenIdModale = document.getElementById('clienteIdModale');
                    if (hiddenIdModale) hiddenIdModale.value = '';
                    if (esitoDiv) esitoDiv.innerHTML = '';
                    form.removeAttribute('data-provenienza');

                    if (provenienza === 'prenotazione') {
                        const modalPrenotazioneEl = document.getElementById('prenotazioneModal');
                        if (modalPrenotazioneEl) {
                            const modalPrenotazione = bootstrap.Modal.getOrCreateInstance(modalPrenotazioneEl);
                            modalPrenotazione.show();
                        }
                    }
                };

                if (typeof caricaOspiti === 'function') {
                    caricaOspiti();
                }
                if (modalClienteEl) {
                    modalClienteEl.addEventListener('hidden.bs.modal', completaChiusuraCliente, { once: true });
                    const modalCliente = bootstrap.Modal.getInstance(modalClienteEl)
                        || bootstrap.Modal.getOrCreateInstance(modalClienteEl);
                    modalCliente.hide();
                } else {
                    completaChiusuraCliente();
                }

            } else {
                await window.mostraMessaggio(result.message || 'Errore durante il salvataggio.', 'error');
            }

        } catch (error) {
            console.error('Errore di rete o JSON non valido:', error);
            await window.mostraMessaggio('Si è verificato un errore imprevisto.', 'error');
        } finally {
            window.impostaStatoInvioForm(this, false);
        }
    });
});