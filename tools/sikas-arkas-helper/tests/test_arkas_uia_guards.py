import threading
from types import SimpleNamespace

from unittest.mock import MagicMock, patch

import pytest

from arkas_uia import ArkasUiaEngine, AutofillAbortedError, ForbiddenActionError, UraianManualRequiredError
from matcher import match_code_option
import uia_inspector


class _FakeRect:
    def __init__(self, left: int, top: int, right: int, bottom: int) -> None:
        self.left = left
        self.top = top
        self.right = right
        self.bottom = bottom


class _FakeNode:
    def __init__(
        self,
        control_type: str,
        name: str = "",
        automation_id: str = "",
        class_name: str = "",
        rect: tuple[int, int, int, int] = (0, 0, 100, 30),
        children: list["_FakeNode"] | None = None,
        is_offscreen: bool = False,
        is_enabled: bool = True,
    ) -> None:
        self.ControlTypeName = control_type
        self.Name = name
        self.AutomationId = automation_id
        self.ClassName = class_name
        self.BoundingRectangle = _FakeRect(*rect)
        self._children = children or []
        self.IsOffscreen = is_offscreen
        self.IsEnabled = is_enabled
        self._parent: _FakeNode | None = None
        for child in self._children:
            child._parent = self

    def GetChildren(self) -> list["_FakeNode"]:
        return self._children

    def GetParentControl(self) -> "_FakeNode | None":
        return self._parent


def _sample_profile() -> dict:
    return {
        "profile_version": "1.1.0",
        "arkas_version": "4.3.3",
        "window": {"title_contains": ["ARKAS"], "process_name_contains": ["arkas_desktop", "arkas"]},
        "dialog_root": {"automation_id": "dialog-content", "fallback_automation_id": "dialog-description"},
        "form_guard": {
            "expected_labels": ["Kegiatan", "Rekening Belanja", "Uraian", "Dianggarkan untuk Bulan"],
            "expected_automation_ids": ["uraian", "harga_satuan"],
        },
        "forbidden_button_labels": ["button-submit", "Simpan", "Masukkan ke Anggaran", "Hapus", "Ya, Hapus"],
        "selectors": {
            "bulan_select": {
                "control_type": "ButtonControl",
                "automation_id_prefix": "headlessui-listbox-button-",
            },
            "jumlah_input": {
                "control_type": "EditControl",
                "automation_id_template": "anggaran_bulan.{index}.jumlah",
            },
        },
        "timings_ms": {
            "normal": {"after_focus": 50, "wait_enabled": 500},
            "slow": {"after_focus": 100, "wait_enabled": 1000},
        },
    }


def test_forbidden_button_guard_blocks_save_submit_and_delete() -> None:
    engine = ArkasUiaEngine(_sample_profile())
    for label in ["button-submit", "Simpan", "Masukkan ke Anggaran", "Hapus", "Ya, Hapus"]:
        with pytest.raises(ForbiddenActionError):
            engine.assert_not_forbidden(SimpleNamespace(Name=label, AutomationId=""))

    # Juga blokir bila button-submit disimpan di AutomationId
    with pytest.raises(ForbiddenActionError):
        engine.assert_not_forbidden(SimpleNamespace(Name="", AutomationId="button-submit"))

    # Tombol aman tidak diblokir
    engine.assert_not_forbidden(SimpleNamespace(Name="Tambah Bulan", AutomationId=""))


def test_fill_item_blocks_delete_action_type() -> None:
    engine = ArkasUiaEngine(_sample_profile())
    report = engine.fill_item({"action_type": "delete", "uraian": "Item Hapus"})
    assert report.success is False
    assert report.status == "blocked"
    assert "HAPUS" in report.message


def test_stop_event_aborts_immediately() -> None:
    stop = threading.Event()
    stop.set()
    engine = ArkasUiaEngine(_sample_profile(), stop_event=stop)
    with pytest.raises(AutofillAbortedError):
        engine.check_abort()


