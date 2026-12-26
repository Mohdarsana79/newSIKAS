import re
from pathlib import Path

from ui_app import HelperApp


def test_no_float_font_sizes_in_ui_app() -> None:
    base_dir = Path(__file__).resolve().parent.parent
    for fname in ("ui_app.py", "bku_panel.py", "table_widget.py", "panel_shared.py"):
        source = (base_dir / fname).read_text(encoding="utf-8")
        floats = re.findall(r"CTkFont\([^)]*size\s*=\s*\d+\.\d+", source)
        assert floats == [], f"Ditemukan ukuran font float pada CTkFont di {fname}: {floats}"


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
        assert len(app.queue_table.tree.cget("columns")) == 8
        assert app.queue_table.row_count() == 3
        assert app.queue_table.tree.item("0", "tags") == ("odd",)
        assert app.queue_table.tree.item("1", "tags") == ("status_done",)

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


def test_bku_tab_switch_checklist_and_progress_retry() -> None:
    from api_client import ApiError

    app = HelperApp()
    try:
        app.withdraw()
        app._on_tab_change("BKU")
        assert app.active_tab == "BKU"

        tx_belanja = {
            "item_key": "1" * 64,
            "item_fingerprint": "f" * 64,
            "entry_type": "belanja",
            "can_autofill": True,
            "progress_status": "pending",
            "tanggal": "2026-06-10",
            "tanggal_label": "10 Juni 2026",
            "jenis_transaksi": "non-tunai",
            "is_siplah": True,
            "nama_toko": "Toko Surya",
            "nomor_nota": "BNU-01",
            "uraian": "Belanja ATK",
            "nominal": 250000,
            "items": [{"uraian": "Kertas HVS", "volume": 5, "harga_satuan": 50000}],
            "pajak": {"has_pajak": False},
        }
        tx_pajak = {
            "item_key": "2" * 64,
            "item_fingerprint": "e" * 64,
            "entry_type": "lapor_pajak",
            "can_autofill": True,
            "progress_status": "pending",
            "tanggal": "2026-06-12",
            "tanggal_label": "12 Juni 2026",
            "tanggal_transaksi": "2026-06-10",
            "tanggal_transaksi_label": "10 Juni 2026",
            "uraian": "Lapor PPh 23",
            "nominal": 10000,
            "ntpn": "NTPN998877",
            "ntpn_entries": [{"tanggal_lapor": "2026-06-12", "ntpn": "NTPN998877"}],
        }
        tx_kas = {
            "item_key": "3" * 64,
            "item_fingerprint": "d" * 64,
            "entry_type": "penerimaan",
            "can_autofill": False,
            "progress_status": "pending",
            "tanggal": "2026-06-01",
            "tanggal_label": "1 Juni 2026",
            "uraian": "BOSP Reguler Tahap 1",
            "nominal": 5000000,
        }
        app.bku_panel.queue_items = [tx_belanja, tx_pajak, tx_kas]
        app.bku_panel._apply_local_filter()
        assert len(app.bku_panel.queue_table.tree.cget("columns")) == 8
        assert app.bku_panel.queue_table.row_count() == 3
        app.bku_panel._select_item(tx_belanja)
        assert str(app.bku_panel.fill_btn.cget("state")) == "normal"

        app.bku_panel._select_item(tx_pajak)
        assert str(app.bku_panel.fill_btn.cget("state")) == "normal"
        assert app.bku_panel.fill_btn.cget("text") == "Isi Lapor Pajak"
        assert str(app.bku_panel.copy_ntpn_btn.cget("state")) == "normal"

        app.bku_panel._select_item(tx_kas)
        assert str(app.bku_panel.fill_btn.cget("state")) == "disabled"

        app.bku_panel._handle_progress_error(ApiError("Timeout server", status_code=500), "done")
        app.update_idletasks()
        assert app.bku_panel.queue_items == [tx_belanja, tx_pajak, tx_kas]
        assert bool(app.bku_panel.action_retry_btn.winfo_manager()) is True
    finally:
        app.destroy()


