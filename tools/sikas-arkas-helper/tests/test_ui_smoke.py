import re
from pathlib import Path

from ui_app import HelperApp


def test_no_float_font_sizes_in_ui_app() -> None:
    ui_path = Path(__file__).resolve().parent.parent / "ui_app.py"
    source = ui_path.read_text(encoding="utf-8")
    floats = re.findall(r"CTkFont\([^)]*size\s*=\s*\d+\.\d+", source)
    assert floats == [], f"Ditemukan ukuran font float pada CTkFont: {floats}"


def test_helper_app_initializes_without_tcl_error() -> None:
    from config_loader import APP_VERSION

    app = HelperApp()
    try:
        app.withdraw()
        app.update_idletasks()
        assert APP_VERSION in app.title()
    finally:
        app.destroy()


def test_auto_advance_and_copy_uraian_ux() -> None:
    from unittest.mock import patch

    app = HelperApp()
    try:
        app.withdraw()
        item1 = {
            "item_key": "1" * 64,
            "item_fingerprint": "a" * 64,
            "progress_status": "done",
            "action_type": "add",
            "uraian": "Item Satu",
            "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}],
        }
        item2 = {
            "item_key": "2" * 64,
            "item_fingerprint": "b" * 64,
            "progress_status": "pending",
            "action_type": "add",
            "uraian": "SELPIANTI (1137778679230193)",
            "uraian_arkas": "SELPIANTI (1137778679230193)",
            "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 30}],
        }
        item3 = {
            "item_key": "3" * 64,
            "item_fingerprint": "c" * 64,
            "progress_status": "pending",
            "action_type": "add",
            "uraian": "Item Tiga",
            "alokasi_bulanan": [{"bulan": "Februari", "jumlah": 1}],
        }
        app.queue_items = [item3, item1, item2]
        app._apply_local_filter(auto_advance_from_key=item1["item_key"])
        assert app.selected_item is item2

        # Wrap-around saat item terakhir selesai
        item2["progress_status"] = "done"
        app._apply_local_filter(auto_advance_from_key=item2["item_key"])
        assert app.selected_item is item3

        # Tombol Salin menyalin nama PTK tanpa (NUPTK)
        app._select_item(item2)
        with patch("pyperclip.copy") as mock_copy:
            app._on_copy_uraian_click()
            mock_copy.assert_called_once_with("SELPIANTI")
    finally:
        app.destroy()


def test_select_delete_item_hides_months_and_shows_manual_warning() -> None:
    app = HelperApp()
    try:
        app.withdraw()
        item = {
            "action_type": "delete",
            "uraian": "Item Dihapus",
            "kode_kegiatan": "03.03.01",
            "kode_rekening": "5.1.02.01.01.0024",
            "harga_satuan": 50000,
            "satuan": "Rim",
            "total_anggaran": 100000,
            "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 2}],
        }
        app._select_item(item)
        app.update_idletasks()
        assert app.month_vars == []
        assert app.months_frame.winfo_children() == []
        assert "DIHAPUS" in app.action_status_lbl.cget("text")
        assert str(app.fill_btn.cget("state")) == "disabled"
    finally:
        app.destroy()


def test_handle_progress_error_preserves_queue_and_shows_retry() -> None:
    from api_client import ApiError

    app = HelperApp()
    try:
        app.withdraw()
        sample_item = {
            "item_key": "a" * 64,
            "item_fingerprint": "b" * 64,
            "action_type": "add",
            "uraian": "Kertas HVS",
            "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}],
        }
        app.queue_items = [sample_item]
        app._select_item(sample_item)
        app._handle_progress_error(ApiError("Server sedang sibuk", status_code=500), "done")
        app.update_idletasks()

        assert app.queue_items == [sample_item]
        assert app.selected_item is sample_item
        assert app._failed_progress_status == "done"
        assert "Server sedang sibuk" in app.action_status_lbl.cget("text")
        assert bool(app.action_retry_btn.winfo_manager()) is True
    finally:
        app.destroy()
