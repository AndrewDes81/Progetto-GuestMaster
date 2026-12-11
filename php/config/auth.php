<?php
require_once __DIR__ . '/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('guestmaster_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function guestmaster_current_user()
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    if ($userId <= 0) {
        return null;
    }

    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT id, amministratore_id, nome, email, ruolo
         FROM utenti
         WHERE id = :id AND attivo = 1'
    );
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$user) {
        unset($_SESSION['user_id']);
    }

    return $user;
}

function guestmaster_login_user(array $user)
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
}

function guestmaster_require_api_user()
{
    $user = guestmaster_current_user();
    if (!$user) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Accesso richiesto.']);
        exit;
    }

    return $user;
}

function guestmaster_require_admin(array $user)
{
    if ($user['ruolo'] !== 'amministratore') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Permesso non sufficiente.']);
        exit;
    }
}

function guestmaster_tenant_id(array $user)
{
    return $user['ruolo'] === 'amministratore'
        ? (int)$user['id']
        : (int)$user['amministratore_id'];
}

function guestmaster_require_owned_structure($structureId, array $user)
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT id FROM strutture
         WHERE id = :id AND amministratore_id = :amministratore_id'
    );
    $stmt->execute([
        ':id' => (int)$structureId,
        ':amministratore_id' => guestmaster_tenant_id($user),
    ]);

    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Struttura non trovata o non accessibile.');
    }
}

function guestmaster_require_owned_client($clientId, array $user)
{
    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT id FROM clienti
         WHERE id = :id AND amministratore_id = :amministratore_id'
    );
    $stmt->execute([
        ':id' => (int)$clientId,
        ':amministratore_id' => guestmaster_tenant_id($user),
    ]);

    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Cliente non trovato o non accessibile.');
    }
}

function guestmaster_csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function guestmaster_require_csrf($tokenFromRequest = null)
{
    $provided = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $tokenFromRequest ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Richiesta non valida. Ricarica la pagina e riprova.']);
        exit;
    }
}
