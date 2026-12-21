"""Mesin Auto-Fill BKU / Penatausahaan (form-tambah-pembelanjaan) ARKAS 4.3.3 terkalibrasi live."""

from __future__ import annotations

import time
from typing import Any

from bku_matcher import (
    format_bku_date,
    format_bku_nominal,
    format_rupiah_plain,
    group_bku_items_by_kegiatan_rekening,
    normalize_jenis_transaksi,
    normalize_npwp,
)
from datepicker_uia import (
    fill_react_datepicker as _fill_react_datepicker_impl,
    matches_jenis_option as _matches_jenis_option,
    navigate_datepicker_to_month as _navigate_datepicker_to_month_impl,
    parse_datepicker_month_year as _parse_datepicker_month_year,
    select_headless_listbox as _select_headless_listbox_impl,
)
from matcher import (
    match_code_option,
    match_uraian_option,
    normalize_text,
)
from uia_base import (
    ArkasUiaBase,
    AutofillAbortedError,
    AutofillError,
    ElementNotFoundError,
    FillReport,
    FocusLostError,
    ForbiddenActionError,
    UraianManualRequiredError,
)

DEFAULT_BKU_FORBIDDEN = [
    "button-submit",
    "Simpan",
    "Simpan Pembelanjaan",
    "Hapus",
    "Ya, Hapus",
    "Tutup BKU",
]

STEPPER_LABELS_DEFAULT = {
    1: "detail transaksi",
    2: "detail barang/jasa",
    3: "perhitungan pajak",
}


def _build_bku_scoped_profile(profile: dict[str, Any]) -> dict[str, Any]:
    """Menyusun view profil khusus BKU agar seluruh selector & guardrails diwarisi rapi oleh ArkasUiaBase."""
    bku_cfg = profile.get("bku") if isinstance(profile.get("bku"), dict) else {}
    base_forbidden = list(profile.get("forbidden_button_labels") or [])
    bku_forbidden = list(bku_cfg.get("forbidden_button_labels") or DEFAULT_BKU_FORBIDDEN)
    merged_forbidden: list[str] = []
    for lbl in [*base_forbidden, *bku_forbidden, *DEFAULT_BKU_FORBIDDEN]:
        s = str(lbl).strip()
        if s and s not in merged_forbidden:
            merged_forbidden.append(s)

    return {
        "window": profile.get("window") or {"title_contains": ["ARKAS"], "process_name_contains": ["arkas_desktop"]},
        "dialog_root": bku_cfg.get("dialog_root") or profile.get("dialog_root") or {},
        "form_guard": {"expected_labels": []},
        "forbidden_button_labels": merged_forbidden,
        "selectors": bku_cfg.get("selectors") or {},
        "timings_ms": profile.get("timings_ms") or {},
    }


