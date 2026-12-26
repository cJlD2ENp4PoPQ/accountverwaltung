<?php
/**
 * Zentraler Bootstrap des Admin-Hubs.
 *
 * Übernimmt (in dieser Reihenfolge):
 *  - Fehler-Konfiguration
 *  - Kontext (accounts, sde, xde, rde, ...) aus dem FastCGI-Parameter ADMIN_CONTEXT
 *  - Identität aus Basic Auth + Userlevel-Prüfung gegen <seite>.lvl
 *  - Datenbankverbindungen des Kontexts ($GLOBALS['dbi'], $GLOBALS['dbi_log'])
 *  - Request-Logging nach <ADMIN_DATA_DIR>/logs/<name>.txt
 *  - Parameter-Helfer req_int()/req_str() und CSRF-Funktionen
 *
 * Userlevel-Semantik (historisch): niedrigerer Wert = mehr Rechte.
 * Zugriff nur, wenn Userlevel <= Level aus der .lvl-Datei der Seite.
 */

require_once __DIR__ . '/config.php';

error_reporting(E_ALL);
ini_set('display_errors', admin_debug() ? '1' : '0');
ini_set('log_errors', '1');

$disablegzip = 1;

/** Beendet die Anfrage mit einer einfachen Fehlerseite. */
function admin_die(int $status, string $html): never
{
    http_response_code($status);
    die($html);
}

// Kontext bestimmen
$admin_hub_mode = defined('ADMIN_HUB');
$admin_ctx_key = (string)($_SERVER['ADMIN_CONTEXT'] ?? '');
$admin_registry = admin_registry();
if (!$admin_hub_mode && !isset($admin_registry[$admin_ctx_key])) {
    admin_die(404, 'Unbekannter Server.');
}
$admin_ctx = $admin_registry[$admin_ctx_key] ?? null;
$GLOBALS['admin_ctx'] = $admin_ctx;

// Identität aus Basic Auth (nginx: REMOTE_USER, Fallback PHP_AUTH_USER)
$admin_userdir = admin_data_dir() . '/user';
$det_username = $_SERVER['REMOTE_USER'] ?? ($_SERVER['PHP_AUTH_USER'] ?? '');
if ($det_username === ''
    || !preg_match('/^[A-Za-z0-9_.-]+$/', $det_username)
    || !is_file($admin_userdir . '/' . $det_username . '.txt')) {
    admin_die(403, 'Unbekannter Benutzer.');
}

$det_userdaten = file($admin_userdir . '/' . $det_username . '.txt');
$det_email = trim($det_userdaten[0] ?? '');
$det_userlevel = (int)trim($det_userdaten[1] ?? '99');
unset($det_userdaten);

// Erforderlichen Level der aufgerufenen Seite aus <seite>.lvl lesen.
// Fehlende .lvl-Datei = Level 0 (nur Level-0-Benutzer). Der Hub-Startseite genügt jeder bekannte Benutzer.
$det_lvlfile = dirname($_SERVER['SCRIPT_FILENAME']) . '/' . basename($_SERVER['SCRIPT_FILENAME'], '.php') . '.lvl';
$file_userlevel = is_file($det_lvlfile) ? (int)trim((string)file_get_contents($det_lvlfile)) : 0;
if ($det_userlevel > $file_userlevel) {
    admin_die(403, '<b>Du hast nicht den n&ouml;tigen Userlevel f&uuml;r diese Seite.</b>');
}

// Aktion protokollieren
$det_logstring = '';
foreach (["Post:" => $_POST, "Get:" => $_GET] as $det_setname => $det_set) {
    $det_logstring .= $det_setname . "\n";
    foreach ($det_set as $det_key => $det_val) {
        if (is_array($det_val)) {
            $det_val = json_encode($det_val);
        }
        $det_logstring .= $det_key . " => " . $det_val . "\n";
    }
}
$det_logstring = "Zeit: " . date("Y-m-d H:i:s") . "\nIP: " . ($_SERVER['REMOTE_ADDR'] ?? '')
    . "\nServer: " . $admin_ctx_key
    . "\nDatei: " . ($_SERVER['REQUEST_URI'] ?? $_SERVER['PHP_SELF']) . "\n" . $det_logstring
    . "\n--------------------------------------\n";
