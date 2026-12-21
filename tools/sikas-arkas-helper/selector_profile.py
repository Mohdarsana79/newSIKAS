"""Loader & sinkronisasi profil selector UI ARKAS 4 dengan fallback lokal aman."""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path
from typing import Any

from config_loader import get_data_dir

REQUIRED_PROFILE_KEYS = frozenset(
    {
        "profile_version",
        "arkas_version",
        "window",
        "form_guard",
        "forbidden_button_labels",
        "selectors",
        "timings_ms",
    }
)


def parse_semver(version: str | None) -> tuple[int, ...]:
    """Mengubah string versi seperti '1.2.3' menjadi tuple integer (1, 2, 3)."""
    if not version:
        return (0, 0, 0)
    parts = re.findall(r"\d+", str(version))
    if not parts:
        return (0, 0, 0)
    return tuple(int(p) for p in parts[:4])


def validate_profile(data: object) -> bool:
    if not isinstance(data, dict):
        return False
    if not REQUIRED_PROFILE_KEYS.issubset(data.keys()):
        return False
    if not isinstance(data.get("selectors"), dict):
        return False
    if not isinstance(data.get("forbidden_button_labels"), list):
        return False
    if not isinstance(data.get("timings_ms"), dict):
        return False
    return True


def _sanitize_version(version: str) -> str:
    raw = (version or "").strip()
    if not raw or ".." in raw or "/" in raw or "\\" in raw:
        return "4.3.3"
    cleaned = re.sub(r"[^A-Za-z0-9._-]", "", raw).strip(".")
    if not cleaned or ".." in cleaned:
        return "4.3.3"
    return cleaned


def _bundled_profiles_dir(base_dir: Path | None = None) -> Path:
    if base_dir is not None:
        return Path(base_dir) / "profiles"
    if getattr(sys, "frozen", False) and hasattr(sys, "_MEIPASS"):
        return Path(sys._MEIPASS) / "profiles"
    return Path(__file__).resolve().parent / "profiles"


def load_bundled_profile(arkas_version: str = "4.3.3", base_dir: Path | None = None) -> dict[str, Any]:
    ver = _sanitize_version(arkas_version)
    profiles_dir = _bundled_profiles_dir(base_dir)
    candidates = [profiles_dir / f"arkas-{ver}.json", profiles_dir / "arkas-4.3.3.json"]

    for path in candidates:
        if path.is_file():
            data = json.loads(path.read_text(encoding="utf-8"))
            if validate_profile(data):
                return data

    raise FileNotFoundError(f"Profil bawaan ARKAS tidak ditemukan di {profiles_dir}.")


def _cache_profile_path(arkas_version: str = "4.3.3", data_dir: Path | None = None) -> Path:
    ver = _sanitize_version(arkas_version)
    profiles_dir = get_data_dir(data_dir) / "profiles"
    profiles_dir.mkdir(parents=True, exist_ok=True)
    return profiles_dir / f"arkas-{ver}.json"


def load_effective_profile(
    api_client: Any | None = None,
    arkas_version: str = "4.3.3",
    data_dir: Path | None = None,
    base_dir: Path | None = None,
) -> tuple[dict[str, Any], str]:
    """
    Memilih profil selector paling baru antara bundled, cache lokal, dan server SIKAS.

    Mengembalikan tuple `(profile_dict, source)` dengan source: 'server' | 'cache' | 'bundled'.
    """
    profile = load_bundled_profile(arkas_version=arkas_version, base_dir=base_dir)
    source = "bundled"

    cache_path = _cache_profile_path(arkas_version=arkas_version, data_dir=data_dir)
    if cache_path.is_file():
        try:
            cached = json.loads(cache_path.read_text(encoding="utf-8"))
            if validate_profile(cached) and parse_semver(cached.get("profile_version")) >= parse_semver(
                profile.get("profile_version")
            ):
                profile = cached
                source = "cache"
        except (OSError, json.JSONDecodeError):
            pass

    if api_client is not None:
        try:
            remote = api_client.get_profile(arkas_version=arkas_version)
            if validate_profile(remote) and parse_semver(remote.get("profile_version")) >= parse_semver(
                profile.get("profile_version")
            ):
                tmp_path = cache_path.with_suffix(".json.tmp")
                tmp_path.write_text(json.dumps(remote, indent=2, ensure_ascii=False), encoding="utf-8")
                tmp_path.replace(cache_path)
                return remote, "server"
        except Exception:
            # Fallback aman ke cache/bundled jika server tidak terjangkau atau profil belum valid.
            pass

    return profile, source
