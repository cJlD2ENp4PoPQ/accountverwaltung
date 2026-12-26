<?php
/**
 * Kleine Hilfsfunktionen für die Spielserver-Seiten des Admintools (nur Datenbank, kein Spielcode).
 * Eingebunden von game/det_userdata.inc.php nach lib/bootstrap.php.
 */

// Spielparameter, die die Kampfbericht-Darstellung (lib/Kampfbericht.php) als Globals erwartet
$GLOBALS['sv_anz_rassen'] = $GLOBALS['admin_ctx']['anz_rassen'];
$GLOBALS['sv_anz_schiffe'] = 10;
$GLOBALS['sv_anz_tuerme'] = 5;
$GLOBALS['sv_server_lang'] = 1;
$GLOBALS['sv_oscar'] = $GLOBALS['admin_ctx']['oscar'];

/** Verbindung zur Login-Datenbank (globaler Chat), erst bei Bedarf geöffnet. */
function admin_login_db(): mysqli
{
    if (!isset($GLOBALS['dbi_ls'])) {
        $GLOBALS['dbi_ls'] = admin_db_connect(admin_db_cfg('ADMIN_LOGIN_DB'));
    }
    return $GLOBALS['dbi_ls'];
}

/** Allianz-ID des Spielers, 0 ohne aktive Allianz. */
function get_player_allyid($user_id)
{
    $db_daten = mysqli_execute_query($GLOBALS['dbi'], "SELECT allytag, status FROM de_user_data WHERE user_id=?", [$user_id]);
    $row = mysqli_fetch_array($db_daten);
    if ($row && $row['allytag'] != '' && $row['status'] == 1) {
        $db_daten = mysqli_execute_query($GLOBALS['dbi'], "SELECT id FROM de_allys WHERE allytag=?", [$row['allytag']]);
        $row = mysqli_fetch_array($db_daten);
        return $row ? $row['id'] : 0;
    }
    return 0;
}

function getAnzahlGeworbeneSpielerByOwnerid($owner_id)
{
    $db_daten = mysqli_execute_query($GLOBALS['dbi'], "SELECT COUNT(user_id) AS anzahl FROM de_user_data WHERE sector>1 AND werberid=?", [$owner_id]);
    $row = mysqli_fetch_array($db_daten);
    return intval($row['anzahl']);
}

/** Technologien eines Spielers: [tech_id => ['time_finished' => ...], 'npc' => npc-Status]. */
function loadPlayerTechs($uid)
{
    $data = [];
    if ($uid > 0) {
        $db_daten = mysqli_execute_query($GLOBALS['dbi'], "SELECT * FROM de_user_techs WHERE user_id=?", [$uid]);
        while ($row = mysqli_fetch_array($db_daten)) {
            $data[$row['tech_id']]['time_finished'] = $row['time_finished'];
        }
        $db_daten = mysqli_execute_query($GLOBALS['dbi'], "SELECT npc FROM de_user_data WHERE user_id=?", [$uid]);
        $row = mysqli_fetch_array($db_daten);
        $data['npc'] = $row['npc'] ?? 0;
    }
    return $data;
}

function hasTech($pt, $tech_id)
{
    // NPC2 haben immer alle Technologien
    if (($pt['npc'] ?? 0) == 2) {
        return true;
    }
    return isset($pt[$tech_id]) && $pt[$tech_id]['time_finished'] <= time();
}

/** Chatnachricht direkt in die Datenbank schreiben (Typ 3 = globaler Chat in der Login-Datenbank). */
function insert_chat_msg_admin($channel, $channeltyp, $spielername, $chat_message, $owner_id, $server_tag)
{
    $time = time();
    if ($channeltyp == 3) {
        mysqli_execute_query(admin_login_db(), "INSERT INTO de_chat_msg (channel, channeltyp, server_tag, spielername, message, timestamp, owner_id) VALUES (?, ?, ?, ?, ?, ?, ?)", [$channel, $channeltyp, $server_tag, $spielername, $chat_message, $time, $owner_id]);
    } else {
        mysqli_execute_query($GLOBALS['dbi'], "INSERT INTO de_chat_msg (channel, channeltyp, spielername, message, timestamp, owner_id) VALUES (?, ?, ?, ?, ?, ?)", [$channel, $channeltyp, $spielername, $chat_message, $time, $owner_id]);
    }
}

/** Chatnachricht des NPC-Tools: wie insert_chat_msg_admin, bei Serverchat (Typ 2) zusätzlich nach Discord. */
function insert_chat_msg($channel, $channeltyp, $spielername, $chat_message)
{
    global $sv_server_tag;

    $spielername = htmlspecialchars($spielername);
    insert_chat_msg_admin($channel, $channeltyp, $spielername, $chat_message, 0, $sv_server_tag);

    if ($channeltyp == 2) {
        $webhook = $GLOBALS['webhooks'][$sv_server_tag] ?? '';
        if ($webhook !== '') {
            $data = ["content" => strip_tags(html_entity_decode($spielername . ': ' . $chat_message)), "username" => "Der Reporter", "allowed_mentions" => ["parse" => []]];
            $curl = curl_init($webhook);
            curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-type: application/json']);
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, "POST");
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($curl, CURLOPT_TIMEOUT, 5);
            if (curl_exec($curl) === false) {
                error_log('Discord-Webhook: ' . curl_error($curl));
            }
        }
    }
}

/** Sonderzeichen für die Chat-Ausgabe in HTML-Entities umwandeln (wie im Spiel). */
function umlaut($fieldname)
{
    return str_replace(
        ['ä', 'Ä', 'ö', 'Ö', 'ü', 'Ü', 'ß', '³', '²', '^', '?', '+'],
        ['&auml;', '&Auml;', '&ouml;', '&Ouml;', '&uuml;', '&Uuml;', '&szlig;', '&sup3;', '&sup2;', '&#94;', '&#063;', '&#043;'],
        (string)$fieldname
    );
}
