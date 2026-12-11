<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth.php';
$utente = guestmaster_require_api_user();

$query = isset($_GET['q']) ? trim($_GET['q']) : '';

try {
    if (strlen($query) < 2) {
        // Se digita meno di 2 caratteri, non restituiamo nulla per alleggerire
        echo json_encode([]);
        exit;
    }

    $sql = "SELECT id, nome, cognome, codice_fiscale, cellulare, email, indirizzo, citta 
            FROM clienti 
            WHERE amministratore_id = :amministratore_id AND (
               LOWER(nome) LIKE LOWER(:q_nome)
               OR LOWER(cognome) LIKE LOWER(:q_cognome)
               OR LOWER(cellulare) LIKE LOWER(:q_cellulare)
               OR LOWER(codice_fiscale) LIKE LOWER(:q_codice_fiscale))
            ORDER BY cognome, nome ASC 
            LIMIT 10";

    $stmt = $pdo->prepare($sql);
    // Usiamo i percentuali per la ricerca parziale (LIKE)
    $likeQuery = "%$query%";
    $stmt->execute([
        'q_nome' => $likeQuery,
        'q_cognome' => $likeQuery,
        'q_cellulare' => $likeQuery,
        'q_codice_fiscale' => $likeQuery,
        'amministratore_id' => guestmaster_tenant_id($utente),
    ]);
    $clienti = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($clienti);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["errore" => $e->getMessage()]);
}
?>