def test_find_control_supports_template_and_prefix_selectors() -> None:
    root = _FakeNode(
        "GroupControl",
        automation_id="dialog-content",
        children=[
            _FakeNode("ButtonControl", name="Januari", automation_id="headlessui-listbox-button-:r2v:"),
            _FakeNode("EditControl", name="jumlah0", automation_id="anggaran_bulan.0.jumlah"),
            _FakeNode("ButtonControl", name="April", automation_id="headlessui-listbox-button-:r30:"),
            _FakeNode("EditControl", name="jumlah1", automation_id="anggaran_bulan.1.jumlah"),
        ],
    )
    engine = ArkasUiaEngine(_sample_profile())

    assert engine._find_control(root, "bulan_select", occurrence_index=0).Name == "Januari"
    assert engine._find_control(root, "bulan_select", occurrence_index=1).Name == "April"
    assert engine._find_control(root, "jumlah_input", occurrence_index=0).Name == "jumlah0"
    assert engine._find_control(root, "jumlah_input", occurrence_index=1).Name == "jumlah1"


def test_collect_arkas_grid_rows_joins_highlighted_mark_tokens() -> None:
    # Struktur grid aktual ARKAS 4.3.3 dengan <mark> '03.03' + '.12.'
    row1_code = _FakeNode(
        "GroupControl",
        rect=(443, 362, 564, 419),
        children=[
            _FakeNode(
                "TextControl",
                name="",
                rect=(466, 379, 508, 401),
                children=[_FakeNode("TextControl", name="03.03", rect=(466, 379, 508, 401))],
            ),
            _FakeNode("TextControl", name=".12.", rect=(507, 379, 532, 401)),
        ],
    )
    row1_prog = _FakeNode(
        "GroupControl",
        rect=(563, 362, 864, 419),
        children=[_FakeNode("TextControl", name="Standar Proses", rect=(586, 379, 691, 401))],
    )
    row1_keg = _FakeNode(
        "GroupControl",
        rect=(863, 362, 1444, 419),
        children=[_FakeNode("TextControl", name="Pencegahan Narkoba", rect=(886, 379, 1080, 401))],
    )

    row2_code = _FakeNode(
        "GroupControl",
        rect=(443, 418, 564, 474),
        children=[
            _FakeNode("TextControl", name="05.", rect=(466, 435, 488, 457)),
            _FakeNode(
                "TextControl",
                name="",
                rect=(487, 435, 529, 457),
                children=[_FakeNode("TextControl", name="03.03", rect=(487, 435, 529, 457))],
            ),
            _FakeNode("TextControl", name=".", rect=(528, 435, 532, 457)),
        ],
    )
    row2_prog = _FakeNode(
        "GroupControl",
        rect=(563, 418, 864, 474),
        children=[_FakeNode("TextControl", name="Standar Sarpras", rect=(586, 435, 691, 457))],
    )
    row2_keg = _FakeNode(
        "GroupControl",
        rect=(863, 418, 1444, 474),
        children=[_FakeNode("TextControl", name="Pengadaan Platform", rect=(886, 435, 1080, 457))],
    )

    grid = _FakeNode(
        "GroupControl",
        class_name="text-base font-normal overflow-y-scroll",
        rect=(443, 362, 1467, 648),
        children=[row1_code, row1_prog, row1_keg, row2_code, row2_prog, row2_keg],
    )
    anchor = _FakeNode("EditControl", name="Apa kegiatan?", rect=(443, 262, 1467, 316))
    root = _FakeNode("GroupControl", automation_id="dialog-content", rect=(411, 115, 1508, 928), children=[anchor, grid])

    engine = ArkasUiaEngine(_sample_profile())
    options = engine._collect_dropdown_options(root, anchor_control=anchor)
    labels = [lbl for _, lbl in options]

    assert labels == [
        "03.03.12. | Standar Proses | Pencegahan Narkoba",
        "05.03.03. | Standar Sarpras | Pengadaan Platform",
    ]
    assert options[0][0] is row1_code

    matched = match_code_option("03.03.12", labels)
    assert matched.status == "exact"
    assert matched.index == 0
    assert match_code_option("03.03.1", labels).status == "not_found"


