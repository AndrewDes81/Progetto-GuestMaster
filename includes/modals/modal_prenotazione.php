<?php
require_once __DIR__ . '/../../php/config/auth.php';
$utenteModalPrenotazione = guestmaster_require_api_user();
$isAmministratorePrenotazione = $utenteModalPrenotazione
    && $utenteModalPrenotazione['ruolo'] === 'amministratore';
?>
<div class="modal fade" id="prenotazioneModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Nuova Prenotazione</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"></button>
            </div>
            
            <form id="formPrenotazione">
                <div class="modal-body">
                    <!-- Campo nascosto per l'ID della prenotazione (necessario per la modifica) -->
                    <input type="hidden" name="id" id="prenotazione_id">
                    <!-- Campo nascosto per associare l'ID del cliente -->
                    <input type="hidden" name="cliente_id" id="prenotazione_cliente_id">

                    <div class="mb-3">
                        <label class="form-label text-muted">Cliente Associato</label>
                        <input type="text" id="infoClienteSelezionato" class="form-control" readonly value="Nessun cliente associato">
                    </div>

                    <!-- Selezione Struttura e Stanza (Relazioni DB) -->
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Struttura</label>
                            <select name="struttura_id" id="strutturaId" class="form-select" required>
                                <option value="">Seleziona struttura...</option>
                                <!-- Popola qui le opzioni delle strutture da database o via JS -->
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Stanza / Appartamento</label>
                            <select name="stanza_id" id="stanzaId" class="form-select">
                                <option value="">Seleziona stanza...</option>
                                <!-- Popola qui le opzioni delle stanze da database o via JS -->
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Dal (Check-in)</label>
                            <input type="date" name="data_arrivo" id="dataDal" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Al (Check-out)</label>
                            <input type="date" name="data_partenza" id="dataAl" class="form-control" required>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Notti</label>
                            <input type="text" id="numNottiDisplay" class="form-control bg-light text-center fw-bold" value="0" readonly>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-6 col-md-3 mb-3">
                            <label class="form-label">N. Ospiti</label>
                            <input type="number" name="numero_ospiti" id="numeroOspiti" class="form-control" value="1" min="1" required>
                        </div>
                        <?php if ($isAmministratorePrenotazione): ?>
                        <div class="col-6 col-md-3 mb-3">
                            <label class="form-label">Prezzo listino (€)</label>
                            <input type="number" step="0.01" min="0" name="prezzo_listino" id="costoListino" class="form-control" value="0.00" required>
                        </div>
                        <div class="col-6 col-md-3 mb-3">
                            <label class="form-label">Sconto (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="sconto_percentuale" id="scontoPercentuale" class="form-control" value="0" required>
                            <div class="form-text">0–100%; inserisci 10 per il 10%.</div>
                        </div>
                        <div class="col-6 col-md-3 mb-3">
                            <label class="form-label">Totale scontato (€)</label>
                            <input type="number" step="0.01" min="0" name="prezzo_totale" id="costoTotale" class="form-control bg-light" value="0.00" readonly>
                        </div>
                        <div class="col-6 col-md-4 mb-3">
                            <label class="form-label">Caparra (€)</label>
                            <input type="number" step="0.01" min="0" name="caparra" id="caparra" class="form-control" value="0.00">
                        </div>
                        <div class="col-6 col-md-4 mb-3">
                            <label class="form-label">Saldo versato (€)</label>
                            <input type="number" step="0.01" min="0" name="saldo_versato" id="saldoVersato" class="form-control" value="0.00">
                            <div class="form-text">Importo totale già incassato oltre alla caparra.</div>
                        </div>
                        <div class="col-6 col-md-4 mb-3">
                            <label class="form-label">Saldo residuo (€)</label>
                            <input type="number" step="0.01" name="saldo" id="saldo" class="form-control" readonly>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="row align-items-end mb-3 g-2">
                        <div class="col-sm-5 col-md-4">
                            <label for="statoPrenotazione" class="form-label mb-1">
                                Stato
                                <i class="bi bi-info-circle text-primary ms-1"
                                   tabindex="0"
                                   data-bs-toggle="tooltip"
                                   data-bs-placement="top"
                                   title="Gli stati di pagamento sono automatici: nessun pagamento = Prenotata; caparra = Caparra Versata; saldo residuo a zero = Saldo Pagato. Bozza, Conclusa e Annullata sono manuali."></i>
                            </label>
                            <select name="stato" id="statoPrenotazione" class="form-select form-select-sm" required>
                                <option value="BOZZA" selected>Bozza</option>
                                <option value="CONFERMATA">Confermata</option>
                                <option value="CAPARRA_VERSATA">Caparra Versata</option>
                                <option value="SALDO_PAGATO">Saldo Pagato</option>
                                <option value="CONCLUSA">Conclusa</option>
                                <option value="ANNULLATA">Annullata</option>
                            </select>
                        </div>
                        <div id="bozzaImpegno" class="col-sm-7 col-md-8 d-none">
                            <div class="row align-items-center g-2">
                                <div class="col-lg-7">
                                    <div class="form-check mb-0">
                                        <input type="checkbox" name="bozza_impegno" id="bozzaImpegnoAttivo" class="form-check-input" value="1" checked>
                                        <label class="form-check-label" for="bozzaImpegnoAttivo">
                                            Impegna la stanza
                                        </label>
                                        <i class="bi bi-info-circle text-primary ms-1"
                                           tabindex="0"
                                           data-bs-toggle="tooltip"
                                           data-bs-placement="top"
                                           title="La stanza resta bloccata per il periodo selezionato. Alla scadenza la bozza non impedisce più una nuova prenotazione."></i>
                                    </div>
                                </div>
                                <div id="bozzaDurata" class="col-lg-5">
                                    <label for="bozzaDurataOre" class="visually-hidden">Durata dell’impegno</label>
                                    <select name="bozza_durata_ore" id="bozzaDurataOre" class="form-select form-select-sm">
                                        <option value="24" selected>24 ore</option>
                                        <option value="48">48 ore</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Note</label>
                        <textarea name="note" class="form-control" rows="3" placeholder="Eventuali richieste o note..."></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Chiudi</button>
                    <button type="submit" class="btn btn-primary">Salva Prenotazione</button>
                </div>
            </form>
        </div>
    </div>
</div>