<?php
// api/_auth.php
require_once __DIR__ . '/_db.php';

$allowedOrigins = [
    'https://frontend-quci30w1l-deploy-project4.vercel.app',
    'http://localhost:5173',
    'http://localhost:3000',
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-User-Id, Authorization');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/_db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireUser(PDO $pdo): array {
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId && !empty($_SERVER['HTTP_X_USER_ID'])) {
        $userId = (int) $_SERVER['HTTP_X_USER_ID'];
    }

    if (!$userId) {
        sendJson(401, ['error' => 'Unauthorized: missing user session or X-User-Id header.']);
    }

    $stmt = $pdo->prepare('SELECT id, full_name, email, role FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch();

    if (!$user) {
        sendJson(401, ['error' => 'Unauthorized: user not found.']);
    }

    return $user;
}

function requireHealthWorker(array $user): void {
    if (($user['role'] ?? '') !== 'health_worker') {
        sendJson(403, ['error' => 'Forbidden: health_worker role required.']);
    }
}