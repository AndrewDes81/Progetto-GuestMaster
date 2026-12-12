<?php
$autoloadCandidates = [
    __DIR__ . '/../../vendor/autoload.php',
    '/opt/guestmaster/vendor/autoload.php',
];
$autoloadLoaded = false;
foreach ($autoloadCandidates as $autoloadPath) {
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
        $autoloadLoaded = true;
        break;
    }
}

if (!$autoloadLoaded) {
    throw new RuntimeException('Dipendenze email mancanti. Esegui composer install.');
}

function guestmaster_password_reset_mail_config()
{
    $readConfig = static function ($name, $default = '') {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return $value;
        }

        return $_SERVER[$name] ?? $_ENV[$name] ?? $default;
    };

    $config = [
        'base_url' => rtrim((string)$readConfig('APP_BASE_URL'), '/'),
        'host' => trim((string)$readConfig('MAIL_HOST')),
        'port' => filter_var($readConfig('MAIL_PORT', '587'), FILTER_VALIDATE_INT),
        'username' => (string)$readConfig('MAIL_USERNAME'),
        'password' => (string)$readConfig('MAIL_PASSWORD'),
        'encryption' => strtolower(trim((string)$readConfig('MAIL_ENCRYPTION', 'tls'))),
        'from_address' => trim((string)$readConfig('MAIL_FROM_ADDRESS')),
        'from_name' => trim((string)$readConfig('MAIL_FROM_NAME', 'GuestMaster')),
    ];

    $baseUrlParts = parse_url($config['base_url']);
    if (
        !$baseUrlParts
        || !in_array($baseUrlParts['scheme'] ?? '', ['http', 'https'], true)
        || empty($baseUrlParts['host'])
        || isset($baseUrlParts['user'])
        || isset($baseUrlParts['pass'])
        || isset($baseUrlParts['query'])
        || isset($baseUrlParts['fragment'])
    ) {
        throw new RuntimeException('APP_BASE_URL deve essere un URL pubblico valido.');
    }

    if (
        $config['host'] === ''
        || $config['username'] === ''
        || $config['password'] === ''
        || $config['port'] === false
        || $config['port'] < 1
        || $config['port'] > 65535
        || !in_array($config['encryption'], ['tls', 'ssl'], true)
        || !filter_var($config['from_address'], FILTER_VALIDATE_EMAIL)
        || $config['from_name'] === ''
        || preg_match('/[\r\n]/', $config['from_name'])
    ) {
        throw new RuntimeException('Configurazione SMTP incompleta o non valida.');
    }

    return $config;
}

function guestmaster_send_password_reset_email(array $config, string $address, string $name, string $resetUrl)
{
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = $config['encryption'] === 'ssl'
        ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = $config['port'];
    $mail->Timeout = 10;
    $mail->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
    $mail->setFrom($config['from_address'], $config['from_name']);
    $mail->addAddress($address, $name);
    $mail->isHTML(true);
    $mail->Subject = 'Reimpostazione password GuestMaster';

    $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->Body = '<p>Ciao ' . $safeName . ',</p>'
        . '<p>Hai richiesto di reimpostare la password del tuo account GuestMaster.</p>'
        . '<p><a href="' . $safeUrl . '">Imposta una nuova password</a></p>'
        . '<p>Il link scade tra un’ora. Se non hai richiesto la reimpostazione, ignora questa email.</p>';
    $mail->AltBody = "Ciao {$name},\n\n"
        . "Hai richiesto di reimpostare la password del tuo account GuestMaster.\n"
        . "Apri questo link entro un'ora: {$resetUrl}\n\n"
        . "Se non hai richiesto la reimpostazione, ignora questa email.";
    $mail->send();
}
