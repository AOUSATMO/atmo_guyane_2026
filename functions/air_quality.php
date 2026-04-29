<?php
require_once __DIR__ . '/../config.php';

// ============================================================================
// 🆕 CONFIGURATION DU CACHE DASHBOARD
// ============================================================================
define('DASHBOARD_DATA_FILE', __DIR__ . '/../cache/dashboard_data.json');
define('DASHBOARD_MAX_AGE_SECONDS', 7200); // 2h max (cron tourne chaque heure)

// ============================================================================
// 🆕 NOUVELLE FONCTION : Charge le JSON dashboard (1 seule fois par requête)
// ============================================================================
function loadDashboardData() {
    static $cache = null;
    static $alreadyTried = false;
    
    // Cache statique : on ne lit le fichier qu'une fois par requête PHP
    if ($alreadyTried) return $cache;
    $alreadyTried = true;
    
    // Le fichier existe-t-il ?
    if (!file_exists(DASHBOARD_DATA_FILE)) {
        return null;
    }
    
    // Est-il trop vieux ?
    $age = time() - filemtime(DASHBOARD_DATA_FILE);
    if ($age > DASHBOARD_MAX_AGE_SECONDS) {
        return null;
    }
    
    // Lecture du fichier
    $content = @file_get_contents(DASHBOARD_DATA_FILE);
    if ($content === false) return null;
    
    $data = json_decode($content, true);
    if (!$data || !isset($data['cells']) || !is_array($data['cells'])) {
        return null;
    }
    
    $cache = $data;
    return $cache;
}

// ============================================================================
// 🆕 NOUVELLE FONCTION : Trouve la cellule CAMS la plus proche d'un point
// ============================================================================
function findClosestCell($lat, $lon, $cells, $maxDistanceDeg = 1.0) {
    $minDist = PHP_FLOAT_MAX;
    $closest = null;
    
    foreach ($cells as $cell) {
        $cellLat = $cell['latitude'] ?? null;
        $cellLon = $cell['longitude'] ?? null;
        
        if ($cellLat === null || $cellLon === null) continue;
        
        // Distance euclidienne (suffisante pour de petites zones)
        $dist = sqrt(pow($lat - $cellLat, 2) + pow($lon - $cellLon, 2));
        
        if ($dist < $minDist) {
            $minDist = $dist;
            $closest = $cell;
        }
    }
    
    // Si la cellule la plus proche est trop loin, on retourne null
    if ($minDist > $maxDistanceDeg) {
        return null;
    }
    
    return $closest;
}

// ============================================================================
// ✏️ MODIFIÉ : Récupère les données AQ pour un point
// (utilise le JSON dashboard en priorité, fallback API si nécessaire)
// ============================================================================
function fetchAirQualityData($lat, $lon) {
    // 🆕 ÉTAPE 1 : Essayer le cache dashboard (rapide, 0 appel API)
    $dashboard = loadDashboardData();
    
    if ($dashboard !== null) {
        $cell = findClosestCell($lat, $lon, $dashboard['cells']);
        
        if ($cell !== null) {
            // ✅ Données trouvées dans le cache, on retourne
            // Note : on garde le format compatible avec le reste du code
            return [
                'latitude' => $cell['latitude'] ?? $lat,
                'longitude' => $cell['longitude'] ?? $lon,
                'current' => $cell['current'] ?? [],
                'hourly' => $cell['hourly'] ?? [],
                '_source' => 'dashboard_cache' // pour debug si besoin
            ];
        }
    }
    
    // 🛡️ ÉTAPE 2 : FALLBACK — JSON manquant/trop vieux/cellule trop loin
    // → on retombe sur l'ancien comportement (appel API direct)
    return fetchAirQualityDataFromAPI($lat, $lon);
}

