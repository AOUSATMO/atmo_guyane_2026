<?php
require_once __DIR__ . '/air_quality.php';

/**
 * Rendu du graphique horaire avec filtrage par jour
 * 
 * @param string $villeName Nom de la ville
 * @param float $lat Latitude
 * @param float $lon Longitude
 * @param int $dateOffset Décalage en jours (-1, 0, 1, 2, 3)
 * @param string|null $chartId ID du canvas (auto-généré si null)
 * @return string HTML du graphique
 */
function renderHourlyChart($villeName, $lat, $lon, $dateOffset = 0, $chartId = null) {
    $chartId = $chartId ?? 'chart-' . strtolower(preg_replace('/[^a-z0-9]/i', '-', $villeName)) . '-' . $dateOffset;
    
    $aqData = fetchAirQualityData($lat, $lon);
    $chartData = prepareHourlyChartData($aqData, $dateOffset);
    
    if (!$chartData) {
        return '<div class="chart-error"><i class="fas fa-exclamation-triangle"></i> Données horaires indisponibles pour ce jour</div>';
    }
    
    // Formater la date pour l'affichage
    $dateObj = new DateTime($chartData['date']);
    $dateDisplay = $dateObj->format('d/m/Y');
    
    ob_start();
    ?>
    <div class="hourly-chart-wrapper">
        <div class="chart-header">
            <h4><i class="fas fa-chart-line"></i> Prévisions horaires — <?= htmlspecialchars($villeName) ?></h4>
            <div class="chart-meta">
                <span class="chart-date"><?= $dateDisplay ?></span>
                <span class="chart-badge">CAMS Global</span>
            </div>
        </div>
        
        <div class="chart-container">
            <canvas id="<?= $chartId ?>"></canvas>
        </div>
        
        <div class="chart-legend-custom">
            <span class="legend-item aqi"><i class="fas fa-circle"></i> AQI</span>
            <span class="legend-item pm10"><i class="fas fa-circle"></i> PM10</span>
            <span class="legend-item pm25"><i class="fas fa-circle"></i> PM2.5</span>
            <span class="legend-item no2"><i class="fas fa-circle"></i> NO₂</span>
            <span class="legend-item o3"><i class="fas fa-circle"></i> O₃</span>
        </div>
    </div>
    
    <script>
    (function() {
        const chartId = '<?= $chartId ?>';
        const canvas = document.getElementById(chartId);
        if (!canvas) return;
        
        const ctx = canvas.getContext('2d');
        
        function getThemeColors() {
            const isDark = document.documentElement.getAttribute('data-theme') !== 'light';
            return {
                text: isDark ? '#94a3b8' : '#64748b',
                grid: isDark ? 'rgba(148, 163, 184, 0.08)' : 'rgba(100, 116, 139, 0.08)',
                tooltipBg: isDark ? 'rgba(15, 23, 42, 0.95)' : 'rgba(255, 255, 255, 0.95)',
                tooltipTitle: isDark ? '#f1f5f9' : '#1e293b',
                tooltipBody: isDark ? '#cbd5e1' : '#475569',
                tooltipBorder: isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)'
            };
        }
        
        const colors = getThemeColors();
        
        const gradientAqi = ctx.createLinearGradient(0, 0, 0, 250);
        gradientAqi.addColorStop(0, 'rgba(99, 102, 241, 0.25)');
        gradientAqi.addColorStop(1, 'rgba(99, 102, 241, 0.02)');
        
        const chartConfig = {
            type: 'line',
            data: {
                labels: <?= json_encode($chartData['labels']) ?>,
                datasets: [
                    {
                        label: 'AQI',
                        data: <?= json_encode($chartData['datasets']['aqi']) ?>,
                        borderColor: '#6366f1',
                        backgroundColor: gradientAqi,
                        borderWidth: 2.5,
                        tension: 0.4,
                        fill: true,
                        pointRadius: 0,
                        pointHoverRadius: 5,
                        pointHoverBackgroundColor: '#6366f1',
                        yAxisID: 'y'
                    },
                    {
                        label: 'PM10',
                        data: <?= json_encode($chartData['datasets']['pm10']) ?>,
                        borderColor: '#8d4e06',
                        backgroundColor: 'transparent',
                        borderWidth: 1.5,
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        yAxisID: 'y1'
                    },
                    {
                        label: 'PM2.5',
                        data: <?= json_encode($chartData['datasets']['pm25']) ?>,
                        borderColor: '#f59e0b',
                        backgroundColor: 'transparent',
                        borderWidth: 1.5,
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        yAxisID: 'y1'
                    },
                    {
                        label: 'NO₂',
                        data: <?= json_encode($chartData['datasets']['no2']) ?>,
                        borderColor: '#10b981',
                        backgroundColor: 'transparent',
                        borderWidth: 1.5,
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        yAxisID: 'y1'
                    },
                    {
                        label: 'O₃',
                        data: <?= json_encode($chartData['datasets']['o3']) ?>,
                        borderColor: '#06b6d4',
                        backgroundColor: 'transparent',
                        borderWidth: 1.5,
                        tension: 0.4,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: colors.tooltipBg,
                        titleColor: colors.tooltipTitle,
                        bodyColor: colors.tooltipBody,
                        titleFont: { size: 12, family: 'Inter' },
                        bodyFont: { size: 11, family: 'Inter' },
                        padding: 12,
                        cornerRadius: 10,
                        borderColor: colors.tooltipBorder,
                        borderWidth: 1
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxTicksLimit: 8, font: { size: 10, family: 'Inter' }, color: colors.text }
                    },
                    y: {
                        type: 'linear', display: true, position: 'left',
                        title: { display: true, text: 'AQI', font: { size: 10, family: 'Inter' }, color: colors.text },
                        min: 0, suggestedMax: 80,
                        grid: { color: colors.grid },
                        ticks: { font: { size: 10 }, color: colors.text }
                    },
                    y1: {
                        type: 'linear', display: true, position: 'right',
                        title: { display: true, text: 'μg/m³', font: { size: 10, family: 'Inter' }, color: colors.text },
                        grid: { display: false },
                        ticks: { font: { size: 10 }, color: colors.text }
                    }
                }
            }
        };
        
        window[chartId + '_chart'] = new Chart(ctx, chartConfig);
        
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.attributeName === 'data-theme') {
                    const newColors = getThemeColors();
                    const chart = window[chartId + '_chart'];
                    if (chart) {
                        chart.options.scales.x.ticks.color = newColors.text;
                        chart.options.scales.y.ticks.color = newColors.text;
                        chart.options.scales.y.title.color = newColors.text;
                        chart.options.scales.y.grid.color = newColors.grid;
                        chart.options.scales.y1.ticks.color = newColors.text;
                        chart.options.scales.y1.title.color = newColors.text;
                        chart.options.plugins.tooltip.backgroundColor = newColors.tooltipBg;
                        chart.options.plugins.tooltip.titleColor = newColors.tooltipTitle;
                        chart.options.plugins.tooltip.bodyColor = newColors.tooltipBody;
                        chart.options.plugins.tooltip.borderColor = newColors.tooltipBorder;
                        chart.update('none');
                    }
                }
            });
        });
        
        observer.observe(document.documentElement, { attributes: true });
    })();
    </script>
    <?php
    return ob_get_clean();
}

/**
 * Rendu d'une grille de graphiques avec le même jour
 * 
 * @param array $villes Tableau de villes ['name', 'lat', 'lon']
 * @param int $dateOffset Décalage en jours (-1, 0, 1, 2, 3)
 * @return string HTML de la grille
 */
function renderHourlyChartsGrid($villes, $dateOffset = 0) {
    $html = '<div class="hourly-charts-grid">';
    foreach ($villes as $ville) {
        $html .= '<div class="chart-card">';
        $html .= renderHourlyChart($ville['name'], $ville['lat'], $ville['lon'], $dateOffset);
        $html .= '</div>';
    }
    $html .= '</div>';
    return $html;
}