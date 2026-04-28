<?php
$baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

$thresholds = [
    'european_aqi' => [20, 40, 60, 80, 100]
];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test 2 : Carte avec data réelle</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
</head>
<body style="margin: 20px; background: #222; color: white; font-family: Arial;">

    <h1>Test 2 : Carte avec heatmap</h1>
    
    <div id="pollution-map" style="height: 500px; width: 100%; border: 3px solid lime;"></div>
    
    <div id="info" style="margin-top: 20px; font-size: 16px;">⏳ Chargement...</div>
    
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.heat/0.2.0/leaflet-heat.js"></script>
    <script>
        const BASE_URL = <?= json_encode($baseUrl) ?>;
        const info = document.getElementById('info');
        
        const map = L.map('pollution-map').setView([4.0, -53.0], 7);
        
        L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}.png', {
            subdomains: 'abcd'
        }).addTo(map);
        
        info.innerHTML = '✅ Carte créée, chargement des données...';
        
        // Charge les données depuis map_data.php
        fetch(`${BASE_URL}/includes/map/map_data.php?pollutant=european_aqi&jour=j1`)
            .then(r => r.json())
            .then(data => {
                console.log('Données reçues:', data);
                
                // Heatmap
                if (data.heatmap && data.heatmap.features) {
                    const heatPoints = data.heatmap.features.map(f => [
                        f.geometry.coordinates[1],
                        f.geometry.coordinates[0],
                        Math.min(f.properties.value / 100, 1)
                    ]);
                    
                    L.heatLayer(heatPoints, {
                        radius: 18,
                        blur: 12,
                        max: 1.0,
                        minOpacity: 0.3,
                        gradient: {0.0: '#2ecc71', 0.4: '#f1c40f', 0.6: '#e67e22', 0.8: '#e74c3c', 1.0: '#8e44ad'}
                    }).addTo(map);
                    
                    info.innerHTML = `✅ Heatmap affichée : ${data.heatmap.features.length} points`;
                }
                
                // Stations
                if (data.stations && data.stations.length > 0) {
                    data.stations.forEach(s => {
                        L.circleMarker(
                            [s.geometry.coordinates[1], s.geometry.coordinates[0]],
                            {radius: 6, fillColor: '#fff', color: '#000', weight: 1, fillOpacity: 0.9}
                        ).bindPopup(`<b>${s.properties.name}</b><br>Valeur: ${s.properties.value}`).addTo(map);
                    });
                    info.innerHTML += ` + ${data.stations.length} stations`;
                }
            })
            .catch(e => {
                info.innerHTML = `❌ Erreur : ${e.message}`;
                console.error(e);
            });
    </script>
</body>
</html>