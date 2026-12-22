<?php
// api/_rules.php

function validateNewChild(PDO $pdo, array $input): array {
    $parentId = isset($input['parent_id']) ? (int) $input['parent_id'] : 0;
    $firstName = trim((string) ($input['first_name'] ?? ''));
    $lastName = trim((string) ($input['last_name'] ?? ''));
    $birthDate = trim((string) ($input['birth_date'] ?? ''));
    $gender = trim((string) ($input['gender'] ?? ''));
    $status = trim((string) ($input['status'] ?? 'active'));

    $errors = [];
    if ($parentId <= 0) $errors[] = 'parent_id is required.';
    if ($firstName === '') $errors[] = 'first_name is required.';
    if ($lastName === '') $errors[] = 'last_name is required.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate)) {
        $errors[] = 'birth_date must be YYYY-MM-DD.';
    } else {
        $dt = DateTime::createFromFormat('Y-m-d', $birthDate);
        if (!$dt || $dt->format('Y-m-d') !== $birthDate) {
            $errors[] = 'birth_date is invalid.';
        } elseif ($dt > new DateTime('today')) {
            $errors[] = 'birth_date cannot be in the future.';
        }
    }
    if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        $errors[] = 'gender must be Male, Female, or Other.';
    }
    if (!in_array($status, ['active', 'inactive'], true)) {
        $errors[] = 'status must be active or inactive.';
    }

    if ($errors) {
        sendJson(422, ['error' => 'Validation error.', 'details' => $errors]);
    }

    $stmt = $pdo->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $parentId]);
    $parent = $stmt->fetch();

    if (!$parent) {
        sendJson(404, ['error' => 'Parent account not found.']);
    }
    if ($parent['role'] !== 'parent') {
        sendJson(422, ['error' => 'parent_id must belong to a parent user.']);
    }

    return [
        'parent_id' => $parentId,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'birth_date' => $birthDate,
        'gender' => $gender,
        'status' => $status,
    ];
}

function assertUniqueDose(PDO $pdo, int $childId, int $vaccineId, int $doseNumber): void {
    $stmt = $pdo->prepare(
        'SELECT id FROM doses
         WHERE child_id = :child_id AND vaccine_id = :vaccine_id AND dose_number = :dose_number
         LIMIT 1'
    );
    $stmt->execute([
        'child_id' => $childId,
        'vaccine_id' => $vaccineId,
        'dose_number' => $doseNumber,
    ]);

    if ($stmt->fetch()) {
        sendJson(409, [
            'error' => 'Conflict: this dose_number is already recorded for this child and vaccine.',
        ]);
    }
}

function computeSchedule(PDO $pdo, array $child): array {
    $birth = new DateTime($child['birth_date']);
    $today = new DateTime('today');

    $vaccines = $pdo->query(
        'SELECT id, name, recommended_age_weeks FROM vaccines ORDER BY recommended_age_weeks ASC, id ASC'
    )->fetchAll();

    $doseStmt = $pdo->prepare(
        'SELECT dose_number, administered_date, health_worker_id
         FROM doses
         WHERE child_id = :child_id AND vaccine_id = :vaccine_id
         ORDER BY dose_number ASC'
    );

    $result = [];
    foreach ($vaccines as $v) {
        $due = clone $birth;
        $due->modify('+' . (int) $v['recommended_age_weeks'] . ' weeks');

        $doseStmt->execute([
            'child_id' => $child['id'],
            'vaccine_id' => $v['id'],
        ]);
        $doses = $doseStmt->fetchAll();

        $overdue = (count($doses) === 0) && ($due < $today);

        $result[] = [
            'vaccine_id' => (int) $v['id'],
            'vaccine_name' => $v['name'],
            'recommended_age_weeks' => (int) $v['recommended_age_weeks'],
            'due_date' => $due->format('Y-m-d'),
            'status' => count($doses) > 0 ? 'completed' : ($overdue ? 'overdue' : 'upcoming'),
            'recorded_doses' => $doses,
        ];
    }

    return $result;
}