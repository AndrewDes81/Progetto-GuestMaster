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
    $localConfigPath = __DIR__ . '/mail.local.php';
    $localConfig = [];
    if (is_file($localConfigPath)) {
        $loadedConfig = require $localConfigPath;
        if (!is_array($loadedConfig)) {
            error_log('Local mail configuration file must return an array.');
            throw new RuntimeException('Il file di configurazione email non è valido.');
        }
        $localConfig = $loadedConfig;
    }

    $readConfig = static function ($name, $localKey, $default = '') use ($localConfig) {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return $value;
        }

        foreach ([$_SERVER[$name] ?? null, $_ENV[$name] ?? null] as $value) {
            if ((is_string($value) || is_int($value)) && (string)$value !== '') {
                return $value;
            }
        }

        return $localConfig[$localKey] ?? $default;
    };

    $config = [
        'base_url' => rtrim((string)$readConfig('APP_BASE_URL', 'base_url'), '/'),
        'host' => trim((string)$readConfig('MAIL_HOST', 'host')),
        'port' => filter_var($readConfig('MAIL_PORT', 'port', '587'), FILTER_VALIDATE_INT),
        'username' => (string)$readConfig('MAIL_USERNAME', 'username'),
        'password' => (string)$readConfig('MAIL_PASSWORD', 'password'),
        'encryption' => strtolower(trim((string)$readConfig('MAIL_ENCRYPTION', 'encryption', 'tls'))),
        'from_address' => trim((string)$readConfig('MAIL_FROM_ADDRESS', 'from_address')),
        'from_name' => trim((string)$readConfig('MAIL_FROM_NAME', 'from_name', 'GuestMaster')),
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

function guestmaster_send_email_verification(array $config, string $address, string $name, string $verificationUrl)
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
    $mail->Subject = 'Conferma il tuo account GuestMaster';

    $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->Body = '<p>Ciao ' . $safeName . ',</p>'
        . '<p>Conferma il tuo indirizzo email per attivare il tuo account GuestMaster.</p>'
        . '<p><a href="' . $safeUrl . '">Conferma indirizzo email</a></p>'
        . '<p>Il link scade tra 24 ore. Se non hai richiesto la registrazione, ignora questa email.</p>';
    $mail->AltBody = "Ciao {$name},\n\n"
        . "Conferma il tuo indirizzo email per attivare il tuo account GuestMaster.\n"
        . "Apri questo link entro 24 ore: {$verificationUrl}\n\n"
        . "Se non hai richiesto la registrazione, ignora questa email.";
    $mail->send();
}
