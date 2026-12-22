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

    // Candidate configurations in priority order:
    // 1. Environment variables or config.local.php (if set)
    // 2. Local XAMPP defaults (127.0.0.1, root, empty password)
    // 3. Localhost socket/TCP fallback
    $candidates = [
        [
            'host' => getenv('DB_HOST') ?: ($localConfig['host'] ?? '127.0.0.1'),
            'dbname' => getenv('DB_NAME') ?: ($localConfig['dbname'] ?? 'bakunacard'),
            'username' => getenv('DB_USER') ?: ($localConfig['username'] ?? 'root'),
            'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($localConfig['password'] ?? ''),
        ],
        [
            'host' => '127.0.0.1',
            'dbname' => 'bakunacard',
            'username' => 'root',
            'password' => '',
        ],
        [
            'host' => 'localhost',
            'dbname' => 'bakunacard',
            'username' => 'root',
            'password' => '',
        ],
    ];

    foreach ($candidates as $cfg) {
        try {
            $dsn = "mysql:host={$cfg['host']};dbname={$cfg['dbname']};charset=utf8mb4";
            $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
            return $pdo;
        } catch (PDOException $e) {
            // Try next candidate configuration
        }
    }

    sendJson(500, ['error' => 'Database connection failed.']);
    exit;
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