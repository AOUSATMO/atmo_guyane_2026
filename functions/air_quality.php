<?php
require_once __DIR__ . '/../config.php';

// ============================================
// 🆕 Récupère TOUTE la grille CAMS d'un coup
// ============================================
function fetchAirQualityGrid() {
    static $cache = null;
    
    // Cache mémoire dans la même requête
    if ($cache !== null) return $cache;
    
    // Cache fichier 30 minutes
    $cache_file = __DIR__ . '/../cache/air_quality_grid.json';
    @mkdir(dirname($cache_file), 0777, true);
    
    if (file_exists($cache_file) && (time() - filemtime($cache_file)) < 1800) {
        $cache = json_decode(file_get_contents($cache_file), true);
        return $cache;
    }
    
    // Bounding box Guyane : sud, ouest, nord, est
    $bbox = "1.9,-54.7,6.1,-51.4";
    
    $url = "https://air-quality-api.open-meteo.com/v1/air-quality"
         . "?latitude=4&longitude=-53"
         . "&current=european_aqi,pm10,pm2_5,nitrogen_dioxide,ozone,sulphur_dioxide,carbon_monoxide,dust"
         . "&hourly=european_aqi,pm10,pm2_5,nitrogen_dioxide,ozone"
         . "&timezone=America/Cayenne"
         . "&domains=cams_global"
         . "&forecast_days=4&past_days=2"
         . "&bounding_box=" . $bbox;
    
    try {
        $json = @file_get_contents($url);
        if ($json === false) return null;
        
        $data = json_decode($json, true);
        
        // Sauvegarder dans le cache
        file_put_contents($cache_file, json_encode($data));
        
        $cache = $data;
        return $cache;
    } catch (Exception $e) {
        return null;
    }
}

// ============================================
// Récupère les données pour un point précis
// (cherche la cellule la plus proche)
// ============================================
function fetchAirQualityData($lat, $lon) {
    $grid = fetchAirQualityGrid();
    if (!$grid || !is_array($grid)) return null;
    
    // Chercher la cellule la plus proche
    $minDist = PHP_FLOAT_MAX;
    $closest = null;
    
    foreach ($grid as $cell) {
        $cellLat = $cell['latitude'] ?? null;
        $cellLon = $cell['longitude'] ?? null;
        if ($cellLat === null || $cellLon === null) continue;
        
        // Filtrer les cellules sans données
        if (!isset($cell['current'])) continue;
        
        $dist = sqrt(pow($lat - $cellLat, 2) + pow($lon - $cellLon, 2));
        if ($dist < $minDist) {
            $minDist = $dist;
            $closest = $cell;
        }
    }
    
    return $closest;
}

// ============================================
// Le reste de tes fonctions reste IDENTIQUE
// (getAqiClass, getPollutantLabels, etc.)
// ============================================

function getAqiClass($aqi) {
    if ($aqi <= 20) return ['class' => 'aq-good', 'text' => 'Bon', 'desc' => 'La qualité de l\'air est satisfaisante. La pollution pose peu ou pas de risque.'];
    if ($aqi <= 40) return ['class' => 'aq-fair', 'text' => 'Moyen', 'desc' => 'La qualité de l\'air est acceptable. Cependant, certains polluants peuvent poser un problème de santé modéré pour un très petit nombre de personnes.'];
    if ($aqi <= 60) return ['class' => 'aq-moderate', 'text' => 'Modéré', 'desc' => 'Les personnes sensibles peuvent ressentir des effets sur la santé. Le grand public n\'est pas susceptible d\'être affecté.'];
    if ($aqi <= 80) return ['class' => 'aq-poor', 'text' => 'Mauvais', 'desc' => 'Tout le monde peut commencer à ressentir des effets sur la santé. Les groupes sensibles peuvent ressentir des effets plus graves.'];
    if ($aqi <= 100) return ['class' => 'aq-verypoor', 'text' => 'Très mauvais', 'desc' => 'Alerte sanitaire : tout le monde peut ressentir des effets plus graves sur la santé.'];
    return ['class' => 'aq-extreme', 'text' => 'Extrême', 'desc' => 'Alerte sanitaire d\'urgence. L\'ensemble de la population est susceptible d\'être affectée.'];
}

function getAqiBadgeClass($aqi) {
    if ($aqi <= 20) return 'aq-badge-good';
    if ($aqi <= 40) return 'aq-badge-fair';
    if ($aqi <= 60) return 'aq-badge-moderate';
    if ($aqi <= 80) return 'aq-badge-poor';
    if ($aqi <= 100) return 'aq-badge-verypoor';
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