def test_find_arkas_window_excludes_self_and_helper_windows() -> None:
    self_win = SimpleNamespace(ControlTypeName="WindowControl", Name="SIKAS → ARKAS 4 Helper", NativeWindowHandle=101)
    helper_win = SimpleNamespace(ControlTypeName="WindowControl", Name="ARKAS Helper Tool", NativeWindowHandle=102)
    real_arkas = SimpleNamespace(ControlTypeName="WindowControl", Name="ARKAS  4.3.3", NativeWindowHandle=103)

    fake_root = SimpleNamespace(GetChildren=lambda: [self_win, helper_win, real_arkas])
    fake_auto = MagicMock()
    fake_auto.GetRootControl.return_value = fake_root

    def fake_pid(hwnd: int) -> int:
        return {101: 9999, 102: 2002, 103: 3003}.get(hwnd, 0)

    def fake_proc(hwnd: int) -> str:
        return {
            101: "python.exe",
            102: "SIKAS-ARKAS-Helper.exe",
            103: "arkas_desktop.exe",
        }.get(hwnd, "")

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(uia_inspector.os, "getpid", return_value=9999),
        patch.object(uia_inspector, "get_pid_for_hwnd", side_effect=fake_pid),
        patch.object(uia_inspector, "get_process_name_for_hwnd", side_effect=fake_proc),
    ):
        found = uia_inspector.find_arkas_window_uia(_sample_profile())

    assert found is real_arkas


def test_fill_uraian_accepts_plain_text_when_no_popup_and_stops_on_bad_popup() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {"uraian_input": {"control_type": "EditControl", "automation_id": "uraian"}},
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 80, "poll_interval": 20}},
    }
    engine = ArkasUiaEngine(profile)
    fake_input = _FakeNode("EditControl", name="uraian", automation_id="uraian", is_enabled=True)
    fake_root = _FakeNode("GroupControl", automation_id="dialog-content", children=[fake_input])

    # 1) Tanpa popup dropdown -> sukses (tidak error)
    with (
        patch.object(engine, "_type_or_paste"),
        patch.object(engine, "_collect_dropdown_options", return_value=[]),
        patch.object(engine, "assert_arkas_focused"),
    ):
        engine._fill_uraian(fake_root, 123, {"uraian": "Bahan Lainnya"})

    # 2) Popup muncul tetapi tidak ada kecocokan eksak -> UraianManualRequiredError
    opt_node = _FakeNode("ListItemControl", name="Barang Berbeda")
    with (
        patch.object(engine, "_type_or_paste"),
        patch.object(engine, "_collect_dropdown_options", return_value=[(opt_node, "Barang Berbeda")]),
        patch.object(engine, "assert_arkas_focused"),
    ):
        with pytest.raises(UraianManualRequiredError):
            engine._fill_uraian(fake_root, 123, {"uraian": "Bahan Lainnya"})


def test_fill_months_skips_matching_month_and_replaces_default_satuan() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {
            "bulan_select": {"control_type": "ButtonControl", "automation_id_prefix": "headlessui-listbox-button-"},
            "jumlah_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.jumlah"},
            "satuan_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.satuan"},
        },
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 60, "wait_enabled": 200, "poll_interval": 20}},
    }

    bulan_btn = _FakeNode("ButtonControl", name="Januari", automation_id="headlessui-listbox-button-:r33:")
    jumlah_inp = _FakeNode("EditControl", name="anggaran_bulan.0.jumlah", automation_id="anggaran_bulan.0.jumlah")
    satuan_inp = _FakeNode("EditControl", name="Satuan", automation_id="anggaran_bulan.0.satuan")
    satuan_inp.GetValuePattern = lambda: SimpleNamespace(Value="Tahun")  # default ARKAS 4.3.3

    root = _FakeNode("GroupControl", automation_id="dialog-content", children=[bulan_btn, jumlah_inp, satuan_inp])
    sat_opt = _FakeNode("TextControl", name="kali")

    engine = ArkasUiaEngine(profile)
    typed_calls: list[tuple[str, str]] = []
    clicked_nodes: list[str] = []

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h: typed_calls.append((ctrl.AutomationId, txt))),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h: clicked_nodes.append(ctrl.Name)),
        patch.object(engine, "_collect_dropdown_options", return_value=[(sat_opt, "kali")]),
    ):
        engine._fill_months(
            root,
            root,
            123,
            {"satuan": "kali"},
            [{"bulan": "Januari", "jumlah": 1}],
        )

    # Bulan sudah 'Januari' -> tidak klik dropdown bulan
    assert "Januari" not in clicked_nodes
    # Jumlah diisi '1', satuan default 'Tahun' diganti 'kali' & opsi 'kali' diklik
    assert ("anggaran_bulan.0.jumlah", "1") in typed_calls
    assert ("anggaran_bulan.0.satuan", "kali") in typed_calls
    assert "kali" in clicked_nodes


