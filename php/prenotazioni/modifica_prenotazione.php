<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/regole_pagamento.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);
guestmaster_require_csrf();

try {
    // Supporta sia i dati FormData (POST) che un eventuale payload JSON
    $input = $_POST;
    if (empty($input)) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    }

    $id = isset($input['id']) ? (int)$input['id'] : 0;
    if ($id <= 0) {
        throw new Exception('ID prenotazione non valido.');
    }

    $stmtCurrent = $pdo->prepare(
        'SELECT p.* FROM prenotazioni p
         JOIN stanze s ON s.id = p.stanza_id
         JOIN strutture st ON st.id = s.struttura_id
         WHERE p.id = :id AND st.amministratore_id = :amministratore_id'
    );
    $stmtCurrent->execute([':id' => $id, ':amministratore_id' => $amministratoreId]);
    $current = $stmtCurrent->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        throw new Exception('Prenotazione non trovata.');
    }

    $dal = $input['data_arrivo'] ?? $input['dal'] ?? $current['data_arrivo'];
    $al = $input['data_partenza'] ?? $input['al'] ?? $current['data_partenza'];
    validaDateSoggiornoPrenotazione($dal, $al);

    $isAmministratore = $utente['ruolo'] === 'amministratore';
    $costo = $isAmministratore
        ? ($input['prezzo_totale'] ?? $input['costo_totale'] ?? $input['costoTotale'] ?? $current['prezzo_totale'])
        : $current['prezzo_totale'];
    $caparra = $isAmministratore ? ($input['caparra'] ?? $current['caparra']) : $current['caparra'];
    $saldoVersato = $isAmministratore ? ($input['saldo_versato'] ?? $current['saldo_versato']) : $current['saldo_versato'];
    $costoCentesimi = prenotazioneImportoInCentesimi($costo, 'totale');
    $caparraCentesimi = prenotazioneImportoInCentesimi($caparra, 'caparra', true);
    $saldoVersatoCentesimi = prenotazioneImportoInCentesimi($saldoVersato, 'saldo versato', true);
    $stato = validaStatoPagamentoPrenotazione(
        $input['stato'] ?? $current['stato'],
        $costoCentesimi,
        $caparraCentesimi,
        $saldoVersatoCentesimi,
        $al
    );
    $saldoCentesimi = max(0, $costoCentesimi - $caparraCentesimi - $saldoVersatoCentesimi);
    $note = $input['note'] ?? $current['note'];
    $numeroOspiti = $input['numero_ospiti'] ?? $current['numero_ospiti'];
    $stanzaId = $input['stanza_id'] ?? $current['stanza_id'];

    $stmtStanza = $pdo->prepare(
        'SELECT s.id FROM stanze s
         JOIN strutture st ON st.id = s.struttura_id
         WHERE s.id = :stanza_id AND st.amministratore_id = :amministratore_id'
    );
    $stmtStanza->execute([':stanza_id' => $stanzaId, ':amministratore_id' => $amministratoreId]);
    if (!$stmtStanza->fetchColumn()) {
        throw new Exception('Seleziona una stanza appartenente alle tue strutture.');
    }

    $pdo->beginTransaction();
    $stmtBloccoStanza = $pdo->prepare('SELECT id FROM stanze WHERE id = :stanza_id FOR UPDATE');
    $stmtBloccoStanza->execute([':stanza_id' => $stanzaId]);
    if ($stato !== 'ANNULLATA') {
        verificaDisponibilitaStanza($pdo, $stanzaId, $dal, $al, $id);
    }

    $stmt = $pdo->prepare(
        "UPDATE prenotazioni
         SET stanza_id = :stanza_id,
             data_arrivo = :dal,
             data_partenza = :al,
             numero_ospiti = :numero_ospiti,
             prezzo_totale = :costo,
             caparra = :caparra,
             saldo_versato = :saldo_versato,
             saldo = :saldo,
             stato = :stato,
             note = :note
         WHERE id = :id"
    );
    $stmt->execute([
        ':stanza_id' => $stanzaId,
        ':dal' => $dal,
        ':al' => $al,
        ':numero_ospiti' => $numeroOspiti,
        ':costo' => prenotazioneImportoDaCentesimi($costoCentesimi),
        ':caparra' => prenotazioneImportoDaCentesimi($caparraCentesimi),
        ':saldo_versato' => prenotazioneImportoDaCentesimi($saldoVersatoCentesimi),
        ':saldo' => prenotazioneImportoDaCentesimi($saldoCentesimi),
        ':stato' => $stato,
        ':note' => $note,
        ':id' => $id,
    ]);
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Prenotazione aggiornata con successo.'
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}