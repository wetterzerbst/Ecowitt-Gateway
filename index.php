<?php
session_start();
date_default_timezone_set('Europe/Berlin');

$config_dir    = __DIR__ . "/config";
$registry_file = $config_dir . "/stations.json";
$status_dir    = $config_dir . "/status/";

foreach ([$config_dir, $status_dir] as $d) {
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
}

function str_len_safe(string $val): int {
    return function_exists('mb_strlen') ? mb_strlen($val, 'UTF-8') : strlen($val);
}

// Fest vorgegebene Weiterleitungsziele (nicht frei änderbar) + freier experimenteller Port
$FIXED_TARGETS = [
    "skyvex" => [
        "label"        => "Skyvex",
        "type"         => "wunderground",
        "url"          => "https://api.skyvex.org/weatherstation/updateweatherstation.php",
        "min_interval" => 60,
        "fields"       => ["user", "pass"],
        "user_label"   => "Skyvex Station ID",
        "user_ph"      => "z. B. epk88W",
        "pass_label"   => "Skyvex Key / Passwort"
    ],
    "wetternetzwerk_pro" => [
        "label"        => "Wetternetzwerk Pro",
        "type"         => "wunderground",
        "url"          => "http://api.wetternetzwerk.pro/weatherstation/updateweatherstation.php",
        "min_interval" => 600,
        "fields"       => ["user", "pass"],
        "user_label"   => "Station ID",
        "user_ph"      => "z. B. 459",
        "pass_label"   => "Key / Passwort"
    ],
    "wunderground" => [
        "label"        => "Weather Underground",
        "type"         => "wunderground",
        "url"          => "http://weatherstation.wunderground.com/weatherstation/updateweatherstation.php",
        "min_interval" => 60,
        "fields"       => ["user", "pass"],
        "user_label"   => "WU Station ID",
        "user_ph"      => "z. B. IZERBS84",
        "pass_label"   => "WU Station Key"
    ],
    "cwop" => [
        "label"        => "CWOP",
        "type"         => "cwop",
        "url"          => "https://send.cwop.rest/",
        "min_interval" => 300,
        "fields"       => ["user", "geo"],
        "user_label"   => "CWOP Callsign / ID",
        "user_ph"      => "z. B. GWxxx",
        "pass_label"   => ""
    ],
    "meteo_services" => [
        "label"        => "Meteo-Services",
        "type"         => "meteo-services",
        "url"          => "https://channel1.meteo-services.com/stations/index.php",
        "min_interval" => 300,
        "fields"       => ["user", "geo", "alt"],
        "user_label"   => "Station ID",
        "user_ph"      => "z. B. VM5CBY8Y0V",
        "pass_label"   => ""
    ],
    "meteo_be" => [
        "label"        => "WOW Meteo.be",
        "type"         => "meteo_be",
        "url"          => "https://wow.meteo.be/api/v2/send/wow",
        "min_interval" => 300,
        "fields"       => ["user", "pass"],
        "user_label"   => "Site ID",
        "user_ph"      => "z. B. 019e5548-...",
        "pass_label"   => "Site Authentication Key / Passwort"
    ],
    "metoffice" => [
        "label"        => "WOW Met Office UK",
        "type"         => "metoffice",
        "url"          => "http://wow.metoffice.gov.uk/automaticreading",
        "min_interval" => 300,
        "fields"       => ["user", "pass"],
        "user_label"   => "Site ID",
        "user_ph"      => "z. B. cabbacba-...",
        "pass_label"   => "Site Authentication Key / Passwort"
    ],
    "windy" => [
        "label"        => "Windy",
        "type"         => "windy",
        "url"          => "https://stations.windy.com/api/v2/observation/update",
        "min_interval" => 300,
        "fields"       => ["user", "pass"],
        "user_label"   => "Station ID",
        "user_ph"      => "z. B. 2f0a83a00",
        "pass_label"   => "Windy API Key / Passwort"
    ],
    "pwsweather" => [
        "label"        => "PWSWeather",
        "type"         => "pwsweather",
        "url"          => "https://pwsupdate.pwsweather.com/api/v1/submitwx",
        "min_interval" => 300,
        "fields"       => ["user", "pass"],
        "user_label"   => "Station ID",
        "user_ph"      => "z. B. ZEWN002",
        "pass_label"   => "API Key / Passwort"
    ],
    "windguru" => [
        "label"        => "Windguru",
        "type"         => "windguru",
        "url"          => "http://www.windguru.cz/upload/api.php",
        "min_interval" => 60,
        "fields"       => ["user", "pass"],
        "user_label"   => "Windguru UID",
        "user_ph"      => "Benutzername / UID",
        "pass_label"   => "Windguru Passwort"
    ],
    "weathercloud" => [
        "label"        => "Weathercloud",
        "type"         => "weathercloud",
        "url"          => "http://api.weathercloud.net/v01/set",
        "min_interval" => 600,
        "fields"       => ["user", "pass"],
        "user_label"   => "Weathercloud WID",
        "user_ph"      => "z. B. e18131d8418b9203",
        "pass_label"   => "Weathercloud Key"
    ],
    "zewn" => [
        "label"        => "ZEWN",
        "type"         => "zewn",
        "base_url"     => "https://web.zewn.org/data",
        "min_interval" => 59,
        "fields"       => ["user", "mac_target"],
        "user_label"   => "ZEWN Ziel-Kennung (zewnXXX)",
        "user_ph"      => "z. B. zewn002",
        "pass_label"   => ""
    ],
    "custom" => [
        "label"        => "Freier / Experimenteller Port",
        "type"         => "custom",
        "url"          => "",
        "min_interval" => 60,
        "fields"       => ["custom_meta", "user", "pass", "geo_toggle"],
        "user_label"   => "ID / Benutzername (optional)",
        "user_ph"      => "Optional – darf leer bleiben",
        "pass_label"   => "Passwort / Key (optional)"
    ]
];

function normalize_mac(string $input): ?string {
    $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $input));
    if (strlen($hex) !== 12) {
        return null;
    }
    return implode(':', str_split($hex, 2));
}

function parse_coord(string $input, float $min, float $max): ?float {
    $clean = trim(str_replace(',', '.', $input));
    if ($clean === '') {
        return null;
    }
    if (!is_numeric($clean)) {
        return null;
    }
    $val = (float)$clean;
    if ($val < $min || $val > $max) {
        return null;
    }
    return round($val, 6);
}

