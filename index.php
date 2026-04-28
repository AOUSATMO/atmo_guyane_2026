<?php
/**
 * @var array  $station    Station sélectionnée (depuis config.php)
 * @var array  $stations   Liste des stations (depuis config.php)
 * @var string $jour       Jour sélectionné (depuis config.php)
 * @var int    $dateOffset Décalage en jours (depuis config.php)
 * @var string $dateLabel  Libellé du jour (depuis config.php)
 * @var string $dateCible  Date cible (depuis config.php)
 * @var string $username   Utilisateur connecté (depuis config.php)
 */

// === 1. CONFIGURATION ===
require_once 'config.php';

// === 2. FONCTIONS ===
require_once 'functions/weather.php';
require_once 'functions/air_quality.php';
require_once 'functions/utils.php';
require_once 'functions/hourly_chart.php';

// === 3. RÉCUPÉRATION DES DONNÉES ===
$weather = fetchWeatherData($station['lat'], $station['lon']);
$weatherData = $weather['current'];
$forecastData = $weather['forecast'];
$dayForecast = getDayForecast($forecastData, $dateOffset);
$aqData = fetchAirQualityData($station['lat'], $station['lon']);
$weatherImpacts = analyzeWeatherImpact($weatherData, $forecastData, $dayForecast, $jour);

// === 4. RENDU HTML ===
require_once 'includes/head.php';
?>
<body>
    <?php require_once 'includes/toast.php'; ?>
    <?php require_once 'includes/modal.php'; ?>
    <?php require_once 'includes/mobile_header.php'; ?>
    <?php require_once 'includes/sidebar.php'; ?>
    <main class="main-content" id="main-content">
        <?php require_once 'includes/top_bar.php'; ?>
        <?php require_once 'includes/weather_widget.php'; ?>
        <?php require_once 'includes/aq_widget.php'; ?>
        <section class="hourly-aq-section">
            <h3 class="section-title"><i class="fas fa-bullseye"></i> Focus station — <?= htmlspecialchars($station['nom']) ?></h3>
            <div class="hourly-charts-grid bottom-row">
                <!-- Graphique dynamique (ville sélectionnée) -->
                <div class="chart-card station-focus">
                    <?= renderHourlyChart($station['nom'], $station['lat'], $station['lon'], $dateOffset, 'chart-station-focus') ?>
                </div>
                
                <!-- CARTE DE POLLUTION -->
                <div class="chart-card">
                    <?php require_once 'includes/map/pollution_map.php'; ?>
                </div>
            </div>
        </section>
        <section class="hourly-aq-section">
            <?php
            // === 4 VILLES FIXES (comparaison) ===
            $villesCompare = [
                ['name' => 'Cayenne',       'lat' => 4.9333,  'lon' => -52.3333],
                ['name' => 'Saint-Laurent', 'lat' => 5.5016,  'lon' => -54.0302],
                ['name' => 'Kourou',        'lat' => 5.1614,  'lon' => -52.6496],
                ['name' => 'Saint-Georges', 'lat' => 3.89533, 'lon' => -52.3333],
            ];
            
            echo '<h3 class="section-title"><i class="fas fa-chart-bar"></i> Comparaison inter-villes — ' . htmlspecialchars($dateLabel) . '</h3>';
            echo renderHourlyChartsGrid($villesCompare, $dateOffset);
            ?>
        </section>        
        <?php require_once 'includes/dashboard_grid.php'; ?>
        <?php require_once 'includes/output_panel.php'; ?>
    </main>
    <!-- Chart.js et Leaflet déjà chargés dans head.php -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="js/app.js"></script>
</body>
</html>