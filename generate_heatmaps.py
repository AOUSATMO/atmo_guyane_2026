#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Script d'interpolation qualite de l'air pour la Guyane francaise.
🆕 Genere des heatmaps en MATRICE RECTANGULAIRE avec masque Guyane.

Pipeline :
1. Lit dashboard_data.json (90 cellules CAMS, 0 appel API)
2. Interpole sur une grille rectangulaire 200x160
3. Applique le masque guyane.geojson (cellules hors Guyane = null)
4. Sauve heatmap_*.json en format matrice compact
"""

import json
import numpy as np
from scipy.interpolate import griddata, RBFInterpolator
from shapely.geometry import shape, Point
from shapely.prepared import prep
import os
import sys
import argparse
from datetime import datetime, timedelta
import time

# ============================================================================
# CONFIGURATION
# ============================================================================

# Chemins
DASHBOARD_DATA = r"C:\Program Files\Ampps\www\Atmo_2026\cache\dashboard_data.json"
GUYANE_GEOJSON = r"C:\Program Files\Ampps\www\Atmo_2026\assets\geojson\guyane.geojson"
OUTPUT_DIR = r"C:\Program Files\Ampps\www\Atmo_2026\cache"

# Bounding box Guyane
LAT_MIN = 1.9
LAT_MAX = 6.1
LON_MIN = -54.7
LON_MAX = -51.4

# 🆕 Resolution de la matrice
GRID_WIDTH = 400   # nb colonnes (longitude) — doublé pour éviter les espaces au dézoom
GRID_HEIGHT = 320  # nb lignes (latitude)   — doublé

# Age max acceptable pour le fichier dashboard
MAX_DASHBOARD_AGE_SECONDS = 7200  # 2h

# Polluants a traiter
POLLUTANTS = [
    "european_aqi",
    "pm10",
    "pm2_5",
    "nitrogen_dioxide",
    "ozone"
]

# Mapping jours
JOURS_CONFIG = {
    "j_1": {"label": "hier", "offset": -1, "source": "hourly_max"},
    "j":   {"label": "aujourd'hui", "offset": 0, "source": "current"},
    "j1":  {"label": "demain", "offset": 1, "source": "hourly_max"},
    "j2":  {"label": "apres-demain", "offset": 2, "source": "hourly_max"},
    "j3":  {"label": "sur-apres-demain", "offset": 3, "source": "hourly_max"},
}

INTERP_METHOD = "cubic"

# ============================================================================
# LOGGING
# ============================================================================

def log(msg, level="INFO"):
    now = datetime.now().strftime("%H:%M:%S")
    icons = {"INFO": "i", "OK": "OK", "WARN": "!", "ERROR": "X"}
    print(f"[{now}] [{icons.get(level, 'i')}] {msg}")

# ============================================================================
# CHARGEMENT DES DONNEES
# ============================================================================

def load_dashboard_data():
    """Charge dashboard_data.json (genere par generate_dashboard_data.py)."""
    log(f"Chargement: {os.path.basename(DASHBOARD_DATA)}")
    
    if not os.path.exists(DASHBOARD_DATA):
        log("Fichier dashboard_data.json INTROUVABLE !", "ERROR")
        return None
    
    age_seconds = time.time() - os.path.getmtime(DASHBOARD_DATA)
    age_min = int(age_seconds / 60)
    
    if age_seconds > MAX_DASHBOARD_AGE_SECONDS:
        log(f"Fichier ancien ({age_min} min). Continue quand meme.", "WARN")
    else:
        log(f"Fichier recent ({age_min} min)", "OK")
    
    try:
        with open(DASHBOARD_DATA, "r", encoding="utf-8") as f:
            data = json.load(f)
        cells = data.get("cells", [])
        log(f"Charge: {len(cells)} cellules CAMS", "OK")
        return cells
    except (json.JSONDecodeError, IOError) as e:
        log(f"Erreur lecture: {e}", "ERROR")
        return None


def load_guyane_polygon():
    """Charge le contour Guyane depuis le GeoJSON."""
    log(f"Chargement masque Guyane: {os.path.basename(GUYANE_GEOJSON)}")
    
    if not os.path.exists(GUYANE_GEOJSON):
        log("Fichier guyane.geojson INTROUVABLE !", "ERROR")
        return None
    
    try:
        with open(GUYANE_GEOJSON, "r", encoding="utf-8") as f:
            geojson_data = json.load(f)
        
        # Recupere la geometrie (peut etre un Feature ou un FeatureCollection)
        if geojson_data.get("type") == "FeatureCollection":
            geom = geojson_data["features"][0]["geometry"]
        elif geojson_data.get("type") == "Feature":
            geom = geojson_data["geometry"]
        else:
            geom = geojson_data
        
        polygon = shape(geom)
        # 'prep' optimise les tests "contains" en bulk
        prepared = prep(polygon)
        
        log(f"Polygone Guyane charge ({polygon.geom_type})", "OK")
        return prepared
    except Exception as e:
        log(f"Erreur chargement masque: {e}", "ERROR")
        return None

# ============================================================================
# EXTRACTION DES VALEURS CAMS
# ============================================================================

def get_value_for_jour(cell, pollutant, jour):
    """Extrait la valeur d'une cellule CAMS selon le jour."""
    config = JOURS_CONFIG[jour]
    
    if config["source"] == "current":
        return cell.get("current", {}).get(pollutant)
    
    hourly = cell.get("hourly", {})
    times = hourly.get("time", [])
    values = hourly.get(pollutant, [])
    
    if not times or not values:
        return None
    
    target_date = (datetime.now() + timedelta(days=config["offset"])).strftime("%Y-%m-%d")
    day_values = [v for t, v in zip(times, values) if t.startswith(target_date) and v is not None]
    
    return max(day_values) if day_values else None


