#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Script d'interpolation qualité de l'air pour la Guyane française.
Génère des heatmaps GeoJSON pré-calculées à partir des données CAMS Open-Meteo.
"""

import requests
import json
import numpy as np
from scipy.interpolate import griddata, RBFInterpolator
import os
import sys
import argparse
from datetime import datetime, timedelta
import time

# ============================================================================
# CONFIGURATION
# ============================================================================

# Chemins (Windows compatibles)
GRID_PATH = r"C:\Program Files\Ampps\www\Atmo_2026\assets\geojson\grid_guyane.json"
OUTPUT_DIR = r"C:\Program Files\Ampps\www\Atmo_2026\cache"

# API Open-Meteo
API_URL = "https://air-quality-api.open-meteo.com/v1/air-quality"
BBOX = "1.9,-54.7,6.1,-51.4"

# Paramètres
FORECAST_DAYS = 4
PAST_DAYS = 2

# Polluants à traiter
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
    prefix = {"INFO": "i", "OK": "OK", "WARN": "!", "ERROR": "X", "STEP": ">"}
    icon = prefix.get(level, "i")
    print(f"[{now}] [{icon}] {msg}")

# ============================================================================
# FONCTIONS
# ============================================================================

def fetch_cams_data():
    """Récupère les données CAMS depuis l'API Open-Meteo avec bounding_box."""
    params = {
        "latitude": 4.0,
        "longitude": -53.0,
        "current": ",".join(POLLUTANTS),
        "hourly": ",".join(POLLUTANTS),
        "timezone": "America/Cayenne",
        "domains": "cams_global",
        "forecast_days": FORECAST_DAYS,
        "past_days": PAST_DAYS,
        "bounding_box": BBOX
    }
    
    log("Appel API Open-Meteo CAMS...")
    start = time.time()
    
    try:
        response = requests.get(API_URL, params=params, timeout=60)
        response.raise_for_status()
        data = response.json()
        elapsed = time.time() - start
        log(f"API repondue en {elapsed:.1f}s - {len(data)} cellules recues")
        return data
    except requests.exceptions.RequestException as e:
        log(f"Erreur API: {e}", "ERROR")
        return None


def load_target_grid():
    """Charge la grille fine de la Guyane depuis le GeoJSON."""
    log(f"Chargement grille: {GRID_PATH}")
    
    try:
        with open(GRID_PATH, "r", encoding="utf-8") as f:
            grid_data = json.load(f)
        
        points = grid_data["points"]
        lats = np.array([p["lat"] for p in points], dtype=np.float64)
        lons = np.array([p["lon"] for p in points], dtype=np.float64)
        
        log(f"Grille chargee: {len(points):,} points")
        return points, lats, lons
    except (FileNotFoundError, json.JSONDecodeError, KeyError) as e:
        log(f"Erreur chargement grille: {e}", "ERROR")
        return None, None, None


def generateGuyaneGrid(resolution=50):
    """
    Génère une grille de points pour la Guyane si grid_guyane.json n'existe pas.
    """
    log(f"Generation grille interne (resolution {resolution})...")
    
    latMin = 2.0
    latMax = 5.8
    lonMin = -54.6
    lonMax = -51.6
    
    grid = []
    latStep = (latMax - latMin) / resolution
    lonStep = (lonMax - lonMin) / resolution
    
    for i in range(resolution + 1):
        for j in range(resolution + 1):
            lat = latMin + (i * latStep)
            lon = lonMin + (j * lonStep)
            grid.append({"lat": lat, "lon": lon})
    
    log(f"Grille generee: {len(grid):,} points")
    return grid


def get_value_for_jour(cell, pollutant, jour):
    """Extrait la valeur d'une cellule CAMS selon le jour demandé."""
    config = JOURS_CONFIG[jour]
    
    if config["source"] == "current":
        current = cell.get("current", {})
        return current.get(pollutant)
    
    else:
        hourly = cell.get("hourly", {})
        times = hourly.get("time", [])
        values = hourly.get(pollutant, [])
        
        if not times or not values:
            return None
        
        target_date = (datetime.now() + timedelta(days=config["offset"])).strftime("%Y-%m-%d")
        
        day_values = []
        for t, v in zip(times, values):
            if t.startswith(target_date) and v is not None:
                day_values.append(v)
        
        return max(day_values) if day_values else None


def prepare_source_points(cells_data, pollutant, jour):
    """Prépare les points sources pour l'interpolation."""
    source_lons = []
    source_lats = []
    source_values = []
    
    for cell in cells_data:
        lat = cell.get("latitude")
        lon = cell.get("longitude")
        value = get_value_for_jour(cell, pollutant, jour)
        
        if lat is not None and lon is not None and value is not None:
            source_lons.append(lon)
            source_lats.append(lat)
            source_values.append(value)
    
    return (
        np.array(source_lons, dtype=np.float64),
        np.array(source_lats, dtype=np.float64),
        np.array(source_values, dtype=np.float64)
    )


def interpolate_grid(source_lons, source_lats, source_values, target_lons, target_lats, method="cubic"):
    """Interpole les valeurs sources sur la grille cible."""
    log(f"Interpolation {method} sur {len(target_lons):,} points...")
    start = time.time()
    
    points_source = np.column_stack((source_lons, source_lats))
    points_target = np.column_stack((target_lons, target_lats))
    
    if method == "rbf":
        rbf = RBFInterpolator(points_source, source_values, kernel="cubic")
        interpolated = rbf(points_target)
    else:
        interpolated = griddata(
            points_source,
            source_values,
            points_target,
            method=method,
            fill_value=np.nan
        )
    
    mean_val = np.nanmean(interpolated)
    interpolated = np.nan_to_num(interpolated, nan=mean_val)
    interpolated = np.clip(interpolated, 0, None)
    
    elapsed = time.time() - start
    log(f"Interpolation terminee en {elapsed:.2f}s")
    
    return interpolated


