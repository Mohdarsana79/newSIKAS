import sys
from types import SimpleNamespace
from unittest.mock import MagicMock, patch

import pytest

from bku_uia import ArkasBkuUiaEngine, _matches_jenis_option
from uia_base import ForbiddenActionError


class _Rect:
    def __init__(self, l: int, t: int, r: int, b: int) -> None:
        self.left, self.top, self.right, self.bottom = l, t, r, b


class _Node:
    def __init__(
        self,
        ctype: str,
        name: str = "",
        aid: str = "",
        cls: str = "",
        rect: tuple[int, int, int, int] = (0, 0, 100, 30),
        children: list["_Node"] | None = None,
        is_enabled: bool = True,
    ) -> None:
        self.ControlTypeName = ctype
        self.Name = name
        self.AutomationId = aid
        self.ClassName = cls
        self.BoundingRectangle = _Rect(*rect)
        self.IsOffscreen = False
        self.IsEnabled = is_enabled
        self._children = children or []
        self._parent = None
        for c in self._children:
            c._parent = self

    def GetChildren(self) -> list["_Node"]:
        return self._children

    def GetParentControl(self) -> "_Node | None":
        return self._parent


def _bku_profile() -> dict:
    return {
        "window": {"title_contains": ["ARKAS"], "process_name_contains": ["arkas_desktop"]},
        "forbidden_button_labels": ["button-submit", "Simpan"],
        "bku": {
            "forbidden_button_labels": ["Simpan Pembelanjaan", "Hapus", "Tutup BKU"],
            "stepper_labels": {
                "1": "Detail Transaksi",
                "2": "Detail Barang/Jasa",
                "3": "Perhitungan Pajak",
            },
            "selectors": {
                "jenis_transaksi_select": {"control_type": "ButtonControl", "automation_id_prefix": "headlessui-listbox-button-"},
                "nama_toko_input": {"control_type": "EditControl", "automation_id": "storeName"},
                "alamat_toko_input": {"control_type": "EditControl", "automation_id": "storeAddress"},
                "telepon_toko_input": {"control_type": "EditControl", "automation_id": "storeTelephone"},
                "npwp_input": {"control_type": "EditControl", "automation_id": "storeNPWP"},
                "step_action_button": {"control_type": "ButtonControl", "name_contains": ["button-submit"]},
                "uraian_jumlah_input": {"control_type": "EditControl", "automation_id_template": "kegiatanList.{keg_index}.uraianList.{index}.jumlah"},
                "uraian_harga_input": {"control_type": "EditControl", "automation_id_template": "kegiatanList.{keg_index}.uraianList.{index}.hargaSatuan"},
                "kegiatan_input": {"control_type": "EditControl", "automation_id_template": "kegiatanList.{index}.kegiatan"},
                "rekening_input": {"control_type": "EditControl", "automation_id_template": "kegiatanList.{index}.rekeningBelanja"},
                "tambah_kegiatan_btn": {"control_type": "TextControl", "name_contains": ["Tambah Kegiatan"], "click_parent_if_text": True},
                "lapor_pajak_tanggal_input": {"control_type": "EditControl", "automation_id_template": "ntpns.{index}.tanggalLapor"},
                "lapor_pajak_ntpn_input": {"control_type": "EditControl", "automation_id_template": "ntpns.{index}.ntpn"},
                "lapor_pajak_tambah_btn": {"control_type": "TextControl", "name_contains": ["Tambah NTPN"], "click_parent_if_text": True},
            },
        },
        "timings_ms": {"normal": {"after_focus": 10, "after_select": 10, "after_type": 10, "dropdown_wait": 50, "wait_enabled": 200, "poll_interval": 20}},
    }


def _stepper_root(active_step: int) -> _Node:
    def step_node(num: int, label: str) -> _Node:
        cls = "text-blue-700" if num == active_step else "text-gray-50"
        return _Node("GroupControl", cls=cls, children=[_Node("TextControl", name=label)])

    title = _Node(
        "GroupControl",
        aid="dialog-title",
        children=[
            step_node(1, "Detail Transaksi"),
            step_node(2, "Detail Barang/Jasa"),
            step_node(3, "Perhitungan Pajak"),
        ],
    )
    submit_btn = _Node("ButtonControl", name="button-submit")
    return _Node("GroupControl", aid="dialog-content", children=[title, submit_btn])


