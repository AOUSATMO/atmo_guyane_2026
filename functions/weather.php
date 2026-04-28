<?php
require_once __DIR__ . '/../config.php';

/**
 * Récupère les données météo depuis Open-Meteo
 */
function fetchWeatherData($lat, $lon) {
    $currentUrl = "https://api.open-meteo.com/v1/forecast?latitude=$lat&longitude=$lon&current=temperature_2m,relative_humidity_2m,apparent_temperature,weather_code,wind_speed_10m,pressure_msl&timezone=America/Cayenne";
    
    $forecastUrl = "https://api.open-meteo.com/v1/forecast?latitude=$lat&longitude=$lon&hourly=temperature_2m,relative_humidity_2m,weather_code,wind_speed_10m,precipitation_probability&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum&timezone=America/Cayenne&forecast_days=4&past_days=1";
    
    $weatherData = null;
    $forecastData = null;
    
    try {
        $currentJson = @file_get_contents($currentUrl);
        $forecastJson = @file_get_contents($forecastUrl);
        
        if ($currentJson !== false) $weatherData = json_decode($currentJson, true);
        if ($forecastJson !== false) $forecastData = json_decode($forecastJson, true);
    } catch (Exception $e) {}
    
    return ['current' => $weatherData, 'forecast' => $forecastData];
}

/**
 * Extrait le forecast du jour cible
 */
function getDayForecast($forecastData, $dateOffset) {
    if (!$forecastData || !isset($forecastData['daily'])) return null;
    
    $dayIndex = $dateOffset + 1;
    if (!isset($forecastData['daily']['time'][$dayIndex])) return null;
    
    return [
        'date' => $forecastData['daily']['time'][$dayIndex],
        'temp_max' => $forecastData['daily']['temperature_2m_max'][$dayIndex] ?? null,
        'temp_min' => $forecastData['daily']['temperature_2m_min'][$dayIndex] ?? null,
        'precipitation' => $forecastData['daily']['precipitation_sum'][$dayIndex] ?? null,
        'weather_code' => $forecastData['daily']['weather_code'][$dayIndex] ?? 0,
    ];
}

/**
 * Retourne les icônes météo
 */
function getWeatherIcons() {
    return [
        0 => ['icon' => 'fa-sun', 'desc' => 'Ciel dégagé', 'color' => '#f39c12'],
        1 => ['icon' => 'fa-cloud-sun', 'desc' => 'Principalement dégagé', 'color' => '#f1c40f'],
        2 => ['icon' => 'fa-cloud-sun', 'desc' => 'Partiellement nuageux', 'color' => '#95a5a6'],
        3 => ['icon' => 'fa-cloud', 'desc' => 'Couvert', 'color' => '#7f8c8d'],
        45 => ['icon' => 'fa-smog', 'desc' => 'Brouillard', 'color' => '#bdc3c7'],
        48 => ['icon' => 'fa-smog', 'desc' => 'Brouillard givrant', 'color' => '#bdc3c7'],
        51 => ['icon' => 'fa-cloud-rain', 'desc' => 'Bruine légère', 'color' => '#3498db'],
        53 => ['icon' => 'fa-cloud-rain', 'desc' => 'Bruine modérée', 'color' => '#2980b9'],
        55 => ['icon' => 'fa-cloud-showers-heavy', 'desc' => 'Bruine dense', 'color' => '#1a5276'],
        61 => ['icon' => 'fa-cloud-rain', 'desc' => 'Pluie légère', 'color' => '#3498db'],
        63 => ['icon' => 'fa-cloud-rain', 'desc' => 'Pluie modérée', 'color' => '#2980b9'],
        65 => ['icon' => 'fa-cloud-showers-heavy', 'desc' => 'Pluie forte', 'color' => '#1a5276'],
        71 => ['icon' => 'fa-snowflake', 'desc' => 'Neige légère', 'color' => '#ecf0f1'],
        73 => ['icon' => 'fa-snowflake', 'desc' => 'Neige modérée', 'color' => '#bdc3c7'],
        75 => ['icon' => 'fa-snowflake', 'desc' => 'Neige forte', 'color' => '#95a5a6'],
        80 => ['icon' => 'fa-cloud-rain', 'desc' => 'Averses légères', 'color' => '#3498db'],
        81 => ['icon' => 'fa-cloud-showers-heavy', 'desc' => 'Averses modérées', 'color' => '#2980b9'],
        82 => ['icon' => 'fa-cloud-showers-heavy', 'desc' => 'Averses violentes', 'color' => '#1a5276'],
        95 => ['icon' => 'fa-bolt', 'desc' => 'Orage', 'color' => '#8e44ad'],
        96 => ['icon' => 'fa-bolt', 'desc' => 'Orage avec grêle', 'color' => '#6c3483'],
        99 => ['icon' => 'fa-bolt', 'desc' => 'Orage avec forte grêle', 'color' => '#5b2c6f'],
    ];
}