import json
from pathlib import Path

from config_loader import load_helper_config, load_settings, save_settings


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
