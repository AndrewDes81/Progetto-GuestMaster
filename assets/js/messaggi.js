(() => {
    const dialogElement = document.getElementById('messaggioDialog');
    const titoloElement = document.getElementById('messaggioTitolo');
    const testoElement = document.getElementById('messaggioTesto');
    const iconaElement = document.getElementById('messaggioIcona');
    const annullaButton = document.getElementById('messaggioAnnulla');
    const confermaButton = document.getElementById('messaggioConferma');
    const chiudiButton = document.getElementById('messaggioChiudi');

    if (!dialogElement || !titoloElement || !testoElement || !iconaElement || !annullaButton || !confermaButton || !chiudiButton) {
        throw new Error('Il componente dei messaggi non è disponibile.');
    }
    if (typeof dialogElement.showModal !== 'function') {
        throw new Error('Il browser non supporta i messaggi di dialogo personalizzati.');
    }

    const tipiMessaggio = {
        success: { titolo: 'Operazione completata', icona: 'bi-check-circle-fill' },
        error: { titolo: 'Si è verificato un problema', icona: 'bi-x-circle-fill' },
        warning: { titolo: 'Attenzione', icona: 'bi-exclamation-triangle-fill' },
        info: { titolo: 'Informazione', icona: 'bi-info-circle-fill' }
    };

    let codaDialoghi = Promise.resolve();
    let risolviDialogo = null;
    let elementoPrecedentementeAttivo = null;

    dialogElement.addEventListener('close', () => {
        if (risolviDialogo) {
            const risolvi = risolviDialogo;
            risolviDialogo = null;
            risolvi(dialogElement.returnValue === 'confirm');
        }
        if (elementoPrecedentementeAttivo?.isConnected) elementoPrecedentementeAttivo.focus();
    });

    confermaButton.addEventListener('click', () => {
        dialogElement.close('confirm');
    });

    annullaButton.addEventListener('click', () => {
        dialogElement.close('cancel');
    });

    chiudiButton.addEventListener('click', () => {
        dialogElement.close('cancel');
    });

    dialogElement.addEventListener('click', event => {
        if (event.target === dialogElement) dialogElement.close('cancel');
    });

    function apriDialogo(messaggio, opzioni) {
        const dialogo = codaDialoghi.then(() => new Promise(resolve => {
            const tipo = tipiMessaggio[opzioni.tipo] ? opzioni.tipo : 'info';
            const configurazione = tipiMessaggio[tipo];

            titoloElement.textContent = opzioni.titolo || configurazione.titolo;
            testoElement.textContent = String(messaggio ?? '');
            iconaElement.className = `messaggio-icon mx-auto mb-3 messaggio-icon-${tipo}`;
            const icona = document.createElement('i');
            icona.className = `bi ${configurazione.icona}`;
            iconaElement.replaceChildren(icona);
            dialogElement.dataset.tipo = tipo;
            annullaButton.hidden = !opzioni.conferma;
            confermaButton.textContent = opzioni.etichettaConferma || 'OK';
            confermaButton.className = `btn px-4 ${tipo === 'error' ? 'btn-danger' : 'btn-primary'}`;
            dialogElement.returnValue = '';
            risolviDialogo = resolve;
            elementoPrecedentementeAttivo = document.activeElement;
            dialogElement.showModal();
            confermaButton.focus();
        }));

        codaDialoghi = dialogo.then(() => undefined, () => undefined);
        return dialogo;
    }

    window.mostraMessaggio = (messaggio, tipo = 'info') => apriDialogo(messaggio, { tipo, conferma: false });
    window.chiediConferma = (messaggio, opzioni = {}) => apriDialogo(messaggio, {
        tipo: opzioni.tipo || 'warning',
        titolo: opzioni.titolo || 'Confermi l’operazione?',
        conferma: true,
        etichettaConferma: opzioni.etichettaConferma || 'Conferma'
    });
})();
