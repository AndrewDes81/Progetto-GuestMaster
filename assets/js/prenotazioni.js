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

    function aggiornaStatoCaparra() {
        if (caparraInput && statoInput
            && (parseFloat(caparraInput.value) || 0) > 0
            && statoInput.value === 'PRENOTATA') {
            statoInput.value = 'CAPARRA_VERSATA';
        }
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
        if (!dataArrivoInput.value) {
            dataPartenzaInput.removeAttribute('min');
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
    }

    async function verificaStatoPagamento() {
        if (!costoTotaleInput || !caparraInput || !saldoVersatoInput) return true;

        const totale = Math.round((parseFloat(costoTotaleInput.value) || 0) * 100);
        const caparra = Math.round((parseFloat(caparraInput.value) || 0) * 100);
        const saldoVersato = Math.round((parseFloat(saldoVersatoInput.value) || 0) * 100);
        aggiornaStatoCaparra();
        const stato = statoInput?.value;

        if (caparra + saldoVersato > totale) {
            await window.mostraMessaggio('Caparra e saldo versato non possono superare il costo totale.', 'warning');
            return false;
        }

        if (['SALDO_PAGATO', 'CONCLUSA'].includes(stato) && caparra + saldoVersato < totale) {
            await window.mostraMessaggio('Per impostare questo stato devi registrare il pagamento completo.', 'warning');
            return false;
        }

        if (stato === 'CONCLUSA') {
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
        aggiornaStatoCaparra();
    });

    costoListinoInput?.addEventListener('input', calcolaTotaleScontato);
    scontoPercentualeInput?.addEventListener('input', calcolaTotaleScontato);
    if (caparraInput) {
        caparraInput.addEventListener('input', () => {
            calcolaSaldo();
            aggiornaStatoCaparra();
        });
        saldoVersatoInput?.addEventListener('input', calcolaSaldo);
    }
    statoInput?.addEventListener('change', aggiornaStatoCaparra);

    // Gestione invio form di prenotazione
    const formPrenotazione = document.getElementById('formPrenotazione');
    if (!formPrenotazione) return;

    formPrenotazione.addEventListener('submit', async function (e) {
        e.preventDefault();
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
                await window.mostraMessaggio(
                    result.message || result.error || 'Errore durante il salvataggio della prenotazione.',
                    'error'
                );
            }

        } catch (error) {
            console.error('Errore di rete:', error);
            await window.mostraMessaggio('Si è verificato un errore imprevisto durante il salvataggio.', 'error');
        } finally {
            window.impostaStatoInvioForm(this, false);
        }
    });
});