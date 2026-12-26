"""Pondasi generik Windows UI Automation (UIA) ARKAS 4 dengan safety guardrails penuh (reusable RKAS & BKU)."""

from __future__ import annotations

import ctypes
import threading
import time
from collections.abc import Callable
from dataclasses import dataclass, field
from typing import Any, Literal

from matcher import (
    MONTH_ALIASES,
    MatchResult,
    is_forbidden_button,
    normalize_text,
)
from uia_inspector import ensure_chromium_accessibility_awake, find_arkas_window_uia

VK_ESCAPE = 0x1B


class AutofillError(Exception):
    """Error dasar saat mengisi form ARKAS."""


class AutofillAbortedError(AutofillError):
    """Proses dihentikan pengguna (ESC atau tombol Batalkan)."""


class FocusLostError(AutofillError):
    """Fokus jendela berpindah keluar dari ARKAS saat auto-fill berlangsung."""


class FormNotReadyError(AutofillError):
    """Form Tambah/Ubah Kegiatan RKAS belum terbuka di ARKAS."""


class UraianManualRequiredError(AutofillError):
    """Uraian tidak cocok persis atau ambigu; pengguna harus memilih manual."""


class ForbiddenActionError(AutofillError):
    """Percobaan menyentuh tombol terlarang (Simpan / Hapus / button-submit)."""


class ElementNotFoundError(AutofillError):
    """Elemen UI target tidak ditemukan di form ARKAS."""


class FormSubmitError(AutofillError):
    """Tombol Simpan gagal diklik, tetap nonaktif, atau modal ARKAS gagal tertutup."""


@dataclass
class FillReport:
    success: bool
    status: Literal["saved", "filled", "manual_required", "aborted", "blocked", "error"]
    message: str
    filled_fields: list[str] = field(default_factory=list)
    stopped_at_field: str | None = None
    warnings: list[str] = field(default_factory=list)


def _is_escape_pressed() -> bool:
    try:
        return bool(ctypes.windll.user32.GetAsyncKeyState(VK_ESCAPE) & 0x8000)
    except Exception:
        return False


def _get_foreground_hwnd() -> int:
    try:
        return int(ctypes.windll.user32.GetForegroundWindow() or 0)
    except Exception:
        return 0