function parse_email(string $input): ?string {
    $clean = trim($input);
    if ($clean === '') {
        return '';
    }
    if (strlen($clean) > 254 || !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    return $clean;
}

function read_registry_unlocked(string $file): array {
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function write_registry_atomic_unlocked(string $file, array $data): bool {
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return false;
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }

    $tmpFile = tempnam($dir, '.stations_tmp_');
    if ($tmpFile === false) {
        return false;
    }

    $payload = $json . PHP_EOL;
    $written = file_put_contents($tmpFile, $payload, LOCK_EX);
    if ($written === false || $written !== strlen($payload)) {
        @unlink($tmpFile);
        return false;
    }

    @chmod($tmpFile, 0664);
    if (!@rename($tmpFile, $file)) {
        @unlink($tmpFile);
        return false;
    }

    return true;
}

function load_registry(string $file): array {
    $dir = dirname($file);
    if (!is_dir($dir)) {
        return [];
    }
    $lockFp = @fopen($dir . '/stations.lock', 'c+');
    if (!$lockFp) {
        return read_registry_unlocked($file);
    }
    try {
        flock($lockFp, LOCK_SH);
        return read_registry_unlocked($file);
    } finally {
        @flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }
}

/**
 * Führt Lesen, Ändern und atomares Schreiben unter einem einzigen LOCK_EX aus.
 * Wirft RuntimeException bei Validierungs- oder Schreibfehlern.
 */
function mutate_registry(string $file, callable $mutator): array {
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        throw new RuntimeException("Konfigurationsverzeichnis konnte nicht erstellt werden.");
    }

    $lockFp = fopen($dir . '/stations.lock', 'c+');
    if (!$lockFp) {
        throw new RuntimeException("Lock-Datei konnte nicht geöffnet werden.");
    }

    try {
        if (!flock($lockFp, LOCK_EX)) {
            throw new RuntimeException("Konnte keinen exklusiven Schreib-Lock erhalten.");
        }

        $current = read_registry_unlocked($file);
        $updated = $mutator($current);

        if (!is_array($updated)) {
            throw new RuntimeException("Ungültiger Registry-Zustand nach Änderung.");
        }

        if (!write_registry_atomic_unlocked($file, $updated)) {
            throw new RuntimeException("Fehler beim Speichern in config/stations.json.");
        }

        return $updated;
    } finally {
        @flock($lockFp, LOCK_UN);
        fclose($lockFp);
    }
}

function verify_station_pin(array $station, string $pin): bool {
    $pin = trim($pin);
    if ($pin === '') {
        return false;
    }
    if (isset($station['pin_hash']) && is_string($station['pin_hash']) && $station['pin_hash'] !== '') {
        return password_verify($pin, $station['pin_hash']);
    }
    if (isset($station['pin']) && is_string($station['pin']) && $station['pin'] !== '') {
        return hash_equals($station['pin'], $pin);
    }
    return false;
}

function generate_custom_uid(array $servers): string {
    $used = [];
    foreach ($servers as $srv) {
        if (is_array($srv) && !empty($srv['custom_uid'])) {
            $used[(string)$srv['custom_uid']] = true;
        }
    }
    $n = 1;
    while (isset($used['custom_' . $n])) {
        $n++;
    }
    return 'custom_' . $n;
}

function extract_target_form_values(array $srv, array $stationDefaults = [], int $idx = -1): array {
    $tKey = (string)($srv['target_key'] ?? '');
    $user = '';
    $pass = '';
    $lat  = (isset($stationDefaults['lat']) && $stationDefaults['lat'] !== null && $stationDefaults['lat'] !== '') ? (string)$stationDefaults['lat'] : '';
    $lon  = (isset($stationDefaults['lon']) && $stationDefaults['lon'] !== null && $stationDefaults['lon'] !== '') ? (string)$stationDefaults['lon'] : '';
    $alt  = (isset($stationDefaults['alt']) && $stationDefaults['alt'] !== null && $stationDefaults['alt'] !== '') ? (string)$stationDefaults['alt'] : '0';
    $macT = '';

    $customUid      = (string)($srv['custom_uid'] ?? '');
    $customName     = (string)($srv['name'] ?? '');
    $customUrl      = (string)($srv['url'] ?? '');
    $customPort     = isset($srv['port']) ? (int)$srv['port'] : 80;
    $customInterval = isset($srv['min_interval']) ? (int)$srv['min_interval'] : 60;
    $customFormat   = (string)($srv['custom_format'] ?? 'wunderground');
    $includeGeo     = !empty($srv['include_geo']);

    switch ($tKey) {
        case 'skyvex':
        case 'wetternetzwerk_pro':
        case 'wunderground':
            $user = (string)($srv['wu_id'] ?? '');
            $pass = (string)($srv['wu_key'] ?? '');
            break;
        case 'cwop':
            $user = (string)($srv['call'] ?? '');
            if (isset($srv['lat']) && $srv['lat'] !== null && $srv['lat'] !== '') $lat = (string)$srv['lat'];
            if (isset($srv['lon']) && $srv['lon'] !== null && $srv['lon'] !== '') $lon = (string)$srv['lon'];
            break;
        case 'meteo_services':
            $user = (string)($srv['station_id'] ?? '');
            if (isset($srv['latitude']) && $srv['latitude'] !== null && $srv['latitude'] !== '')   $lat = (string)$srv['latitude'];
            if (isset($srv['longitude']) && $srv['longitude'] !== null && $srv['longitude'] !== '') $lon = (string)$srv['longitude'];
            if (isset($srv['altitude']) && $srv['altitude'] !== null && $srv['altitude'] !== '')   $alt = (string)$srv['altitude'];
            break;
        case 'meteo_be':
        case 'metoffice':
            $user = (string)($srv['mo_id'] ?? '');
            $pass = (string)($srv['mo_pin'] ?? '');
            break;
        case 'windy':
        case 'pwsweather':
            $user = (string)($srv['station_id'] ?? '');
            $pass = (string)($srv['password'] ?? '');
            break;
        case 'windguru':
            $user = (string)($srv['wg_uid'] ?? '');
            $pass = (string)($srv['wg_password'] ?? '');
            break;
        case 'weathercloud':
            $user = (string)($srv['wc_wid'] ?? '');
            $pass = (string)($srv['wc_key'] ?? '');
            break;
        case 'zewn':
            $user = (string)($srv['zewn_id'] ?? '');
            $macT = (string)($srv['station_mac'] ?? '');
            break;
        case 'custom':
            $user = (string)($srv['custom_id'] ?? '');
            $pass = (string)($srv['custom_pass'] ?? '');
            if (isset($srv['lat']) && $srv['lat'] !== null && $srv['lat'] !== '') $lat = (string)$srv['lat'];
            if (isset($srv['lon']) && $srv['lon'] !== null && $srv['lon'] !== '') $lon = (string)$srv['lon'];
            if (isset($srv['alt']) && $srv['alt'] !== null && $srv['alt'] !== '') $alt = (string)$srv['alt'];
            break;
    }

    return [
        'edit_idx'        => $idx,
        'target_key'      => $tKey,
        'username'        => $user,
        'password'        => $pass,
        'lat'             => $lat,
        'lon'             => $lon,
        'alt'             => $alt,
        'station_mac'     => $macT,
        'custom_uid'      => $customUid,
        'custom_name'     => $customName,
        'custom_url'      => $customUrl,
        'custom_port'     => $customPort,
        'custom_interval' => $customInterval,
        'custom_format'   => $customFormat,
        'include_geo'     => $includeGeo,
        'active'          => !empty($srv['active'])
    ];
}