def test_table_selection_and_resize_do_not_loop() -> None:
    from types import SimpleNamespace
    from unittest.mock import patch

    app = HelperApp()
    try:
        app.withdraw()
        rkas_items = [
            {
                "item_key": "a" * 64,
                "item_fingerprint": "1" * 64,
                "progress_status": "pending",
                "action_type": "add",
                "uraian": "Item A",
                "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}],
            },
            {
                "item_key": "b" * 64,
                "item_fingerprint": "2" * 64,
                "progress_status": "done",
                "action_type": "add",
                "uraian": "Item B",
                "alokasi_bulanan": [{"bulan": "Februari", "jumlah": 2}],
            },
        ]
        bku_items = [
            {
                "item_key": "c" * 64,
                "item_fingerprint": "3" * 64,
                "entry_type": "belanja",
                "can_autofill": True,
                "progress_status": "pending",
                "tanggal": "2026-10-13",
                "tanggal_label": "13 Oktober 2026",
                "jenis_transaksi": "non-tunai",
                "nama_toko": "Hera Cell",
                "uraian": "Tagihan Listrik",
                "nominal": 105000,
                "items": [],
                "pajak": {"has_pajak": False},
            },
        ]

        with (
            patch.object(app, "_on_table_select", wraps=app._on_table_select) as rkas_sel,
            patch.object(app.bku_panel, "_on_table_select", wraps=app.bku_panel._on_table_select) as bku_sel,
        ):
            app.queue_items = rkas_items
            app._apply_local_filter()
            app.bku_panel.queue_items = bku_items
            app.bku_panel._apply_local_filter()

            # Flush queued async <<TreeviewSelect>> and <Configure> events
            for _ in range(5):
                app.update()

            # Trigger resize events repeatedly with tiny jitter (<16px)
            app._on_detail_resize(SimpleNamespace(width=420))
            first_width = app._last_detail_width
            app._on_detail_resize(SimpleNamespace(width=424))
            assert app._last_detail_width == first_width

            assert rkas_sel.call_count == 0
            assert bku_sel.call_count == 0
    finally:
        app.destroy()


def test_connect_screen_pairing_and_saved_dpapi_modes() -> None:
    from unittest.mock import patch

    with (
        patch("ui_app.load_helper_config", return_value={"server_url": "", "sync_token": "", "source_path": None}),
        patch("ui_app.load_dpapi_token", return_value=""),
    ):
        app = HelperApp()
        try:
            app.withdraw()
            app.update_idletasks()
            assert app._auth_mode == "pairing"
            assert bool(app.pairing_entry.winfo_manager()) is True
            assert bool(app.token_entry.winfo_manager()) is False
            app._on_toggle_auth_mode()
            assert app._auth_mode == "manual"
            assert bool(app.token_entry.winfo_manager()) is True
        finally:
            app.destroy()

    with (
        patch("ui_app.load_helper_config", return_value={"server_url": "", "sync_token": "", "source_path": None}),
        patch("ui_app.load_dpapi_token", return_value="dpapi_saved_tok"),
    ):
        app = HelperApp()
        try:
            app.withdraw()
            app.update_idletasks()
            assert app._auth_mode == "saved"
            assert "Windows DPAPI" in app.saved_badge_lbl.cget("text")
            assert bool(app.pairing_entry.winfo_manager()) is False
        finally:
            app.destroy()


def test_batch_button_targets_only_pending_add_and_stop_event() -> None:
    app = HelperApp()
    try:
        app.withdraw()
        it_add_pending = {
            "item_key": "1" * 64,
            "item_fingerprint": "a" * 64,
            "action_type": "add",
            "progress_status": "pending",
            "uraian": "Kertas HVS",
            "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}],
        }
        it_add_done = {
            "item_key": "2" * 64,
            "item_fingerprint": "b" * 64,
            "action_type": "add",
            "progress_status": "done",
            "uraian": "Pulpen",
            "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}],
        }
        it_update_pending = {
            "item_key": "3" * 64,
            "item_fingerprint": "c" * 64,
            "action_type": "update",
            "progress_status": "pending",
            "uraian": "Spidol Ubah",
            "alokasi_bulanan": [{"bulan": "Februari", "jumlah": 2}],
        }
        it_delete_pending = {
            "item_key": "4" * 64,
            "item_fingerprint": "d" * 64,
            "action_type": "delete",
            "progress_status": "pending",
            "uraian": "Item Hapus",
            "alokasi_bulanan": [{"bulan": "Maret", "jumlah": 1}],
        }
        it_add_skipped = {
            "item_key": "5" * 64,
            "item_fingerprint": "e" * 64,
            "action_type": "add",
            "progress_status": "skipped",
            "uraian": "Tinta Dilewati",
            "alokasi_bulanan": [{"bulan": "April", "jumlah": 1}],
        }

        app.queue_items = [it_add_pending, it_add_done, it_update_pending, it_delete_pending, it_add_skipped]
        app._apply_local_filter()

        targets = app._get_batch_targets()
        assert targets == [it_add_pending]
        assert str(app.batch_btn.cget("state")) == "normal"
        assert "Input Sekaligus (1)" in app.batch_btn.cget("text")

        app.stop_event.clear()
        app._request_stop()
        assert app.stop_event.is_set() is True

        # Bila tidak ada item TAMBAH berstatus BELUM, tombol Input Sekaligus nonaktif
        app.queue_items = [it_add_done, it_update_pending, it_delete_pending]
        app._apply_local_filter()
        assert app._get_batch_targets() == []
        assert str(app.batch_btn.cget("state")) == "disabled"
    finally:
        app.destroy()


