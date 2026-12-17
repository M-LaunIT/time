<?php
declare(strict_types=1);
require_once __DIR__ . '/domain.php';

date_default_timezone_set('Europe/Berlin');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$development = getenv('TIME_ENV') === 'development';
$configFile = __DIR__ . '/config.local.php';
$localConfig = is_file($configFile) ? require $configFile : [];
if (!is_array($localConfig)) {
    throw new RuntimeException('Invalid local configuration.');
}
// Environment variables override the optional local configuration.
// The fallback keeps existing installations compatible.
$appUrl = rtrim(getenv('TIME_APP_URL') ?: ($localConfig['app_url'] ?? 'https://time.laun-it.de'), '/');
$urlParts = parse_url($appUrl);
if (!$urlParts || !filter_var($appUrl, FILTER_VALIDATE_URL) || ($urlParts['scheme'] ?? '') !== 'https'
    || empty($urlParts['host']) || isset($urlParts['user']) || isset($urlParts['pass'])
    || isset($urlParts['query']) || isset($urlParts['fragment']) || !empty($urlParts['path'])) {
    throw new RuntimeException('Configure an HTTPS origin without a path.');
}
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (PHP_SAPI !== 'cli' && !$development && !$isHttps) {
    header('Location: ' . $appUrl . ($_SERVER['REQUEST_URI'] ?? '/'), true, 308);
    exit;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('Cache-Control: no-store');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

// Production: the account's /priv directory, outside /htdocs/Time.
$storage = getenv('TIME_STORAGE_DIR') ?: ($localConfig['storage_dir'] ?? dirname(__DIR__, 3) . '/priv/laun-time');
if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
    throw new RuntimeException('Private storage unavailable.');
}
$storage = realpath($storage);
if (!$storage) {
    throw new RuntimeException('Private storage unavailable.');
}
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: null;
if (!$development && $documentRoot && str_starts_with(str_replace('\\', '/', $storage) . '/', rtrim(str_replace('\\', '/', $documentRoot), '/') . '/')) {
    throw new RuntimeException('Storage must be outside the document root.');
}
if (!is_dir($storage . '/sessions')) {
    mkdir($storage . '/sessions', 0700, true);
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '604800');
session_save_path($storage . '/sessions');
session_name('laun_time_session');
session_set_cookie_params(['lifetime' => 604800, 'path' => '/', 'secure' => !$development, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
if (isset($_SESSION['last_seen']) && $_SESSION['last_seen'] < time() - 604800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['last_seen'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

umask(0077);
$db = new PDO('sqlite:' . $storage . '/time.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL; PRAGMA busy_timeout=10000;');
$db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY CHECK(id=1), username TEXT NOT NULL COLLATE NOCASE UNIQUE,
 display_name TEXT NOT NULL, password_hash TEXT NOT NULL, auth_version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS clients (
 id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL COLLATE NOCASE UNIQUE,
 note TEXT NOT NULL DEFAULT '', archived INTEGER NOT NULL DEFAULT 0,
 created_at INTEGER NOT NULL, version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS projects (
 id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL REFERENCES clients(id),
 name TEXT NOT NULL COLLATE NOCASE, archived INTEGER NOT NULL DEFAULT 0,
 created_at INTEGER NOT NULL, version INTEGER NOT NULL DEFAULT 1, UNIQUE(client_id,name)
);
CREATE TABLE IF NOT EXISTS people (
 id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL COLLATE NOCASE UNIQUE,
 kind TEXT NOT NULL CHECK(kind IN ('colleague','partner')), note TEXT NOT NULL DEFAULT '',
 archived INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL, version INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS entries (
 id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL REFERENCES clients(id),
 project_id INTEGER REFERENCES projects(id), person_id INTEGER REFERENCES people(id), description TEXT NOT NULL DEFAULT '',
 work_date TEXT NOT NULL, mode TEXT NOT NULL CHECK(mode IN ('range','duration','timer')),
 started_at INTEGER, ended_at INTEGER, duration_seconds INTEGER NOT NULL CHECK(duration_seconds>0),
 created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL, version INTEGER NOT NULL DEFAULT 1,
 request_key TEXT UNIQUE
);
CREATE INDEX IF NOT EXISTS idx_entries_date ON entries(work_date);
CREATE INDEX IF NOT EXISTS idx_entries_client_date ON entries(client_id,work_date);
CREATE TABLE IF NOT EXISTS timer (
 id INTEGER PRIMARY KEY CHECK(id=1), token TEXT NOT NULL, client_id INTEGER NOT NULL REFERENCES clients(id),
 project_id INTEGER REFERENCES projects(id), person_id INTEGER REFERENCES people(id), description TEXT NOT NULL DEFAULT '', started_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS timer_people (
 timer_id INTEGER NOT NULL REFERENCES timer(id) ON DELETE CASCADE,
 person_key INTEGER NOT NULL CHECK(person_key>=0), person_id INTEGER REFERENCES people(id),
 PRIMARY KEY(timer_id,person_key),
 CHECK((person_id IS NULL AND person_key=0) OR (person_id IS NOT NULL AND person_id=person_key))
);
CREATE TABLE IF NOT EXISTS entry_batches (
 request_key TEXT PRIMARY KEY, payload_hash TEXT NOT NULL, entry_ids TEXT NOT NULL, created_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS login_attempts (
 fingerprint TEXT PRIMARY KEY, attempts INTEGER NOT NULL DEFAULT 0, first_attempt INTEGER NOT NULL
);
SQL);

$schemaVersion = (int)$db->query('PRAGMA user_version')->fetchColumn();
if ($schemaVersion < 3) {
    // Keep a consistent private copy of an existing database before upgrading it.
    if ($schemaVersion > 0) {
        $backupDir = $storage . '/_Old';
        if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
            throw new RuntimeException('Cannot create migration backup directory.');
        }
        $backup = $backupDir . '/time-before-v3-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sqlite';
        $db->exec('VACUUM INTO ' . $db->quote($backup));
    }
    transaction(function () use ($db): void {
        foreach (['entries', 'timer'] as $table) {
            $columns = $db->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('person_id', $columns, true)) {
                $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN person_id INTEGER REFERENCES people(id)');
            }
        }
        $db->exec('INSERT OR IGNORE INTO timer_people(timer_id,person_key,person_id) SELECT id,COALESCE(person_id,0),person_id FROM timer');
        $db->exec('PRAGMA user_version=3');
    });
}

function query(string $sql, array $params = []): PDOStatement
{
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_auth(): array
{
    $user = query('SELECT id,username,display_name,auth_version FROM users WHERE id=1')->fetch();
    if (!$user || empty($_SESSION['user']) || ($_SESSION['auth_version'] ?? 0) !== $user['auth_version']) {
        unset($_SESSION['user'], $_SESSION['auth_version']);
        throw new AppError('Bitte melde dich an.', 401);
    }
    return $user;
}

function require_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
        throw new AppError('Deine Sitzung wurde erneuert. Bitte lade die Seite neu.', 419);
    }
}

function transaction(callable $action): mixed
{
    global $db;
    $db->exec('BEGIN IMMEDIATE');
    try {
        $result = $action();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $error) {
        $db->exec('ROLLBACK');
        throw $error;
    }
}

function throttle(bool $failure = false): void
{
    $fingerprint = hash('sha256', 'login:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    transaction(function () use ($fingerprint, $failure): void {
        $row = query('SELECT * FROM login_attempts WHERE fingerprint=?', [$fingerprint])->fetch();
        if ($row && $row['first_attempt'] < time() - 900) {
            query('DELETE FROM login_attempts WHERE fingerprint=?', [$fingerprint]);
            $row = false;
        }
        if ($row && $row['attempts'] >= 6) {
            throw new AppError('Zu viele Anmeldeversuche. Bitte versuche es in 15 Minuten erneut.', 429);
        }
        if ($failure) {
            query('INSERT INTO login_attempts(fingerprint,attempts,first_attempt) VALUES(?,1,?) ON CONFLICT(fingerprint) DO UPDATE SET attempts=attempts+1', [$fingerprint, time()]);
        }
    });
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = 1;
    $_SESSION['auth_version'] = (int)$user['auth_version'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    query('DELETE FROM login_attempts WHERE fingerprint=?', [hash('sha256', 'login:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'))]);
}

function validate_password(string $password): void
{
    if (strlen($password) < 12 || strlen($password) > 72) {
        throw new AppError('Bitte verwende ein Passwort mit 12 bis 72 Zeichen (bei Umlauten gegebenenfalls weniger).');
    }
}

function check_assignment(array $input, ?array $existing = null): array
{
    $client = positive_id($input['client_id'] ?? null);
    $project = positive_id($input['project_id'] ?? null, true);
    $row = query('SELECT * FROM clients WHERE id=?', [$client])->fetch();
    if (!$row || ($row['archived'] && (!$existing || (int)$existing['client_id'] !== $client))) {
        throw new AppError('Bitte wähle einen aktiven Kunden aus.');
    }
    if ($project) {
        $row = query('SELECT * FROM projects WHERE id=? AND client_id=?', [$project, $client])->fetch();
        if (!$row || ($row['archived'] && (!$existing || (int)$existing['project_id'] !== $project))) {
            throw new AppError('Das Projekt gehört nicht zum gewählten Kunden oder ist archiviert.');
        }
    }
    $person = positive_id($input['person_id'] ?? ($existing['person_id'] ?? null), true);
    if ($person) {
        $row = query('SELECT * FROM people WHERE id=?', [$person])->fetch();
        if (!$row || ($row['archived'] && (!$existing || (int)($existing['person_id'] ?? 0) !== $person))) {
            throw new AppError('Bitte wähle eine aktive Person aus.');
        }
    }
    return [$client, $project, text_field($input, 'description'), $person];
}

function current_timer(): ?array
{
    $timer = query('SELECT t.*,c.name AS client_name,p.name AS project_name,pe.name AS person_name FROM timer t JOIN clients c ON c.id=t.client_id LEFT JOIN projects p ON p.id=t.project_id LEFT JOIN people pe ON pe.id=t.person_id WHERE t.id=1')->fetch();
    if (!$timer) {
        return null;
    }
    $participants = query('SELECT tp.person_id,pe.name FROM timer_people tp LEFT JOIN people pe ON pe.id=tp.person_id WHERE tp.timer_id=1 ORDER BY tp.person_key')->fetchAll();
    if (!$participants) {
        // Preserve a timer started by an older page during a deployment.
        $participants = [['person_id' => $timer['person_id'], 'name' => $timer['person_name']]];
    }
    $timer['person_ids'] = array_map(fn(array $person): string => $person['person_id'] === null ? 'self' : (string)$person['person_id'], $participants);
    $timer['person_names'] = array_map(fn(array $person): string => $person['name'] ?? 'Ich', $participants);
    return $timer;
}

/** Normalize and validate a selection. Null represents the owner's own time. */
function selected_people(array $input): array
{
    $raw = array_key_exists('person_ids', $input) ? $input['person_ids'] : [($input['person_id'] ?? '') === '' ? 'self' : $input['person_id']];
    if (!is_array($raw) || !array_is_list($raw) || count($raw) < 1 || count($raw) > 100) {
        throw new AppError('Bitte wähle mindestens eine und höchstens 100 Personen aus.');
    }
    $people = [];
    foreach ($raw as $value) {
        $id = $value === 'self' || $value === null ? null : positive_id($value);
        if ($id !== null && !query('SELECT 1 FROM people WHERE id=? AND archived=0', [$id])->fetchColumn()) {
            throw new AppError('Bitte wähle ausschließlich aktive Personen aus.');
        }
        $people[$id ?? 0] = $id;
    }
    ksort($people, SORT_NUMERIC);
    return array_values($people);
}

function entry_filters(): array
{
    $from = valid_date((string)($_GET['from'] ?? date('Y-m-01')));
    $to = valid_date((string)($_GET['to'] ?? date('Y-m-t')));
    if ($from > $to) {
        throw new AppError('Der Beginn des Zeitraums muss vor seinem Ende liegen.');
    }
    $where = ['e.work_date BETWEEN ? AND ?'];
    $values = [$from, $to];
    if (!empty($_GET['client_id'])) {
        $where[] = 'e.client_id=?';
        $values[] = positive_id($_GET['client_id']);
    }
    if (isset($_GET['person_id']) && $_GET['person_id'] !== '') {
        if ($_GET['person_id'] === 'self') {
            $where[] = 'e.person_id IS NULL';
        } else {
            $where[] = 'e.person_id=?';
            $values[] = positive_id($_GET['person_id']);
        }
    }
    if (isset($_GET['search']) && $_GET['search'] !== '') {
        $search = text_field($_GET, 'search', 200);
        $where[] = "(e.description LIKE ? ESCAPE '\\' OR c.name LIKE ? ESCAPE '\\' OR p.name LIKE ? ESCAPE '\\' OR pe.name LIKE ? ESCAPE '\\')";
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        array_push($values, $like, $like, $like, $like);
    }
    return [implode(' AND ', $where), $values];
}

function entry_join(): string
{
    return ' FROM entries e JOIN clients c ON c.id=e.client_id LEFT JOIN projects p ON p.id=e.project_id LEFT JOIN people pe ON pe.id=e.person_id ';
}

function serialize_entry(array $entry): array
{
    $entry['start_time'] = $entry['started_at'] !== null ? date('H:i', (int)$entry['started_at']) : null;
    $entry['end_time'] = $entry['ended_at'] !== null ? date('H:i', (int)$entry['ended_at']) : null;
    return $entry;
}

function summary(): array
{
    $today = date('Y-m-d');
    $monday = (new DateTimeImmutable('monday this week'))->format('Y-m-d');
    $sunday = (new DateTimeImmutable('sunday this week'))->format('Y-m-d');
    $row = query('SELECT COALESCE(SUM(CASE WHEN work_date=? THEN duration_seconds END),0) AS today, COALESCE(SUM(CASE WHEN work_date BETWEEN ? AND ? THEN duration_seconds END),0) AS week, COALESCE(SUM(CASE WHEN work_date BETWEEN ? AND ? THEN duration_seconds END),0) AS month FROM entries', [$today, $monday, $sunday, date('Y-m-01'), date('Y-m-t')])->fetch();
    return array_map('intval', $row);
}
