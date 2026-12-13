<?php
require_once __DIR__ . '/php/config/auth.php';
require_once __DIR__ . '/php/config/mailer.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');

if (guestmaster_current_user()) {
    header('Location: index.php');
    exit;
}

$errore = '';
$messaggio = '';
$accountVerificato = false;
$mostraConferma = false;
$tokenValore = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['token'] ?? '')
    : ($_GET['token'] ?? '');
$token = is_string($tokenValore) ? $tokenValore : '';
$tokenValido = preg_match('/\A[a-f0-9]{64}\z/i', $token) === 1;
if ($tokenValido) {
    $token = strtolower($token);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $tokenValido) {
    $stmtToken = $pdo->prepare(
        'SELECT user_id
         FROM email_verification_tokens
         WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP
         LIMIT 1'
    );
    $stmtToken->execute([':token_hash' => hash('sha256', $token)]);
    $mostraConferma = (bool)$stmtToken->fetchColumn();
    if (!$mostraConferma) {
        $errore = 'Il link non è valido o è scaduto. Puoi registrarti di nuovo per ricevere un nuovo link.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = $_POST['azione'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!is_string($csrfToken) || !hash_equals(guestmaster_csrf_token(), $csrfToken)) {
        $errore = 'Sessione scaduta. Ricarica la pagina e riprova.';
    } elseif ($azione === 'registra') {
        $nome = trim((string)($_POST['nome'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            $errore = 'Inserisci nome, email valida e una password di almeno 12 caratteri.';
        } else {
            try {
                $configEmail = guestmaster_password_reset_mail_config();
                $tokenNuovo = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $tokenNuovo);
                $userId = 0;
                $inviaEmail = false;

                $pdo->beginTransaction();
                $stmtUtente = $pdo->prepare(
                    'SELECT id, nome, attivo
                     FROM utenti
                     WHERE email = :email
                     LIMIT 1
                     FOR UPDATE'
                );
                $stmtUtente->execute([':email' => $email]);
                $utenteEsistente = $stmtUtente->fetch(PDO::FETCH_ASSOC);

                if (!$utenteEsistente) {
                    $stmtNuovoUtente = $pdo->prepare(
                        "INSERT INTO utenti (nome, email, password_hash, ruolo, attivo)
                         VALUES (:nome, :email, :password_hash, 'amministratore', 0)"
                    );
                    $stmtNuovoUtente->execute([
                        ':nome' => $nome,
                        ':email' => $email,
                        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $userId = (int)$pdo->lastInsertId();
                    $inviaEmail = true;
                } elseif ((int)$utenteEsistente['attivo'] === 0) {
                    $userId = (int)$utenteEsistente['id'];
                    $stmtRecente = $pdo->prepare(
                        'SELECT 1
                         FROM email_verification_tokens
                         WHERE user_id = :user_id
                           AND created_at > CURRENT_TIMESTAMP - INTERVAL 5 MINUTE
                         LIMIT 1'
                    );
                    $stmtRecente->execute([':user_id' => $userId]);
                    $inviaEmail = !(bool)$stmtRecente->fetchColumn();
                }

                if ($inviaEmail) {
                    $stmtToken = $pdo->prepare(
                        'INSERT INTO email_verification_tokens (user_id, token_hash, expires_at)
                         VALUES (:user_id, :token_hash, CURRENT_TIMESTAMP + INTERVAL 24 HOUR)
                         ON DUPLICATE KEY UPDATE
                             token_hash = :updated_token_hash,
                             created_at = CURRENT_TIMESTAMP,
                             expires_at = CURRENT_TIMESTAMP + INTERVAL 24 HOUR'
                    );
                    $stmtToken->execute([
                        ':user_id' => $userId,
                        ':token_hash' => $tokenHash,
                        ':updated_token_hash' => $tokenHash,
                    ]);
                }
                $pdo->commit();

                if ($inviaEmail) {
                    $verificationUrl = $configEmail['base_url']
                        . '/registrati.php?token=' . rawurlencode($tokenNuovo);
                    guestmaster_send_email_verification(
                        $configEmail,
                        $email,
                        $utenteEsistente ? $utenteEsistente['nome'] : $nome,
                        $verificationUrl
                    );
                }

                $messaggio = 'Se l’indirizzo può essere registrato, riceverai un link per confermare l’email. Controlla anche la cartella spam.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Account registration failed: ' . $e->getMessage());
                $errore = 'Non è stato possibile completare la richiesta. Controlla la configurazione email e riprova tra qualche minuto.';
            }
        }
    } elseif ($azione === 'conferma') {
        $tokenValido = preg_match('/\A[a-f0-9]{64}\z/i', $token) === 1;
        if (!$tokenValido) {
            $errore = 'Il link non è valido o è scaduto. Registrati di nuovo per ricevere un nuovo link.';
        } else {
            $lockAcquisito = (int)$pdo->query("SELECT GET_LOCK('guestmaster_first_admin', 10)")->fetchColumn() === 1;
            if (!$lockAcquisito) {
                $errore = 'Impossibile attivare l’account in questo momento. Riprova.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $stmtToken = $pdo->prepare(
                        'SELECT t.user_id
                         FROM email_verification_tokens t
                         INNER JOIN utenti u ON u.id = t.user_id AND u.attivo = 0
                         WHERE t.token_hash = :token_hash
                           AND t.expires_at > CURRENT_TIMESTAMP
                         LIMIT 1
                         FOR UPDATE'
                    );
                    $stmtToken->execute([':token_hash' => hash('sha256', strtolower($token))]);
                    $userId = (int)$stmtToken->fetchColumn();

                    if ($userId <= 0) {
                        $pdo->rollBack();
                        $errore = 'Il link non è valido o è scaduto. Registrati di nuovo per ricevere un nuovo link.';
                    } else {
                        $stmtPrimoAmministratore = $pdo->query(
                            "SELECT COUNT(*) FROM utenti
                             WHERE ruolo = 'amministratore' AND attivo = 1"
                        );
                        $primoAmministratore = (int)$stmtPrimoAmministratore->fetchColumn() === 0;

                        $stmtAttiva = $pdo->prepare(
                            "UPDATE utenti
                             SET attivo = 1
                             WHERE id = :id AND ruolo = 'amministratore' AND attivo = 0"
                        );
                        $stmtAttiva->execute([':id' => $userId]);

                        if ($primoAmministratore) {
                            $stmtStrutture = $pdo->prepare(
                                'UPDATE strutture SET amministratore_id = :id WHERE amministratore_id IS NULL'
                            );
                            $stmtStrutture->execute([':id' => $userId]);
                            $stmtClienti = $pdo->prepare(
                                'UPDATE clienti SET amministratore_id = :id WHERE amministratore_id IS NULL'
                            );
                            $stmtClienti->execute([':id' => $userId]);
                        }

                        $stmtEliminaToken = $pdo->prepare(
                            'DELETE FROM email_verification_tokens WHERE user_id = :user_id'
                        );
                        $stmtEliminaToken->execute([':user_id' => $userId]);
                        $pdo->commit();

                        $accountVerificato = true;
                        $mostraConferma = false;
                        $messaggio = 'Email confermata. Ora puoi accedere al tuo account.';
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Account email verification failed: ' . $e->getMessage());
                    $errore = 'Non è stato possibile attivare l’account. Riprova più tardi.';
                } finally {
                    $pdo->query("SELECT RELEASE_LOCK('guestmaster_first_admin')");
                }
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
    <title>Registrati - GuestMaster</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body class="bg-light">
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
        <section class="card border-0 shadow-sm w-100" style="max-width: 460px;">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h1 class="h3 fw-bold text-primary">Crea il tuo account</h1>
                    <p class="text-muted mb-0">GuestMaster</p>
                </div>

                <?php if ($errore !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errore, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($messaggio !== ''): ?>
                    <div class="alert alert-success" role="status"><?= htmlspecialchars($messaggio, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <?php if ($accountVerificato): ?>
                    <a class="btn btn-primary w-100" href="login.php">Vai all’accesso</a>
                <?php elseif ($mostraConferma): ?>
                    <p class="text-muted">Conferma il tuo indirizzo email per attivare l’account e accedere alle tue strutture.</p>
                    <form method="post" class="form-ux">
                        <input type="hidden" name="azione" value="conferma">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                        <button class="btn btn-primary w-100" type="submit">Conferma email</button>
                    </form>
                <?php else: ?>
                    <p class="text-muted">Crea un account amministratore indipendente. Per attivarlo dovrai confermare il tuo indirizzo email.</p>
                    <form method="post" class="form-ux">
                        <input type="hidden" name="azione" value="registra">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="mb-3">
                            <label for="nome" class="form-label">Nome</label>
                            <input id="nome" name="nome" class="form-control" autocomplete="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input id="email" name="email" type="email" class="form-control" autocomplete="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <input id="password" name="password" type="password" class="form-control" minlength="12" autocomplete="new-password" required>
                                <button type="button" class="btn btn-outline-secondary" id="togglePasswordVisibility" aria-controls="password" aria-label="Mostra password" title="Mostra password"><i class="bi bi-eye" id="passwordVisibilityIcon" aria-hidden="true"></i></button>
                            </div>
                            <div class="form-text">Almeno 12 caratteri.</div>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Registrati</button>
                    </form>
                <?php endif; ?>

                <div class="text-center mt-3">
                    <a href="login.php">Torna all’accesso</a>
                </div>
            </div>
        </section>
    </main>
    <script>
        const campoPassword = document.getElementById('password');
        const pulsanteVisibilitaPassword = document.getElementById('togglePasswordVisibility');
        const iconaVisibilitaPassword = document.getElementById('passwordVisibilityIcon');

        if (campoPassword && pulsanteVisibilitaPassword) {
            pulsanteVisibilitaPassword.addEventListener('click', () => {
                const mostraPassword = campoPassword.type === 'password';
                const etichetta = mostraPassword ? 'Nascondi password' : 'Mostra password';
                campoPassword.type = mostraPassword ? 'text' : 'password';
                iconaVisibilitaPassword?.classList.toggle('bi-eye', !mostraPassword);
                iconaVisibilitaPassword?.classList.toggle('bi-eye-slash', mostraPassword);
                pulsanteVisibilitaPassword.setAttribute('aria-label', etichetta);
                pulsanteVisibilitaPassword.setAttribute('title', etichetta);
            });
        }
    </script>
</body>
</html>
