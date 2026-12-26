"""Mesin Auto-Fill RKAS Windows UI Automation (UIA) untuk ARKAS 4.3.3 (mewarisi ArkasUiaBase)."""

from __future__ import annotations

import time
from typing import Any, Literal

from matcher import (
    MatchResult,
    compute_changed_fields,
    extract_ptk_name_and_id,
    format_harga_input,
    get_satuan_fallback_queries,
    get_satuan_search_queries,
    match_closest_satuan_option,
    match_code_option,
    match_month_option,
    match_satuan_option,
    match_uraian_option,
)
from uia_base import (
    ArkasUiaBase,
    AutofillAbortedError,
    AutofillError,
    ElementNotFoundError,
    FillReport,
    FocusLostError,
    ForbiddenActionError,
    FormNotReadyError,
    FormSubmitError,
    UraianManualRequiredError,
    VK_ESCAPE,
    _get_foreground_hwnd,
    _is_escape_pressed,
)

__all__ = [
    "ArkasUiaBase",
    "ArkasUiaEngine",
    "AutofillAbortedError",
    "AutofillError",
    "ElementNotFoundError",
    "FillReport",
    "FocusLostError",
    "ForbiddenActionError",
    "FormNotReadyError",
    "FormSubmitError",
    "UraianManualRequiredError",
    "VK_ESCAPE",
]


