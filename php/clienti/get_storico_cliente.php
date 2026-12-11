<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();

$cliente_id = isset($_GET['cliente_id']) ? intval($_GET['cliente_id']) : 0;

try {
    $importi = $utente['ruolo'] === 'amministratore'
        ? ', p.prezzo_totale AS costo_totale, p.caparra'
        : '';
    $sql = "SELECT p.id, p.data_arrivo AS dal, p.data_partenza AS al,
                   p.stato $importi, s.nome as nome_stanza
            FROM prenotazioni p
            JOIN stanze s ON p.stanza_id = s.id
            JOIN strutture st ON st.id = s.struttura_id
            JOIN clienti c ON c.id = p.cliente_id
            WHERE p.cliente_id = :cliente_id
              AND c.amministratore_id = :client_admin_id
              AND st.amministratore_id = :structure_admin_id
            ORDER BY p.data_arrivo DESC";

    $stmt = $pdo->prepare($sql);
    $tenantId = guestmaster_tenant_id($utente);
    $stmt->execute([
        'cliente_id' => $cliente_id,
        'client_admin_id' => $tenantId,
        'structure_admin_id' => $tenantId,
    ]);
    $storico = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($storico);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["errore" => $e->getMessage()]);
}
?>