<?php
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../functions/air_quality.php';

// ============================================
// 🆕 Fonction qui récupère les valeurs pour chaque station
// (était dans map_interpolation.php, on la remet ici)
// ============================================
function getAllStationsPollutantData($stations, $jour, $dateOffset, $pollutant = 'european_aqi') {
    $stationsData = [];
    
    foreach ($stations as $id => $station) {
        $aqData = fetchAirQualityData($station['lat'], $station['lon']);
        
        if ($jour === 'j' && $aqData && isset($aqData['current'])) {
            $value = $aqData['current'][$pollutant] ?? null;
        } else {
            $dayHourly = getHourlyForDay($aqData, $dateOffset);
            if ($dayHourly) {
                $values = array_filter($dayHourly[$pollutant] ?? [], fn($v) => $v !== null);
                $value = !empty($values) ? max($values) : null;
            } else {
                $value = null;
            }
        }
        
        if ($value !== null) {
            $stationsData[] = [
                'name' => $station['nom'],
                'lat' => $station['lat'],
                'lon' => $station['lon'],
                'data' => [$pollutant => $value]
            ];
        }
    }
    return $stationsData;
}

// ============================================
// MAIN
// ============================================
try {
    $pollutant = $_GET['pollutant'] ?? 'european_aqi';
    $jour = $_GET['jour'] ?? 'j';
    
    $joursValides = ['j_1', 'j', 'j1', 'j2', 'j3'];
    if (!in_array($jour, $joursValides)) $jour = 'j';
    
    $dateOffset = ['j_1' => -1, 'j' => 0, 'j1' => 1, 'j2' => 2, 'j3' => 3][$jour];
    
    // ============================================
    // Lecture du cache heatmap (généré par Python)
    // ============================================
    $cache_file = __DIR__ . "/../../cache/heatmap_{$pollutant}_{$jour}.json";
    $cacheExists = file_exists($cache_file);
    $cacheAge = $cacheExists ? (time() - filemtime($cache_file)) : null;
    
    $heatmapData = ['type' => 'FeatureCollection', 'features' => []];
    
    if ($cacheExists) {
        $cached = json_decode(file_get_contents($cache_file), true);
        if ($cached && isset($cached['features'])) {
            $heatmapData = [
                'type' => 'FeatureCollection',
                'features' => $cached['features']
            ];
        }
    }
    
    // ============================================
    // Stations (marqueurs sur la carte)
    // ============================================
    $stationsData = getAllStationsPollutantData($stations, $jour, $dateOffset, $pollutant);
    
    $stationsGeo = [];
    foreach ($stationsData as $s) {
        $stationsGeo[] = [
            'type' => 'Feature',
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [$s['lon'], $s['lat']]
            ],
            'properties' => [
                'name' => $s['name'],
                'value' => round($s['data'][$pollutant], 1),
                'pollutant' => $pollutant
            ]
        ];
    }
    
    // ============================================
    // Réponse JSON
    // ============================================
    echo json_encode([
        'heatmap' => $heatmapData,
        'stations' => $stationsGeo,
        'pollutant' => $pollutant,
        'jour' => $jour,
        'dateLabel' => $dateLabel ?? '',
        'cache_used' => $cacheExists,
        'cache_age_seconds' => $cacheAge,
        'nb_heatmap_points' => count($heatmapData['features'])
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => true,
        'message' => $e->getMessage()
    ]);
}