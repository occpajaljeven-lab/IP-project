<?php
// api/doses.php
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

$pdo = getDB();
$user = requireUser($pdo);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $childId = isset($_GET['child_id']) ? (int) $_GET['child_id'] : 0;

        if ($user['role'] === 'health_worker') {
            if ($childId > 0) {
                $stmt = $pdo->prepare(
                    'SELECT d.*, v.name AS vaccine_name, u.full_name AS health_worker_name
                     FROM doses d
                     JOIN vaccines v ON v.id = d.vaccine_id
                     JOIN users u ON u.id = d.health_worker_id
                     WHERE d.child_id = :child_id
                     ORDER BY d.administered_date DESC, d.id DESC'
                );
                $stmt->execute(['child_id' => $childId]);
            } else {
                $stmt = $pdo->query(
                    'SELECT d.*, v.name AS vaccine_name, u.full_name AS health_worker_name
                     FROM doses d
                     JOIN vaccines v ON v.id = d.vaccine_id
                     JOIN users u ON u.id = d.health_worker_id
                     ORDER BY d.administered_date DESC, d.id DESC'
                );
            }
            sendJson(200, ['doses' => $stmt->fetchAll()]);
        }

        // Parent role: read-only access strictly to linked children
        if ($childId > 0) {
            $check = $pdo->prepare('SELECT id FROM children WHERE id = :cid AND parent_id = :pid LIMIT 1');
            $check->execute(['cid' => $childId, 'pid' => $user['id']]);
            if (!$check->fetch()) {
                sendJson(403, ['error' => 'Forbidden: child does not belong to your account.']);
            }

            $stmt = $pdo->prepare(
                'SELECT d.id, d.child_id, d.vaccine_id, d.dose_number, d.administered_date, d.created_at,
                        v.name AS vaccine_name
                 FROM doses d
                 JOIN vaccines v ON v.id = d.vaccine_id
                 WHERE d.child_id = :child_id
                 ORDER BY d.administered_date DESC'
            );
            $stmt->execute(['child_id' => $childId]);
            sendJson(200, ['doses' => $stmt->fetchAll()]);
        }

        $stmt = $pdo->prepare(
            'SELECT d.id, d.child_id, d.vaccine_id, d.dose_number, d.administered_date, d.created_at,
                    v.name AS vaccine_name
             FROM doses d
             JOIN vaccines v ON v.id = d.vaccine_id
             JOIN children c ON c.id = d.child_id
             WHERE c.parent_id = :parent_id
             ORDER BY d.administered_date DESC'
        );
        $stmt->execute(['parent_id' => $user['id']]);
        sendJson(200, ['doses' => $stmt->fetchAll()]);
        break;

    case 'POST':
        requireHealthWorker($user);
        $input = getJsonInput();

        $childId = isset($input['child_id']) ? (int) $input['child_id'] : 0;
        $vaccineId = isset($input['vaccine_id']) ? (int) $input['vaccine_id'] : 0;
        $doseNumber = isset($input['dose_number']) ? (int) $input['dose_number'] : 0;
        $administeredDate = trim((string) ($input['administered_date'] ?? ''));

        if ($childId <= 0 || $vaccineId <= 0 || $doseNumber <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $administeredDate)) {
            sendJson(422, [
                'error' => 'Validation error: child_id, vaccine_id, dose_number, and administered_date (YYYY-MM-DD) are required.',
            ]);
        }

        $cStmt = $pdo->prepare('SELECT id FROM children WHERE id = :id LIMIT 1');
        $cStmt->execute(['id' => $childId]);
        if (!$cStmt->fetch()) {
            sendJson(404, ['error' => 'Child not found.']);
        }

        $vStmt = $pdo->prepare('SELECT id FROM vaccines WHERE id = :id LIMIT 1');
        $vStmt->execute(['id' => $vaccineId]);
        if (!$vStmt->fetch()) {
            sendJson(404, ['error' => 'Vaccine not found.']);
        }

        assertUniqueDose($pdo, $childId, $vaccineId, $doseNumber);

        try {
            $ins = $pdo->prepare(
                'INSERT INTO doses (child_id, vaccine_id, dose_number, administered_date, health_worker_id)
                 VALUES (:child_id, :vaccine_id, :dose_number, :administered_date, :health_worker_id)'
            );
            $ins->execute([
                'child_id' => $childId,
                'vaccine_id' => $vaccineId,
                'dose_number' => $doseNumber,
                'administered_date' => $administeredDate,
                'health_worker_id' => $user['id'],
            ]);
        } catch (PDOException $e) {
            if ((int) $e->getCode() === 23000 || ($e->errorInfo[1] ?? null) === 1062) {
                sendJson(409, ['error' => 'Conflict: duplicate dose blocked by database.']);
            }
            sendJson(500, ['error' => 'Failed to save dose.']);
        }

        $newId = (int) $pdo->lastInsertId();
        $out = $pdo->prepare('SELECT * FROM doses WHERE id = :id');
        $out->execute(['id' => $newId]);

        sendJson(201, ['message' => 'Dose recorded.', 'dose' => $out->fetch()]);
        break;

    default:
        sendJson(405, ['error' => 'Method not allowed.']);
}