class ArkasUiaBase:
    """Pondasi UIA generik untuk jendela ARKAS 4 tanpa pernah menekan Simpan/Hapus/button-submit."""

    def __init__(
        self,
        profile: dict[str, Any],
        speed: str = "normal",
        on_log: Callable[[str, str], None] | None = None,
        stop_event: threading.Event | None = None,
    ) -> None:
        self.profile = profile
        self.speed = speed if speed in ("normal", "slow") else "normal"
        self.on_log = on_log
        self.stop_event = stop_event or threading.Event()
        self.forbidden_labels: list[str] = [
            str(lbl)
            for lbl in (
                profile.get("forbidden_button_labels")
                or ["button-submit", "Simpan", "Masukkan ke Anggaran", "Hapus", "Ya, Hapus"]
            )
        ]
        self._last_warnings: list[str] = []

    def _log(self, level: str, message: str) -> None:
        if self.on_log is not None:
            self.on_log(level, message)

    def _timing_sec(self, key: str, default_ms: int = 200) -> float:
        timings = (self.profile.get("timings_ms") or {}).get(self.speed) or {}
        ms = int(timings.get(key, default_ms))
        return max(0.05, ms / 1000.0)

    def check_abort(self) -> None:
        if self.stop_event.is_set() or _is_escape_pressed():
            raise AutofillAbortedError("Proses auto-fill dibatalkan oleh pengguna (ESC).")

    def assert_not_forbidden(self, control: Any) -> None:
        name = str(getattr(control, "Name", "") or "")
        auto_id = str(getattr(control, "AutomationId", "") or "")
        if is_forbidden_button(name, self.forbidden_labels) or is_forbidden_button(auto_id, self.forbidden_labels):
            label = name or auto_id
            raise ForbiddenActionError(
                f"Aksi diblokir oleh safety guardrail: tombol '{label}' termasuk daftar tombol terlarang."
            )

    def assert_arkas_focused(self, hwnd: int) -> None:
        if not hwnd:
            return
        fg = _get_foreground_hwnd()
        if fg and fg != hwnd:
            raise FocusLostError("Fokus berpindah keluar dari jendela ARKAS. Auto-fill dihentikan demi keamanan.")

    def _sleep_guarded(self, seconds: float, hwnd: int | None = None) -> None:
        deadline = time.monotonic() + max(0.0, seconds)
        while time.monotonic() < deadline:
            self.check_abort()
            if hwnd is not None:
                self.assert_arkas_focused(hwnd)
            time.sleep(min(0.05, max(0.01, deadline - time.monotonic())))

    def find_arkas_window(self) -> Any:
        window = find_arkas_window_uia(self.profile)
        if window is None:
            raise FormNotReadyError("Jendela ARKAS 4 tidak ditemukan. Pastikan aplikasi ARKAS 4.3.3 sedang terbuka.")
        ensure_chromium_accessibility_awake(window, timeout_sec=3.0)
        return window

    def _resolve_form_root(self, window: Any) -> Any:
        """Membatasi pencarian ke dalam modal dialog ARKAS (dialog-content / dialog-description)."""
        dialog_cfg = self.profile.get("dialog_root") or {}
        candidates = [
            str(dialog_cfg.get("automation_id") or "").strip(),
            str(dialog_cfg.get("fallback_automation_id") or "").strip(),
        ]
        for aid in candidates:
            if not aid:
                continue
            try:
                node = window.GroupControl(AutomationId=aid)
                if node.Exists(0.3, 0.1):
                    return node
            except Exception:
                continue
        return window

    def _bring_to_front(self, window: Any) -> int:
        hwnd = int(getattr(window, "NativeWindowHandle", 0) or 0)
        try:
            window.SetFocus()
        except Exception:
            pass
        if hwnd:
            try:
                ctypes.windll.user32.ShowWindow(hwnd, 9)  # SW_RESTORE bila minimized
                ctypes.windll.user32.SetForegroundWindow(hwnd)
            except Exception:
                pass
        self._sleep_guarded(self._timing_sec("after_focus", 150))
        return hwnd

    def assert_form_ready(self, form_root: Any) -> None:
        guard_cfg = self.profile.get("form_guard") or {}
        expected_ids = [str(x).strip() for x in (guard_cfg.get("expected_automation_ids") or []) if str(x).strip()]
        expected_labels = [str(x) for x in (guard_cfg.get("expected_labels") or []) if str(x).strip()]

        nodes = self._walk_controls(form_root, max_nodes=1200)
        if expected_ids:
            present_ids = {str(getattr(n, "AutomationId", "") or "").strip() for n in nodes}
            if all(eid in present_ids for eid in expected_ids):
                return

        if not expected_labels:
            return

        all_texts = [normalize_text(getattr(n, "Name", "")) for n in nodes if getattr(n, "Name", "")]
        matched = sum(
            1
            for expected in expected_labels
            if any(normalize_text(expected) in txt for txt in all_texts)
        )
        required_hits = min(len(expected_labels), max(2, len(expected_labels) - 1))
        if matched < required_hits:
            raise FormNotReadyError(
                "Silakan buka form Tambah/Ubah Kegiatan RKAS di ARKAS 4 terlebih dahulu sebelum menekan Isi Form."
            )

    def _walk_controls(self, root: Any, max_nodes: int = 5000, include_offscreen: bool = False) -> list[Any]:
        result: list[Any] = []
        stack = [root]
        while stack and len(result) < max_nodes:
            node = stack.pop()
            try:
                if not include_offscreen and getattr(node, "IsOffscreen", False):
                    continue
                result.append(node)
                for child in reversed(node.GetChildren()):
                    stack.append(child)
            except Exception:
                continue
        return result

    def _find_all_controls(
        self,
        root: Any,
        selector_key: str,
        occurrence_index: int = 0,
        include_offscreen: bool = False,
        extra_template_vars: dict[str, Any] | None = None,
    ) -> list[Any]:
        selectors = self.profile.get("selectors") or {}
        spec = selectors.get(selector_key)
        if not isinstance(spec, dict):
            raise ElementNotFoundError(f"Selector '{selector_key}' belum terdefinisi di profil JSON.")

        desired_type = str(spec.get("control_type") or "")
        automation_id_template = str(spec.get("automation_id_template") or "").strip()
        automation_id_prefix = str(spec.get("automation_id_prefix") or "").strip()
        automation_id = str(spec.get("automation_id") or "").strip()
        name_contains = [normalize_text(x) for x in (spec.get("name_contains") or []) if str(x).strip()]
        strategy = str(spec.get("strategy") or "direct")

        nodes = self._walk_controls(root, include_offscreen=include_offscreen)
        matches: list[Any] = []

        # 1. Template AutomationId dengan {index} (dan opsional {keg_index}, default 0), mis. "kegiatanList.0.uraianList.1.jumlah"
        if automation_id_template:
            target_aid = automation_id_template.replace("{index}", str(occurrence_index))
            if extra_template_vars:
                for var_name, var_val in extra_template_vars.items():
                    target_aid = target_aid.replace("{" + str(var_name) + "}", str(var_val))
            target_aid = target_aid.replace("{keg_index}", "0")
            for node in nodes:
                try:
                    if str(getattr(node, "AutomationId", "") or "").strip() == target_aid:
                        matches.append(node)
                except Exception:
                    continue

        # 2. AutomationId eksak
        if not matches and automation_id:
            for node in nodes:
                try:
                    if str(getattr(node, "AutomationId", "") or "").strip() == automation_id:
                        matches.append(node)
                except Exception:
                    continue

        # 3. Prefix AutomationId, mis. "headlessui-listbox-button-"
        if not matches and automation_id_prefix:
            for node in nodes:
                try:
                    aid = str(getattr(node, "AutomationId", "") or "").strip()
                    ctype = str(getattr(node, "ControlTypeName", "") or "")
                    if aid.startswith(automation_id_prefix) and (not desired_type or ctype == desired_type):
                        matches.append(node)
                except Exception:
                    continue

        # 4. Cocokkan ControlType + Name
        if not matches and name_contains:
            for node in nodes:
                try:
                    ctype = str(getattr(node, "ControlTypeName", "") or "")
                    name_norm = normalize_text(getattr(node, "Name", ""))
                    if desired_type and ctype == desired_type and any(p in name_norm for p in name_contains):
                        matches.append(node)
                except Exception:
                    continue

        # 5. Fallback label_sibling
        if not matches and strategy == "label_sibling" and name_contains:
            input_types = {desired_type, "EditControl", "ComboBoxControl"}
            for node in nodes:
                try:
                    name_norm = normalize_text(getattr(node, "Name", ""))
                    ctype = str(getattr(node, "ControlTypeName", "") or "")
                    if ctype not in ("TextControl", "GroupControl") or not any(p in name_norm for p in name_contains):
                        continue
                    parent = node.GetParentControl()
                    if not parent:
                        continue
                    for sib in parent.GetChildren():
                        sib_type = str(getattr(sib, "ControlTypeName", "") or "")
                        if sib_type in input_types and not getattr(sib, "IsOffscreen", False):
                            matches.append(sib)
                    if matches:
                        break
                except Exception:
                    continue

        return matches

    def _find_control(
        self,
        root: Any,
        selector_key: str,
        occurrence_index: int = 0,
        include_offscreen: bool = False,
        extra_template_vars: dict[str, Any] | None = None,
    ) -> Any:
        selectors = self.profile.get("selectors") or {}
        spec = selectors.get(selector_key)
        if not isinstance(spec, dict):
            raise ElementNotFoundError(f"Selector '{selector_key}' belum terdefinisi di profil JSON.")

        automation_id_template = str(spec.get("automation_id_template") or "").strip()
        click_parent_if_text = bool(spec.get("click_parent_if_text", False))

        matches = self._find_all_controls(
            root,
            selector_key,
            occurrence_index=occurrence_index,
            include_offscreen=include_offscreen,
            extra_template_vars=extra_template_vars,
        )
        resolved_index = 0 if (automation_id_template and matches) else occurrence_index

        if resolved_index < len(matches):
            found = matches[resolved_index]
            if click_parent_if_text and str(getattr(found, "ControlTypeName", "") or "") == "TextControl":
                try:
                    parent = found.GetParentControl()
                    if parent is not None:
                        self.assert_not_forbidden(parent)
                        return parent
                except ForbiddenActionError:
                    raise
                except Exception:
                    pass
            return found

        raise ElementNotFoundError(
            f"Elemen '{selector_key}' tidak ditemukan di form ARKAS 4. "
            "Coba gunakan fitur 'Inspeksi UI' untuk kalibrasi selector."
        )

    def _get_scroll_container(self, form_root: Any) -> Any:
        try:
            scroll_area = form_root.GroupControl(AutomationId="dialog-description")
            if scroll_area.Exists(0.2, 0.05):
                return scroll_area
        except Exception:
            pass
        return form_root

    def _is_inside_viewport(self, control: Any, scroll_rect: tuple[int, int, int, int] | None) -> bool:
        if bool(getattr(control, "IsOffscreen", False)):
            return False
        ctrl_rect = self._safe_rect(control)
        if ctrl_rect is None:
            return False
        if scroll_rect is None:
            return True
        _s_left, s_top, _s_right, s_bottom = scroll_rect
        _c_left, c_top, _c_right, c_bottom = ctrl_rect
        return c_top >= s_top + 10 and c_bottom <= s_bottom - 10

    def _ensure_in_view(self, control: Any, form_root: Any, hwnd: int) -> None:
        """
        Memastikan elemen benar-benar berada di dalam viewport aman dialog-description
        (baik scroll ke bawah untuk '+ Tambah Bulan' maupun scroll ke atas untuk 'Kegiatan').
        """
        scroll_area = self._get_scroll_container(form_root)
        scroll_rect = self._safe_rect(scroll_area)

        if self._is_inside_viewport(control, scroll_rect):
            return

        try:
            scroll_item = control.GetScrollItemPattern()
            if scroll_item is not None:
                scroll_item.ScrollIntoView()
                self._sleep_guarded(0.18, hwnd)
                if self._is_inside_viewport(control, scroll_rect):
                    return
        except Exception:
            pass

        try:
            import uiautomation as auto

            if scroll_rect is not None:
                s_left, s_top, s_right, s_bottom = scroll_rect
                auto.MoveTo((s_left + s_right) // 2, (s_top + s_bottom) // 2)
                self._sleep_guarded(0.06, hwnd)

            ctrl_rect = self._safe_rect(control)
            scroll_up = False
            if ctrl_rect is not None and scroll_rect is not None:
                scroll_up = ctrl_rect[1] < scroll_rect[1] + 10

            for _ in range(8):
                self.check_abort()
                self.assert_arkas_focused(hwnd)
                if scroll_up:
                    auto.WheelUp(wheelTimes=4)
                else:
                    auto.WheelDown(wheelTimes=4)
                self._sleep_guarded(0.18, hwnd)
                if self._is_inside_viewport(control, scroll_rect):
                    return
        except Exception:
            pass

    def _wait_until_enabled(
        self,
        form_root: Any,
        selector_key: str,
        hwnd: int,
        occurrence_index: int = 0,
        include_offscreen: bool = True,
        extra_template_vars: dict[str, Any] | None = None,
    ) -> Any:
        """Menunggu input yang awalnya disabled di ARKAS 4.3.3 sampai aktif setelah dropdown sebelumnya dipilih."""
        timeout = self._timing_sec("wait_enabled", 3000)
        poll = self._timing_sec("poll_interval", 150)
        deadline = time.monotonic() + timeout
        last_control: Any | None = None

        while time.monotonic() < deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            try:
                control = self._find_control(
                    form_root,
                    selector_key,
                    occurrence_index=occurrence_index,
                    include_offscreen=include_offscreen,
                    extra_template_vars=extra_template_vars,
                )
                last_control = control
                if bool(getattr(control, "IsEnabled", True)):
                    self._ensure_in_view(control, form_root, hwnd)
                    return control
            except ElementNotFoundError:
                pass
            self._sleep_guarded(poll, hwnd)

        if last_control is not None:
            raise ElementNotFoundError(
                f"Field '{selector_key}' masih terkunci (disabled) di ARKAS 4. Pastikan pilihan sebelumnya sudah benar."
            )
        raise ElementNotFoundError(f"Elemen '{selector_key}' tidak ditemukan atau belum aktif di form ARKAS 4.")

    def _safe_click(self, control: Any, hwnd: int, left_biased: bool = False) -> None:
        self.check_abort()
        self.assert_arkas_focused(hwnd)
        self.assert_not_forbidden(control)
        if left_biased:
            rect = self._safe_rect(control)
            if rect is not None and (rect[2] - rect[0]) > 240:
                try:
                    import uiautomation as auto

                    width = rect[2] - rect[0]
                    x = rect[0] + min(width // 2, 120)
                    y = (rect[1] + rect[3]) // 2
                    auto.Click(x, y)
                    return
                except Exception:
                    pass
        try:
            control.Click(simulateMove=False)
        except Exception:
            try:
                control.GetInvokePattern().Invoke()
            except Exception as exc:
                raise ElementNotFoundError(f"Gagal mengklik elemen '{getattr(control, 'Name', '')}': {exc}") from exc

    def _click_explicit_submit(self, control: Any, hwnd: int) -> None:
        """
        Mengklik tombol Simpan RKAS secara eksplisit (khusus alur Auto-Simpan RKAS).
        Tetap memblokir tombol destruktif/batal agar tidak pernah salah klik Hapus/Batal.
        """
        self.check_abort()
        self.assert_arkas_focused(hwnd)

        destructive_labels = ["hapus", "ya, hapus", "button-cancel", "batal", "tutup"]
        name = str(getattr(control, "Name", "") or "")
        auto_id = str(getattr(control, "AutomationId", "") or "")
        if is_forbidden_button(name, destructive_labels) or is_forbidden_button(auto_id, destructive_labels):
            label = name or auto_id
            raise ForbiddenActionError(
                f"Aksi simpan diblokir oleh safety guardrail: tombol '{label}' termasuk tombol destruktif/batal."
            )

        try:
            control.Click(simulateMove=False)
        except Exception:
            try:
                control.GetInvokePattern().Invoke()
            except Exception as exc:
                raise FormSubmitError(f"Gagal mengklik tombol Simpan '{name or auto_id}': {exc}") from exc

    def _type_or_paste(self, control: Any, text: str, hwnd: int, left_biased: bool = False) -> None:
        import pyperclip
        import uiautomation as auto

        self.check_abort()
        self.assert_arkas_focused(hwnd)
        self.assert_not_forbidden(control)

        try:
            control.SetFocus()
        except Exception:
            pass
        self._safe_click(control, hwnd, left_biased=left_biased)
        self._sleep_guarded(self._timing_sec("after_focus", 120), hwnd)

        old_clipboard = ""
        try:
            old_clipboard = pyperclip.paste()
        except Exception:
            pass

        try:
            auto.SendKeys("{Ctrl}a{Back}")
            self._sleep_guarded(0.06, hwnd)
            if text:
                pyperclip.copy(str(text))
                auto.SendKeys("{Ctrl}v")
            self._sleep_guarded(self._timing_sec("after_type", 300), hwnd)
        finally:
            try:
                pyperclip.copy(old_clipboard)
            except Exception:
                pass

    def _safe_rect(self, control: Any) -> tuple[int, int, int, int] | None:
        try:
            r = control.BoundingRectangle
            if r.right <= r.left or r.bottom <= r.top:
                return None
            return (int(r.left), int(r.top), int(r.right), int(r.bottom))
        except Exception:
            return None

    def _extract_subtree_text(self, node: Any, max_nodes: int = 24) -> str:
        """Menggabungkan seluruh TextControl keturunan (mis. <mark> '03.03' + '.12.' -> '03.03.12.')."""
        parts: list[str] = []
        stack = [node]
        visited = 0
        while stack and visited < max_nodes:
            cur = stack.pop()
            visited += 1
            try:
                ctype = str(getattr(cur, "ControlTypeName", "") or "")
                children = cur.GetChildren()
                if ctype == "TextControl":
                    name = str(getattr(cur, "Name", "") or "")
                    if name and not children:
                        parts.append(name)
                    elif name and not any(getattr(c, "Name", "") for c in children):
                        parts.append(name)
                for child in reversed(children):
                    stack.append(child)
            except Exception:
                continue
        return "".join(parts).strip()

    def _collect_arkas_grid_rows(self, nodes: list[Any], anchor_rect: tuple[int, int, int, int]) -> list[tuple[Any, str]]:
        """
        Membaca dropdown CSS-grid khas ARKAS 4.3.3 (overflow-y-scroll berisi sel-sel sejajar per baris).

        Menggabungkan potongan teks highlight (<mark>) di dalam sel Kode dan mengelompokkan
        sel yang sejajar secara vertikal menjadi satu opsi utuh: "03.03.12. | Program | Kegiatan".
        """
        a_left, _a_top, a_right, a_bottom = anchor_rect
        scroll_containers: list[Any] = []
        for node in nodes:
            try:
                cls = str(getattr(node, "ClassName", "") or "")
                if "overflow-y-scroll" not in cls or "overflow-hidden" in cls:
                    continue
                rect = self._safe_rect(node)
                if rect is None:
                    continue
                n_left, n_top, n_right, _n_bottom = rect
                # Container dropdown berada tepat di bawah input anchor
                if n_top < a_bottom - 6 or n_top > a_bottom + 120:
                    continue
                if n_right <= a_left + 10 or n_left >= a_right - 10:
                    continue
                scroll_containers.append(node)
            except Exception:
                continue

        if not scroll_containers:
            return []

        rows_out: list[tuple[Any, str]] = []
        seen_rows: set[str] = set()

        for container in scroll_containers:
            try:
                cells = container.GetChildren()
            except Exception:
                continue

            row_buckets: list[tuple[int, list[tuple[int, Any, str]]]] = []
            for cell in cells:
                rect = self._safe_rect(cell)
                if rect is None:
                    continue
                c_left, c_top, _c_right, _c_bottom = rect
                cell_text = self._extract_subtree_text(cell)
                if not cell_text:
                    continue

                # Kelompokkan sel dengan rect.top berdekatan (<= 8px) sebagai 1 baris
                placed = False
                for bucket_idx, (bucket_top, items) in enumerate(row_buckets):
                    if abs(c_top - bucket_top) <= 8:
                        items.append((c_left, cell, cell_text))
                        placed = True
                        break
                if not placed:
                    row_buckets.append((c_top, [(c_left, cell, cell_text)]))

            for _top, items in sorted(row_buckets, key=lambda b: b[0]):
                items.sort(key=lambda x: x[0])
                row_label = " | ".join(text for _, _, text in items).strip()
                if not row_label or row_label in seen_rows:
                    continue
                seen_rows.add(row_label)
                # Gunakan sel pertama (kolom kode/uraian) sebagai target klik
                rows_out.append((items[0][1], row_label))

        return rows_out

    def _collect_dropdown_options(self, root: Any, anchor_control: Any | None = None) -> list[tuple[Any, str]]:
        """
        Mengumpulkan opsi dropdown aktif dari jendela/modal ARKAS 4.3.3.

        Prioritas 1: ListItemControl / MenuItemControl / DataItemControl (Headless UI Listbox / ARIA).
        Prioritas 2: CSS-grid dropdown ARKAS 4.3.3 (rekonstruksi baris + gabung highlight <mark>).
        Prioritas 3: Fallback elemen teks/tombol tepat di bawah anchor_control.
        """
        nodes = self._walk_controls(root, max_nodes=3000)

        primary: list[tuple[Any, str]] = []
        seen: set[str] = set()
        for node in nodes:
            try:
                ctype = str(getattr(node, "ControlTypeName", "") or "")
                if ctype not in ("ListItemControl", "MenuItemControl", "DataItemControl"):
                    continue
                label = str(getattr(node, "Name", "") or "").strip()
                if not label or label in seen:
                    continue
                seen.add(label)
                primary.append((node, label))
            except Exception:
                continue

        if primary:
            return primary

        if anchor_control is None:
            return []

        anchor_rect = self._safe_rect(anchor_control)
        if anchor_rect is None:
            return []

        grid_rows = self._collect_arkas_grid_rows(nodes, anchor_rect)
        if grid_rows:
            return grid_rows

        a_left, _a_top, a_right, a_bottom = anchor_rect
        fallback: list[tuple[Any, str]] = []
        seen_fb: set[str] = set()
        static_labels = {
            "dianggarkan untuk bulan",
            "tambah bulan",
            "+ tambah bulan",
            "batal",
            "satuan",
            "jumlah",
            "harga satuan",
            "harga satuan yang dianggarkan",
            "uraian",
            "rekening belanja",
            "kegiatan",
        }

        for node in nodes:
            try:
                ctype = str(getattr(node, "ControlTypeName", "") or "")
                if ctype not in ("TextControl", "ButtonControl"):
                    continue
                label = str(getattr(node, "Name", "") or "").strip()
                if not label or len(label) < 2 or label in seen_fb:
                    continue
                if is_forbidden_button(label, self.forbidden_labels):
                    continue
                label_norm = normalize_text(label)
                if label_norm in static_labels or label_norm.startswith("rp ") or label_norm in MONTH_ALIASES:
                    continue
                rect = self._safe_rect(node)
                if rect is None:
                    continue
                n_left, n_top, n_right, n_bottom = rect
                # Harus berada di bawah input (bukan teks di dalam EditControl) dan tumpang tindih horizontal
                if n_top < a_bottom - 1 or n_top > a_bottom + 420:
                    continue
                if n_right <= a_left + 10 or n_left >= a_right - 10:
                    continue
                if n_bottom - n_top > 90:
                    continue
                seen_fb.add(label)
                fallback.append((node, label))
            except Exception:
                continue

        return fallback

    def _wait_and_match_dropdown(
        self,
        root: Any,
        hwnd: int,
        matcher_fn: Callable[[list[str]], MatchResult],
        anchor_control: Any | None = None,
    ) -> tuple[Any | None, MatchResult]:
        timeout = self._timing_sec("dropdown_wait", 2500)
        poll = self._timing_sec("poll_interval", 150)
        deadline = time.monotonic() + timeout
        last_result = MatchResult(status="not_found")

        while time.monotonic() < deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)

            option_pairs = self._collect_dropdown_options(root, anchor_control=anchor_control)
            if option_pairs:
                labels = [lbl for _, lbl in option_pairs]
                result = matcher_fn(labels)
                last_result = result
                if result.status == "exact" and result.index is not None:
                    return option_pairs[result.index][0], result
                if result.status == "ambiguous":
                    return None, result

            self._sleep_guarded(poll, hwnd)

        return None, last_result
