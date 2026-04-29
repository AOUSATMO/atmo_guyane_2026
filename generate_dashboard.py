#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Génère cache/dashboard_data.json à partir de l'API CAMS Open-Meteo.
Source unique de vérité pour TOUT le dashboard Atmo Guyane.
À exécuter toutes les heures via tâche planifiée Windows.
"""

import requests
import json
import os
import sys
from datetime import datetime
import time

# ============================================================================
# CONFIGURATION
# ============================================================================

OUTPUT_FILE = r"C:\Program Files\Ampps\www\Atmo_2026\cache\dashboard_data.json"

API_URL = "https://air-quality-api.open-meteo.com/v1/air-quality"
BBOX = "1.9,-54.7,6.1,-51.4"

# Polluants récupérés
CURRENT_VARS = [
    "european_aqi", "pm10", "pm2_5", "nitrogen_dioxide",
    "ozone", "sulphur_dioxide", "carbon_monoxide", "dust"
]
HOURLY_VARS = [
    "european_aqi", "pm10", "pm2_5", "nitrogen_dioxide", "ozone"
]

PAST_DAYS = 2
FORECAST_DAYS = 4

# ============================================================================
# LOGGING
# ============================================================================

def log(msg, level="INFO"):
    now = datetime.now().strftime("%H:%M:%S")
    icons = {"INFO": "i", "OK": "OK", "WARN": "!", "ERROR": "X"}
    print(f"[{now}] [{icons.get(level, 'i')}] {msg}")

# ============================================================================
# RECUPERATION DONNEES
# ============================================================================

def fetch_cams_data():
    """Appelle l'API Open-Meteo CAMS avec bounding_box pour la Guyane."""
    params = {
        "latitude": 4.0,
        "longitude": -53.0,
        "current": ",".join(CURRENT_VARS),
        "hourly": ",".join(HOURLY_VARS),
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
        log(f"API repondue en {elapsed:.1f}s - {len(data)} cellules", "OK")
        return data
    except requests.exceptions.RequestException as e:
        log(f"Erreur API: {e}", "ERROR")
        return None


def build_dashboard_json(cams_data):
    """Construit le JSON final propre et utilisable par PHP."""
    cells = []
    
    for cell in cams_data:
        lat = cell.get("latitude")
        lon = cell.get("longitude")
        
        # On ignore les cellules sans coordonnees ou sans current
        if lat is None or lon is None:
            continue
        if "current" not in cell:
            continue
        
        cells.append({
            "latitude": lat,
            "longitude": lon,
            "current": cell.get("current", {}),
            "hourly": cell.get("hourly", {})
        })
    
    return {
        "generated_at": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        "generated_timestamp": int(time.time()),
        "expires_at": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),  # 1h apres
        "source": "Open-Meteo CAMS Global",
        "bbox": BBOX,
        "nb_cells": len(cells),
        "current_vars": CURRENT_VARS,
        "hourly_vars": HOURLY_VARS,
        "cells": cells
    }


def save_json(data, filepath):
    """Sauvegarde atomique : ecrit dans .tmp puis remplace."""
    os.makedirs(os.path.dirname(filepath), exist_ok=True)
    
    tmp_path = filepath + ".tmp"
    
    try:
        with open(tmp_path, "w", encoding="utf-8") as f:
            json.dump(data, f, ensure_ascii=False, separators=(",", ":"))
        
        # Remplacement atomique (sur Windows on doit supprimer d'abord)
        if os.path.exists(filepath):
            os.remove(filepath)
        os.rename(tmp_path, filepath)
        
        size_kb = os.path.getsize(filepath) / 1024
        log(f"Sauvegarde: {os.path.basename(filepath)} ({size_kb:.0f} Ko)", "OK")
        return True
    except IOError as e:
        log(f"Erreur sauvegarde: {e}", "ERROR")
        if os.path.exists(tmp_path):
            os.remove(tmp_path)
        return False


# ============================================================================
# MAIN
# ============================================================================

def main():
    print("=" * 60)
    print("  Generateur dashboard_data.json - Atmo Guyane")
    print(f"  {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}")
    print("=" * 60)
    
    total_start = time.time()
    
    # 1. Recuperer les donnees CAMS
    cams_data = fetch_cams_data()
    if cams_data is None:
        log("ECHEC - impossible de recuperer les donnees", "ERROR")
        sys.exit(1)
    
    # 2. Construire le JSON dashboard
    log("Construction du JSON dashboard...")
    dashboard_json = build_dashboard_json(cams_data)
    log(f"JSON construit: {dashboard_json['nb_cells']} cellules valides", "OK")
    
    # 3. Sauvegarder
    if not save_json(dashboard_json, OUTPUT_FILE):
        log("ECHEC sauvegarde", "ERROR")
        sys.exit(1)
    
    # 4. Resume
    elapsed = time.time() - total_start
    print("\n" + "=" * 60)
    log(f"TERMINE en {elapsed:.1f}s", "OK")
    log(f"Fichier: {OUTPUT_FILE}", "OK")
    print("=" * 60)


if __name__ == "__main__":
    main()