def test_fill_months_only_edits_satuan_on_row_zero() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {
            "bulan_select": {"control_type": "ButtonControl", "automation_id_prefix": "headlessui-listbox-button-"},
            "jumlah_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.jumlah"},
            "satuan_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.satuan"},
        },
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 60, "wait_enabled": 200, "poll_interval": 20}},
    }

    b0 = _FakeNode("ButtonControl", name="Januari", automation_id="headlessui-listbox-button-:1:")
    b1 = _FakeNode("ButtonControl", name="Februari", automation_id="headlessui-listbox-button-:2:")
    j0 = _FakeNode("EditControl", name="j0", automation_id="anggaran_bulan.0.jumlah")
    j1 = _FakeNode("EditControl", name="j1", automation_id="anggaran_bulan.1.jumlah")
    s0 = _FakeNode("EditControl", name="Satuan", automation_id="anggaran_bulan.0.satuan")
    s0.GetValuePattern = lambda: SimpleNamespace(Value="Per Bulan")
    s1 = _FakeNode("EditControl", name="Satuan", automation_id="anggaran_bulan.1.satuan", is_enabled=False)

    root = _FakeNode("GroupControl", automation_id="dialog-content", children=[b0, b1, j0, j1, s0, s1])
    opt_ok = _FakeNode("DataItemControl", name="orang / kegiatan")

    engine = ArkasUiaEngine(profile)
    typed_calls: list[tuple[str, str]] = []
    clicked: list[str] = []

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h: typed_calls.append((ctrl.AutomationId, txt))),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h: clicked.append(ctrl.Name)),
        patch.object(engine, "_collect_dropdown_options", side_effect=[[(opt_ok, "boks"), (opt_ok, "dokumen")], [(opt_ok, "kegiatan"), (opt_ok, "orang / kegiatan")]]),
    ):
        engine._fill_months(
            root,
            root,
            123,
            {"satuan": "OK"},
            [{"bulan": "Januari", "jumlah": 1}, {"bulan": "Februari", "jumlah": 1}],
        )

    assert ("anggaran_bulan.0.jumlah", "1") in typed_calls
    assert ("anggaran_bulan.1.jumlah", "1") in typed_calls
    # Baris 0 mencoba 'OK' (tidak cocok) lalu 'kegiatan' -> cocok 'orang / kegiatan'
    assert ("anggaran_bulan.0.satuan", "OK") in typed_calls
    assert ("anggaran_bulan.0.satuan", "kegiatan") in typed_calls
    # Baris 1 TIDAK boleh menyentuh satuan_input
    assert all(aid != "anggaran_bulan.1.satuan" for aid, _ in typed_calls)


def test_fill_uraian_stops_safely_when_id_barang_has_no_popup() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {"uraian_input": {"control_type": "EditControl", "automation_id": "uraian"}},
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 80, "poll_interval": 20}},
    }
    engine = ArkasUiaEngine(profile)
    fake_input = _FakeNode("EditControl", name="uraian", automation_id="uraian", is_enabled=True)
    fake_root = _FakeNode("GroupControl", automation_id="dialog-content", children=[fake_input])

    with (
        patch.object(engine, "_type_or_paste"),
        patch.object(engine, "_collect_dropdown_options", return_value=[]),
        patch.object(engine, "assert_arkas_focused"),
    ):
        with pytest.raises(UraianManualRequiredError):
            engine._fill_uraian(
                fake_root,
                123,
                {"uraian": "Kertas HVS", "id_barang_arkas": "BRG-12345"},
            )