function build_forward_server_entry(string $targetKey, array $spec, array $input, ?array $existingEntry = null, array $stationGeo = [], string $customUid = ''): array {
    $user      = trim((string)($input['username'] ?? ''));
    $passInput = (string)($input['password'] ?? '');

    $latParsed = parse_coord((string)($input['lat'] ?? ''), -90.0, 90.0);
    $lonParsed = parse_coord((string)($input['lon'] ?? ''), -180.0, 180.0);
    $altClean  = trim(str_replace(',', '.', (string)($input['alt'] ?? '')));

    $lat = ($latParsed !== null) ? $latParsed : (float)($stationGeo['lat'] ?? 0.0);
    $lon = ($lonParsed !== null) ? $lonParsed : (float)($stationGeo['lon'] ?? 0.0);
    $alt = ($altClean !== '' && is_numeric($altClean)) ? round((float)$altClean, 1) : (float)($stationGeo['alt'] ?? 0.0);

    $existingVals = is_array($existingEntry) ? extract_target_form_values($existingEntry, $stationGeo) : [];
    // Beim Editieren: Passwortfeld leer lassen = bisheriges Passwort beibehalten
    $pass = ($passInput !== '') ? trim($passInput) : (string)($existingVals['password'] ?? '');

    $entry = [
        "target_key"   => $targetKey,
        "active"       => isset($input['active']),
        "type"         => $spec['type'],
        "name"         => $spec['label'],
        "min_interval" => $spec['min_interval']
    ];

    if (isset($spec['url']) && $targetKey !== 'custom') {
        $entry['url'] = $spec['url'];
    }
    if (isset($spec['base_url'])) {
        $entry['base_url'] = $spec['base_url'];
    }

    switch ($targetKey) {
        case 'skyvex':
        case 'wetternetzwerk_pro':
        case 'wunderground':
            $entry['wu_id']  = $user;
            $entry['wu_key'] = $pass;
            break;
        case 'cwop':
            $entry['call'] = $user;
            $entry['lat']  = (float)$lat;
            $entry['lon']  = (float)$lon;
            break;
        case 'meteo_services':
            $entry['station_id'] = $user;
            $entry['latitude']   = (string)$lat;
            $entry['longitude']  = (string)$lon;
            $entry['altitude']   = (string)$alt;
            break;
        case 'meteo_be':
        case 'metoffice':
            $entry['mo_id']  = $user;
            $entry['mo_pin'] = $pass;
            break;
        case 'windy':
        case 'pwsweather':
            $entry['station_id'] = $user;
            $entry['password']   = $pass;
            break;
        case 'windguru':
            $entry['wg_uid']      = $user;
            $entry['wg_password'] = $pass;
            break;
        case 'weathercloud':
            $entry['wc_wid'] = $user;
            $entry['wc_key'] = $pass;
            break;
        case 'zewn':
            $entry['zewn_id']     = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $user));
            $entry['station_mac'] = normalize_mac((string)($input['station_mac'] ?? '')) ?? '';
            break;
        case 'custom':
            $customName = trim((string)($input['custom_name'] ?? ''));
            $customUrl  = trim((string)($input['custom_url'] ?? ''));
            $customPort = (int)($input['custom_port'] ?? 80);
            if ($customPort < 1 || $customPort > 65535) {
                $customPort = 80;
            }
            $customInterval = max(1, (int)($input['custom_interval'] ?? 60));
            $customFormat   = in_array(($input['custom_format'] ?? 'wunderground'), ['wunderground', 'ecowitt'], true)
                ? (string)$input['custom_format']
                : 'wunderground';
            $includeGeo = isset($input['include_geo']);

            $entry['custom_uid']    = $customUid !== '' ? $customUid : (string)($existingEntry['custom_uid'] ?? 'custom_1');
            $entry['name']          = $customName !== '' ? $customName : 'Experimenteller Port';
            $entry['url']           = $customUrl;
            $entry['port']          = $customPort;
            $entry['min_interval']  = $customInterval;
            $entry['custom_format'] = $customFormat;
            $entry['custom_id']     = $user;
            $entry['custom_pass']   = $pass;
            $entry['include_geo']   = $includeGeo;
            $entry['lat']           = $includeGeo ? (float)$lat : null;
            $entry['lon']           = $includeGeo ? (float)$lon : null;
            $entry['alt']           = $includeGeo ? (float)$alt : null;
            break;
    }

    return $entry;
}

