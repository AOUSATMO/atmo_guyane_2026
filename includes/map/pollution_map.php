<?php
// Détecte si on est appelé directement ou inclus
$isDirectCall = basename($_SERVER['SCRIPT_NAME']) === 'pollution_map.php';

if ($isDirectCall) {
    // Appel direct : remonte de 2 niveaux depuis includes/map/
    $baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME'], 2), '\/');

    // Récupère les paramètres URL
    $jour = $_GET['jour'] ?? 'j';
    $stationName = $_GET['station'] ?? 'Station';
} else {
    // Inclus depuis index.php : utilise le SCRIPT_NAME du parent
    $baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '\/');
}

if (!isset($jour)) $jour = 'j';
if (!isset($dateLabel)) {
    $dateOffset = ['j_1' => -1, 'j' => 0, 'j1' => 1, 'j2' => 2, 'j3' => 3][$jour] ?? 0;
    $dateLabel = [
        'j_1' => "Hier (" . date('d/m', strtotime('-1 day')) . ")",
        'j'   => "Aujourd'hui (" . date('d/m') . ")",
        'j1'  => "Demain (" . date('d/m', strtotime('+1 day')) . ")",
        'j2'  => "Après-demain (" . date('d/m', strtotime('+2 days')) . ")",
        'j3'  => "Sur-après-demain (" . date('d/m', strtotime('+3 days')) . ")"
    ][$jour] ?? "Aujourd'hui";
}

$pollutantOptions = [
    'european_aqi' => ['name' => 'AQI Global', 'unit' => '', 'color' => '#6366f1'],
    'pm10' => ['name' => 'PM10', 'unit' => 'μg/m³', 'color' => '#8d4e06'],
    'pm2_5' => ['name' => 'PM2.5', 'unit' => 'μg/m³', 'color' => '#f59e0b'],
    'nitrogen_dioxide' => ['name' => 'NO₂', 'unit' => 'μg/m³', 'color' => '#10b981'],
    'ozone' => ['name' => 'O₃', 'unit' => 'μg/m³', 'color' => '#06b6d4'],
];

$thresholds = [
    'european_aqi' => [20, 40, 60, 80, 100],
    'pm10' => [20, 40, 70, 100, 150],
    'pm2_5' => [10, 20, 35, 50, 75],
    'nitrogen_dioxide' => [40, 80, 120, 200],
    'ozone' => [60, 100, 140, 180, 240]
];
?>

<div class="my-pollution-map-wrapper">
    <div class="header-row">
        <h4><i class="fas fa-map-marked-alt"></i> Carte de pollution — Guyane</h4>
        <div class="controls">
            <select id="pollutant-select">
                <?php foreach ($pollutantOptions as $key => $opt): ?>
                    <option value="<?= htmlspecialchars($key) ?>">
                        <?= htmlspecialchars($opt['name']) ?> <?= $opt['unit'] ? '(' . htmlspecialchars($opt['unit']) . ')' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="badge"><?= htmlspecialchars($dateLabel) ?></span>
        </div>
    </div>

    <div id="pollution-map">
        <div id="map-loader" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 1000; background: rgba(0,0,0,0.7); padding: 15px 25px; border-radius: 8px;">
            <i class="fas fa-spinner fa-spin"></i> Chargement...
        </div>
    </div>

    <div class="legend">
        <div class="legend-gradient" id="legend-gradient"></div>
        <div class="legend-labels" id="legend-labels">
            <span>Faible</span>
            <span>Modéré</span>
            <span>Élevé</span>
            <span>Extrême</span>
        </div>
    </div>

    <!-- STATION INFO BAR -->
    <div class="station-info-bar" id="station-info-bar" style="display: none;">
        <div class="station-info-content">
            <div class="station-info-name">
                <i class="fas fa-map-marker-alt"></i>
                <span id="station-info-name">--</span>
            </div>
            <div class="station-info-values">
                <div class="station-info-item">
                    <span class="station-info-label">AQI</span>
                    <span class="station-info-value" id="station-info-aqi">--</span>
                </div>
                <div class="station-info-item">
                    <span class="station-info-label">PM2.5</span>
                    <span class="station-info-value" id="station-info-pm25">--</span>
                </div>
                <div class="station-info-item">
                    <span class="station-info-label">PM10</span>
                    <span class="station-info-value" id="station-info-pm10">--</span>
                </div>
                <div class="station-info-item">
                    <span class="station-info-label">NO₂</span>
                    <span class="station-info-value" id="station-info-no2">--</span>
                </div>
                <div class="station-info-item">
                    <span class="station-info-label">O₃</span>
                    <span class="station-info-value" id="station-info-o3">--</span>
                </div>
            </div>
        </div>
    </div>
