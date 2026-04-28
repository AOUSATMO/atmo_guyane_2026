<?php
// Récupérer les données adaptées au jour sélectionné
$aqDisplayInfo = getAqDisplayData($aqData, $jour, $dateOffset);
$aqDisplay = $aqDisplayInfo['data'] ?? null;
$displayLabel = $aqDisplayInfo['label'] ?? '';
$displayBadge = $aqDisplayInfo['badge'] ?? '';
$displayType = $aqDisplayInfo['type'] ?? '';

$aqiInfo = null;
$europeanAqi = 0;
if ($aqDisplay && isset($aqDisplay['european_aqi'])) {
    $europeanAqi = round($aqDisplay['european_aqi']);
    $aqiInfo = getAqiClass($europeanAqi);
}

$pollutantLabels = getPollutantLabels();
?>

<!-- AIR QUALITY SECTION -->
<div class="aq-widget fade-in" style="animation-delay: 0.15s;">
    <div class="aq-header">
        <h3>
            <i class="fas fa-lungs" style="color: var(--primary);"></i> 
            Qualité de l'air — <?= htmlspecialchars($station['nom']) ?>
            <?= $displayBadge ?>
        </h3>
        <span style="font-size: 12px; color: var(--text-muted);">
            <i class="fas fa-satellite"></i> CAMS Global — <?= $displayLabel ?>
        </span>
    </div>
    
    <?php if ($aqDisplay && $aqiInfo): ?>
    <div class="aq-main">
        <div class="aq-index <?= $aqiInfo['class'] ?>">
            <div class="aq-value"><?= $europeanAqi ?></div>
            <div class="aq-label-small">AQI EU</div>
        </div>
        <div class="aq-status">
            <div class="aq-status-text" style="color: var(--text-primary);">
                <?= $aqiInfo['text'] ?>
            </div>
            <div class="aq-status-desc">
                <?= $aqiInfo['desc'] ?>
            </div>
        </div>
    </div>

    <div class="aq-pollutants">
        <?php 
        $pollutantsToShow = ['pm10', 'pm2_5', 'nitrogen_dioxide', 'ozone', 'sulphur_dioxide', 'dust'];
        foreach ($pollutantsToShow as $key): 
            if (!isset($aqDisplay[$key])) continue;
            $val = $aqDisplay[$key];
            $label = $pollutantLabels[$key] ?? ['name' => $key, 'unit' => '', 'icon' => 'fa-circle'];
            
            // AQI individuel par polluant uniquement pour le live
            // (pour archive et forecast, les max de chaque polluant
            // ne correspondent pas forcément à la même heure, donc l'AQI
            // individuel n'aurait pas de sens)
            $pAqi = null;
            if ($displayType === 'live' && isset($aqDisplay['european_aqi_' . $key])) {
                $pAqi = $aqDisplay['european_aqi_' . $key];
            }
        ?>
        <div class="aq-pollutant" title="Concentration <?= strtolower($displayLabel) ?>">
            <div class="p-name"><i class="fas <?= $label['icon'] ?>"></i> <?= $label['name'] ?></div>
            <div class="p-value"><?= is_null($val) ? '—' : round($val, 1) ?></div>
            <div class="p-unit"><?= $label['unit'] ?></div>
            <?php if ($pAqi !== null): ?>
            <div class="p-aqi <?= getAqiBadgeClass($pAqi) ?>">AQI <?= round($pAqi) ?></div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ANALYSE CROISÉE -->
    <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border-color);">
        <div class="impact-header">
            <i class="fas fa-link"></i> Impact météo sur la qualité de l'air
        </div>
        <div class="impact-bar">
            <?php foreach ($weatherImpacts as $impact): ?>
            <div class="impact-item <?= $impact['type'] ?>">
                <div class="impact-icon" style="background: <?= $impact['color'] ?>">
                    <i class="fas <?= $impact['icon'] ?>"></i>
                </div>
                <div class="impact-content">
                    <div class="impact-title"><?= $impact['title'] ?></div>
                    <div class="impact-desc"><?= $impact['desc'] ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Info contextuelle selon le type -->
    <div class="aq-context-info <?= $displayType ?>">
        <i class="fas 
            <?= $displayType === 'live' ? 'fa-info-circle' : ($displayType === 'archive' ? 'fa-history' : 'fa-magic') ?>">
        </i>
        <?php if ($displayType === 'live'): ?>
            Données temps réel CAMS Global. Mise à jour continue.
        <?php elseif ($displayType === 'archive'): ?>
            Maximum enregistré sur les 24h de la journée. Données historiques CAMS.
        <?php else: ?>
            Maximum prévu sur les 24h de la journée. Modèle CAMS Global.
        <?php endif; ?>
    </div>
    
    <div class="aq-source">
        <i class="fas fa-database"></i> Données Copernicus Atmosphere Monitoring Service (CAMS) via Open-Meteo
    </div>
    <?php else: ?>
    <div style="text-align: center; padding: 40px; color: var(--text-muted);">
        <i class="fas fa-exclamation-circle" style="font-size: 32px; margin-bottom: 10px; display: block;"></i>
        Données de qualité de l'air indisponibles pour <?= htmlspecialchars($dateLabel) ?>
    </div>
    <?php endif; ?>
</div>