def test_bku_forbidden_buttons_are_blocked() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    for lbl in ("button-submit", "Simpan", "Simpan Pembelanjaan", "Hapus", "Ya, Hapus", "Tutup BKU"):
        with pytest.raises(ForbiddenActionError):
            engine.assert_not_forbidden(SimpleNamespace(Name=lbl, AutomationId=""))


def test_bku_blocks_non_belanja_items() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    report = engine.fill_transaction({"entry_type": "penerimaan", "can_autofill": False, "uraian": "Terima Dana"})
    assert report.success is False
    assert report.status == "blocked"


def test_bku_detect_active_step_from_blue_stepper() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    for step in (1, 2, 3):
        assert engine._detect_active_step(_stepper_root(step)) == step


def test_bku_click_next_hard_blocks_on_step_three_and_allows_step_one_and_two() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())

    # Step 3 -> MUST ALWAYS RAISE ForbiddenActionError!
    with pytest.raises(ForbiddenActionError):
        engine._click_next_step(_stepper_root(3), 123, 3)

    # Step 1 -> 2 is allowed (prefers Invoke pattern)
    root1 = _stepper_root(1)
    btn1 = root1.GetChildren()[1]
    invoker = MagicMock()
    btn1.GetInvokePattern = MagicMock(return_value=invoker)
    btn1.Click = MagicMock()
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_detect_active_step", side_effect=[1, 2]),
    ):
        engine._click_next_step(root1, 123, 2)
    invoker.Invoke.assert_called_once()
    btn1.Click.assert_not_called()


def test_bku_fill_step_barang_checks_multi_items_and_fills_jumlah_harga() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())

    cb0 = _Node("CheckBoxControl", name="Kertas HVS A4", rect=(460, 700, 462, 702))
    w0 = _Node("GroupControl", cls="Checkbox-module_checkbox__abc", rect=(460, 695, 480, 715), children=[cb0])
    cb1 = _Node("CheckBoxControl", name="Tinta Printer Hitam", rect=(460, 760, 462, 762))
    w1 = _Node("GroupControl", cls="Checkbox-module_checkbox__abc", rect=(460, 755, 480, 775), children=[cb1])

    j0 = _Node("EditControl", aid="kegiatanList.0.uraianList.0.jumlah")
    h0 = _Node("EditControl", aid="kegiatanList.0.uraianList.0.hargaSatuan")
    j1 = _Node("EditControl", aid="kegiatanList.0.uraianList.1.jumlah")
    h1 = _Node("EditControl", aid="kegiatanList.0.uraianList.1.hargaSatuan")
    root = _Node("GroupControl", aid="dialog-content", children=[w0, w1, j0, h0, j1, h1])

    typed: list[tuple[str, str]] = []
    clicked_wrappers: list[_Node] = []

    tx = {
        "items": [
            {"uraian_arkas": "Kertas HVS A4", "volume": 5, "harga_satuan": 60000},
            {"uraian_arkas": "Tinta Printer Hitam", "volume": 2, "harga_satuan": 100000},
        ],
    }

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h: clicked_wrappers.append(ctrl)),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h: typed.append((ctrl.AutomationId, txt))),
    ):
        engine._fill_step_barang(root, root, 123, tx)

    assert clicked_wrappers == [w0, w1]
    assert typed == [
        ("kegiatanList.0.uraianList.0.jumlah", "5"),
        ("kegiatanList.0.uraianList.0.hargaSatuan", "60000"),
        ("kegiatanList.0.uraianList.1.jumlah", "2"),
        ("kegiatanList.0.uraianList.1.hargaSatuan", "100000"),
    ]


