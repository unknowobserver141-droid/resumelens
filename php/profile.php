<?php
// Candidate profile CRUD + resume storage.
//   GET                      -> profile + resume list
//   GET  ?resume_id=ID       -> one resume with raw_text
//   POST ?action=resume      -> save parsed resume text {file_name, raw_text}
//   POST ?action=autofill    -> fill EMPTY profile fields from a parsed resume
//   PUT  (or POST)           -> update profile {name, phone, education, exp_years, skills[]}
//   DELETE                   -> reset profile fields   |  DELETE ?resume_id=ID -> delete a resume
require __DIR__ . '/db.php';
cors();
$uid = require_login();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

function profile_out(int $uid): array {
    $u = db()->prepare('SELECT name, email FROM users WHERE id = ?');
    $u->execute([$uid]);
    $user = $u->fetch();
    $c = ensure_candidate($uid);
    return [
        'name' => $user['name'], 'email' => $user['email'],
        'phone' => $c['phone'] ?? '', 'education' => $c['education'] ?? '',
        'exp_years' => (float)($c['exp_years'] ?? 0), 'skills' => jdec($c['skills']),
    ];
}

if ($method === 'GET') {
    if (isset($_GET['resume_id'])) {
        $st = db()->prepare('SELECT id, file_name, raw_text, uploaded_at FROM resumes WHERE id = ? AND user_id = ?');
        $st->execute([(int)$_GET['resume_id'], $uid]);
        $r = $st->fetch();
        if (!$r) fail('Resume not found', 404);
        out(['ok' => true, 'resume' => $r]);
    }
    $st = db()->prepare('SELECT id, file_name, uploaded_at, CHAR_LENGTH(raw_text) AS chars FROM resumes WHERE user_id = ? ORDER BY id DESC');
    $st->execute([$uid]);
    out(['ok' => true, 'profile' => profile_out($uid), 'resumes' => $st->fetchAll()]);
}

$b = body();

if ($method === 'POST' && $action === 'resume') {
    $file = mb_substr(trim((string)($b['file_name'] ?? 'resume.pdf')), 0, 255);
    $text = trim((string)($b['raw_text'] ?? ''));
    if (mb_strlen($text) < 40) fail('Resume text is too short to analyse');
    $text = mb_substr($text, 0, 200000);
    db()->prepare('INSERT INTO resumes (user_id, file_name, raw_text) VALUES (?, ?, ?)')->execute([$uid, $file, $text]);
    out(['ok' => true, 'resume_id' => (int)db()->lastInsertId()], 201);
}

if ($method === 'POST' && $action === 'autofill') {
    $c = ensure_candidate($uid);
    $phone = $c['phone'] ?: mb_substr(trim((string)($b['phone'] ?? '')), 0, 30);
    $edu   = $c['education'] ?: mb_substr(trim((string)($b['education'] ?? '')), 0, 150);
    $exp   = ((float)$c['exp_years'] > 0) ? (float)$c['exp_years'] : max(0, min(60, (float)($b['exp_years'] ?? 0)));
    $skills = array_slice(array_values(array_unique(array_merge(jdec($c['skills']), norm_skills($b['skills'] ?? [])))), 0, 80);
    db()->prepare('UPDATE candidates SET phone = ?, education = ?, exp_years = ?, skills = ? WHERE user_id = ?')
        ->execute([$phone, $edu, $exp, json_encode($skills, JSON_UNESCAPED_UNICODE), $uid]);
    out(['ok' => true, 'profile' => profile_out($uid)]);
}

if ($method === 'PUT' || $method === 'POST') {
    ensure_candidate($uid);
    $name = trim((string)($b['name'] ?? ''));
    $phone = mb_substr(trim((string)($b['phone'] ?? '')), 0, 30);
    $edu = mb_substr(trim((string)($b['education'] ?? '')), 0, 150);
    $exp = (float)($b['exp_years'] ?? 0);
    if ($exp < 0 || $exp > 60) fail('Experience must be between 0 and 60 years');
    if ($phone !== '' && !preg_match('/^[0-9+()\-\s.]{6,30}$/', $phone)) fail('Phone number looks invalid');
    $skills = array_slice(norm_skills($b['skills'] ?? []), 0, 80);
    if ($name !== '') {
        if (mb_strlen($name) > 100) fail('Name is too long');
        db()->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$name, $uid]);
    }
    db()->prepare('UPDATE candidates SET phone = ?, education = ?, exp_years = ?, skills = ? WHERE user_id = ?')
        ->execute([$phone, $edu, $exp, json_encode($skills, JSON_UNESCAPED_UNICODE), $uid]);
    out(['ok' => true, 'profile' => profile_out($uid)]);
}

if ($method === 'DELETE') {
    if (isset($_GET['resume_id'])) {
        $st = db()->prepare('DELETE FROM resumes WHERE id = ? AND user_id = ?');
        $st->execute([(int)$_GET['resume_id'], $uid]);
        if ($st->rowCount() === 0) fail('Resume not found', 404);
        out(['ok' => true]);
    }
    db()->prepare("UPDATE candidates SET phone = '', education = '', exp_years = 0, skills = '[]' WHERE user_id = ?")->execute([$uid]);
    out(['ok' => true, 'profile' => profile_out($uid)]);
}

fail('Method not allowed', 405);
