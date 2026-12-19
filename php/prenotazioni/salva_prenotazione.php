<?php
// php/salva_prenotazione.php
header('Content-Type: application/json');

// Includiamo la connessione al database in modo assoluto
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/regole_pagamento.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);
guestmaster_require_csrf();

try {
    // Supporto sia per FormData ($_POST) che per richieste JSON pure
    $input = $_POST;
    if (empty($input)) {
        $json = file_get_contents('php://input');
        if (!empty($json)) {
            $input = json_decode($json, true) ?? [];
        }
    }

    if (empty($input)) {
        throw new Exception("Dati non validi o mancanti.");
    }

    // --------------------------------------------------------
    // 1. Verifica cliente e stanza nel tenant corrente
    // --------------------------------------------------------
    $clienteId = !empty($input['cliente_id']) ? intval($input['cliente_id']) : null;
    if ($clienteId) {
        guestmaster_require_owned_client($clienteId, $utente);
    }

    $stanzaId = isset($input['stanza_id']) ? (int)$input['stanza_id'] : 0;
    $stmtStanza = $pdo->prepare(
        'SELECT s.id FROM stanze s
         JOIN strutture st ON st.id = s.struttura_id
         WHERE s.id = :stanza_id AND st.amministratore_id = :amministratore_id'
    );
    $stmtStanza->execute([
        ':stanza_id' => $stanzaId,
        ':amministratore_id' => $amministratoreId,
    ]);
    if (!$stmtStanza->fetchColumn()) {
        throw new Exception('Seleziona una stanza appartenente alle tue strutture.');
    }

    $dataArrivo = $input['data_arrivo'] ?? '';
    $dataPartenza = $input['data_partenza'] ?? '';
    validaDateSoggiornoPrenotazione($dataArrivo, $dataPartenza);

    // --------------------------------------------------------
    // 2. GESTIONE PRENOTAZIONE
    // --------------------------------------------------------
    $isAmministratore = $utente['ruolo'] === 'amministratore';
    $prezzoListinoCentesimi = $isAmministratore
        ? prenotazioneImportoInCentesimi(
            $input['prezzo_listino'] ?? $input['prezzo_totale'] ?? 0,
            'prezzo di listino'
        )
        : 0;
    $scontoPuntiBase = $isAmministratore
        ? prenotazioneScontoInPuntiBase($input['sconto_percentuale'] ?? 0)
        : 0;
    $prezzoTotaleCentesimi = $isAmministratore
        ? prenotazioneTotaleScontatoInCentesimi($prezzoListinoCentesimi, $scontoPuntiBase)
        : 0;
    $caparraCentesimi = $isAmministratore
        ? prenotazioneImportoInCentesimi($input['caparra'] ?? 0, 'caparra', true)
        : 0;
    $saldoVersatoCentesimi = $isAmministratore
        ? prenotazioneImportoInCentesimi($input['saldo_versato'] ?? 0, 'saldo versato', true)
        : 0;
    $stato = $isAmministratore
        ? validaStatoPagamentoPrenotazione(
            $input['stato'] ?? 'BOZZA',
            $prezzoTotaleCentesimi,
            $caparraCentesimi,
            $saldoVersatoCentesimi,
            $dataPartenza
        )
        : validaStatoPagamentoPrenotazione(
            $input['stato'] ?? 'BOZZA',
            0,
            0,
            0,
            $dataPartenza
        );
    if ($stato === 'SALDO_PAGATO') {
        verificaAnagraficaCompletaCliente($pdo, $clienteId, $amministratoreId);
    }
    $bozzaScadenza = validaScadenzaBozzaPrenotazione(
        $stato,
        array_key_exists('bozza_impegno', $input) ? ($input['bozza_durata_ore'] ?? 24) : null
    );
    $saldoCentesimi = max(0, $prezzoTotaleCentesimi - $caparraCentesimi - $saldoVersatoCentesimi);

    $pdo->beginTransaction();
    $stmtBloccoStanza = $pdo->prepare('SELECT id FROM stanze WHERE id = :stanza_id FOR UPDATE');
    $stmtBloccoStanza->execute([':stanza_id' => $stanzaId]);
    if ($stato !== 'ANNULLATA') {
        verificaDisponibilitaStanza($pdo, $stanzaId, $dataArrivo, $dataPartenza);
    }

    $sqlPrenotazione = "INSERT INTO prenotazioni (
        cliente_id, stanza_id, data_arrivo, data_partenza, numero_ospiti,
        prezzo_listino, sconto_percentuale, prezzo_totale,
        caparra, saldo_versato, saldo, stato, bozza_scadenza_at, note
    ) VALUES (
        :cliente_id, :stanza_id, :data_arrivo, :data_partenza, :numero_ospiti,
        :prezzo_listino, :sconto_percentuale, :prezzo_totale,
        :caparra, :saldo_versato, :saldo, :stato, :bozza_scadenza_at, :note
    )";

    $stmtPren = $pdo->prepare($sqlPrenotazione);
    $stmtPren->execute([
        ':cliente_id'    => $clienteId,
        ':stanza_id'     => $stanzaId,
        ':data_arrivo'   => $dataArrivo,
        ':data_partenza' => $dataPartenza,
        ':numero_ospiti' => $input['numero_ospiti'] ?? 1,
        ':prezzo_listino' => prenotazioneImportoDaCentesimi($prezzoListinoCentesimi),
        ':sconto_percentuale' => number_format($scontoPuntiBase / 100, 2, '.', ''),
        ':prezzo_totale' => prenotazioneImportoDaCentesimi($prezzoTotaleCentesimi),
        ':caparra'       => prenotazioneImportoDaCentesimi($caparraCentesimi),
        ':saldo_versato' => prenotazioneImportoDaCentesimi($saldoVersatoCentesimi),
        ':saldo'         => prenotazioneImportoDaCentesimi($saldoCentesimi),
        ':stato'          => $stato,
        ':bozza_scadenza_at' => $bozzaScadenza,
        ':note'          => $input['note'] ?? ''
    ]);

    $prenotazioneId = $pdo->lastInsertId();
    $pdo->commit();

    echo json_encode([
        'success'         => true,
        'message'         => 'Prenotazione creata con successo!',
        'cliente_id'      => $clienteId,
        'prenotazione_id' => $prenotazioneId
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $risposta = [
        'success' => false,
        'message' => $e->getMessage()
    ];
    if ($e instanceof GuestmasterAnagraficaIncompletaException) {
        $risposta['error_code'] = 'ANAGRAFICA_INCOMPLETA';
        $risposta['cliente_id'] = $e->clienteId;
        $risposta['campi_mancanti'] = $e->campiMancanti;
    }
    echo json_encode($risposta);
}