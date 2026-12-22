<?php
// api/children.php
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

$pdo = getDB();
$user = requireUser($pdo);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($user['role'] === 'health_worker') {
            $children = $pdo->query(
                'SELECT id, parent_id, first_name, last_name, birth_date, gender, status, created_at
                 FROM children
                 ORDER BY id DESC'
            )->fetchAll();
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, parent_id, first_name, last_name, birth_date, gender, status, created_at
                 FROM children
                 WHERE parent_id = :parent_id
                 ORDER BY id DESC'
            );
            $stmt->execute(['parent_id' => $user['id']]);
            $children = $stmt->fetchAll();
        }

        foreach ($children as &$child) {
            $child['schedule'] = computeSchedule($pdo, $child);
            $child['has_overdue'] = count(array_filter(
                $child['schedule'],
                fn($item) => $item['status'] === 'overdue'
            )) > 0;
        }
        unset($child);

        sendJson(200, ['children' => $children]);
        break;

    case 'POST':
        requireHealthWorker($user);
        $data = validateNewChild($pdo, getJsonInput());

        $stmt = $pdo->prepare(
            'INSERT INTO children (parent_id, first_name, last_name, birth_date, gender, status)
             VALUES (:parent_id, :first_name, :last_name, :birth_date, :gender, :status)'
        );
        $stmt->execute($data);

        $newId = (int) $pdo->lastInsertId();
        $fetch = $pdo->prepare('SELECT * FROM children WHERE id = :id');
        $fetch->execute(['id' => $newId]);
        $child = $fetch->fetch();
        $child['schedule'] = computeSchedule($pdo, $child);

        sendJson(201, ['message' => 'Child registered.', 'child' => $child]);
        break;

    default:
        sendJson(405, ['error' => 'Method not allowed.']);
}