<?php
ini_set('memory_limit', '512M');
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../functions/air_quality.php';

// ============================================
// Récupère les valeurs pour chaque station
// ============================================
function getAllStationsPollutantData($stations, $jour, $dateOffset, $pollutant = 'european_aqi') {
    $stationsData = [];
    $allPollutants = ['european_aqi', 'pm10', 'pm2_5', 'nitrogen_dioxide', 'ozone'];

    foreach ($stations as $id => $station) {
        $aqData = fetchAirQualityData($station['lat'], $station['lon']);
        $stationValues = [];

        foreach ($allPollutants as $pol) {
            if ($jour === 'j' && $aqData && isset($aqData['current'])) {
                $value = $aqData['current'][$pol] ?? null;
            } else {
                $dayHourly = getHourlyForDay($aqData, $dateOffset);
                if ($dayHourly) {
                    $values = array_filter($dayHourly[$pol] ?? [], fn($v) => $v !== null);
                    $value = !empty($values) ? max($values) : null;
                } else {
                    $value = null;
                }
            }
            $stationValues[$pol] = $value;
        }

        if ($stationValues[$pollutant] !== null) {
            $stationsData[] = [
                'name' => $station['nom'],
                'lat'  => $station['lat'],
                'lon'  => $station['lon'],
                'data' => $stationValues,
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
    // 🆕 Lecture du cache heatmap (format Matrix)
    // ============================================
    $cache_file = __DIR__ . "/../../cache/heatmap_{$pollutant}_{$jour}.json";
    $cacheExists = file_exists($cache_file);
    $cacheAge = $cacheExists ? (time() - filemtime($cache_file)) : null;

    $heatmapData = null;
    $useStationFallback = false;

    if ($cacheExists) {
        $cached = json_decode(file_get_contents($cache_file), true);
        
        // 🆕 Détecte le format (Matrix ou GeoJSON pour rétrocompatibilité)
        if ($cached && isset($cached['type'])) {
            if ($cached['type'] === 'Matrix') {
                // ✅ Nouveau format matrice
                $heatmapData = $cached;
            } elseif ($cached['type'] === 'FeatureCollection') {
                // 🛡️ Ancien format (rétrocompatibilité)
                $heatmapData = $cached;
            }
        }
    }

    // Si rien trouvé, on prépare un fallback
    if ($heatmapData === null) {
        $heatmapData = [
            'type' => 'Matrix',
            'values' => [],
            'resolution' => ['width' => 0, 'height' => 0]
        ];
        $useStationFallback = true;
    }

    // ============================================
    // Stations (marqueurs sur la carte)
    // ============================================
    $stationsData = getAllStationsPollutantData($stations, $jour, $dateOffset, $pollutant);

    $stationsGeo = [];
    foreach ($stationsData as $s) {
        $d = $s['data'];
        $stationsGeo[] = [
            'type' => 'Feature',
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [$s['lon'], $s['lat']]
            ],
            'properties' => [
                'name'      => $s['name'],
                'value'     => round($d[$pollutant] ?? 0, 1),
                'pollutant' => $pollutant,
                'aqi'  => isset($d['european_aqi'])      ? round($d['european_aqi'], 0)      : null,
                'pm25' => isset($d['pm2_5'])              ? round($d['pm2_5'], 1)              : null,
                'pm10' => isset($d['pm10'])               ? round($d['pm10'], 1)               : null,
                'no2'  => isset($d['nitrogen_dioxide'])   ? round($d['nitrogen_dioxide'], 1)   : null,
                'o3'   => isset($d['ozone'])              ? round($d['ozone'], 1)              : null,
            ]
        ];
    }

    // ============================================
    // Calcul du nombre de points heatmap (selon format)
    // ============================================
    $nbHeatmapPoints = 0;
    if (isset($heatmapData['stats']['nb_valid_cells'])) {
        // Format Matrix
        $nbHeatmapPoints = $heatmapData['stats']['nb_valid_cells'];
    } elseif (isset($heatmapData['features'])) {
        // Ancien format
        $nbHeatmapPoints = count($heatmapData['features']);
    }

    // ============================================
    // Réponse JSON
    // ============================================
    echo json_encode([
        'heatmap'           => $heatmapData,
        'stations'          => $stationsGeo,
        'pollutant'         => $pollutant,
        'jour'              => $jour,
        'dateLabel'         => $dateLabel ?? '',
        'cache_used'        => $cacheExists && !$useStationFallback,
        'station_fallback'  => $useStationFallback,
        'cache_age_seconds' => $cacheAge,
        'nb_heatmap_points' => $nbHeatmapPoints,
        'heatmap_format'    => $heatmapData['type'] ?? 'unknown'
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => true,
        'message' => $e->getMessage()
    ]);
}