def test_fill_months_update_mode_targets_existing_month_card() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {
            "bulan_select": {"control_type": "ButtonControl", "automation_id_prefix": "headlessui-listbox-button-"},
            "jumlah_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.jumlah"},
            "satuan_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.satuan"},
        },
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 60, "wait_enabled": 200, "poll_interval": 20}},
    }

    b0 = _FakeNode("ButtonControl", name="Januari", automation_id="headlessui-listbox-button-:0:")
    b1 = _FakeNode("ButtonControl", name="April", automation_id="headlessui-listbox-button-:1:")
    b2 = _FakeNode("ButtonControl", name="Juli", automation_id="headlessui-listbox-button-:2:")
    j0 = _FakeNode("EditControl", name="j0", automation_id="anggaran_bulan.0.jumlah")
    j1 = _FakeNode("EditControl", name="j1", automation_id="anggaran_bulan.1.jumlah")
    j2 = _FakeNode("EditControl", name="j2", automation_id="anggaran_bulan.2.jumlah")
    root = _FakeNode("GroupControl", automation_id="dialog-content", children=[b0, b1, b2, j0, j1, j2])

    engine = ArkasUiaEngine(profile)
    typed_calls: list[tuple[str, str]] = []
    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_type_or_paste", side_effect=lambda ctrl, txt, _h: typed_calls.append((ctrl.AutomationId, txt))),
    ):
        engine._fill_months(
            root,
            root,
            123,
            {"action_type": "update", "before": {"bulan": "Juli", "jumlah": 2}},
            [{"bulan": "Juli", "jumlah": 7}],
        )

    # Harus mengedit kartu index 2 ('Juli'), BUKAN menimpa kartu index 0 ('Januari')
    assert typed_calls == [("anggaran_bulan.2.jumlah", "7")]


def test_fill_uraian_searches_ptk_name_without_nuptk_and_clicks_match() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {"uraian_input": {"control_type": "EditControl", "automation_id": "uraian"}},
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 100, "after_select": 10, "poll_interval": 20}},
    }
    engine = ArkasUiaEngine(profile)
    fake_input = _FakeNode("EditControl", name="uraian", automation_id="uraian", is_enabled=True)
    fake_root = _FakeNode("GroupControl", automation_id="dialog-content", children=[fake_input])
    ptk_opt = _FakeNode("TextControl", name="SELPIANTI")

    typed: list[str] = []
    clicked: list[str] = []
    with (
        patch.object(engine, "_type_or_paste", side_effect=lambda _c, txt, _h: typed.append(txt)),
        patch.object(engine, "_collect_dropdown_options", return_value=[(ptk_opt, "SELPIANTI")]),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h: clicked.append(ctrl.Name)),
        patch.object(engine, "assert_arkas_focused"),
    ):
        engine._fill_uraian(
            fake_root,
            123,
            {"uraian": "SELPIANTI (1137778679230193)", "uraian_arkas": "SELPIANTI (1137778679230193)", "id_barang_arkas": None},
        )

    assert typed == ["SELPIANTI"]
    assert clicked == ["SELPIANTI"]


def test_fill_uraian_stops_when_no_popup_and_harga_satuan_still_disabled() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {
            "uraian_input": {"control_type": "EditControl", "automation_id": "uraian"},
            "harga_satuan_input": {"control_type": "EditControl", "automation_id": "harga_satuan"},
        },
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "dropdown_wait": 80, "poll_interval": 20}},
    }
    engine = ArkasUiaEngine(profile)
    fake_input = _FakeNode("EditControl", name="uraian", automation_id="uraian", is_enabled=True)
    fake_harga = _FakeNode("EditControl", name="harga", automation_id="harga_satuan", is_enabled=False)
    fake_root = _FakeNode("GroupControl", automation_id="dialog-content", children=[fake_input, fake_harga])

    with (
        patch.object(engine, "_type_or_paste"),
        patch.object(engine, "_collect_dropdown_options", return_value=[]),
        patch.object(engine, "assert_arkas_focused"),
    ):
        with pytest.raises(UraianManualRequiredError):
            engine._fill_uraian(
                fake_root,
                123,
                {"uraian": "Paket Buku Pembelajaran Mendalam", "id_barang_arkas": None},
            )


def test_collect_dropdown_options_ignores_static_modal_labels_and_anchor_interior() -> None:
    anchor = _FakeNode("EditControl", name="uraian", rect=(440, 300, 900, 350))
    inside_text = _FakeNode("TextControl", name="SELPIANTI", rect=(450, 310, 600, 340))
    static_label = _FakeNode("TextControl", name="Dianggarkan untuk Bulan", rect=(440, 370, 700, 400))
    month_label = _FakeNode("TextControl", name="Januari", rect=(440, 410, 560, 440))
    rp_label = _FakeNode("TextControl", name="Rp 0", rect=(700, 410, 760, 440))
    batal_btn = _FakeNode("ButtonControl", name="Batal", rect=(800, 500, 880, 535))
    valid_opt = _FakeNode("TextControl", name="SELPIANTI", rect=(440, 360, 700, 395))
    root = _FakeNode(
        "GroupControl",
        automation_id="dialog-content",
        rect=(400, 100, 1400, 900),
        children=[anchor, inside_text, static_label, month_label, rp_label, batal_btn, valid_opt],
    )

    engine = ArkasUiaEngine(_sample_profile())
    options = engine._collect_dropdown_options(root, anchor_control=anchor)
    assert [lbl for _, lbl in options] == ["SELPIANTI"]
    assert options[0][0] is valid_opt