def save_geojson(target_points, interpolated_values, pollutant, jour):
    """Sauvegarde les données interpolées en GeoJSON."""
    os.makedirs(OUTPUT_DIR, exist_ok=True)
    
    features = []
    
    # Option: ne garder qu'un point sur 4 pour réduire la taille
    # Décommente la ligne suivante si fichiers trop gros:
    # step = 4
    step = 1
    
    for i in range(0, len(target_points), step):
        point = target_points[i]
        value = interpolated_values[i]
        
        features.append({
            "type": "Feature",
            "geometry": {
                "type": "Point",
                "coordinates": [point["lon"], point["lat"]]
            },
            "properties": {
                "value": round(float(value), 2)
            }
        })
    
    stats = {
        "min": round(float(np.min(interpolated_values)), 2),
        "max": round(float(np.max(interpolated_values)), 2),
        "avg": round(float(np.mean(interpolated_values)), 2),
        "nb_points": len(features)
    }
    
    geojson = {
        "type": "FeatureCollection",
        "generated_at": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        "pollutant": pollutant,
        "jour": jour,
        "stats": stats,
        "features": features
    }
    
    filename = f"heatmap_{pollutant}_{jour}.json"
    filepath = os.path.join(OUTPUT_DIR, filename)
    
    try:
        with open(filepath, "w", encoding="utf-8") as f:
            json.dump(geojson, f, ensure_ascii=False, separators=(",", ":"))
        
        file_size = os.path.getsize(filepath) / 1024
        log(f"Sauvegarde: {filename} ({file_size:.0f} Ko, {len(features):,} points)", "OK")
        return True
    except IOError as e:
        log(f"Erreur sauvegarde {filename}: {e}", "ERROR")
        return False


def main():
    parser = argparse.ArgumentParser(description="Genere les heatmaps de pollution pour la Guyane")
    parser.add_argument("--test", action="store_true", help="Mode test: 1 polluant x 1 jour")
    parser.add_argument("--method", default="cubic", choices=["cubic", "linear", "rbf"],
                        help="Methode d'interpolation (defaut: cubic)")
    args = parser.parse_args()
    
    global INTERP_METHOD
    INTERP_METHOD = args.method
    
    print("=" * 60)
    print("  Generateur de heatmaps - Qualite de l'air Guyane")
    print(f"  {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}")
    print(f"  Methode: {INTERP_METHOD}")
    print("=" * 60)
    
    pollutants_to_process = ["european_aqi"] if args.test else POLLUTANTS
    jours_to_process = ["j"] if args.test else list(JOURS_CONFIG.keys())
    
    log(f"Mode: {'TEST' if args.test else 'COMPLET'}")
    log(f"Polluants: {len(pollutants_to_process)}, Jours: {len(jours_to_process)}")
    
    # Étape 1: Récupérer données API
    cams_data = fetch_cams_data()
    if cams_data is None:
        log("Arret - impossible de recuperer les donnees CAMS", "ERROR")
        sys.exit(1)
    
    # Étape 2: Charger grille cible
    target_points, target_lats, target_lons = load_target_grid()
    
    # Si pas de grille fichier, générer une grille interne
    if target_points is None:
        log("Grille fichier introuvable, generation grille interne...")
        grid_points = generateGuyaneGrid(resolution=50)
        target_points = grid_points
        target_lats = np.array([p["lat"] for p in grid_points], dtype=np.float64)
        target_lons = np.array([p["lon"] for p in grid_points], dtype=np.float64)
    
    # Étape 3: Boucle principale
    total_start = time.time()
    files_created = 0
    total_tasks = len(pollutants_to_process) * len(jours_to_process)
    task_num = 0
    
    for pollutant in pollutants_to_process:
        log(f"\n{'-' * 50}")
        log(f"Traitement: {pollutant.upper()}")
        
        for jour in jours_to_process:
            task_num += 1
            jour_label = JOURS_CONFIG[jour]["label"]
            log(f"[{task_num}/{total_tasks}] {pollutant} - {jour_label} ({jour})")
            
            src_lons, src_lats, src_vals = prepare_source_points(cams_data, pollutant, jour)
            
            if len(src_vals) < 3:
                log(f"Pas assez de donnees ({len(src_vals)} points), ignore", "WARN")
                continue
            
            log(f"Sources: {len(src_vals)} points CAMS")
            
            interpolated = interpolate_grid(
                src_lons, src_lats, src_vals,
                target_lons, target_lats,
                method=INTERP_METHOD
            )
            
            if save_geojson(target_points, interpolated, pollutant, jour):
                files_created += 1
    
    total_elapsed = time.time() - total_start
    print("\n" + "=" * 60)
    log(f"TERMINE - {files_created}/{total_tasks} fichiers crees")
    log(f"Temps total: {total_elapsed:.1f}s ({total_elapsed/60:.1f} min)")
    log(f"Dossier: {OUTPUT_DIR}")
    print("=" * 60)


if __name__ == "__main__":
    main()