<?php
// php/strutture/get_strutture.php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();
$amministratoreId = guestmaster_tenant_id($utente);

try {
    $selectStrutture = $utente['ruolo'] === 'amministratore'
        ? 'SELECT * FROM strutture WHERE amministratore_id = :amministratore_id ORDER BY nome ASC'
        : 'SELECT id, nome, indirizzo, citta, provincia, cap, codice_cin, codice_cir
           FROM strutture WHERE amministratore_id = :amministratore_id ORDER BY nome ASC';
    $stmt = $pdo->prepare($selectStrutture);
    $stmt->execute([':amministratore_id' => $amministratoreId]);
    $strutture = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($strutture as &$struttura) {
        $selectStanze = $utente['ruolo'] === 'amministratore'
            ? 'SELECT * FROM stanze WHERE struttura_id = :id ORDER BY nome_stanza ASC'
            : 'SELECT id, struttura_id, nome_stanza, tipologia, posti_letto, note
               FROM stanze WHERE struttura_id = :id ORDER BY nome_stanza ASC';
        $stmtStanze = $pdo->prepare($selectStanze);
        $stmtStanze->execute([':id' => $struttura['id']]);
        $struttura['stanze'] = $stmtStanze->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode([
        'success' => true,
        'data'    => $strutture
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}
?>