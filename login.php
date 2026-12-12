<?php
require_once __DIR__ . '/php/config/auth.php';

if (guestmaster_current_user()) {
    header('Location: index.php');
    exit;
}

$errore = '';
$primoAmministratore = (int)$pdo->query('SELECT COUNT(*) FROM utenti')->fetchColumn() === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = $_POST['azione'] ?? 'login';
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(guestmaster_csrf_token(), $token)) {
        $errore = 'Sessione scaduta. Ricarica la pagina e riprova.';
    } elseif ($azione === 'registra_amministratore') {
        $lockAcquisito = (int)$pdo->query("SELECT GET_LOCK('guestmaster_first_admin', 10)")->fetchColumn() === 1;
        if (!$lockAcquisito) {
            $errore = 'Impossibile completare la registrazione in questo momento. Riprova.';
        } else {
            try {
                $nome = trim((string)($_POST['nome'] ?? ''));
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $password = (string)($_POST['password'] ?? '');

                if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
                    throw new RuntimeException('Inserisci nome, email valida e una password di almeno 12 caratteri.');
                }

                $pdo->beginTransaction();
                if ((int)$pdo->query('SELECT COUNT(*) FROM utenti')->fetchColumn() !== 0) {
                    throw new RuntimeException('La registrazione del primo amministratore è già stata completata.');
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO utenti (nome, email, password_hash, ruolo)
                     VALUES (:nome, :email, :password_hash, 'amministratore')"
                );
                $stmt->execute([
                    ':nome' => $nome,
                    ':email' => $email,
                    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $adminId = (int)$pdo->lastInsertId();

                $stmtStrutture = $pdo->prepare(
                    'UPDATE strutture SET amministratore_id = :id WHERE amministratore_id IS NULL'
                );
                $stmtStrutture->execute([':id' => $adminId]);
                $stmtClienti = $pdo->prepare(
                    'UPDATE clienti SET amministratore_id = :id WHERE amministratore_id IS NULL'
                );
                $stmtClienti->execute([':id' => $adminId]);
                $pdo->commit();

                guestmaster_login_user(['id' => $adminId]);
                header('Location: index.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errore = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Impossibile creare l’account amministratore.';
                error_log('Initial administrator registration failed: ' . $e->getMessage());
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('guestmaster_first_admin')");
            }
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare(
            'SELECT id, nome, email, password_hash, ruolo, amministratore_id
             FROM utenti WHERE email = :email AND attivo = 1 LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password_hash'])) {
            guestmaster_login_user($user);
            header('Location: index.php');
            exit;
        }

        $errore = 'Email o password non corretti.';
    }
}

$csrfToken = guestmaster_csrf_token();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Accesso - GuestMaster</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body class="bg-light">
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
        <section class="card border-0 shadow-sm w-100" style="max-width: 460px;">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="fs-1 text-primary"><i class="bi bi-key-fill" aria-hidden="true"></i></div>
                    <h1 class="h3 fw-bold text-primary">GuestMaster</h1>
                    <p class="text-muted mb-0">Property &amp; Reservation Manager</p>
                </div>

                <?php if ($errore !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($errore, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <?php if ($primoAmministratore): ?>
                    <h2 class="h5 mb-3">Registra il primo amministratore</h2>
                    <p class="small text-muted">Questo modulo è disponibile solo finché non viene creato il primo account.</p>
                    <form method="post" class="form-ux">
                        <input type="hidden" name="azione" value="registra_amministratore">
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
                        <button class="btn btn-primary w-100" type="submit">Crea account amministratore</button>
                    </form>
                <?php else: ?>
                    <h2 class="h5 mb-3">Accedi al tuo account</h2>
                    <form method="post" class="form-ux">
                        <input type="hidden" name="azione" value="login">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input id="email" name="email" type="email" class="form-control" autocomplete="username" required>
                        </div>
                        <div class="mb-4">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required>
                                <button type="button" class="btn btn-outline-secondary" id="togglePasswordVisibility" aria-controls="password" aria-label="Mostra password" title="Mostra password"><i class="bi bi-eye" id="passwordVisibilityIcon" aria-hidden="true"></i></button>
                            </div>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Accedi</button>
                    </form>
                    <div class="text-center mt-3">
                        <a href="recupera_password.php">Password dimenticata?</a>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>
    <script src="assets/js/form-ux.js?v=<?= filemtime(__DIR__ . '/assets/js/form-ux.js') ?>"></script>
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
