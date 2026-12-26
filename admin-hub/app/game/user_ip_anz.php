<?php

include "det_userdata.inc.php";

if (!isset($GLOBALS['dbi_log'])) {
    die('Logging-Datenbank nicht konfiguriert (ADMIN_LOGGING_DB_*).');
}

$page_title = 'IP-Anzahl';
include "inc.layout.top.php";

$abwann = date("Y-m-d H:i:s", time() - 3600 * 24 * 10);

$sql = "SELECT userid, COUNT(DISTINCT ip) AS ip_anz FROM gameserverlogdata WHERE serverid=? AND time>? GROUP BY userid ORDER BY ip_anz DESC";
$result = mysqli_execute_query($GLOBALS['dbi_log'], $sql, [$sv_servid, $abwann]);

echo '<b>Anzahl von IP-Adressen innerhalb der letzten 10 Tage</b>';
echo '<table>';
echo '<tr><th>User-ID</th><th>Anzahl</th></tr>';
while ($row = mysqli_fetch_assoc($result)) {
    echo '<tr><td><a href="idinfo.php?UID=' . $row['userid'] . '" target="_blank" rel="noopener">' . $row['userid'] . '</a></td><td class="num">' . $row['ip_anz'] . '</td></tr>';
}
echo '</table>';

include "inc.layout.bottom.php";
