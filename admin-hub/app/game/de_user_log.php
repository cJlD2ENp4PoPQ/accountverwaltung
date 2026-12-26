<?php

include "det_userdata.inc.php";

$uid = req_int('uid');

if (!isset($GLOBALS['dbi_log'])) {
    die('Logging-Datenbank nicht konfiguriert (ADMIN_LOGGING_DB_*).');
}

/** Entfernt Passwortzeilen aus dem GET/POST-Protokoll. */
function log_ohne_passwoerter(string $text): string
{
    $zeilen = preg_split('/\r?\n/', $text);
    foreach ($zeilen as &$zeile) {
        if (preg_match('/^(pass|newpass|oldpass|pass1|pass2|delpass|urlpass)\s*(=>|:)/', $zeile)) {
            $zeile = '(Passwort entfernt)';
        }
    }
    return implode("\n", $zeilen);
}

// Download: alle protokollierten Aufrufe des Users auf diesem Server als Textdatei
if ($uid > 0 && req_int('download') === 1) {
    csrf_require();
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="getpost_' . $sv_servid . '_' . $uid . '.txt"');
    $result = mysqli_query(
        $GLOBALS['dbi_log'],
        'SELECT time, ip, file, getpost FROM gameserverlogdata WHERE serverid=' . (int)$sv_servid . ' AND userid=' . $uid . ' ORDER BY time ASC',
        MYSQLI_USE_RESULT
    );
    while ($row = mysqli_fetch_assoc($result)) {
        echo $row['time'] . ' ' . $row['ip'] . ' ' . $row['file'] . "\n";
        echo log_ohne_passwoerter((string)$row['getpost']) . "\n";
    }
    mysqli_free_result($result);
    exit;
}

$page_title = 'Logdatei';
include "inc.layout.top.php";
include "inc.usertoolbar.php";

if ($uid > 0) {
    $result = mysqli_execute_query($GLOBALS['dbi_log'], "SELECT COUNT(*) AS anzahl, MIN(time) AS von, MAX(time) AS bis FROM gameserverlogdata WHERE serverid=? AND userid=?", [$sv_servid, $uid]);
    $row = mysqli_fetch_assoc($result);
    if ((int)$row['anzahl'] > 0) {
        echo '<div class="card"><p>' . (int)$row['anzahl'] . ' protokollierte Aufrufe von ' . htmlspecialchars((string)$row['von']) . ' bis ' . htmlspecialchars((string)$row['bis']) . '.</p>';
        echo '<p><a href="' . csrf_url('de_user_log.php?uid=' . $uid . '&download=1') . '">Logdatei herunterladen</a></p></div>';
    } else {
        echo 'Keine Logdatei vorhanden.';
    }
} else {
    echo 'Kein User ausgew&auml;hlt.';
}

include "inc.layout.bottom.php";
