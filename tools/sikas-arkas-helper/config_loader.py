"""Pengelola konfigurasi lokal & auto-load sikas-helper.json tanpa pernah menyimpan PIN."""

from __future__ import annotations

import json
import os
import sys
from pathlib import Path
from typing import Any

SENSITIVE_KEYS = frozenset({"pin", "sync_token", "token", "x-arkas-sync-pin", "x-arkas-sync-token"})

APP_VERSION = "2.1.0"

DEFAULT_SETTINGS: dict[str, Any] = {
    "always_on_top": True,
    "typing_speed": "normal",
    "window_geometry": "400x700",
    "last_server_url": "",
    "auto_advance_next": True,
}

ALLOWED_SETTING_KEYS = frozenset(DEFAULT_SETTINGS.keys())


def get_app_dir() -> Path:
    """Mengembalikan direktori executable (PyInstaller) atau direktori source saat development."""
    if getattr(sys, "frozen", False):
        return Path(sys.executable).resolve().parent
    return Path(__file__).resolve().parent


def get_asset_path(relative_path: str) -> Path:
    """Mengembalikan jalur aset terbundel (ikon, dll.) baik di mode PyInstaller maupun source."""
    if getattr(sys, "frozen", False) and hasattr(sys, "_MEIPASS"):
        return Path(sys._MEIPASS) / "assets" / relative_path
    return Path(__file__).resolve().parent / "assets" / relative_path


def get_data_dir(override: Path | None = None) -> Path:
    """Direktori data lokal aplikasi (%LOCALAPPDATA%\\SIKAS-ARKAS-Helper)."""
    if override is not None:
        base = Path(override)
    else:
        local_app_data = os.environ.get("LOCALAPPDATA")
        if local_app_data:
            base = Path(local_app_data) / "SIKAS-ARKAS-Helper"
        else:
            base = Path.home() / ".sikas-arkas-helper"
    base.mkdir(parents=True, exist_ok=True)
    return base


def get_logs_dir(data_dir: Path | None = None) -> Path:
    logs_dir = get_data_dir(data_dir) / "logs"
    logs_dir.mkdir(parents=True, exist_ok=True)
    return logs_dir


def load_helper_config(search_dirs: list[Path] | None = None) -> dict[str, str | None]:
    """Mencari dan memuat sikas-helper.json. Secara eksplisit mengabaikan field PIN."""
    candidates = search_dirs if search_dirs is not None else [get_app_dir(), Path.cwd()]
    seen: set[Path] = set()

    for directory in candidates:
        resolved_dir = Path(directory).resolve()
        if resolved_dir in seen:
            continue
        seen.add(resolved_dir)

        cfg_path = resolved_dir / "sikas-helper.json"
        if not cfg_path.is_file():
            continue

        try:
            raw = json.loads(cfg_path.read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError):
            continue

        if not isinstance(raw, dict):
            continue

        server_url = str(raw.get("server_url") or "").strip().rstrip("/")
        sync_token = str(raw.get("sync_token") or "").strip()
        generated_at_raw = raw.get("generated_at")
        generated_at = str(generated_at_raw).strip() if generated_at_raw else None

        return {
            "server_url": server_url,
            "sync_token": sync_token,
            "generated_at": generated_at,
            "source_path": str(cfg_path),
        }

    return {
        "server_url": "",
        "sync_token": "",
        "generated_at": None,
        "source_path": None,
    }


def _strip_sensitive(data: dict[str, Any]) -> dict[str, Any]:
    cleaned: dict[str, Any] = {}
    for key, value in data.items():
        if key.lower() in SENSITIVE_KEYS:
            continue
        if key in ALLOWED_SETTING_KEYS:
            cleaned[key] = value
    return cleaned


def load_settings(data_dir: Path | None = None) -> dict[str, Any]:
    """Memuat preferensi non-rahasia pengguna dari settings.json."""
    settings = dict(DEFAULT_SETTINGS)
    path = get_data_dir(data_dir) / "settings.json"
    if not path.is_file():
        return settings

    try:
        raw = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return settings

    if isinstance(raw, dict):
        settings.update(_strip_sensitive(raw))

    if settings.get("typing_speed") not in ("normal", "slow"):
        settings["typing_speed"] = "normal"

    settings["always_on_top"] = bool(settings.get("always_on_top", True))
    settings["last_server_url"] = str(settings.get("last_server_url") or "").strip().rstrip("/")
    settings["window_geometry"] = str(settings.get("window_geometry") or "400x700")
    return settings


def save_settings(settings: dict[str, Any], data_dir: Path | None = None) -> Path:
    """Menyimpan hanya preferensi non-rahasia ke settings.json (PIN & token selalu dibuang)."""
    target_dir = get_data_dir(data_dir)
    path = target_dir / "settings.json"
    tmp_path = target_dir / "settings.json.tmp"

    merged = dict(DEFAULT_SETTINGS)
    merged.update(_strip_sensitive(settings))

    tmp_path.write_text(json.dumps(merged, indent=2, ensure_ascii=False), encoding="utf-8")
    tmp_path.replace(path)
    return path