def test_bku_fill_transaction_advances_three_steps_and_stops_before_save() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    tx = {"entry_type": "belanja", "can_autofill": True, "uraian": "ATK", "items": [], "pajak": {"has_pajak": False}}
    calls: list[str] = []

    fake_window = SimpleNamespace(NativeWindowHandle=123)
    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__.return_value = None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__.return_value = False

    with (
        patch.dict(sys.modules, {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_resolve_form_root", return_value=fake_window),
        patch.object(engine, "_detect_active_step", return_value=1),
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_fill_step_nota", side_effect=lambda *_: calls.append("nota")),
        patch.object(engine, "_fill_step_barang", side_effect=lambda *_: calls.append("barang")),
        patch.object(engine, "_fill_step_pajak", side_effect=lambda *_: calls.append("pajak")),
        patch.object(engine, "_click_next_step", side_effect=lambda _r, _h, nxt: calls.append(f"next->{nxt}")),
    ):
        report = engine.fill_transaction(tx)

    assert report.success is True
    assert report.status == "filled"
    assert calls == ["nota", "next->2", "barang", "next->3", "pajak"]


def test_matches_jenis_option_live_arkas_strings() -> None:
    nontunai_targets = ["nontunai", "non tunai", "non-tunai"]
    tunai_targets = ["tunai"]

    assert _matches_jenis_option("Nontunai Saldo Nontunai : Rp 150.000", nontunai_targets) is True
    assert _matches_jenis_option("Tunai Saldo Tunai : Rp 0", nontunai_targets) is False
    assert _matches_jenis_option("Tunai Saldo Tunai : Rp 0", tunai_targets) is True
    assert _matches_jenis_option("Nontunai Saldo Nontunai : Rp 150.000", tunai_targets) is False
    assert _matches_jenis_option("Pilih Tunai/Nontunai", tunai_targets) is False
    assert _matches_jenis_option("Pilih Tunai/Nontunai", nontunai_targets) is False


def test_select_headless_listbox_picks_live_balance_option() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    btn = _Node("ButtonControl", aid="headlessui-listbox-button-:r163:", name="Pilih Tunai/Nontunai", rect=(968, 500, 1467, 553))
    opt_tunai = _Node("ListItemControl", aid="headlessui-listbox-option-:r169:", name="Tunai Saldo Tunai : Rp 0", rect=(968, 566, 1444, 618))
    opt_nontunai = _Node("ListItemControl", aid="headlessui-listbox-option-:r16a:", name="Nontunai Saldo Nontunai : Rp 150.000", rect=(968, 617, 1444, 670))
    options = _Node("ListControl", aid="headlessui-listbox-options-:r164:", children=[opt_tunai, opt_nontunai])
    root = _Node("GroupControl", aid="dialog-content", children=[btn, options])

    clicked: list[tuple[_Node, bool]] = []
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h, left_biased=False: clicked.append((ctrl, left_biased))),
    ):
        ok = engine._select_headless_listbox(root, root, 123, btn, ["nontunai", "non tunai", "non-tunai"], "Jenis Transaksi")

    assert ok is True
    assert clicked == [(btn, True), (opt_nontunai, True)]


def test_fill_step_nota_perorangan_checks_non_store_and_no_npwp_in_order() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    btn_jenis = _Node("ButtonControl", aid="headlessui-listbox-button-:r163:", name="Nontunai", rect=(968, 500, 1467, 553))
    cb_non_store = _Node("CheckBoxControl", rect=(442, 614, 444, 616))
    lbl_non_store = _Node("TextControl", name="jika pembelanjaan ini tidak memiliki toko/badan usaha", rect=(544, 604, 1176, 626))
    store_name = _Node("EditControl", aid="storeName", rect=(443, 678, 1467, 731))
    store_addr = _Node("EditControl", aid="storeAddress", rect=(443, 782, 1467, 835))
    store_tel = _Node("EditControl", aid="storeTelephone", rect=(443, 886, 1467, 939))
    cb_no_npwp = _Node("CheckBoxControl", rect=(442, 1067, 444, 1069))
    lbl_no_npwp = _Node("TextControl", name="orang yang menerima pembayaran ini tidak memiliki NPWP", rect=(572, 1057, 993, 1079))
    root = _Node("GroupControl", aid="dialog-content", children=[btn_jenis, cb_non_store, lbl_non_store, store_name, store_addr, store_tel, cb_no_npwp, lbl_no_npwp])

    events: list[tuple] = []
    tx = {
        "jenis_transaksi": "non-tunai",
        "nama_toko": "",
        "nama_penerima_pembayaran": "Dra. Masitah Abdullah",
        "alamat_toko": "Tampiala",
        "nomor_telepon": "",
        "npwp": "",
    }
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_click_checkbox_wrapper", side_effect=lambda cb, _r, _h, desired_checked=True: events.append(("cb", cb, desired_checked))),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: events.append(("type", ctrl.AutomationId, txt, left_biased))),
        patch.object(engine, "_dismiss_store_dropdown", side_effect=lambda *_: events.append(("dismiss",))),
    ):
        engine._fill_step_nota(root, root, 123, tx)

    assert events == [
        ("cb", cb_non_store, True),
        ("type", "storeName", "Dra. Masitah Abdullah", True),
        ("type", "storeAddress", "Tampiala", True),
        ("cb", cb_no_npwp, True),
    ]
    assert engine._last_warnings == []