def test_responsive_table_layout_and_tooltips() -> None:
    from bku_panel import _format_bku_tooltip
    from ui_app import _format_rkas_tooltip

    app = HelperApp()
    try:
        app.withdraw()
        rkas_item = {
            "item_key": "r" * 64,
            "item_fingerprint": "1" * 64,
            "action_type": "add",
            "progress_status": "pending",
            "kode_kegiatan": "05.02.03",
            "nama_kegiatan": "Pengadaan Buku Teks",
            "kode_rekening": "5.2.05.01.01.0005",
            "uraian": "Koding dan Kecerdasan Artifisial untuk SMP/MTs Kelas VII",
            "total_anggaran": 1500000,
            "alokasi_bulanan": [{"bulan": "September", "jumlah": 10}],
        }
        bku_item = {
            "item_key": "b" * 64,
            "item_fingerprint": "2" * 64,
            "entry_type": "belanja",
            "can_autofill": True,
            "progress_status": "pending",
            "tanggal": "2026-10-13",
            "tanggal_label": "13 Oktober 2026",
            "jenis_transaksi": "non-tunai",
            "nama_toko": "CV Pustaka Jaya",
            "uraian": "Pembelian Buku Paket Semester Ganjil",
            "nominal": 1500000,
            "items": [],
            "pajak": {"has_pajak": False},
        }

        app.queue_items = [rkas_item]
        app._apply_local_filter()
        app.bku_panel.queue_items = [bku_item]
        app.bku_panel._apply_local_filter()

        # RKAS compact mode
        app.queue_table.apply_responsive_layout(420)
        assert tuple(app.queue_table.tree.cget("displaycolumns")) == ("no", "uraian", "total", "status")
        assert int(app.queue_table.tree.column("uraian", "width")) >= 140
        assert bool(app.queue_table.h_scroll.winfo_manager()) is False

        # RKAS wide mode
        app.queue_table.apply_responsive_layout(1080)
        assert tuple(app.queue_table.tree.cget("displaycolumns")) == (
            "no",
            "uraian",
            "kegiatan",
            "rekening",
            "bulan",
            "total",
            "aksi",
            "status",
        )
        assert int(app.queue_table.tree.column("rekening", "minwidth")) >= 130
        assert int(app.queue_table.tree.column("total", "minwidth")) >= 110

        # BKU compact & wide modes
        app.bku_panel.queue_table.apply_responsive_layout(420)
        assert tuple(app.bku_panel.queue_table.tree.cget("displaycolumns")) == ("no", "uraian", "nominal", "status")
        app.bku_panel.queue_table.apply_responsive_layout(1080)
        assert tuple(app.bku_panel.queue_table.tree.cget("displaycolumns")) == (
            "no",
            "uraian",
            "pihak",
            "tanggal",
            "jenis",
            "metode",
            "nominal",
            "status",
        )

        # Tooltip formatters
        rkas_tip = _format_rkas_tooltip(rkas_item)
        assert "Koding dan Kecerdasan Artifisial untuk SMP/MTs Kelas VII" in rkas_tip
        assert "05.02.03 Pengadaan Buku Teks" in rkas_tip
        assert "5.2.05.01.01.0005" in rkas_tip
        assert "September" in rkas_tip
        assert "Rp 1.500.000" in rkas_tip

        bku_tip = _format_bku_tooltip(bku_item)
        assert "Pembelian Buku Paket Semester Ganjil" in bku_tip
        assert "CV Pustaka Jaya" in bku_tip
        assert "13 Oktober 2026" in bku_tip
        assert "Rp 1.500.000" in bku_tip

        # Tooltip lifecycle (show & hide)
        app.queue_table._tooltip_iid = "0"
        app.queue_table._show_tooltip_for_iid("0", 100, 100)
        assert app.queue_table._tooltip_win is not None
        app.queue_table._hide_tooltip()
        assert app.queue_table._tooltip_win is None
    finally:
        app.destroy()
