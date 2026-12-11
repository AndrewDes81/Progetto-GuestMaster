<?php
// php/salva_impostazioni.php
require_once __DIR__ . '/config/auth.php';
$utente = guestmaster_require_api_user();
guestmaster_require_admin($utente);
guestmaster_require_csrf();

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Metodo non consentito.");
    }

    $struttura_id = isset($_POST['struttura_id']) ? (int)$_POST['struttura_id'] : 0;
    guestmaster_require_owned_structure($struttura_id, $utente);
    $modalita_ocr = $_POST['modalita_ocr'] ?? 'mock';
    $api_key_ocr = trim($_POST['api_key_ocr'] ?? '');

    $stmt = $pdo->prepare("
        UPDATE strutture 
        SET modalita_ocr = :modalita_ocr, 
            api_key_ocr = :api_key_ocr 
        WHERE id = :id AND amministratore_id = :amministratore_id
    ");
    $stmt->execute([
        ':modalita_ocr' => $modalita_ocr,
        ':api_key_ocr'  => $api_key_ocr,
        ':id'           => $struttura_id,
        ':amministratore_id' => guestmaster_tenant_id($utente),
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Impostazioni salvate con successo!'
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}