def test_fill_step_nota_store_unchecks_non_store_dismisses_dropdown_and_warns_missing_phone() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    btn_jenis = _Node("ButtonControl", aid="headlessui-listbox-button-:r163:", name="Nontunai", rect=(968, 500, 1467, 553))
    cb_non_store = _Node("CheckBoxControl", rect=(442, 614, 444, 616))
    lbl_non_store = _Node("TextControl", name="jika pembelanjaan ini tidak memiliki toko/badan usaha", rect=(544, 604, 1176, 626))
    store_name = _Node("EditControl", aid="storeName", rect=(443, 678, 1467, 731))
    store_addr = _Node("EditControl", aid="storeAddress", rect=(443, 782, 1467, 835))
    store_tel = _Node("EditControl", aid="storeTelephone", rect=(443, 886, 1467, 939))
    root = _Node("GroupControl", aid="dialog-content", children=[btn_jenis, cb_non_store, lbl_non_store, store_name, store_addr, store_tel])

    events: list[tuple] = []
    tx = {
        "jenis_transaksi": "non-tunai",
        "nama_toko": "Toko Surya",
        "nama_penerima_pembayaran": "",
        "alamat_toko": "Jl. Merdeka",
        "nomor_telepon": "",
        "npwp": "",
    }
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_click_checkbox_wrapper", side_effect=lambda cb, _r, _h, desired_checked=True: events.append(("cb", cb, desired_checked))),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: events.append(("type", ctrl.AutomationId, txt, left_biased))),
        patch.object(engine, "_dismiss_store_dropdown", side_effect=lambda *_: events.append(("dismiss",))),
    ):
        engine._fill_step_nota(root, root, 123, tx)

    assert events == [
        ("cb", cb_non_store, False),
        ("type", "storeName", "Toko Surya", True),
        ("dismiss",),
        ("type", "storeAddress", "Jl. Merdeka", True),
    ]
    assert any("Nomor Telepon toko belum diisi" in w for w in engine._last_warnings)

    # Also verify storeTelephone fills when provided
    events.clear()
    engine._last_warnings.clear()
    tx["nomor_telepon"] = "081234567890"
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_click_checkbox_wrapper", side_effect=lambda cb, _r, _h, desired_checked=True: events.append(("cb", cb, desired_checked))),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: events.append(("type", ctrl.AutomationId, txt, left_biased))),
        patch.object(engine, "_dismiss_store_dropdown", side_effect=lambda *_: events.append(("dismiss",))),
    ):
        engine._fill_step_nota(root, root, 123, tx)

    assert ("type", "storeTelephone", "081234567890", True) in events
    assert engine._last_warnings == []


def test_find_checkbox_near_text_uses_wrapper_rect_when_checkbox_rect_is_stale_after_scroll() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    cb_stale = _Node("CheckBoxControl", rect=(442, 1040, 444, 1042))
    wrapper_live = _Node(
        "GroupControl",
        cls="Checkbox-module_checkbox__afhtq Checkbox-module_center__5zpKQ mr-2",
        rect=(443, 763, 464, 788),
        children=[cb_stale],
    )
    lbl_parts = [
        _Node("TextControl", name="Centang", rect=(477, 764, 540, 786)),
        _Node("TextControl", name="jika", rect=(544, 764, 569, 786)),
        _Node("TextControl", name="orang yang menerima pembayaran", rect=(572, 764, 820, 786)),
        _Node("TextControl", name="\xa0ini tidak memiliki NPWP", rect=(819, 764, 993, 786)),
    ]
    root = _Node("GroupControl", aid="dialog-content", children=[wrapper_live, *lbl_parts])

    found = engine._find_checkbox_near_text(root, "tidak memiliki npwp")
    assert found is cb_stale