def prepare_source_points(cells_data, pollutant, jour):
    """Prepare les points sources pour l'interpolation."""
    lons, lats, values = [], [], []
    
    for cell in cells_data:
        lat = cell.get("latitude")
        lon = cell.get("longitude")
        value = get_value_for_jour(cell, pollutant, jour)
        
        if lat is not None and lon is not None and value is not None:
            lons.append(lon)
            lats.append(lat)
            values.append(value)
    
    return (
        np.array(lons, dtype=np.float64),
        np.array(lats, dtype=np.float64),
        np.array(values, dtype=np.float64)
    )

# ============================================================================
# 🆕 INTERPOLATION SUR GRILLE RECTANGULAIRE + MASQUE
# ============================================================================

def interpolate_on_grid(source_lons, source_lats, source_values, method="cubic"):
    """
    Interpole les valeurs sources sur une grille rectangulaire.
    Retourne une matrice 2D de shape (GRID_HEIGHT, GRID_WIDTH).
    """
    log(f"Interpolation {method} sur grille {GRID_WIDTH}x{GRID_HEIGHT}...")
    start = time.time()
    
    # Creer la grille rectangulaire
    grid_lons = np.linspace(LON_MIN, LON_MAX, GRID_WIDTH)
    grid_lats = np.linspace(LAT_MIN, LAT_MAX, GRID_HEIGHT)
    grid_lon_mesh, grid_lat_mesh = np.meshgrid(grid_lons, grid_lats)
    
    # Points sources
    points_source = np.column_stack((source_lons, source_lats))
    
    # Interpolation
    if method == "rbf":
        rbf = RBFInterpolator(points_source, source_values, kernel="cubic")
        target_pts = np.column_stack((grid_lon_mesh.ravel(), grid_lat_mesh.ravel()))
        interpolated = rbf(target_pts).reshape(grid_lat_mesh.shape)
    else:
        interpolated = griddata(
            points_source,
            source_values,
            (grid_lon_mesh, grid_lat_mesh),
            method=method,
            fill_value=np.nan
        )
    
    # Remplacer NaN par moyenne (pour les bords)
    mean_val = np.nanmean(interpolated)
    interpolated = np.nan_to_num(interpolated, nan=mean_val)
    interpolated = np.clip(interpolated, 0, None)
    
    elapsed = time.time() - start
    log(f"Interpolation: {elapsed:.2f}s", "OK")
    
    return interpolated, grid_lons, grid_lats


def apply_guyane_mask(matrix, grid_lons, grid_lats, prepared_polygon):
    """
    Applique le masque Guyane : cellules hors polygone = None.
    
    Args:
        matrix: matrice 2D de valeurs (height x width)
        grid_lons: 1D array des longitudes
        grid_lats: 1D array des latitudes
        prepared_polygon: shapely.prepared.PreparedGeometry
    
    Returns:
        Liste de listes (height x width) avec None pour les cellules hors Guyane
    """
    log("Application du masque Guyane...")
    start = time.time()
    
    height, width = matrix.shape
    masked = []
    nb_inside = 0
    nb_outside = 0
    
    for j in range(height):
        row = []
        for i in range(width):
            lon = grid_lons[i]
            lat = grid_lats[j]
            
            if prepared_polygon.contains(Point(lon, lat)):
                row.append(round(float(matrix[j][i]), 2))
                nb_inside += 1
            else:
                row.append(None)
                nb_outside += 1
        masked.append(row)
    
    elapsed = time.time() - start
    pct_inside = 100 * nb_inside / (nb_inside + nb_outside)
    log(f"Masque applique en {elapsed:.2f}s : {nb_inside} dans / {nb_outside} hors ({pct_inside:.0f}% Guyane)", "OK")
    
    return masked


