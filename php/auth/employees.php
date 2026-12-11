<?php
require_once __DIR__ . '/../config/auth.php';

$user = guestmaster_require_api_user();
guestmaster_require_admin($user);
$tenantId = guestmaster_tenant_id($user);
header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare(
            "SELECT id, nome, email, data_creazione
             FROM utenti
             WHERE amministratore_id = :amministratore_id AND ruolo = 'dipendente' AND attivo = 1
             ORDER BY nome, email"
        );
        $stmt->execute([':amministratore_id' => $tenantId]);
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new RuntimeException('Metodo non consentito.');
    }
    guestmaster_require_csrf();

    $input = $_POST;
    if (!$input) {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
    }

    $nome = trim((string)($input['nome'] ?? ''));
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
        throw new RuntimeException('Inserisci nome, email valida e una password di almeno 12 caratteri.');
    }

    $stmt = $pdo->prepare(
        "INSERT INTO utenti (amministratore_id, nome, email, password_hash, ruolo)
         VALUES (:amministratore_id, :nome, :email, :password_hash, 'dipendente')"
    );
    $stmt->execute([
        ':amministratore_id' => $tenantId,
        ':nome' => $nome,
        ':email' => $email,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    echo json_encode(['success' => true, 'message' => 'Utenza dipendente creata.']);
} catch (Throwable $e) {
    if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Esiste già un account con questa email.']);
    } else {
        if (http_response_code() < 400) {
            http_response_code(400);
        }
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}
