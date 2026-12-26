<?php
/**
 * Konfiguration des Admin-Hubs: alles kommt aus Umgebungsvariablen (admin-hub/.env).
 *
 * Kontexte:
 *  - "accounts": Accountverwaltung (Login-Datenbank)
 *  - jeder Schlüssel aus ADMIN_SERVERS (z. B. sde, xde, rde): ein Spielserver
 *
 * Variablen je Spielserver (<KEY> = Schlüssel in Großbuchstaben):
 *  ADMIN_<KEY>_NAME, _TAG, _SERVID, _DB_HOST, _DB_USER, _DB_PASSWORD, _DB_NAME, _WEBHOOK, _ANZ_RASSEN, _OSCAR
 */

function env_cfg(string $name, string $default = ''): string
{
    $v = getenv($name);
    return ($v === false || $v === '') ? $default : (string)$v;
}

function admin_data_dir(): string
{
    return rtrim(env_cfg('ADMIN_DATA_DIR', '/data'), '/\\');
}

function admin_debug(): bool
{
    return env_cfg('ADMIN_DEBUG', '0') === '1';
}

/** Alle Kontexte: Schlüssel => Konfiguration. 'accounts' steht immer an erster Stelle. */
function admin_registry(): array
{
    static $reg = null;
    if ($reg !== null) {
        return $reg;
    }

    $reg = [];
    $reg['accounts'] = [
        'key'      => 'accounts',
        'type'     => 'accounts',
        'name'     => env_cfg('ADMIN_ACCOUNTS_NAME', 'Accountverwaltung'),
        'tag'      => env_cfg('ADMIN_ACCOUNTS_TAG', 'LOGIN'),
        'servid'   => (int)env_cfg('ADMIN_ACCOUNTS_SERVID', '99'),
        'db'       => admin_db_cfg('ADMIN_LOGIN_DB'),
        'webhook'  => '',
        'anz_rassen' => 5,
        'oscar'    => 0,
    ];

    foreach (explode(',', env_cfg('ADMIN_SERVERS', '')) as $raw) {
        $key = strtolower(trim($raw));
        if ($key === '' || $key === 'accounts' || !preg_match('/^[a-z0-9]+$/', $key)) {
            continue;
        }
        $up = strtoupper($key);
        $reg[$key] = [
            'key'      => $key,
            'type'     => 'game',
            'name'     => env_cfg("ADMIN_{$up}_NAME", $up),
            'tag'      => env_cfg("ADMIN_{$up}_TAG", $up),
            'servid'   => (int)env_cfg("ADMIN_{$up}_SERVID", '0'),
            'db'       => admin_db_cfg("ADMIN_{$up}_DB"),
            'webhook'  => env_cfg("ADMIN_{$up}_WEBHOOK", ''),
            'anz_rassen' => (int)env_cfg("ADMIN_{$up}_ANZ_RASSEN", '5'),
            'oscar'    => (int)env_cfg("ADMIN_{$up}_OSCAR", '0'),
        ];
    }
    return $reg;
}

/** Schlüssel (URL-Pfad) eines Servers anhand seines Tags, z. B. "xDE" -> "xde". */
function admin_key_by_tag(string $tag): string
{
    foreach (admin_registry() as $key => $srv) {
        if (strcasecmp($srv['tag'], $tag) === 0) {
            return $key;
        }
    }
    return strtolower($tag);
}

function admin_db_cfg(string $prefix): array
{
    return [
        'host'     => env_cfg($prefix . '_HOST'),
        'user'     => env_cfg($prefix . '_USER'),
        'password' => env_cfg($prefix . '_PASSWORD'),
        'name'     => env_cfg($prefix . '_NAME'),
    ];
}

/** Öffnet eine MariaDB-Verbindung aus einer db-Konfiguration; Host darf "name:port" sein. */
function admin_db_connect(array $db): mysqli
{
    $host = $db['host'];
    $port = 3306;
    if (preg_match('/^(.+):(\d+)$/', $host, $m)) {
        $host = $m[1];
        $port = (int)$m[2];
    }
    $link = mysqli_connect($host, $db['user'], $db['password'], $db['name'], $port);
    $link->set_charset('utf8mb4');
    return $link;
}
