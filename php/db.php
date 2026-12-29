<?php
// Shared bootstrap: config, PDO connection, CORS, session, JSON helpers.
$CONFIG = require __DIR__ . '/config.php';

function cfg(string $key) { global $CONFIG; return $CONFIG[$key] ?? null; }

function cors(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin && in_array($origin, cfg('allowed_origins'), true)) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
}

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params(['lifetime' => 604800, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

function out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fail(string $msg, int $code = 400): void { out(['ok' => false, 'error' => $msg], $code); }

function body(): array {
    static $b = null;
    if ($b === null) {
        $b = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($b)) $b = $_POST ?: [];
    }
    return $b;
}

function require_login(): int {
    start_session();
    if (empty($_SESSION['uid'])) fail('Please log in first', 401);
    return (int)$_SESSION['uid'];
}

function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            // TiDB Cloud requires a TLS connection.
            if (str_contains((string)cfg('db_host'), 'tidbcloud.com')) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }

            $pdo = new PDO(
                'mysql:host=' . cfg('db_host') . ';port=' . (cfg('db_port') ?: 3306) . ';dbname=' . cfg('db_name') . ';charset=utf8mb4',
                cfg('db_user'), cfg('db_pass'),
                $options
            );
        } catch (PDOException $e) {
            fail('Database connection failed. (' . $e->getMessage() . ')', 500);
        }
    }
    return $pdo;
}

// Decode a JSON column (string or already-array) into an array.
function jdec($v, array $default = []): array {
    if (is_array($v)) return $v;
    $d = json_decode((string)$v, true);
    return is_array($d) ? $d : $default;
}

// Normalise a list of skills (array or comma/newline separated string): lower-case, trimmed, unique.
function norm_skills($v): array {
    if (is_string($v)) $v = preg_split('/[,\n]+/', $v);
    $out = [];
    foreach ((array)$v as $s) {
        $s = strtolower(trim((string)$s));
        if ($s !== '' && mb_strlen($s) <= 60 && !in_array($s, $out, true)) $out[] = $s;
    }
    return $out;
}

// Make sure every user has exactly one candidates row.
function ensure_candidate(int $uid): array {
    $st = db()->prepare('SELECT * FROM candidates WHERE user_id = ?');
    $st->execute([$uid]);
    $c = $st->fetch();
    if (!$c) {
        db()->prepare('INSERT INTO candidates (user_id, skills) VALUES (?, ?)')->execute([$uid, '[]']);
        $st->execute([$uid]);
        $c = $st->fetch();
    }
    return $c;
}
