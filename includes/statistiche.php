<?php
require_once __DIR__ . '/../php/config/auth.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);

$strutturaSelezionata = $_GET['struttura_id'] ?? 'all';
$isAmministratoreStatistiche = $utente['ruolo'] === 'amministratore';
$statisticheDisponibili = true;
$riepilogoDisponibile = true;
$totaleMeseIncassato = 0;
$totaleAnnoIncassato = 0;
$arriviOggi = 0;
$partenzeOggi = 0;
$soggiorniInCorso = 0;
$notificheProssimi7Giorni = [];
$prenotazioni = [];

$fusoOrario = new DateTimeZone('Europe/Rome');
$oggi = new DateTimeImmutable('today', $fusoOrario);
$dataOggi = $oggi->format('Y-m-d');
$finePeriodoNotifiche = $oggi->modify('+6 days')->format('Y-m-d');
$meseSelezionato = isset($_GET['mese']) ? (int)$_GET['mese'] : (int)$oggi->format('n');
$annoSelezionato = isset($_GET['anno']) ? (int)$_GET['anno'] : (int)$oggi->format('Y');

try {
    $importi = $isAmministratoreStatistiche ? ', p.caparra, p.saldo_versato' : '';
    $sqlPrenotazioni = "SELECT p.id, p.data_arrivo AS dal, p.data_partenza AS al, p.stato,
                               c.nome AS cliente_nome, c.cognome AS cliente_cognome,
                               s.nome_stanza, st.nome AS struttura_nome $importi
                        FROM prenotazioni p
                        JOIN stanze s ON s.id = p.stanza_id
                        JOIN strutture st ON st.id = s.struttura_id
                        LEFT JOIN clienti c ON c.id = p.cliente_id
                                             AND c.amministratore_id = :cliente_amministratore_id
                        WHERE st.amministratore_id = :amministratore_id";
    $parametriPrenotazioni = [
        ':cliente_amministratore_id' => $amministratoreId,
        ':amministratore_id' => $amministratoreId,
    ];

    if ($strutturaSelezionata !== '' && $strutturaSelezionata !== 'all') {
        $sqlPrenotazioni .= ' AND s.struttura_id = :struttura_id';
        $parametriPrenotazioni[':struttura_id'] = (int)$strutturaSelezionata;
    }

    if (!$isAmministratoreStatistiche) {
        $sqlPrenotazioni .= ' AND p.data_partenza >= :data_da AND p.data_arrivo <= :data_fino';
        $parametriPrenotazioni[':data_da'] = $dataOggi;
        $parametriPrenotazioni[':data_fino'] = $finePeriodoNotifiche;
    }

    $sqlPrenotazioni .= ' ORDER BY p.data_arrivo, p.id';
    $stmtPrenotazioni = $pdo->prepare($sqlPrenotazioni);
    $stmtPrenotazioni->execute($parametriPrenotazioni);
    $prenotazioni = $stmtPrenotazioni->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Unable to load dashboard reservation data: ' . $e->getMessage());
    $statisticheDisponibili = false;
    $riepilogoDisponibile = false;
    $prenotazioni = [];
}

$notificaFinoAlTimestamp = $finePeriodoNotifiche;
foreach ($prenotazioni as $prenotazione) {
    $stato = strtoupper(trim((string)($prenotazione['stato'] ?? '')));
    $stato = str_replace([' ', '-'], '_', $stato);
    if (in_array($stato, ['ANNULLATA'], true)) {
        continue;
    }

    $arrivo = (string)($prenotazione['dal'] ?? '');
    $partenza = (string)($prenotazione['al'] ?? '');

    if ($arrivo === $dataOggi) {
        $arriviOggi++;
    }
    if ($partenza === $dataOggi) {
        $partenzeOggi++;
    }
    if ($arrivo <= $dataOggi && $partenza > $dataOggi) {
        $soggiorniInCorso++;
    }

    foreach (['arrivo' => $arrivo, 'partenza' => $partenza] as $tipoEvento => $dataEvento) {
        if ($dataEvento < $dataOggi || $dataEvento > $notificaFinoAlTimestamp) {
            continue;
        }

        $notificheProssimi7Giorni[] = [
            'id' => (int)$prenotazione['id'],
            'tipo' => $tipoEvento,
            'data' => $dataEvento,
            'cliente' => trim((string)($prenotazione['cliente_nome'] ?? '') . ' ' . (string)($prenotazione['cliente_cognome'] ?? '')),
            'struttura' => (string)($prenotazione['struttura_nome'] ?? ''),
            'stanza' => (string)($prenotazione['nome_stanza'] ?? ''),
        ];
    }
}

usort($notificheProssimi7Giorni, static function ($a, $b) {
    return [$a['data'], $a['tipo'], $a['id']] <=> [$b['data'], $b['tipo'], $b['id']];
});

if ($isAmministratoreStatistiche && $statisticheDisponibili) {
    foreach ($prenotazioni as $prenotazione) {
        $dataDal = (string)($prenotazione['dal'] ?? '');
        $stato = strtoupper(trim((string)($prenotazione['stato'] ?? '')));
        $stato = str_replace([' ', '-'], '_', $stato);
        if ($stato === 'ANNULLATA' || $dataDal === '') {
            continue;
        }

        $timestamp = strtotime($dataDal);
        if ($timestamp === false) {
            continue;
        }

        $annoPrenotazione = (int)date('Y', $timestamp);
        $mesePrenotazione = (int)date('n', $timestamp);
        $incassatoPrenotazione = (float)($prenotazione['caparra'] ?? 0)
            + (float)($prenotazione['saldo_versato'] ?? 0);

        if ($annoPrenotazione === $annoSelezionato) {
            $totaleAnnoIncassato += $incassatoPrenotazione;
            if ($mesePrenotazione === $meseSelezionato) {
                $totaleMeseIncassato += $incassatoPrenotazione;
            }
        }
    }
}
?>