class ArkasBkuUiaEngine(ArkasUiaBase):
    """
    Mengisi form multi-langkah 'form-tambah-pembelanjaan' BKU di ARKAS 4.3.3:
    Langkah 1 (Detail Transaksi) -> Lanjut -> Langkah 2 (Detail Barang/Jasa) -> Lanjut -> Langkah 3 (Perhitungan Pajak).

    PENTING (Safety Gate):
    Di ARKAS 4.3.3, tombol kanan bawah pada Langkah 1, 2, dan 3 sama-sama bernama 'button-submit'.
    Helper HANYA diizinkan menekannya ketika _detect_active_step() membuktikan status aktif adalah
    Langkah 1 atau Langkah 2. Pada Langkah 3 ('Perhitungan Pajak'), klik otomatis DIBLOKIR MUTLAK.
    """

    def __init__(self, profile: dict[str, Any], speed: str = "normal", on_log=None, stop_event=None) -> None:
        self.raw_profile = profile
        bku_cfg = profile.get("bku") if isinstance(profile.get("bku"), dict) else {}
        raw_stepper = bku_cfg.get("stepper_labels") or {}
        self.stepper_labels: dict[int, str] = {
            int(k): normalize_text(v) for k, v in raw_stepper.items() if str(k).isdigit()
        } or dict(STEPPER_LABELS_DEFAULT)
        super().__init__(
            _build_bku_scoped_profile(profile),
            speed=speed,
            on_log=on_log,
            stop_event=stop_event,
        )

    def _detect_active_step(self, form_root: Any) -> int | None:
        """
        Mendeteksi langkah aktif (1, 2, atau 3) dari warna stepper 'text-blue-700' pada dialog-title
        ARKAS 4.3.3, dengan fallback berbasis AutomationId konten aktif.
        """
        title_root = form_root
        try:
            cand = form_root.GroupControl(AutomationId="dialog-title")
            if hasattr(cand, "Exists") and cand.Exists(0.15, 0.05):
                title_root = cand
        except Exception:
            pass

        nodes = self._walk_controls(title_root, max_nodes=350, include_offscreen=True)
        for node in nodes:
            try:
                cls = str(getattr(node, "ClassName", "") or "")
                if "text-blue-700" not in cls:
                    continue
                child_texts = " ".join(
                    normalize_text(getattr(c, "Name", "") or "") for c in node.GetChildren()
                ).strip()
                node_text = normalize_text(getattr(node, "Name", "") or "")
                combined = f"{node_text} {child_texts}".strip()
                for step_num, label in self.stepper_labels.items():
                    if label and label in combined:
                        return step_num
            except Exception:
                continue

        # Fallback: inspeksi elemen unik tiap langkah (prioritaskan Langkah 3 agar node offscreen Langkah 1/2 tidak menutupi)
        all_nodes = self._walk_controls(form_root, max_nodes=1200, include_offscreen=True)
        aids = {str(getattr(n, "AutomationId", "") or "").strip() for n in all_nodes}
        names = {normalize_text(getattr(n, "Name", "") or "") for n in all_nodes}
        if "total transaksi" in names or "total harga bersih" in names:
            return 3
        if "transactionDate" in aids or "storeName" in aids:
            return 1
        if "noNota" in aids or "kegiatanList.0.kegiatan" in aids or "shoppingDate" in aids:
            return 2
        return None

    def _click_next_step(self, form_root: Any, hwnd: int, expected_next_step: int) -> None:
        """
        Menekan 'button-submit' HANYA saat terbukti berada di Langkah 1 (->2) atau Langkah 2 (->3)
        dan label tombolnya bukan 'Simpan'. Pada Langkah 3 ('Perhitungan Pajak') atau status tidak dikenal,
        langsung melempar ForbiddenActionError.
        """
        active = self._detect_active_step(form_root)
        if active not in (1, 2) or expected_next_step not in (2, 3) or active >= expected_next_step:
            raise ForbiddenActionError(
                "Aksi diblokir oleh safety guardrail: tombol Simpan (Langkah 3) tidak boleh ditekan otomatis."
            )

        btn = self._find_control(form_root, "step_action_button", include_offscreen=True)
        btn_text = normalize_text(f"{getattr(btn, 'Name', '') or ''} {self._extract_subtree_text(btn)}")
        if "simpan" in btn_text:
            raise ForbiddenActionError(
                "Aksi diblokir oleh safety guardrail: tombol Simpan tidak boleh ditekan otomatis."
            )
        self.check_abort()
        self.assert_arkas_focused(hwnd)

        self._log("info", f"Klik 'Lanjut' dari Langkah {active} ke Langkah {expected_next_step}...")
        try:
            btn.GetInvokePattern().Invoke()
        except Exception:
            try:
                btn.Click(simulateMove=False)
            except Exception as exc:
                raise ElementNotFoundError(f"Gagal mengklik tombol Lanjut: {exc}") from exc

        deadline = time.monotonic() + 3.5
        while time.monotonic() < deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            if self._detect_active_step(form_root) == expected_next_step:
                self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                return
            time.sleep(0.15)

        raise AutofillError(
            f"Form ARKAS belum berpindah ke Langkah {expected_next_step} — "
            f"periksa field wajib pada Langkah {active} (mis. Tanggal, Jenis Transaksi, Nama Toko, atau NPWP)."
        )

    def _resolve_checkbox_visual_node(self, cb_node: Any) -> Any:
        """Mengembalikan wrapper visual Checkbox-module_checkbox bila ada (rect selalu sinkron saat scroll)."""
        try:
            parent = cb_node.GetParentControl()
            if parent is not None and "checkbox-module_checkbox" in str(getattr(parent, "ClassName", "") or "").lower():
                return parent
        except Exception:
            pass
        return cb_node

    def _click_checkbox_wrapper(
        self,
        cb_node: Any,
        form_root: Any,
        hwnd: int,
        desired_checked: bool = True,
    ) -> bool:
        """Klik wrapper Checkbox-module_checkbox karena input checkbox ARKAS 4.3.3 berukuran 2x2px."""
        target_state = 1 if desired_checked else 0
        toggle_pattern = None
        try:
            toggle_pattern = cb_node.GetTogglePattern()
            if toggle_pattern.ToggleState == target_state:
                return False
        except Exception:
            toggle_pattern = None

        click_target = self._resolve_checkbox_visual_node(cb_node)
        self._ensure_in_view(click_target, form_root, hwnd)
        self._safe_click(click_target, hwnd)
        self._sleep_guarded(self._timing_sec("after_select", 200), hwnd)

        if toggle_pattern is not None:
            try:
                if toggle_pattern.ToggleState != target_state:
                    try:
                        toggle_pattern.Toggle()
                    except Exception:
                        self._safe_click(click_target, hwnd)
                    self._sleep_guarded(self._timing_sec("after_select", 200), hwnd)
            except Exception:
                pass
        return True

    def _find_checkbox_near_text(self, form_root: Any, needle: str) -> Any | None:
        """Mencari CheckBoxControl di baris horizontal yang sama dengan teks label (mis. 'tidak memiliki NPWP')."""
        needle_norm = normalize_text(needle)
        nodes = self._walk_controls(form_root, max_nodes=3500, include_offscreen=True)

        # Gabungkan teks baris per rect.top karena ARKAS memecah kalimat menjadi beberapa TextControl
        text_nodes: list[tuple[tuple[int, int, int, int], str]] = []
        checkboxes: list[tuple[tuple[int, int, int, int] | None, Any]] = []
        for node in nodes:
            ctype = str(getattr(node, "ControlTypeName", "") or "")
            if ctype == "CheckBoxControl":
                visual_node = self._resolve_checkbox_visual_node(node)
                cb_rect = self._safe_rect(visual_node) or self._safe_rect(node)
                checkboxes.append((cb_rect, node))
            elif ctype == "TextControl":
                rect = self._safe_rect(node)
                name = str(getattr(node, "Name", "") or "")
                if rect is not None and name.strip():
                    text_nodes.append((rect, name))

        # Kelompokkan teks yang sejajar vertikal (<= 10px)
        line_buckets: list[tuple[int, list[tuple[int, str]]]] = []
        for rect, txt in text_nodes:
            top = rect[1]
            placed = False
            for _idx, (b_top, parts) in enumerate(line_buckets):
                if abs(top - b_top) <= 10:
                    parts.append((rect[0], txt))
                    placed = True
                    break
            if not placed:
                line_buckets.append((top, [(rect[0], txt)]))

        target_top: int | None = None
        for b_top, parts in line_buckets:
            parts.sort(key=lambda x: x[0])
            line_text = normalize_text(" ".join(p[1] for p in parts))
            if needle_norm in line_text:
                target_top = b_top
                break

        if target_top is None:
            return None

        best_cb = None
        best_dist = 9999
        for cb_rect, cb in checkboxes:
            if cb_rect is None:
                continue
            dist = abs(cb_rect[1] - target_top)
            if dist <= 28 and dist < best_dist:
                best_dist = dist
                best_cb = cb
        return best_cb

    def _navigate_datepicker_to_month(
        self,
        form_root: Any,
        window: Any,
        hwnd: int,
        target_year: int,
        target_month: int,
    ) -> bool:
        return _navigate_datepicker_to_month_impl(self, form_root, window, hwnd, target_year, target_month)

    def _fill_react_datepicker(
        self,
        form_root: Any,
        window: Any,
        hwnd: int,
        selector_key: str,
        iso_date: str,
        label: str,
        occurrence_index: int = 0,
    ) -> bool:
        return _fill_react_datepicker_impl(
            self, form_root, window, hwnd, selector_key, iso_date, label, occurrence_index=occurrence_index
        )

    def _select_headless_listbox(
        self,
        form_root: Any,
        window: Any,
        hwnd: int,
        btn: Any,
        target_labels: list[str],
        field_label: str,
    ) -> bool:
        return _select_headless_listbox_impl(self, form_root, window, hwnd, btn, target_labels, field_label)

    def _dismiss_store_dropdown(self, form_root: Any, hwnd: int) -> None:
        """
        Menutup popup autocomplete pada storeName tanpa mengirim {Esc} (karena Esc menutup modal ARKAS).
        Klik teks label statis 'Nama Toko/Badan Usaha' (fallback: 'Detail Transaksi').
        """
        target_label = None
        for needle in ("nama toko/badan usaha", "detail transaksi"):
            for node in self._walk_controls(form_root, max_nodes=600, include_offscreen=True):
                if str(getattr(node, "ControlTypeName", "") or "") != "TextControl":
                    continue
                if needle in normalize_text(getattr(node, "Name", "") or ""):
                    target_label = node
                    break
            if target_label is not None:
                break

        if target_label is not None:
            try:
                self._ensure_in_view(target_label, form_root, hwnd)
                self._safe_click(target_label, hwnd)
                self._sleep_guarded(0.18, hwnd)
            except Exception:
                pass

    def _try_fill_optional_input(
        self,
        form_root: Any,
        hwnd: int,
        selector_key: str,
        value: str,
        label: str,
        occurrence_index: int = 0,
    ) -> bool:
        if not value:
            return False
        try:
            ctrl = self._find_control(form_root, selector_key, occurrence_index=occurrence_index, include_offscreen=True)
        except ElementNotFoundError:
            self._log("warning", f"Field opsional '{label}' ({selector_key}) belum terdeteksi — dilewati.")
            return False
        if not bool(getattr(ctrl, "IsEnabled", True)):
            return False
        self._ensure_in_view(ctrl, form_root, hwnd)
        self._log("info", f"Mengisi {label}: {value}")
        self._type_or_paste(ctrl, value, hwnd, left_biased=True)

        # Verifikasi nilai melalui ValuePattern bila tersedia; ulang sekali jika masih kosong
        try:
            current_val = ctrl.GetValuePattern().Value
            if current_val is not None and str(current_val).strip() == "":
                self._ensure_in_view(ctrl, form_root, hwnd)
                self._type_or_paste(ctrl, value, hwnd, left_biased=True)
        except Exception:
            pass
        return True

    def _fill_step_nota(self, form_root: Any, window: Any, hwnd: int, tx: dict[str, Any]) -> None:
        """Langkah 1 ('Detail Transaksi'): SIPLah, tanggal, Tunai/Nontunai, non-store checkbox, toko/penerima, alamat, telepon, NPWP."""
        if bool(tx.get("is_siplah")):
            try:
                cb = self._find_control(form_root, "siplah_checkbox", include_offscreen=True)
                self._log("info", "Menandai transaksi SIPLah.")
                self._click_checkbox_wrapper(cb, form_root, hwnd, desired_checked=True)
            except ElementNotFoundError:
                self._last_warnings.append("Status checkbox SIPLah perlu dicek manual.")

        iso_date = str(tx.get("tanggal") or "").strip()
        if iso_date:
            self._fill_react_datepicker(form_root, window, hwnd, "tanggal_transaksi_input", iso_date, "Tanggal Transaksi")

        jenis = normalize_jenis_transaksi(tx.get("jenis_transaksi"))
        targets = ["nontunai", "non tunai", "non-tunai"] if jenis == "non_tunai" else ["tunai"]
        try:
            jenis_btn = self._find_control(form_root, "jenis_transaksi_select", occurrence_index=0, include_offscreen=True)
            current_name = str(getattr(jenis_btn, "Name", "") or "").strip()
            already_ok = _matches_jenis_option(current_name, targets)
            if not already_ok:
                self._ensure_in_view(jenis_btn, form_root, hwnd)
                self._log("info", f"Memilih Jenis Transaksi: {'Nontunai' if jenis == 'non_tunai' else 'Tunai'}")
                self._select_headless_listbox(form_root, window, hwnd, jenis_btn, targets, "Jenis Transaksi")
        except ElementNotFoundError:
            self._last_warnings.append("Dropdown Jenis Transaksi tidak ditemukan — pilih manual.")

        nama_toko = str(tx.get("nama_toko") or "").strip()
        nama_penerima = str(tx.get("nama_penerima_pembayaran") or "").strip()
        is_non_store = (not nama_toko) and bool(nama_penerima)

        # Toggle 'tidak memiliki toko/badan usaha' SEBELUM mengisi toko/penerima dan NPWP
        # karena ARKAS 4.3.3 mereset status checkbox NPWP saat mode toko/perorangan berubah.
        non_store_cb = self._find_checkbox_near_text(form_root, "tidak memiliki toko")
        if non_store_cb is not None:
            action_label = "Mencentang" if is_non_store else "Memastikan tidak tercentang"
            self._log("info", f"{action_label} 'tidak memiliki toko/badan usaha'.")
            self._click_checkbox_wrapper(non_store_cb, form_root, hwnd, desired_checked=is_non_store)

        entity_name = nama_penerima if is_non_store else nama_toko
        entity_label = "Nama Orang Penerima Pembayaran" if is_non_store else "Nama Toko/Badan Usaha"
        if entity_name:
            self._try_fill_optional_input(form_root, hwnd, "nama_toko_input", entity_name, entity_label)
            if not is_non_store:
                self._dismiss_store_dropdown(form_root, hwnd)

        alamat = str(tx.get("alamat_toko") or "").strip()
        if alamat:
            self._try_fill_optional_input(form_root, hwnd, "alamat_toko_input", alamat, "Alamat")

        telepon = str(tx.get("nomor_telepon") or "").strip()
        if telepon:
            self._try_fill_optional_input(form_root, hwnd, "telepon_toko_input", telepon, "Nomor Telepon")
        elif not is_non_store:
            self._last_warnings.append(
                "Nomor Telepon toko belum diisi di SIKAS — lengkapi manual atau isi di BKU SIKAS."
            )

        npwp = normalize_npwp(tx.get("npwp"))
        no_npwp_cb = self._find_checkbox_near_text(form_root, "tidak memiliki npwp")
        if npwp:
            if no_npwp_cb is not None:
                self._click_checkbox_wrapper(no_npwp_cb, form_root, hwnd, desired_checked=False)
            self._try_fill_optional_input(form_root, hwnd, "npwp_input", npwp, "NPWP")
        elif no_npwp_cb is not None:
            self._log("info", "Mencentang opsi 'tidak memiliki NPWP'.")
            self._click_checkbox_wrapper(no_npwp_cb, form_root, hwnd, desired_checked=True)

    def _fill_step_barang(self, form_root: Any, window: Any, hwnd: int, tx: dict[str, Any]) -> None:
        """Langkah 2 ('Detail Barang/Jasa'): No. Nota, Tgl Nota, multi-Kegiatan/Rekening ('Tambah Kegiatan'), checkbox item + jumlah/harga."""
        nomor_nota = str(tx.get("nomor_nota") or tx.get("id_transaksi") or "").strip()
        if nomor_nota:
            self._try_fill_optional_input(form_root, hwnd, "nomor_nota_input", nomor_nota, "Nomor Nota")

        iso_date = str(tx.get("tanggal") or "").strip()
        if iso_date:
            self._fill_react_datepicker(form_root, window, hwnd, "tanggal_nota_input", iso_date, "Tanggal Belanja/Nota")

        items = list(tx.get("items") or [])
        groups = group_bku_items_by_kegiatan_rekening(
            items,
            fallback_keg=str(tx.get("kode_kegiatan") or ""),
            fallback_rek=str(tx.get("kode_rekening") or ""),
        )
        if not groups:
            self._last_warnings.append("Tidak ada rincian barang pada nota ini — centang & isi manual.")
            return

        seen_cb_keys: set[tuple[int, str]] = set()
        for keg_idx, group in enumerate(groups):
            self.check_abort()
            self.assert_arkas_focused(hwnd)

            if keg_idx > 0:
                try:
                    self._find_control(form_root, "kegiatan_input", occurrence_index=keg_idx, include_offscreen=True)
                except ElementNotFoundError:
                    try:
                        tambah_btn = self._find_control(form_root, "tambah_kegiatan_btn", include_offscreen=True)
                        self._ensure_in_view(tambah_btn, form_root, hwnd)
                        self._log("info", f"Klik 'Tambah Kegiatan' untuk blok #{keg_idx + 1}...")
                        self._safe_click(tambah_btn, hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                    except ElementNotFoundError:
                        self._last_warnings.append(
                            f"Tombol 'Tambah Kegiatan' tidak ditemukan — tambahkan Kegiatan #{keg_idx + 1} ({group['kode_kegiatan']}) manual."
                        )
                        continue

            keg_code = str(group.get("kode_kegiatan") or "").strip()
            rek_code = str(group.get("kode_rekening") or "").strip()

            if keg_code:
                try:
                    keg_ctrl = self._wait_until_enabled(form_root, "kegiatan_input", hwnd, occurrence_index=keg_idx)
                    self._log("info", f"Memilih Kegiatan BKU (#{keg_idx + 1}): {keg_code.rstrip('.')}")
                    self._type_or_paste(keg_ctrl, keg_code.rstrip("."), hwnd)
                    opt_node, match = self._wait_and_match_dropdown(
                        form_root, hwnd, lambda opts, kc=keg_code: match_code_option(kc, opts), anchor_control=keg_ctrl
                    )
                    if match.status == "exact" and opt_node is not None:
                        self._safe_click(opt_node, hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                    else:
                        self._last_warnings.append(f"Kegiatan #{keg_idx + 1} '{keg_code}' belum terpilih otomatis — cek manual.")
                except ElementNotFoundError:
                    self._last_warnings.append(f"Field Kegiatan BKU #{keg_idx + 1} tidak ditemukan — pilih '{keg_code}' manual.")

            if rek_code:
                try:
                    rek_ctrl = self._wait_until_enabled(form_root, "rekening_input", hwnd, occurrence_index=keg_idx)
                    self._log("info", f"Memilih Rekening BKU (#{keg_idx + 1}): {rek_code.rstrip('.')}")
                    self._type_or_paste(rek_ctrl, rek_code.rstrip("."), hwnd)
                    opt_node, match = self._wait_and_match_dropdown(
                        form_root, hwnd, lambda opts, rc=rek_code: match_code_option(rc, opts), anchor_control=rek_ctrl
                    )
                    if match.status == "exact" and opt_node is not None:
                        self._safe_click(opt_node, hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 450), hwnd)
                    else:
                        self._last_warnings.append(f"Rekening #{keg_idx + 1} '{rek_code}' belum terpilih otomatis — cek manual.")
                except ElementNotFoundError:
                    self._last_warnings.append(f"Field Rekening BKU #{keg_idx + 1} tidak ditemukan — pilih '{rek_code}' manual.")

            group_items = list(group.get("items") or [])
            if not group_items:
                continue

            # Tunggu daftar checkbox uraian baru muncul setelah Rekening dipilih
            checkbox_rows: list[tuple[int, Any, str]] = []
            deadline = time.monotonic() + self._timing_sec("wait_enabled", 3000)
            while time.monotonic() < deadline:
                self.check_abort()
                self.assert_arkas_focused(hwnd)
                found: list[tuple[int, Any, str]] = []
                for node in self._walk_controls(form_root, max_nodes=3500, include_offscreen=True):
                    if str(getattr(node, "ControlTypeName", "") or "") != "CheckBoxControl":
                        continue
                    name = str(getattr(node, "Name", "") or "").strip()
                    if not name or name.lower() == "checkbox-is-siplah":
                        continue
                    if (id(node), name) in seen_cb_keys:
                        continue
                    rect = self._safe_rect(node)
                    top = rect[1] if rect is not None else 0
                    found.append((top, node, name))
                if found:
                    found.sort(key=lambda x: x[0])
                    checkbox_rows = found
                    break
                time.sleep(0.15)

            if not checkbox_rows:
                self._last_warnings.append(
                    f"Daftar checkbox uraian Kegiatan #{keg_idx + 1} belum tampil — centang item manual di Langkah 2."
                )
                continue

            cb_names = [row[2] for row in checkbox_rows]
            for detail in group_items:
                uraian_target = str(detail.get("uraian_arkas") or detail.get("uraian") or "").strip()
                if not uraian_target:
                    continue
                match = match_uraian_option(uraian_target, cb_names)
                if match.status != "exact" or match.index is None:
                    self._last_warnings.append(
                        f"Uraian '{uraian_target}' (Kegiatan #{keg_idx + 1}) belum cocok eksak — centang manual di Langkah 2."
                    )
                    continue

                row_idx = match.index
                _top, cb_node, cb_label = checkbox_rows[row_idx]
                self._log("info", f"Mencentang Uraian BKU (Keg #{keg_idx + 1} #{row_idx + 1}): {cb_label[:60]}")
                self._click_checkbox_wrapper(cb_node, form_root, hwnd, desired_checked=True)

                vol_str = format_bku_nominal(detail.get("volume", 1))
                harga_str = format_bku_nominal(detail.get("harga_satuan", tx.get("dibelanjakan", 0)))
                tpl_vars = {"keg_index": keg_idx}
                try:
                    vol_ctrl = self._wait_until_enabled(
                        form_root,
                        "uraian_jumlah_input",
                        hwnd,
                        occurrence_index=row_idx,
                        extra_template_vars=tpl_vars,
                    )
                    self._log("info", f"Mengisi Jumlah (Keg #{keg_idx + 1} #{row_idx + 1}): {vol_str}")
                    self._type_or_paste(vol_ctrl, vol_str, hwnd)
                except ElementNotFoundError:
                    self._last_warnings.append(
                        f"Kolom Jumlah Keg #{keg_idx + 1} baris #{row_idx + 1} belum aktif — isi {vol_str} manual."
                    )

                try:
                    harga_ctrl = self._wait_until_enabled(
                        form_root,
                        "uraian_harga_input",
                        hwnd,
                        occurrence_index=row_idx,
                        extra_template_vars=tpl_vars,
                    )
                    self._log("info", f"Mengisi Harga Satuan (Keg #{keg_idx + 1} #{row_idx + 1}): {harga_str}")
                    self._type_or_paste(harga_ctrl, harga_str, hwnd)
                except ElementNotFoundError:
                    self._last_warnings.append(
                        f"Kolom Harga Keg #{keg_idx + 1} baris #{row_idx + 1} belum aktif — isi {harga_str} manual."
                    )

            for _top, cb_node, cb_label in checkbox_rows:
                seen_cb_keys.add((id(cb_node), cb_label))

    def _fill_step_pajak(self, form_root: Any, _window: Any, hwnd: int, tx: dict[str, Any]) -> None:
        """
        Langkah 3 ('Perhitungan Pajak'): centang SIPLah bila relevan, verifikasi otomatis angka pajak
        yang dihitung ARKAS 4.3.3 terhadap SIKAS, dan TIDAK PERNAH menekan tombol 'button-submit' (Simpan).
        """
        if bool(tx.get("is_siplah")):
            bebas_cb = self._find_checkbox_near_text(form_root, "bebas lapor pajak")
            if bebas_cb is not None:
                self._log("info", "Mencentang bebas lapor pajak SIPLah.")
                self._click_checkbox_wrapper(bebas_cb, form_root, hwnd, desired_checked=True)

        pajak = tx.get("pajak") if isinstance(tx.get("pajak"), dict) else {}
        if pajak and bool(pajak.get("has_pajak")):
            visible_texts = [
                str(getattr(n, "Name", "") or "").strip()
                for n in self._walk_controls(form_root, max_nodes=800, include_offscreen=True)
                if str(getattr(n, "ControlTypeName", "") or "") == "TextControl"
            ]
            joined = " ".join(visible_texts)
            checks: list[tuple[str, Any]] = []
            if pajak.get("jenis") and float(pajak.get("nominal") or 0) > 0:
                checks.append((str(pajak["jenis"]), pajak["nominal"]))
            if pajak.get("pajak_daerah") and float(pajak.get("nominal_daerah") or 0) > 0:
                checks.append((str(pajak["pajak_daerah"]), pajak["nominal_daerah"]))

            matched_parts: list[str] = []
            mismatch_parts: list[str] = []
            for label, amount in checks:
                formatted_amt = format_rupiah_plain(amount)
                if formatted_amt and formatted_amt in joined:
                    matched_parts.append(f"{label} Rp {formatted_amt} ✓")
                else:
                    mismatch_parts.append(f"{label} Rp {formatted_amt}")

            if mismatch_parts:
                self._last_warnings.append(
                    f"Periksa pajak Langkah 3 (belum cocok otomatis: {', '.join(mismatch_parts)}) lalu klik Simpan sendiri."
                )
            elif matched_parts:
                self._log("info", f"Pajak Langkah 3 sesuai SIKAS ({', '.join(matched_parts)}) — siap klik Simpan manual.")
            else:
                self._last_warnings.append("Periksa perhitungan Pajak pada Langkah 3 lalu klik Simpan sendiri.")
        else:
            self._log("info", "Langkah 3 siap — periksa Total Transaksi lalu klik Simpan secara manual.")

    def _run_steps(self, steps: list[str], tx: dict[str, Any], advance_between: bool) -> FillReport:
        self.stop_event.clear()
        self._last_warnings = []
        filled: list[str] = []
        current_step: str | None = None

        try:
            import uiautomation as auto

            with auto.UIAutomationInitializerInThread():
                self.check_abort()
                window = self.find_arkas_window()
                hwnd = self._bring_to_front(window)
                form_root = self._resolve_form_root(window)

                step_to_num = {"nota": 1, "barang": 2, "pajak": 3}
                for idx, step_key in enumerate(steps):
                    current_step = step_key
                    self.check_abort()
                    self.assert_arkas_focused(hwnd)

                    if step_key == "nota":
                        self._fill_step_nota(form_root, window, hwnd, tx)
                    elif step_key == "barang":
                        self._fill_step_barang(form_root, window, hwnd, tx)
                    elif step_key == "pajak":
                        self._fill_step_pajak(form_root, window, hwnd, tx)
                    filled.append(step_key)

                    if advance_between and idx < len(steps) - 1:
                        next_num = step_to_num[steps[idx + 1]]
                        self._click_next_step(form_root, hwnd, next_num)

            if self._last_warnings:
                return FillReport(
                    success=True,
                    status="filled",
                    message="Form BKU terisi (perlu cek manual): " + " ".join(self._last_warnings),
                    filled_fields=filled,
                )

            return FillReport(
                success=True,
                status="filled",
                message="Form BKU terisi sampai Langkah 3 — silakan periksa kembali lalu klik Simpan secara manual.",
                filled_fields=filled,
            )
        except UraianManualRequiredError as exc:
            return FillReport(False, "manual_required", str(exc), filled, stopped_at_field=current_step)
        except ForbiddenActionError as exc:
            return FillReport(False, "blocked", str(exc), filled, stopped_at_field=current_step)
        except (AutofillAbortedError, FocusLostError) as exc:
            return FillReport(False, "aborted", str(exc), filled, stopped_at_field=current_step)
        except AutofillError as exc:
            return FillReport(False, "error", str(exc), filled, stopped_at_field=current_step)
        except Exception as exc:
            return FillReport(False, "error", f"Kesalahan tak terduga saat mengisi BKU: {exc}", filled, stopped_at_field=current_step)

    def fill_lapor_pajak(self, tx: dict[str, Any]) -> FillReport:
        """
        Mengisi form Lapor Pajak (ntpns.{i}.tanggalLapor & ntpns.{i}.ntpn) pada BKU yang sudah ditutup.
        Mendukung lintas bulan & multi-NTPN (klik 'Tambah NTPN'), serta TIDAK PERNAH menekan tombol Simpan.
        """
        self.stop_event.clear()
        self._last_warnings = []
        filled: list[str] = []

        raw_entries = list(tx.get("ntpn_entries") or [])
        if not raw_entries:
            tgl_fallback = str(tx.get("tanggal") or "").strip()
            ntpn_fallback = str(tx.get("ntpn") or "").strip()
            if tgl_fallback or ntpn_fallback:
                raw_entries = [{"tanggal_lapor": tgl_fallback, "ntpn": ntpn_fallback}]

        if not raw_entries:
            return FillReport(
                success=False,
                status="error",
                message="Data Tanggal Lapor dan NTPN kosong pada transaksi SIKAS ini.",
            )

        try:
            import uiautomation as auto

            with auto.UIAutomationInitializerInThread():
                self.check_abort()
                window = self.find_arkas_window()
                hwnd = self._bring_to_front(window)
                form_root = self._resolve_form_root(window)

                has_tgl_input = True
                has_ntpn_input = True
                try:
                    self._find_control(form_root, "lapor_pajak_tanggal_input", occurrence_index=0, include_offscreen=True)
                except ElementNotFoundError:
                    has_tgl_input = False
                try:
                    self._find_control(form_root, "lapor_pajak_ntpn_input", occurrence_index=0, include_offscreen=True)
                except ElementNotFoundError:
                    has_ntpn_input = False

                if not has_tgl_input and not has_ntpn_input:
                    raise ElementNotFoundError(
                        "Form Lapor Pajak ARKAS 4 belum terbuka. Buka BKU yang sudah ditutup, "
                        "klik 'Lapor Pajak' pada transaksi terkait, lalu klik Isi Lapor Pajak lagi."
                    )

                for idx, entry in enumerate(raw_entries):
                    self.check_abort()
                    self.assert_arkas_focused(hwnd)

                    if idx > 0:
                        try:
                            self._find_control(form_root, "lapor_pajak_ntpn_input", occurrence_index=idx, include_offscreen=True)
                        except ElementNotFoundError:
                            tambah_btn = self._find_control(form_root, "lapor_pajak_tambah_btn", include_offscreen=True)
                            self._ensure_in_view(tambah_btn, form_root, hwnd)
                            self._log("info", f"Klik 'Tambah NTPN' untuk baris #{idx + 1}...")
                            self._safe_click(tambah_btn, hwnd)
                            self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                            self._wait_until_enabled(form_root, "lapor_pajak_ntpn_input", hwnd, occurrence_index=idx)

                    tgl_iso = str(entry.get("tanggal_lapor") or "").strip()
                    ntpn_val = str(entry.get("ntpn") or "").strip().upper()

                    if tgl_iso:
                        ok_tgl = self._fill_react_datepicker(
                            form_root,
                            window,
                            hwnd,
                            "lapor_pajak_tanggal_input",
                            tgl_iso,
                            f"Tanggal Lapor #{idx + 1}",
                            occurrence_index=idx,
                        )
                        if ok_tgl:
                            filled.append(f"tanggal_lapor_{idx}")

                    if ntpn_val:
                        ok_ntpn = self._try_fill_optional_input(
                            form_root,
                            hwnd,
                            "lapor_pajak_ntpn_input",
                            ntpn_val,
                            f"NTPN #{idx + 1}",
                            occurrence_index=idx,
                        )
                        if ok_ntpn:
                            filled.append(f"ntpn_{idx}")

            if self._last_warnings:
                return FillReport(
                    success=True,
                    status="filled",
                    message="Form Lapor Pajak terisi (perlu cek manual): " + " ".join(self._last_warnings),
                    filled_fields=filled,
                )

            return FillReport(
                success=True,
                status="filled",
                message="Form Lapor Pajak terisi (Tanggal Lapor & NTPN) — periksa kembali lalu klik Simpan secara manual.",
                filled_fields=filled,
            )
        except ForbiddenActionError as exc:
            return FillReport(False, "blocked", str(exc), filled, stopped_at_field="lapor_pajak")
        except (AutofillAbortedError, FocusLostError) as exc:
            return FillReport(False, "aborted", str(exc), filled, stopped_at_field="lapor_pajak")
        except AutofillError as exc:
            return FillReport(False, "error", str(exc), filled, stopped_at_field="lapor_pajak")
        except Exception as exc:
            return FillReport(
                False,
                "error",
                f"Kesalahan tak terduga saat mengisi Lapor Pajak: {exc}",
                filled,
                stopped_at_field="lapor_pajak",
            )

    def fill_transaction(self, tx: dict[str, Any]) -> FillReport:
        """Mengisi mulai dari langkah aktif di ARKAS (belanja 1->2->3, atau lapor_pajak) lalu BERHENTI sebelum Simpan."""
        entry_type = str(tx.get("entry_type") or "")
        if entry_type == "lapor_pajak" and bool(tx.get("can_autofill", False)):
            return self.fill_lapor_pajak(tx)

        if entry_type != "belanja" or not bool(tx.get("can_autofill", False)):
            return FillReport(
                success=False,
                status="blocked",
                message="Transaksi ini berupa checklist manual — silakan catat sendiri di ARKAS 4 lalu klik Selesai.",
            )

        # Deteksi langkah aktif agar pengguna bisa melanjutkan dari Langkah 1, 2, maupun 3
        try:
            import uiautomation as auto

            with auto.UIAutomationInitializerInThread():
                window = self.find_arkas_window()
                form_root = self._resolve_form_root(window)
                active_step = self._detect_active_step(form_root) or 1
        except Exception:
            active_step = 1

        if active_step == 2:
            steps = ["barang", "pajak"]
        elif active_step == 3:
            steps = ["pajak"]
        else:
            steps = ["nota", "barang", "pajak"]

        return self._run_steps(steps, tx, advance_between=(len(steps) > 1))

    def fill_step(self, step_key: str, tx: dict[str, Any]) -> FillReport:
        """Mengisi satu bagian spesifik form BKU ('nota', 'barang', atau 'pajak') tanpa klik Simpan."""
        if str(tx.get("entry_type") or "") != "belanja" or not bool(tx.get("can_autofill", False)):
            return FillReport(
                success=False,
                status="blocked",
                message="Transaksi ini berupa checklist manual — silakan catat sendiri di ARKAS 4 lalu klik Selesai.",
            )
        if step_key not in ("nota", "barang", "pajak"):
            return FillReport(success=False, status="error", message=f"Bagian BKU '{step_key}' tidak dikenal.")
        return self._run_steps([step_key], tx, advance_between=False)
