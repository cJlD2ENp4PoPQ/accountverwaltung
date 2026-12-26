# Admin-Hub

Zentrales Admintool für die Accountverwaltung und alle Spielserver (SDE, XDE, RDE …). Es ersetzt die früheren `ourdetool`-Verzeichnisse in `accountverwaltung/html` und `de_2.0/html`.

Der Hub ist **eigenständig**: kein Code aus `de_2.0` oder `accountverwaltung/html` wird eingebunden oder gemountet. Er verbindet sich nur mit den Datenbanken (Login-, Logging- und je Spielserver eine Spiel-Datenbank) und kennt deren Tabellen und Spalten.

## Aufbau

| Pfad               | Inhalt                                                                  |
|--------------------|-------------------------------------------------------------------------|
| `docker-compose.yaml` | Service `admin` (Container `admin_hub`), Port `127.0.0.1:9090`        |
| `docker/`          | Dockerfile, nginx-Vorlage, PHP-Konfiguration, Entrypoint                 |
| `app/`             | Webanwendung (Document Root im Container)                               |
| `app/lib/`         | Bootstrap (Auth, Level, Logging, CSRF), Konfiguration, Layout, Hilfsfunktionen |
| `app/accounts/`    | Seiten der Accountverwaltung (Login-Datenbank)                          |
| `app/game/`        | Seiten für einen Spielserver, serverneutral (Datenbank je Kontext)      |
| `app/assets/`      | gemeinsames Stylesheet und Skript                                       |
| `data/`            | Volume: `.htpasswd`, `user/`, `logs/` (nicht versioniert)               |

## URLs

- `/` Startseite mit der Auswahl
- `/accounts/` Accountverwaltung
- `/<schluessel>/` Spielserver, z. B. `/sde/`, `/xde/`, `/rde/`

nginx setzt je Pfad den Kontext (`ADMIN_CONTEXT`). Der Bootstrap öffnet damit die Datenbank des gewählten Servers. Die Seiten in `app/game/` sind für alle Spielserver dieselben, alle Links sind relativ.

## Einrichtung

1. Netzwerk anlegen, falls noch nicht vorhanden (einmalig, gemeinsam mit den Spielservern und der Accountverwaltung):

   ```bash
   docker network create app-network
   ```

2. Konfiguration anlegen:

   ```bash
   cp .env.sample .env
   ```

   Alle Zugänge stehen in `.env` (siehe Kommentare im Sample). Datenbank-Hosts sind die Container-Namen im Netzwerk `app-network`. Für den Hub empfiehlt sich je Datenbank ein eigener DB-Benutzer.

3. Benutzer anlegen. Die Anmeldung läuft über nginx Basic Auth, das Level kommt aus einer Datei je Benutzer:

   ```bash
   mkdir -p data/user
   htpasswd -c data/.htpasswd username              # weitere: htpasswd data/.htpasswd name
   printf 'username@die-ewigen.com\n1\n' > data/user/username.txt
   ```

   Zeile 1 der Datei ist die E-Mail-Adresse, Zeile 2 das Userlevel (niedriger Wert = mehr Rechte). Eine Seite ist nur zugänglich, wenn das Userlevel kleiner oder gleich der Zahl in ihrer `<seite>.lvl`-Datei ist. Ein Benutzer gilt für alle Server mit demselben Level.

4. Starten:

   ```bash
   docker compose up -d --build
   ```

   Danach ist der Hub unter <http://localhost:9090> erreichbar.

## Öffentlicher Zugriff

Wie bei der Accountverwaltung ist ein Reverse Proxy mit SSL **nicht** Teil dieses Setups. Der Container spricht nur HTTP und lauscht nur auf `127.0.0.1`.

## Neuen Spielserver ergänzen

Schlüssel in `ADMIN_SERVERS` aufnehmen und die Variablen `ADMIN_<SCHLUESSEL>_*` in `.env` setzen, danach `docker compose up -d`. Die Datenbank des Servers muss im Netzwerk `app-network` erreichbar sein.

## Betrieb

```bash
docker compose logs -f admin       # Logs (nginx und PHP)
docker compose up -d --build       # nach Änderungen an docker/ neu bauen
```

`app/` ist als Volume eingebunden, PHP-Änderungen sind sofort aktiv. Aktionen der Benutzer werden in `data/logs/<benutzer>.txt` protokolliert.

## Abhängigkeiten vom Spiel

Der Hub enthält Kopien von Spiellogik, die bei Änderungen im Spiel nachgezogen werden müssen:

- `app/lib/Kampfbericht.php` und `app/lib/lang/1_kampfbericht.lib.lang.php`: Darstellung der Kampfberichte (aus `de_2.0/html/src/View/Kampfbericht.php`)
- `app/lib/schiffspunkte.php`: Punktewerte der Einheiten (aus `de_2.0/html/tickler/kt_einheitendaten.php`)
- Tabellen und Spalten der Spiel-, Login- und Logging-Datenbank. Schemaänderungen (`de_2.0/database/updates`, `accountverwaltung/database`) sind im Hub mitzuprüfen.