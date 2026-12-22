<?php
// api/_db.php

function getDB(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $localConfigFile = __DIR__ . '/config.local.php';
    $localConfig = is_file($localConfigFile) ? require $localConfigFile : [];
    if (!is_array($localConfig)) {
        $localConfig = [];
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $sslCa = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
    if (is_file($sslCa) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    $envHost = getenv('DB_HOST');
    $candidates = [];

    if ($envHost !== false && $envHost !== '') {
        $candidates[] = [
            'host' => $envHost,
            'port' => getenv('DB_PORT') ?: ($localConfig['port'] ?? '4000'),
            'dbname' => getenv('DB_NAME') ?: ($localConfig['dbname'] ?? 'bakunacard'),
            'username' => getenv('DB_USER') ?: ($localConfig['username'] ?? 'root'),
            'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($localConfig['password'] ?? ''),
        ];
    } else {
        $candidates[] = [
            'host' => $localConfig['host'] ?? '127.0.0.1',
            'port' => $localConfig['port'] ?? '3306',
            'dbname' => $localConfig['dbname'] ?? 'bakunacard',
            'username' => $localConfig['username'] ?? 'root',
            'password' => $localConfig['password'] ?? '',
        ];
        $candidates[] = [
            'host' => '127.0.0.1',
            'port' => '3306',
            'dbname' => 'bakunacard',
            'username' => 'root',
            'password' => '',
        ];
    }

    $lastError = null;
    foreach ($candidates as $cfg) {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $cfg['host'],
                $cfg['port'],
                $cfg['dbname']
            );
            $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
            return $pdo;
        } catch (PDOException $e) {
            $lastError = $e->getMessage();
        }
    }

    if ($lastError !== null) {
        error_log('Database connection failed: ' . $lastError);
    }
    sendJson(500, ['error' => 'Database connection failed.']);
    exit;
}

function sendJson(int $statusCode, array $payload): void {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload);
    exit;
}

function getJsonInput(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendJson(400, ['error' => 'Invalid JSON body.']);
    }
    return $data;
}