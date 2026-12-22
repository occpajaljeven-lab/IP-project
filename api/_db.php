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

    $host = getenv('DB_HOST') ?: ($localConfig['host'] ?? '127.0.0.1');
    $port = getenv('DB_PORT') ?: ($localConfig['port'] ?? '4000');
    $dbname = getenv('DB_NAME') ?: ($localConfig['dbname'] ?? 'bakunacard');
    $username = getenv('DB_USER') ?: ($localConfig['username'] ?? 'root');
    $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($localConfig['password'] ?? '');
    $sslCa = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';

    $options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if (is_file($sslCa)) {
    $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
}

    $isRemoteTiDB = str_contains($host, 'tidbcloud.com');
    if ($isRemoteTiDB) {
        if ($sslCa !== '' && is_file($sslCa) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        }
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $sslCa !== '' && is_file($sslCa);
        }
    }

    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['dbname']};charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $username, $password, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('DB connection error: ' . $e->getMessage());
        $payload = ['error' => 'Database connection failed.'];
        if (getenv('APP_DEBUG') === '1') {
            $payload['details'] = $e->getMessage();
        }
        sendJson(500, $payload);
        exit;
    }
}

function sendJson(int $statusCode, array $payload): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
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