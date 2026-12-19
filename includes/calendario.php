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
$fusoOrario = new DateTimeZone('Europe/Rome');
$oggi = (new DateTimeImmutable('today', $fusoOrario))->format('Y-m-d');
$inizioMese = sprintf('%04d-%02d-01', $anno, $mese);
$inizioMeseProssimo = (new DateTimeImmutable($inizioMese, $fusoOrario))
    ->modify('first day of next month')
    ->format('Y-m-d');

// Leggiamo le prenotazioni dal database, unica fonte dei dati
$prenotazioni = [];
$erroreCaricamentoPrenotazioni = false;
$stanzePlanner = [];
$erroreCaricamentoPlanner = false;
try {
    $strutturaSelezionata = isset($_GET['struttura_id']) ? $_GET['struttura_id'] : 'all';
    $importi = $utente['ruolo'] === 'amministratore'
        ? ', p.prezzo_totale AS costo_totale, p.caparra, p.saldo'
        : '';
    $sql = "SELECT p.id, p.cliente_id, p.stanza_id, s.struttura_id,
                   p.data_arrivo AS dal, p.data_partenza AS al,
                   p.numero_ospiti, s.nome_stanza,
                   st.nome AS struttura_nome, c.nome AS cliente_nome,
                   c.cognome AS cliente_cognome $importi, p.stato,
                   COALESCE(p.bozza_scadenza_at, DATE_ADD(p.data_creazione, INTERVAL 24 HOUR)) AS bozza_scadenza_at,
                   p.note
            FROM prenotazioni p
            JOIN stanze s ON s.id = p.stanza_id
            JOIN strutture st ON st.id = s.struttura_id
            LEFT JOIN clienti c ON c.id = p.cliente_id
                                 AND c.amministratore_id = :cliente_amministratore_id
            WHERE st.amministratore_id = :amministratore_id";
    $params = [
        ':cliente_amministratore_id' => $amministratoreId,
        ':amministratore_id' => $amministratoreId,
    ];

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
    $erroreCaricamentoPlanner = true;
    $prenotazioni = [];
}

try {
    $sqlStanze = "SELECT s.id, s.struttura_id, s.nome_stanza, st.nome AS struttura_nome
                  FROM stanze s
                  JOIN strutture st ON st.id = s.struttura_id
                  WHERE st.amministratore_id = :planner_amministratore_id";
    $paramsStanze = [':planner_amministratore_id' => $amministratoreId];
    if ($strutturaSelezionata !== '' && $strutturaSelezionata !== 'all') {
        $sqlStanze .= ' AND s.struttura_id = :planner_struttura_id';
        $paramsStanze[':planner_struttura_id'] = (int)$strutturaSelezionata;
    }
    $sqlStanze .= ' ORDER BY st.nome, s.nome_stanza';
    $stmtStanze = $pdo->prepare($sqlStanze);
    $stmtStanze->execute($paramsStanze);
    $stanzePlanner = $stmtStanze->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Unable to load rooms for calendar planner: ' . $e->getMessage());
    $erroreCaricamentoPlanner = true;
    $stanzePlanner = [];
}