# ============================================================================
# PIN STATIONS — Écrase les cellules proches des stations avec valeurs exactes
# ============================================================================

# Stations Atmo Guyane (coordonnées identiques à config.php)
STATIONS = [
    {"nom": "Cayenne",           "lat": 4.9333,  "lon": -52.3333},
    {"nom": "Saint-Laurent",     "lat": 5.5016,  "lon": -54.0302},
    {"nom": "Kourou",            "lat": 5.1614,  "lon": -52.6496},
    {"nom": "Matoury",           "lat": 4.8500,  "lon": -52.3333},
    {"nom": "Remire-Montjoly",   "lat": 4.9000,  "lon": -52.2667},
    {"nom": "Macouria",          "lat": 4.9167,  "lon": -52.3667},
    {"nom": "Mana",              "lat": 5.6667,  "lon": -53.7833},
    {"nom": "Maripasoula",       "lat": 3.6500,  "lon": -54.0333},
    {"nom": "Saint-Georges",     "lat": 3.8833,  "lon": -51.8000},
    {"nom": "Roura",             "lat": 4.7333,  "lon": -52.3333},
    {"nom": "Iracoubo",          "lat": 5.4833,  "lon": -53.2167},
    {"nom": "Sinnamary",         "lat": 5.3833,  "lon": -52.9500},
    {"nom": "Camopi",            "lat": 3.1667,  "lon": -52.3167},
    {"nom": "Ouanary",           "lat": 4.2167,  "lon": -51.6667},
    {"nom": "Regina",            "lat": 4.3167,  "lon": -52.1333},
    {"nom": "Saul",              "lat": 3.6167,  "lon": -53.2000},
    {"nom": "Grand-Santi",       "lat": 4.2667,  "lon": -54.3833},
    {"nom": "Papaichton",        "lat": 3.8000,  "lon": -54.1333},
    {"nom": "Awala-Yalimapo",    "lat": 5.7333,  "lon": -53.9167},
    {"nom": "Apatou",            "lat": 5.1500,  "lon": -54.3333},
]


def find_closest_cell_value(station_lat, station_lon, cells_data, pollutant, jour):
    """Trouve la valeur exacte CAMS pour une station depuis dashboard_data."""
    min_dist = float("inf")
    closest_value = None

    for cell in cells_data:
        clat = cell.get("latitude")
        clon = cell.get("longitude")
        if clat is None or clon is None:
            continue
        dist = ((station_lat - clat) ** 2 + (station_lon - clon) ** 2) ** 0.5
        if dist < min_dist:
            min_dist = dist
            value = get_value_for_jour(cell, pollutant, jour)
            if value is not None:
                closest_value = value

    return closest_value


def pin_station_values(masked_matrix, grid_lons, grid_lats, cells_data, pollutant, jour):
    """
    Écrase les cellules de la grille proches des stations avec leurs valeurs
    exactes depuis dashboard_data — garantit cohérence widget ↔ carte.
    Rayon de pinning : 2 cellules autour de chaque station.
    """
    cell_lat_size = (LAT_MAX - LAT_MIN) / (GRID_HEIGHT - 1)
    cell_lon_size = (LON_MAX - LON_MIN) / (GRID_WIDTH  - 1)
    PIN_RADIUS = 2  # cellules autour du centre de la station

    pinned = 0
    for station in STATIONS:
        slat = station["lat"]
        slon = station["lon"]

        # Valeur exacte de la cellule CAMS la plus proche
        exact_value = find_closest_cell_value(slat, slon, cells_data, pollutant, jour)
        if exact_value is None:
            continue

        # Indice de la cellule de grille la plus proche
        col = int(round((slon - LON_MIN) / cell_lon_size))
        row = int(round((slat - LAT_MIN) / cell_lat_size))

        # Écraser dans un rayon de PIN_RADIUS cellules
        for dr in range(-PIN_RADIUS, PIN_RADIUS + 1):
            for dc in range(-PIN_RADIUS, PIN_RADIUS + 1):
                r = row + dr
                c = col + dc
                if 0 <= r < GRID_HEIGHT and 0 <= c < GRID_WIDTH:
                    if masked_matrix[r][c] is not None:  # seulement dans le masque Guyane
                        masked_matrix[r][c] = round(float(exact_value), 2)
                        pinned += 1

    log(f"Pinning stations: {pinned} cellules ecrasees avec valeurs exactes", "OK")
    return masked_matrix

# ============================================================================
# SAUVEGARDE
# ============================================================================