$message  = "";
$errorMsg = "";
$registry = load_registry($registry_file);
$editFormData = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'logout') {
        unset($_SESSION['logged_in_passkey']);
        session_regenerate_id(true);
        $message = "Abgemeldet.";
    }

    elseif ($action === 'register') {
        $mac    = normalize_mac((string)($_POST['mac'] ?? ''));
        $pin    = trim((string)($_POST['pin'] ?? ''));
        $email  = parse_email((string)($_POST['email'] ?? ''));
        $offset = (float)str_replace(',', '.', (string)($_POST['pressure_offset_hpa'] ?? '0'));
        $latRaw = trim((string)($_POST['lat'] ?? ''));
        $lonRaw = trim((string)($_POST['lon'] ?? ''));
        $altRaw = trim((string)($_POST['alt'] ?? '0'));

        $latVal   = parse_coord($latRaw, -90.0, 90.0);
        $lonVal   = parse_coord($lonRaw, -180.0, 180.0);
        $altClean = str_replace(',', '.', $altRaw);

        if ($mac === null) {
            $errorMsg = "Ungültige MAC-Adresse.";
        } elseif (str_len_safe($pin) < 4) {
            $errorMsg = "Bitte ein Passwort mit mindestens 4 Zeichen festlegen.";
        } elseif ($email === null) {
            $errorMsg = "Bitte eine gültige E-Mail-Adresse eingeben oder das Feld leer lassen.";
        } elseif ($latRaw !== '' && $latVal === null) {
            $errorMsg = "Ungültiger Breitengrad (Lat muss zwischen -90 und 90 liegen).";
        } elseif ($lonRaw !== '' && $lonVal === null) {
            $errorMsg = "Ungültiger Längengrad (Lon muss zwischen -180 und 180 liegen).";
        } elseif ($altClean !== '' && !is_numeric($altClean)) {
            $errorMsg = "Ungültige Höhe (m).";
        } else {
            $passkey = strtoupper(md5($mac));
            $altVal  = ($altClean !== '') ? round((float)$altClean, 1) : 0.0;

            try {
                $registry = mutate_registry($registry_file, function (array $reg) use ($passkey, $mac, $pin, $email, $offset, $latVal, $lonVal, $altVal): array {
                    if (isset($reg[$passkey])) {
                        throw new RuntimeException("Diese Station ist bereits registriert. Bitte über den Login mit MAC und Passwort anmelden.");
                    }
                    $reg[$passkey] = [
                        "mac"               => $mac,
                        "passkey"           => $passkey,
                        "pin_hash"          => password_hash($pin, PASSWORD_DEFAULT),
                        "email"             => $email,
                        "pressureOffsetHpa" => $offset,
                        "lat"               => $latVal,
                        "lon"               => $lonVal,
                        "alt"               => $altVal,
                        "created_at"        => date("Y-m-d H:i:s"),
                        "forward_servers"   => []
                    ];
                    return $reg;
                });

                session_regenerate_id(true);
                $_SESSION['logged_in_passkey'] = $passkey;
                $message = "Station registriert und eingeloggt (Ziele starten inaktiv). PASSKEY: {$passkey}";
            } catch (RuntimeException $e) {
                $errorMsg = $e->getMessage();
            }
        }
    }

    elseif ($action === 'login') {
        $mac     = normalize_mac((string)($_POST['mac'] ?? ''));
        $pin     = trim((string)($_POST['pin'] ?? ''));
        $passkey = $mac !== null ? strtoupper(md5($mac)) : '';

        if ($passkey !== '' && isset($registry[$passkey]) && verify_station_pin($registry[$passkey], $pin)) {
            session_regenerate_id(true);
            $_SESSION['logged_in_passkey'] = $passkey;
            $message = "Erfolgreich angemeldet.";
        } else {
            unset($_SESSION['logged_in_passkey']);
            $errorMsg = "MAC-Adresse oder Passwort ungültig.";
        }
    }

    else {
        $loggedPk = strtoupper((string)($_SESSION['logged_in_passkey'] ?? ''));
        if ($loggedPk === '' || !isset($registry[$loggedPk])) {
            $errorMsg = "Bitte zuerst mit MAC und Passwort anmelden.";
        } else {
            if ($action === 'update_station_meta') {
                $email  = parse_email((string)($_POST['email'] ?? ''));
                $offset = (float)str_replace(',', '.', (string)($_POST['pressure_offset_hpa'] ?? '0'));
                $latRaw = trim((string)($_POST['lat'] ?? ''));
                $lonRaw = trim((string)($_POST['lon'] ?? ''));
                $altRaw = trim((string)($_POST['alt'] ?? '0'));

                $latVal   = parse_coord($latRaw, -90.0, 90.0);
                $lonVal   = parse_coord($lonRaw, -180.0, 180.0);
                $altClean = str_replace(',', '.', $altRaw);

                if ($email === null) {
                    $errorMsg = "Bitte eine gültige E-Mail-Adresse eingeben oder das Feld leer lassen.";
                } elseif ($latRaw !== '' && $latVal === null) {
                    $errorMsg = "Ungültiger Breitengrad (Lat muss zwischen -90 und 90 liegen).";
                } elseif ($lonRaw !== '' && $lonVal === null) {
                    $errorMsg = "Ungültiger Längengrad (Lon muss zwischen -180 und 180 liegen).";
                } elseif ($altClean !== '' && !is_numeric($altClean)) {
                    $errorMsg = "Ungültige Höhe (m).";
                } else {
                    $newAlt = ($altClean !== '') ? round((float)$altClean, 1) : 0.0;
                    try {
                        $registry = mutate_registry($registry_file, function (array $reg) use ($loggedPk, $email, $offset, $latVal, $lonVal, $newAlt): array {
                            if (!isset($reg[$loggedPk])) {
                                throw new RuntimeException("Station nicht gefunden.");
                            }
                            $reg[$loggedPk]['email']             = $email;
                            $reg[$loggedPk]['pressureOffsetHpa'] = $offset;
                            $reg[$loggedPk]['lat']               = $latVal;
                            $reg[$loggedPk]['lon']               = $lonVal;
                            $reg[$loggedPk]['alt']               = $newAlt;
                            return $reg;
                        });
                        $message = "Stationsdaten (Kontakt, Offset & Geokoordinaten) gespeichert.";
                    } catch (RuntimeException $e) {
                        $errorMsg = $e->getMessage();
                    }
                }
            }

            elseif ($action === 'change_password') {
                $currentPass = trim((string)($_POST['current_password'] ?? ''));
                $newPass     = trim((string)($_POST['new_password'] ?? ''));
                $confirmPass = trim((string)($_POST['new_password_confirm'] ?? ''));

                if (str_len_safe($newPass) < 4) {
                    $errorMsg = "Das neue Passwort muss mindestens 4 Zeichen lang sein.";
                } elseif (!hash_equals($newPass, $confirmPass)) {
                    $errorMsg = "Die beiden neuen Passwörter stimmen nicht überein.";
                } else {
                    try {
                        $registry = mutate_registry($registry_file, function (array $reg) use ($loggedPk, $currentPass, $newPass): array {
                            if (!isset($reg[$loggedPk]) || !verify_station_pin($reg[$loggedPk], $currentPass)) {
                                throw new RuntimeException("Aktuelles Passwort ist falsch.");
                            }
                            $reg[$loggedPk]['pin_hash'] = password_hash($newPass, PASSWORD_DEFAULT);
                            unset($reg[$loggedPk]['pin']);
                            return $reg;
                        });
                        $message = "Passwort erfolgreich geändert.";
                    } catch (RuntimeException $e) {
                        $errorMsg = $e->getMessage();
                    }
                }
            }

            elseif ($action === 'edit_target') {
                $idx = (int)($_POST['idx'] ?? -1);
                if (isset($registry[$loggedPk]['forward_servers'][$idx]) && is_array($registry[$loggedPk]['forward_servers'][$idx])) {
                    $stationGeo = [
                        'lat' => $registry[$loggedPk]['lat'] ?? '',
                        'lon' => $registry[$loggedPk]['lon'] ?? '',
                        'alt' => $registry[$loggedPk]['alt'] ?? '0'
                    ];
                    $editFormData = extract_target_form_values($registry[$loggedPk]['forward_servers'][$idx], $stationGeo, $idx);
                }
            }

            elseif ($action === 'save_target') {
                $targetKey = trim((string)($_POST['target_key'] ?? ''));
                $userVal   = trim((string)($_POST['username'] ?? ''));
                $customUrl = trim((string)($_POST['custom_url'] ?? ''));
                $editIdx   = isset($_POST['edit_idx']) && $_POST['edit_idx'] !== '' ? (int)$_POST['edit_idx'] : -1;
                $customUid = trim((string)($_POST['custom_uid'] ?? ''));

                if (!isset($FIXED_TARGETS[$targetKey])) {
                    $errorMsg = "Ungültiges Weiterleitungsziel.";
                } elseif ($targetKey !== 'custom' && $userVal === '') {
                    $errorMsg = "Benutzername / Kennung darf nicht leer sein.";
                } elseif ($targetKey === 'zewn' && !preg_match('/^zewn[a-z0-9_-]+$/i', $userVal)) {
                    $errorMsg = "Bei ZEWN bitte eine gültige Zielkennung wie zewn002 eintragen.";
                } elseif ($targetKey === 'custom' && $customUrl === '') {
                    $errorMsg = "Bitte für den freien Port eine Ziel-URL angeben.";
                } else {
                    $spec = $FIXED_TARGETS[$targetKey];
                    $postCopy = $_POST;
                    try {
                        $registry = mutate_registry($registry_file, function (array $reg) use ($loggedPk, $targetKey, $spec, $postCopy, $editIdx, $customUid): array {
                            if (!isset($reg[$loggedPk])) {
                                throw new RuntimeException("Station nicht gefunden.");
                            }
                            $stationGeo = [
                                'lat' => $reg[$loggedPk]['lat'] ?? 0.0,
                                'lon' => $reg[$loggedPk]['lon'] ?? 0.0,
                                'alt' => $reg[$loggedPk]['alt'] ?? 0.0
                            ];
                            $servers = is_array($reg[$loggedPk]['forward_servers'] ?? null) ? $reg[$loggedPk]['forward_servers'] : [];

                            if ($targetKey === 'custom') {
                                $existingMatch = null;
                                $replaceIdx = null;

                                if ($editIdx >= 0 && isset($servers[$editIdx]) && ($servers[$editIdx]['target_key'] ?? '') === 'custom') {
                                    $existingMatch = $servers[$editIdx];
                                    $replaceIdx = $editIdx;
                                } elseif ($customUid !== '') {
                                    foreach ($servers as $i => $existing) {
                                        if (($existing['target_key'] ?? '') === 'custom' && (string)($existing['custom_uid'] ?? '') === $customUid) {
                                            $existingMatch = $existing;
                                            $replaceIdx = $i;
                                            break;
                                        }
                                    }
                                }

                                $uidToUse = $customUid !== '' ? $customUid : (string)($existingMatch['custom_uid'] ?? generate_custom_uid($servers));
                                $newEntry = build_forward_server_entry($targetKey, $spec, $postCopy, $existingMatch, $stationGeo, $uidToUse);

                                if ($replaceIdx !== null) {
                                    $servers[$replaceIdx] = $newEntry;
                                } else {
                                    $servers[] = $newEntry;
                                }
                            } else {
                                $existingMatch = null;
                                $replaceIdx = null;
                                foreach ($servers as $i => $existing) {
                                    if (($existing['target_key'] ?? '') === $targetKey) {
                                        $existingMatch = $existing;
                                        $replaceIdx = $i;
                                        break;
                                    }
                                }

                                $newEntry = build_forward_server_entry($targetKey, $spec, $postCopy, $existingMatch, $stationGeo);
                                if ($replaceIdx !== null) {
                                    $servers[$replaceIdx] = $newEntry;
                                } else {
                                    $servers[] = $newEntry;
                                }
                            }

                            $reg[$loggedPk]['forward_servers'] = $servers;
                            return $reg;
                        });
                        $message = "Ziel '{$spec['label']}' gespeichert.";
                    } catch (RuntimeException $e) {
                        $errorMsg = $e->getMessage();
                    }
                }
            }

            elseif (in_array($action, ['toggle_target', 'remove_target'], true)) {
                $idx = (int)($_POST['idx'] ?? -1);
                try {
                    $registry = mutate_registry($registry_file, function (array $reg) use ($loggedPk, $action, $idx): array {
                        if (isset($reg[$loggedPk]['forward_servers'][$idx])) {
                            if ($action === 'toggle_target') {
                                $reg[$loggedPk]['forward_servers'][$idx]['active'] = !($reg[$loggedPk]['forward_servers'][$idx]['active'] ?? false);
                            } else {
                                array_splice($reg[$loggedPk]['forward_servers'], $idx, 1);
                            }
                        }
                        return $reg;
                    });
                    $message = "Aktualisiert.";
                } catch (RuntimeException $e) {
                    $errorMsg = $e->getMessage();
                }
            }
        }
    }
}

