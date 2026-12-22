<?php
// api/vaccines.php
require_once __DIR__ . '/_auth.php';

$pdo = getDB();
requireUser($pdo);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $stmt = $pdo->query(
            'SELECT id, name, recommended_age_weeks, description, created_at
             FROM vaccines
             ORDER BY recommended_age_weeks ASC, id ASC'
        );
        sendJson(200, ['vaccines' => $stmt->fetchAll()]);
        break;

    default:
        sendJson(405, ['error' => 'Method not allowed.']);
}