</div>

<%-- Les scripts Leaflet sont chargés dans head.php --%>

<script>
(function() {
    'use strict';

    const POLLUTANT_THRESHOLDS = <?= json_encode($thresholds) ?>;
    const CURRENT_JOUR = <?= json_encode($jour) ?>;
    const BASE_URL = <?= json_encode($baseUrl) ?>;
    const SHOW_HEATMAP = true;

    // Exposer la map globalement pour debug console
    window._atmoMap = null;

    const map = L.map('pollution-map', {
        center: [4.0, -53.0],
        zoom: 7,
        minZoom: 6,
        maxZoom: 10,
        zoomControl: false,
        preferCanvas: true
    });
    window._atmoMap = map;

    // Liste de fournisseurs de tuiles — essayés dans l'ordre
    const tileProviders = [
        {
            url: 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
            opts: { attribution: '&copy; CARTO', subdomains: 'abcd', maxZoom: 19 }
        },
        {
            url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            opts: { attribution: '&copy; OpenStreetMap', maxZoom: 19 }
        },
        {
            url: 'https://tile.openstreetmap.de/{z}/{x}/{y}.png',
            opts: { attribution: '&copy; OpenStreetMap', maxZoom: 18 }
        },
        {
            url: 'https://tiles.wmflabs.org/osm/{z}/{x}/{y}.png',
            opts: { attribution: '&copy; OpenStreetMap', maxZoom: 18 }
        }
    ];

    let currentProviderIndex = 0;
    let activeTileLayer = null;

    function tryNextTileProvider() {
        if (currentProviderIndex >= tileProviders.length) {
            console.error('Aucun fournisseur de tuiles disponible');
            return;
        }
        const p = tileProviders[currentProviderIndex];
        console.log('Essai tuiles:', p.url.split('/')[2]);

        if (activeTileLayer) map.removeLayer(activeTileLayer);

        activeTileLayer = L.tileLayer(p.url, p.opts);
        activeTileLayer.addTo(map);

        // Si erreur sur la première tuile → essayer le suivant
        activeTileLayer.once('tileerror', function() {
            console.warn('Fournisseur échoué:', p.url.split('/')[2]);
            currentProviderIndex++;
            setTimeout(tryNextTileProvider, 300);
        });
    }

    function addTilesWhenReady() {
        const container = document.getElementById('pollution-map');
        if (container && container.offsetWidth > 0 && container.offsetHeight > 0) {
            tryNextTileProvider();
            map.invalidateSize(true);
        } else {
            setTimeout(addTilesWhenReady, 100);
        }
    }
    addTilesWhenReady();

    L.control.zoom({ position: 'bottomright' }).addTo(map);

    let heatLayer = null;
    let stationsLayer = null;
    let borderLayer = null;
    let currentStationsData = [];

    async function loadGuyaneBorder() {
        try {
            const url = `${BASE_URL}/assets/geojson/guyane.geojson`;
            const response = await fetch(url);
            if (!response.ok) throw new Error('Contour non disponible');
            const geojson = await response.json();

            borderLayer = L.geoJSON(geojson, {
                style: { color: '#00d6be', weight: 2, fillColor: 'transparent', opacity: 0.8 }
            }).addTo(map);

            // Ne pas fitBounds ici — la map n'a pas encore sa taille réelle
            // On le fera dans init() après invalidateSize
        } catch (e) {
            console.warn('Contour Guyane non chargé:', e);
        }
    }

    function getColorScale(pollutant) {
        const scales = {
            'european_aqi': ['#2ecc71', '#f1c40f', '#e67e22', '#e74c3c', '#8e44ad', '#5b2c6f'],
            'pm10': ['#2ecc71', '#f1c40f', '#e67e22', '#e74c3c', '#8e44ad'],
            'pm2_5': ['#2ecc71', '#f1c40f', '#e67e22', '#e74c3c', '#8e44ad'],
            'nitrogen_dioxide': ['#2ecc71', '#f1c40f', '#e67e22', '#e74c3c'],
            'ozone': ['#2ecc71', '#f1c40f', '#e67e22', '#e74c3c', '#8e44ad']
        };
        return scales[pollutant] || scales['european_aqi'];
    }

    function getValueColor(value, pollutant) {
        const t = POLLUTANT_THRESHOLDS[pollutant] || POLLUTANT_THRESHOLDS['european_aqi'];
        const colors = getColorScale(pollutant);
        for (let i = 0; i < t.length; i++) {
            if (value <= t[i]) return colors[i];
        }
        return colors[colors.length - 1];
    }

    function showLoader(text) {
        const loader = document.getElementById('map-loader');
        if (loader) {
            loader.innerHTML = `<i class="fas fa-spinner fa-spin"></i> ${text}`;
            loader.style.display = 'block';
        }
    }

    function hideLoader() {
        const loader = document.getElementById('map-loader');
        if (loader) loader.style.display = 'none';
    }

    function showError(text) {
        const loader = document.getElementById('map-loader');
        if (loader) {
            loader.innerHTML = `<i class="fas fa-exclamation-triangle"></i> ${text}`;
            loader.style.display = 'block';
        }
    }

    function showStationInfo(station) {
        const bar = document.getElementById('station-info-bar');
        if (!bar) return;

        document.getElementById('station-info-name').textContent = station.properties.name || 'Station';
        document.getElementById('station-info-aqi').textContent = station.properties.aqi ?? '--';
        document.getElementById('station-info-pm25').textContent = station.properties.pm25 ?? '--';
        document.getElementById('station-info-pm10').textContent = station.properties.pm10 ?? '--';
        document.getElementById('station-info-no2').textContent = station.properties.no2 ?? '--';
        document.getElementById('station-info-o3').textContent = station.properties.o3 ?? '--';

        const aqiValue = parseInt(station.properties.aqi);
        const aqiEl = document.getElementById('station-info-aqi');
        if (!isNaN(aqiValue)) {
            aqiEl.style.color = getValueColor(aqiValue, 'european_aqi');
        }

        bar.style.display = 'block';
    }

    function hideStationInfo() {
        const bar = document.getElementById('station-info-bar');
        if (bar) bar.style.display = 'none';
    }

    async function loadMapData(pollutant = 'european_aqi') {
        showLoader('Chargement...');
        const url = `${BASE_URL}/includes/map/map_data.php?pollutant=${encodeURIComponent(pollutant)}&jour=${encodeURIComponent(CURRENT_JOUR)}`;
        console.log('Chargement données:', url); // Debug

        try {
            const response = await fetch(url);
            const text = await response.text();
            if (!text.trim()) throw new Error('Réponse vide');

            const data = JSON.parse(text);
            if (data.error) throw new Error(data.message || 'Erreur serveur');

            console.log('Cache:', data.cache_used, 'Points:', data.heatmap?.features?.length || 0);

            if (heatLayer) { map.removeLayer(heatLayer); heatLayer = null; }
            if (stationsLayer) { map.removeLayer(stationsLayer); stationsLayer = null; }
            currentStationsData = [];
            hideStationInfo();

            if (SHOW_HEATMAP && data.heatmap?.features?.length > 0) {
                const thresholds = POLLUTANT_THRESHOLDS[pollutant] || POLLUTANT_THRESHOLDS['european_aqi'];
                const maxRef = thresholds[thresholds.length - 1] || 100;

                const heatPoints = data.heatmap.features.map(f => [
                    f.geometry.coordinates[1],
                    f.geometry.coordinates[0],
                    Math.min(f.properties.value / maxRef, 1)
                ]);

                heatLayer = L.heatLayer(heatPoints, {
                    radius: 18, blur: 12, maxZoom: 10, max: 1.0, minOpacity: 0.25,
                    gradient: { 0.0: '#2ecc71', 0.2: '#f1c40f', 0.4: '#e67e22', 0.6: '#e74c3c', 0.8: '#8e44ad', 1.0: '#5b2c6f' }
                }).addTo(map);
            }

            stationsLayer = L.layerGroup().addTo(map);
            if (data.stations && Array.isArray(data.stations)) {
                currentStationsData = data.stations;
                data.stations.forEach(s => {
                    const value = s.properties.value;
                    const color = getValueColor(value, pollutant);
                    const marker = L.circleMarker([s.geometry.coordinates[1], s.geometry.coordinates[0]], {
                        radius: 7, fillColor: color, color: '#fff', weight: 2, opacity: 1, fillOpacity: 0.9
                    });

                    marker.bindPopup(
                        `<strong>${s.properties.name}</strong><br>${pollutant}: <strong>${value}</strong>`,
                        { 
                            offset: [0, 10],
                            className: 'station-popup-bottom'
                        }
                    );

                    marker.on('click', function() {
                        showStationInfo(s);
                    });

                    marker.on('mouseover', function() {
                        showStationInfo(s);
                    });

                    marker.addTo(stationsLayer);
                });
            }

            updateLegend(pollutant);
            hideLoader();

        } catch (e) {
            console.error('Erreur:', e);
            showError(`Erreur : ${e.message}`);
        }
    }

    function updateLegend(pollutant) {
        const colors = getColorScale(pollutant);
        const gradient = document.getElementById('legend-gradient');
        if (gradient) gradient.style.background = `linear-gradient(to right, ${colors.join(', ')})`;

        const labelsContainer = document.getElementById('legend-labels');
        const thresholds = POLLUTANT_THRESHOLDS[pollutant];
        if (labelsContainer && thresholds) {
            labelsContainer.innerHTML = `
                <span>0</span>
                <span>${thresholds[Math.floor(thresholds.length/2)]}</span>
                <span>${thresholds[thresholds.length-1]}+</span>
            `;
        }
    }

    document.getElementById('pollutant-select').addEventListener('change', function() {
        loadMapData(this.value);
    });

    (async function init() {
        await loadGuyaneBorder();
        await loadMapData('european_aqi');

        // Corriger la taille UNE seule fois, puis centrer sur la Guyane
        let centered = false;
        function centerOnGuyane() {
            if (centered) return;
            map.invalidateSize(true);
            if (borderLayer) {
                const bounds = borderLayer.getBounds();
                if (bounds.isValid()) {
                    map.fitBounds(bounds, { padding: [20, 20], maxZoom: 8 });
                    centered = true;
                }
            }
        }

        // Attendre que le container soit bien dimensionné
        setTimeout(centerOnGuyane, 300);
        setTimeout(centerOnGuyane, 800);

        const resizeObserver = new ResizeObserver(entries => {
            for (let entry of entries) {
                if (entry.contentRect.width > 0 && entry.contentRect.height > 0) {
                    map.invalidateSize(true);
                }
            }
        });
        resizeObserver.observe(document.getElementById('pollution-map'));
    })();

})();
</script>