def test_fill_months_picks_closest_satuan_and_records_warning() -> None:
    profile = {
        **_sample_profile(),
        "selectors": {
            "bulan_select": {"control_type": "ButtonControl", "automation_id_prefix": "headlessui-listbox-button-"},
            "jumlah_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.jumlah"},
            "satuan_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.satuan"},
        },
        "timings_ms": {"normal": {"after_focus": 10, "after_type": 10, "after_select": 10, "dropdown_wait": 60, "wait_enabled": 200, "poll_interval": 20}},
    }

    bulan_btn = _FakeNode("ButtonControl", name="Januari", automation_id="headlessui-listbox-button-:0:")
    jumlah_inp = _FakeNode("EditControl", name="j0", automation_id="anggaran_bulan.0.jumlah")
    satuan_inp = _FakeNode("EditControl", name="Satuan", automation_id="anggaran_bulan.0.satuan")
    satuan_inp.GetValuePattern = lambda: SimpleNamespace(Value="")
    root = _FakeNode("GroupControl", automation_id="dialog-content", children=[bulan_btn, jumlah_inp, satuan_inp])

    opt_jam = _FakeNode("TextControl", name="jam")
    opt_oj = _FakeNode("TextControl", name="orang / jam")

    engine = ArkasUiaEngine(profile)
    clicked: list[str] = []

    def fake_collect(_root, anchor_control=None):
        if fake_collect.last_query == "jam":
            return [(opt_jam, "jam"), (opt_oj, "orang / jam")]
        return []

    fake_collect.last_query = ""

    def fake_type(_ctrl, txt, _h):
        fake_collect.last_query = txt

    with (
        patch.object(engine, "assert_arkas_focused"),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_type_or_paste", side_effect=fake_type),
        patch.object(engine, "_collect_dropdown_options", side_effect=fake_collect),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h: clicked.append(ctrl.Name)),
    ):
        engine._fill_months(
            root,
            root,
            123,
            {"satuan": "Jam pelajaran"},
            [{"bulan": "Januari", "jumlah": 30}],
        )

    assert clicked == ["jam"]
    assert any("otomatis dipilih satuan terdekat: 'jam'" in w for w in engine._last_warnings)


def _auto_profile() -> dict:
    return {
        **_sample_profile(),
        "selectors": {
            "kegiatan_input": {"control_type": "EditControl", "name_contains": ["Apa kegiatan"]},
            "rekening_input": {"control_type": "EditControl", "name_contains": ["Apa jenis rekening"]},
            "uraian_input": {"control_type": "EditControl", "automation_id": "uraian"},
            "harga_satuan_input": {"control_type": "EditControl", "automation_id": "harga_satuan"},
            "bulan_select": {"control_type": "ButtonControl", "automation_id_prefix": "headlessui-listbox-button-"},
            "jumlah_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.jumlah"},
            "satuan_input": {"control_type": "EditControl", "automation_id_template": "anggaran_bulan.{index}.satuan"},
            "tambah_kegiatan_button": {"control_type": "ButtonControl", "name_contains": ["Tambah Kegiatan"]},
            "rkas_submit_button": {
                "control_type": "ButtonControl",
                "name_contains": ["button-submit", "Masukkan ke Anggaran", "Simpan"],
            },
        },
        "timings_ms": {
            "normal": {
                "after_focus": 10,
                "after_type": 10,
                "after_select": 10,
                "dropdown_wait": 80,
                "wait_enabled": 120,
                "poll_interval": 20,
                "modal_open_wait": 250,
                "modal_close_wait": 250,
                "between_items": 50,
            },
        },
    }


