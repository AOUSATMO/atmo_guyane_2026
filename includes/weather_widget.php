<?php
$weatherIcons = getWeatherIcons();

$wCode = 0;
$wIcon = 'fa-cloud';
$wDesc = 'Données indisponibles';
$wColor = '#95a5a6';

if ($jour === 'j' && $weatherData && isset($weatherData['current'])) {
    $w = $weatherData['current'];
    $wCode = $w['weather_code'] ?? 0;
    $wInfo = $weatherIcons[$wCode] ?? $weatherIcons[0];
    $wIcon = $wInfo['icon'];
    $wDesc = $wInfo['desc'];
    $wColor = $wInfo['color'];
    $temp = round($w['temperature_2m']);
    $feelsLike = round($w['apparent_temperature']);
    $humidity = $w['relative_humidity_2m'];
    $wind = $w['wind_speed_10m'];
    $pressure = $w['pressure_msl'] ?? null;
} elseif ($dayForecast) {
    $wCode = $dayForecast['weather_code'];
    $wInfo = $weatherIcons[$wCode] ?? $weatherIcons[0];
    $wIcon = $wInfo['icon'];
    $wDesc = $wInfo['desc'];
    $wColor = $wInfo['color'];
    $temp = round($dayForecast['temp_max']);
    $feelsLike = round($dayForecast['temp_min']);
    $humidity = null;
    $wind = null;
    $pressure = null;
}
?>

<!-- WEATHER SECTION -->
<div class="weather-section fade-in" style="animation-delay: 0.1s;">
    
    <div class="weather-controls">
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label><i class="fas fa-map-marker-alt"></i> Station</label>
            <form method="GET" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;" id="weather-form">
                <select name="station" class="station-select" onchange="this.form.submit()">
                    <?php foreach ($stations as $id => $s): ?>
                        <option value="<?php echo $id; ?>" <?php echo $stationId === $id ? 'selected' : ''; ?>>
                            <?php echo $s['nom']; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <div class="day-tabs">
                    <a href="?station=<?php echo $stationId; ?>&jour=j_1" 
                       class="day-tab <?php echo $jour === 'j_1' ? 'active' : ''; ?>">
                        <i class="fas fa-history"></i>
                        <span>
                            <div class="day-label">Hier</div>
                            <div><?php echo date('d/m', strtotime('-1 day')); ?></div>
                        </span>
                    </a>
                    <a href="?station=<?php echo $stationId; ?>&jour=j" 
                       class="day-tab <?php echo $jour === 'j' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-day"></i>
                        <span>
                            <div class="day-label">Aujourd'hui</div>
                            <div><?php echo date('d/m'); ?></div>
                        </span>
                    </a>
                    <a href="?station=<?php echo $stationId; ?>&jour=j1" 
                       class="day-tab <?php echo $jour === 'j1' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-plus"></i>
                        <span>
                            <div class="day-label">Demain</div>
                            <div><?php echo date('d/m', strtotime('+1 day')); ?></div>
                        </span>
                    </a>
                    <a href="?station=<?php echo $stationId; ?>&jour=j2" 
                       class="day-tab <?php echo $jour === 'j2' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-week"></i>
                        <span>
                            <div class="day-label">Lendemain</div>
                            <div><?php echo date('d/m', strtotime('+2 days')); ?></div>
                        </span>
                    </a>
                    <a href="?station=<?php echo $stationId; ?>&jour=j3" 
                       class="day-tab <?php echo $jour === 'j3' ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-week"></i>
                        <span>
                            <div class="day-label">Surlendemain</div>
                            <div><?php echo date('d/m', strtotime('+3 days')); ?></div>
                        </span>
                    </a>
                    
                </div>
            </form>
        </div>
    </div>

    <div class="weather-widget" style="background: linear-gradient(135deg, <?php echo $wColor; ?>dd, <?php echo $wColor; ?>99);">
        <div class="weather-main">
            <i class="weather-icon fas <?php echo $wIcon; ?>" style="color: <?php echo $wColor; ?>;"></i>
            <div class="weather-info">
                <h3><i class="fas fa-map-marker-alt"></i> <?php echo $station['nom']; ?>, Guyane</h3>
                <div class="weather-temp"><?php echo $temp; ?>°C</div>
                <div class="weather-desc"><?php echo $wDesc; ?></div>
                <div class="weather-date"><i class="fas fa-clock"></i> <?php echo $dateLabel; ?></div>
            </div>
        </div>
        <div class="weather-details">
            <?php if ($feelsLike !== null): ?>
            <div class="weather-detail">
                <i class="fas fa-temperature-high"></i>
                <div class="value"><?php echo $feelsLike; ?>°</div>
                <div class="label"><?php echo $jour === 'j' ? 'Ressenti' : 'Min'; ?></div>
            </div>
            <?php endif; ?>
            <?php if ($humidity !== null): ?>
            <div class="weather-detail">
                <i class="fas fa-tint"></i>
                <div class="value"><?php echo $humidity; ?>%</div>
                <div class="label">Humidité</div>
            </div>
            <?php endif; ?>
            <?php if ($wind !== null): ?>
            <div class="weather-detail">
                <i class="fas fa-wind"></i>
                <div class="value"><?php echo $wind; ?> km/h</div>
                <div class="label">Vent</div>
            </div>
            <?php endif; ?>
            <?php if ($pressure !== null): ?>
            <div class="weather-detail">
                <i class="fas fa-tachometer-alt"></i>
                <div class="value"><?php echo round($pressure); ?></div>
                <div class="label">hPa</div>
            </div>
            <?php endif; ?>
            <?php if ($dayForecast && $dayForecast['precipitation'] !== null): ?>
            <div class="weather-detail">
                <i class="fas fa-umbrella"></i>
                <div class="value"><?php echo $dayForecast['precipitation']; ?>mm</div>
                <div class="label">Précip.</div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($forecastData && isset($forecastData['daily'])): ?>
    <div class="forecast-mini">
        <?php 
        $dayLabels = ['j_1' => 'Hier', 'j' => 'Aujourd\'hui', 'j1' => 'Demain', 'j2' => 'Lendemain','j3' => 'Surlendemain'];
        $dayOffsets = ['j_1' => -1, 'j' => 0, 'j1' => 1, 'j2' => 2,'j3' => 3];
        
        foreach ($dayLabels as $dk => $dl): 
            $idx = $dayOffsets[$dk] + 1;
            if (!isset($forecastData['daily']['time'][$idx])) continue;
            
            $fcCode = $forecastData['daily']['weather_code'][$idx] ?? 0;
            $fcInfo = $weatherIcons[$fcCode] ?? $weatherIcons[0];
            $fcMax = round($forecastData['daily']['temperature_2m_max'][$idx] ?? 0);
            $fcMin = round($forecastData['daily']['temperature_2m_min'][$idx] ?? 0);
            $isActive = $jour === $dk;
        ?>
        <a href="?station=<?php echo $stationId; ?>&jour=<?php echo $dk; ?>" 
           class="forecast-day <?php echo $isActive ? 'active' : ''; ?>">
            <div class="f-date"><?php echo $dl; ?></div>
            <div class="f-icon"><i class="fas <?php echo $fcInfo['icon']; ?>" style="color:<?php echo $fcInfo['color']; ?>"></i></div>
            <div class="f-temps">
                <span class="max"><?php echo $fcMax; ?>°</span> / 
                <span class="min"><?php echo $fcMin; ?>°</span>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>