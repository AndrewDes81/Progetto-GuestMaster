<?php
header('Content-Type: application/json; charset=utf-8');

// Correggiamo il percorso per includere il file di configurazione corretto
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/regole_pagamento.php';
$utente = guestmaster_require_api_user();

try {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        throw new Exception('ID prenotazione non valido.');
    }

    $importi = $utente['ruolo'] === 'amministratore'
        ? ', p.prezzo_listino AS costo_listino, p.sconto_percentuale,
           p.prezzo_totale AS costo_totale, p.caparra, p.saldo_versato, p.saldo'
        : '';
    $sqlP = "SELECT p.id, p.cliente_id, p.stanza_id, s.struttura_id,
                    s.nome_stanza, st.nome AS struttura_nome,
                    st.indirizzo AS struttura_indirizzo, st.citta AS struttura_citta,
                    p.data_arrivo AS dal, p.data_partenza AS al,
                    p.numero_ospiti $importi, p.stato,
                    CASE
                        WHEN p.bozza_scadenza_at IS NOT NULL THEN p.bozza_scadenza_at
                        WHEN DATE_ADD(p.data_creazione, INTERVAL 24 HOUR) > UTC_TIMESTAMP()
                            THEN DATE_ADD(p.data_creazione, INTERVAL 24 HOUR)
                        ELSE NULL
                    END AS bozza_scadenza_at,
                    p.note,
                    c.id AS cliente_dati_id, c.nome AS cliente_nome,
                    c.cognome AS cliente_cognome, c.codice_fiscale AS cliente_codice_fiscale,
                    c.cellulare AS cliente_cellulare, c.email AS cliente_email,
                    c.indirizzo AS cliente_indirizzo, c.citta AS cliente_citta
             FROM prenotazioni p
             JOIN stanze s ON s.id = p.stanza_id
             JOIN strutture st ON st.id = s.struttura_id
             LEFT JOIN clienti c ON c.id = p.cliente_id
                                  AND c.amministratore_id = :client_admin_id
             WHERE p.id = :id AND st.amministratore_id = :structure_admin_id";
    $stmtP = $pdo->prepare($sqlP);
    $tenantId = guestmaster_tenant_id($utente);
    $stmtP->execute([
        'id' => $id,
        'client_admin_id' => $tenantId,
        'structure_admin_id' => $tenantId,
    ]);
    $prenotazioneTrovata = $stmtP->fetch(PDO::FETCH_ASSOC);

    if (!$prenotazioneTrovata) {
        throw new Exception('Prenotazione non trovata.');
    }
    $prenotazioneTrovata['stato'] = normalizzaStatoPrenotazione($prenotazioneTrovata['stato']);

    $clienteTrovato = null;
    if ($prenotazioneTrovata['cliente_dati_id'] !== null) {
        $clienteTrovato = [
            'id' => $prenotazioneTrovata['cliente_dati_id'],
            'nome' => $prenotazioneTrovata['cliente_nome'],
            'cognome' => $prenotazioneTrovata['cliente_cognome'],
            'codice_fiscale' => $prenotazioneTrovata['cliente_codice_fiscale'],
            'cellulare' => $prenotazioneTrovata['cliente_cellulare'],
            'email' => $prenotazioneTrovata['cliente_email'],
            'indirizzo' => $prenotazioneTrovata['cliente_indirizzo'],
            'citta' => $prenotazioneTrovata['cliente_citta'],
        ];
    }

    unset(
        $prenotazioneTrovata['cliente_dati_id'],
        $prenotazioneTrovata['cliente_nome'],
        $prenotazioneTrovata['cliente_cognome'],
        $prenotazioneTrovata['cliente_codice_fiscale'],
        $prenotazioneTrovata['cliente_cellulare'],
        $prenotazioneTrovata['cliente_email'],
        $prenotazioneTrovata['cliente_indirizzo'],
        $prenotazioneTrovata['cliente_citta']
    );

    // Restituiamo il JSON pulito al frontend
    echo json_encode([
        'success' => true,
        'prenotazione' => $prenotazioneTrovata,
        'cliente' => $clienteTrovato
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>