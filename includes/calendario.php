<?php
require_once __DIR__ . '/../php/config/auth.php';
require_once __DIR__ . '/../php/config/json.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);

$anno = isset($_GET['anno']) ? (int)$_GET['anno'] : date('Y');
$mese = isset($_GET['mese']) ? (int)$_GET['mese'] : date('n');

$mesi = [
    1 => 'Gennaio', 2 => 'Febbraio', 3 => 'Marzo', 4 => 'Aprile',
    5 => 'Maggio', 6 => 'Giugno', 7 => 'Luglio', 8 => 'Agosto',
    9 => 'Settembre', 10 => 'Ottobre', 11 => 'Novembre', 12 => 'Dicembre'
];

$giorniSettimana = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];

// Sostituito cal_days_in_month con la funzione nativa date('t') per evitare errori di estensione mancante
$numeroGiorni = (int)date('t', strtotime("$anno-$mese-01"));
$primoGiorno = (int)date('N', strtotime("$anno-$mese-01"));

// Leggiamo le prenotazioni dal database, unica fonte dei dati
$prenotazioni = [];
$erroreCaricamentoPrenotazioni = false;
try {
    $strutturaSelezionata = isset($_GET['struttura_id']) ? $_GET['struttura_id'] : 'all';
    $importi = $utente['ruolo'] === 'amministratore'
        ? ', p.prezzo_totale AS costo_totale, p.caparra, p.saldo'
        : '';
    $sql = "SELECT p.id, p.cliente_id, p.stanza_id,
                   p.data_arrivo AS dal, p.data_partenza AS al,
                   p.numero_ospiti $importi, p.stato, p.note
            FROM prenotazioni p
            JOIN stanze s ON s.id = p.stanza_id
            JOIN strutture st ON st.id = s.struttura_id
            WHERE st.amministratore_id = :amministratore_id";
    $params = [':amministratore_id' => $amministratoreId];

    if ($strutturaSelezionata !== '' && $strutturaSelezionata !== 'all') {
        $sql .= " AND s.struttura_id = :struttura_id";
        $params[':struttura_id'] = (int)$strutturaSelezionata;
    }

    $sql .= " ORDER BY p.data_arrivo";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $prenotazioni = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Unable to load calendar reservations: ' . $e->getMessage());
    $erroreCaricamentoPrenotazioni = true;
    $prenotazioni = [];
}
?>

<div class="calendar-wrapper">

    <?php if ($erroreCaricamentoPrenotazioni) : ?>
        <div class="alert alert-danger" role="alert">
            Non è stato possibile caricare le prenotazioni dal database.
        </div>
    <?php endif; ?>

    <div class="calendar-title mb-3 fw-bold text-secondary">
        <?php echo $mesi[$mese] . ' ' . $anno; ?>
    </div>

    <table class="table calendar-table table-bordered">
        <thead>
            <tr>
                <?php foreach ($giorniSettimana as $giorno) : ?>
                    <th class="text-center">
                        <?php echo $giorno; ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <tr>
                <?php
                $colonna = 1;

                // Giorni vuoti iniziali del mese
                for ($i = 1; $i < $primoGiorno; $i++) {
                    echo '<td class="empty-day bg-light"></td>';
                    $colonna++;
                }

                // Ciclo sui giorni del mese
                for ($giorno = 1; $giorno <= $numeroGiorni; $giorno++) {
                    // Formattiamo la data corrente nel formato YYYY-MM-DD per il confronto
                    $dataCorrente = sprintf('%04d-%02d-%02d', $anno, $mese, $giorno);

                    $coloreSfondo = '';
                    $classeStato = '';
                    $prenotazioniDelGiorno = [];

                    // Verifichiamo se questa data cade in una prenotazione esistente
                    if (is_array($prenotazioni)) {
                        foreach ($prenotazioni as $p) {
                            if (isset($p['dal'], $p['al']) && $dataCorrente >= $p['dal'] && $dataCorrente < $p['al']) {
                                $prenotazioniDelGiorno[] = $p;
                            }
                        }
                    }

                    // Prepariamo stili e attributi se il giorno è occupato
                    $prenotazioneTrovata = $prenotazioniDelGiorno[0] ?? null;
                    if ($prenotazioneTrovata) {
                        $coloreSfondo = coloreDaStato($prenotazioneTrovata['stato'] ?? 'PRENOTATA');
                        $statoClasse = strtoupper(str_replace([' ', '-'], ['_', '_'], $prenotazioneTrovata['stato'] ?? 'PRENOTATA'));
                        $statoClasse = $statoClasse === 'CONFERMATA' ? 'PRENOTATA' : $statoClasse;
                        $classeStato = ' stato-' . strtolower($statoClasse);
                    }

                    $stile = $coloreSfondo ? "style='background-color: {$coloreSfondo}; color: white;'" : "";
                    $classeOccupato = $prenotazioneTrovata ? "occupato{$classeStato}" : "";
                    $idsPrenotazioni = implode(',', array_map(
                        static function ($prenotazione) {
                            return (int)$prenotazione['id'];
                        },
                        $prenotazioniDelGiorno
                    ));
                    $idsPrenotazioniAttr = $idsPrenotazioni !== '' ? "data-prenotazione-ids='$idsPrenotazioni'" : "";
                    $badgePrenotazioni = count($prenotazioniDelGiorno) > 1
                        ? "<span class='booking-count' aria-label='" . count($prenotazioniDelGiorno) . " prenotazioni'>" . count($prenotazioniDelGiorno) . "</span>"
                        : "";

                    echo "
                        <td class='calendar-day text-center position-relative $classeOccupato'
                            data-day='$giorno'
                            data-date='$dataCorrente'
                            $idsPrenotazioniAttr
                            $stile>
                            <div class='day-content'>
                                <span class='day-number'>
                                    $giorno
                                </span>
                                $badgePrenotazioni
                            </div>
                        </td>
                    ";

                    if ($colonna % 7 == 0 && $giorno < $numeroGiorni) {
                        echo '</tr><tr>';
                    }

                    $colonna++;
                }

                // Giorni vuoti finali per chiudere la tabella
                while (($colonna - 1) % 7 != 0) {
                    echo '<td class="empty-day bg-light"></td>';
                    $colonna++;
                }
                ?>
            </tr>
        </tbody>
    </table>

    <div class="booking-status-legend" aria-label="Legenda stati prenotazioni">
        <span><i style="background:#3498db"></i>Prenotata</span>
        <span><i style="background:#f39c12"></i>Caparra versata</span>
        <span><i style="background:#27ae60"></i>Saldo pagato</span>
        <span><i style="background:#2c3e50"></i>Conclusa</span>
        <span><i style="background:#7f8c8d"></i>Annullata</span>
    </div>
</div>