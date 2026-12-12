let ospitiCaricati = [];
let richiestaOspiti = 0;

document.addEventListener('DOMContentLoaded', function () {
    const modalOspiti = document.getElementById('gestioneOspitiModal');

    if (modalOspiti) {
        modalOspiti.addEventListener('show.bs.modal', function () {
            caricaOspiti();
        });
    }

    const cercaInput = document.getElementById('cercaOspiteInput');
    if (cercaInput) {
        cercaInput.addEventListener('input', function () {
            mostraOspitiFiltrati();
        });
    }

    const tbody = document.getElementById('tabellaOspitiBody');
    if (tbody) {
        tbody.addEventListener('click', event => {
            const pulsante = event.target.closest('[data-ospite-action]');
            if (!pulsante) return;

            const id = Number(pulsante.dataset.ospiteId);
            if (!Number.isSafeInteger(id) || id <= 0) return;

            if (pulsante.dataset.ospiteAction === 'modifica') {
                apriModificaOspite(id);
            } else if (pulsante.dataset.ospiteAction === 'elimina') {
                eliminaOspite(id);
            }
        });
    }
});

function normalizzaTesto(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('it')
        .trim();
}

function mostraStatoOspiti(messaggio, classe = 'text-muted') {
    const tbody = document.getElementById('tabellaOspitiBody');
    if (!tbody) return;

    const riga = document.createElement('tr');
    const cella = document.createElement('td');
    cella.colSpan = 5;
    cella.className = `text-center ${classe} py-4`;
    cella.textContent = messaggio;
    riga.appendChild(cella);
    tbody.replaceChildren(riga);
}

function mostraOspitiFiltrati() {
    const tbody = document.getElementById('tabellaOspitiBody');
    if (!tbody) return;

    const filtro = normalizzaTesto(document.getElementById('cercaOspiteInput')?.value || '');
    const ospitiFiltrati = ospitiCaricati.filter(ospite => {
        const testo = normalizzaTesto([
            ospite.nome,
            ospite.cognome,
            ospite.email,
            ospite.cellulare,
            ospite.codice_fiscale
        ].join(' '));
        return testo.includes(filtro);
    });

    if (ospitiFiltrati.length === 0) {
        mostraStatoOspiti(
            ospitiCaricati.length === 0 ? 'Nessun ospite trovato.' : 'Nessun ospite corrisponde alla ricerca.'
        );
        return;
    }

    tbody.replaceChildren();
    ospitiFiltrati.forEach(ospite => {
        const riga = document.createElement('tr');
        const aggiungiCella = (etichetta, valore) => {
            const cella = document.createElement('td');
            cella.dataset.label = etichetta;
            cella.textContent = valore || '-';
            riga.appendChild(cella);
        };

        aggiungiCella('Nome', ospite.nome);
        aggiungiCella('Cognome', ospite.cognome);
        aggiungiCella('Email', ospite.email);
        aggiungiCella('Telefono', ospite.cellulare);

        const cellaAzioni = document.createElement('td');
        cellaAzioni.className = 'text-end ospiti-actions';
        cellaAzioni.dataset.label = 'Azioni';
        [
            { action: 'modifica', label: 'Modifica', icon: 'bi-pencil', style: 'primary' },
            { action: 'elimina', label: 'Elimina', icon: 'bi-trash', style: 'danger' }
        ].forEach(({ action, label, icon, style }) => {
            const pulsante = document.createElement('button');
            pulsante.type = 'button';
            pulsante.className = `btn btn-sm btn-outline-${style} me-1`;
            pulsante.dataset.ospiteAction = action;
            pulsante.dataset.ospiteId = ospite.id;
            pulsante.setAttribute('aria-label', `${label} ${ospite.nome || ''} ${ospite.cognome || ''}`.trim());
            pulsante.title = label;

            const icona = document.createElement('i');
            icona.className = `bi ${icon}`;
            pulsante.appendChild(icona);
            cellaAzioni.appendChild(pulsante);
        });
        riga.appendChild(cellaAzioni);
        tbody.appendChild(riga);
    });
}