def test_lapor_pajak_fills_single_ntpn_and_never_clicks_save() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    tgl_ctrl = _Node("EditControl", aid="ntpns.0.tanggalLapor", rect=(462, 378, 915, 431))
    ntpn_ctrl = _Node("EditControl", aid="ntpns.0.ntpn", rect=(941, 378, 1448, 431))
    save_btn = _Node("ButtonControl", name="button-submit", rect=(1379, 863, 1467, 905))
    save_btn.Click = MagicMock()
    root = _Node("GroupControl", aid="dialog-content", children=[tgl_ctrl, ntpn_ctrl, save_btn])

    fake_window = SimpleNamespace(NativeWindowHandle=123)
    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__.return_value = None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__.return_value = False

    events: list[tuple] = []
    tx = {
        "entry_type": "lapor_pajak",
        "can_autofill": True,
        "tanggal": "2026-10-13",
        "ntpn": "adasd12312dsaasd",
        "ntpn_entries": [{"tanggal_lapor": "2026-10-13", "ntpn": "adasd12312dsaasd"}],
    }
    with (
        patch.dict(sys.modules, {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_resolve_form_root", return_value=root),
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_fill_react_datepicker", side_effect=lambda _r, _w, _h, key, iso, _lbl, occurrence_index=0: events.append(("date", key, iso, occurrence_index)) or True),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: events.append(("type", ctrl.AutomationId, txt, left_biased))),
    ):
        report = engine.fill_transaction(tx)

    assert report.success is True
    assert report.status == "filled"
    assert events == [
        ("date", "lapor_pajak_tanggal_input", "2026-10-13", 0),
        ("type", "ntpns.0.ntpn", "ADASD12312DSAASD", True),
    ]
    save_btn.Click.assert_not_called()


def test_lapor_pajak_multi_ntpn_clicks_tambah_ntpn() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    tgl0 = _Node("EditControl", aid="ntpns.0.tanggalLapor")
    ntpn0 = _Node("EditControl", aid="ntpns.0.ntpn")
    tgl1 = _Node("EditControl", aid="ntpns.1.tanggalLapor")
    ntpn1 = _Node("EditControl", aid="ntpns.1.ntpn")
    tambah_txt = _Node("TextControl", name="Tambah NTPN")
    tambah_btn = _Node("GroupControl", children=[tambah_txt])
    root = _Node("GroupControl", aid="dialog-content", children=[tgl0, ntpn0, tambah_btn])

    def add_second_row(ctrl: _Node, _h: int) -> None:
        if ctrl is tambah_btn:
            root._children.extend([tgl1, ntpn1])

    fake_window = SimpleNamespace(NativeWindowHandle=123)
    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__.return_value = None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__.return_value = False

    events: list[tuple] = []
    tx = {
        "entry_type": "lapor_pajak",
        "can_autofill": True,
        "ntpn_entries": [
            {"tanggal_lapor": "2026-12-10", "ntpn": "ntpn111"},
            {"tanggal_lapor": "2026-12-14", "ntpn": "ntpn222"},
        ],
    }
    with (
        patch.dict(sys.modules, {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_resolve_form_root", return_value=root),
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_safe_click", side_effect=add_second_row),
        patch.object(engine, "_fill_react_datepicker", side_effect=lambda _r, _w, _h, key, iso, _lbl, occurrence_index=0: events.append(("date", iso, occurrence_index)) or True),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: events.append(("type", ctrl.AutomationId, txt))),
    ):
        report = engine.fill_transaction(tx)

    assert report.success is True
    assert events == [
        ("date", "2026-12-10", 0),
        ("type", "ntpns.0.ntpn", "NTPN111"),
        ("date", "2026-12-14", 1),
        ("type", "ntpns.1.ntpn", "NTPN222"),
    ]


def test_datepicker_navigates_cross_month_before_clicking_day() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    tgl_ctrl = _Node("EditControl", aid="ntpns.0.tanggalLapor", rect=(462, 378, 915, 431))
    month_hdr = _Node("TextControl", cls="react-datepicker__current-month", name="September 2026")
    next_btn = _Node("ButtonControl", cls="react-datepicker__navigation react-datepicker__navigation--next", name="Next Month")
    prev_btn = _Node("ButtonControl", cls="react-datepicker__navigation react-datepicker__navigation--previous", name="Previous Month")
    day_14 = _Node("GroupControl", cls="react-datepicker__day react-datepicker__day--014", name="Choose Monday, December 14th, 2026")
    root = _Node("GroupControl", aid="dialog-content", children=[tgl_ctrl, month_hdr, prev_btn, next_btn, day_14])

    months = ["September 2026", "Oktober 2026", "November 2026", "Desember 2026"]
    nav_state = {"idx": 0}
    clicked: list[_Node] = []

    def fake_click(ctrl: _Node, _h: int, left_biased: bool = False) -> None:
        clicked.append(ctrl)
        if ctrl is next_btn and nav_state["idx"] < len(months) - 1:
            nav_state["idx"] += 1
            month_hdr.Name = months[nav_state["idx"]]

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_safe_click", side_effect=fake_click),
    ):
        ok = engine._fill_react_datepicker(root, root, 123, "lapor_pajak_tanggal_input", "2026-12-14", "Tanggal Lapor #1", occurrence_index=0)

    assert ok is True
    assert clicked == [tgl_ctrl, next_btn, next_btn, next_btn, day_14]


def test_datepicker_navigates_arkas_custom_header_iso_month() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    tgl_ctrl = _Node("EditControl", aid="ntpns.0.tanggalLapor", rect=(462, 378, 915, 431))
    prev_btn = _Node("ButtonControl", cls="mr-4", name="", rect=(666, 451, 690, 482))
    next_btn = _Node("ButtonControl", cls="", name="", rect=(707, 451, 731, 482))
    custom_hdr = _Node(
        "GroupControl",
        cls="react-datepicker__header react-datepicker__header--custom",
        rect=(463, 442, 738, 520),
        children=[_Node("ComboBoxControl", cls="capitalize-first"), _Node("TextControl", name="2026"), prev_btn, next_btn],
    )
    day_30_oct = _Node("ListItemControl", cls="react-datepicker__day react-datepicker__day--030 react-datepicker__day--selected", name="Choose Jumat, 30 Oktober 2026")
    day_30_nov = _Node("ListItemControl", cls="react-datepicker__day react-datepicker__day--030", name="Choose Senin, 30 November 2026")
    month_list = _Node("ListControl", cls="react-datepicker__month", name="month 2026-10", children=[day_30_oct])
    root = _Node("GroupControl", aid="dialog-content", children=[tgl_ctrl, custom_hdr, month_list])

    clicked: list[_Node] = []

    def fake_click(ctrl: _Node, _h: int, left_biased: bool = False) -> None:
        clicked.append(ctrl)
        if ctrl is next_btn:
            month_list.Name = "month 2026-11"
            month_list._children = [day_30_nov]

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_safe_click", side_effect=fake_click),
    ):
        ok = engine._fill_react_datepicker(root, root, 123, "lapor_pajak_tanggal_input", "2026-11-30", "Tanggal Lapor #1", occurrence_index=0)

    assert ok is True
    assert clicked == [tgl_ctrl, next_btn, day_30_nov]


def test_click_next_step_blocks_when_button_child_text_is_simpan() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    save_label = _Node("TextControl", name="Simpan")
    submit_btn = _Node("ButtonControl", name="button-submit", children=[save_label])
    submit_btn.GetInvokePattern = MagicMock()
    root = _Node("GroupControl", aid="dialog-content", children=[submit_btn])

    with (
        patch.object(engine, "_detect_active_step", return_value=2),
        pytest.raises(ForbiddenActionError),
    ):
        engine._click_next_step(root, 123, 3)

    submit_btn.GetInvokePattern.assert_not_called()


def test_fill_step_nota_unchecks_no_npwp_before_filling_npwp() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    btn_jenis = _Node("ButtonControl", aid="headlessui-listbox-button-:r163:", name="Nontunai", rect=(968, 500, 1467, 553))
    store_name = _Node("EditControl", aid="storeName", rect=(443, 678, 1467, 731))
    npwp_input = _Node("EditControl", aid="storeNPWP", rect=(443, 989, 1467, 1043))
    cb_no_npwp = _Node("CheckBoxControl", rect=(442, 1067, 444, 1069))
    lbl_no_npwp = _Node("TextControl", name="toko/badan usaha ini tidak memiliki NPWP", rect=(572, 1057, 993, 1079))
    root = _Node("GroupControl", aid="dialog-content", children=[btn_jenis, store_name, npwp_input, cb_no_npwp, lbl_no_npwp])

    events: list[tuple] = []
    tx = {
        "jenis_transaksi": "non-tunai",
        "nama_toko": "Toko Surya",
        "npwp": "01.234.567.8-901.000",
    }
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_dismiss_store_dropdown"),
        patch.object(engine, "_click_checkbox_wrapper", side_effect=lambda cb, _r, _h, desired_checked=True: events.append(("cb", cb, desired_checked))),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: events.append(("type", ctrl.AutomationId, txt))),
    ):
        engine._fill_step_nota(root, root, 123, tx)

    assert events == [
        ("type", "storeName", "Toko Surya"),
        ("cb", cb_no_npwp, False),
        ("type", "storeNPWP", "012345678901000"),
    ]


