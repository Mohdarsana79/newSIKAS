import json
from pathlib import Path
from unittest.mock import MagicMock

from selector_profile import _sanitize_version, load_bundled_profile, load_effective_profile, validate_profile


def _write_profile(path: Path, version: str) -> dict:
    data = {
        "profile_version": version,
        "arkas_version": "4.3.3",
        "updated_at": "2026-12-21",
        "window": {"title_contains": ["ARKAS"], "process_name_contains": ["arkas"]},
        "form_guard": {"expected_labels": ["Kegiatan", "Uraian"]},
        "forbidden_button_labels": ["Simpan", "Hapus"],
        "selectors": {"uraian_input": {"control_type": "EditControl", "name_contains": ["Uraian"]}},
        "timings_ms": {"normal": {"after_focus": 100}, "slow": {"after_focus": 250}},
    }
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data), encoding="utf-8")
    return data


def test_load_bundled_profile_is_valid() -> None:
    profile = load_bundled_profile("4.3.3")
    assert validate_profile(profile) is True
    assert profile["arkas_version"] == "4.3.3"


def test_load_effective_profile_updates_from_server_and_caches(tmp_path: Path) -> None:
    base_dir = tmp_path / "app"
    data_dir = tmp_path / "data"
    _write_profile(base_dir / "profiles" / "arkas-4.3.3.json", "1.0.0")

    api = MagicMock()
    api.get_profile.return_value = _write_profile(tmp_path / "remote.json", "1.2.0")

    profile, source = load_effective_profile(api_client=api, arkas_version="4.3.3", data_dir=data_dir, base_dir=base_dir)
    assert source == "server"
    assert profile["profile_version"] == "1.2.0"

    # Saat server offline, otomatis fallback ke cache lokal 1.2.0
    api_fail = MagicMock()
    api_fail.get_profile.side_effect = RuntimeError("offline")
    fallback, fallback_source = load_effective_profile(
        api_client=api_fail, arkas_version="4.3.3", data_dir=data_dir, base_dir=base_dir
    )
    assert fallback_source == "cache"
    assert fallback["profile_version"] == "1.2.0"


def test_load_effective_profile_falls_back_to_bundled_when_server_fails(tmp_path: Path) -> None:
    base_dir = tmp_path / "app"
    data_dir = tmp_path / "data"
    _write_profile(base_dir / "profiles" / "arkas-4.3.3.json", "1.0.0")

    api = MagicMock()
    api.get_profile.side_effect = RuntimeError("timeout")

    profile, source = load_effective_profile(api_client=api, arkas_version="4.3.3", data_dir=data_dir, base_dir=base_dir)
    assert source == "bundled"
    assert profile["profile_version"] == "1.0.0"


def test_sanitize_version_rejects_path_traversal() -> None:
    assert _sanitize_version("../../etc/passwd") == "4.3.3"
    assert _sanitize_version("..") == "4.3.3"
    assert _sanitize_version("4.3.3") == "4.3.3"
    assert _sanitize_version("4.4.0-beta") == "4.4.0-beta"
