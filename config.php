<?php
// 🆕 Session de 4 heures (au lieu de 24 min par défaut)
ini_set('session.gc_maxlifetime', 14400);
ini_set('session.cookie_lifetime', 14400);
session_set_cookie_params(14400);

session_start();

if (!isset($_SESSION['username'])) {
    header('Location: login.html');
    exit();
}
$username = $_SESSION['username'];

// ===== STATIONS MÉTÉO GUYANE =====
$stations = [
    'cayenne' => ['nom' => 'Cayenne', 'lat' => 4.9333, 'lon' => -52.3333],
    'slm' => ['nom' => 'Saint-Laurent', 'lat' => 5.5016, 'lon' => -54.0302],
    'kourou' => ['nom' => 'Kourou', 'lat' => 5.1614, 'lon' => -52.6496],
    'matoury' => ['nom' => 'Matoury', 'lat' => 4.8500, 'lon' => -52.3333],
    'remire' => ['nom' => 'Remire-Montjoly', 'lat' => 4.9000, 'lon' => -52.2667],
    'macouria' => ['nom' => 'Macouria', 'lat' => 4.9167, 'lon' => -52.3667],
    'mana' => ['nom' => 'Mana', 'lat' => 5.6667, 'lon' => -53.7833],
    'maripasoula' => ['nom' => 'Maripasoula', 'lat' => 3.6500, 'lon' => -54.0333],
    'stgeorges' => ['nom' => 'Saint-Georges', 'lat' => 3.8833, 'lon' => -51.8000],
    'roura' => ['nom' => 'Roura', 'lat' => 4.7333, 'lon' => -52.3333],
    'iracoubo' => ['nom' => 'Iracoubo', 'lat' => 5.4833, 'lon' => -53.2167],
    'sinnamary' => ['nom' => 'Sinnamary', 'lat' => 5.3833, 'lon' => -52.9500],
    'camopi' => ['nom' => 'Camopi', 'lat' => 3.1667, 'lon' => -52.3167],
    'ouanary' => ['nom' => 'Ouanary', 'lat' => 4.2167, 'lon' => -51.6667],
    'regina' => ['nom' => 'Régina', 'lat' => 4.3167, 'lon' => -52.1333],
    'saul' => ['nom' => 'Saül', 'lat' => 3.6167, 'lon' => -53.2000],
    'grandsanti' => ['nom' => 'Grand-Santi', 'lat' => 4.2667, 'lon' => -54.3833],
    'papaichton' => ['nom' => 'Papaïchton', 'lat' => 3.8000, 'lon' => -54.1333],
    'awala' => ['nom' => 'Awala-Yalimapo', 'lat' => 5.7333, 'lon' => -53.9167],
    'apatou' => ['nom' => 'Apatou', 'lat' => 5.1500, 'lon' => -54.3333],
];

// Paramètres de la station sélectionnée
$stationId = $_GET['station'] ?? 'cayenne';
if (!isset($stations[$stationId])) $stationId = 'cayenne';
$station = $stations[$stationId];

// Paramètres du jour
$jour = $_GET['jour'] ?? 'j';
$joursValides = ['j_1', 'j', 'j1', 'j2','j3'];
if (!in_array($jour, $joursValides)) $jour = 'j';

$dateOffset = ['j_1' => -1, 'j' => 0, 'j1' => 1, 'j2' => 2,'j3'=>3][$jour];
$dateCible = date('Y-m-d', strtotime("$dateOffset days"));
$dateLabel = [
    'j_1' => 'Hier (' . date('d/m', strtotime('-1 day')) . ')',
    'j' => 'Aujourd\'hui (' . date('d/m') . ')',
    'j1' => 'Demain (' . date('d/m', strtotime('+1 day')) . ')',
    'j2' => 'Après-demain (' . date('d/m', strtotime('+2 days')) . ')',
    'j3' => 'Sur-après-demain (' . date('d/m', strtotime('+3 days')) . ')'
][$jour];