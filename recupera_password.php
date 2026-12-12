<?php
require_once __DIR__ . '/php/config/auth.php';
require_once __DIR__ . '/php/config/mailer.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');

$errore = '';
$messaggio = '';
$richiestaInviata = false;
$passwordReimpostata = false;
$azione = '';
$tokenValore = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['token'] ?? '')
    : ($_GET['token'] ?? '');
$token = is_string($tokenValore) ? $tokenValore : '';
$tokenValido = preg_match('/\A[a-f0-9]{64}\z/i', $token) === 1;
if ($tokenValido) {
    $token = strtolower($token);
}

$mostraFormReimpostazione = false;
if ($tokenValido) {
    $stmtToken = $pdo->prepare(
        'SELECT user_id
         FROM password_reset_tokens
         WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP
         LIMIT 1'
    );
    $stmtToken->execute([':token_hash' => hash('sha256', $token)]);
    $mostraFormReimpostazione = (bool)$stmtToken->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azioneValore = $_POST['azione'] ?? '';
    $azione = is_string($azioneValore) ? $azioneValore : '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!is_string($csrfToken) || !hash_equals(guestmaster_csrf_token(), $csrfToken)) {
        $errore = 'Sessione scaduta. Ricarica la pagina e riprova.';
    } elseif ($azione === 'richiedi') {
        try {
            $configEmail = guestmaster_password_reset_mail_config();
        } catch (RuntimeException $e) {
            error_log('Password reset email configuration error: ' . $e->getMessage());
            $errore = 'Il servizio email non è ancora configurato. Contatta l’amministratore.';
        }

        if ($errore === '') {
            $emailValore = $_POST['email'] ?? '';
            $email = is_string($emailValore) ? strtolower(trim($emailValore)) : '';
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $stmtUtente = $pdo->prepare(
                    'SELECT id, nome, email
                     FROM utenti
                     WHERE email = :email AND attivo = 1
                     LIMIT 1'
                );
                $stmtUtente->execute([':email' => $email]);
                $utente = $stmtUtente->fetch(PDO::FETCH_ASSOC);

                if ($utente) {
                    $stmtLimite = $pdo->prepare(
                        'SELECT 1
                         FROM password_reset_tokens
                         WHERE user_id = :user_id
                           AND created_at > CURRENT_TIMESTAMP - INTERVAL 5 MINUTE
                         LIMIT 1'
                    );
                    $stmtLimite->execute([':user_id' => (int)$utente['id']]);
                    $richiestaRecente = (bool)$stmtLimite->fetchColumn();

                    if (!$richiestaRecente) {
                        $token = bin2hex(random_bytes(32));
                        $tokenHash = hash('sha256', $token);
                        $stmtSalvaToken = $pdo->prepare(
                            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                             VALUES (:user_id, :token_hash, CURRENT_TIMESTAMP + INTERVAL 1 HOUR)
                             ON DUPLICATE KEY UPDATE
                                 token_hash = :updated_token_hash,
                                 created_at = CURRENT_TIMESTAMP,
                                 expires_at = CURRENT_TIMESTAMP + INTERVAL 1 HOUR'
                        );
                        $stmtSalvaToken->execute([
                            ':user_id' => (int)$utente['id'],
                            ':token_hash' => $tokenHash,
                            ':updated_token_hash' => $tokenHash,
                        ]);

                        $resetUrl = $configEmail['base_url']
                            . '/recupera_password.php?token=' . rawurlencode($token);
                        try {
                            guestmaster_send_password_reset_email(
                                $configEmail,
                                $utente['email'],
                                $utente['nome'],
                                $resetUrl
                            );
                        } catch (PHPMailer\PHPMailer\Exception $e) {
                            error_log(
                                'Password reset email delivery failed for user '
                                . (int)$utente['id'] . ': ' . $e->getMessage()
                            );
                        }
                    }
                }
            }

            $richiestaInviata = true;
            $messaggio = 'Se l’indirizzo corrisponde a un account attivo, riceverai un link per reimpostare la password. Controlla anche la cartella spam.';
        }
    } elseif ($azione === 'reimposta') {
        $passwordValore = $_POST['password'] ?? '';
        $confermaPasswordValore = $_POST['conferma_password'] ?? '';
        $password = is_string($passwordValore) ? $passwordValore : '';
        $confermaPassword = is_string($confermaPasswordValore) ? $confermaPasswordValore : '';

        if (!$tokenValido) {
            $errore = 'Il link non è valido o è scaduto. Richiedi un nuovo link.';
        } elseif (strlen($password) < 12) {
            $errore = 'La password deve contenere almeno 12 caratteri.';
        } elseif ($password !== $confermaPassword) {
            $errore = 'Le password non coincidono.';
        } else {
            $pdo->beginTransaction();
            $stmtValidaToken = $pdo->prepare(
                'SELECT t.user_id
                 FROM password_reset_tokens t
                 INNER JOIN utenti u ON u.id = t.user_id AND u.attivo = 1
                 WHERE t.token_hash = :token_hash
                   AND t.expires_at > CURRENT_TIMESTAMP
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmtValidaToken->execute([':token_hash' => hash('sha256', $token)]);
            $userId = (int)$stmtValidaToken->fetchColumn();

            if ($userId <= 0) {
                $pdo->rollBack();
                $mostraFormReimpostazione = false;
                $errore = 'Il link non è valido o è scaduto. Richiedi un nuovo link.';
            } else {
                $stmtPassword = $pdo->prepare(
                    'UPDATE utenti SET password_hash = :password_hash WHERE id = :id AND attivo = 1'
                );
                $stmtPassword->execute([
                    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => $userId,
                ]);
                $stmtEliminaToken = $pdo->prepare(
                    'DELETE FROM password_reset_tokens WHERE user_id = :user_id'
                );
                $stmtEliminaToken->execute([':user_id' => $userId]);
                $pdo->commit();

                $passwordReimpostata = true;
                $mostraFormReimpostazione = false;
                $messaggio = 'Password aggiornata. Ora puoi accedere con la nuova password.';
            }
        }
    }
}