@file_put_contents(admin_data_dir() . '/logs/' . $det_username . '.txt', $det_logstring, FILE_APPEND);
unset($det_logstring, $det_setname, $det_set, $det_key, $det_val);

// Startseite des Hubs braucht keine Datenbank
if ($admin_hub_mode) {
    return;
}

// Datenbankverbindung des Kontexts
try {
    $GLOBALS['dbi'] = admin_db_connect($admin_ctx['db']);
} catch (Throwable $e) {
    error_log('admin-hub: DB-Verbindung ' . $admin_ctx_key . ' fehlgeschlagen: ' . $e->getMessage());
    admin_die(500, 'Keine Verbindung zur Datenbank von ' . htmlspecialchars($admin_ctx['name']) . ' m&ouml;glich.');
}

// Logging-Datenbank (gameserverlogdata); fehlt sie, melden die Seiten, die sie brauchen, den Fehler selbst
$admin_logdb = admin_db_cfg('ADMIN_LOGGING_DB');
try {
    if ($admin_logdb['host'] !== '') {
        $GLOBALS['dbi_log'] = admin_db_connect($admin_logdb);
    }
} catch (Throwable $e) {
    error_log('admin-hub: Logging-DB nicht erreichbar: ' . $e->getMessage());
}

// Werte, die die Seiten als Variablen erwarten
$sv_servid = $admin_ctx['servid'];
$sv_server_name = $admin_ctx['name'];
$sv_server_tag = $admin_ctx['tag'];
$GLOBALS['sv_servid'] = $sv_servid;
$GLOBALS['sv_server_name'] = $sv_server_name;
$GLOBALS['env_mail_noreply'] = env_cfg('ADMIN_MAIL_NOREPLY', '');
$GLOBALS['webhooks'] = [
    'der_reporter' => env_cfg('ADMIN_WEBHOOK_DER_REPORTER', ''),
    'global'       => env_cfg('ADMIN_WEBHOOK_GLOBAL', ''),
    $admin_ctx['tag'] => $admin_ctx['webhook'],
];

/** Request-Parameter als Integer (GET/POST). */
function req_int(string $key, int $default = 0): int
{
    $v = $_REQUEST[$key] ?? $default;
    return is_scalar($v) ? (int)$v : $default;
}

/** Request-Parameter als String (GET/POST). */
function req_str(string $key, string $default = ''): string
{
    $v = $_REQUEST[$key] ?? $default;
    return is_scalar($v) ? (string)$v : $default;
}

/**
 * CSRF-Schutz: zustandsloses HMAC-Token, gebunden an den Basic-Auth-Benutzer.
 * Das Tool nutzt keine Sessions, daher ein dateibasiertes Secret im Datenverzeichnis.
 */
function csrf_secret(): string
{
    static $secret = null;
    if ($secret === null) {
        $file = admin_data_dir() . '/.ht_csrf_secret';
        if (!is_file($file)) {
            file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
        }
        $secret = trim((string)file_get_contents($file));
    }
    return $secret;
}

function csrf_token(): string
{
    $user = $_SERVER['REMOTE_USER'] ?? ($_SERVER['PHP_AUTH_USER'] ?? '');
    return hash_hmac('sha256', 'ourdetool|' . $user, csrf_secret());
}

/** Hängt das CSRF-Token als t=... an eine URL an (für Aktions-Links). */
function csrf_url(string $url): string
{
    return $url . (str_contains($url, '?') ? '&' : '?') . 't=' . csrf_token();
}

/** Verstecktes Formularfeld mit dem CSRF-Token. */
function csrf_field(): string
{
    return '<input type="hidden" name="t" value="' . csrf_token() . '">';
}

/** Bricht mit 403 ab, wenn das CSRF-Token fehlt oder nicht stimmt. */
function csrf_require(): void
{
    if (!hash_equals(csrf_token(), (string)($_REQUEST['t'] ?? ''))) {
        admin_die(403, 'Ung&uuml;ltiger oder fehlender Sicherheits-Token. Bitte die Aktion erneut &uuml;ber das Tool ausf&uuml;hren.');
    }
}