class ArkasUiaEngine(ArkasUiaBase):
    """Mengisi form RKAS di frontend ARKAS 4 melalui UIA dengan opsi auto-open Tambah Kegiatan & auto-simpan."""

    def _find_open_dialog(self, window: Any) -> Any | None:
        """Mengembalikan root dialog RKAS bila modal sedang terbuka & siap diisi, selain itu None."""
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
                if not node.Exists(0.25, 0.05):
                    continue
                self.assert_form_ready(node)
                return node
            except FormNotReadyError:
                continue
            except Exception:
                continue
        return None

    def _ensure_rkas_modal_open(self, window: Any, hwnd: int, action_type: str) -> Any:
        """Memastikan modal form RKAS terbuka; untuk aksi 'add', otomatis klik tombol 'Tambah Kegiatan' bila belum terbuka."""
        dialog = self._find_open_dialog(window)
        if dialog is not None:
            return dialog

        if action_type == "update":
            raise FormNotReadyError(
                "Untuk item UBAH, buka form Ubah Kegiatan pada baris terkait di ARKAS terlebih dahulu."
            )

        self.check_abort()
        self.assert_arkas_focused(hwnd)

        btn: Any | None = None
        try:
            btn = self._find_control(window, "tambah_kegiatan_button", include_offscreen=False)
        except ElementNotFoundError:
            pass

        if btn is None:
            for node in self._walk_controls(window, max_nodes=2500, include_offscreen=False):
                try:
                    ctype = str(getattr(node, "ControlTypeName", "") or "")
                    name = str(getattr(node, "Name", "") or "").strip().lower()
                    if ctype in ("ButtonControl", "HyperlinkControl") and "tambah kegiatan" in name:
                        btn = node
                        break
                except Exception:
                    continue

        if btn is None:
            raise FormNotReadyError(
                "Tombol 'Tambah Kegiatan' tidak ditemukan di jendela ARKAS 4. "
                "Pastikan ARKAS sedang berada di halaman RKAS (Kertas Kerja)."
            )

        self._log("info", "Membuka form: klik tombol 'Tambah Kegiatan' di ARKAS...")
        self._safe_click(btn, hwnd)

        timeout = self._timing_sec("modal_open_wait", 4500)
        poll = self._timing_sec("poll_interval", 150)
        deadline = time.monotonic() + timeout
        while time.monotonic() < deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            dialog = self._find_open_dialog(window)
            if dialog is not None:
                self._sleep_guarded(0.3, hwnd)
                return dialog
            self._sleep_guarded(poll, hwnd)

        raise FormNotReadyError(
            "Form Tambah Kegiatan belum muncul setelah klik tombol 'Tambah Kegiatan' di ARKAS. "
            "Pastikan ARKAS sedang berada di halaman RKAS."
        )

    def _submit_and_confirm_close(self, form_root: Any, window: Any, hwnd: int) -> None:
        """Mengklik tombol Simpan di modal RKAS lalu memastikan modal tertutup sebagai bukti tersimpan."""
        timeout_enabled = max(2.5, self._timing_sec("wait_enabled", 3000))
        poll = self._timing_sec("poll_interval", 150)
        deadline = time.monotonic() + timeout_enabled
        submit_btn: Any | None = None
        last_found: Any | None = None

        while time.monotonic() < deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            try:
                candidate = self._find_control(form_root, "rkas_submit_button", include_offscreen=True)
                last_found = candidate
                if bool(getattr(candidate, "IsEnabled", True)):
                    submit_btn = candidate
                    break
            except ElementNotFoundError:
                pass
            self._sleep_guarded(poll, hwnd)

        if submit_btn is None:
            if last_found is not None:
                raise FormSubmitError(
                    "Tombol Simpan di ARKAS masih tidak aktif (disabled) — periksa apakah ada field yang belum valid."
                )
            raise FormSubmitError(
                "Tombol Simpan ('button-submit' / 'Masukkan ke Anggaran' / 'Simpan') tidak ditemukan di modal ARKAS."
            )

        self._ensure_in_view(submit_btn, form_root, hwnd)
        self._log("info", "Menyimpan data RKAS ke ARKAS...")
        self._click_explicit_submit(submit_btn, hwnd)

        close_timeout = self._timing_sec("modal_close_wait", 6000)
        close_deadline = time.monotonic() + close_timeout
        while time.monotonic() < close_deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            if self._find_open_dialog(window) is None:
                self._sleep_guarded(0.25, hwnd)
                return
            self._sleep_guarded(poll, hwnd)

        raise FormSubmitError(
            "Tombol Simpan sudah diklik tetapi modal ARKAS belum tertutup — "
            "periksa notifikasi/validasi error di ARKAS."
        )

    def _fill_kegiatan(self, form_root: Any, hwnd: int, item: dict[str, Any]) -> None:
        code = str(item.get("kode_kegiatan") or "").strip()
        search_code = code.rstrip(".")
        if not search_code:
            raise ElementNotFoundError("Kode kegiatan kosong pada item RKAS.")
        control = self._wait_until_enabled(form_root, "kegiatan_input", hwnd)
        self._log("info", f"Mengisi Kegiatan: {search_code}")
        self._type_or_paste(control, search_code, hwnd)
        option_node, match = self._wait_and_match_dropdown(
            form_root,
            hwnd,
            lambda opts: match_code_option(code, opts),
            anchor_control=control,
        )
        if match.status != "exact" or option_node is None:
            raise ElementNotFoundError(
                f"Opsi Kegiatan '{code}' tidak ditemukan secara eksak (status: {match.status})."
            )
        self._safe_click(option_node, hwnd)
        self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)

    def _fill_rekening(self, form_root: Any, hwnd: int, item: dict[str, Any]) -> None:
        code = str(item.get("kode_rekening") or "").strip()
        search_code = code.rstrip(".")
        if not search_code:
            raise ElementNotFoundError("Kode rekening kosong pada item RKAS.")
        control = self._wait_until_enabled(form_root, "rekening_input", hwnd)
        self._log("info", f"Mengisi Rekening Belanja: {search_code}")
        self._type_or_paste(control, search_code, hwnd)
        option_node, match = self._wait_and_match_dropdown(
            form_root,
            hwnd,
            lambda opts: match_code_option(code, opts),
            anchor_control=control,
        )
        if match.status != "exact" or option_node is None:
            raise ElementNotFoundError(
                f"Opsi Rekening '{code}' tidak ditemukan secara eksak (status: {match.status})."
            )
        self._safe_click(option_node, hwnd)
        self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)

    def _fill_uraian(self, form_root: Any, hwnd: int, item: dict[str, Any]) -> None:
        uraian_target = str(item.get("uraian_arkas") or item.get("uraian") or "").strip()
        id_barang = str(item.get("id_barang_arkas") or "").strip() or None
        ptk_name, ptk_id = extract_ptk_name_and_id(uraian_target)

        search_queries: list[str] = []
        if id_barang:
            search_queries.append(id_barang)
        if ptk_id and ptk_name and ptk_name not in search_queries:
            search_queries.append(ptk_name)
        if uraian_target and uraian_target not in search_queries:
            search_queries.append(uraian_target)

        if not search_queries:
            raise UraianManualRequiredError("Teks uraian kosong — silakan isi/pilih manual di ARKAS.")

        control = self._wait_until_enabled(form_root, "uraian_input", hwnd)
        dropdown_wait = self._timing_sec("dropdown_wait", 2500)
        poll = self._timing_sec("poll_interval", 150)
        selected = False
        saw_any_popup = False

        for q_idx, query in enumerate(search_queries):
            if q_idx == 0:
                self._log("info", f"Mengisi Uraian: {query}")
            else:
                self._log("info", f"Mencoba cari ulang Uraian: {query}")
            self._type_or_paste(control, query, hwnd)

            wait_sec = dropdown_wait if (q_idx == 0 and (id_barang or ptk_id)) else min(1.8, dropdown_wait)
            deadline = time.monotonic() + wait_sec
            option_pairs: list[tuple[Any, str]] = []

            while time.monotonic() < deadline:
                self.check_abort()
                self.assert_arkas_focused(hwnd)
                option_pairs = self._collect_dropdown_options(form_root, anchor_control=control)
                if option_pairs:
                    break
                self._sleep_guarded(poll, hwnd)

            if not option_pairs:
                continue

            saw_any_popup = True
            match = match_uraian_option(uraian_target, [lbl for _, lbl in option_pairs], id_barang)
            if match.status == "exact" and match.index is not None:
                self._safe_click(option_pairs[match.index][0], hwnd)
                self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                selected = True
                break
            if match.status == "ambiguous":
                raise UraianManualRequiredError(
                    "Uraian cocok dengan lebih dari 1 item di daftar ARKAS — silakan pilih manual di ARKAS, "
                    "lalu gunakan tombol 'Per Field' untuk Harga & Bulan."
                )
            # not_found: coba query berikutnya bila masih ada; bila habis berhenti aman
            if q_idx == len(search_queries) - 1:
                raise UraianManualRequiredError(
                    "Uraian tidak cocok persis dengan daftar/katalog ARKAS — silakan pilih manual di ARKAS, "
                    "lalu gunakan tombol 'Per Field' untuk Harga & Bulan."
                )

        if not selected:
            if id_barang or ptk_id or saw_any_popup:
                label = ptk_name if ptk_id else uraian_target
                raise UraianManualRequiredError(
                    f"Uraian '{label}' tidak ditemukan di daftar ARKAS 4 — silakan pilih Uraian secara manual di ARKAS, "
                    "lalu lanjutkan dengan tombol 'Per Field' → Harga & Bulan."
                )
            # Item tanpa id_barang/NUPTK: bila Harga Satuan masih terkunci, berarti ARKAS mewajibkan pilihan dropdown
            try:
                harga_ctrl = self._find_control(form_root, "harga_satuan_input", include_offscreen=True)
            except ElementNotFoundError:
                harga_ctrl = None
            if harga_ctrl is not None and not bool(getattr(harga_ctrl, "IsEnabled", True)):
                raise UraianManualRequiredError(
                    f"Uraian '{uraian_target}' tidak ditemukan di katalog ARKAS 4 (Harga Satuan masih terkunci) — "
                    "silakan pilih/cari Uraian manual di ARKAS, lalu klik 'Per Field' → Harga & Bulan."
                )
            self._log("warning", "Uraian diisi sebagai teks langsung (tanpa popup katalog).")

    def _fill_harga_satuan(self, form_root: Any, hwnd: int, item: dict[str, Any]) -> None:
        harga_str = format_harga_input(item.get("harga_satuan"))
        control = self._wait_until_enabled(form_root, "harga_satuan_input", hwnd)
        self._log("info", f"Mengisi Harga Satuan: {harga_str}")
        self._type_or_paste(control, harga_str, hwnd)

    def _fill_satuan_row0(
        self,
        form_root: Any,
        hwnd: int,
        bulan_label: str,
        satuan: str,
    ) -> tuple[Literal["exact", "closest", "not_found"], str | None]:
        """
        Mengisi Satuan pada baris ke-0 (di ARKAS 4.3.3 baris ke-2 dst. otomatis mengikuti baris 0).

        Urutan resolusi 3 tahap:
        1. Eksak / sudah sesuai nilai aktif
        2. Sinonim standar SIKAS ↔ ARKAS (mis. OK -> orang / kegiatan, JP -> jpl)
        3. Fallback satuan terdekat di dropdown ARKAS (mengembalikan status 'closest' + warning banner)
        """
        satuan_ctrl = self._wait_until_enabled(
            form_root,
            "satuan_input",
            hwnd,
            occurrence_index=0,
            include_offscreen=True,
        )
        current_val = ""
        try:
            current_val = str(satuan_ctrl.GetValuePattern().Value or "").strip()
        except Exception:
            pass

        if match_satuan_option(satuan, [current_val]).status == "exact":
            self._log("info", f"Satuan sudah sesuai ('{current_val}').")
            return ("exact", current_val)

        # Tahap 1 & 2: Eksak & sinonim dikenal
        queries = get_satuan_search_queries(satuan)
        for query in queries:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            self._log("info", f"Mengisi Satuan {bulan_label}: cari '{query}' (target: {satuan})")
            self._type_or_paste(satuan_ctrl, query, hwnd)

            probe_deadline = time.monotonic() + min(1.0, self._timing_sec("dropdown_wait", 2500))
            while time.monotonic() < probe_deadline:
                self.check_abort()
                self.assert_arkas_focused(hwnd)
                sat_opts = self._collect_dropdown_options(form_root, anchor_control=satuan_ctrl)
                if sat_opts:
                    match_sat = match_satuan_option(satuan, [lbl for _, lbl in sat_opts])
                    if match_sat.status == "exact" and match_sat.index is not None:
                        self._safe_click(sat_opts[match_sat.index][0], hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 250), hwnd)
                        self._log("info", f"Satuan dipilih: '{match_sat.matched_text}'")
                        return ("exact", match_sat.matched_text)
                    break
                self._sleep_guarded(self._timing_sec("poll_interval", 150), hwnd)

        # Tahap 3: Fallback satuan terdekat yang tersedia di dropdown ARKAS
        fallback_queries = get_satuan_fallback_queries(satuan, already_tried=queries)
        for fb_query in fallback_queries:
            self.check_abort()
            self.assert_arkas_focused(hwnd)
            self._log(
                "info",
                f"Mencari satuan terdekat untuk '{satuan}': '{fb_query or '(semua opsi)'}'",
            )
            self._type_or_paste(satuan_ctrl, fb_query, hwnd)

            probe_deadline = time.monotonic() + min(1.0, self._timing_sec("dropdown_wait", 2500))
            while time.monotonic() < probe_deadline:
                self.check_abort()
                self.assert_arkas_focused(hwnd)
                sat_opts = self._collect_dropdown_options(form_root, anchor_control=satuan_ctrl)
                if sat_opts:
                    labels = [lbl for _, lbl in sat_opts]
                    exact_match = match_satuan_option(satuan, labels)
                    if exact_match.status == "exact" and exact_match.index is not None:
                        self._safe_click(sat_opts[exact_match.index][0], hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 250), hwnd)
                        self._log("info", f"Satuan dipilih: '{exact_match.matched_text}'")
                        return ("exact", exact_match.matched_text)

                    min_score = 0.25 if fb_query == "" else 0.15
                    closest = match_closest_satuan_option(satuan, labels, min_score=min_score)
                    if closest.status == "exact" and closest.index is not None:
                        self._safe_click(sat_opts[closest.index][0], hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 250), hwnd)
                        self._log(
                            "warning",
                            f"Satuan '{satuan}' tidak ditemukan — dipilih satuan terdekat di ARKAS: '{closest.matched_text}'.",
                        )
                        return ("closest", closest.matched_text)
                    break
                self._sleep_guarded(self._timing_sec("poll_interval", 150), hwnd)

        self._log("warning", f"Satuan '{satuan}' tidak ditemukan persis di dropdown ARKAS — silakan pilih manual.")
        return ("not_found", None)

    def _wait_for_bulan_card(self, form_root: Any, row_idx: int, timeout_sec: float = 2.0) -> Any | None:
        deadline = time.monotonic() + timeout_sec
        while time.monotonic() < deadline:
            self.check_abort()
            try:
                return self._find_control(form_root, "bulan_select", occurrence_index=row_idx, include_offscreen=True)
            except ElementNotFoundError:
                time.sleep(0.12)
        return None

    def _select_month_from_listbox(
        self,
        form_root: Any,
        window: Any,
        hwnd: int,
        bulan_ctrl: Any,
        bulan_label: str,
    ) -> None:
        """Memilih bulan khusus dari ListControl Headless UI (headlessui-listbox-options-*), anti-klik tab latar."""
        timeout = self._timing_sec("dropdown_wait", 2500)
        poll = self._timing_sec("poll_interval", 150)
        deadline = time.monotonic() + timeout
        last_result = MatchResult(status="not_found")

        while time.monotonic() < deadline:
            self.check_abort()
            self.assert_arkas_focused(hwnd)

            listbox_options: list[tuple[Any, str]] = []
            for search_root in (form_root, window):
                for node in self._walk_controls(search_root, max_nodes=1800, include_offscreen=True):
                    try:
                        if str(getattr(node, "ControlTypeName", "") or "") != "ListControl":
                            continue
                        aid = str(getattr(node, "AutomationId", "") or "")
                        if not aid.startswith("headlessui-listbox-options-"):
                            continue
                        for child in node.GetChildren():
                            if str(getattr(child, "ControlTypeName", "") or "") != "ListItemControl":
                                continue
                            lbl = str(getattr(child, "Name", "") or "").strip()
                            if lbl:
                                listbox_options.append((child, lbl))
                        if listbox_options:
                            break
                    except Exception:
                        continue
                if listbox_options:
                    break

            if listbox_options:
                result = match_month_option(bulan_label, [lbl for _, lbl in listbox_options])
                last_result = result
                if result.status == "exact" and result.index is not None:
                    option_node = listbox_options[result.index][0]
                    try:
                        si = option_node.GetScrollItemPattern()
                        if si is not None:
                            si.ScrollIntoView()
                            self._sleep_guarded(0.12, hwnd)
                    except Exception:
                        pass
                    self._safe_click(option_node, hwnd)
                    self._sleep_guarded(self._timing_sec("after_select", 250), hwnd)
                    return

            self._sleep_guarded(poll, hwnd)

        raise ElementNotFoundError(
            f"Opsi bulan '{bulan_label}' tidak ditemukan di listbox bulan ARKAS (status: {last_result.status})."
        )

    def _fill_months(
        self,
        form_root: Any,
        window: Any,
        hwnd: int,
        item: dict[str, Any],
        selected_months: list[dict[str, Any]],
    ) -> None:
        if not selected_months:
            return
        satuan = str(item.get("satuan") or "").strip()
        action_type = str(item.get("action_type") or "add")

        if action_type == "update":
            before_bulan = str((item.get("before") or {}).get("bulan") or "").strip()
            for month_entry in selected_months:
                self.check_abort()
                self.assert_arkas_focused(hwnd)

                bulan_label = str(month_entry.get("bulan") or "").strip()
                jumlah_str = str(int(month_entry.get("jumlah") or 0))
                existing_cards = self._find_all_controls(form_root, "bulan_select", include_offscreen=True)

                target_idx: int | None = None
                bulan_ctrl: Any = None
                # 1. Cari kartu bulan yang sudah bernama sama dengan target bulan
                for idx, card in enumerate(existing_cards):
                    card_name = str(getattr(card, "Name", "") or "").strip()
                    if match_month_option(bulan_label, [card_name]).status == "exact":
                        target_idx = idx
                        bulan_ctrl = card
                        break

                # 2. Jika belum ketemu & hanya 1 bulan yang diubah, cari kartu sesuai 'before.bulan'
                if target_idx is None and before_bulan and len(selected_months) == 1:
                    for idx, card in enumerate(existing_cards):
                        card_name = str(getattr(card, "Name", "") or "").strip()
                        if match_month_option(before_bulan, [card_name]).status == "exact":
                            target_idx = idx
                            bulan_ctrl = card
                            break

                # 3. Jika belum ada kartu bulan yang cocok, tambah kartu baru lewat 'Tambah Bulan'
                if target_idx is None:
                    new_idx = len(existing_cards)
                    for attempt in range(2):
                        tambah_btn = self._find_control(form_root, "tambah_bulan_button", include_offscreen=True)
                        self._ensure_in_view(tambah_btn, form_root, hwnd)
                        self._log(
                            "info",
                            f"Klik 'Tambah Bulan' untuk perubahan ({bulan_label})"
                            + (" (ulang)" if attempt > 0 else ""),
                        )
                        self._safe_click(tambah_btn, hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                        bulan_ctrl = self._wait_for_bulan_card(form_root, new_idx, timeout_sec=1.8)
                        if bulan_ctrl is not None:
                            target_idx = new_idx
                            break
                    if bulan_ctrl is None or target_idx is None:
                        raise ElementNotFoundError(
                            f"Kartu bulan baru untuk '{bulan_label}' belum muncul setelah klik 'Tambah Bulan'."
                        )

                self._ensure_in_view(bulan_ctrl, form_root, hwnd)
                current_month = str(getattr(bulan_ctrl, "Name", "") or "").strip()
                if match_month_option(bulan_label, [current_month]).status == "exact":
                    self._log("info", f"Kartu bulan #{target_idx + 1} sudah '{current_month}'.")
                else:
                    self._log("info", f"Mengubah kartu bulan #{target_idx + 1} ke '{bulan_label}' (Jumlah: {jumlah_str})")
                    self._safe_click(bulan_ctrl, hwnd)
                    self._sleep_guarded(self._timing_sec("after_focus", 150), hwnd)
                    self._select_month_from_listbox(form_root, window, hwnd, bulan_ctrl, bulan_label)

                jumlah_ctrl = self._wait_until_enabled(
                    form_root,
                    "jumlah_input",
                    hwnd,
                    occurrence_index=target_idx,
                    include_offscreen=True,
                )
                self._log("info", f"Mengisi Jumlah {bulan_label} (baris #{target_idx + 1}): {jumlah_str}")
                self._type_or_paste(jumlah_ctrl, jumlah_str, hwnd)

                if target_idx == 0 and satuan:
                    try:
                        sat_status, picked_satuan = self._fill_satuan_row0(form_root, hwnd, bulan_label, satuan)
                        if sat_status == "closest" and picked_satuan:
                            self._last_warnings.append(
                                f"Satuan '{satuan}' tidak ada di ARKAS — otomatis dipilih satuan terdekat: '{picked_satuan}'. Silakan cek sebelum Simpan."
                            )
                        elif sat_status == "not_found":
                            self._satuan_not_found = True
                            self._satuan_not_found_label = satuan
                            self._last_warnings.append(
                                f"Satuan '{satuan}' tidak cocok di dropdown ARKAS — silakan pilih Satuan manual sebelum Simpan."
                            )
                    except ElementNotFoundError:
                        pass
            return

        for row_idx, month_entry in enumerate(selected_months):
            self.check_abort()
            self.assert_arkas_focused(hwnd)

            bulan_label = str(month_entry.get("bulan") or "").strip()
            jumlah_str = str(int(month_entry.get("jumlah") or 0))

            if row_idx > 0:
                bulan_ctrl = self._wait_for_bulan_card(form_root, row_idx, timeout_sec=0.2)
                if bulan_ctrl is None:
                    for attempt in range(2):
                        tambah_btn = self._find_control(form_root, "tambah_bulan_button", include_offscreen=True)
                        self._ensure_in_view(tambah_btn, form_root, hwnd)
                        self._log(
                            "info",
                            f"Klik 'Tambah Bulan' untuk baris ke-{row_idx + 1} ({bulan_label})"
                            + (" (ulang)" if attempt > 0 else ""),
                        )
                        self._safe_click(tambah_btn, hwnd)
                        self._sleep_guarded(self._timing_sec("after_select", 300), hwnd)
                        bulan_ctrl = self._wait_for_bulan_card(form_root, row_idx, timeout_sec=1.8)
                        if bulan_ctrl is not None:
                            break
                    if bulan_ctrl is None:
                        raise ElementNotFoundError(
                            f"Kartu bulan ke-{row_idx + 1} ({bulan_label}) belum muncul setelah klik 'Tambah Bulan'."
                        )
            else:
                bulan_ctrl = self._find_control(
                    form_root,
                    "bulan_select",
                    occurrence_index=0,
                    include_offscreen=True,
                )

            self._ensure_in_view(bulan_ctrl, form_root, hwnd)

            # Lewati klik dropdown bila bulan pada kartu sudah cocok (mis. default 'Januari', 'Februari')
            current_month = str(getattr(bulan_ctrl, "Name", "") or "").strip()
            if match_month_option(bulan_label, [current_month]).status == "exact":
                self._log("info", f"Bulan baris ke-{row_idx + 1} sudah '{current_month}'.")
            else:
                self._log("info", f"Memilih Bulan: {bulan_label} (Jumlah: {jumlah_str})")
                self._safe_click(bulan_ctrl, hwnd)
                self._sleep_guarded(self._timing_sec("after_focus", 150), hwnd)
                self._select_month_from_listbox(form_root, window, hwnd, bulan_ctrl, bulan_label)

            jumlah_ctrl = self._wait_until_enabled(
                form_root,
                "jumlah_input",
                hwnd,
                occurrence_index=row_idx,
                include_offscreen=True,
            )
            self._log("info", f"Mengisi Jumlah {bulan_label}: {jumlah_str}")
            self._type_or_paste(jumlah_ctrl, jumlah_str, hwnd)

            # Di ARKAS 4.3.3, Satuan hanya aktif di baris ke-0; baris berikutnya read-only mirror.
            if row_idx == 0 and satuan:
                try:
                    sat_status, picked_satuan = self._fill_satuan_row0(form_root, hwnd, bulan_label, satuan)
                    if sat_status == "closest" and picked_satuan:
                        self._last_warnings.append(
                            f"Satuan '{satuan}' tidak ada di ARKAS — otomatis dipilih satuan terdekat: '{picked_satuan}'. Silakan cek sebelum Simpan."
                        )
                    elif sat_status == "not_found":
                        self._satuan_not_found = True
                        self._satuan_not_found_label = satuan
                        self._last_warnings.append(
                            f"Satuan '{satuan}' tidak cocok di dropdown ARKAS — silakan pilih Satuan manual sebelum Simpan."
                        )
                except ElementNotFoundError:
                    pass

    def _run_field_sequence(
        self,
        fields: list[str],
        item: dict[str, Any],
        selected_months: list[dict[str, Any]],
        *,
        auto_open_modal: bool = False,
        auto_submit: bool = False,
    ) -> FillReport:
        self.stop_event.clear()
        self._last_warnings = []
        self._satuan_not_found = False
        self._satuan_not_found_label = ""
        filled: list[str] = []
        current_field: str | None = None
        action_type = str(item.get("action_type") or "add")

        try:
            import uiautomation as auto

            with auto.UIAutomationInitializerInThread():
                self.check_abort()
                window = self.find_arkas_window()
                hwnd = self._bring_to_front(window)
                if auto_open_modal:
                    form_root = self._ensure_rkas_modal_open(window, hwnd, action_type)
                else:
                    form_root = self._resolve_form_root(window)
                    self.assert_form_ready(form_root)

                for field_key in fields:
                    current_field = field_key
                    self.check_abort()
                    self.assert_arkas_focused(hwnd)

                    if field_key == "kegiatan":
                        self._fill_kegiatan(form_root, hwnd, item)
                    elif field_key == "rekening":
                        self._fill_rekening(form_root, hwnd, item)
                    elif field_key == "uraian":
                        self._fill_uraian(form_root, hwnd, item)
                    elif field_key == "harga_satuan":
                        self._fill_harga_satuan(form_root, hwnd, item)
                    elif field_key == "bulan":
                        self._fill_months(form_root, window, hwnd, item, selected_months)
                    filled.append(field_key)

                if auto_submit:
                    if self._satuan_not_found:
                        lbl = self._satuan_not_found_label or str(item.get("satuan") or "-")
                        return FillReport(
                            success=False,
                            status="manual_required",
                            message=(
                                f"Satuan '{lbl}' tidak ditemukan di dropdown ARKAS — "
                                "silakan pilih Satuan manual di ARKAS lalu klik Simpan."
                            ),
                            filled_fields=filled,
                            stopped_at_field="bulan",
                            warnings=list(self._last_warnings),
                        )
                    current_field = "submit"
                    self._submit_and_confirm_close(form_root, window, hwnd)
                    filled.append("submit")

            if auto_submit:
                msg = "Tersimpan otomatis di ARKAS."
                if self._last_warnings:
                    msg = "Tersimpan otomatis (catatan: " + " ".join(self._last_warnings) + ")"
                return FillReport(
                    success=True,
                    status="saved",
                    message=msg,
                    filled_fields=filled,
                    warnings=list(self._last_warnings),
                )

            if self._last_warnings:
                return FillReport(
                    success=True,
                    status="filled",
                    message="Form terisi (perlu cek manual): " + " ".join(self._last_warnings),
                    filled_fields=filled,
                    warnings=list(self._last_warnings),
                )

            return FillReport(
                success=True,
                status="filled",
                message="Form terisi — silakan periksa kembali di ARKAS lalu klik Simpan secara manual.",
                filled_fields=filled,
            )
        except UraianManualRequiredError as exc:
            return FillReport(
                success=False,
                status="manual_required",
                message=str(exc),
                filled_fields=filled,
                stopped_at_field="uraian",
            )
        except ForbiddenActionError as exc:
            return FillReport(
                success=False,
                status="blocked",
                message=str(exc),
                filled_fields=filled,
                stopped_at_field=current_field,
            )
        except AutofillAbortedError as exc:
            return FillReport(
                success=False,
                status="aborted",
                message=str(exc),
                filled_fields=filled,
                stopped_at_field=current_field,
            )
        except FocusLostError as exc:
            return FillReport(
                success=False,
                status="aborted",
                message=str(exc),
                filled_fields=filled,
                stopped_at_field=current_field,
            )
        except FormSubmitError as exc:
            return FillReport(
                success=False,
                status="error",
                message=str(exc),
                filled_fields=filled,
                stopped_at_field="submit",
            )
        except AutofillError as exc:
            return FillReport(
                success=False,
                status="error",
                message=str(exc),
                filled_fields=filled,
                stopped_at_field=current_field,
            )
        except Exception as exc:
            return FillReport(
                success=False,
                status="error",
                message=f"Kesalahan tak terduga saat mengisi ARKAS: {exc}",
                filled_fields=filled,
                stopped_at_field=current_field,
            )

    def fill_item(
        self,
        item: dict[str, Any],
        selected_months: list[dict[str, Any]] | None = None,
        *,
        auto_open_modal: bool = True,
        auto_submit: bool = True,
    ) -> FillReport:
        """Mengisi 1 kartu antrean RKAS ke form ARKAS 4 (opsional auto-open modal & auto-simpan)."""
        action_type = str(item.get("action_type") or "add")
        if action_type == "delete":
            return FillReport(
                success=False,
                status="blocked",
                message="Item bertanda HAPUS hanya berupa pengingat manual — hapus sendiri di ARKAS lalu Tandai Selesai.",
            )

        months = selected_months if selected_months is not None else list(item.get("alokasi_bulanan") or [])

        if action_type == "update":
            fields = compute_changed_fields(item.get("before"), item.get("after"))
            if not fields:
                fields = ["harga_satuan", "bulan"]
        else:
            fields = ["kegiatan", "rekening", "uraian", "harga_satuan", "bulan"]

        return self._run_field_sequence(
            fields,
            item,
            months,
            auto_open_modal=auto_open_modal,
            auto_submit=auto_submit,
        )

    def fill_single_field(
        self,
        field_key: str,
        item: dict[str, Any],
        selected_months: list[dict[str, Any]] | None = None,
    ) -> FillReport:
        """Mengisi satu field spesifik (fallback tombol 'Isi Per Field' — selalu tanpa auto-open & tanpa auto-simpan)."""
        if str(item.get("action_type") or "add") == "delete":
            return FillReport(
                success=False,
                status="blocked",
                message="Item bertanda HAPUS hanya berupa pengingat manual.",
            )
        if field_key not in ("kegiatan", "rekening", "uraian", "harga_satuan", "bulan"):
            return FillReport(
                success=False,
                status="error",
                message=f"Field '{field_key}' tidak dikenal.",
            )
        months = selected_months if selected_months is not None else list(item.get("alokasi_bulanan") or [])
        return self._run_field_sequence(
            [field_key],
            item,
            months,
            auto_open_modal=False,
            auto_submit=False,
        )
