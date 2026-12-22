<?php
// api/register.php
require_once __DIR__ . '/_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(405, ['error' => 'Method not allowed. Use POST.']);
}

$input = getJsonInput();

$fullName = trim((string)($input['full_name'] ?? ''));
$email    = trim((string)($input['email'] ?? ''));
$password = (string)($input['password'] ?? '');

if ($fullName === '' || $email === '' || $password === '') {
    sendJson(422, ['error' => 'Full name, email, and password are required.']);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendJson(422, ['error' => 'Please enter a valid email address.']);
}

if (strlen($password) < 6) {
    sendJson(422, ['error' => 'Password must be at least 6 characters.']);
}

$pdo = getDB();

// Check if email already exists
$check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$check->execute(['email' => $email]);
if ($check->fetch()) {
    sendJson(409, ['error' => 'An account with that email already exists.']);
}

// Force role to 'parent' so self-registration is strictly for parents
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare(
    'INSERT INTO users (full_name, email, password_hash, role) VALUES (:full_name, :email, :password_hash, :role)'
);
$stmt->execute([
    'full_name'     => $fullName,
    'email'         => $email,
    'password_hash' => $hash,
    'role'          => 'parent',
]);

$newId = (int)$pdo->lastInsertId();

sendJson(201, [
    'id'        => $newId,
    'full_name' => $fullName,
    'email'     => $email,
    'role'      => 'parent',
]);