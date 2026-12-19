document.addEventListener('DOMContentLoaded', () => {
    // 1. Collegamento esatto agli ID presenti in modal_prenotazione.php
    const stanzaSelect = document.getElementById('stanzaId');
    const dataArrivoInput = document.getElementById('dataDal');
    const dataPartenzaInput = document.getElementById('dataAl');
    const costoListinoInput = document.getElementById('costoListino');
    const scontoPercentualeInput = document.getElementById('scontoPercentuale');
    const costoTotaleInput = document.getElementById('costoTotale');
    const caparraInput = document.getElementById('caparra');
    const saldoVersatoInput = document.getElementById('saldoVersato');
    const saldoInput = document.getElementById('saldo');
    const numNottiDisplay = document.getElementById('numNottiDisplay');
    const statoInput = document.querySelector('#formPrenotazione [name="stato"]');
    const bozzaImpegno = document.getElementById('bozzaImpegno');
    const bozzaImpegnoAttivo = document.getElementById('bozzaImpegnoAttivo');
    const bozzaDurata = document.getElementById('bozzaDurata');
    const bozzaDurataOre = document.getElementById('bozzaDurataOre');

    function aggiornaVisualizzazioneBozza() {
        if (!bozzaImpegno) return;
        const isBozza = statoInput?.value === 'BOZZA';
        bozzaImpegno.classList.toggle('d-none', !isBozza);
        if (bozzaDurata && bozzaImpegnoAttivo) {
            bozzaDurata.classList.toggle('d-none', !bozzaImpegnoAttivo.checked);
        }
    }

    bozzaImpegnoAttivo?.addEventListener('change', aggiornaVisualizzazioneBozza);
    document.querySelectorAll('#prenotazioneModal [data-bs-toggle="tooltip"]').forEach(elemento => {
        if (window.bootstrap?.Tooltip) bootstrap.Tooltip.getOrCreateInstance(elemento);
    });

    function aggiornaStatoPrenotazione() {
        if (!statoInput) return;
        if (['CONCLUSA', 'ANNULLATA'].includes(statoInput.value)) return;

        const totale = Math.round((parseFloat(costoTotaleInput?.value) || 0) * 100);
        const caparra = Math.round((parseFloat(caparraInput?.value) || 0) * 100);
        const saldoVersato = Math.round((parseFloat(saldoVersatoInput?.value) || 0) * 100);
        const importoPagato = caparra + saldoVersato;

        if (statoInput.value === 'BOZZA' && importoPagato === 0) {
            aggiornaVisualizzazioneBozza();
            return;
        }

        statoInput.value = totale > 0 && importoPagato >= totale
            ? 'SALDO_PAGATO'
            : importoPagato > 0
                ? 'CAPARRA_VERSATA'
                : 'PRENOTATA';
        aggiornaVisualizzazioneBozza();
    }

    window.aggiornaNottiPrenotazione = function () {
        if (!dataArrivoInput || !dataPartenzaInput) return 0;

        const arrivo = new Date(dataArrivoInput.value);
        const partenza = new Date(dataPartenzaInput.value);
        const diffNotti = Math.ceil((partenza - arrivo) / (1000 * 60 * 60 * 24));
        const notti = Number.isFinite(diffNotti) && diffNotti > 0 ? diffNotti : 0;

        if (numNottiDisplay) {
            numNottiDisplay.value = notti;
        }

        return notti;
    };

    function aggiornaLimiteCheckOut() {
        if (!dataArrivoInput || !dataPartenzaInput) return;
        const oggi = new Date();
        const oggiIso = [
            oggi.getFullYear(),
            String(oggi.getMonth() + 1).padStart(2, '0'),
            String(oggi.getDate()).padStart(2, '0')
        ].join('-');
        const dataArrivoOriginale = formPrenotazione?.dataset.originalArrival || '';
        dataArrivoInput.min = dataArrivoOriginale && dataArrivoOriginale < oggiIso
            ? dataArrivoOriginale
            : oggiIso;
        if (!dataArrivoInput.value) {
            dataPartenzaInput.min = dataArrivoInput.min;
            return;
        }

        const [anno, mese, giorno] = dataArrivoInput.value.split('-').map(Number);
        const primoCheckOut = new Date(anno, mese - 1, giorno + 1);
        const minimo = [
            primoCheckOut.getFullYear(),
            String(primoCheckOut.getMonth() + 1).padStart(2, '0'),
            String(primoCheckOut.getDate()).padStart(2, '0')
        ].join('-');
        dataPartenzaInput.min = minimo;

        if (dataPartenzaInput.value && dataPartenzaInput.value < minimo) {
            dataPartenzaInput.value = '';
        }
    }

    function calcolaTotaleScontato() {
        if (!costoListinoInput || !scontoPercentualeInput || !costoTotaleInput) return;

        const prezzoListinoCentesimi = Math.round((parseFloat(costoListinoInput.value) || 0) * 100);
        const sconto = scontoPercentualeInput.value === '' ? 0 : parseFloat(scontoPercentualeInput.value);
        if (!Number.isFinite(sconto) || sconto < 0 || sconto > 100) {
            costoTotaleInput.value = '';
            calcolaSaldo();
            return;
        }

        const scontoPuntiBase = Math.round(sconto * 100);
        const totaleScontatoCentesimi = Math.round(prezzoListinoCentesimi * (10000 - scontoPuntiBase) / 10000);
        costoTotaleInput.value = (totaleScontatoCentesimi / 100).toFixed(2);
        calcolaSaldo();
    }

    // Calcola il prezzo di listino in base alle notti e applica lo sconto.
    function calcolaCostoTotale() {
        if (!stanzaSelect || !dataArrivoInput || !dataPartenzaInput || !costoListinoInput) return;

        const stanzaId = stanzaSelect.value;
        const arrivoVal = dataArrivoInput.value;
        const partenzaVal = dataPartenzaInput.value;
        const diffNotti = window.aggiornaNottiPrenotazione();

        if (stanzaId && arrivoVal && partenzaVal && diffNotti > 0) {
            let prezzoNotte = 0;

            if (Array.isArray(window.struttureData)) {
                for (const struttura of window.struttureData) {
                    if (struttura.stanze) {
                        const stanzaTrovata = struttura.stanze.find(s => s.id == stanzaId);
                        if (stanzaTrovata) {
                            prezzoNotte = parseFloat(stanzaTrovata.prezzo_notte_base) || 0;
                            break;
                        }
                    }
                }
            }

            if (prezzoNotte === 0 && stanzaSelect.selectedIndex >= 0) {
                const selectedOption = stanzaSelect.options[stanzaSelect.selectedIndex];
                prezzoNotte = parseFloat(selectedOption.getAttribute('data-prezzo')) || 0;
            }

            const prezzoListino = diffNotti * prezzoNotte;
            costoListinoInput.value = prezzoListino.toFixed(2);
        } else {
            costoListinoInput.value = '0.00';
        }

        calcolaTotaleScontato();
    }

    // Calcolo automatico del saldo
    function calcolaSaldo() {
        if (!costoTotaleInput || !caparraInput || !saldoVersatoInput || !saldoInput) return;
        const totale = parseFloat(costoTotaleInput.value) || 0;
        const caparra = parseFloat(caparraInput.value) || 0;
        const saldoVersato = parseFloat(saldoVersatoInput.value) || 0;
        let saldo = totale - caparra - saldoVersato;
        if (saldo < 0) saldo = 0;
        saldoInput.value = saldo.toFixed(2);
        aggiornaStatoPrenotazione();
    }

    async function verificaStatoPagamento() {
        if (!costoTotaleInput || !caparraInput || !saldoVersatoInput) return true;

        const totale = Math.round((parseFloat(costoTotaleInput.value) || 0) * 100);
        const caparra = Math.round((parseFloat(caparraInput.value) || 0) * 100);
        const saldoVersato = Math.round((parseFloat(saldoVersatoInput.value) || 0) * 100);
        aggiornaStatoPrenotazione();
        const stato = statoInput?.value;

        if (caparra + saldoVersato > totale) {
            await window.mostraMessaggio('Caparra e saldo versato non possono superare il costo totale.', 'warning');
            return false;
        }

        if (stato === 'CONCLUSA') {
            if (caparra + saldoVersato < totale) {
                await window.mostraMessaggio('Per impostare questo stato devi registrare il pagamento completo.', 'warning');
                return false;
            }
            const oggi = new Date();
            const dataOggi = [
                oggi.getFullYear(),
                String(oggi.getMonth() + 1).padStart(2, '0'),
                String(oggi.getDate()).padStart(2, '0')
            ].join('-');
            if (!dataPartenzaInput || dataPartenzaInput.value >= dataOggi) {
                await window.mostraMessaggio('La prenotazione può essere conclusa solo dopo la data di check-out.', 'warning');
                return false;
            }
        }

        return true;
    }

    // Registrazione degli eventi di ascolto sui campi corretti
    if (stanzaSelect) stanzaSelect.addEventListener('change', calcolaCostoTotale);
    if (dataArrivoInput) {
        dataArrivoInput.addEventListener('change', () => {
            aggiornaLimiteCheckOut();
            if (dataPartenzaInput) dataPartenzaInput.value = '';
            calcolaCostoTotale();
        });
    }
    if (dataPartenzaInput) dataPartenzaInput.addEventListener('change', calcolaCostoTotale);
    document.getElementById('prenotazioneModal')?.addEventListener('show.bs.modal', () => {
        aggiornaLimiteCheckOut();
        window.aggiornaNottiPrenotazione();
        aggiornaStatoPrenotazione();
        aggiornaVisualizzazioneBozza();
    });

    costoListinoInput?.addEventListener('input', calcolaTotaleScontato);
    scontoPercentualeInput?.addEventListener('input', calcolaTotaleScontato);
    if (caparraInput) {
        caparraInput.addEventListener('input', () => {
            calcolaSaldo();
            aggiornaStatoPrenotazione();
        });
        saldoVersatoInput?.addEventListener('input', () => {
            calcolaSaldo();
            aggiornaStatoPrenotazione();
        });
    }
    scontoPercentualeInput?.addEventListener('input', aggiornaStatoPrenotazione);
    costoTotaleInput?.addEventListener('input', aggiornaStatoPrenotazione);
    statoInput?.addEventListener('change', () => {
        if (!['CONCLUSA', 'ANNULLATA'].includes(statoInput.value)) {
            aggiornaStatoPrenotazione();
        }
        aggiornaVisualizzazioneBozza();
    });

    // Gestione invio form di prenotazione
    const formPrenotazione = document.getElementById('formPrenotazione');
    if (!formPrenotazione) return;

    window.resetFormPrenotazione = function () {
        formPrenotazione.reset();
        delete formPrenotazione.dataset.editId;
        delete formPrenotazione.dataset.originalArrival;

        const strutturaInput = document.getElementById('strutturaId');
        if (strutturaInput) {
            strutturaInput.value = '';
            strutturaInput.dispatchEvent(new Event('change', { bubbles: true }));
        }

        const clienteId = document.getElementById('prenotazione_cliente_id');
        if (clienteId) clienteId.value = '';
        const infoCliente = document.getElementById('infoClienteSelezionato');
        if (infoCliente) infoCliente.value = 'Nessun cliente associato';
        const prenotazioneId = document.getElementById('prenotazione_id');
        if (prenotazioneId) prenotazioneId.value = '';
        if (bozzaImpegnoAttivo) bozzaImpegnoAttivo.checked = true;
        if (bozzaDurataOre) bozzaDurataOre.value = '24';

        aggiornaLimiteCheckOut();
        window.aggiornaNottiPrenotazione();
        calcolaCostoTotale();
        aggiornaVisualizzazioneBozza();
    };

    async function apriFormClientePrenotazione(clienteId, messaggio, campiMancanti = []) {
        const formCliente = document.getElementById('formCliente');
        const modalClienteEl = document.getElementById('clienteModal');
        if (!formCliente || !modalClienteEl) return;

        formCliente.reset();
        formCliente.setAttribute('data-provenienza', 'prenotazione');
        const infoAnagrafica = document.getElementById('infoAnagraficaPrenotazione');
        if (infoAnagrafica) infoAnagrafica.classList.remove('d-none');
        const clienteIdModale = document.getElementById('clienteIdModale');
        if (clienteIdModale) clienteIdModale.value = clienteId || '';

        if (clienteId) {
            try {
                const response = await fetch(`php/clienti/get_cliente.php?id=${encodeURIComponent(clienteId)}`);
                const cliente = await response.json();
                if (!cliente.error) {
                    const campi = {
                        nome: cliente.nome,
                        cognome: cliente.cognome,
                        codice_fiscale: cliente.codice_fiscale,
                        sesso: cliente.sesso,
                        data_nascita: cliente.data_nascita,
                        luogo_nascita: cliente.luogo_nascita,
                        provincia_nascita: cliente.provincia_nascita,
                        tipo_documento: cliente.tipo_documento,
                        numero_documento: cliente.numero_documento,
                        rilasciato_da: cliente.rilasciato_da,
                        data_scadenza: cliente.data_scadenza,
                        email: cliente.email,
                        cellulare: cliente.cellulare,
                        indirizzo: cliente.indirizzo,
                        citta: cliente.citta,
                        provincia_residenza: cliente.provincia_residenza,
                        note: cliente.note
                    };
                    Object.entries(campi).forEach(([id, valore]) => {
                        const campo = document.getElementById(id);
                        if (campo) campo.value = valore || '';
                    });
                }
            } catch (error) {
                console.error('Impossibile caricare i dati del cliente:', error);
            }
        }

        const esitoCliente = document.getElementById('esitoCliente');
        if (esitoCliente) {
            const elenco = campiMancanti.length
                ? `<div class="mt-1"><strong>Dati da completare:</strong> ${campiMancanti.join(', ')}</div>`
                : '';
            esitoCliente.innerHTML =
                `<div class="alert alert-warning py-2 mb-2">${messaggio || 'Completa i dati anagrafici del cliente.'}${elenco}</div>`;
        }

        bootstrap.Modal.getOrCreateInstance(modalClienteEl).show();
    }

    formPrenotazione.addEventListener('submit', async function (e) {
        e.preventDefault();
        const oggi = new Date();
        const oggiIso = [
            oggi.getFullYear(),
            String(oggi.getMonth() + 1).padStart(2, '0'),
            String(oggi.getDate()).padStart(2, '0')
        ].join('-');
        if (dataArrivoInput?.value < oggiIso
            && dataArrivoInput.value !== this.dataset.originalArrival) {
            await window.mostraMessaggio('La data di check-in non può essere nel passato.', 'warning');
            dataArrivoInput.focus();
            return;
        }
        const stato = statoInput?.value;
        const clienteId = document.getElementById('prenotazione_cliente_id')?.value;
        if (stato === 'SALDO_PAGATO' && !clienteId) {
            await apriFormClientePrenotazione(
                null,
                'Seleziona o registra un cliente prima di confermare la prenotazione.'
            );
            return;
        }
        if (!(await verificaStatoPagamento())) return;
        if (!window.impostaStatoInvioForm(this, true)) return;

        try {
            const formData = new FormData(this);
            const editId = this.dataset.editId;
            let url = 'php/prenotazioni/salva_prenotazione.php';

            if (editId) {
                url = 'php/prenotazioni/modifica_prenotazione.php';
                formData.append('id', editId);
            }

            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                if (document.activeElement) {
                    document.activeElement.blur();
                }

                const modalElement = document.getElementById('prenotazioneModal');
                if (modalElement) {
                    const modal = bootstrap.Modal.getInstance(modalElement) || bootstrap.Modal.getOrCreateInstance(modalElement);
                    modal.hide();
                }

                this.reset();
                delete this.dataset.editId;
                delete this.dataset.originalArrival;

                setTimeout(() => {
                    document.body.classList.remove('modal-open');
                    document.body.style.overflow = '';
                    document.body.style.paddingRight = '';
                    
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    backdrops.forEach(backdrop => backdrop.remove());
                }, 200);

                await window.mostraMessaggio(
                    editId ? 'Prenotazione modificata con successo!' : 'Prenotazione salvata con successo!',
                    'success'
                );
                location.reload();

            } else {
                if (result.error_code === 'ANAGRAFICA_INCOMPLETA') {
                    await apriFormClientePrenotazione(
                        result.cliente_id,
                        result.message || 'Completa i dati anagrafici del cliente.',
                        result.campi_mancanti || []
                    );
                } else {
                    await window.mostraMessaggio(
                        result.message || result.error || 'Errore durante il salvataggio della prenotazione.',
                        'error'
                    );
                }
            }

        } catch (error) {
            console.error('Errore di rete:', error);
            await window.mostraMessaggio('Si è verificato un errore imprevisto durante il salvataggio.', 'error');
        } finally {
            window.impostaStatoInvioForm(this, false);
        }
    });
});