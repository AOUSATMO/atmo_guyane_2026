<?php
require_once __DIR__ . '/../config.php';

/**
 * Analyse croisée météo ↔ pollution
 */
function analyzeWeatherImpact($weatherData, $forecastData, $dayForecast, $jour) {
    $impacts = [];
    
    $windSpeed = null;
    $precipitation = null;
    $temp = null;
    $humidity = null;
    
    if ($jour === 'j' && $weatherData && isset($weatherData['current'])) {
        $windSpeed = $weatherData['current']['wind_speed_10m'] ?? null;
        $temp = $weatherData['current']['temperature_2m'] ?? null;
        $humidity = $weatherData['current']['relative_humidity_2m'] ?? null;
    }
    
    if ($dayForecast) {
        $precipitation = $dayForecast['precipitation'] ?? null;
    }
    
    // Vent
    if ($windSpeed !== null) {
        if ($windSpeed < 5) {
            $impacts[] = [
                'icon' => 'fa-wind', 'color' => '#e74c3c',
                'title' => 'Vent faible',
                'desc' => 'Accumulation possible des polluants — surveillance recommandée.',
                'type' => 'warning'
            ];
        } elseif ($windSpeed > 20) {
            $impacts[] = [
                'icon' => 'fa-wind', 'color' => '#27ae60',
                'title' => 'Vent fort (' . round($windSpeed) . ' km/h)',
                'desc' => 'Bonne dispersion des polluants — amélioration attendue.',
                'type' => 'positive'
            ];
        } else {
            $impacts[] = [
                'icon' => 'fa-wind', 'color' => '#f39c12',
                'title' => 'Vent modéré',
                'desc' => 'Dispersion normale des polluants.',
                'type' => 'neutral'
            ];
        }
    }
    
    // Précipitations
    if ($precipitation !== null) {
        if ($precipitation > 5) {
            $impacts[] = [
                'icon' => 'fa-cloud-rain', 'color' => '#27ae60',
                'title' => 'Pluie significative',
                'desc' => 'Lessivage atmosphérique — nettoyage de l\'air attendu.',
                'type' => 'positive'
            ];
        } elseif ($precipitation > 0) {
            $impacts[] = [
                'icon' => 'fa-cloud-rain', 'color' => '#3498db',
                'title' => 'Pluie légère',
                'desc' => 'Léger lessivage des particules en suspension.',
                'type' => 'neutral'
            ];
        }
    }
    
    // Température + humidité (ozone)
    if ($temp !== null && $humidity !== null) {
        if ($temp > 30 && $humidity < 60) {
            $impacts[] = [
                'icon' => 'fa-sun', 'color' => '#e67e22',
                'title' => 'Conditions photochimiques',
                'desc' => 'Fort ensoleillement + chaleur = risque de pic d\'ozone (O₃).',
                'type' => 'warning'
            ];
        }
    }
    
    // Saisonnalité Guyane
    $month = (int)date('n');
    if ($month >= 9 && $month <= 11) {
        $impacts[] = [
            'icon' => 'fa-fire', 'color' => '#c0392b',
            'title' => 'Saison des feux',
            'desc' => 'Période à risque élevé — PM2.5 et CO peuvent augmenter (feux de brousse amazoniens).',
            'type' => 'alert'
        ];
    }
    
    if (empty($impacts)) {
        $impacts[] = [
            'icon' => 'fa-info-circle', 'color' => '#3498db',
            'title' => 'Conditions stables',
            'desc' => 'Aucun facteur météo majeur n\'influence significativement la qualité de l\'air.',
            'type' => 'neutral'
        ];
    }
    
    return $impacts;
}