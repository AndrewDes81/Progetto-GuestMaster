<?php
// index.php
require_once __DIR__ . '/php/config/auth.php';
$utenteCorrente = guestmaster_current_user();
if (!$utenteCorrente) {
    header('Location: login.php');
    exit;
}
$isAmministratore = $utenteCorrente['ruolo'] === 'amministratore';
$amministratoreId = guestmaster_tenant_id($utenteCorrente);

$strutturaSelezionata = isset($_GET['struttura_id']) ? $_GET['struttura_id'] : 'all';
$listaStrutture = [];

try {
    $stmtStrutture = $pdo->prepare(
        'SELECT id, nome FROM strutture WHERE amministratore_id = :amministratore_id ORDER BY nome ASC'
    );
    $stmtStrutture->execute([':amministratore_id' => $amministratoreId]);
    $listaStrutture = $stmtStrutture->fetchAll(PDO::FETCH_ASSOC);
    $idsStruttureUtente = array_map('intval', array_column($listaStrutture, 'id'));
    if ($strutturaSelezionata !== 'all' && !in_array((int)$strutturaSelezionata, $idsStruttureUtente, true)) {
        $strutturaSelezionata = 'all';
    }
} catch (PDOException $e) {
    error_log('Unable to load tenant structures: ' . $e->getMessage());
    http_response_code(500);
    exit('Impossibile caricare le strutture.');
}

require_once 'includes/statistiche.php';
?>

