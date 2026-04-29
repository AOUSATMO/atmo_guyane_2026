<?php
header('Content-Type: text/css');

$files = [
    'base/reset.css',
    'base/variables.css',
    'base/animations.css',
    'base/layout.css',
    'components/sidebar.css',
    'components/top-bar.css',
    'components/weather.css',
    'components/air-quality.css',
    'components/charts.css',
    'components/cards.css',
    'components/modal.css',
    'components/toast.css',
    'components/mobile.css',
    'utils/helpers.css',
    'components/atmo_colors.css'
];

foreach ($files as $file) {
    if (file_exists($file)) {
        echo "/* === $file === */\n";
        echo file_get_contents($file) . "\n\n";
    }
}