// ============================================================================
// 🆕 ANCIENNE LOGIQUE : Appel API direct (gardée comme fallback de sécurité)
// ============================================================================
function fetchAirQualityDataFromAPI($lat, $lon) {
    // Cache fichier par station (30 min) - sécurité supplémentaire
    $cacheKey = round($lat, 2) . '_' . round($lon, 2);
    $cacheKey = str_replace(['.', '-'], ['d', 'm'], $cacheKey);
    $cache_file = __DIR__ . "/../cache/aq_station_{$cacheKey}.json";

    @mkdir(dirname($cache_file), 0777, true);

    if (file_exists($cache_file) && (time() - filemtime($cache_file)) < 1800) {
        $cached = json_decode(file_get_contents($cache_file), true);
        if ($cached) {
            $cached['_source'] = 'api_station_cache';
            return $cached;
        }
    }

    $url = "https://air-quality-api.open-meteo.com/v1/air-quality"
         . "?latitude=" . $lat
         . "&longitude=" . $lon
         . "&current=european_aqi,pm10,pm2_5,nitrogen_dioxide,ozone,sulphur_dioxide,carbon_monoxide,dust"
         . "&hourly=european_aqi,pm10,pm2_5,nitrogen_dioxide,ozone,sulphur_dioxide,dust"
         . "&timezone=America/Cayenne"
         . "&domains=cams_global"
         . "&forecast_days=4&past_days=2";

    try {
        $ctx = stream_context_create(['http' => ['timeout' => 15]]);
        $json = @file_get_contents($url, false, $ctx);
        if ($json === false) return null;

        $data = json_decode($json, true);
        if (!$data || isset($data['error'])) return null;

        $data['latitude'] = $lat;
        $data['longitude'] = $lon;
        $data['_source'] = 'api_direct';

        file_put_contents($cache_file, json_encode($data));
        return $data;
    } catch (Exception $e) {
        return null;
    }
}

// ============================================================================
// Compatibilité : alias fetchAirQualityGrid (gardé)
// ============================================================================
function fetchAirQualityGrid() {
    return null;
}

// ============================================================================
// FONCTIONS EXISTANTES INCHANGÉES (déjà compatibles avec le nouveau format)
// ============================================================================

function getAqiClass($aqi) {
    if ($aqi <= 20) return [
        'class' => 'aq-bon',
        'text' => 'Bon',
        'desc' => 'La qualité de l\'air est satisfaisante. La pollution ne pose pas de risque pour la santé.'
    ];
    if ($aqi <= 40) return [
        'class' => 'aq-moyen',
        'text' => 'Moyen',
        'desc' => 'La qualité de l\'air est acceptable. Quelques effets sur la santé pour les personnes très sensibles.'
    ];
    if ($aqi <= 60) return [
        'class' => 'aq-degrade',
        'text' => 'Dégradé',
        'desc' => 'Les personnes sensibles peuvent ressentir des effets sur la santé. Le grand public n\'est généralement pas affecté.'
    ];
    if ($aqi <= 80) return [
        'class' => 'aq-mauvais',
        'text' => 'Mauvais',
        'desc' => 'Tout le monde peut ressentir des effets sur la santé. Les groupes sensibles peuvent ressentir des effets plus graves.'
    ];
    if ($aqi <= 100) return [
        'class' => 'aq-tres-mauvais',
        'text' => 'Très mauvais',
        'desc' => 'Alerte sanitaire : tout le monde peut ressentir des effets graves sur la santé.'
    ];
    return [
        'class' => 'aq-extreme',
        'text' => 'Extrêmement mauvais',
        'desc' => 'Alerte sanitaire d\'urgence. L\'ensemble de la population est affectée.'
    ];
}

function getAqiBadgeClass($aqi) {
    if ($aqi <= 20) return 'aq-badge-bon';
    if ($aqi <= 40) return 'aq-badge-moyen';
    if ($aqi <= 60) return 'aq-badge-degrade';
    if ($aqi <= 80) return 'aq-badge-mauvais';
    if ($aqi <= 100) return 'aq-badge-tres-mauvais';
    return 'aq-badge-extreme';
}
function getPollutantLabels() {
    return [
        'pm10' => ['name' => 'PM10', 'unit' => 'μg/m³', 'icon' => 'fa-smog'],
        'pm2_5' => ['name' => 'PM2.5', 'unit' => 'μg/m³', 'icon' => 'fa-smog'],
        'nitrogen_dioxide' => ['name' => 'NO₂', 'unit' => 'μg/m³', 'icon' => 'fa-cloud'],
        'ozone' => ['name' => 'O₃', 'unit' => 'μg/m³', 'icon' => 'fa-sun'],
        'sulphur_dioxide' => ['name' => 'SO₂', 'unit' => 'μg/m³', 'icon' => 'fa-industry'],
        'carbon_monoxide' => ['name' => 'CO', 'unit' => 'μg/m³', 'icon' => 'fa-car'],
        'dust' => ['name' => 'Poussière', 'unit' => 'μg/m³', 'icon' => 'fa-wind'],
    ];
}

