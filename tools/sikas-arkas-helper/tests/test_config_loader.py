import json
from pathlib import Path

from config_loader import (
    clear_dpapi_token,
    load_dpapi_token,
    load_helper_config,
    load_settings,
    save_dpapi_token,
    save_settings,
)


def test_load_helper_config_autoloads_and_strips_pin(tmp_path: Path) -> None:
    cfg = tmp_path / "sikas-helper.json"
    cfg.write_text(
        json.dumps(
            {
                "server_url": "https://sikas.sekolah.id/",
                "sync_token": "abc123token",
                "generated_at": "2026-12-21T14:00:00+08:00",
                "pin": "999999",
            }
        ),
        encoding="utf-8",
    )

    loaded = load_helper_config(search_dirs=[tmp_path])
    assert loaded["server_url"] == "https://sikas.sekolah.id"
    assert loaded["sync_token"] == "abc123token"
    assert loaded["source_path"] == str(cfg)
    assert "pin" not in loaded


def test_load_helper_config_returns_empty_when_missing(tmp_path: Path) -> None:
    loaded = load_helper_config(search_dirs=[tmp_path])
    assert loaded["server_url"] == ""
    assert loaded["sync_token"] == ""
    assert loaded["source_path"] is None


def test_save_settings_never_persists_pin_or_token(tmp_path: Path) -> None:
    saved_path = save_settings(
        {
            "always_on_top": False,
            "typing_speed": "slow",
            "last_server_url": "http://localhost",
            "auto_advance_next": False,
            "pin": "123456",
            "sync_token": "secret-token",
            "token": "another-secret",
        },
        data_dir=tmp_path,
    )

    raw = json.loads(saved_path.read_text(encoding="utf-8"))
    assert "pin" not in raw
    assert "sync_token" not in raw
    assert "token" not in raw
    assert raw["always_on_top"] is False
    assert raw["typing_speed"] == "slow"
    assert raw["auto_advance_next"] is False

    reloaded = load_settings(data_dir=tmp_path)
    assert reloaded["always_on_top"] is False
    assert reloaded["typing_speed"] == "slow"
    assert reloaded["last_server_url"] == "http://localhost"
    assert reloaded["auto_advance_next"] is False


def test_dpapi_token_round_trip_encrypts_and_clears(tmp_path: Path) -> None:
    import sys

    if sys.platform != "win32":
        return

    secret = "a1b2c3d4e5f6" * 5 + "abcd"
    assert save_dpapi_token(secret, data_dir=tmp_path) is True

    dpapi_file = tmp_path / "token.dpapi"
    assert dpapi_file.is_file()
    raw_bytes = dpapi_file.read_bytes()
    assert secret.encode("utf-8") not in raw_bytes

    loaded = load_dpapi_token(data_dir=tmp_path)
    assert loaded == secret

    clear_dpapi_token(data_dir=tmp_path)
    assert not dpapi_file.exists()
    assert load_dpapi_token(data_dir=tmp_path) == ""
