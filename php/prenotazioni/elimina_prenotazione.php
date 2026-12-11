<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();
guestmaster_require_csrf();

try {
    // Leggiamo l'ID inviato via POST o GET
    $input = json_decode(file_get_contents('php://input'), true);
    $id = isset($input['id']) ? (int)$input['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);

    if ($id <= 0) {
        throw new Exception('ID prenotazione non valido.');
    }

    $tenantId = guestmaster_tenant_id($utente);
    $stmt = $pdo->prepare(
        'DELETE p FROM prenotazioni p
         JOIN stanze s ON s.id = p.stanza_id
         JOIN strutture st ON st.id = s.struttura_id
         WHERE p.id = :id AND st.amministratore_id = :amministratore_id'
    );
    $stmt->execute([':id' => $id, ':amministratore_id' => $tenantId]);

    if ($stmt->rowCount() === 0) {
        throw new Exception('Prenotazione non trovata.');
    }

    echo json_encode([
        'success' => true,
        'message' => 'Prenotazione eliminata con successo.'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}