$loggedInPk = strtoupper((string)($_SESSION['logged_in_passkey'] ?? ''));
$currentStation = ($loggedInPk !== '' && isset($registry[$loggedInPk])) ? $registry[$loggedInPk] : null;
if ($loggedInPk !== '' && $currentStation === null) {
    unset($_SESSION['logged_in_passkey']);
    $loggedInPk = '';
}

$stationStatus = null;
if ($currentStation !== null && is_file($status_dir . $loggedInPk . ".json")) {
    $stationStatus = json_decode((string)file_get_contents($status_dir . $loggedInPk . ".json"), true);
}

$isFreshStation = ($currentStation !== null) && empty($currentStation['forward_servers']) && ($editFormData === null);

$defaultEmail = ($currentStation !== null && isset($currentStation['email'])) ? (string)$currentStation['email'] : '';
$defaultLat   = ($currentStation !== null && isset($currentStation['lat']) && $currentStation['lat'] !== null) ? (string)$currentStation['lat'] : '';
$defaultLon   = ($currentStation !== null && isset($currentStation['lon']) && $currentStation['lon'] !== null) ? (string)$currentStation['lon'] : '';
$defaultAlt   = ($currentStation !== null && isset($currentStation['alt']) && $currentStation['alt'] !== null) ? (string)$currentStation['alt'] : '0';

