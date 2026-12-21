"""Helper interaksi popup react-datepicker dan listbox Headless UI untuk ARKAS 4.3.3."""

from __future__ import annotations

import re
import time
from typing import Any

from bku_matcher import MONTH_ID_NAMES, format_bku_date, parse_iso_date_parts
from matcher import normalize_text
from uia_base import ElementNotFoundError

MONTH_EN_NAMES = {
    1: "january",
    2: "february",
    3: "march",
    4: "april",
    5: "may",
    6: "june",
    7: "july",
    8: "august",
    9: "september",
    10: "october",
    11: "november",
    12: "december",
}

MONTH_NAME_TO_NUM: dict[str, int] = {
    **{v.lower(): k for k, v in MONTH_ID_NAMES.items()},
    **{v.lower(): k for k, v in MONTH_EN_NAMES.items()},
    "agt": 8,
    "agu": 8,
    "okt": 10,
    "nop": 11,
    "des": 12,
    "jan": 1,
    "feb": 2,
    "mar": 3,
    "apr": 4,
    "mei": 5,
    "may": 5,
    "jun": 6,
    "jul": 7,
    "aug": 8,
    "sep": 9,
    "oct": 10,
    "nov": 11,
    "dec": 12,
}


def parse_datepicker_month_year(header_text: str) -> tuple[int, int] | None:
    """
    Mem-parse indikator bulan kalender react-datepicker:
    - format ISO ListControl ARKAS 4.3.3: 'month 2026-10' -> (2026, 10)
    - format header teks: 'Oktober 2026' atau 'September 2026' -> (2026, 10)
    """
    raw = str(header_text or "").strip()
    if not raw:
        return None
    m_iso = re.search(r"\b(\d{4})-(\d{1,2})\b", raw)
    if m_iso:
        year, month = int(m_iso.group(1)), int(m_iso.group(2))
        if 1 <= month <= 12:
            return (year, month)
    norm = normalize_text(raw)
    m = re.search(r"([a-z]+)\s+(\d{4})", norm)
    if not m:
        return None
    month_num = MONTH_NAME_TO_NUM.get(m.group(1))
    if not month_num:
        return None
    return (int(m.group(2)), month_num)


def matches_jenis_option(option_text: str, targets: list[str]) -> bool:
    """
    Mencocokkan teks opsi dropdown Headless UI Jenis Transaksi ARKAS 4.3.3.
    Live option strings berupa 'Tunai Saldo Tunai : Rp 0' dan 'Nontunai Saldo Nontunai : Rp 150.000'.
    Prefix matching menjamin 'Nontunai...' tidak pernah false-match ke 'Tunai'.
    """
    norm = normalize_text(option_text)
    if not norm:
        return False
    compact = norm.replace(" ", "").replace("-", "")
    for target in targets:
        t_norm = normalize_text(target)
        if not t_norm:
            continue
        t_compact = t_norm.replace(" ", "").replace("-", "")
        if compact == t_compact or compact.startswith(t_compact) or norm.startswith(t_norm + " "):
            return True
    return False


def navigate_datepicker_to_month(
    engine: Any,
    form_root: Any,
    window: Any,
    hwnd: int,
    target_year: int,
    target_month: int,
) -> bool:
    """
    Menavigasi popup react-datepicker ke (target_year, target_month).
    Mendukung header standar react-datepicker MAUPUN custom header ARKAS 4.3.3.
    """
    for attempt in range(24):
        engine.check_abort()
        header_text = ""
        month_name_text = ""
        next_btn = None
        prev_btn = None
        header_node = None

        mount_deadline = time.monotonic() + (0.5 if attempt == 0 else 0.0)
        while True:
            for scope in (form_root, window):
                nodes = engine._walk_controls(scope, max_nodes=1200)
                for node in nodes:
                    cls = str(getattr(node, "ClassName", "") or "")
                    if "react-datepicker__month" in cls and "react-datepicker__month-" not in cls and not month_name_text:
                        cand = str(getattr(node, "Name", "") or "").strip()
                        if parse_datepicker_month_year(cand) is not None:
                            month_name_text = cand
                    elif "react-datepicker__current-month" in cls and not header_text:
                        header_text = str(getattr(node, "Name", "") or "").strip() or engine._extract_subtree_text(node)
                    elif "react-datepicker__navigation--next" in cls and next_btn is None:
                        next_btn = node
                    elif "react-datepicker__navigation--previous" in cls and prev_btn is None:
                        prev_btn = node
                    elif "react-datepicker__header" in cls and header_node is None:
                        header_node = node
                if (month_name_text or header_text) and ((next_btn is not None and prev_btn is not None) or header_node is not None):
                    break
            if month_name_text or header_text or time.monotonic() >= mount_deadline:
                break
            time.sleep(0.05)

        if (prev_btn is None or next_btn is None) and header_node is not None:
            hdr_buttons: list[tuple[int, Any]] = []
            for child in engine._walk_controls(header_node, max_nodes=60, include_offscreen=True):
                if str(getattr(child, "ControlTypeName", "") or "") == "ButtonControl":
                    rect = engine._safe_rect(child)
                    hdr_buttons.append((rect[0] if rect is not None else 0, child))
            hdr_buttons.sort(key=lambda x: x[0])
            if len(hdr_buttons) >= 2:
                if prev_btn is None:
                    prev_btn = hdr_buttons[0][1]
                if next_btn is None:
                    next_btn = hdr_buttons[-1][1]

        indicator_text = month_name_text or header_text
        parsed = parse_datepicker_month_year(indicator_text)
        if parsed is None:
            return True

        cal_year, cal_month = parsed
        diff = (target_year - cal_year) * 12 + (target_month - cal_month)
        if diff == 0:
            return True
        if abs(diff) > 24:
            return False

        nav_btn = next_btn if diff > 0 else prev_btn
        if nav_btn is None:
            return False
        engine._safe_click(nav_btn, hwnd)
        engine._sleep_guarded(0.15, hwnd)

    return False