def save_matrix_json(masked_matrix, raw_matrix, pollutant, jour):
    """Sauvegarde la matrice masquee au format JSON compact."""
    os.makedirs(OUTPUT_DIR, exist_ok=True)
    
    # Stats sur les valeurs valides (dans la Guyane)
    valid_values = [v for row in masked_matrix for v in row if v is not None]
    
    if valid_values:
        stats = {
            "min": round(float(min(valid_values)), 2),
            "max": round(float(max(valid_values)), 2),
            "avg": round(float(sum(valid_values) / len(valid_values)), 2),
            "nb_valid_cells": len(valid_values),
            "nb_masked_cells": GRID_WIDTH * GRID_HEIGHT - len(valid_values)
        }
    else:
        stats = {"min": 0, "max": 0, "avg": 0, "nb_valid_cells": 0, "nb_masked_cells": 0}
    
    output = {
        "type": "Matrix",
        "generated_at": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        "pollutant": pollutant,
        "jour": jour,
        "source": "dashboard_data.json (CAMS Global)",
        "bbox": {
            "lat_min": LAT_MIN,
            "lat_max": LAT_MAX,
            "lon_min": LON_MIN,
            "lon_max": LON_MAX
        },
        "resolution": {
            "width": GRID_WIDTH,
            "height": GRID_HEIGHT
        },
        "stats": stats,
        "values": masked_matrix
    }
    
    filename = f"heatmap_{pollutant}_{jour}.json"
    filepath = os.path.join(OUTPUT_DIR, filename)
    
    try:
        with open(filepath, "w", encoding="utf-8") as f:
            json.dump(output, f, ensure_ascii=False, separators=(",", ":"))
        
        file_size = os.path.getsize(filepath) / 1024
        log(f"{filename}: {file_size:.0f} Ko ({stats['nb_valid_cells']} cellules Guyane)", "OK")
        return True
    except IOError as e:
        log(f"Erreur sauvegarde: {e}", "ERROR")
        return False

# ============================================================================
# MAIN
# ============================================================================

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--test", action="store_true", help="Mode test: 1 polluant x 1 jour")
    parser.add_argument("--method", default="cubic", choices=["cubic", "linear", "rbf"])
    args = parser.parse_args()
    
    global INTERP_METHOD
    INTERP_METHOD = args.method
    
    print("=" * 60)
    print("  Generateur de heatmaps MATRICE - Guyane")
    print(f"  {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}")
    print(f"  Methode: {INTERP_METHOD}")
    print(f"  Resolution: {GRID_WIDTH} x {GRID_HEIGHT}")
    print(f"  Source: dashboard_data.json + masque Guyane")
    print("=" * 60)
    
    pollutants = ["european_aqi"] if args.test else POLLUTANTS
    jours = ["j"] if args.test else list(JOURS_CONFIG.keys())
    
    # Etape 1: Charger donnees CAMS
    cams_data = load_dashboard_data()
    if cams_data is None:
        log("ARRET", "ERROR")
        sys.exit(1)
    
    # Etape 2: Charger masque Guyane
    guyane_polygon = load_guyane_polygon()
    if guyane_polygon is None:
        log("ARRET - masque indisponible", "ERROR")
        sys.exit(1)
    
    # Etape 3: Boucle principale
    total_start = time.time()
    files_created = 0
    total_tasks = len(pollutants) * len(jours)
    task_num = 0
    
    for pollutant in pollutants:
        log(f"\n{'-' * 50}")
        log(f"Traitement: {pollutant.upper()}")
        
        for jour in jours:
            task_num += 1
            jour_label = JOURS_CONFIG[jour]["label"]
            log(f"[{task_num}/{total_tasks}] {pollutant} - {jour_label}")
            
            src_lons, src_lats, src_vals = prepare_source_points(cams_data, pollutant, jour)
            
            if len(src_vals) < 3:
                log(f"Pas assez de donnees ({len(src_vals)} pts)", "WARN")
                continue
            
            log(f"Sources: {len(src_vals)} points CAMS")
            
            # Interpolation sur grille rectangulaire
            matrix, grid_lons, grid_lats = interpolate_on_grid(
                src_lons, src_lats, src_vals,
                method=INTERP_METHOD
            )
            
            # Application du masque Guyane
            masked = apply_guyane_mask(matrix, grid_lons, grid_lats, guyane_polygon)

            # Pinning stations — valeurs exactes CAMS sur les cellules stations
            masked = pin_station_values(masked, grid_lons, grid_lats, cams_data, pollutant, jour)

            # Sauvegarde
            if save_matrix_json(masked, matrix, pollutant, jour):
                files_created += 1
    
    elapsed = time.time() - total_start
    print("\n" + "=" * 60)
    log(f"TERMINE: {files_created}/{total_tasks} fichiers en {elapsed:.1f}s", "OK")
    print("=" * 60)


if __name__ == "__main__":
    main()