$csrfToken = guestmaster_csrf_token();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Recupera password - GuestMaster</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body class="bg-light">
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
        <section class="card border-0 shadow-sm w-100" style="max-width: 460px;">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h1 class="h3 fw-bold text-primary">Recupera password</h1>
                    <p class="text-muted mb-0">GuestMaster</p>
                </div>

                <?php if ($errore !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errore, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($messaggio !== ''): ?>
                    <div class="alert alert-<?= $richiestaInviata || $passwordReimpostata ? 'success' : 'info' ?>" role="status">
                        <?= htmlspecialchars($messaggio, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <?php if ($passwordReimpostata): ?>
                    <a class="btn btn-primary w-100" href="login.php">Vai all’accesso</a>
                <?php elseif ($mostraFormReimpostazione): ?>
                    <p class="text-muted">Scegli una nuova password di almeno 12 caratteri.</p>
                    <form method="post" class="form-ux">
                        <input type="hidden" name="azione" value="reimposta">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="mb-3">
                            <label for="password" class="form-label">Nuova password</label>
                            <input id="password" name="password" type="password" class="form-control" minlength="12" autocomplete="new-password" required>
                        </div>
                        <div class="mb-4">
                            <label for="conferma_password" class="form-label">Conferma password</label>
                            <input id="conferma_password" name="conferma_password" type="password" class="form-control" minlength="12" autocomplete="new-password" required>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Reimposta password</button>
                    </form>
                <?php else: ?>
                    <p class="text-muted">Inserisci l’email associata al tuo account. Ti invieremo un link per reimpostare la password.</p>
                    <form method="post" class="form-ux">
                        <input type="hidden" name="azione" value="richiedi">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="mb-4">
                            <label for="email" class="form-label">Email</label>
                            <input id="email" name="email" type="email" class="form-control" autocomplete="email" required>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Invia link di recupero</button>
                    </form>
                <?php endif; ?>

                <div class="text-center mt-3">
                    <a href="login.php">Torna all’accesso</a>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
