<?php
// Analysis history.  GET list | POST save | DELETE ?id=
require __DIR__ . '/db.php';
cors();
$uid = require_login();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $st = db()->prepare(
        'SELECT a.id, a.resume_id, a.job_id, a.score, a.breakdown, a.missing_skills, a.feedback, a.created_at,
                j.title AS job_title, r.file_name
         FROM analyses a
         JOIN jobs j    ON j.id = a.job_id
         JOIN resumes r ON r.id = a.resume_id
         WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 100'
    );
    $st->execute([$uid]);
    $rows = array_map(function ($r) {
        $r['id'] = (int)$r['id'];
        $r['job_id'] = (int)$r['job_id'];
        $r['score'] = (int)$r['score'];
        $r['breakdown'] = jdec($r['breakdown'], []);
        $r['missing_skills'] = jdec($r['missing_skills']);
        $r['feedback'] = jdec($r['feedback'], []);
        return $r;
    }, $st->fetchAll());
    out(['ok' => true, 'analyses' => $rows]);
}

if ($method === 'POST') {
    $b = body();
    $resumeId = (int)($b['resume_id'] ?? 0);
    $jobId = (int)($b['job_id'] ?? 0);
    $score = (int)($b['score'] ?? -1);
    if ($score < 0 || $score > 100) fail('Score must be between 0 and 100');

    $st = db()->prepare('SELECT id FROM resumes WHERE id = ? AND user_id = ?');
    $st->execute([$resumeId, $uid]);
    if (!$st->fetch()) fail('Resume not found', 404);
    $st = db()->prepare('SELECT id FROM jobs WHERE id = ?');
    $st->execute([$jobId]);
    if (!$st->fetch()) fail('Job not found', 404);

    $enc = fn($v) => json_encode($v ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    db()->prepare('INSERT INTO analyses (user_id, resume_id, job_id, score, breakdown, missing_skills, feedback) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$uid, $resumeId, $jobId, $score, $enc($b['breakdown'] ?? []), $enc($b['missing_skills'] ?? []), $enc($b['feedback'] ?? [])]);
    out(['ok' => true, 'analysis_id' => (int)db()->lastInsertId()], 201);
}

if ($method === 'DELETE') {
    $st = db()->prepare('DELETE FROM analyses WHERE id = ? AND user_id = ?');
    $st->execute([(int)($_GET['id'] ?? 0), $uid]);
    if ($st->rowCount() === 0) fail('Analysis not found', 404);
    out(['ok' => true]);
}

fail('Method not allowed', 405);
