<?php
/**
 * Startseite des Admin-Hubs: Auswahl der Accountverwaltung oder eines Spielservers.
 */
define('ADMIN_HUB', true);
require __DIR__ . '/lib/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>DE Admintool</title>
<link rel="stylesheet" href="/assets/adm.css">
</head>
<body>
<div class="hub">
  <div class="hub-brand">DE <span>Admintool</span></div>
  <p class="dim">Angemeldet als <?= htmlspecialchars($det_username) ?> (Level <?= (int)$det_userlevel ?>). Bitte einen Bereich w&auml;hlen.</p>
  <div class="hub-tiles">
<?php foreach ($admin_registry as $hub_key => $hub_item): ?>
    <a class="hub-tile" href="/<?= htmlspecialchars($hub_key) ?>/">
      <strong><?= htmlspecialchars($hub_item['name']) ?></strong>
      <span class="dim"><?= $hub_item['type'] === 'accounts' ? 'Accountverwaltung' : 'Spielserver ' . htmlspecialchars($hub_item['tag']) ?></span>
    </a>
<?php endforeach; ?>
  </div>
</div>
</body>
</html>