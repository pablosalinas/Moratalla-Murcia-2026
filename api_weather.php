<?php
/**
 * api_weather.php
 * Proxy con caché (15 min) para datos meteorológicos, lluvia, previsión,
 * calidad del aire y polen de Moratalla (Murcia) usando Open-Meteo (gratuito, sin API key).
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=600');

$lat = 38.1872;
$lon = -1.8906;
$cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'moratalla_meteo_v1.json';
$cacheTtl = 900; // 15 minutos

if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTtl) {
    $cachedData = @file_get_contents($cacheFile);
    if ($cachedData !== false) {
        $decoded = json_decode($cachedData, true);
        if (is_array($decoded) && !empty($decoded['ok'])) {
            $decoded['cached'] = true;
            echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

function fetchOpenMeteoJson($url) {
    if (!function_exists('curl_init')) {
        $ctx = stream_context_create([
            'http' => ['timeout' => 5, 'ignore_errors' => true],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        return $raw ? json_decode($raw, true) : null;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'MoratallaMurciaPortal/1.0'
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }
    return json_decode($raw, true);
}

$weatherUrl = "https://api.open-meteo.com/v1/forecast?latitude={$lat}&longitude={$lon}"
    . "&current=temperature_2m,relative_humidity_2m,apparent_temperature,is_day,precipitation,rain,weather_code,cloud_cover,pressure_msl,wind_speed_10m,wind_direction_10m"
    . "&hourly=temperature_2m,precipitation_probability,precipitation,weather_code,is_day"
    . "&daily=weather_code,temperature_2m_max,temperature_2m_min,sunrise,sunset,uv_index_max,precipitation_sum,precipitation_probability_max,wind_speed_10m_max"
    . "&timezone=Europe%2FMadrid&forecast_days=7";

$airUrl = "https://air-quality-api.open-meteo.com/v1/air-quality?latitude={$lat}&longitude={$lon}"
    . "&current=european_aqi,pm10,pm2_5,carbon_monoxide,nitrogen_dioxide,sulphur_dioxide,ozone,dust,alder_pollen,birch_pollen,grass_pollen,mugwort_pollen,olive_pollen,ragweed_pollen"
    . "&timezone=Europe%2FMadrid";

$weatherData = fetchOpenMeteoJson($weatherUrl);
$airData = fetchOpenMeteoJson($airUrl);

if (!$weatherData || !isset($weatherData['current'])) {
    // Si falla pero existe caché antigua, devolverla como respaldo
    if (file_exists($cacheFile)) {
        $stale = @file_get_contents($cacheFile);
        if ($stale) {
            $decoded = json_decode($stale, true);
            if (is_array($decoded) && !empty($decoded['ok'])) {
                $decoded['cached'] = true;
                $decoded['stale'] = true;
                echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
    }

    echo json_encode([
        'ok' => false,
        'error' => 'No se pudo obtener la información meteorológica desde el servidor.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = [
    'ok' => true,
    'cached' => false,
    'updated_at' => date('c'),
    'location' => [
        'name' => 'Moratalla, Murcia',
        'lat' => $lat,
        'lon' => $lon
    ],
    'weather' => $weatherData,
    'air_quality' => $airData ?: null
];

@file_put_contents($cacheFile, json_encode($payload, JSON_UNESCAPED_UNICODE));
echo json_encode($payload, JSON_UNESCAPED_UNICODE);