def fill_react_datepicker(
    engine: Any,
    form_root: Any,
    window: Any,
    hwnd: int,
    selector_key: str,
    iso_date: str,
    label: str,
    occurrence_index: int = 0,
) -> bool:
    """Mengisi input react-datepicker ARKAS 4.3.3 dengan navigasi bulan & pilih hari pada popup atau ketik DD/MM/YYYY + Tab."""
    parts = parse_iso_date_parts(iso_date)
    formatted = format_bku_date(iso_date)
    if not formatted:
        return False

    try:
        ctrl = engine._find_control(form_root, selector_key, occurrence_index=occurrence_index, include_offscreen=True)
    except ElementNotFoundError:
        engine._last_warnings.append(f"Field '{label}' ({selector_key}) tidak ditemukan — isi manual ({formatted}).")
        return False

    engine._ensure_in_view(ctrl, form_root, hwnd)
    engine._log("info", f"Mengisi {label}: {formatted}")
    engine._safe_click(ctrl, hwnd, left_biased=True)
    engine._sleep_guarded(engine._timing_sec("after_focus", 150), hwnd)

    if parts is not None:
        day, month_name, year = parts
        target_month = MONTH_NAME_TO_NUM.get(month_name.lower(), 0)
        month_ready = True
        if target_month:
            month_ready = navigate_datepicker_to_month(engine, form_root, window, hwnd, year, target_month)

        if month_ready:
            deadline = time.monotonic() + 0.8
            while time.monotonic() < deadline:
                engine.check_abort()
                for scope in (form_root, window):
                    for node in engine._walk_controls(scope, max_nodes=1200):
                        cls = str(getattr(node, "ClassName", "") or "")
                        if "react-datepicker__day" not in cls:
                            continue
                        if "outside-month" in cls or "disabled" in cls or "day-names" in cls:
                            continue
                        name = str(getattr(node, "Name", "") or "").strip()
                        day_cls = f"react-datepicker__day--{day:03d}"
                        if (
                            day_cls in cls
                            or name == str(day)
                            or f" {day}," in name
                            or f" {day} " in name
                            or re.search(rf"(?<!\d){day}(?:st|nd|rd|th)?(?!\d)", name) is not None
                        ):
                            try:
                                engine._safe_click(node, hwnd)
                                engine._sleep_guarded(engine._timing_sec("after_select", 250), hwnd)
                                return True
                            except Exception:
                                pass
                time.sleep(0.1)
        else:
            engine._last_warnings.append(
                f"Gagal berpindah bulan kalender '{label}' ke {formatted} — pastikan tanggalnya sesuai."
            )

    # Fallback: ketik langsung DD/MM/YYYY lalu Tab (JANGAN kirim Enter atau ESC!)
    try:
        import uiautomation as auto

        engine._type_or_paste(ctrl, formatted, hwnd, left_biased=True)
        auto.SendKeys("{Tab}")
        engine._sleep_guarded(engine._timing_sec("after_select", 250), hwnd)
        return True
    except Exception:
        engine._last_warnings.append(f"Tanggal '{label}' ({formatted}) perlu dicek manual.")
        return False


def select_headless_listbox(
    engine: Any,
    form_root: Any,
    window: Any,
    hwnd: int,
    btn: Any,
    target_labels: list[str],
    field_label: str,
) -> bool:
    """Memilih opsi dari ListControl Headless UI (headlessui-listbox-options-*)."""
    engine._safe_click(btn, hwnd, left_biased=True)
    engine._sleep_guarded(engine._timing_sec("after_focus", 150), hwnd)

    deadline = time.monotonic() + engine._timing_sec("dropdown_wait", 2500)
    poll = engine._timing_sec("poll_interval", 150)

    while time.monotonic() < deadline:
        engine.check_abort()
        engine.assert_arkas_focused(hwnd)
        for scope in (form_root, window):
            for node in engine._walk_controls(scope, max_nodes=2500):
                aid = str(getattr(node, "AutomationId", "") or "")
                if not aid.startswith("headlessui-listbox-options-"):
                    continue
                for item in engine._walk_controls(node, max_nodes=120, include_offscreen=True):
                    ctype = str(getattr(item, "ControlTypeName", "") or "")
                    if ctype not in ("ListItemControl", "OptionControl", "MenuItemControl"):
                        continue
                    raw_name = str(getattr(item, "Name", "") or "").strip()
                    item_text = raw_name or engine._extract_subtree_text(item)
                    if matches_jenis_option(item_text, target_labels):
                        engine._safe_click(item, hwnd, left_biased=True)
                        engine._sleep_guarded(engine._timing_sec("after_select", 250), hwnd)
                        return True
        engine._sleep_guarded(poll, hwnd)

    engine._last_warnings.append(f"Opsi {field_label} belum terpilih otomatis — cek manual.")
    return False