<!DOCTYPE html>
<html lang="it">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(guestmaster_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <title>🔑 GuestMaster – Property & Reservation Manager</title>

    <!-- Bootstrap CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- CSS Esterno Principale -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/messaggi.css?v=<?= filemtime(__DIR__ . '/assets/css/messaggi.css') ?>">
    <!-- CSS calendario -->
    <link rel="stylesheet" href="assets/css/calendario.css?v=<?= filemtime(__DIR__ . '/assets/css/calendario.css') ?>">
    <link rel="stylesheet" href="assets/css/moduli.css?v=<?= filemtime(__DIR__ . '/assets/css/moduli.css') ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/css/dashboard.css') ?>">
</head>

<body data-role="<?= $isAmministratore ? 'amministratore' : 'dipendente' ?>">

    <!-- 1. TOP NAVBAR A TUTTA LARGHEZZA IN CIMA -->
    <header class="top-navbar d-flex align-items-center justify-content-between shadow-sm px-3">
        <div class="d-flex align-items-center gap-2 gap-md-3">
            <!-- Pulsante Hamburger Mobile -->
            <button class="btn text-white d-lg-none p-1" type="button" id="sidebarToggle" aria-label="Apri menu di navigazione" aria-controls="sidebarMenu" aria-expanded="false">
                <i class="bi bi-list fs-2 text-white"></i>
            </button>
            
            <!-- Logo + Brand -->
            <a href="index.php" class="d-flex align-items-center gap-2 text-decoration-none">
                <span class="brand-key-icon">🔑</span>
                <div class="d-flex flex-column justify-content-center">
                    <span class="brand-title">GuestMaster</span>
                    <span class="brand-subtitle d-none d-sm-block">Property &amp; Reservation Manager</span>
                </div>
            </a>
        </div>

        <!-- Notifiche, account e uscita -->
        <div class="d-flex align-items-center gap-2 gap-md-3">
            <div class="dropdown">
                <button
                    class="btn btn-light btn-sm rounded-circle p-0 d-flex align-items-center justify-content-center text-secondary border-0 shadow-sm notification-toggle"
                    type="button"
                    id="notificheToggle"
                    data-bs-toggle="dropdown"
                    aria-controls="notificheMenu"
                    aria-expanded="false"
                    aria-label="Notifiche: arrivi e partenze nei prossimi 7 giorni">
                    <i class="bi bi-bell fs-6" aria-hidden="true"></i>
                    <?php if (count($notificheProssimi7Giorni) > 0): ?>
                        <span class="notification-toggle-count" aria-hidden="true">
                            <?= count($notificheProssimi7Giorni) > 99 ? '99+' : count($notificheProssimi7Giorni) ?>
                        </span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end notification-menu" id="notificheMenu" aria-labelledby="notificheToggle">
                    <div class="notification-menu-heading">
                        <div>
                            <strong>Prossimi 7 giorni</strong>
                            <small>Arrivi e partenze</small>
                        </div>
                        <span class="badge rounded-pill text-bg-primary"><?= count($notificheProssimi7Giorni) ?></span>
                    </div>
                    <div class="notification-menu-list">
                        <?php if (!$riepilogoDisponibile): ?>
                            <div class="notification-empty text-danger">Notifiche non disponibili al momento.</div>
                        <?php elseif (empty($notificheProssimi7Giorni)): ?>
                            <div class="notification-empty">Nessun arrivo o partenza nei prossimi 7 giorni.</div>
                        <?php else: ?>
                            <?php foreach ($notificheProssimi7Giorni as $notifica): ?>
                                <?php
                                $dataNotifica = new DateTimeImmutable($notifica['data'], $fusoOrario);
                                $queryNotifica = [
                                    'anno' => (int)$dataNotifica->format('Y'),
                                    'mese' => (int)$dataNotifica->format('n'),
                                ];
                                if ($strutturaSelezionata !== '' && $strutturaSelezionata !== 'all') {
                                    $queryNotifica['struttura_id'] = $strutturaSelezionata;
                                }
                                $urlNotifica = 'index.php?' . http_build_query($queryNotifica);
                                $nomeNotifica = $notifica['cliente'] !== '' ? $notifica['cliente'] : 'Cliente non associato';
                                $tipoNotifica = $notifica['tipo'] === 'arrivo' ? 'Arrivo' : 'Partenza';
                                ?>
                                <a class="notification-item" href="<?= htmlspecialchars($urlNotifica, ENT_QUOTES, 'UTF-8') ?>">
                                    <span class="notification-item-icon <?= $notifica['tipo'] === 'arrivo' ? 'notification-arrival' : 'notification-departure' ?>" aria-hidden="true">
                                        <i class="bi <?= $notifica['tipo'] === 'arrivo' ? 'bi-box-arrow-in-down-right' : 'bi-box-arrow-up-right' ?>"></i>
                                    </span>
                                    <span class="notification-item-copy">
                                        <span class="notification-item-title">
                                            <strong><?= htmlspecialchars($tipoNotifica, ENT_QUOTES, 'UTF-8') ?></strong>
                                            <time datetime="<?= htmlspecialchars($notifica['data'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dataNotifica->format('d/m'), ENT_QUOTES, 'UTF-8') ?></time>
                                        </span>
                                        <span class="notification-item-guest"><?= htmlspecialchars($nomeNotifica, ENT_QUOTES, 'UTF-8') ?></span>
                                        <small><?= htmlspecialchars($notifica['struttura'] . ' · ' . $notifica['stanza'], ENT_QUOTES, 'UTF-8') ?></small>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <span class="small fw-semibold text-white d-none d-sm-inline"><?= htmlspecialchars($utenteCorrente['nome'], ENT_QUOTES, 'UTF-8') ?></span>
            <form id="formLogout" class="m-0">
                <button class="btn btn-outline-light btn-sm" type="submit">Esci</button>
            </form>
        </div>
    </header>

    <!-- 2. SIDEBAR FISSA A SINISTRA -->
    <aside class="sidebar shadow-sm" id="sidebarMenu">
            
        <!-- Header interno alla Sidebar per Mobile -->
        <div class="sidebar-header-mobile d-lg-none">
            <div class="d-flex align-items-center gap-2">
                <span class="fs-4">🔑</span>
                <div class="d-flex flex-column">
                    <span class="fw-bold fs-6 lh-1" style="color: #29577B;">GuestMaster</span>
                    <small class="text-muted" style="font-size: 0.65rem;">Property Manager</small>
                </div>
            </div>
            <button type="button" class="btn-close text-reset" id="sidebarCloseBtn" aria-label="Chiudi menu"></button>
        </div>

        <ul class="nav flex-column mb-auto">
            <li class="nav-item">
                <a href="#" class="nav-link active">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Dashboard</span>
                </a>
            </li>

            <!-- AZIONI RAPIDE A TENDINA -->
            <li class="nav-item mt-3">
                <a class="nav-link d-flex justify-content-between align-items-center text-dark bg-light fw-semibold" data-bs-toggle="collapse" href="#azioniRapideMenu" role="button" aria-expanded="false" aria-controls="azioniRapideMenu">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-lightning-charge-fill text-warning"></i>
                        <span>Azioni Rapide</span>
                    </span>
                    <i class="bi bi-chevron-down small"></i>
                </a>
                
                <div class="collapse ps-3 mt-1" id="azioniRapideMenu">
                    <ul class="nav flex-column gap-1">
                        <li class="nav-item">
                            <a href="#" class="nav-link py-1 text-secondary small" id="btnCercaClienteDesktop">
                                <i class="bi bi-search"></i> Cerca Cliente
                            </a>
                        </li>
                        <li class="nav-item">
                            <!-- Flusso booking-first via modale cliente -->
                             <a href="#" class="nav-link py-1 text-success small" data-bs-toggle="modal" data-bs-target="#clienteModal" onclick="document.getElementById('formCliente').setAttribute('data-provenienza', 'prenotazione'); document.getElementById('formCliente').reset(); document.getElementById('clienteIdModale').value='';">
                                <i class="bi bi-calendar-plus-fill"></i> Nuova Prenotazione
                            </a>
                        </li>
                        <?php if ($isAmministratore): ?>
                        <li class="nav-item">
                            <a href="#" class="nav-link py-1 text-primary small" data-bs-toggle="modal" data-bs-target="#strutturaModal">
                                <i class="bi bi-house-door-fill"></i> Nuova Struttura
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </li>

            <li class="nav-item mt-3">
                <span class="px-3 text-uppercase text-muted fw-bold" style="font-size: 0.65rem; letter-spacing: 0.5px;">Gestione</span>
            </li>
            <li class="nav-item mt-1">
                <a href="#calendar" class="nav-link" id="navPrenotazioni">
                    <i class="bi bi-calendar-check"></i>
                    <span>Prenotazioni</span>
                </a>
            </li>
            <li class="nav-item">
                <!-- COLLEGATO AL MODALE GESTIONE STRUTTURE -->
                <a href="#" class="nav-link" data-bs-toggle="modal" data-bs-target="#gestioneStruttureModal">
                    <i class="bi bi-house-door"></i>
                    <span>Strutture</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" id="navOspiti" data-bs-toggle="modal" data-bs-target="#gestioneOspitiModal">
                    <i class="bi bi-people"></i>
                    <span>Ospiti</span>
                </a>
            </li>
            <?php if ($isAmministratore): ?>
            <li class="nav-item">
                <a href="#" class="nav-link" data-bs-toggle="modal" data-bs-target="#utentiModal">
                    <i class="bi bi-person-gear"></i>
                    <span>Utenze dipendenti</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>

        <?php if ($isAmministratore): ?>
        <hr class="my-3 text-muted">

        <ul class="nav flex-column">
            <li class="nav-item">
                <a href="#" class="nav-link" data-bs-toggle="modal" data-bs-target="#impostazioniModal">
                    <i class="bi bi-gear"></i>
                    <span>Impostazioni</span>
                </a>
            </li>
        </ul>
        <?php endif; ?>
    </aside>

    <!-- Overlay scuro per mobile -->
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- 3. WRAPPER CONTENUTO PRINCIPALE -->
    <div class="main-wrapper">
        <main class="dashboard-content">
            
            <section class="dashboard-overview mb-3" aria-label="Riepilogo attività">
                <div class="row row-cols-2 row-cols-md-3 <?= $isAmministratore ? 'row-cols-xl-5' : 'row-cols-xl-3' ?> g-3">
                    <?php if ($isAmministratore): ?>
                        <div class="col">
                            <article class="card dashboard-metric h-100">
                                <div class="card-body">
                                    <div class="dashboard-metric-content">
                                        <div>
                                            <span class="dashboard-metric-label">Incassi mese</span>
                                            <strong class="dashboard-metric-value"><?= $statisticheDisponibili ? '€ ' . number_format($totaleMeseIncassato, 2, ',', '.') : 'N/D' ?></strong>
                                        </div>
                                        <span class="dashboard-metric-icon metric-revenue" aria-hidden="true"><i class="bi bi-cash-coin"></i></span>
                                    </div>
                                </div>
                            </article>
                        </div>
                        <div class="col">
                            <article class="card dashboard-metric h-100">
                                <div class="card-body">
                                    <div class="dashboard-metric-content">
                                        <div>
                                            <span class="dashboard-metric-label">Incassi anno</span>
                                            <strong class="dashboard-metric-value"><?= $statisticheDisponibili ? '€ ' . number_format($totaleAnnoIncassato, 2, ',', '.') : 'N/D' ?></strong>
                                        </div>
                                        <span class="dashboard-metric-icon metric-revenue" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
                                    </div>
                                </div>
                            </article>
                        </div>
                    <?php endif; ?>

                    <?php
                    $metricheOperative = [
                        ['Arrivi oggi', $arriviOggi, 'bi-box-arrow-in-down-right', 'metric-arrival'],
                        ['Partenze oggi', $partenzeOggi, 'bi-box-arrow-up-right', 'metric-departure'],
                        ['Soggiorni in corso', $soggiorniInCorso, 'bi-house-check', 'metric-staying'],
                    ];
                    foreach ($metricheOperative as [$etichettaMetrica, $valoreMetrica, $iconaMetrica, $classeMetrica]):
                    ?>
                        <div class="col">
                            <article class="card dashboard-metric h-100">
                                <div class="card-body">
                                    <div class="dashboard-metric-content">
                                        <div>
                                            <span class="dashboard-metric-label"><?= htmlspecialchars($etichettaMetrica, ENT_QUOTES, 'UTF-8') ?></span>
                                            <strong class="dashboard-metric-value"><?= $riepilogoDisponibile ? (int)$valoreMetrica : 'N/D' ?></strong>
                                        </div>
                                        <span class="dashboard-metric-icon <?= $classeMetrica ?>" aria-hidden="true"><i class="bi <?= $iconaMetrica ?>"></i></span>
                                    </div>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="row mt-3">
                    <div class="col-12 col-md-6 col-lg-4 ms-auto">
                        <div class="card structure-filter-card">
                            <div class="card-body">
                                <label for="selectStrutturaGlobal" class="form-label">Struttura attiva</label>
                                <select id="selectStrutturaGlobal" name="struttura_id" class="form-select">
                                    <option value="all" <?= ($strutturaSelezionata == 'all') ? 'selected' : '' ?>>Tutte le strutture</option>
                                    <?php foreach ($listaStrutture as $struttura): ?>
                                        <option value="<?= (int)$struttura['id'] ?>" <?= ($strutturaSelezionata == $struttura['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($struttura['nome'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- CARD CALENDARIO CON FILTRI ANNO E MESE CENTRATI -->
            <div class="card shadow-sm border-0 bg-white">
                <div class="card-header bg-white border-bottom-0 pt-3 px-3 pb-1">
                    <div class="d-flex align-items-center justify-content-center gap-2 gap-sm-3 flex-wrap">
                        
                        <span class="text-muted small fw-semibold d-none d-sm-inline">Periodo:</span>

                        <!-- Selettore Mese -->
                        <div class="input-group input-group-sm" style="width: 160px;">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-calendar-month"></i></span>
                            <select id="mese" class="form-select form-select-sm fw-bold border-start-0 bg-light shadow-none">
                                <?php
                                $meseSelezionato = isset($_GET['mese']) ? (int)$_GET['mese'] : date('n');
                                $mesi = [
                                    1 => 'Gennaio', 2 => 'Febbraio', 3 => 'Marzo', 4 => 'Aprile',
                                    5 => 'Maggio', 6 => 'Giugno', 7 => 'Luglio', 8 => 'Agosto',
                                    9 => 'Settembre', 10 => 'Ottobre', 11 => 'Novembre', 12 => 'Dicembre'
                                ];
                                foreach ($mesi as $numero => $nome) {
                                    $selected = ($numero == $meseSelezionato) ? 'selected' : '';
                                    echo "<option value='$numero' $selected>$nome</option>";
                                }
                                ?>
                            </select>
                        </div>

                        <!-- Selettore Anno -->
                        <div class="input-group input-group-sm" style="width: 150px;">
                            <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-calendar-event"></i></span>
                            <select id="anno" class="form-select form-select-sm fw-bold border-start-0 bg-light shadow-none text-center">
                                <?php
                                $annoSelezionato = isset($_GET['anno']) ? (int)$_GET['anno'] : date('Y');
                                for ($anno = date('Y') - 2; $anno <= date('Y') + 3; $anno++) {
                                    $selected = ($anno == $annoSelezionato) ? 'selected' : '';
                                    echo "<option value='$anno' $selected>$anno</option>";
                                }
                                ?>
                            </select>
                        </div>

                    </div>
                </div>

                <!-- Corpo del Calendario -->
                <div class="card-body p-2 p-md-3">
                    <div id="calendar">
                        <?php 
                        if (file_exists('includes/calendario.php')) {
                            include 'includes/calendario.php'; 
                        } else {
                            echo '<p class="text-muted text-center my-3">File calendario.php non trovato.</p>';
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- LEGENDA DINAMICA -->
            <div class="d-flex flex-wrap gap-3 mt-3 px-1">
                <?php foreach ($listaStrutture as $struttura): ?>
                    <small class="d-flex align-items-center gap-1 text-muted">
                        <span class="badge rounded-circle p-1" style="background-color: <?= !empty($struttura['colore']) ? htmlspecialchars($struttura['colore']) : '#29577B' ?>;"> </span> 
                        <?= htmlspecialchars($struttura['nome']) ?>
                    </small>
                <?php endforeach; ?>
            </div>
        </main>
    </div>

    <!-- MODALI -->
    <?php
    if (file_exists('includes/modals/modal_cliente.php')) { include 'includes/modals/modal_cliente.php'; }
    if (file_exists('includes/modals/modal_prenotazione.php')) { include 'includes/modals/modal_prenotazione.php'; }
    if (file_exists('includes/modals/modal_dettaglio.php')) { include 'includes/modals/modal_dettaglio.php'; }
    if (file_exists('includes/modals/modal_cerca_cliente.php')) { include 'includes/modals/modal_cerca_cliente.php'; }
    if ($isAmministratore && file_exists('includes/modals/modal_impostazioni.php')) { include 'includes/modals/modal_impostazioni.php'; }
    if ($isAmministratore && file_exists('includes/modals/modal_strutture.php')) { include 'includes/modals/modal_strutture.php'; }
    if (file_exists('includes/modals/modal_gestione_strutture.php')) { include 'includes/modals/modal_gestione_strutture.php'; }
    if (file_exists('includes/modals/modal_gestione_ospiti.php')) { include 'includes/modals/modal_gestione_ospiti.php'; }
    if ($isAmministratore && file_exists('includes/modals/modal_utenti.php')) { include 'includes/modals/modal_utenti.php'; }
    include 'includes/modals/modal_messaggio.php';
    ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/messaggi.js?v=<?= filemtime(__DIR__ . '/assets/js/messaggi.js') ?>"></script>
    <script src="assets/js/form-ux.js?v=<?= filemtime(__DIR__ . '/assets/js/form-ux.js') ?>"></script>
    <script src="assets/js/clienti.js?v=<?= filemtime(__DIR__ . '/assets/js/clienti.js') ?>"></script>
    <script src="assets/js/cerca_cliente.js?v=<?= filemtime(__DIR__ . '/assets/js/cerca_cliente.js') ?>"></script>
    <script src="assets/js/prenotazioni.js?v=<?= filemtime(__DIR__ . '/assets/js/prenotazioni.js') ?>"></script>
    <script src="assets/js/calendario.js?v=<?= filemtime(__DIR__ . '/assets/js/calendario.js') ?>"></script>
    <script src="assets/js/strutture.js?v=<?= filemtime(__DIR__ . '/assets/js/strutture.js') ?>"></script>
    <script src="assets/js/ospiti.js?v=<?= filemtime(__DIR__ . '/assets/js/ospiti.js') ?>"></script>
    <?php if ($isAmministratore): ?><script src="assets/js/utenti.js?v=<?= filemtime(__DIR__ . '/assets/js/utenti.js') ?>"></script><?php endif; ?>

    <script>
        const tokenLogout = document.querySelector('meta[name="csrf-token"]')?.content || '';
        document.getElementById('formLogout')?.addEventListener('submit', async event => {
            event.preventDefault();
            const response = await fetch('php/auth/logout.php', {
                method: 'POST',
                headers: { 'X-CSRF-Token': tokenLogout }
            });
            if (response.ok) window.location.href = 'login.php';
        });

        const sidebar = document.getElementById('sidebarMenu');
        const backdrop = document.getElementById('sidebarBackdrop');
        const toggleBtn = document.getElementById('sidebarToggle');
        const closeBtn = document.getElementById('sidebarCloseBtn');
        const navPrenotazioni = document.getElementById('navPrenotazioni');

        function toggleSidebar() {
            const isOpen = sidebar.classList.toggle('show');
            backdrop.classList.toggle('show', isOpen);
            toggleBtn?.setAttribute('aria-expanded', String(isOpen));
            toggleBtn?.setAttribute('aria-label', isOpen ? 'Chiudi menu di navigazione' : 'Apri menu di navigazione');
        }

        toggleBtn?.addEventListener('click', toggleSidebar);
        backdrop?.addEventListener('click', toggleSidebar);
        closeBtn?.addEventListener('click', toggleSidebar);
        navPrenotazioni?.addEventListener('click', () => {
            if (window.matchMedia('(max-width: 991.98px)').matches && sidebar?.classList.contains('show')) {
                toggleSidebar();
            }
        });
    </script>
</body>

</html>