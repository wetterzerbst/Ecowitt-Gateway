<?php
date_default_timezone_set('Europe/Berlin');

// ==========================================
// 1. ZENTRALE HUB-KONFIGURATION (./config/)
// ==========================================
$config_dir    = __DIR__ . "/config";
$registry_file = $config_dir . "/stations.json";
$cache_dir     = $config_dir . "/cache/";
$status_dir    = $config_dir . "/status/";
$error_log     = $config_dir . "/hub_error.log";

function ensure_config_dirs(array $dirs): void {
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }
}

function write_hub_log(string $message): void {
    global $error_log, $config_dir;
    ensure_config_dirs([$config_dir]);
    $timestamp = date("Y-m-d H:i:s");
    file_put_contents($error_log, "[$timestamp] $message" . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function save_station_status(string $passkey, array $statusData): void {
    global $status_dir;
    ensure_config_dirs([$status_dir]);
    $file = $status_dir . $passkey . ".json";
    file_put_contents($file, json_encode($statusData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function load_station_by_passkey(string $registryPath, string $passkey): ?array {
    if (!is_file($registryPath)) {
        return null;
    }
    $fp = fopen($registryPath, "r");
    if (!$fp) {
        return null;
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $data = json_decode((string)$raw, true);
    if (!is_array($data) || !isset($data[$passkey]) || !is_array($data[$passkey])) {
        return null;
    }
    return $data[$passkey];
}

// Erweiterte Berechnung für die Evapotranspiration (Meteo-Services)
function calculateET_Advanced($tempC, $solarradiation, $vpd, $windspeed) {
    $hour = (int)date('H');
    if ($hour < 5 || $hour > 20) {
        $sun_factor = 0.05;
    } elseif ($hour >= 11 && $hour <= 15) {
        $sun_factor = 1.0;
    } else {
        $sun_factor = 0.5;
    }
    $et_rate = $sun_factor * ((0.0005 * $solarradiation) + (0.0003 * $vpd * $windspeed));
    return round(max(0, $et_rate), 3);
}

ensure_config_dirs([$config_dir, $cache_dir, $status_dir]);

// ==========================================
// 2. AUTHENTIFIZIERUNG ÜBER PASSKEY (MD5-MAC)
// ==========================================
$incomingPasskey = strtoupper(trim((string)($_POST["PASSKEY"] ?? "")));
if ($incomingPasskey === "" || !preg_match('/^[A-F0-9]{32}$/', $incomingPasskey)) {
    header('HTTP/1.1 403 Forbidden');
    echo "Zugriff verweigert.";
    exit;
}

$station = load_station_by_passkey($registry_file, $incomingPasskey);
if ($station === null || !empty($station['disabled'])) {
    header('HTTP/1.1 403 Forbidden');
    echo "Station nicht registriert.";
    exit;
}

$mac               = strtoupper((string)($station['mac'] ?? ''));
$md5hash           = $incomingPasskey;
$pressureOffsetHpa = (float)($station['pressureOffsetHpa'] ?? 0.0);
$forward_servers   = is_array($station['forward_servers'] ?? null) ? $station['forward_servers'] : [];

// Saubere Arbeitskopie der eingehenden POST-Daten anlegen (KEINE lokale CSV-Speicherung)
$daten = $_POST;

// ==========================================
// 3. LUFTDRUCK-KORREKTUR NUR FÜR baromrelin
// ==========================================
if ($pressureOffsetHpa != 0.0 && isset($daten['baromrelin']) && $daten['baromrelin'] !== '') {
    $rohInHg = (float)str_replace(',', '.', (string)$daten['baromrelin']);
    $offsetInHg = $pressureOffsetHpa / 33.8639;
    $daten['baromrelin'] = round($rohInHg + $offsetInHg, 4);
}

// ==========================================
// 4. WEITERLEITUNG (FORWARDING HUB)
// ==========================================
$dispatchSummary = [];
$anyActiveTarget = false;

foreach ($forward_servers as $server) {
    if (($server['active'] ?? false) !== true) {
        continue;
    }
    $anyActiveTarget = true;

    $type       = (string)($server['type'] ?? '');
    $serverName = (string)($server['name'] ?? ($type !== '' ? $type : 'unknown'));
    $cacheKey   = ($type === 'custom' && !empty($server['custom_uid']))
        ? (string)$server['custom_uid']
        : $serverName;
    $cache_file = $cache_dir . $md5hash . "_" . md5($cacheKey) . ".txt";

    // --- INTERVALL-SCHUTZ PRÜFEN (PRO STATION + ZIEL) ---
    $minInterval = isset($server['min_interval']) ? (int)$server['min_interval'] : 0;
    if ($minInterval > 0) {
        $last_send = is_file($cache_file) ? (int)file_get_contents($cache_file) : 0;
        if ((time() - $last_send) < $minInterval) {
            $dispatchSummary[$serverName] = "skipped_interval";
            continue;
        }
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);

    $handled = true;

    if ($type === 'wunderground') {
        $wu_data = [
            "ID"       => $server['wu_id'] ?? '',
            "PASSWORD" => $server['wu_key'] ?? '',
            "action"   => "updateraw",
            "dateutc"  => isset($daten['dateutc']) && $daten['dateutc'] !== '' ? $daten['dateutc'] : gmdate("Y-m-d H:i:s")
        ];
        foreach ($daten as $key => $value) {
            if ($key !== "PASSKEY") {
                $wu_data[$key] = $value;
            }
        }

        if (isset($daten['baromrelin']) && $daten['baromrelin'] !== '') {
            $wu_data['baromin'] = round((float)$daten['baromrelin'], 2);
        }

        if (!isset($wu_data['dewptf']) && isset($wu_data['tempf']) && isset($wu_data['humidity']) && $daten['tempf'] !== '' && $daten['humidity'] !== '') {
            $tf = (float)$wu_data['tempf'];
            $rh = (float)$wu_data['humidity'];
            if ($rh > 0) {
                $tc = ($tf - 32) * 5 / 9;
                $a = 17.625; $b = 243.04;
                $alpha = (($a * $tc) / ($b + $tc)) + log($rh / 100);
                $tdc = ($b * $alpha) / ($a - $alpha);
                $wu_data['dewptf'] = round(($tdc * 9 / 5) + 32, 1);
            }
        }
        $wu_data['action'] = 'updateraw';
        $wu_data = array_filter($wu_data, function($value) { return $value !== null; });

        curl_setopt($ch, CURLOPT_URL, $server['url'] . "?" . http_build_query($wu_data));
        curl_setopt($ch, CURLOPT_USERAGENT, 'GW1100A ZEWN ecowitt.zewn.org');
    }

    elseif ($type === 'cwop') {
        $pressureRaw = isset($daten['baromrelin']) && $daten['baromrelin'] !== '' ? (float)$daten['baromrelin'] * 33.8639 : 0;
        $pressureFinal = round($pressureRaw, 1);

        $payload = [
            "id"             => (string)($server['call'] ?? ''),
            "lat"            => (float)($server['lat'] ?? 0),
            "long"           => (float)($server['lon'] ?? 0),
            "time"           => (int)(time() * 1000),
            "tempf"          => isset($daten['tempf']) && $daten['tempf'] !== '' ? (float)$daten['tempf'] : 0,
            "windspeedmph"   => isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '' ? (float)$daten['windspeedmph'] : 0,
            "windgustmph"    => isset($daten['windgustmph']) && $daten['windgustmph'] !== '' ? (float)$daten['windgustmph'] : 0,
            "winddir"        => isset($daten['winddir']) && $daten['winddir'] !== '' ? (int)$daten['winddir'] : 0,
            "pressure"       => $pressureFinal,
            "humidity"       => isset($daten['humidity']) && $daten['humidity'] !== '' ? (int)$daten['humidity'] : 0,
            "solarradiation" => isset($daten['solarradiation']) && $daten['solarradiation'] !== '' ? (int)$daten['solarradiation'] : 0,
            "rainin"         => isset($daten['hourlyrainin']) && $daten['hourlyrainin'] !== '' ? (float)$daten['hourlyrainin'] : 0,
            "dailyrainin"    => isset($daten['dailyrainin']) && $daten['dailyrainin'] !== '' ? (float)$daten['dailyrainin'] : 0,
            "last24hrrainin" => isset($daten['last24hrainin']) && $daten['last24hrainin'] !== '' ? (float)$daten['last24hrainin'] : 0
        ];

        $jsonString = json_encode($payload);
        curl_setopt($ch, CURLOPT_URL, $server['url']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonString);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Content-Length: ' . strlen($jsonString)]);
    }

    elseif ($type === 'meteo-services') {
        $timestamp = (isset($daten['dateutc']) && $daten['dateutc'] !== '')
            ? strtotime($daten['dateutc'] . " UTC")
            : time();
        if (!$timestamp) {
            $timestamp = time();
        }
        $datum    = gmdate("YmdHi", $timestamp);
        $utcstamp = $timestamp;

        $tempC    = (isset($daten['tempf']) && $daten['tempf'] !== '') ? round(((float)$daten['tempf'] - 32) * 5 / 9, 1) : 0.0;
        $humidity = (isset($daten['humidity']) && $daten['humidity'] !== '') ? round((float)$daten['humidity'], 1) : 0.0;

        $rhFactor = $humidity <= 0 ? 0.01 : ($humidity > 100 ? 100 : $humidity);
        $a = 17.62;
        $b = 243.12;
        $gamma = log($rhFactor / 100.0) + ($a * $tempC) / ($b + $tempC);
        $dewpoint = round(($b * $gamma) / ($a - $gamma), 1);

        $windspeed = (isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '') ? round((float)$daten['windspeedmph'] * 0.44704, 1) : 0.0;
        $windgust  = (isset($daten['windgustmph']) && $daten['windgustmph'] !== '') ? round((float)$daten['windgustmph'] * 0.44704, 1) : 0.0;
        $winddir   = (isset($daten['winddir']) && $daten['winddir'] !== '') ? (int)round((float)$daten['winddir']) : 0;
        $press     = (isset($daten['baromrelin']) && $daten['baromrelin'] !== '') ? round((float)$daten['baromrelin'] * 33.8639, 2) : 0.0;

        $rainrate_mm = (isset($daten['rainratein']) && $daten['rainratein'] !== '') ? round((float)$daten['rainratein'] * 25.4, 2) : 0.0;
        $rainh_mm    = (isset($daten['hourlyrainin']) && $daten['hourlyrainin'] !== '') ? round((float)$daten['hourlyrainin'] * 25.4, 2) : 0.0;
        $raind_mm    = (isset($daten['dailyrainin']) && $daten['dailyrainin'] !== '') ? round((float)$daten['dailyrainin'] * 25.4, 2) : 0.0;

        $solarradiation = (isset($daten['solarradiation']) && $daten['solarradiation'] !== '') ? round((float)$daten['solarradiation'], 1) : 0.0;
        $uv             = (isset($daten['uv']) && $daten['uv'] !== '') ? (int)round((float)$daten['uv']) : 0;
        $vpd            = (isset($daten['vpd']) && $daten['vpd'] !== '') ? (float)$daten['vpd'] : 0.0;

        $cloudbase = round(($tempC - $dewpoint) * 125);
        if ($cloudbase < 0) {
            $cloudbase = 0;
        }

        $appTemp = ($windspeed < 0.1)
            ? $tempC
            : round(13.12 + 0.6215 * $tempC - 11.37 * pow($windspeed, 0.16) + 0.3965 * $tempC * pow($windspeed, 0.16), 1);

        $windchill = ($tempC > 10 || $windspeed < 1.3)
            ? $tempC
            : round(13.12 + 0.6215 * $tempC - 11.37 * pow($windspeed, 0.16) + 0.3965 * $tempC * pow($windspeed, 0.16), 1);

        $e = 6.11 * exp(5417.7530 * ((1 / 273.16) - (1 / ($dewpoint + 273.15))));
        $humidex = round($tempC + 0.5555 * ($e - 10.0), 1);

        if ($tempC < 27 || $humidity < 40) {
            $heatindex = $tempC;
        } else {
            $c1 = -8.78469475556; $c2 = 1.61139411;    $c3 = 2.33854883889;
            $c4 = -0.14611605;  $c5 = -0.012308094; $c6 = -0.0164248277778;
            $c7 = 0.002211732;  $c8 = 0.00072546;   $c9 = -0.000003582;
            $heatindex = round(
                $c1
                + $c2 * $tempC
                + $c3 * $humidity
                + $c4 * $tempC * $humidity
                + $c5 * $tempC * $tempC
                + $c6 * $humidity * $humidity
                + $c7 * $tempC * $tempC * $humidity
                + $c8 * $tempC * $humidity * $humidity
                + $c9 * $tempC * $tempC * $humidity * $humidity,
                1
            );
        }

        $leafwetness = (isset($daten['leafwetness_ch1']) && $daten['leafwetness_ch1'] !== '')
            ? (int)$daten['leafwetness_ch1']
            : 0;

        $soilmoisture1 = (isset($daten['soilmoisture1']) && $daten['soilmoisture1'] !== '') ? (float)$daten['soilmoisture1'] : 0.0;
        $soilmoisture_cb = round(10000 * exp(-0.2 * $soilmoisture1), 1);
        if ($soilmoisture_cb < 0)   $soilmoisture_cb = 0.0;
        if ($soilmoisture_cb > 200) $soilmoisture_cb = 200.0;

        $soiltemp1 = (isset($daten['tf_ch1']) && $daten['tf_ch1'] !== '')
            ? round((((float)$daten['tf_ch1'] - 32) * 5 / 9), 1)
            : 0.0;

        $hour = (int)date('H');
        if ($hour < 5 || $hour > 20) {
            $sun_factor = 0.05;
        } elseif ($hour >= 11 && $hour <= 15) {
            $sun_factor = 1.0;
        } else {
            $sun_factor = 0.5;
        }
        $et_hourly = round(max(0, $sun_factor * ((0.0005 * $solarradiation) + (0.0003 * $vpd * $windspeed))), 3);

        $postData = [
            'stationid'    => $server['station_id'] ?? '',
            'long'         => $server['longitude'] ?? '',
            'lat'          => $server['latitude'] ?? '',
            'alt'          => $server['altitude'] ?? '',
            'datum'        => $datum,
            'utcstamp'     => $utcstamp,
            't2m'          => $tempC,
            'dew2m'        => $dewpoint,
            'appTemp'      => $appTemp,
            'wchill'       => $windchill,
            'heat'         => $heatindex,
            'humidex'      => $humidex,
            'cloudbase'    => $cloudbase,
            'windspeed'    => $windspeed,
            'windgust'     => $windgust,
            'winddir'      => $winddir,
            'press'        => $press,
            'relhum'       => $humidity,
            'rainrate'     => $rainrate_mm,
            'rainh'        => $rainh_mm,
            'raind'        => $raind_mm,
            'radi'         => $solarradiation,
            'uvi'          => $uv,
            'vpd'          => $vpd,
            'leafwetness'  => $leafwetness,
            'et'           => $et_hourly,
            'soiltemp'     => $soiltemp1,
            't005m'        => $soiltemp1,
            'soilmoisture' => $soilmoisture_cb
        ];

        curl_setopt($ch, CURLOPT_URL, $server['url']);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_USERAGENT, 'ZEWN-MeteoService-PHP');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }

    elseif ($type === 'meteo_be' || $type === 'metoffice') {
        $tempF = isset($daten['tempf']) && $daten['tempf'] !== '' ? (float)$daten['tempf'] : 32.0;
        $humidity = isset($daten['humidity']) && $daten['humidity'] !== '' ? (float)$daten['humidity'] : 0.0;

        $tempC = ($tempF - 32) * 5 / 9;
        $rh = max(1, min(100, $humidity));
        $a = 17.625; $b = 243.04;
        $alpha = (($a * $tempC) / ($b + $tempC)) + log($rh / 100);
        $dewPointC = ($b * $alpha) / ($a - $alpha);
        $dewPointF = round(($dewPointC * 9 / 5) + 32, 1);

        $baromRelIn = isset($daten['baromrelin']) && $daten['baromrelin'] !== '' ? (float)$daten['baromrelin'] : 29.92;

        $moParams = [
            'siteid'                => $server['mo_id'] ?? '',
            'siteAuthenticationKey' => $server['mo_pin'] ?? '',
            'dateutc'               => isset($daten['dateutc']) && $daten['dateutc'] !== '' ? $daten['dateutc'] : gmdate("Y-m-d H:i:s"),
            'winddir'               => isset($daten['winddir']) && $daten['winddir'] !== '' ? (int)round((float)$daten['winddir']) : 0,
            'windspeedmph'          => isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '' ? round((float)$daten['windspeedmph'], 2) : 0.0,
            'windgustmph'           => isset($daten['windgustmph']) && $daten['windgustmph'] !== '' ? round((float)$daten['windgustmph'], 2) : 0.0,
            'tempf'                 => round($tempF, 1),
            'dewptf'                => $dewPointF,
            'humidity'              => (int)round($humidity),
            'baromin'               => round($baromRelIn, 2),
            'rainin'                => isset($daten['hourlyrainin']) && $daten['hourlyrainin'] !== '' ? round((float)$daten['hourlyrainin'], 2) : 0.0,
            'dailyrainin'           => isset($daten['dailyrainin']) && $daten['dailyrainin'] !== '' ? round((float)$daten['dailyrainin'], 2) : 0.0,
            'solarradiation'        => isset($daten['solarradiation']) && $daten['solarradiation'] !== '' ? round((float)$daten['solarradiation'], 2) : 0.0,
            'uv'                    => isset($daten['uv']) && $daten['uv'] !== '' ? (int)round((float)$daten['uv']) : 0,
            'softwaretype'          => "GW1100A ZEWN ecowitt.zewn.org"
        ];

        $moUrl = $server['url'] . "?" . http_build_query($moParams, '', '&', PHP_QUERY_RFC3986);
        curl_setopt($ch, CURLOPT_URL, $moUrl);
        curl_setopt($ch, CURLOPT_USERAGENT, 'GW1100A ZEWN ecowitt.zewn.org');
    }

    elseif ($type === 'windy') {
        $dewC = null;
        if (isset($daten['tempf'], $daten['humidity']) && $daten['tempf'] !== '' && $daten['humidity'] !== '' && (float)$daten['humidity'] > 0) {
            $tempC = ((float)$daten['tempf'] - 32) * 5 / 9;
            $rh = (float)$daten['humidity'];
            $a = 17.271; $b = 237.7;
            $alpha = (($a * $tempC) / ($b + $tempC)) + log($rh / 100);
            $dewC = round(($b * $alpha) / ($a - $alpha), 2);
        }

        $windyParams = [
            'station'        => $server['station_id'] ?? '',
            'PASSWORD'       => $server['password'] ?? '',
            'ts'             => isset($daten['dateutc']) && $daten['dateutc'] !== '' ? strtotime($daten['dateutc'] . " UTC") : time(),
            'tempf'          => isset($daten['tempf']) && $daten['tempf'] !== '' ? (float)$daten['tempf'] : null,
            'rh'             => isset($daten['humidity']) && $daten['humidity'] !== '' ? (int)$daten['humidity'] : null,
            'dewpoint'       => $dewC,
            'baromin'        => isset($daten['baromrelin']) && $daten['baromrelin'] !== '' ? (float)$daten['baromrelin'] : null,
            'windspeedmph'   => isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '' ? (float)$daten['windspeedmph'] : null,
            'windgustmph'    => isset($daten['windgustmph']) && $daten['windgustmph'] !== '' ? (float)$daten['windgustmph'] : null,
            'winddir'        => isset($daten['winddir']) && $daten['winddir'] !== '' ? (int)$daten['winddir'] : null,
            'precip'         => isset($daten['hourlyrainin']) && $daten['hourlyrainin'] !== '' ? (float)$daten['hourlyrainin'] : null,
            'mprecip'        => isset($daten['dailyrainin']) && $daten['dailyrainin'] !== '' ? round((float)$daten['dailyrainin'] * 25.4, 1) : null,
            'solarradiation' => isset($daten['solarradiation']) && $daten['solarradiation'] !== '' ? (float)$daten['solarradiation'] : null,
            'uv'             => isset($daten['uv']) && $daten['uv'] !== '' ? (float)$daten['uv'] : null
        ];

        $windyParams = array_filter($windyParams, function($value) { return $value !== null; });
        curl_setopt($ch, CURLOPT_URL, $server['url'] . "?" . http_build_query($windyParams));
    }

    elseif ($type === 'pwsweather') {
        $tempF = isset($daten['tempf']) && $daten['tempf'] !== '' ? (float)$daten['tempf'] : 32.0;
        $humidity = isset($daten['humidity']) && $daten['humidity'] !== '' ? (float)$daten['humidity'] : 0.0;

        $dewPointF = null;
        if ($humidity > 0) {
            $tempC = ($tempF - 32) * 5 / 9;
            $a = 17.271; $b = 237.7;
            $alpha = (($a * $tempC) / ($b + $tempC)) + log($humidity / 100);
            $dewPointC = ($b * $alpha) / ($a - $alpha);
            $dewPointF = round(($dewPointC * 9 / 5) + 32, 1);
        }

        $pwsParams = [
            'ID'             => $server['station_id'] ?? '',
            'PASSWORD'       => $server['password'] ?? '',
            'dateutc'        => isset($daten['dateutc']) && $daten['dateutc'] !== '' ? $daten['dateutc'] : gmdate("Y-m-d H:i:s"),
            'action'         => 'updateraw',
            'softwaretype'   => 'GW1100A ZEWN ecowitt.zewn.org',
            'tempf'          => isset($daten['tempf']) && $daten['tempf'] !== '' ? (float)$daten['tempf'] : null,
            'humidity'       => isset($daten['humidity']) && $daten['humidity'] !== '' ? (int)$daten['humidity'] : null,
            'dewptf'         => $dewPointF,
            'baromin'        => isset($daten['baromrelin']) && $daten['baromrelin'] !== '' ? (float)$daten['baromrelin'] : null,
            'windspeedmph'   => isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '' ? (float)$daten['windspeedmph'] : null,
            'windgustmph'    => isset($daten['windgustmph']) && $daten['windgustmph'] !== '' ? (float)$daten['windgustmph'] : null,
            'winddir'        => isset($daten['winddir']) && $daten['winddir'] !== '' ? (int)$daten['winddir'] : null,
            'rainin'         => isset($daten['hourlyrainin']) && $daten['hourlyrainin'] !== '' ? (float)$daten['hourlyrainin'] : null,
            'dailyrainin'    => isset($daten['dailyrainin']) && $daten['dailyrainin'] !== '' ? (float)$daten['dailyrainin'] : null,
            'solarradiation' => isset($daten['solarradiation']) && $daten['solarradiation'] !== '' ? (float)$daten['solarradiation'] : null,
            'UV'             => isset($daten['uv']) && $daten['uv'] !== '' ? (float)$daten['uv'] : null
        ];

        $pwsParams = array_filter($pwsParams, function($value) { return $value !== null; });
        curl_setopt($ch, CURLOPT_URL, $server['url'] . "?" . http_build_query($pwsParams));
    }

    elseif ($type === 'zewn') {
        $zewnSlug = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($server['zewn_id'] ?? ''))));
        if ($zewnSlug === '') {
            curl_close($ch);
            write_hub_log("FEHLER [$md5hash / $serverName]: Ungueltige oder leere zewn_id.");
            $dispatchSummary[$serverName] = "error_zewn_id";
            continue;
        }

        $baseUrl = rtrim((string)($server['base_url'] ?? 'https://web.zewn.org/data'), '/');
        $zewnUrl = $baseUrl . "/" . $zewnSlug . "/post.php";

        $stationMac = strtoupper(trim((string)($server['station_mac'] ?? '')));
        if ($stationMac === '') {
            $stationMac = $mac;
        }

        $zewnPayload = ['PASSKEY' => strtoupper(md5($stationMac))];
        foreach ($daten as $key => $value) {
            if ($key !== 'PASSKEY') {
                $zewnPayload[$key] = $value;
            }
        }

        curl_setopt($ch, CURLOPT_URL, $zewnUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($zewnPayload));
        curl_setopt($ch, CURLOPT_USERAGENT, 'GW1100A ZEWN ecowitt.zewn.org');
    }

    elseif ($type === 'windguru') {
        $salt = date("YmdHis");
        $wgUid = (string)($server['wg_uid'] ?? '');
        $wgPass = (string)($server['wg_password'] ?? '');
        $hash = md5($salt . $wgUid . $wgPass);

        $wg_data = [
            "uid"  => $wgUid,
            "salt" => $salt,
            "hash" => $hash
        ];

        if (isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '') $wg_data['wind_avg'] = round((float)$daten['windspeedmph'] * 0.868976, 2);
        if (isset($daten['windgustmph']) && $daten['windgustmph'] !== '') $wg_data['wind_max'] = round((float)$daten['windgustmph'] * 0.868976, 2);
        if (isset($daten['winddir']) && $daten['winddir'] !== '') $wg_data['wind_direction'] = $daten['winddir'];
        if (isset($daten['tempf']) && $daten['tempf'] !== '') $wg_data['temperature'] = round(((float)$daten['tempf'] - 32) * (5/9), 2);
        if (isset($daten['humidity']) && $daten['humidity'] !== '') $wg_data['rh'] = $daten['humidity'];
        if (isset($daten['baromrelin']) && $daten['baromrelin'] !== '') $wg_data['mslp'] = round((float)$daten['baromrelin'] * 33.8639, 2);
        if (isset($daten['hourlyrainin']) && $daten['hourlyrainin'] !== '') $wg_data['precip'] = round((float)$daten['hourlyrainin'] * 25.4, 2);

        curl_setopt($ch, CURLOPT_URL, $server['url'] . "?" . http_build_query($wg_data));
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    }

    elseif ($type === 'weathercloud') {
        $wcParams = [
            'wid' => $server['wc_wid'] ?? '',
            'key' => $server['wc_key'] ?? ''
        ];

        $tempC = null;
        if (isset($daten['tempf']) && $daten['tempf'] !== '') {
            $tempC = ((float)$daten['tempf'] - 32) * 5 / 9;
            $wcParams['temp'] = (int)round($tempC * 10);
        }

        $hum = null;
        if (isset($daten['humidity']) && $daten['humidity'] !== '') {
            $hum = (float)$daten['humidity'];
            $wcParams['hum'] = (int)round($hum);
        }

        if ($tempC !== null && $hum !== null && $hum > 0) {
            $rhClamped = max(1.0, min(100.0, $hum));
            $a = 17.625; $b = 243.04;
            $alpha = (($a * $tempC) / ($b + $tempC)) + log($rhClamped / 100.0);
            $dewC = ($b * $alpha) / ($a - $alpha);
            $wcParams['dew'] = (int)round($dewC * 10);
        }

        if (isset($daten['baromrelin']) && $daten['baromrelin'] !== '') {
            $pressHpa = (float)$daten['baromrelin'] * 33.8639;
            $wcParams['bar'] = (int)round($pressHpa * 10);
        }

        if (isset($daten['windspeedmph']) && $daten['windspeedmph'] !== '') {
            $wspdMs = (float)$daten['windspeedmph'] * 0.44704;
            $wcParams['wspd'] = (int)round($wspdMs * 10);
            $wcParams['wspdavg'] = (int)round($wspdMs * 10);
        }

        if (isset($daten['windgustmph']) && $daten['windgustmph'] !== '') {
            $wgustMs = (float)$daten['windgustmph'] * 0.44704;
            $wcParams['wspdhi'] = (int)round($wgustMs * 10);
        }

        if (isset($daten['winddir']) && $daten['winddir'] !== '') {
            $wdir = (int)round((float)$daten['winddir']);
            $wcParams['wdir'] = $wdir;
            $wcParams['wdiravg'] = $wdir;
        }

        if (isset($daten['rainratein']) && $daten['rainratein'] !== '') {
            $rainRateMm = (float)$daten['rainratein'] * 25.4;
            $wcParams['rainrate'] = (int)round($rainRateMm * 10);
        }

        if (isset($daten['dailyrainin']) && $daten['dailyrainin'] !== '') {
            $rainDayMm = (float)$daten['dailyrainin'] * 25.4;
            $wcParams['rain'] = (int)round($rainDayMm * 10);
        }

        if (isset($daten['solarradiation']) && $daten['solarradiation'] !== '') {
            $wcParams['solarrad'] = (int)round((float)$daten['solarradiation'] * 10);
        }

        if (isset($daten['uv']) && $daten['uv'] !== '') {
            $wcParams['uvi'] = (int)round((float)$daten['uv'] * 10);
        }

        curl_setopt($ch, CURLOPT_URL, $server['url'] . "?" . http_build_query($wcParams));
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    }

    elseif ($type === 'custom') {
        $rawUrl = trim((string)($server['url'] ?? ''));
        if ($rawUrl === '') {
            curl_close($ch);
            write_hub_log("FEHLER [$md5hash / $serverName]: Leere Ziel-URL bei custom.");
            $dispatchSummary[$serverName] = "error_custom_url";
            continue;
        }

        $port = isset($server['port']) ? (int)$server['port'] : 80;
        $parts = parse_url($rawUrl);
        if (is_array($parts) && isset($parts['host']) && !isset($parts['port']) && $port > 0) {
            $scheme = $parts['scheme'] ?? 'http';
            $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
            if (!$isDefaultPort) {
                $path = $parts['path'] ?? '';
                $query = isset($parts['query']) ? '?' . $parts['query'] : '';
                $rawUrl = $scheme . '://' . $parts['host'] . ':' . $port . $path . $query;
            }
        }

        $format     = (string)($server['custom_format'] ?? 'wunderground');
        $customId   = trim((string)($server['custom_id'] ?? ''));
        $customPass = (string)($server['custom_pass'] ?? '');
        $includeGeo = !empty($server['include_geo']);

        $geoFields = [];
        if ($includeGeo) {
            if (isset($server['lat']) && $server['lat'] !== null && $server['lat'] !== '') {
                $geoFields['lat'] = (float)$server['lat'];
            }
            if (isset($server['lon']) && $server['lon'] !== null && $server['lon'] !== '') {
                $geoFields['lon']  = (float)$server['lon'];
                $geoFields['long'] = (float)$server['lon'];
            }
            if (isset($server['alt']) && $server['alt'] !== null && $server['alt'] !== '') {
                $geoFields['alt'] = (float)$server['alt'];
            }
        }

        if ($format === 'ecowitt') {
            $ecoPayload = ['PASSKEY' => $md5hash];
            foreach ($daten as $key => $value) {
                if ($key !== 'PASSKEY') {
                    $ecoPayload[$key] = $value;
                }
            }
            if ($customId !== '') {
                $ecoPayload['ID'] = $customId;
            }
            if ($customPass !== '') {
                $ecoPayload['PASSWORD'] = $customPass;
            }
            $ecoPayload = array_merge($ecoPayload, $geoFields);

            curl_setopt($ch, CURLOPT_URL, $rawUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($ecoPayload));
            curl_setopt($ch, CURLOPT_USERAGENT, 'GW1100A ZEWN ecowitt.zewn.org');
        } else {
            $wuCustom = [
                "action"  => "updateraw",
                "dateutc" => isset($daten['dateutc']) && $daten['dateutc'] !== '' ? $daten['dateutc'] : gmdate("Y-m-d H:i:s")
            ];
            if ($customId !== '') {
                $wuCustom['ID'] = $customId;
            }
            if ($customPass !== '') {
                $wuCustom['PASSWORD'] = $customPass;
            }
            foreach ($daten as $key => $value) {
                if ($key !== "PASSKEY") {
                    $wuCustom[$key] = $value;
                }
            }
            if (isset($daten['baromrelin']) && $daten['baromrelin'] !== '') {
                $wuCustom['baromin'] = round((float)$daten['baromrelin'], 2);
            }
            $wuCustom = array_merge($wuCustom, $geoFields);
            $wuCustom = array_filter($wuCustom, function($value) { return $value !== null; });

            $sep = (strpos($rawUrl, '?') !== false) ? '&' : '?';
            curl_setopt($ch, CURLOPT_URL, $rawUrl . $sep . http_build_query($wuCustom));
            curl_setopt($ch, CURLOPT_USERAGENT, 'GW1100A ZEWN ecowitt.zewn.org');
        }
    }

    else {
        $handled = false;
        write_hub_log("WARNUNG [$md5hash / $serverName]: Unbekannter Forward-Typ '$type'.");
    }

    if (!$handled) {
        curl_close($ch);
        $dispatchSummary[$serverName] = "unknown_type";
        continue;
    }

    $result    = curl_exec($ch);
    $error     = curl_error($ch);
    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($minInterval > 0) {
        file_put_contents($cache_file, (string)time(), LOCK_EX);
    }

    if ($error) {
        write_hub_log("FEHLER [$md5hash / $serverName]: $error");
        $dispatchSummary[$serverName] = "curl_error";
    } else {
        $dispatchSummary[$serverName] = "HTTP_" . $http_code;
        if ($http_code >= 400 || $http_code === 0) {
            write_hub_log("HTTP-WARNUNG [$md5hash / $serverName]: HTTP $http_code | Body: " . trim((string)$result));
        }
    }
}

if ($anyActiveTarget) {
    save_station_status($md5hash, [
        "mac"          => $mac,
        "passkey"      => $md5hash,
        "last_seen"    => date("Y-m-d H:i:s"),
        "last_seen_ts" => time(),
        "targets"      => $dispatchSummary
    ]);
    echo "Daten erfolgreich weitergeleitet.";
} else {
    echo "Keine aktiven Weiterleitungsziele konfiguriert.";
}
