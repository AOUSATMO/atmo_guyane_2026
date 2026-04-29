<?php
$isDirectCall = basename($_SERVER['SCRIPT_NAME']) === 'pollution_map.php';

if ($isDirectCall) {
    $baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME'], 2), '\/');
    $jour = $_GET['jour'] ?? 'j';
    $stationName = $_GET['station'] ?? 'Station';
} else {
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

// 🆕 SEUILS OFFICIELS ATMO FRANCE
$thresholds = [
    'european_aqi' => [20, 40, 60, 80, 100],
    'pm10' => [20, 40, 50, 100, 150],
    'pm2_5' => [10, 20, 25, 50, 75],
    'nitrogen_dioxide' => [40, 90, 120, 230, 340],
    'ozone' => [50, 100, 130, 240, 380]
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
        <div class="legend-labels" id="legend-labels"></div>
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

<style>
.grid-tooltip {
    background: rgba(15, 15, 30, 0.92);
    border: 1px solid rgba(255,255,255,0.15);
    border-radius: 6px;
    color: #fff;
    font-size: 13px;
    padding: 6px 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.5);
    pointer-events: none;
}
.grid-tooltip strong {
    color: #a5b4fc;
    display: block;
    margin-bottom: 2px;
}
</style>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
(function() {
    'use strict';

    const POLLUTANT_THRESHOLDS = <?= json_encode($thresholds) ?>;
    const CURRENT_JOUR = <?= json_encode($jour) ?>;
    const BASE_URL = <?= json_encode($baseUrl) ?>;
    const SHOW_HEATMAP = true;

    // 🆕 PALETTE OFFICIELLE ATMO FRANCE
    const ATMO_COLORS = {
        bon: '#50F0E6',
        moyen: '#50CCAA',
        degrade: '#F0E641',
        mauvais: '#FF5050',
        tresMauvais: '#960032',
        extreme: '#872181',
        indispo: '#DDDDDD'
    };

    const ATMO_SCALE = [
        ATMO_COLORS.bon,
        ATMO_COLORS.moyen,
        ATMO_COLORS.degrade,
        ATMO_COLORS.mauvais,
        ATMO_COLORS.tresMauvais,
        ATMO_COLORS.extreme
    ];

    const ATMO_LABELS = ['Bon', 'Moyen', 'Dégradé', 'Mauvais', 'Très mauvais', 'Extrême'];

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

    const tileProviders = [
        {
            url: 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
            opts: { attribution: '&copy; CARTO', subdomains: 'abcd', maxZoom: 19 }
        },
        {
            url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            opts: { attribution: '&copy; OpenStreetMap', maxZoom: 19 }
        }
    ];

    let currentProviderIndex = 0;
    let activeTileLayer = null;

    function tryNextTileProvider() {
        if (currentProviderIndex >= tileProviders.length) return;
        const p = tileProviders[currentProviderIndex];
        if (activeTileLayer) map.removeLayer(activeTileLayer);
        activeTileLayer = L.tileLayer(p.url, p.opts);
        activeTileLayer.addTo(map);
        activeTileLayer.once('tileerror', function() {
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
        } catch (e) {
            console.warn('Contour Guyane non chargé:', e);
        }
    }

    // 🆕 Retourne la couleur Atmo selon la valeur et le polluant
    function getValueColor(value, pollutant) {
        if (value === null || value === undefined || isNaN(value)) {
            return ATMO_COLORS.indispo;
        }

        const t = POLLUTANT_THRESHOLDS[pollutant] || POLLUTANT_THRESHOLDS['european_aqi'];

        for (let i = 0; i < t.length; i++) {
            if (value <= t[i]) return ATMO_SCALE[i];
        }
        return ATMO_SCALE[5]; // Extrême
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

        const aqiValue = parseFloat(station.properties.aqi);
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

        try {
            const response = await fetch(url);
            const text = await response.text();
            if (!text.trim()) throw new Error('Réponse vide');

            const data = JSON.parse(text);
            if (data.error) throw new Error(data.message || 'Erreur serveur');

            console.log('Format:', data.heatmap_format, '| Cache:', data.cache_used, '| Points:', data.nb_heatmap_points);

            if (heatLayer) { map.removeLayer(heatLayer); heatLayer = null; }
            if (stationsLayer) { map.removeLayer(stationsLayer); stationsLayer = null; }
            currentStationsData = [];
            hideStationInfo();

            // ============================================
            // 🆕 HEATMAP - RECTANGLES COLORÉS ATMO (pas Leaflet.heat)
            // ============================================
            if (SHOW_HEATMAP && data.heatmap?.type === 'Matrix' && data.heatmap.values?.length > 0) {
                const bbox = data.heatmap.bbox;
                const w = data.heatmap.resolution.width;
                const h = data.heatmap.resolution.height;
                const values = data.heatmap.values;

                // Taille exacte d'une cellule — pas d'overlap
                const cellLatSize = (bbox.lat_max - bbox.lat_min) / (h - 1);
                const cellLonSize = (bbox.lon_max - bbox.lon_min) / (w - 1);

                heatLayer = L.layerGroup();
                let nbDrawn = 0;

                for (let row = 0; row < h; row++) {
                    for (let col = 0; col < w; col++) {
                        const value = values[row][col];
                        if (value === null) continue;

                        // Position du centre de la cellule
                        const lat = bbox.lat_min + (row / (h - 1)) * (bbox.lat_max - bbox.lat_min);
                        const lon = bbox.lon_min + (col / (w - 1)) * (bbox.lon_max - bbox.lon_min);

                        // Bounds exacts de la cellule
                        const halfLat = cellLatSize / 2;
                        const halfLon = cellLonSize / 2;
                        const bounds = [
                            [lat - halfLat, lon - halfLon],
                            [lat + halfLat, lon + halfLon]
                        ];

                        // 🆕 Couleur Atmo selon la VRAIE valeur
                        const color = getValueColor(value, pollutant);
                        const pollutantInfo = <?= json_encode($pollutantOptions) ?>[pollutant];
                        const unit = pollutantInfo ? pollutantInfo.unit : '';
                        const label = pollutantInfo ? pollutantInfo.name : pollutant;

                        const rect = L.rectangle(bounds, {
                            color: 'transparent',
                            fillColor: color,
                            fillOpacity: 0.65,
                            weight: 0,
                            interactive: true
                        });

                        // Tooltip au survol
                        rect.bindTooltip(
                            `<strong>${label}</strong><br>${value.toFixed(1)} ${unit}`,
                            { sticky: true, opacity: 0.9, className: 'grid-tooltip' }
                        );

                        // Highlight au survol
                        rect.on('mouseover', function() {
                            this.setStyle({ fillOpacity: 0.95, weight: 1, color: '#fff' });
                        });
                        rect.on('mouseout', function() {
                            this.setStyle({ fillOpacity: 0.65, weight: 0, color: 'transparent' });
                        });

                        rect.addTo(heatLayer);

                        nbDrawn++;
                    }
                }

                heatLayer.addTo(map);
                console.log(`Heatmap: ${nbDrawn} cellules colorées Atmo (${w}×${h})`);
            }

            // ============================================
            // STATIONS (marqueurs avec couleurs Atmo)
            // ============================================
            stationsLayer = L.layerGroup().addTo(map);
            if (data.stations && Array.isArray(data.stations)) {
                currentStationsData = data.stations;
                data.stations.forEach(s => {
                    const value = s.properties.value;
                    const color = getValueColor(value, pollutant);
                    const marker = L.circleMarker([s.geometry.coordinates[1], s.geometry.coordinates[0]], {
                        radius: 7,
                        fillColor: color,
                        color: '#fff',
                        weight: 2,
                        opacity: 1,
                        fillOpacity: 0.95
                    });

                    marker.bindPopup(
                        `<strong>${s.properties.name}</strong><br>${pollutant}: <strong>${value}</strong>`,
                        { offset: [0, 10], className: 'station-popup-bottom' }
                    );

                    marker.on('click', function() { showStationInfo(s); });
                    marker.on('mouseover', function() { showStationInfo(s); });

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

    // 🆕 Légende Atmo dynamique avec barres colorées et seuils
    function updateLegend(pollutant) {
        const thresholds = POLLUTANT_THRESHOLDS[pollutant];
        if (!thresholds) return;

        const gradient = document.getElementById('legend-gradient');
        if (gradient) {
            // Barres distinctes pour chaque niveau
            gradient.style.background = `linear-gradient(to right,
                ${ATMO_COLORS.bon} 0%, ${ATMO_COLORS.bon} 16.66%,
                ${ATMO_COLORS.moyen} 16.66%, ${ATMO_COLORS.moyen} 33.33%,
                ${ATMO_COLORS.degrade} 33.33%, ${ATMO_COLORS.degrade} 50%,
                ${ATMO_COLORS.mauvais} 50%, ${ATMO_COLORS.mauvais} 66.66%,
                ${ATMO_COLORS.tresMauvais} 66.66%, ${ATMO_COLORS.tresMauvais} 83.33%,
                ${ATMO_COLORS.extreme} 83.33%, ${ATMO_COLORS.extreme} 100%
            )`;
        }

        const labelsContainer = document.getElementById('legend-labels');
        if (labelsContainer) {
            labelsContainer.innerHTML = `
                <span title="Bon">0</span>
                <span title="Moyen">${thresholds[0]}</span>
                <span title="Dégradé">${thresholds[1]}</span>
                <span title="Mauvais">${thresholds[2]}</span>
                <span title="Très mauvais">${thresholds[3]}</span>
                <span title="Extrêmement mauvais">${thresholds[4]}+</span>
            `;
        }
    }

    document.getElementById('pollutant-select').addEventListener('change', function() {
        loadMapData(this.value);
    });

    (async function init() {
        await loadGuyaneBorder();
        await loadMapData('european_aqi');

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

        setTimeout(centerOnGuyane, 300);
        setTimeout(centerOnGuyane, 800);

        // ResizeObserver avec debounce pour éviter les conflits pendant le zoom
        let resizeTimer = null;
        let userZooming = false;

        map.on('zoomstart', () => { userZooming = true; });
        map.on('zoomend',   () => { userZooming = false; });

        const resizeObserver = new ResizeObserver(() => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                if (!userZooming) {
                    map.invalidateSize(true);
                }
            }, 150);
        });
        resizeObserver.observe(document.getElementById('pollution-map'));
    })();

})();
</script>