$prenotazioniAgenda = array_values(array_filter(
    $prenotazioni,
    static function ($prenotazione) use ($inizioMese, $inizioMeseProssimo) {
        return $prenotazione['al'] > $inizioMese && $prenotazione['dal'] < $inizioMeseProssimo;
    }
));
usort($prenotazioniAgenda, static function ($a, $b) {
    return [$a['dal'], $a['al'], $a['id']] <=> [$b['dal'], $b['al'], $b['id']];
});
$oraUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$prenotazioniPlanner = array_values(array_filter(
    $prenotazioniAgenda,
    static function ($prenotazione) use ($oraUtc) {
        $stato = strtoupper(str_replace([' ', '-'], '_', (string)($prenotazione['stato'] ?? '')));
        if ($stato === 'ANNULLATA') {
            return false;
        }
        if ($stato === 'BOZZA') {
            $scadenza = $prenotazione['bozza_scadenza_at'] ?? null;
            return $scadenza !== null && $scadenza > $oraUtc->format('Y-m-d H:i:s');
        }
        return true;
    }
));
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

    <div class="calendar-view-switch btn-group mb-3" role="group" aria-label="Vista calendario">
        <button type="button" class="btn btn-outline-primary active" id="calendarGridToggle" aria-controls="calendarGridView" aria-pressed="true">
            <i class="bi bi-calendar-month me-1" aria-hidden="true"></i> Mese
        </button>
        <button type="button" class="btn btn-outline-primary" id="calendarAgendaToggle" aria-controls="calendarAgendaView" aria-pressed="false">
            <i class="bi bi-list-ul me-1" aria-hidden="true"></i> Agenda
        </button>
        <button type="button" class="btn btn-outline-primary" id="calendarPlannerToggle" aria-controls="calendarPlannerView" aria-pressed="false">
            <i class="bi bi-grid-3x3 me-1" aria-hidden="true"></i> Planner
        </button>
    </div>

    <div id="calendarGridView">
    <table class="table calendar-table table-bordered" aria-label="Calendario prenotazioni di <?= htmlspecialchars($mesi[$mese] . ' ' . $anno, ENT_QUOTES, 'UTF-8') ?>">
        <thead>
            <tr>
                <?php foreach ($giorniSettimana as $giorno) : ?>
                    <th scope="col" class="text-center">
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
                    $arriviDelGiorno = [];
                    $partenzeDelGiorno = [];

                    // Verifichiamo se questa data cade in una prenotazione esistente
                    if (is_array($prenotazioni)) {
                        foreach ($prenotazioni as $p) {
                            if (isset($p['dal'], $p['al']) && $dataCorrente >= $p['dal'] && $dataCorrente < $p['al']) {
                                $prenotazioniDelGiorno[] = $p;
                            }

                            $statoPrenotazione = strtoupper(str_replace([' ', '-'], '_', $p['stato'] ?? ''));
                            if ($statoPrenotazione !== 'ANNULLATA') {
                                if (($p['dal'] ?? '') === $dataCorrente) {
                                    $arriviDelGiorno[] = $p;
                                }
                                if (($p['al'] ?? '') === $dataCorrente) {
                                    $partenzeDelGiorno[] = $p;
                                }
                            }
                        }
                    }

                    // Prepariamo stili e attributi se il giorno è occupato
                    $prenotazioneTrovata = $prenotazioniDelGiorno[0] ?? null;
                    if ($prenotazioneTrovata) {
                        $coloreSfondo = coloreDaStato($prenotazioneTrovata['stato'] ?? 'PRENOTATA');
                        $statoClasse = strtoupper(str_replace([' ', '-'], ['_', '_'], $prenotazioneTrovata['stato'] ?? 'PRENOTATA'));
                        if ($statoClasse === 'CONFERMATA') {
                            $statoClasse = 'PRENOTATA';
                        } elseif ($statoClasse === 'SALDO_VERSATO') {
                            $statoClasse = 'SALDO_PAGATO';
                        } elseif ($statoClasse === 'COMPLETATA') {
                            $statoClasse = 'CONCLUSA';
                        }
                        $classeStato = ' stato-' . strtolower($statoClasse);
                        $iconeStato = [
                            'PRENOTATA' => ['bi-calendar-check', 'calendar-status-prenotata'],
                            'CAPARRA_VERSATA' => ['bi-cash-coin', 'calendar-status-caparra'],
                            'SALDO_PAGATO' => ['bi-check-circle-fill', 'calendar-status-saldo'],
                            'CONCLUSA' => ['bi-flag-fill', 'calendar-status-conclusa'],
                            'ANNULLATA' => ['bi-x-circle-fill', 'calendar-status-annullata'],
                        ];
                        [$iconaStato, $classeIconaStato] = $iconeStato[$statoClasse] ?? $iconeStato['PRENOTATA'];
                        $badgeStato = "<span class='calendar-event calendar-event-status {$classeIconaStato}' aria-hidden='true'><i class='bi {$iconaStato}'></i></span>";
                    } else {
                        $badgeStato = '';
                    }

                    $stile = $coloreSfondo ? "style='background-color: {$coloreSfondo}; color: #243b53;'" : "";
                    $classeOccupato = $prenotazioneTrovata ? "occupato{$classeStato}" : "";
                    $idsPrenotazioni = implode(',', array_map(
                        static function ($prenotazione) {
                            return (int)$prenotazione['id'];
                        },
                        array_values(array_reduce(
                            array_merge($prenotazioniDelGiorno, $arriviDelGiorno, $partenzeDelGiorno),
                            static function ($prenotazioniUniche, $prenotazione) {
                                $prenotazioniUniche[(int)$prenotazione['id']] = $prenotazione;
                                return $prenotazioniUniche;
                            },
                            []
                        ))
                    ));
                    $idsPrenotazioniAttr = $idsPrenotazioni !== '' ? "data-prenotazione-ids='$idsPrenotazioni'" : "";
                    $badgePrenotazioni = count($prenotazioniDelGiorno) > 1
                        ? "<span class='booking-count' aria-hidden='true'>" . count($prenotazioniDelGiorno) . "</span>"
                        : "";
                    $badgeArrivi = count($arriviDelGiorno) > 0
                        ? "<span class='calendar-event calendar-event-arrival' aria-hidden='true'>A"
                            . (count($arriviDelGiorno) > 1 ? ' ' . count($arriviDelGiorno) : '')
                            . "</span>"
                        : "";
                    $badgePartenze = count($partenzeDelGiorno) > 0
                        ? "<span class='calendar-event calendar-event-departure' aria-hidden='true'>P"
                            . (count($partenzeDelGiorno) > 1 ? ' ' . count($partenzeDelGiorno) : '')
                            . "</span>"
                        : "";
                    $classeOggi = $dataCorrente === $oggi ? ' calendar-today' : '';
                    $etichettaGiorno = 'Dettagli del ' . date('d/m/Y', strtotime($dataCorrente));
                    if ($prenotazioniDelGiorno) {
                        $etichettaGiorno .= ', ' . count($prenotazioniDelGiorno) . ' prenotazioni presenti';
                        $statiPrenotazioni = array_unique(array_map(
                            static function ($prenotazione) {
                                $stato = strtoupper(trim((string)($prenotazione['stato'] ?? 'PRENOTATA')));
                                $etichette = [
                                    'PRENOTATA' => 'Prenotata',
                                    'CONFERMATA' => 'Prenotata',
                                    'CAPARRA_VERSATA' => 'Caparra versata',
                                    'SALDO_PAGATO' => 'Saldo pagato',
                                    'SALDO_VERSATO' => 'Saldo pagato',
                                    'CONCLUSA' => 'Conclusa',
                                    'COMPLETATA' => 'Conclusa',
                                    'ANNULLATA' => 'Annullata',
                                ];
                                return $etichette[$stato] ?? ucfirst(strtolower(str_replace('_', ' ', $stato)));
                            },
                            $prenotazioniDelGiorno
                        ));
                        $etichettaGiorno .= ', stato ' . implode(', ', $statiPrenotazioni);
                    }
                    if ($arriviDelGiorno) {
                        $etichettaGiorno .= ', ' . count($arriviDelGiorno) . ' arrivi';
                    }
                    if ($partenzeDelGiorno) {
                        $etichettaGiorno .= ', ' . count($partenzeDelGiorno) . ' partenze';
                    }

                    $disabled = $idsPrenotazioni === '' ? 'disabled' : '';
                    $currentAttribute = $dataCorrente === $oggi ? "aria-current='date'" : '';
                    $ariaLabelAttr = htmlspecialchars($etichettaGiorno, ENT_QUOTES, 'UTF-8');
                    echo "
                        <td class='calendar-cell'>
                            <button type='button'
                                class='calendar-day text-center position-relative $classeOccupato$classeOggi'
                                data-day='$giorno'
                                data-date='$dataCorrente'
                                $idsPrenotazioniAttr
                                aria-label='$ariaLabelAttr'
                                $currentAttribute
                                $disabled
                                $stile>
                                <span class='day-content'>
                                    <span class='calendar-day-meta'>
                                        <span class='day-number'>$giorno</span>
                                        $badgePrenotazioni
                                    </span>
                                    <span class='calendar-day-events'>$badgeStato $badgeArrivi $badgePartenze</span>
                                </span>
                            </button>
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
    </div>

    <div id="calendarAgendaView" class="calendar-agenda" hidden>
        <?php if (empty($prenotazioniAgenda)): ?>
            <div class="calendar-agenda-empty">
                <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                <span>Nessuna prenotazione in questo mese.</span>
            </div>
        <?php else: ?>
            <?php foreach ($prenotazioniAgenda as $prenotazioneAgenda): ?>
                <?php
                $nomeOspite = trim((string)($prenotazioneAgenda['cliente_nome'] ?? '') . ' ' . (string)($prenotazioneAgenda['cliente_cognome'] ?? ''));
                $nomeOspite = $nomeOspite !== '' ? $nomeOspite : 'Cliente non associato';
                $statoAgenda = strtoupper(str_replace([' ', '-'], '_', (string)($prenotazioneAgenda['stato'] ?? '')));
                $classeStatoAgenda = $statoAgenda === 'CONFERMATA' ? 'prenotata' : strtolower($statoAgenda);
                $dataArrivoAgenda = new DateTimeImmutable($prenotazioneAgenda['dal'], $fusoOrario);
                $dataPartenzaAgenda = new DateTimeImmutable($prenotazioneAgenda['al'], $fusoOrario);
                $etichettaAgenda = 'Apri prenotazione di ' . $nomeOspite . ', dal '
                    . $dataArrivoAgenda->format('d/m/Y') . ' al ' . $dataPartenzaAgenda->format('d/m/Y');
                ?>
                <button type="button"
                    class="calendar-agenda-item"
                    data-prenotazione-ids="<?= (int)$prenotazioneAgenda['id'] ?>"
                    aria-label="<?= htmlspecialchars($etichettaAgenda, ENT_QUOTES, 'UTF-8') ?>">
                    <span class="calendar-agenda-date">
                        <time datetime="<?= htmlspecialchars($prenotazioneAgenda['dal'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($dataArrivoAgenda->format('d/m'), ENT_QUOTES, 'UTF-8') ?>
                        </time>
                        <span>Check-in</span>
                    </span>
                    <span class="calendar-agenda-details">
                        <strong><?= htmlspecialchars($nomeOspite, ENT_QUOTES, 'UTF-8') ?></strong>
                        <small><?= htmlspecialchars($prenotazioneAgenda['struttura_nome'] . ' · ' . $prenotazioneAgenda['nome_stanza'], ENT_QUOTES, 'UTF-8') ?></small>
                    </span>
                    <span class="calendar-agenda-range">
                        <span>Check-out</span>
                        <time datetime="<?= htmlspecialchars($prenotazioneAgenda['al'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($dataPartenzaAgenda->format('d/m/Y'), ENT_QUOTES, 'UTF-8') ?>
                        </time>
                    </span>
                    <span class="badge rounded-pill calendar-agenda-status stato-<?= htmlspecialchars($classeStatoAgenda, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars(str_replace('_', ' ', $statoAgenda), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </button>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div id="calendarPlannerView"
         class="calendar-planner"
         data-year="<?= (int)$anno ?>"
         data-month="<?= (int)$mese ?>"
         data-today="<?= htmlspecialchars($oggi, ENT_QUOTES, 'UTF-8') ?>"
         hidden>
        <?php if ($erroreCaricamentoPlanner): ?>
            <div class="alert alert-danger" role="alert">
                Non è stato possibile caricare le camere per il planner.
            </div>
        <?php elseif (empty($stanzePlanner)): ?>
            <div class="calendar-planner-empty">
                <i class="bi bi-house" aria-hidden="true"></i>
                <span>Non ci sono camere disponibili per questa struttura.</span>
            </div>
        <?php else: ?>
            <div class="calendar-planner-legend" aria-label="Legenda planner">
                <span><i class="planner-dot planner-dot-libera"></i>Disponibile · clicca per creare</span>
                <span><i class="planner-dot planner-dot-prenotata"></i>Prenotata</span>
                <span><i class="planner-dot planner-dot-caparra"></i>Caparra versata</span>
                <span><i class="planner-dot planner-dot-saldo"></i>Saldo pagato</span>
                <span><i class="planner-dot planner-dot-conclusa"></i>Conclusa</span>
                <span><i class="planner-dot planner-dot-bozza"></i>Bozza impegnata</span>
            </div>
            <div class="calendar-planner-desktop">
                <div class="calendar-planner-scroll">
                    <table class="calendar-planner-table">
                        <thead>
                            <tr>
                                <th scope="col" class="planner-date-heading">Giorno</th>
                                <?php foreach ($stanzePlanner as $stanzaPlanner): ?>
                                    <th scope="col" class="planner-room-heading">
                                        <span><?= htmlspecialchars($stanzaPlanner['struttura_nome'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= htmlspecialchars($stanzaPlanner['nome_stanza'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody id="calendarPlannerRows"></tbody>
                    </table>
                </div>
            </div>
            <div id="calendarPlannerMobile" class="calendar-planner-mobile"></div>
            <script type="application/json" id="calendarPlannerData"><?=
                json_encode(
                    ['rooms' => $stanzePlanner, 'bookings' => $prenotazioniPlanner],
                    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                )
            ?></script>
        <?php endif; ?>
    </div>

    <div class="booking-status-legend" aria-label="Legenda stati prenotazioni">
        <span class="calendar-event-legend"><b class="calendar-status-prenotata"><i class="bi bi-calendar-check" aria-hidden="true"></i></b>Prenotata</span>
        <span class="calendar-event-legend"><b class="calendar-status-caparra"><i class="bi bi-cash-coin" aria-hidden="true"></i></b>Caparra versata</span>
        <span class="calendar-event-legend"><b class="calendar-status-saldo"><i class="bi bi-check-circle-fill" aria-hidden="true"></i></b>Saldo pagato</span>
        <span class="calendar-event-legend"><b class="calendar-status-conclusa"><i class="bi bi-flag-fill" aria-hidden="true"></i></b>Conclusa</span>
        <span class="calendar-event-legend"><b class="calendar-status-annullata"><i class="bi bi-x-circle-fill" aria-hidden="true"></i></b>Annullata</span>
        <span class="calendar-event-legend"><b class="calendar-event-arrival">A</b> Arrivo</span>
        <span class="calendar-event-legend"><b class="calendar-event-departure">P</b> Partenza</span>
    </div>
</div>