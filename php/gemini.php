<?php
// Gemini proxy: keeps the API key on the server.  POST {resume_text, job_id}
// Returns {ok:true, fallback:false, data:{...}} or {ok:true, fallback:true, reason:"..."} so the UI can switch to rule-based feedback.
require __DIR__ . '/db.php';
cors();
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Use POST', 405);
set_time_limit(90);

$b = body();
$resume = trim((string)($b['resume_text'] ?? ''));
$jobId = (int)($b['job_id'] ?? 0);
if (mb_strlen($resume) < 40) fail('resume_text is too short');

$key = trim((string)cfg('gemini_api_key'));
if ($key === '') out(['ok' => true, 'fallback' => true, 'reason' => 'No Gemini API key set in php/config.php - using rule-based feedback.']);

$st = db()->prepare('SELECT title, required_skills, min_exp, description FROM jobs WHERE id = ?');
$st->execute([$jobId]);
$job = $st->fetch();
if (!$job) fail('Job not found', 404);
$titles = db()->query('SELECT title FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

$schema = <<<'JSON'
{
  "match_percent": <integer 0-100>,
  "have_skills": [<skills from the resume that the job needs>],
  "missing_skills": [{"skill": <string>, "priority": "High" | "Medium" | "Low", "what_to_learn": <one concrete sentence: topic + project to build>}],
  "top5_best_jobs": [{"role": <one of the allowed roles>, "match": <integer 0-100>, "reason": <one sentence>}],
  "improvements": [<5 to 10 short, specific, actionable resume fixes>],
  "missing_keywords": [<ATS keywords from the job that the resume lacks>],
  "ats_check": {"score": <integer 0-100>, "issues": [<string>], "passed": [<string>]},
  "roadmap": {"day30": [<string>], "day60": [<string>], "day90": [<string>]}
}
JSON;

$prompt = "You are a senior technical recruiter and ATS expert. Compare the RESUME with the TARGET JOB.\n"
  . "Reply with ONLY one valid JSON object. No markdown, no code fences, no commentary. Use exactly this shape:\n" . $schema . "\n\n"
  . "Rules:\n- top5_best_jobs must contain exactly 5 different roles chosen ONLY from: " . implode(', ', $titles) . ", sorted by match descending.\n"
  . "- missing_skills must be ordered by importance; priority High = blocks shortlisting, Medium = expected within a few months, Low = nice to have.\n"
  . "- roadmap is a 30-60-90 day learning plan that closes the missing skills (2-4 concrete items each).\n"
  . "- Judge only from the resume text; never invent experience.\n\n"
  . "TARGET JOB TITLE: " . $job['title'] . "\n"
  . "REQUIRED SKILLS: " . implode(', ', jdec($job['required_skills'])) . "\n"
  . "MINIMUM EXPERIENCE (years): " . $job['min_exp'] . "\n"
  . "JOB DESCRIPTION: " . $job['description'] . "\n\n"
  . "RESUME:\n" . mb_substr($resume, 0, 12000);

$payload = json_encode([
    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
    'generationConfig' => ['temperature' => 0.3, 'responseMimeType' => 'application/json', 'maxOutputTokens' => 4096],
]);

$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode(cfg('gemini_model')) . ':generateContent';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 75,
    CURLOPT_SSL_VERIFYPEER => (bool)cfg('curl_verify_ssl'),
    CURLOPT_SSL_VERIFYHOST => cfg('curl_verify_ssl') ? 2 : 0,
]);
$res = curl_exec($ch);
$err = curl_error($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res === false) out(['ok' => true, 'fallback' => true, 'reason' => 'Could not reach Gemini (' . $err . ') - using rule-based feedback.']);

$j = json_decode($res, true);
if ($http !== 200 || !is_array($j)) {
    $msg = $j['error']['message'] ?? ('HTTP ' . $http);
    out(['ok' => true, 'fallback' => true, 'reason' => 'Gemini error: ' . $msg . ' - using rule-based feedback.']);
}

$text = $j['candidates'][0]['content']['parts'][0]['text'] ?? '';
$text = trim(preg_replace('/^```(?:json)?|```$/m', '', $text));
$data = json_decode($text, true);
if (!is_array($data) || !isset($data['match_percent'])) {
    out(['ok' => true, 'fallback' => true, 'reason' => 'Gemini returned unreadable JSON - using rule-based feedback.']);
}

out(['ok' => true, 'fallback' => false, 'data' => $data]);
