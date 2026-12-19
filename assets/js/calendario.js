document.addEventListener('DOMContentLoaded', () => {
    // Variabili globali per memorizzare i dati della prenotazione aperta nella modale
    let prenotazioneCorrenteId = null;
    let datiPrenotazioneCorrente = null;
    let clienteCorrenteId = null;
    let clienteCorrente = null;
    let prenotazioniSettimana = new Map();

    const escapHtml = value => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    function selezionaPrenotazione(p, c) {
        prenotazioneCorrenteId = p.id;
        datiPrenotazioneCorrente = p;
        clienteCorrente = c;
        clienteCorrenteId = c ? c.id : (p.cliente_id || null);

        document.querySelectorAll('[data-booking-id]').forEach(pulsante => {
            const selezionata = pulsante.dataset.bookingId === String(p.id);
            pulsante.classList.toggle('btn-primary', selezionata);
            pulsante.classList.toggle('btn-outline-primary', !selezionata);
            pulsante.textContent = selezionata
                ? 'Selezionata per modifica/eliminazione'
                : 'Seleziona per modifica/eliminazione';
            pulsante.setAttribute('aria-pressed', String(selezionata));
            pulsante.closest('.booking-detail-card')
                ?.classList.toggle('booking-detail-card-selected', selezionata);
        });
    }

    function renderPrenotazione(p, c, selezionabile) {
        const mostraImporti = p.costo_totale !== undefined || p.caparra !== undefined || p.saldo !== undefined;
        const totale = p.costo_totale ?? p.prezzo ?? p.importo ?? '0';
        const prezzoListino = p.costo_listino ?? totale;
        const percentualeSconto = Math.max(0, Number.parseFloat(p.sconto_percentuale ?? '0') || 0);
        const importoSconto = Math.max(
            0,
            (Number.parseFloat(prezzoListino) || 0) - (Number.parseFloat(totale) || 0)
        ).toFixed(2);
        const percentualeScontoEtichetta = String(percentualeSconto).replace('.', ',');
        const caparra = p.caparra ?? p.acconto ?? '0';
        const saldoVersato = p.saldo_versato ?? '0';
        const saldo = p.saldo ?? '0';
        const nomeCliente = c
            ? [c.nome, c.cognome].filter(value => value && String(value).trim()).map(escapHtml).join(' ') || 'N/D'
            : `Non associato (ID ${escapHtml(p.cliente_id || 'N/D')})`;
        const datoCliente = value => value && String(value).trim() ? escapHtml(value) : 'N/D';
        const indirizzoStruttura = [p.struttura_indirizzo, p.struttura_citta]
            .filter(value => value && String(value).trim())
            .map(escapHtml)
            .join(', ');

        return `
            <section class="booking-detail-card mb-3 p-3 border rounded">
                <h6 class="text-secondary fw-bold border-bottom pb-2">👤 Informazioni Cliente</h6>
                <p class="mb-1"><strong>Nome:</strong> ${nomeCliente}</p>
                <p class="mb-1"><strong>Codice Fiscale:</strong> ${datoCliente(c?.codice_fiscale)}</p>
                <p class="mb-1"><strong>Cellulare:</strong> ${datoCliente(c?.cellulare)}</p>
                <p class="mb-1"><strong>Email:</strong> ${datoCliente(c?.email)}</p>
                <p class="mb-1"><strong>Indirizzo:</strong> ${datoCliente(c?.indirizzo)}</p>
                <p class="mb-3"><strong>Città:</strong> ${datoCliente(c?.citta)}</p>
                <h6 class="text-secondary fw-bold border-bottom pb-2">📅 Dettagli Prenotazione</h6>
                <p class="mb-1"><strong>Check-in (Dal):</strong> ${escapHtml(p.dal)}</p>
                <p class="mb-1"><strong>Check-out (Al):</strong> ${escapHtml(p.al)}</p>
                <p class="mb-1"><strong>Struttura:</strong> ${datoCliente(p.struttura_nome)}</p>
                ${indirizzoStruttura ? `<p class="mb-1"><strong>Indirizzo:</strong> ${indirizzoStruttura}</p>` : ''}
                <p class="mb-1"><strong>Stanza / Appartamento:</strong> ${datoCliente(p.nome_stanza)}</p>
                <p class="mb-1"><strong>Stato:</strong> <span class="badge bg-info text-dark">${escapHtml(p.stato)}</span></p>
                ${mostraImporti ? `${percentualeSconto > 0
                    ? `<p class="mb-1"><strong>Prezzo listino:</strong> € ${escapHtml(prezzoListino)}</p>
                       <p class="mb-1"><strong>Sconto (${escapHtml(percentualeScontoEtichetta)}%):</strong> −€ ${escapHtml(importoSconto)}</p>
                       <p class="mb-1"><strong>Totale dopo sconto:</strong> € ${escapHtml(totale)}</p>`
                    : `<p class="mb-1"><strong>Totale:</strong> € ${escapHtml(totale)}</p>`}
                <p class="mb-1"><strong>Caparra:</strong> € ${escapHtml(caparra)}</p>
                <p class="mb-1"><strong>Saldo versato:</strong> € ${escapHtml(saldoVersato)}</p>
                <p class="mb-1"><strong>Saldo residuo:</strong> € ${escapHtml(saldo)}</p>` : ''}
                ${p.note ? `<p class="mt-2 mb-1"><strong>Note:</strong> ${escapHtml(p.note)}</p>` : ''}
                ${selezionabile ? `<button type="button" class="btn btn-outline-primary btn-sm mt-2" data-booking-id="${escapHtml(p.id)}">Seleziona per modifica/eliminazione</button>` : ''}
            </section>
        `;
    }

    function mostraPrenotazioni(prenotazioni) {
        prenotazioniSettimana = new Map(prenotazioni.map(({ prenotazione, cliente }) => [
            String(prenotazione.id),
            { prenotazione, cliente }
        ]));
        const primaPrenotazione = prenotazioni[0];

        const intestazione = prenotazioni.length > 1
            ? `<h6 class="fw-bold mb-3">Prenotazioni nel giorno (${prenotazioni.length})</h6>`
            : '';
        document.getElementById('dettaglioContenuto').innerHTML = intestazione + prenotazioni
            .map(({ prenotazione, cliente }) => renderPrenotazione(prenotazione, cliente, prenotazioni.length > 1))
            .join('');
        selezionaPrenotazione(primaPrenotazione.prenotazione, primaPrenotazione.cliente);

        const modalElement = document.getElementById('dettaglioPrenotazioneModal');
        if (modalElement) {
            bootstrap.Modal.getOrCreateInstance(modalElement).show();
        }
    }

    async function caricaPrenotazioni(ids) {
        const risultati = await Promise.all(ids.map(async id => {
            const response = await fetch(`php/prenotazioni/get_prenotazione.php?id=${encodeURIComponent(id)}`);
            if (!response.ok) {
                throw new Error(`Errore HTTP ${response.status}`);
            }
            const data = await response.json();
            if (!data.success) {
                throw new Error(data.message || 'Impossibile caricare la prenotazione.');
            }
            return { prenotazione: data.prenotazione, cliente: data.cliente };
        }));
        mostraPrenotazioni(risultati);
    }

    function apriDettagliPrenotazioni(ids) {
        caricaPrenotazioni(ids).catch(err => {
            console.error('Errore di comunicazione:', err);
            window.mostraMessaggio(err.message || 'Impossibile caricare i dettagli delle prenotazioni.', 'error');
        });
    }

    const calendarGrid = document.getElementById('calendarGridView');
    const calendarAgenda = document.getElementById('calendarAgendaView');
    const calendarPlanner = document.getElementById('calendarPlannerView');
    const calendarWrapper = document.querySelector('.calendar-wrapper');
    const calendarGridToggle = document.getElementById('calendarGridToggle');
    const calendarAgendaToggle = document.getElementById('calendarAgendaToggle');
    const calendarPlannerToggle = document.getElementById('calendarPlannerToggle');
    const calendarPlannerRows = document.getElementById('calendarPlannerRows');
    const calendarPlannerMobile = document.getElementById('calendarPlannerMobile');

    function normalizzaStatoPlanner(stato) {
        const normalizzato = String(stato || 'PRENOTATA').trim().toUpperCase().replace(/[ -]/g, '_');
        return {
            CONFERMATA: 'PRENOTATA',
            SALDO_VERSATO: 'SALDO_PAGATO',
            COMPLETATA: 'CONCLUSA'
        }[normalizzato] || normalizzato;
    }

    function renderPlanner() {
        const datiElement = document.getElementById('calendarPlannerData');
        if (!calendarPlanner || !datiElement || !calendarPlannerRows || !calendarPlannerMobile) return;

        try {
            const dati = JSON.parse(datiElement.textContent);
            const stanze = dati.rooms || [];
            const prenotazioni = dati.bookings || [];
            const anno = Number(calendarPlanner.dataset.year);
            const mese = Number(calendarPlanner.dataset.month);
            const oggi = calendarPlanner.dataset.today;
            const numeroGiorni = new Date(anno, mese, 0).getDate();
            const occupazioni = new Map();
            const dataIso = giorno => `${anno}-${String(mese).padStart(2, '0')}-${String(giorno).padStart(2, '0')}`;
            const inizioMeseProssimo = new Date(Date.UTC(anno, mese, 1)).toISOString().slice(0, 10);
            const aggiungiGiorni = (data, giorni) => {
                const valore = new Date(`${data}T00:00:00Z`);
                valore.setUTCDate(valore.getUTCDate() + giorni);
                return valore.toISOString().slice(0, 10);
            };
            const etichettaData = data => new Intl.DateTimeFormat('it-IT', {
                weekday: 'long',
                day: 'numeric',
                month: 'long'
            }).format(new Date(`${data}T12:00:00`));

            prenotazioni.forEach(prenotazione => {
                const inizio = prenotazione.dal < dataIso(1) ? dataIso(1) : prenotazione.dal;
                const fine = prenotazione.al > inizioMeseProssimo ? inizioMeseProssimo : prenotazione.al;
                for (let data = inizio; data < fine; data = aggiungiGiorni(data, 1)) {
                    const chiave = `${prenotazione.stanza_id}:${data}`;
                    if (!occupazioni.has(chiave)) occupazioni.set(chiave, []);
                    occupazioni.get(chiave).push(prenotazione);
                }
            });

            const righeDesktop = [];
            const giorniMobile = [];
            for (let giorno = 1; giorno <= numeroGiorni; giorno += 1) {
                const data = dataIso(giorno);
                const dataLabel = etichettaData(data);
                const classOggi = data === oggi ? ' planner-day-today' : '';
                const celle = stanze.map(stanza => {
                    const prenotazioniGiorno = occupazioni.get(`${stanza.id}:${data}`) || [];
                    if (!prenotazioniGiorno.length) {
                        if (data < oggi) {
                            return '<td class="planner-cell planner-cell-past"><span aria-hidden="true">·</span></td>';
                        }
                        return `<td class="planner-cell planner-cell-free">
                            <button type="button" class="planner-free-slot" data-planner-new
                                data-stanza-id="${escapHtml(stanza.id)}" data-date="${data}"
                                aria-label="Crea prenotazione per ${escapHtml(stanza.nome_stanza)}, ${escapHtml(dataLabel)}">
                                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                            </button>
                        </td>`;
                    }

                    return `<td class="planner-cell planner-cell-booked">
                        ${prenotazioniGiorno.map(prenotazione => {
                            const stato = normalizzaStatoPlanner(prenotazione.stato);
                            const ospite = [prenotazione.cliente_nome, prenotazione.cliente_cognome]
                                .filter(Boolean).join(' ') || 'Cliente non associato';
                            const nomeStanza = prenotazione.nome_stanza || stanza.nome_stanza;
                            const inizioPrenotazione = prenotazione.dal === data;
                            const ultimaNotte = aggiungiGiorni(prenotazione.al, -1) === data;
                            const continuaDaPrima = prenotazione.dal < dataIso(1) && data === dataIso(1);
                            const mostraNome = inizioPrenotazione || continuaDaPrima;
                            const testo = mostraNome
                                ? `<span class="planner-booking-name">${continuaDaPrima ? '← ' : ''}${escapHtml(ospite)}</span>`
                                : '<span class="planner-booking-continuation" aria-hidden="true">···</span>';
                            const etichetta = `${nomeStanza}, ${ospite}, ${stato.replace(/_/g, ' ')}, dal ${prenotazione.dal} al ${prenotazione.al}`;
                            return `<button type="button"
                                class="planner-booking planner-status-${stato.toLowerCase()}${inizioPrenotazione ? ' planner-booking-start' : ''}${ultimaNotte ? ' planner-booking-end' : ''}"
                                data-prenotazione-ids="${escapHtml(prenotazione.id)}"
                                title="${escapHtml(etichetta)}"
                                aria-label="${escapHtml(etichetta)}">
                                ${testo}
                            </button>`;
                        }).join('')}
                    </td>`;
                }).join('');

                righeDesktop.push(`<tr class="${classOggi}">
                    <th scope="row" class="planner-date-cell">
                        <strong>${giorno}</strong>
                        <span>${new Intl.DateTimeFormat('it-IT', { weekday: 'short' }).format(new Date(`${data}T12:00:00`))}</span>
                    </th>
                    ${celle}
                </tr>`);

                const prenotazioniGiorno = stanze.flatMap(stanza =>
                    (occupazioni.get(`${stanza.id}:${data}`) || []).map(prenotazione => ({ stanza, prenotazione }))
                );
                const stanzeOccupate = new Set(prenotazioniGiorno.map(item => String(item.stanza.id)));
                const stanzeLibere = stanze.filter(stanza => !stanzeOccupate.has(String(stanza.id)));
                const schedePrenotazioni = prenotazioniGiorno.map(({ stanza, prenotazione }) => {
                    const stato = normalizzaStatoPlanner(prenotazione.stato);
                    const ospite = [prenotazione.cliente_nome, prenotazione.cliente_cognome]
                        .filter(Boolean).join(' ') || 'Cliente non associato';
                    const etichetta = `${stanza.nome_stanza} · ${ospite} · ${stato.replace(/_/g, ' ')}`;
                    return `<button type="button"
                        class="planner-mobile-booking planner-status-${stato.toLowerCase()}"
                        data-prenotazione-ids="${escapHtml(prenotazione.id)}"
                        aria-label="${escapHtml(etichetta)}">
                        <span class="planner-mobile-room">${escapHtml(stanza.nome_stanza)}</span>
                        <span class="planner-mobile-guest">${escapHtml(ospite)}</span>
                        <span class="planner-mobile-status">${escapHtml(stato.replace(/_/g, ' '))}</span>
                    </button>`;
                }).join('');
                const schedeLibere = stanzeLibere.map(stanza => data < oggi
                    ? `<span class="planner-free-room">${escapHtml(stanza.nome_stanza)}</span>`
                    : `<button type="button" class="planner-free-room planner-free-room-action"
                        data-planner-new data-stanza-id="${escapHtml(stanza.id)}" data-date="${data}">
                        ${escapHtml(stanza.nome_stanza)}
                    </button>`
                ).join('');
                const dataBreve = new Intl.DateTimeFormat('it-IT', { weekday: 'short', day: 'numeric', month: 'short' })
                    .format(new Date(`${data}T12:00:00`));
                const occupazioneEtichetta = prenotazioniGiorno.length === 1
                    ? '1 occupata'
                    : `${prenotazioniGiorno.length} occupate`;
                giorniMobile.push(`<article class="planner-mobile-day${data === oggi ? ' planner-mobile-day-today' : ''}">
                    <header class="planner-mobile-day-header">
                        <strong>${escapHtml(dataBreve)}</strong>
                        <span>${occupazioneEtichetta} · ${stanzeLibere.length} libere</span>
                    </header>
                    <div class="planner-mobile-bookings">
                        ${schedePrenotazioni || '<span class="planner-mobile-no-bookings">Nessuna prenotazione</span>'}
                    </div>
                    <details class="planner-mobile-availability"${prenotazioniGiorno.length === 0 ? ' open' : ''}>
                        <summary>${stanzeLibere.length ? `${stanzeLibere.length} ${stanzeLibere.length === 1 ? 'stanza libera' : 'stanze libere'}` : 'Nessuna stanza libera'}</summary>
                        <div class="planner-mobile-free-rooms">
                            ${schedeLibere || '<span class="planner-free-room">Tutte le stanze sono occupate</span>'}
                        </div>
                    </details>
                </article>`);
            }

            calendarPlannerRows.innerHTML = righeDesktop.join('');
            calendarPlannerMobile.innerHTML = giorniMobile.join('');
        } catch (error) {
            console.error('Impossibile visualizzare il planner:', error);
            calendarPlanner.insertAdjacentHTML(
                'afterbegin',
                '<div class="alert alert-danger" role="alert">Non è stato possibile visualizzare il planner delle camere.</div>'
            );
        }
    }

    function impostaVistaCalendario(vista) {
        calendarWrapper?.classList.toggle('calendar-planner-active', vista === 'planner');
        const viste = [
            ['grid', calendarGrid, calendarGridToggle],
            ['agenda', calendarAgenda, calendarAgendaToggle],
            ['planner', calendarPlanner, calendarPlannerToggle]
        ];
        viste.forEach(([nome, elemento, pulsante]) => {
            const attiva = vista === nome;
            if (elemento) elemento.hidden = !attiva;
            pulsante?.classList.toggle('active', attiva);
            pulsante?.setAttribute('aria-pressed', String(attiva));
        });
    }

    calendarGridToggle?.addEventListener('click', () => impostaVistaCalendario('grid'));
    calendarAgendaToggle?.addEventListener('click', () => impostaVistaCalendario('agenda'));
    calendarPlannerToggle?.addEventListener('click', () => impostaVistaCalendario('planner'));
    renderPlanner();
    if (window.matchMedia('(max-width: 767.98px)').matches) {
        impostaVistaCalendario('planner');
    }

    calendarAgenda?.addEventListener('click', event => {
        const prenotazione = event.target.closest('[data-prenotazione-ids]');
        if (!prenotazione) return;

        const ids = [...new Set(prenotazione.dataset.prenotazioneIds.split(',').filter(Boolean))];
        if (ids.length) apriDettagliPrenotazioni(ids);
    });

    async function avviaPrenotazionePlanner(stanzaId, dataArrivo) {
        if (dataArrivo < (calendarPlanner?.dataset.today || '')) {
            await window.mostraMessaggio('Non è possibile creare una prenotazione con check-in nel passato.', 'warning');
            return;
        }

        const formPrenotazione = document.getElementById('formPrenotazione');
        const selectStruttura = document.getElementById('strutturaId');
        const selectStanza = document.getElementById('stanzaId');
        const dataDal = document.getElementById('dataDal');
        const dataAl = document.getElementById('dataAl');
        if (!formPrenotazione || !selectStruttura || !selectStanza || !dataDal || !dataAl) return;

        try {
            const strutture = await window.caricaListaStrutture?.();
            const struttura = strutture?.find(item =>
                item.stanze?.some(stanza => String(stanza.id) === String(stanzaId))
            );
            if (!struttura) {
                throw new Error('La stanza selezionata non è più disponibile.');
            }

            formPrenotazione.reset();
            delete formPrenotazione.dataset.editId;
            delete formPrenotazione.dataset.originalArrival;
            document.getElementById('prenotazione_id').value = '';
            document.getElementById('prenotazione_cliente_id').value = '';
            document.getElementById('infoClienteSelezionato').value = 'Nessun cliente associato';
            document.querySelector('#formPrenotazione [name="stato"]').value = 'BOZZA';
            document.getElementById('bozzaImpegnoAttivo').checked = true;
            document.getElementById('bozzaDurataOre').value = '24';
            selectStruttura.value = struttura.id;
            selectStruttura.dispatchEvent(new Event('change', { bubbles: true }));
            selectStanza.value = String(stanzaId);
            if (selectStanza.value !== String(stanzaId)) {
                throw new Error('Impossibile selezionare la stanza nel modulo prenotazione.');
            }

            dataDal.value = dataArrivo;
            dataDal.dispatchEvent(new Event('change', { bubbles: true }));
            const checkout = new Date(`${dataArrivo}T12:00:00`);
            checkout.setDate(checkout.getDate() + 1);
            dataAl.value = [
                checkout.getFullYear(),
                String(checkout.getMonth() + 1).padStart(2, '0'),
                String(checkout.getDate()).padStart(2, '0')
            ].join('-');
            dataAl.dispatchEvent(new Event('change', { bubbles: true }));

            bootstrap.Modal.getOrCreateInstance(document.getElementById('prenotazioneModal')).show();
        } catch (error) {
            console.error('Impossibile avviare la prenotazione dal planner:', error);
            await window.mostraMessaggio(error.message || 'Impossibile aprire il modulo prenotazione.', 'error');
        }
    }

    calendarPlanner?.addEventListener('click', event => {
        const cellaLibera = event.target.closest('[data-planner-new]');
        if (cellaLibera) {
            avviaPrenotazionePlanner(cellaLibera.dataset.stanzaId, cellaLibera.dataset.date);
            return;
        }

        const prenotazione = event.target.closest('[data-prenotazione-ids]');
        if (!prenotazione) return;
        const ids = [...new Set(prenotazione.dataset.prenotazioneIds.split(',').filter(Boolean))];
        if (ids.length) apriDettagliPrenotazioni(ids);
    });

    const righeCalendario = document.querySelectorAll('.calendar-table tbody tr');
    righeCalendario.forEach(riga => {
        const contienePrenotazioni = riga.querySelector('[data-prenotazione-ids]');
        if (contienePrenotazioni) {
            riga.classList.add('calendar-week-occupied');
        }
    });

    const corpoCalendario = document.querySelector('.calendar-table tbody');
    if (corpoCalendario) {
        corpoCalendario.addEventListener('click', event => {
            const giorno = event.target.closest('button.calendar-day[data-prenotazione-ids]');
            if (!giorno) return;

            const ids = [...new Set(giorno.dataset.prenotazioneIds.split(',').filter(Boolean))];
            if (!ids.length) return;

            apriDettagliPrenotazioni(ids);
        });

    }

    document.getElementById('dettaglioContenuto')?.addEventListener('click', event => {
        const pulsante = event.target.closest('[data-booking-id]');
        if (!pulsante) return;

        const selezione = prenotazioniSettimana.get(pulsante.dataset.bookingId);
        if (!selezione) {
            console.error('Prenotazione selezionata non presente nei dettagli caricati.');
            return;
        }
        selezionaPrenotazione(selezione.prenotazione, selezione.cliente);
    });

    // 2. Gestione eliminazione prenotazione
    const btnElimina = document.getElementById('btnEliminaPrenotazione');
    if (btnElimina) {
        btnElimina.addEventListener('click', async () => {
            if (!prenotazioneCorrenteId) {
                await window.mostraMessaggio('Nessuna prenotazione selezionata.', 'warning');
                return;
            }

            if (await window.chiediConferma(
                'Sei sicuro di voler eliminare questa prenotazione? L’azione è irreversibile e libererà le date nel calendario.',
                { tipo: 'error', titolo: 'Elimina prenotazione', etichettaConferma: 'Elimina' }
            )) {
                fetch('php/prenotazioni/elimina_prenotazione.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
                    },
                    body: JSON.stringify({ id: prenotazioneCorrenteId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        window.mostraMessaggio('Errore durante l’eliminazione: ' + data.message, 'error');
                    }
                })
                .catch(err => {
                    console.error('Errore:', err);
                    window.mostraMessaggio('Errore di connessione con il server.', 'error');
                });
            }
        });
    }

// 3. Gestione modifica prenotazione (Apertura modale di inserimento precompilata)
    const btnModifica = document.getElementById('btnModificaPrenotazione');
    if (btnModifica) {
        btnModifica.addEventListener('click', async () => {
            if (!datiPrenotazioneCorrente) {
                await window.mostraMessaggio('Nessuna prenotazione selezionata.', 'warning');
                return;
            }

            const selectStruttura = document.getElementById('strutturaId');
            const inputStanza = document.getElementById('stanzaId');
            try {
                if (typeof window.caricaListaStrutture !== 'function') {
                    throw new Error('Impossibile caricare le strutture.');
                }
                const strutture = await window.caricaListaStrutture();
                const strutturaId = String(datiPrenotazioneCorrente.struttura_id || '');
                const struttura = Array.isArray(strutture)
                    ? strutture.find(item => String(item.id) === strutturaId)
                    : null;
                if (!struttura || !selectStruttura || !inputStanza) {
                    throw new Error('La struttura o la stanza della prenotazione non è disponibile.');
                }

                selectStruttura.value = strutturaId;
                selectStruttura.dispatchEvent(new Event('change'));
                inputStanza.value = String(datiPrenotazioneCorrente.stanza_id || '');
                if (!inputStanza.value) {
                    throw new Error('La stanza della prenotazione non è disponibile.');
                }
            } catch (error) {
                console.error('Errore nel caricamento della struttura prenotata:', error);
                await window.mostraMessaggio(
                    error.message || 'Impossibile caricare la struttura e la stanza della prenotazione.',
                    'error'
                );
                return;
            }

            // Precompiliamo i campi del form con i dati attuali
            const inputDal = document.getElementById('dataDal');
            const inputAl = document.getElementById('dataAl');
            const inputCostoListino = document.getElementById('costoListino');
            const inputScontoPercentuale = document.getElementById('scontoPercentuale');
            const inputCosto = document.getElementById('costoTotale');
            const inputCaparra = document.getElementById('caparra');
            const inputSaldoVersato = document.getElementById('saldoVersato');
            const inputSaldo = document.getElementById('saldo');
            const inputStato = document.querySelector('#formPrenotazione [name="stato"]');
            const inputNote = document.querySelector('#formPrenotazione [name="note"]');
            const inputNumeroOspiti = document.getElementById('numeroOspiti');

            if (inputDal) inputDal.value = datiPrenotazioneCorrente.dal || datiPrenotazioneCorrente.data_arrivo || '';
            if (inputAl) inputAl.value = datiPrenotazioneCorrente.al || datiPrenotazioneCorrente.data_partenza || '';
            if (inputCostoListino) {
                inputCostoListino.value = datiPrenotazioneCorrente.costo_listino
                    ?? datiPrenotazioneCorrente.costo_totale
                    ?? datiPrenotazioneCorrente.prezzo
                    ?? 0;
            }
            if (inputScontoPercentuale) inputScontoPercentuale.value = datiPrenotazioneCorrente.sconto_percentuale ?? 0;
            if (inputCosto) inputCosto.value = datiPrenotazioneCorrente.costo_totale ?? datiPrenotazioneCorrente.prezzo ?? 0;
            if (inputCaparra) inputCaparra.value = datiPrenotazioneCorrente.caparra || 0;
            if (inputSaldoVersato) inputSaldoVersato.value = datiPrenotazioneCorrente.saldo_versato || 0;
            if (inputSaldo) inputSaldo.value = datiPrenotazioneCorrente.saldo || 0;
            if (inputStato) inputStato.value = datiPrenotazioneCorrente.stato || '';
            const bozzaImpegnoAttivo = document.getElementById('bozzaImpegnoAttivo');
            const bozzaDurataOre = document.getElementById('bozzaDurataOre');
            if (bozzaImpegnoAttivo) {
                bozzaImpegnoAttivo.checked = Boolean(datiPrenotazioneCorrente.bozza_scadenza_at);
            }
            if (bozzaDurataOre && datiPrenotazioneCorrente.bozza_scadenza_at) {
                const scadenza = new Date(datiPrenotazioneCorrente.bozza_scadenza_at.replace(' ', 'T'));
                const durataOre = (scadenza - new Date()) / 3600000;
                bozzaDurataOre.value = durataOre > 36 ? '48' : '24';
            }
            if (inputNote) inputNote.value = datiPrenotazioneCorrente.note || '';
            if (inputNumeroOspiti) inputNumeroOspiti.value = datiPrenotazioneCorrente.numero_ospiti || 1;
            window.aggiornaNottiPrenotazione?.();

            // 1. Assegniamo l'ID della prenotazione al form e all'input nascosto
            const formPrenotazione = document.getElementById('formPrenotazione');
            if (formPrenotazione) {
                formPrenotazione.dataset.editId = datiPrenotazioneCorrente.id;
                formPrenotazione.dataset.originalArrival =
                    datiPrenotazioneCorrente.dal || datiPrenotazioneCorrente.data_arrivo || '';
            }
            const inputIdPrenotazione = document.getElementById('prenotazione_id');
            if (inputIdPrenotazione) {
                inputIdPrenotazione.value = datiPrenotazioneCorrente.id;
            }

            // 2. Assegniamo l'ID del cliente al campo nascosto
            const inputClienteId = document.getElementById('prenotazione_cliente_id');
            if (inputClienteId) {
                inputClienteId.value = clienteCorrenteId || '';
            }

            // 3. Compiliamo anche il campo visibile infoClienteSelezionato con i dati del cliente corrente
            const inputInfoCliente = document.getElementById('infoClienteSelezionato');
            if (inputInfoCliente) {
                // Se è un input di testo o una select
                if (inputInfoCliente.tagName === 'INPUT' || inputInfoCliente.tagName === 'TEXTAREA') {
                    inputInfoCliente.value = clienteCorrente ? `${clienteCorrente.nome} ${clienteCorrente.cognome} - ${clienteCorrente.cellulare || ''}` : 'Cliente associato';
                } else {
                    inputInfoCliente.textContent = clienteCorrente ? `${clienteCorrente.nome} ${clienteCorrente.cognome}` : 'Cliente associato';
                }
            }

            const modalDettaglioEl = document.getElementById('dettaglioPrenotazioneModal');
            const modalDettaglio = bootstrap.Modal.getInstance(modalDettaglioEl);
            if (modalDettaglio) modalDettaglio.hide();

            // Apriamo la modale di inserimento/modifica
            const modalInserimentoEl = document.getElementById('prenotazioneModal');
            if (modalInserimentoEl) {
                const modalIns = new bootstrap.Modal(modalInserimentoEl);
                modalIns.show();
            }
        });
    }

    // 4. Gestione del cambio Mese o Anno dai selettori in alto
    const selectMese = document.getElementById('mese');
    const selectAnno = document.getElementById('anno');

    function aggiornaCalendario() {
        const mese = selectMese ? selectMese.value : '';
        const anno = selectAnno ? selectAnno.value : '';

        if (mese && anno) {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.set('mese', mese);
            urlParams.set('anno', anno);
            window.location.search = urlParams.toString();
        }
    }

    if (selectMese) {
        selectMese.addEventListener('change', aggiornaCalendario);
    }

    if (selectAnno) {
        selectAnno.addEventListener('change', aggiornaCalendario);
    }
});