def test_auto_open_tambah_kegiatan_when_modal_closed() -> None:
    profile = _auto_profile()
    engine = ArkasUiaEngine(profile)
    tambah_btn = _FakeNode("ButtonControl", name="Tambah Kegiatan")
    fake_dialog = _FakeNode("GroupControl", automation_id="dialog-content")
    fake_window = _FakeNode("WindowControl", name="ARKAS 4.3.3", children=[tambah_btn])
    state = {"calls": 0, "clicked": []}

    def fake_find_dialog(_win):
        state["calls"] += 1
        return None if state["calls"] == 1 else fake_dialog

    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__ = lambda _s: None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__ = lambda *_a: False

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_find_open_dialog", side_effect=fake_find_dialog),
        patch.object(engine, "_safe_click", side_effect=lambda ctrl, _h: state["clicked"].append(ctrl.Name)),
        patch.object(engine, "_fill_kegiatan"),
        patch.object(engine, "_fill_rekening"),
        patch.object(engine, "_fill_uraian"),
        patch.object(engine, "_fill_harga_satuan"),
        patch.object(engine, "_fill_months"),
        patch.object(engine, "assert_arkas_focused"),
    ):
        report = engine.fill_item(
            {"action_type": "add", "uraian": "Kertas HVS", "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}]},
            auto_open_modal=True,
            auto_submit=False,
        )

    assert state["clicked"] == ["Tambah Kegiatan"]
    assert report.success is True
    assert report.status == "filled"


def test_auto_submit_clicks_button_submit_and_confirms_modal_closed() -> None:
    profile = _auto_profile()
    engine = ArkasUiaEngine(profile)
    submit_btn = _FakeNode("ButtonControl", name="button-submit", is_enabled=True)
    fake_dialog = _FakeNode("GroupControl", automation_id="dialog-content", children=[submit_btn])
    fake_window = _FakeNode("WindowControl", name="ARKAS 4.3.3", children=[fake_dialog])
    state = {"dialog_checks": 0, "submitted": []}

    def fake_find_dialog(_win):
        state["dialog_checks"] += 1
        # Panggilan 1: cek modal awal (terbuka). Panggilan 2+: setelah submit (tertutup).
        return fake_dialog if state["dialog_checks"] == 1 else None

    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__ = lambda _s: None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__ = lambda *_a: False

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_find_open_dialog", side_effect=fake_find_dialog),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_click_explicit_submit", side_effect=lambda ctrl, _h: state["submitted"].append(ctrl.Name)),
        patch.object(engine, "_fill_kegiatan"),
        patch.object(engine, "_fill_rekening"),
        patch.object(engine, "_fill_uraian"),
        patch.object(engine, "_fill_harga_satuan"),
        patch.object(engine, "_fill_months"),
        patch.object(engine, "assert_arkas_focused"),
    ):
        report = engine.fill_item(
            {"action_type": "add", "uraian": "Kertas HVS", "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}]},
            auto_open_modal=True,
            auto_submit=True,
        )

    assert state["submitted"] == ["button-submit"]
    assert report.success is True
    assert report.status == "saved"
    assert "submit" in report.filled_fields


def test_auto_submit_blocks_destructive_buttons() -> None:
    engine = ArkasUiaEngine(_auto_profile())
    with patch.object(engine, "assert_arkas_focused"):
        for bad in ("Hapus", "Ya, Hapus", "button-cancel", "Batal", "Tutup"):
            with pytest.raises(ForbiddenActionError):
                engine._click_explicit_submit(SimpleNamespace(Name=bad, AutomationId=""), 123)


def test_auto_submit_stops_when_modal_does_not_close() -> None:
    profile = _auto_profile()
    engine = ArkasUiaEngine(profile)
    submit_btn = _FakeNode("ButtonControl", name="button-submit", is_enabled=True)
    fake_dialog = _FakeNode("GroupControl", automation_id="dialog-content", children=[submit_btn])
    fake_window = _FakeNode("WindowControl", name="ARKAS 4.3.3", children=[fake_dialog])

    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__ = lambda _s: None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__ = lambda *_a: False

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_find_open_dialog", return_value=fake_dialog),
        patch.object(engine, "_ensure_in_view"),
        patch.object(engine, "_click_explicit_submit"),
        patch.object(engine, "_fill_kegiatan"),
        patch.object(engine, "_fill_rekening"),
        patch.object(engine, "_fill_uraian"),
        patch.object(engine, "_fill_harga_satuan"),
        patch.object(engine, "_fill_months"),
        patch.object(engine, "assert_arkas_focused"),
    ):
        report = engine.fill_item(
            {"action_type": "add", "uraian": "Kertas HVS", "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}]},
            auto_open_modal=True,
            auto_submit=True,
        )

    assert report.success is False
    assert report.status == "error"
    assert report.stopped_at_field == "submit"


def test_auto_submit_proceeds_on_closest_satuan_but_stops_on_not_found() -> None:
    profile = _auto_profile()
    engine = ArkasUiaEngine(profile)
    submit_btn = _FakeNode("ButtonControl", name="button-submit", is_enabled=True)
    fake_dialog = _FakeNode("GroupControl", automation_id="dialog-content", children=[submit_btn])
    fake_window = _FakeNode("WindowControl", name="ARKAS 4.3.3", children=[fake_dialog])

    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__ = lambda _s: None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__ = lambda *_a: False

    # 1) closest satuan -> tetap simpan (status="saved") dengan warnings
    def fake_fill_months_closest(*_a, **_kw):
        engine._last_warnings.append("Satuan 'X' tidak ada — dipilih terdekat: 'Y'.")

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_find_open_dialog", return_value=fake_dialog),
        patch.object(engine, "_submit_and_confirm_close") as mock_submit,
        patch.object(engine, "_fill_kegiatan"),
        patch.object(engine, "_fill_rekening"),
        patch.object(engine, "_fill_uraian"),
        patch.object(engine, "_fill_harga_satuan"),
        patch.object(engine, "_fill_months", side_effect=fake_fill_months_closest),
        patch.object(engine, "assert_arkas_focused"),
    ):
        rep_ok = engine.fill_item(
            {"action_type": "add", "satuan": "X", "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}]},
            auto_open_modal=True,
            auto_submit=True,
        )

    assert rep_ok.success is True
    assert rep_ok.status == "saved"
    assert len(rep_ok.warnings) == 1
    mock_submit.assert_called_once()

    # 2) not_found satuan -> berhenti manual_required & TIDAK klik Simpan
    def fake_fill_months_missing(*_a, **_kw):
        engine._satuan_not_found = True
        engine._satuan_not_found_label = "SatuanAneh"

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_find_open_dialog", return_value=fake_dialog),
        patch.object(engine, "_submit_and_confirm_close") as mock_submit_blocked,
        patch.object(engine, "_fill_kegiatan"),
        patch.object(engine, "_fill_rekening"),
        patch.object(engine, "_fill_uraian"),
        patch.object(engine, "_fill_harga_satuan"),
        patch.object(engine, "_fill_months", side_effect=fake_fill_months_missing),
        patch.object(engine, "assert_arkas_focused"),
    ):
        rep_stop = engine.fill_item(
            {"action_type": "add", "satuan": "SatuanAneh", "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}]},
            auto_open_modal=True,
            auto_submit=True,
        )

    assert rep_stop.success is False
    assert rep_stop.status == "manual_required"
    mock_submit_blocked.assert_not_called()


def test_fill_single_field_never_auto_opens_or_submits() -> None:
    profile = _auto_profile()
    engine = ArkasUiaEngine(profile)
    fake_dialog = _FakeNode("GroupControl", automation_id="dialog-content")
    fake_window = _FakeNode("WindowControl", name="ARKAS 4.3.3", children=[fake_dialog])

    fake_auto = MagicMock()
    fake_auto.UIAutomationInitializerInThread.return_value.__enter__ = lambda _s: None
    fake_auto.UIAutomationInitializerInThread.return_value.__exit__ = lambda *_a: False

    with (
        patch.dict("sys.modules", {"uiautomation": fake_auto}),
        patch.object(engine, "find_arkas_window", return_value=fake_window),
        patch.object(engine, "_bring_to_front", return_value=123),
        patch.object(engine, "_resolve_form_root", return_value=fake_dialog),
        patch.object(engine, "assert_form_ready"),
        patch.object(engine, "_ensure_rkas_modal_open") as mock_open,
        patch.object(engine, "_submit_and_confirm_close") as mock_submit,
        patch.object(engine, "_fill_harga_satuan"),
        patch.object(engine, "assert_arkas_focused"),
    ):
        report = engine.fill_single_field(
            "harga_satuan",
            {"action_type": "add", "harga_satuan": 50000, "alokasi_bulanan": [{"bulan": "Januari", "jumlah": 1}]},
        )

    assert report.success is True
    assert report.status == "filled"
    mock_open.assert_not_called()
    mock_submit.assert_not_called()



