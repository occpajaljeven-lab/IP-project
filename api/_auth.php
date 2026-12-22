<?php
// api/_auth.php
require_once __DIR__ . '/_db.php';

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