function prepareHourlyChartData($aqData, $dateOffset = 0) {
    if (!$aqData || !isset($aqData['hourly'])) return null;
    
    $hourly = $aqData['hourly'];
    $times = $hourly['time'] ?? [];
    $aqi = $hourly['european_aqi'] ?? [];
    $pm10 = $hourly['pm10'] ?? [];
    $pm25 = $hourly['pm2_5'] ?? [];
    $no2 = $hourly['nitrogen_dioxide'] ?? [];
    $o3 = $hourly['ozone'] ?? [];
    
    $targetDate = date('Y-m-d', strtotime("$dateOffset days"));
    $labels = [];
    $datasets = ['aqi' => [], 'pm10' => [], 'pm25' => [], 'no2' => [], 'o3' => []];
    $count = count($times);
    $found = 0;
    
    for ($i = 0; $i < $count; $i++) {
        $dt = new DateTime($times[$i]);
        if ($dt->format('Y-m-d') !== $targetDate) continue;
        
        $labels[] = $dt->format('H\h');
        $datasets['aqi'][] = $aqi[$i] ?? null;
        $datasets['pm10'][] = $pm10[$i] ?? null;
        $datasets['pm25'][] = $pm25[$i] ?? null;
        $datasets['no2'][] = $no2[$i] ?? null;
        $datasets['o3'][] = $o3[$i] ?? null;
        $found++;
    }
    
    if ($found === 0) return null;
    return ['labels' => $labels, 'datasets' => $datasets, 'date' => $targetDate];
}

function getHourlyForDay($aqData, $dateOffset) {
    if (!$aqData || !isset($aqData['hourly'])) return null;
    
    $targetDate = date('Y-m-d', strtotime("$dateOffset days"));
    $hourly = $aqData['hourly'];
    $times = $hourly['time'] ?? [];
    
    $dayData = [
        'european_aqi' => [], 'pm10' => [], 'pm2_5' => [],
        'nitrogen_dioxide' => [], 'ozone' => [], 'sulphur_dioxide' => [], 'dust' => [],
    ];
    
    $found = false;
    foreach ($times as $i => $time) {
        if (strpos($time, $targetDate) === 0) {
            $found = true;
            foreach (array_keys($dayData) as $key) {
                if (isset($hourly[$key][$i])) {
                    $dayData[$key][] = $hourly[$key][$i];
                }
            }
        }
    }
    
    return $found ? $dayData : null;
}

function getDailyMax($dayHourlyData) {
    if (!$dayHourlyData) return null;
    
    $max = function($arr) {
        $values = array_filter($arr, fn($v) => $v !== null);
        return empty($values) ? null : max($values);
    };
    
    $result = [];
    foreach ($dayHourlyData as $key => $values) {
        $result[$key] = $max($values);
    }
    return $result;
}

function getAqDisplayData($aqData, $jour, $dateOffset) {
    $isCurrent = ($jour === 'j');
    $isPast = ($jour === 'j_1');
    
    if ($isCurrent && $aqData && isset($aqData['current'])) {
        return [
            'data' => $aqData['current'],
            'label' => 'Actuel',
            'badge' => '<span class="aq-badge-live"><i class="fas fa-broadcast-tower"></i> Live</span>',
            'type' => 'live'
        ];
    }
    
    $dayHourly = getHourlyForDay($aqData, $dateOffset);
    if (!$dayHourly || empty($dayHourly['european_aqi'])) return null;
    
    if ($isPast) {
        return [
            'data' => getDailyMax($dayHourly),
            'label' => 'Maximum journalier',
            'badge' => '<span class="aq-badge-archive"><i class="fas fa-history"></i> Archive</span>',
            'type' => 'archive'
        ];
    } else {
        return [
            'data' => getDailyMax($dayHourly),
            'label' => 'Maximum prévu',
            'badge' => '<span class="aq-badge-forecast"><i class="fas fa-magic"></i> Prévision</span>',
            'type' => 'forecast'
        ];
    }
}