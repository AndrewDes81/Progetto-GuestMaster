<?php
$localConfigPath = __DIR__ . '/db.local.php';
$localConfig = [];

if (is_file($localConfigPath)) {
    $loadedConfig = require $localConfigPath;
    if (!is_array($loadedConfig)) {
        error_log('Database configuration file must return an array.');
        http_response_code(500);
        die('Configurazione database non valida.');
    }
    $localConfig = $loadedConfig;
}

$configValue = static function ($name, $localKey, $default = '') use ($localConfig) {
    $value = getenv($name);
    if ($value !== false && $value !== '') {
        return $value;
    }

    return $_SERVER[$name] ?? $_ENV[$name] ?? $localConfig[$localKey] ?? $default;
};

$host = $configValue('DB_HOST', 'host');
$port = $configValue('DB_PORT', 'port', '3306');
$db = $configValue('DB_NAME', 'name');
$user = $configValue('DB_USER', 'user');
$pass = $configValue('DB_PASSWORD', 'password');
$charset = 'utf8mb4';

if ($host === '' || $db === '' || $user === '' || $pass === '') {
    error_log('Database configuration is incomplete. Set DB_HOST, DB_NAME, DB_USER and DB_PASSWORD or create php/config/db.local.php.');
    http_response_code(500);
    die('Configurazione database incompleta.');
}

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Errore connessione database.');
}