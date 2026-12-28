<?php
// Auth API.  ?action=signup|login|logout|me
require __DIR__ . '/db.php';
cors();
start_session();

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$b = body();

if ($action === 'me') {
    if (empty($_SESSION['uid'])) out(['ok' => true, 'user' => null]);
    $st = db()->prepare('SELECT id, name, email, created_at FROM users WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    out(['ok' => true, 'user' => $st->fetch() ?: null]);
}

if ($method !== 'POST') fail('Use POST for this action', 405);

if ($action === 'signup') {
    $name  = trim((string)($b['name'] ?? ''));
    $email = strtolower(trim((string)($b['email'] ?? '')));
    $pass  = (string)($b['password'] ?? '');
    if ($name === '' || mb_strlen($name) > 100) fail('Please enter your name');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address');
    if (strlen($pass) < 6) fail('Password must be at least 6 characters');

    $st = db()->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetch()) fail('This email is already registered. Try logging in.', 409);

    db()->prepare('INSERT INTO users (name, email, pass_hash) VALUES (?, ?, ?)')
        ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
    $id = (int)db()->lastInsertId();
    ensure_candidate($id);

    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    out(['ok' => true, 'user' => ['id' => $id, 'name' => $name, 'email' => $email]]);
}

if ($action === 'login') {
    $email = strtolower(trim((string)($b['email'] ?? '')));
    $pass  = (string)($b['password'] ?? '');
    $st = db()->prepare('SELECT id, name, email, pass_hash FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !password_verify($pass, $u['pass_hash'])) fail('Wrong email or password', 401);

    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    out(['ok' => true, 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email']]]);
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    out(['ok' => true]);
}

fail('Unknown action', 404);
