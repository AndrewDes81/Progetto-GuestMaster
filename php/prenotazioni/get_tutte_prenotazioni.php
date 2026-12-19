<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();

try {
    $sql = "SELECT p.id, p.cliente_id, p.stanza_id, p.data_arrivo AS dal,
                   p.data_partenza AS al, p.numero_ospiti,
                   p.prezzo_totale AS costo_totale, p.caparra, p.stato, p.bozza_scadenza_at, p.note
            FROM prenotazioni p
            JOIN stanze s ON s.id = p.stanza_id
            JOIN strutture st ON st.id = s.struttura_id
            WHERE st.amministratore_id = :amministratore_id
            ORDER BY data_arrivo DESC";
            
    if ($utente['ruolo'] !== 'amministratore') {
        $sql = "SELECT p.id, p.cliente_id, p.stanza_id, p.data_arrivo AS dal,
                       p.data_partenza AS al, p.numero_ospiti, p.stato, p.note
                FROM prenotazioni p
                JOIN stanze s ON s.id = p.stanza_id
                JOIN strutture st ON st.id = s.struttura_id
                WHERE st.amministratore_id = :amministratore_id
                ORDER BY p.data_arrivo DESC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':amministratore_id' => guestmaster_tenant_id($utente)]);
    $prenotazioni = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($prenotazioni);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["errore" => $e->getMessage()]);
}
?>