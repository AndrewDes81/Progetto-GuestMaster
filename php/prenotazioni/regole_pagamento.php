<?php

function prenotazioneImportoInCentesimi($valore, $campo, $vuotoComeZero = false)
{
    if ($vuotoComeZero && ($valore === null || $valore === '')) {
        $valore = 0;
    }

    if (!is_numeric($valore)) {
        throw new RuntimeException("L'importo $campo non è valido.");
    }

    $importo = (float)$valore;
    if (!is_finite($importo) || $importo < 0 || $importo > 99999999.99) {
        throw new RuntimeException("L'importo $campo deve essere compreso tra 0 e 99.999.999,99.");
    }

    $centesimi = (int)round($importo * 100);
    if (abs(($importo * 100) - $centesimi) > 0.0001) {
        throw new RuntimeException("L'importo $campo può avere al massimo due decimali.");
    }

    return $centesimi;
}

function prenotazioneImportoDaCentesimi($centesimi)
{
    return number_format($centesimi / 100, 2, '.', '');
}

function prenotazioneScontoInPuntiBase($valore)
{
    if ($valore === null || $valore === '') {
        $valore = 0;
    }

    if (!is_numeric($valore)) {
        throw new RuntimeException('La percentuale di sconto non è valida.');
    }

    $percentuale = (float)$valore;
    if (!is_finite($percentuale) || $percentuale < 0 || $percentuale > 100) {
        throw new RuntimeException('Lo sconto deve essere compreso tra 0 e 100%.');
    }

    $puntiBase = (int)round($percentuale * 100);
    if (abs(($percentuale * 100) - $puntiBase) > 0.0001) {
        throw new RuntimeException('La percentuale di sconto può avere al massimo due decimali.');
    }

    return $puntiBase;
}

function prenotazioneTotaleScontatoInCentesimi($prezzoListinoCentesimi, $scontoPuntiBase)
{
    if ($scontoPuntiBase < 0 || $scontoPuntiBase > 10000) {
        throw new RuntimeException('La percentuale di sconto non è valida.');
    }

    return (int)round($prezzoListinoCentesimi * (10000 - $scontoPuntiBase) / 10000);
}

function normalizzaStatoPrenotazione($stato)
{
    $stato = strtoupper(trim((string)$stato));
    $stato = str_replace([' ', '-'], '_', $stato);
    $alias = [
        'CONFERMATA' => 'PRENOTATA',
        'SALDO_VERSATO' => 'SALDO_PAGATO',
        'COMPLETATA' => 'CONCLUSA',
    ];

    return $alias[$stato] ?? $stato;
}

function validaDateSoggiornoPrenotazione($dataArrivo, $dataPartenza)
{
    if (!is_string($dataArrivo) || !is_string($dataPartenza)) {
        throw new RuntimeException('Inserisci date valide per il soggiorno.');
    }

    $fusoOrario = new DateTimeZone('Europe/Rome');
    $arrivo = DateTimeImmutable::createFromFormat('!Y-m-d', $dataArrivo, $fusoOrario);
    $partenza = DateTimeImmutable::createFromFormat('!Y-m-d', $dataPartenza, $fusoOrario);

    if (!$arrivo || !$partenza
        || $arrivo->format('Y-m-d') !== $dataArrivo
        || $partenza->format('Y-m-d') !== $dataPartenza) {
        throw new RuntimeException('Inserisci date valide per il soggiorno.');
    }

    if ($partenza <= $arrivo) {
        throw new RuntimeException('La data di check-out deve essere successiva alla data di check-in.');
    }
}

function verificaDisponibilitaStanza($pdo, $stanzaId, $dataArrivo, $dataPartenza, $idDaEscludere = null)
{
    $sql = "SELECT p.data_arrivo, p.data_partenza
            FROM prenotazioni p
            WHERE p.stanza_id = :stanza_id
              AND p.data_arrivo < :data_partenza
              AND p.data_partenza > :data_arrivo
              AND UPPER(REPLACE(REPLACE(COALESCE(p.stato, ''), ' ', '_'), '-', '_')) <> 'ANNULLATA'";
    $parametri = [
        ':stanza_id' => $stanzaId,
        ':data_partenza' => $dataPartenza,
        ':data_arrivo' => $dataArrivo,
    ];

    if ($idDaEscludere !== null) {
        $sql .= ' AND p.id <> :id_escluso';
        $parametri[':id_escluso'] = $idDaEscludere;
    }

    $sql .= ' ORDER BY p.data_arrivo, p.data_partenza';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametri);
    $periodiOccupati = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($periodiOccupati) {
        $intervalli = array_map(static function ($periodo) {
            $arrivo = new DateTimeImmutable($periodo['data_arrivo']);
            $partenza = new DateTimeImmutable($periodo['data_partenza']);
            $ultimaNotte = $partenza->modify('-1 day');

            return 'dal ' . $arrivo->format('d/m/Y')
                . ' al ' . $ultimaNotte->format('d/m/Y')
                . ' (check-out il ' . $partenza->format('d/m/Y') . ')';
        }, $periodiOccupati);

        throw new RuntimeException(
            'La stanza è già prenotata nei seguenti periodi: '
            . implode('; ', $intervalli)
            . '. Scegli altre date o un’altra stanza.'
        );
    }
}

function validaStatoPagamentoPrenotazione($stato, $totale, $caparra, $saldoVersato, $dataPartenza)
{
    $stato = normalizzaStatoPrenotazione($stato);
    if ($stato === 'PRENOTATA' && $caparra > 0) {
        $stato = 'CAPARRA_VERSATA';
    }

    $statiConsentiti = ['PRENOTATA', 'CAPARRA_VERSATA', 'SALDO_PAGATO', 'CONCLUSA', 'ANNULLATA'];
    if (!in_array($stato, $statiConsentiti, true)) {
        throw new RuntimeException('Lo stato della prenotazione non è valido.');
    }

    if ($caparra + $saldoVersato > $totale) {
        throw new RuntimeException('Caparra e saldo versato non possono superare il costo totale.');
    }

    $importoPagato = $caparra + $saldoVersato;
    if (in_array($stato, ['SALDO_PAGATO', 'CONCLUSA'], true) && $importoPagato < $totale) {
        throw new RuntimeException('Per impostare questo stato devi registrare il pagamento completo.');
    }

    if ($stato === 'CONCLUSA') {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $checkOut = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$dataPartenza, $fusoOrario);
        $oggi = new DateTimeImmutable('today', $fusoOrario);
        if (!$checkOut || $checkOut->format('Y-m-d') !== (string)$dataPartenza || $checkOut >= $oggi) {
            throw new RuntimeException('La prenotazione può essere conclusa solo dopo la data di check-out.');
        }
    }

    return $stato;
}
