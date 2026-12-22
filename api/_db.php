<?php
// api/_db.php

function getDB(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $localFile = __DIR__ . '/config.local.php';
    $local = is_file($localFile) ? require $localFile : [];
    if (!is_array($local)) {
        $local = [];
    }

    // Environment variables first (server), then config.local.php, then XAMPP defaults
    $host = getenv('DB_HOST') ?: ($local['db_host'] ?? '127.0.0.1');
    $port = getenv('DB_PORT') ?: ($local['db_port'] ?? '3306');
    $name = getenv('DB_NAME') ?: ($local['db_name'] ?? 'bakunacard');
    $user = getenv('DB_USER') ?: ($local['db_user'] ?? 'root');
    $pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($local['db_pass'] ?? '');

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    // TiDB Cloud requires TLS
    if (str_ends_with($host, 'tidbcloud.com')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
    }

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('DB connection failed: ' . $e->getMessage());
        sendJson(500, ['error' => 'Database connection failed.']);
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