async function caricaOspiti() {
    const richiestaCorrente = ++richiestaOspiti;
    mostraStatoOspiti('Caricamento ospiti in corso...');

    try {
        const response = await fetch('php/clienti/get_ospiti.php');
        if (!response.ok) {
            throw new Error(`Errore HTTP ${response.status}`);
        }

        const data = await response.json();
        if (!Array.isArray(data)) {
            throw new Error(data.errore || 'Risposta non valida dal server.');
        }
        if (richiestaCorrente !== richiestaOspiti) return;

        ospitiCaricati = data;
        mostraOspitiFiltrati();
    } catch (error) {
        if (richiestaCorrente !== richiestaOspiti) return;
        console.error('Errore nel caricamento degli ospiti:', error);
        mostraStatoOspiti('Errore durante il caricamento dei dati. Riprova.', 'text-danger');
    }
}

// Funzione per l'eliminazione dell'ospite con chiamata asincrona al backend
async function eliminaOspite(id) {
    if (!(await window.chiediConferma(
        'Sei sicuro di voler eliminare definitivamente questo ospite?',
        { tipo: 'error', titolo: 'Elimina ospite', etichettaConferma: 'Elimina' }
    ))) {
        return;
    }

    try {
        const response = await fetch('php/clienti/elimina_ospite.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            body: JSON.stringify({ id: id })
        });

        const result = await response.json();

        if (result.success) {
            // Ricarica la lista degli ospiti all'interno della modale
            caricaOspiti();
        } else {
            await window.mostraMessaggio(result.error || 'Errore durante l’eliminazione dell’ospite.', 'error');
        }
    } catch (error) {
        console.error('Errore di rete:', error);
        await window.mostraMessaggio('Si è verificato un errore di connessione durante l’eliminazione.', 'error');
    }
}

// Funzione per la modifica dell'ospite
async function apriModificaOspite(id) {
    try {
        const response = await fetch(`php/clienti/get_cliente.php?id=${id}`);
        const cliente = await response.json();

        if (cliente.error) {
            await window.mostraMessaggio(cliente.error, 'error');
            return;
        }

        // Impostiamo un attributo sul form per indicare che siamo in modifica (provenienza ospiti)
        const form = document.getElementById('formCliente');
        if (form) {
            form.setAttribute('data-provenienza', 'ospiti');
        }

        // Valorizziamo l'ID nascosto per la modifica
        const hiddenId = document.getElementById('clienteIdModale');
        if (hiddenId) hiddenId.value = cliente.id || '';

        // Popoliamo tutti i campi...
        const setFieldValue = (fieldId, value) => {
            const el = document.getElementById(fieldId);
            if (el) el.value = value || '';
        };

        setFieldValue('nome', cliente.nome);
        setFieldValue('cognome', cliente.cognome);
        setFieldValue('codice_fiscale', cliente.codice_fiscale);
        setFieldValue('sesso', cliente.sesso);
        setFieldValue('data_nascita', cliente.data_nascita);
        setFieldValue('luogo_nascita', cliente.luogo_nascita);
        setFieldValue('provincia_nascita', cliente.provincia_nascita);
        setFieldValue('tipo_documento', cliente.tipo_documento);
        setFieldValue('numero_documento', cliente.numero_documento);
        setFieldValue('rilasciato_da', cliente.rilasciato_da);
        setFieldValue('data_scadenza', cliente.data_scadenza);
        setFieldValue('email', cliente.email);
        setFieldValue('cellulare', cliente.cellulare);
        setFieldValue('indirizzo', cliente.indirizzo);
        setFieldValue('citta', cliente.citta);
        setFieldValue('provincia_residenza', cliente.provincia_residenza);
        setFieldValue('note', cliente.note);

        // Apriamo la modale del cliente
        const modalEl = document.getElementById('clienteModal');
        if (modalEl) {
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
        }

    } catch (error) {
        console.error('Errore nel recupero dei dati del cliente:', error);
        await window.mostraMessaggio('Impossibile caricare i dati del cliente per la modifica.', 'error');
    }
}