def test_bku_fill_step_barang_supports_multi_kegiatan_via_tambah_kegiatan() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())

    cb0 = _Node("CheckBoxControl", name="Kertas HVS A4", rect=(460, 700, 462, 702))
    w0 = _Node("GroupControl", cls="Checkbox-module_checkbox__abc", rect=(460, 695, 480, 715), children=[cb0])
    j0 = _Node("EditControl", aid="kegiatanList.0.uraianList.0.jumlah")
    h0 = _Node("EditControl", aid="kegiatanList.0.uraianList.0.hargaSatuan")
    k0 = _Node("EditControl", aid="kegiatanList.0.kegiatan")
    r0 = _Node("EditControl", aid="kegiatanList.0.rekeningBelanja")

    cb1 = _Node("CheckBoxControl", name="Konsumsi Rapat", rect=(460, 920, 462, 922))
    w1 = _Node("GroupControl", cls="Checkbox-module_checkbox__abc", rect=(460, 915, 480, 935), children=[cb1])
    j1 = _Node("EditControl", aid="kegiatanList.1.uraianList.0.jumlah")
    h1 = _Node("EditControl", aid="kegiatanList.1.uraianList.0.hargaSatuan")
    k1 = _Node("EditControl", aid="kegiatanList.1.kegiatan")
    r1 = _Node("EditControl", aid="kegiatanList.1.rekeningBelanja")

    tambah_txt = _Node("TextControl", name="Tambah Kegiatan")
    tambah_btn = _Node("GroupControl", children=[tambah_txt])
    root = _Node("GroupControl", aid="dialog-content", children=[k0, r0, w0, j0, h0, tambah_btn])

    typed: list[tuple[str, str]] = []
    clicked: list[_Node] = []

    def fake_click(ctrl: _Node, _h: int, left_biased: bool = False) -> None:
        clicked.append(ctrl)
        if ctrl is tambah_btn:
            root._children.extend([k1, r1, w1, j1, h1])

    tx = {
        "items": [
            {"uraian_arkas": "Kertas HVS A4", "kode_kegiatan": "03.03.01.", "kode_rekening": "5.1.02.01.01.0024", "volume": 2, "harga_satuan": 60000},
            {"uraian_arkas": "Konsumsi Rapat", "kode_kegiatan": "04.06.02.", "kode_rekening": "5.1.02.01.01.0055", "volume": 10, "harga_satuan": 25000},
        ],
    }

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_safe_click", side_effect=fake_click),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h, left_biased=False: typed.append((ctrl.AutomationId, txt))),
        patch.object(engine, "_wait_and_match_dropdown", return_value=(None, SimpleNamespace(status="not_found"))),
    ):
        engine._fill_step_barang(root, root, 123, tx)

    assert tambah_btn in clicked
    assert ("kegiatanList.0.uraianList.0.jumlah", "2") in typed
    assert ("kegiatanList.0.uraianList.0.hargaSatuan", "60000") in typed
    assert ("kegiatanList.1.uraianList.0.jumlah", "10") in typed
    assert ("kegiatanList.1.uraianList.0.hargaSatuan", "25000") in typed


def test_bku_fill_step_pajak_checks_arkas_computed_tax_summary() -> None:
    engine = ArkasBkuUiaEngine(_bku_profile())
    root_match = _Node(
        "GroupControl",
        aid="dialog-content",
        children=[_Node("TextControl", name="PPh 23 4%"), _Node("TextControl", name="1.600")],
    )
    tx = {"is_siplah": False, "pajak": {"has_pajak": True, "jenis": "PPh 23", "nominal": 1600}}
    engine._fill_step_pajak(root_match, root_match, 123, tx)
    assert engine._last_warnings == []

    root_mismatch = _Node("GroupControl", aid="dialog-content", children=[_Node("TextControl", name="150.000")])
    engine._fill_step_pajak(root_mismatch, root_mismatch, 123, tx)
    assert any("1.600" in w for w in engine._last_warnings)
