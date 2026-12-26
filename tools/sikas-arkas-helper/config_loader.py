"""Pengelola konfigurasi lokal & auto-load sikas-helper.json tanpa pernah menyimpan PIN."""

from __future__ import annotations

import ctypes
import ctypes.wintypes
import json
import os
import sys
from pathlib import Path
from typing import Any

SENSITIVE_KEYS = frozenset({"pin", "sync_token", "token", "x-arkas-sync-pin", "x-arkas-sync-token"})

APP_VERSION = "2.3.1"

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


# ─────────────────── WINDOWS DPAPI ENCRYPTED TOKEN STORAGE ───────────────────

class _DataBlob(ctypes.Structure):
    _fields_ = [
        ("cbData", ctypes.wintypes.DWORD),
        ("pbData", ctypes.POINTER(ctypes.c_char)),
    ]


def _dpapi_available() -> bool:
    return sys.platform == "win32" and hasattr(ctypes, "windll")


def dpapi_protect(data: bytes) -> bytes:
    """Mengenkripsi byte menggunakan Windows DPAPI (terikat ke akun login Windows pengguna saat ini)."""
    if not _dpapi_available():
        raise OSError("Windows DPAPI hanya tersedia di Windows.")

    buf = ctypes.create_string_buffer(data, len(data))
    in_blob = _DataBlob(len(data), ctypes.cast(buf, ctypes.POINTER(ctypes.c_char)))
    out_blob = _DataBlob()

    ok = ctypes.windll.crypt32.CryptProtectData(
        ctypes.byref(in_blob),
        "SIKAS-ARKAS-Helper Token",
        None,
        None,
        None,
        0,
        ctypes.byref(out_blob),
    )
    if not ok:
        raise OSError("CryptProtectData gagal mengenkripsi token.")

    try:
        return ctypes.string_at(out_blob.pbData, out_blob.cbData)
    finally:
        ctypes.windll.kernel32.LocalFree(out_blob.pbData)


def dpapi_unprotect(blob: bytes) -> bytes:
    """Mendekripsi byte hasil Windows DPAPI (hanya bisa dibaca oleh akun Windows yang sama)."""
    if not _dpapi_available():
        raise OSError("Windows DPAPI hanya tersedia di Windows.")

    buf = ctypes.create_string_buffer(blob, len(blob))
    in_blob = _DataBlob(len(blob), ctypes.cast(buf, ctypes.POINTER(ctypes.c_char)))
    out_blob = _DataBlob()

    ok = ctypes.windll.crypt32.CryptUnprotectData(
        ctypes.byref(in_blob),
        None,
        None,
        None,
        None,
        0,
        ctypes.byref(out_blob),
    )
    if not ok:
        raise OSError("CryptUnprotectData gagal mendekripsi token.")

    try:
        return ctypes.string_at(out_blob.pbData, out_blob.cbData)
    finally:
        ctypes.windll.kernel32.LocalFree(out_blob.pbData)


def _dpapi_token_path(data_dir: Path | None = None) -> Path:
    return get_data_dir(data_dir) / "token.dpapi"


def save_dpapi_token(token: str, data_dir: Path | None = None) -> bool:
    """Menyimpan sync_token terenkripsi via Windows DPAPI ke token.dpapi (PIN tidak pernah disimpan)."""
    clean = str(token or "").strip()
    if not clean or not _dpapi_available():
        return False
    try:
        encrypted = dpapi_protect(clean.encode("utf-8"))
        target = _dpapi_token_path(data_dir)
        tmp = target.with_suffix(".dpapi.tmp")
        tmp.write_bytes(encrypted)
        tmp.replace(target)
        return True
    except OSError:
        return False


def load_dpapi_token(data_dir: Path | None = None) -> str:
    """Memuat & mendekripsi sync_token dari token.dpapi. Mengembalikan '' jika tidak ada/rusak/non-Windows."""
    if not _dpapi_available():
        return ""
    target = _dpapi_token_path(data_dir)
    if not target.is_file():
        return ""
    try:
        raw = target.read_bytes()
        if not raw:
            return ""
        return dpapi_unprotect(raw).decode("utf-8").strip()
    except (OSError, UnicodeDecodeError):
        return ""


def clear_dpapi_token(data_dir: Path | None = None) -> None:
    """Menghapus token.dpapi tersimpan (dipanggil saat ganti token atau token dicabut di server)."""
    target = _dpapi_token_path(data_dir)
    try:
        if target.is_file():
            target.unlink()
    except OSError:
        pass
