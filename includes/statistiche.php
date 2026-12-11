<?php
// includes/statistiche.php
require_once __DIR__ . '/../php/config/auth.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);

$strutturaSelezionata = $_GET['struttura_id'] ?? 'all';
$statisticheDisponibili = true;

try {
    if ($utente['ruolo'] === 'amministratore') {
        $sqlPrenotazioni = "SELECT p.data_arrivo AS dal, p.prezzo_totale AS costo_totale,
                                   p.caparra, p.saldo_versato, p.stato
                            FROM prenotazioni p
                            JOIN stanze s ON s.id = p.stanza_id
                            JOIN strutture st ON st.id = s.struttura_id
                            WHERE st.amministratore_id = :amministratore_id";
        $parametriPrenotazioni = [':amministratore_id' => $amministratoreId];

        if ($strutturaSelezionata !== '' && $strutturaSelezionata !== 'all') {
            $sqlPrenotazioni .= " AND s.struttura_id = :struttura_id";
            $parametriPrenotazioni[':struttura_id'] = (int)$strutturaSelezionata;
        }

        $stmtPrenotazioni = $pdo->prepare($sqlPrenotazioni);
        $stmtPrenotazioni->execute($parametriPrenotazioni);
        $prenotazioni = $stmtPrenotazioni->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $prenotazioni = [];
    }
} catch (PDOException $e) {
    error_log('Unable to load reservation totals: ' . $e->getMessage());
    $statisticheDisponibili = false;
    $prenotazioni = [];
}

$totaleMeseIncassato = 0;
$totaleAnnoIncassato = 0;

$MeseSelezionato = isset($_GET['mese']) ? (int)$_GET['mese'] : (int)date('n');
$AnnoSelezionato = isset($_GET['anno']) ? (int)$_GET['anno'] : (int)date('Y');

if ($utente['ruolo'] === 'amministratore' && is_array($prenotazioni)) {
    foreach ($prenotazioni as $p) {
        $dataDal = $p['dal'] ?? '';
        if (!empty($dataDal)) {
            $timestamp = strtotime($dataDal);
            if ($timestamp === false) {
                continue;
            }

            $annoPrenotazione = (int)date('Y', $timestamp);
            $mesePrenotazione = (int)date('n', $timestamp);
            $stato = strtoupper(trim((string)($p['stato'] ?? '')));
            $stato = str_replace([' ', '-'], '_', $stato);

            if ($stato === 'ANNULLATA') {
                continue;
            }

            $incassatoPrenotazione = (float)($p['caparra'] ?? 0) + (float)($p['saldo_versato'] ?? 0);

            if ($annoPrenotazione === $AnnoSelezionato) {
                $totaleAnnoIncassato += $incassatoPrenotazione;

                if ($mesePrenotazione === $MeseSelezionato) {
                    $totaleMeseIncassato += $incassatoPrenotazione;
                }
            }
        }
    }
}
?>