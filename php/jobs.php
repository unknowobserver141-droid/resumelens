<?php
// Job listings CRUD.  GET (list or ?id=) | POST create | PUT update | DELETE ?id=
require __DIR__ . '/db.php';
cors();
require_login();

$method = $_SERVER['REQUEST_METHOD'];

function job_out(array $r): array {
    $r['id'] = (int)$r['id'];
    $r['min_exp'] = (float)$r['min_exp'];
    $r['required_skills'] = jdec($r['required_skills']);
    return $r;
}

function job_input(array $b): array {
    $title = trim((string)($b['title'] ?? ''));
    $skills = norm_skills($b['required_skills'] ?? []);
    $minExp = (float)($b['min_exp'] ?? 0);
    $desc = trim((string)($b['description'] ?? ''));
    if ($title === '' || mb_strlen($title) > 120) fail('Job title is required (max 120 characters)');
    if (count($skills) < 1) fail('Add at least one required skill');
    if (count($skills) > 40) fail('Please keep required skills under 40');
    if ($minExp < 0 || $minExp > 40) fail('Minimum experience must be between 0 and 40 years');
    return [$title, json_encode($skills, JSON_UNESCAPED_UNICODE), $minExp, $desc];
}

if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $st = db()->prepare('SELECT * FROM jobs WHERE id = ?');
        $st->execute([(int)$_GET['id']]);
        $r = $st->fetch();
        if (!$r) fail('Job not found', 404);
        out(['ok' => true, 'job' => job_out($r)]);
    }
    $rows = db()->query('SELECT * FROM jobs ORDER BY id')->fetchAll();
    out(['ok' => true, 'jobs' => array_map('job_out', $rows)]);
}

$b = body();

if ($method === 'POST') {
    [$title, $skills, $minExp, $desc] = job_input($b);
    db()->prepare('INSERT INTO jobs (title, required_skills, min_exp, description) VALUES (?, ?, ?, ?)')
        ->execute([$title, $skills, $minExp, $desc]);
    $id = (int)db()->lastInsertId();
    $st = db()->prepare('SELECT * FROM jobs WHERE id = ?');
    $st->execute([$id]);
    out(['ok' => true, 'job' => job_out($st->fetch())], 201);
}

if ($method === 'PUT') {
    $id = (int)($b['id'] ?? 0);
    if ($id <= 0) fail('Missing job id');
    [$title, $skills, $minExp, $desc] = job_input($b);
    $st = db()->prepare('UPDATE jobs SET title = ?, required_skills = ?, min_exp = ?, description = ? WHERE id = ?');
    $st->execute([$title, $skills, $minExp, $desc, $id]);
    $st = db()->prepare('SELECT * FROM jobs WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) fail('Job not found', 404);
    out(['ok' => true, 'job' => job_out($r)]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) fail('Missing job id');
    $st = db()->prepare('DELETE FROM jobs WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) fail('Job not found', 404);
    out(['ok' => true]);
}

fail('Method not allowed', 405);