$firstTargetKey        = !empty($FIXED_TARGETS) ? (string)key($FIXED_TARGETS) : 'custom';
$initialEditIdx        = isset($editFormData['edit_idx']) ? (int)$editFormData['edit_idx'] : -1;
$initialTargetKey      = isset($editFormData['target_key']) && $editFormData['target_key'] !== '' ? (string)$editFormData['target_key'] : $firstTargetKey;
$initialUser           = (string)($editFormData['username'] ?? '');
$initialLat            = isset($editFormData['lat']) ? (string)$editFormData['lat'] : $defaultLat;
$initialLon            = isset($editFormData['lon']) ? (string)$editFormData['lon'] : $defaultLon;
$initialAlt            = isset($editFormData['alt']) ? (string)$editFormData['alt'] : $defaultAlt;
$initialMacT           = (string)($editFormData['station_mac'] ?? '');
$initialCustomUid      = (string)($editFormData['custom_uid'] ?? '');
$initialCustomName     = (string)($editFormData['custom_name'] ?? '');
$initialCustomUrl      = (string)($editFormData['custom_url'] ?? '');
$initialCustomPort     = isset($editFormData['custom_port']) ? (int)$editFormData['custom_port'] : 80;
$initialCustomInterval = isset($editFormData['custom_interval']) ? (int)$editFormData['custom_interval'] : 60;
$initialCustomFormat   = (string)($editFormData['custom_format'] ?? 'wunderground');
$initialIncludeGeo     = ($editFormData !== null) ? !empty($editFormData['include_geo']) : false;
$initialActive         = ($editFormData !== null) ? !empty($editFormData['active']) : false;
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Ecowitt Forwarding Hub</title>
<style>
  body { font-family: system-ui, sans-serif; max-width: 820px; margin: 2rem auto; padding: 0 1rem; background: #f5f7fa; color: #1f2937; }
  .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1.15rem; margin-bottom: 1.15rem; }
  label { display: block; font-size: .85rem; font-weight: 600; margin-top: .55rem; }
  input, select { width: 100%; box-sizing: border-box; padding: .45rem; margin-top: .2rem; border: 1px solid #cbd5e1; border-radius: 6px; }
  .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: .85rem; }
  .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: .85rem; }
  button { margin-top: .75rem; padding: .48rem .9rem; border: 0; border-radius: 6px; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; }
  button.secondary { background: #475569; }
  button.danger { background: #b91c1c; }
  .ok { background: #ecfdf5; border-color: #10b981; color: #065f46; }
  .err { background: #fef2f2; border-color: #ef4444; color: #991b1b; }
  code { background: #f1f5f9; padding: .15rem .35rem; border-radius: 4px; }
  table { width: 100%; border-collapse: collapse; margin-top: .6rem; font-size: .9rem; }
  th, td { border-bottom: 1px solid #e5e7eb; padding: .45rem; text-align: left; }
  .opt-field { display: none; }
  .topbar { display: flex; justify-content: space-between; align-items: center; }
  .hint { font-size: .8rem; color: #4b5563; margin-top: .25rem; }
  details { margin-top: 1rem; border-top: 1px solid #e5e7eb; padding-top: .75rem; }
  summary { cursor: pointer; font-weight: 600; font-size: .92rem; color: #0f766e; }
</style>
</head>
<body>
  <h1>Ecowitt Forwarding Hub</h1>
  <p>Server-IP / Hostname: <code>ecowitt.zewn.org</code> · Path: <code>/post.php</code> · Port: <code>80</code> · Upload-Interval: <code>60</code><br>
  Support: <a href=mailto:ecowitt@zewn.org>ecowitt@zewn.org</a> · In Kooperation mit <a href=https://meteo-services.com>MeteoServices</a> und <a href=https://zewn.org>ZEWN</a></p>

  <?php if ($message !== ""): ?><div class="card ok"><?= htmlspecialchars($message) ?></div><?php endif; ?>
  <?php if ($errorMsg !== ""): ?><div class="card err"><?= htmlspecialchars($errorMsg) ?></div><?php endif; ?>

  <?php if ($currentStation === null): ?>
    <div class="grid-2">
      <div class="card">
        <h2>Login (MAC + Passwort)</h2>
        <form method="post" autocomplete="off">
          <input type="hidden" name="action" value="login">
          <label>MAC-Adresse</label>
          <input type="text" name="mac" required placeholder="EC:64:C9:DE:0D:7A" autocomplete="off">
          <label>Passwort</label>
          <input type="password" name="pin" required autocomplete="current-password">
          <button type="submit">Anmelden</button>
        </form>
      </div>

      <div class="card">
        <h2>Neue Station registrieren</h2>
        <form method="post" autocomplete="off">
          <input type="hidden" name="action" value="register">
          <label>MAC-Adresse</label>
          <input type="text" name="mac" required placeholder="EC:64:C9:DE:0D:7A" autocomplete="off">
          <label>Passwort festlegen</label>
          <input type="password" name="pin" required minlength="4" autocomplete="new-password">
          <div class="hint">Mindestens 4 Zeichen.</div>
          <label>E-Mail-Adresse (für Rückfragen des Hub-Betreibers)</label>
          <input type="email" name="email" placeholder="betreiber@beispiel.de" autocomplete="email">
          <div class="hint">Optional, wird nicht öffentlich angezeigt.</div>
          <div class="grid-3">
            <div>
              <label>Breitengrad (Lat)</label>
              <input type="text" name="lat" placeholder="51.9995">
            </div>
            <div>
              <label>Längengrad (Lon)</label>
              <input type="text" name="lon" placeholder="12.1486">
            </div>
            <div>
              <label>Höhe (m)</label>
              <input type="text" name="alt" value="0">
            </div>
          </div>
          <label>Luftdruck-Offset (hPa)</label>
          <input type="text" name="pressure_offset_hpa" value="0.0">
          <button type="submit">Registrieren</button>
        </form>
      </div>
    </div>
  <?php else: ?>
    <div class="card">
      <div class="topbar">
        <div>
          <h2>Meine Station: <code><?= htmlspecialchars((string)$currentStation['mac']) ?></code></h2>
          <p><strong>PASSKEY:</strong> <code><?= htmlspecialchars($loggedInPk) ?></code></p>
        </div>
        <form method="post" style="margin:0">
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="secondary">Abmelden</button>
        </form>
      </div>

      <?php if (is_array($stationStatus)): ?>
        <p><strong>Letzter Empfang:</strong> <?= htmlspecialchars((string)($stationStatus['last_seen'] ?? '-')) ?> · <code><?= htmlspecialchars((string)json_encode($stationStatus['targets'] ?? [])) ?></code></p>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <input type="hidden" name="action" value="update_station_meta">
        <label>E-Mail-Adresse (für Rückfragen des Hub-Betreibers)</label>
        <input type="email" name="email" placeholder="betreiber@beispiel.de" autocomplete="email" value="<?= htmlspecialchars($defaultEmail) ?>">
        <div class="grid-3">
          <div>
            <label>Breitengrad (Lat)</label>
            <input type="text" name="lat" placeholder="51.9995" value="<?= htmlspecialchars($defaultLat) ?>">
          </div>
          <div>
            <label>Längengrad (Lon)</label>
            <input type="text" name="lon" placeholder="12.1486" value="<?= htmlspecialchars($defaultLon) ?>">
          </div>
          <div>
            <label>Höhe (m)</label>
            <input type="text" name="alt" value="<?= htmlspecialchars($defaultAlt) ?>">
          </div>
        </div>
        <label>Luftdruck-Offset für <code>baromrelin</code> (hPa)</label>
        <div class="grid-2">
          <input type="text" name="pressure_offset_hpa" value="<?= htmlspecialchars((string)($currentStation['pressureOffsetHpa'] ?? 0.0)) ?>">
          <button type="submit" style="margin-top:.2rem">Stationsdaten speichern</button>
        </div>
      </form>

      <details>
        <summary>Passwort ändern</summary>
        <form method="post" autocomplete="off">
          <input type="hidden" name="action" value="change_password">
          <label>Aktuelles Passwort</label>
          <input type="password" name="current_password" required autocomplete="current-password">
          <div class="grid-2">
            <div>
              <label>Neues Passwort (mind. 4 Zeichen)</label>
              <input type="password" name="new_password" required minlength="4" autocomplete="new-password">
            </div>
            <div>
              <label>Neues Passwort wiederholen</label>
              <input type="password" name="new_password_confirm" required minlength="4" autocomplete="new-password">
            </div>
          </div>
          <button type="submit" class="secondary">Passwort ändern</button>
        </form>
      </details>
    </div>

    <div class="card">
      <h3>Konfigurierte Ziele</h3>
      <?php if (empty($currentStation['forward_servers'])): ?>
        <p>Alle Ziele starten inaktiv – noch keine Weiterleitungsziele eingerichtet.</p>
      <?php else: ?>
        <table>
          <thead><tr><th>Status</th><th>Ziel</th><th>Kennung / ID</th><th>Intervall</th><th>Aktion</th></tr></thead>
          <tbody>
          <?php
          $stationGeoForList = [
              'lat' => $currentStation['lat'] ?? '',
              'lon' => $currentStation['lon'] ?? '',
              'alt' => $currentStation['alt'] ?? '0'
          ];
          foreach (($currentStation['forward_servers'] ?? []) as $i => $srv):
              $vals = extract_target_form_values($srv, $stationGeoForList, $i);
          ?>
            <tr>
              <td><?= !empty($srv['active']) ? 'Aktiv' : 'Inaktiv' ?></td>
              <td><?= htmlspecialchars((string)($srv['name'] ?? '')) ?></td>
              <td><code><?= htmlspecialchars($vals['username'] !== '' ? $vals['username'] : ($vals['custom_uid'] !== '' ? $vals['custom_uid'] : '-')) ?></code></td>
              <td><?= (int)($srv['min_interval'] ?? 0) ?> s</td>
              <td>
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="edit_target">
                  <input type="hidden" name="idx" value="<?= $i ?>">
                  <button type="submit" class="secondary">Bearbeiten</button>
                </form>
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="toggle_target">
                  <input type="hidden" name="idx" value="<?= $i ?>">
                  <button type="submit" class="secondary">An/Aus</button>
                </form>
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="remove_target">
                  <input type="hidden" name="idx" value="<?= $i ?>">
                  <button type="submit" class="danger">Entfernen</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>

      <h3>Zugangsdaten für festes Ziel / freien Port eintragen oder bearbeiten</h3>
      <form method="post" autocomplete="off">
        <input type="hidden" name="action" value="save_target">
        <input type="hidden" name="edit_idx" id="inp-edit-idx" value="<?= (int)$initialEditIdx ?>">
        <input type="hidden" name="custom_uid" id="inp-custom-uid" value="<?= htmlspecialchars($initialCustomUid) ?>">

        <label>Weiterleitungsziel</label>
        <select name="target_key" id="targetSelect" onchange="onTargetSelectChange()">
          <?php foreach ($FIXED_TARGETS as $tKey => $tSpec): ?>
            <option
              value="<?= htmlspecialchars($tKey) ?>"
              data-fields="<?= htmlspecialchars(implode(',', $tSpec['fields'])) ?>"
              data-user-label="<?= htmlspecialchars($tSpec['user_label']) ?>"
              data-user-ph="<?= htmlspecialchars($tSpec['user_ph']) ?>"
              data-pass-label="<?= htmlspecialchars($tSpec['pass_label']) ?>"
              <?= $initialTargetKey === $tKey ? 'selected' : '' ?>>
              <?= htmlspecialchars($tSpec['label']) ?><?= $tKey !== 'custom' ? ' (' . (int)$tSpec['min_interval'] . 's)' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>

        <div id="box-custom" class="opt-field">
          <div class="grid-2">
            <div>
              <label>Name des Anbieters</label>
              <input type="text" name="custom_name" id="inp-custom-name" placeholder="z. B. Experimenteller Testserver" value="<?= htmlspecialchars($initialCustomName) ?>">
            </div>
            <div>
              <label>Protokoll-Format</label>
              <select name="custom_format" id="inp-custom-format">
                <option value="wunderground" <?= $initialCustomFormat === 'wunderground' ? 'selected' : '' ?>>Wunderground-Format</option>
                <option value="ecowitt" <?= $initialCustomFormat === 'ecowitt' ? 'selected' : '' ?>>Ecowitt-Format</option>
              </select>
            </div>
          </div>
          <label>Ziel-URL</label>
          <input type="text" name="custom_url" id="inp-custom-url" placeholder="http://beispiel.org/post.php oder https://..." value="<?= htmlspecialchars($initialCustomUrl) ?>">
          <div class="grid-2">
            <div>
              <label>Port</label>
              <input type="number" name="custom_port" id="inp-custom-port" min="1" max="65535" value="<?= (int)$initialCustomPort ?>">
            </div>
            <div>
              <label>Sekundentakt (min_interval)</label>
              <input type="number" name="custom_interval" id="inp-custom-interval" min="1" value="<?= (int)$initialCustomInterval ?>">
            </div>
          </div>
        </div>

        <div class="grid-2">
          <div id="box-user" class="opt-field">
            <label id="lbl-user">Benutzername / Kennung</label>
            <input type="text" name="username" id="inp-user" autocomplete="off" value="<?= htmlspecialchars($initialUser) ?>">
            <div class="hint" id="hint-user"></div>
          </div>
          <div id="box-pass" class="opt-field">
            <label id="lbl-pass">Passwort / Key</label>
            <input type="password" name="password" id="inp-pass" autocomplete="new-password" placeholder="Leer lassen = unverändert bei Bearbeitung">
          </div>
        </div>

        <div id="box-geo" class="opt-field grid-2">
          <div>
            <label>Breitengrad (Lat)</label>
            <input type="text" name="lat" id="inp-lat" placeholder="51.9995" value="<?= htmlspecialchars($initialLat) ?>">
          </div>
          <div>
            <label>Längengrad (Lon)</label>
            <input type="text" name="lon" id="inp-lon" placeholder="12.1486" value="<?= htmlspecialchars($initialLon) ?>">
          </div>
        </div>

        <div id="box-alt" class="opt-field">
          <label>Höhe (m)</label>
          <input type="text" name="alt" id="inp-alt" value="<?= htmlspecialchars($initialAlt) ?>">
        </div>

        <div id="box-geo-toggle" class="opt-field">
          <label><input type="checkbox" name="include_geo" id="inp-include-geo" style="width:auto" <?= $initialIncludeGeo ? 'checked' : '' ?>> GEO-Daten übernehmen und mitsenden (Lat, Lon, Höhe)</label>
        </div>

        <div id="box-mac" class="opt-field">
          <label>Ziel-MAC (optional, leer = eigene MAC)</label>
          <input type="text" name="station_mac" id="inp-mac" autocomplete="off" placeholder="leer = eigene Stations-MAC" value="<?= htmlspecialchars($initialMacT) ?>">
        </div>

        <label><input type="checkbox" name="active" id="inp-active" style="width:auto" <?= $initialActive ? 'checked' : '' ?>> Ziel aktivieren</label>
        <button type="submit">Speichern</button>
      </form>
    </div>
  <?php endif; ?>

<script>
const IS_EDIT_INIT = <?= $editFormData !== null ? 'true' : 'false' ?>;
const IS_FRESH_INIT = <?= $isFreshStation ? 'true' : 'false' ?>;
const STATION_GEO = {
  lat: <?= json_encode($defaultLat) ?>,
  lon: <?= json_encode($defaultLon) ?>,
  alt: <?= json_encode($defaultAlt) ?>
};

function syncTargetFields(clearInputs) {
  const sel = document.getElementById('targetSelect');
  if (!sel) return;
  const opt = sel.options[sel.selectedIndex];
  const fields = (opt?.dataset.fields || '').split(',');

  const showCustomMeta = fields.includes('custom_meta');
  const showUser       = fields.includes('user');
  const showPass       = fields.includes('pass');
  const showGeo        = fields.includes('geo');
  const showAlt        = fields.includes('alt');
  const showGeoToggle  = fields.includes('geo_toggle');
  const showMac        = fields.includes('mac_target');

  document.getElementById('box-custom').style.display     = showCustomMeta ? 'block' : 'none';
  document.getElementById('box-user').style.display       = showUser       ? 'block' : 'none';
  document.getElementById('box-pass').style.display       = showPass       ? 'block' : 'none';
  document.getElementById('box-geo').style.display        = showGeo        ? 'grid'  : 'none';
  document.getElementById('box-alt').style.display        = showAlt        ? 'block' : 'none';
  document.getElementById('box-geo-toggle').style.display = showGeoToggle  ? 'block' : 'none';
  document.getElementById('box-mac').style.display        = showMac        ? 'block' : 'none';

  const lblUser  = document.getElementById('lbl-user');
  const inpUser  = document.getElementById('inp-user');
  const hintUser = document.getElementById('hint-user');
  const lblPass  = document.getElementById('lbl-pass');
  const inpPass  = document.getElementById('inp-pass');
  const inpAct   = document.getElementById('inp-active');

  if (lblUser && opt) lblUser.textContent = opt.dataset.userLabel || 'Benutzername / Kennung';
  if (inpUser && opt) inpUser.placeholder = opt.dataset.userPh || '';
  if (lblPass && opt) lblPass.textContent = opt.dataset.passLabel || 'Passwort / Key';

  if (hintUser && opt) {
    if (opt.value === 'zewn') {
      hintUser.textContent = 'Ziel-URL wird automatisch als https://web.zewn.org/data/<zewnXXX>/post.php zusammengesetzt.';
    } else if (opt.value === 'custom') {
      hintUser.textContent = 'Jeder neue freie Port wird als eigenes Ziel angelegt. ID und Passwort sind optional.';
    } else {
      hintUser.textContent = '';
    }
  }

  if (clearInputs) {
    const inpEditIdx    = document.getElementById('inp-edit-idx');
    const inpCustomUid  = document.getElementById('inp-custom-uid');
    if (inpEditIdx) inpEditIdx.value = '-1';
    if (inpCustomUid) inpCustomUid.value = '';

    if (inpUser) inpUser.value = '';
    if (inpPass) inpPass.value = '';
    const inpLat        = document.getElementById('inp-lat');
    const inpLon        = document.getElementById('inp-lon');
    const inpAlt        = document.getElementById('inp-alt');
    const inpMac        = document.getElementById('inp-mac');
    const inpCustomName = document.getElementById('inp-custom-name');
    const inpCustomUrl  = document.getElementById('inp-custom-url');
    const inpCustomPort = document.getElementById('inp-custom-port');
    const inpCustomInt  = document.getElementById('inp-custom-interval');
    const inpCustomFmt  = document.getElementById('inp-custom-format');
    const inpIncGeo     = document.getElementById('inp-include-geo');

    if (inpLat) inpLat.value = STATION_GEO.lat || '';
    if (inpLon) inpLon.value = STATION_GEO.lon || '';
    if (inpAlt) inpAlt.value = STATION_GEO.alt || '0';
    if (inpMac) inpMac.value = '';
    if (inpCustomName) inpCustomName.value = '';
    if (inpCustomUrl) inpCustomUrl.value = '';
    if (inpCustomPort) inpCustomPort.value = '80';
    if (inpCustomInt) inpCustomInt.value = '60';
    if (inpCustomFmt) inpCustomFmt.value = 'wunderground';
    if (inpIncGeo) inpIncGeo.checked = false;
    if (inpAct) inpAct.checked = false;
  } else if (IS_FRESH_INIT && inpAct) {
    inpAct.checked = false;
  }
}

function onTargetSelectChange() {
  syncTargetFields(true);
}

syncTargetFields(!IS_EDIT_INIT);
</script>
</body>
</html>
