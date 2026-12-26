"""Panel Tab BKU / Penatausahaan (CustomTkinter) untuk SIKAS -> ARKAS 4 Helper v2.0."""

from __future__ import annotations

import threading
from collections.abc import Callable
from typing import Any

import customtkinter as ctk

from api_client import ApiError, SikasApiClient
from bku_matcher import MONTH_ID_NAMES, build_bku_copy_payload
from bku_uia import ArkasBkuUiaEngine
from panel_shared import (
    STATUS_BADGE,
    STATUS_FILTERS,
    apply_action_banner,
    format_rupiah as _fmt_rupiah,
    pick_next_auto_advance_item,
    truncate_text as _trunc,
)
from table_widget import ColumnSpec, QueueTableWidget
from uia_base import FillReport

BKU_TABLE_COLUMNS: list[ColumnSpec] = [
    ("no", "No", 42, "center", False),
    ("jenis", "Jenis", 74, "center", False),
    ("tanggal", "Tanggal", 104, "w", False),
    ("pihak", "Toko / Penerima", 190, "w", True),
    ("uraian", "Uraian / NTPN", 260, "w", True),
    ("metode", "Metode", 82, "center", False),
    ("nominal", "Nominal", 114, "e", False),
    ("status", "Status", 78, "center", False),
]

BKU_COMPACT_COLUMNS = ["no", "uraian", "nominal", "status"]
BKU_WIDE_COLUMNS = ["no", "uraian", "pihak", "tanggal", "jenis", "metode", "nominal", "status"]
BKU_COMPACT_WIDTHS = {"no": 34, "nominal": 96, "status": 64}


def _format_bku_tooltip(item: dict[str, Any]) -> str:
    etype = str(item.get("entry_type") or "belanja")
    e_label, _e_color = ENTRY_BADGE.get(etype, ("KAS", "#64748b"))
    p_label, _p_color = STATUS_BADGE.get(str(item.get("progress_status") or "pending"), ("BELUM", "#64748b"))
    nominal_text = _fmt_rupiah(item.get("nominal"))

    nama_toko = str(item.get("nama_toko") or "").strip()
    nama_penerima = str(item.get("nama_penerima_pembayaran") or "").strip()
    pihak_text = nama_toko or (f"{nama_penerima} (Perorangan)" if nama_penerima else "")

    lines: list[str] = []
    if etype == "lapor_pajak":
        ntpn_text = str(item.get("ntpn") or "-")
        tgl_lapor = str(item.get("tanggal_label") or item.get("tanggal") or "-")
        tgl_trx = str(item.get("tanggal_transaksi_label") or "")
        lines.append(f"Uraian: Lapor {tgl_lapor} • NTPN: {ntpn_text}")
        if pihak_text:
            lines.append(f"Toko / Penerima: {pihak_text}")
        if tgl_trx and tgl_trx != tgl_lapor:
            lines.append(f"Tgl Transaksi: {tgl_trx}")
        else:
            lines.append(f"Tanggal: {tgl_lapor}")
        lines.append(f"Nominal: {nominal_text}  |  {e_label}  |  {p_label}")
    elif etype == "belanja":
        uraian_text = str(item.get("uraian") or "-")
        tgl_text = str(item.get("tanggal_label") or item.get("tanggal") or "-")
        metode_text = "NON-TUNAI" if "non" in str(item.get("jenis_transaksi") or "").lower() else "TUNAI"
        lines.append(f"Uraian: {uraian_text}")
        if pihak_text:
            lines.append(f"Toko / Penerima: {pihak_text}")
        lines.append(f"Tanggal: {tgl_text}")
        lines.append(f"Nominal: {nominal_text}  |  {e_label}  |  {metode_text}  |  {p_label}")
    else:
        uraian_text = str(item.get("uraian") or "-")
        tgl_text = str(item.get("tanggal_label") or item.get("tanggal") or "-")
        lines.append(f"Uraian: {uraian_text}")
        if pihak_text:
            lines.append(f"Toko / Penerima: {pihak_text}")
        lines.append(f"Tanggal: {tgl_text}")
        lines.append(f"Nominal: {nominal_text}  |  {e_label}  |  {p_label}")

    return "\n".join(lines)

ENTRY_BADGE = {
    "penerimaan": ("TERIMA", "#0284c7"),
    "penarikan": ("TARIK", "#7c3aed"),
    "setor": ("SETOR", "#0d9488"),
    "belanja": ("BELANJA", "#2563eb"),
    "lapor_pajak": ("PAJAK", "#d97706"),
    "bunga": ("BUNGA", "#4f46e5"),
}

TYPE_FILTERS = {
    "Semua Jenis": "all",
    "Belanja saja": "belanja",
    "Lapor Pajak": "lapor_pajak",
    "Kas Manual": "kas",
}


class BkuPanel(ctk.CTkFrame):
    """Panel antrean kronologis BKU & Auto-Fill form 'Tambah Pembelanjaan' ARKAS 4."""

    def __init__(
        self,
        master: Any,
        *,
        speed_var: ctk.StringVar,
        auto_advance_var: ctk.BooleanVar,
        on_log: Callable[[str, str], None],
        on_fill_state_change: Callable[[bool], None],
        on_auth_expired: Callable[[str], None],
    ) -> None:
        super().__init__(master, fg_color="transparent")
        self.speed_var = speed_var
        self.auto_advance_var = auto_advance_var
        self.on_log = on_log
        self.on_fill_state_change = on_fill_state_change
        self.on_auth_expired = on_auth_expired

        self.api_client: SikasApiClient | None = None
        self.profile: dict[str, Any] = {}
        self.options_data: dict[str, Any] = {"years": [], "penganggarans": []}
        self.queue_items: list[dict[str, Any]] = []
        self.filtered_items: list[dict[str, Any]] = []
        self.queue_summary: dict[str, int] = {}
        self.queue_error: str | None = None
        self.selected_item: dict[str, Any] | None = None
        self.is_loading = False
        self.is_filling = False
        self.stop_event = threading.Event()
        self.show_per_step = False
        self._pending_auto_advance = False
        self._failed_progress_status: str | None = None
        self._countdown_id: str | None = None

        self._year_map: dict[str, int] = {}
        self._variant_map: dict[str, dict[str, Any]] = {}
        self._month_map: dict[str, int] = {}
        self._last_detail_width = 0

        self._build_ui()

    def _build_ui(self) -> None:
        self.grid_columnconfigure(0, weight=1)
        self.grid_rowconfigure(2, weight=1)

        # Row 0: Filter bar
        filters = ctk.CTkFrame(self, corner_radius=8)
        filters.grid(row=0, column=0, sticky="ew", pady=(0, 4))
        filters.grid_columnconfigure((0, 1, 2), weight=1)

        self.year_var = ctk.StringVar(value="-")
        self.year_menu = ctk.CTkOptionMenu(
            filters,
            variable=self.year_var,
            values=["-"],
            height=26,
            font=ctk.CTkFont(size=11),
            command=self._on_year_change,
        )
        self.year_menu.grid(row=0, column=0, padx=(6, 2), pady=(6, 3), sticky="ew")

        self.variant_var = ctk.StringVar(value="-")
        self.variant_menu = ctk.CTkOptionMenu(
            filters,
            variable=self.variant_var,
            values=["-"],
            height=26,
            font=ctk.CTkFont(size=11),
            command=self._on_variant_change,
        )
        self.variant_menu.grid(row=0, column=1, padx=2, pady=(6, 3), sticky="ew")

        self.month_var = ctk.StringVar(value="-")
        self.month_menu = ctk.CTkOptionMenu(
            filters,
            variable=self.month_var,
            values=["-"],
            height=26,
            font=ctk.CTkFont(size=11),
            command=lambda _v: self._load_queue(),
        )
        self.month_menu.grid(row=0, column=2, padx=(2, 6), pady=(6, 3), sticky="ew")

        row1 = ctk.CTkFrame(filters, fg_color="transparent")
        row1.grid(row=1, column=0, columnspan=3, sticky="ew", padx=6, pady=(0, 3))
        row1.grid_columnconfigure((0, 1), weight=1)

        self.type_filter_var = ctk.StringVar(value="Semua Jenis")
        ctk.CTkOptionMenu(
            row1,
            variable=self.type_filter_var,
            values=list(TYPE_FILTERS.keys()),
            height=24,
            font=ctk.CTkFont(size=10),
            command=lambda _v: self._apply_local_filter(),
        ).grid(row=0, column=0, padx=(0, 2), sticky="ew")

        self.status_filter_var = ctk.StringVar(value="Semua")
        ctk.CTkOptionMenu(
            row1,
            variable=self.status_filter_var,
            values=list(STATUS_FILTERS.keys()),
            height=24,
            font=ctk.CTkFont(size=10),
            command=lambda _v: self._apply_local_filter(),
        ).grid(row=0, column=1, padx=(2, 0), sticky="ew")

        row2 = ctk.CTkFrame(filters, fg_color="transparent")
        row2.grid(row=2, column=0, columnspan=3, sticky="ew", padx=6, pady=(0, 6))
        row2.grid_columnconfigure(0, weight=1)

        self.search_entry = ctk.CTkEntry(
            row2,
            placeholder_text="Cari toko / uraian / no. nota...",
            height=26,
            font=ctk.CTkFont(size=10),
        )
        self.search_entry.grid(row=0, column=0, sticky="ew")
        self.search_entry.bind("<KeyRelease>", lambda _e: self._apply_local_filter())

        ctk.CTkButton(
            row2,
            text="×",
            width=26,
            height=26,
            fg_color="#64748b",
            hover_color="#475569",
            font=ctk.CTkFont(size=11),
            command=self._clear_search,
        ).grid(row=0, column=1, padx=(3, 0))

        # Row 1: Summary bar
        self.summary_lbl = ctk.CTkLabel(
            self,
            text="Tab BKU siap — memuat data...",
            font=ctk.CTkFont(size=11, weight="bold"),
            anchor="w",
        )
        self.summary_lbl.grid(row=1, column=0, sticky="ew", padx=2, pady=(0, 2))

        # Row 2: Queue table
        self.queue_table = QueueTableWidget(
            self,
            columns=BKU_TABLE_COLUMNS,
            on_select=self._on_table_select,
            style_prefix="Bku",
            compact_columns=BKU_COMPACT_COLUMNS,
            wide_columns=BKU_WIDE_COLUMNS,
            compact_widths=BKU_COMPACT_WIDTHS,
            tooltip_formatter=_format_bku_tooltip,
        )
        self.queue_table.grid(row=2, column=0, sticky="nsew", pady=(0, 4))
        self.list_frame = self.queue_table

        # Row 3: Detail card
        self.detail_frame = ctk.CTkFrame(self, corner_radius=8)
        self.detail_frame.grid(row=3, column=0, sticky="ew", pady=(0, 4))
        self.detail_frame.grid_columnconfigure(0, weight=1)
        self.detail_frame.bind("<Configure>", self._on_detail_resize)

        header = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        header.grid(row=0, column=0, sticky="ew", padx=8, pady=(6, 1))
        header.grid_columnconfigure(0, weight=1)

        self.detail_title_lbl = ctk.CTkLabel(
            header,
            text="Pilih 1 transaksi BKU dari daftar di atas.",
            font=ctk.CTkFont(size=12, weight="bold"),
            justify="left",
            wraplength=335,
            anchor="w",
        )
        self.detail_title_lbl.grid(row=0, column=0, sticky="ew")

        self.copy_btn = ctk.CTkButton(
            header,
            text="Salin",
            width=52,
            height=22,
            font=ctk.CTkFont(size=10),
            fg_color="#475569",
            hover_color="#334155",
            state="disabled",
            command=lambda: self._copy_field("uraian"),
        )
        self.copy_btn.grid(row=0, column=1, padx=(6, 0), sticky="ne")

        self.detail_meta_lbl = ctk.CTkLabel(
            self.detail_frame,
            text="",
            font=ctk.CTkFont(size=10),
            text_color="#64748b",
            justify="left",
            wraplength=395,
            anchor="w",
        )
        self.detail_meta_lbl.grid(row=1, column=0, sticky="ew", padx=8, pady=(0, 3))

        # Quick-copy bar untuk transaksi non-belanja (Penerimaan / Tarik / Setor / Pajak / Bunga)
        self.quick_copy_bar = ctk.CTkFrame(self.detail_frame, fg_color=("gray94", "gray17"), corner_radius=6)
        self.quick_copy_bar.grid_columnconfigure((0, 1, 2), weight=1)
        ctk.CTkButton(
            self.quick_copy_bar,
            text="Salin Nominal",
            height=24,
            font=ctk.CTkFont(size=10),
            fg_color="#334155",
            command=lambda: self._copy_field("nominal"),
        ).grid(row=0, column=0, padx=2, pady=3, sticky="ew")
        ctk.CTkButton(
            self.quick_copy_bar,
            text="Salin Tanggal",
            height=24,
            font=ctk.CTkFont(size=10),
            fg_color="#334155",
            command=lambda: self._copy_field("tanggal"),
        ).grid(row=0, column=1, padx=2, pady=3, sticky="ew")
        self.copy_ntpn_btn = ctk.CTkButton(
            self.quick_copy_bar,
            text="Salin NTPN",
            height=24,
            font=ctk.CTkFont(size=10),
            fg_color="#b45309",
            command=lambda: self._copy_field("ntpn"),
        )
        self.copy_ntpn_btn.grid(row=0, column=2, padx=2, pady=3, sticky="ew")

        # Banner status / error + tombol Coba Lagi
        self.action_banner = ctk.CTkFrame(self.detail_frame, corner_radius=6)
        self.action_banner.grid_columnconfigure(0, weight=1)
        self.action_status_lbl = ctk.CTkLabel(
            self.action_banner,
            text="",
            font=ctk.CTkFont(size=10, weight="bold"),
            justify="left",
            wraplength=310,
            padx=8,
            pady=4,
            anchor="w",
        )
        self.action_status_lbl.grid(row=0, column=0, sticky="ew")
        self.action_retry_btn = ctk.CTkButton(
            self.action_banner,
            text="Coba Lagi",
            width=72,
            height=22,
            font=ctk.CTkFont(size=10, weight="bold"),
            fg_color="#dc2626",
            hover_color="#b91c1c",
            command=self._on_retry_progress,
        )

        # Action bar 1: Isi Form BKU + kecepatan + toggle Per Bagian
        action_top = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        action_top.grid(row=4, column=0, sticky="ew", padx=8, pady=(0, 3))
        action_top.grid_columnconfigure(0, weight=1)

        self.fill_btn = ctk.CTkButton(
            action_top,
            text="Isi Form BKU",
            height=30,
            font=ctk.CTkFont(size=11, weight="bold"),
            state="disabled",
            command=self._on_fill_click,
        )
        self.fill_btn.grid(row=0, column=0, sticky="ew")

        ctk.CTkOptionMenu(
            action_top,
            variable=self.speed_var,
            values=["normal", "slow"],
            width=74,
            height=30,
            font=ctk.CTkFont(size=10),
        ).grid(row=0, column=1, padx=(4, 0))

        self.per_step_btn = ctk.CTkButton(
            action_top,
            text="Per Bagian ▾",
            width=84,
            height=30,
            fg_color="#475569",
            hover_color="#334155",
            font=ctk.CTkFont(size=10),
            command=self._toggle_per_step_bar,
        )
        self.per_step_btn.grid(row=0, column=2, padx=(4, 0))

        # Per Bagian bar (tersembunyi default)
        self.step_bar = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        self.step_bar.grid_columnconfigure((0, 1, 2), weight=1)
        self.step_btns: list[ctk.CTkButton] = []
        for idx, (label, step_key) in enumerate([("1. Nota", "nota"), ("2. Barang", "barang"), ("3. Pajak", "pajak")]):
            btn = ctk.CTkButton(
                self.step_bar,
                text=label,
                height=24,
                font=ctk.CTkFont(size=10),
                fg_color="#475569",
                hover_color="#334155",
                state="disabled",
                command=lambda k=step_key: self._on_fill_step(k),
            )
            btn.grid(row=0, column=idx, padx=2, sticky="ew")
            self.step_btns.append(btn)

        # Action bar 2: Progress + Auto checkbox
        status_bar = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        status_bar.grid(row=6, column=0, sticky="ew", padx=8, pady=(1, 6))
        status_bar.grid_columnconfigure((0, 1, 2), weight=1)
        status_bar.grid_columnconfigure(3, weight=0)

        self.done_btn = ctk.CTkButton(
            status_bar,
            text="✓ Selesai",
            height=26,
            font=ctk.CTkFont(size=11, weight="bold"),
            fg_color="#059669",
            hover_color="#047857",
            state="disabled",
            command=lambda: self._mark_progress("done"),
        )
        self.done_btn.grid(row=0, column=0, padx=(0, 2), sticky="ew")

        self.skip_btn = ctk.CTkButton(
            status_bar,
            text="Lewati",
            height=26,
            font=ctk.CTkFont(size=11),
            fg_color="#d97706",
            hover_color="#b45309",
            state="disabled",
            command=lambda: self._mark_progress("skipped"),
        )
        self.skip_btn.grid(row=0, column=1, padx=2, sticky="ew")

        self.reset_btn = ctk.CTkButton(
            status_bar,
            text="Reset",
            height=26,
            font=ctk.CTkFont(size=11),
            fg_color="#64748b",
            hover_color="#475569",
            state="disabled",
            command=lambda: self._mark_progress("pending"),
        )
        self.reset_btn.grid(row=0, column=2, padx=(2, 2), sticky="ew")

        ctk.CTkCheckBox(
            status_bar,
            text="Auto",
            variable=self.auto_advance_var,
            width=52,
            checkbox_width=14,
            checkbox_height=14,
            font=ctk.CTkFont(size=10),
        ).grid(row=0, column=3, padx=(4, 0), sticky="e")

    def reset_state(self) -> None:
        self.stop_event.set()
        self._cancel_countdown()
        self.api_client = None
        self.options_data = {"years": [], "penganggarans": []}
        self.queue_items = []
        self.filtered_items = []
        self.selected_item = None
        self.queue_error = None
        self._render_queue_cards()
        self._select_item(None)

    def load_options(self, api_client: SikasApiClient, profile: dict[str, Any]) -> None:
        self.api_client = api_client
        self.profile = profile
        self.summary_lbl.configure(text="Memuat opsi BKU dari SIKAS...")
        self.on_log("info", "Memuat opsi BKU dari SIKAS...")

        def worker() -> None:
            try:
                data = api_client.get_bku_options()
            except ApiError as exc:
                self.after(0, lambda e=exc: self._handle_api_error(e))
                return
            except Exception as exc:
                self.after(0, lambda e=str(exc): self._handle_api_error(ApiError(f"Gagal memuat opsi BKU: {e}")))
                return
            self.after(0, lambda: self._on_options_loaded(data))

        threading.Thread(target=worker, daemon=True).start()

    def _on_options_loaded(self, data: dict[str, Any]) -> None:
        self.options_data = data
        years = list(data.get("years") or [])
        self._year_map = {str(y): int(y) for y in years}
        labels = [str(y) for y in years] or ["-"]
        self.year_menu.configure(values=labels)
        self.year_var.set(labels[0])
        self._populate_variants()

    def _populate_variants(self) -> None:
        selected_year = self._year_map.get(self.year_var.get())
        self._variant_map = {}
        labels: list[str] = []
        for entry in (self.options_data.get("penganggarans") or []):
            if selected_year is not None and int(entry.get("tahun_anggaran") or 0) != selected_year:
                continue
            label = str(entry.get("variant_title") or entry.get("variant"))
            if label in self._variant_map:
                label = f"{label} #{entry.get('penganggaran_id')}"
            self._variant_map[label] = entry
            labels.append(label)

        if not labels:
            labels = ["-"]
        self.variant_menu.configure(values=labels)
        self.variant_var.set(labels[0])
        self._populate_months()

    def _populate_months(self) -> None:
        entry = self._variant_map.get(self.variant_var.get())
        self._month_map = {}
        labels: list[str] = []
        if entry:
            for m in (entry.get("months") or []):
                bulan_num = int(m.get("bulan") or 0)
                if 1 <= bulan_num <= 12:
                    lbl = f"{m.get('label') or MONTH_ID_NAMES[bulan_num]} ({m.get('total_count', 0)})"
                    self._month_map[lbl] = bulan_num
                    labels.append(lbl)
        if not labels:
            labels = ["Belum ada data"]
        self.month_menu.configure(values=labels)
        self.month_var.set(labels[0])
        self._load_queue()

    def _on_year_change(self, _value: str) -> None:
        self._populate_variants()

    def _on_variant_change(self, _value: str) -> None:
        self._populate_months()

    def _current_selection(self) -> tuple[str, int, int] | None:
        entry = self._variant_map.get(self.variant_var.get())
        bulan = self._month_map.get(self.month_var.get())
        if not entry or not bulan:
            return None
        return (str(entry["variant"]), int(entry["penganggaran_id"]), int(bulan))

    def _load_queue(self) -> None:
        if not self.api_client:
            return
        sel = self._current_selection()
        if sel is None:
            self.queue_items = []
            self.queue_error = None
            self.summary_lbl.configure(text="Belum ada transaksi BKU pada periode ini.")
            self._render_queue_cards()
            self._select_item(None)
            return

        variant, penganggaran_id, bulan = sel
        client = self.api_client
        self.is_loading = True
        self.queue_error = None
        self.summary_lbl.configure(text="⏳ Memuat antrean BKU...")
        self._render_queue_cards()

        def worker() -> None:
            try:
                data = client.get_bku_queue(variant, penganggaran_id, bulan)
            except ApiError as exc:
                self.after(0, lambda e=exc: self._handle_api_error(e))
                return
            except Exception as exc:
                self.after(0, lambda e=str(exc): self._handle_api_error(ApiError(f"Gagal memuat antrean BKU: {e}")))
                return
            self.after(0, lambda: self._on_queue_loaded(data))

        threading.Thread(target=worker, daemon=True).start()

    def _on_queue_loaded(self, data: dict[str, Any]) -> None:
        prev_key = self.selected_item.get("item_key") if self.selected_item else None
        should_advance = self._pending_auto_advance
        self._pending_auto_advance = False
        self.is_loading = False
        self.queue_error = None
        self.queue_items = list(data.get("items") or [])
        self.queue_summary = dict(data.get("summary") or {})
        self._apply_local_filter(keep_key=prev_key, auto_advance_from_key=prev_key if should_advance else None)
        total = int(self.queue_summary.get("total") or 0)
        self.on_log("info", f"Siap: {total} transaksi BKU dimuat dari SIKAS.")

    def _clear_search(self) -> None:
        self.search_entry.delete(0, "end")
        self._apply_local_filter()

    def _apply_local_filter(
        self,
        keep_key: str | None = None,
        auto_advance_from_key: str | None = None,
    ) -> None:
        if self.queue_error or self.is_loading:
            self._render_queue_cards()
            return

        type_mode = TYPE_FILTERS.get(self.type_filter_var.get(), "all")
        status_mode = STATUS_FILTERS.get(self.status_filter_var.get(), "all")
        query = self.search_entry.get().strip().lower()

        filtered: list[dict[str, Any]] = []
        for item in self.queue_items:
            etype = str(item.get("entry_type") or "")
            if type_mode == "belanja" and etype != "belanja":
                continue
            if type_mode == "lapor_pajak" and etype != "lapor_pajak":
                continue
            if type_mode == "kas" and etype in ("belanja", "lapor_pajak"):
                continue
            if status_mode != "all" and item.get("progress_status") != status_mode:
                continue
            if query:
                haystack = " ".join(
                    [
                        str(item.get("uraian") or ""),
                        str(item.get("nama_toko") or ""),
                        str(item.get("nama_penerima_pembayaran") or ""),
                        str(item.get("nomor_telepon") or ""),
                        str(item.get("nomor_nota") or ""),
                        str(item.get("ntpn") or ""),
                        str(item.get("kode_kegiatan") or ""),
                        str(item.get("kode_rekening") or ""),
                    ]
                ).lower()
                if query not in haystack:
                    continue
            filtered.append(item)

        self.filtered_items = filtered
        done = int(self.queue_summary.get("done") or 0)
        total = int(self.queue_summary.get("total") or 0)
        stale = int(self.queue_summary.get("stale") or 0)
        summary = f"Menampilkan {len(filtered)} dari {total} tx  •  {done} Selesai"
        if stale > 0:
            summary += f"  •  ⚠ {stale} Cek Ulang"
        self.summary_lbl.configure(text=summary)

        if auto_advance_from_key and filtered:
            next_item = pick_next_auto_advance_item(filtered, auto_advance_from_key)
            if next_item is not None:
                self._select_item(next_item, rerender=True)
                return

        if keep_key:
            reselected = next((it for it in filtered if it.get("item_key") == keep_key), None)
            if reselected:
                self._select_item(reselected, rerender=True)
                return

        if filtered:
            self._select_item(filtered[0], rerender=True)
        else:
            self._select_item(None)
            self._render_queue_cards()

    def _on_table_select(self, item: dict[str, Any]) -> None:
        self._select_item(item, rerender=False)

    def _on_detail_resize(self, event: Any) -> None:
        width = int(getattr(event, "width", 0) or 0)
        if width < 180 or abs(width - self._last_detail_width) < 16:
            return
        self._last_detail_width = width
        self.detail_title_lbl.configure(wraplength=max(180, width - 84))
        self.detail_meta_lbl.configure(wraplength=max(200, width - 24))

    def _render_queue_cards(self) -> None:
        if self.is_loading:
            self.queue_table.show_loading("⏳ Memuat antrean BKU...")
            return

        if self.queue_error:
            self.queue_table.show_error(
                "⚠ Gagal memuat antrean BKU",
                self.queue_error,
                on_retry=self._load_queue,
            )
            return

        if not self.filtered_items:
            self.queue_table.show_empty("Tidak ada transaksi BKU yang cocok dengan filter.")
            return

        selected_key = self.selected_item.get("item_key") if self.selected_item else None
        rows: list[tuple[dict[str, Any], tuple[str, ...], str | None]] = []

        for idx, item in enumerate(self.filtered_items, start=1):
            etype = str(item.get("entry_type") or "belanja")
            e_label, _e_color = ENTRY_BADGE.get(etype, ("TX", "#2563eb"))
            p_status = str(item.get("progress_status") or "pending")
            p_label, _p_color = STATUS_BADGE.get(p_status, ("BELUM", "#64748b"))

            nama_toko = str(item.get("nama_toko") or "").strip()
            nama_penerima = str(item.get("nama_penerima_pembayaran") or "").strip()

            if etype == "lapor_pajak":
                tanggal_text = str(item.get("tanggal_transaksi_label") or item.get("tanggal_label") or "-")
                pihak_text = nama_toko or (f"{nama_penerima} (Perorangan)" if nama_penerima else "-")
                ntpn_text = str(item.get("ntpn") or "-")
                uraian_text = f"Lapor {item.get('tanggal_label') or item.get('tanggal') or '-'} • NTPN: {ntpn_text}"
                metode_text = "-"
            elif etype == "belanja":
                tanggal_text = str(item.get("tanggal_label") or item.get("tanggal") or "-")
                pihak_text = nama_toko or (f"{nama_penerima} (Perorangan)" if nama_penerima else "-")
                uraian_text = str(item.get("uraian") or "-")
                metode_text = "NON-TUNAI" if "non" in str(item.get("jenis_transaksi") or "").lower() else "TUNAI"
            else:
                tanggal_text = str(item.get("tanggal_label") or item.get("tanggal") or "-")
                pihak_text = "-"
                uraian_text = str(item.get("uraian") or "-")
                metode_text = "-"

            nominal_text = _fmt_rupiah(item.get("nominal"))

            status_tag: str | None = None
            if p_status == "done":
                status_tag = "status_done"
            elif p_status == "skipped":
                status_tag = "status_skipped"
            elif p_status == "stale":
                status_tag = "status_stale"

            values = (str(idx), e_label, tanggal_text, pihak_text, uraian_text, metode_text, nominal_text, p_label)
            rows.append((item, values, status_tag))

        self.queue_table.set_rows(rows, selected_key=str(selected_key) if selected_key else None)

    def _select_item(self, item: dict[str, Any] | None, rerender: bool = False, preserve_banner: bool = False) -> None:
        self.selected_item = item
        if item is None:
            self.detail_title_lbl.configure(text="Pilih 1 transaksi BKU dari daftar di atas.")
            self.detail_meta_lbl.configure(text="")
            self.copy_btn.configure(state="disabled")
            self.quick_copy_bar.grid_forget()
            if not preserve_banner:
                self._clear_action_banner()
            self.fill_btn.configure(state="disabled", text="Isi Form BKU")
            for btn in self.step_btns:
                btn.configure(state="disabled")
            self.done_btn.configure(state="disabled")
            self.skip_btn.configure(state="disabled")
            self.reset_btn.configure(state="disabled")
            return

        etype = str(item.get("entry_type") or "belanja")
        can_fill = bool(item.get("can_autofill", False)) and etype in ("belanja", "lapor_pajak")
        title = str(item.get("uraian") or item.get("nama_toko") or "-")
        self.detail_title_lbl.configure(text=_trunc(title, 70))
        self.copy_btn.configure(state="normal")

        if etype == "belanja" and can_fill:
            items = list(item.get("items") or [])
            jt = "Non Tunai" if "non" in str(item.get("jenis_transaksi") or "").lower() else "Tunai"
            siplah_tag = " • SIPLah" if item.get("is_siplah") else ""
            pajak = item.get("pajak") if isinstance(item.get("pajak"), dict) else {}
            pajak_str = ""
            if pajak.get("has_pajak"):
                p_parts = []
                if pajak.get("jenis"):
                    p_parts.append(f"{pajak['jenis']} {_fmt_rupiah(pajak.get('nominal'))}")
                if pajak.get("pajak_daerah"):
                    p_parts.append(f"{pajak['pajak_daerah']} {_fmt_rupiah(pajak.get('nominal_daerah'))}")
                pajak_str = "\nPajak: " + ", ".join(p_parts)

            nama_toko = str(item.get("nama_toko") or "").strip()
            nama_penerima = str(item.get("nama_penerima_pembayaran") or "").strip()
            if not nama_toko and nama_penerima:
                entity_meta = f"Penerima: {nama_penerima} (Perorangan)"
            else:
                entity_meta = f"Toko: {nama_toko or '-'}"
            telp_meta = f"Telp: {str(item.get('nomor_telepon') or '').strip() or '-'}"

            meta = (
                f"{item.get('tanggal_label')}  •  {jt}{siplah_tag}  •  {_fmt_rupiah(item.get('nominal'))}\n"
                f"{entity_meta}  |  {telp_meta}  |  Nota: {item.get('nomor_nota') or '-'}\n"
                f"Rincian: {len(items)} item  |  Keg: {item.get('kode_kegiatan') or '-'}{pajak_str}"
            )
            self.detail_meta_lbl.configure(text=meta)
            self.quick_copy_bar.grid_forget()
            if not preserve_banner:
                self._clear_action_banner()
            self.fill_btn.configure(state="normal", text="Isi Form BKU")
            for btn in self.step_btns:
                btn.configure(state="normal")
        elif etype == "lapor_pajak" and can_fill:
            penyedia = str(item.get("nama_toko") or item.get("nama_penerima_pembayaran") or "-").strip() or "-"
            ntpn_entries = list(item.get("ntpn_entries") or [])
            if len(ntpn_entries) > 1:
                ntpn_summary = f"{len(ntpn_entries)} baris NTPN ({', '.join(str(e.get('ntpn') or '-') for e in ntpn_entries)})"
            else:
                ntpn_summary = str(item.get("ntpn") or "-")
            meta = (
                f"Belanja: {item.get('tanggal_transaksi_label') or '-'}  •  Tgl Lapor: {item.get('tanggal_label') or '-'}\n"
                f"Penyedia: {penyedia}  •  {_fmt_rupiah(item.get('nominal'))}\n"
                f"NTPN: {ntpn_summary}"
            )
            self.detail_meta_lbl.configure(text=meta)
            self.quick_copy_bar.grid(row=2, column=0, sticky="ew", padx=8, pady=(0, 3))
            self.copy_ntpn_btn.configure(state="normal" if item.get("ntpn") else "disabled")
            if not preserve_banner:
                self._set_action_banner(
                    "info",
                    "Buka form Lapor Pajak transaksi ini di ARKAS 4 (pada BKU yang sudah ditutup), lalu klik 'Isi Lapor Pajak'.",
                )
            self.fill_btn.configure(state="normal", text="Isi Lapor Pajak")
            for btn in self.step_btns:
                btn.configure(state="disabled")
        else:
            extra = ""
            if etype == "lapor_pajak":
                extra = f"\nNTPN: {item.get('ntpn') or '-'}  •  Masa: {item.get('kode_masa_pajak') or '-'}"
            elif etype == "bunga":
                extra = f"\nBunga: {_fmt_rupiah(item.get('bunga_bank'))}  •  Pajak Bunga: {_fmt_rupiah(item.get('pajak_bunga_bank'))}"
            self.detail_meta_lbl.configure(
                text=f"{item.get('tanggal_label')}  •  {_fmt_rupiah(item.get('nominal'))}{extra}"
            )
            self.quick_copy_bar.grid(row=2, column=0, sticky="ew", padx=8, pady=(0, 3))
            self.copy_ntpn_btn.configure(state="normal" if item.get("ntpn") else "disabled")
            self._set_action_banner(
                "info",
                "Transaksi kas/pajak non-belanja — gunakan tombol Salin di atas, catat di ARKAS 4, lalu klik ✓ Selesai.",
            )
            self.fill_btn.configure(state="disabled", text="Checklist Manual")
            for btn in self.step_btns:
                btn.configure(state="disabled")

        self.done_btn.configure(state="normal")
        self.skip_btn.configure(state="normal")
        self.reset_btn.configure(state="normal")
        if rerender:
            self._render_queue_cards()
        else:
            self.queue_table.select_key(item.get("item_key"))

    def _toggle_per_step_bar(self) -> None:
        self.show_per_step = not self.show_per_step
        if self.show_per_step:
            self.step_bar.grid(row=5, column=0, sticky="ew", padx=8, pady=(0, 3))
            self.per_step_btn.configure(text="Per Bagian ▴")
        else:
            self.step_bar.grid_forget()
            self.per_step_btn.configure(text="Per Bagian ▾")

    def _clear_action_banner(self) -> None:
        self._failed_progress_status = None
        self.action_retry_btn.grid_forget()
        self.action_banner.grid_forget()

    def _set_action_banner(self, level: str | None, message: str = "", show_retry: bool = False) -> None:
        if not level or not message:
            self._clear_action_banner()
            return
        apply_action_banner(
            self.action_banner,
            self.action_status_lbl,
            self.action_retry_btn,
            level,
            message,
            show_retry=show_retry,
            grid_row=3,
        )

    def _copy_field(self, field_key: str) -> None:
        if not self.selected_item:
            return
        payload = build_bku_copy_payload(self.selected_item)
        val = payload.get(field_key, "")
        if not val:
            self.on_log("warning", f"Nilai '{field_key}' kosong pada transaksi ini.")
            return
        try:
            import pyperclip

            pyperclip.copy(val)
            self.on_log("info", f"Disalin ke clipboard ({field_key}): {val}")
        except Exception as exc:
            self.on_log("error", f"Gagal menyalin: {exc}")

    def _set_filling(self, filling: bool) -> None:
        self.is_filling = filling
        self.on_fill_state_change(filling)
        if filling:
            self.fill_btn.configure(state="normal", text="Batalkan (ESC)", fg_color="#dc2626", hover_color="#b91c1c")
            for btn in self.step_btns:
                btn.configure(state="disabled")
        else:
            self.fill_btn.configure(fg_color=("#3B8ED0", "#1F6AA5"), hover_color=("#36719F", "#144870"))
            self._select_item(self.selected_item, preserve_banner=True)

    def _on_fill_click(self) -> None:
        if self.is_filling:
            self.stop_event.set()
            return
        if not self.selected_item:
            return
        tx = self.selected_item
        speed = self.speed_var.get()
        self.stop_event.clear()
        self._set_filling(True)
        if str(tx.get("entry_type") or "") == "lapor_pajak":
            self._set_action_banner("info", "Mengisi form Lapor Pajak (Tanggal Lapor & NTPN)... Tekan ESC untuk membatalkan.")
            self.on_log("info", "Mengisi form Lapor Pajak ARKAS 4...")
        else:
            self._set_action_banner("info", "Mengisi form Tambah Pembelanjaan BKU... Tekan ESC untuk membatalkan.")
            self.on_log("info", "Mengisi form BKU ARKAS 4...")

        def worker() -> None:
            engine = ArkasBkuUiaEngine(
                profile=self.profile,
                speed=speed,
                on_log=lambda lvl, msg: self.after(0, lambda l=lvl, m=msg: self.on_log(l, m)),
                stop_event=self.stop_event,
            )
            report = engine.fill_transaction(tx)
            self.after(0, lambda: self._on_fill_done(report))

        threading.Thread(target=worker, daemon=True).start()

    def _on_fill_step(self, step_key: str) -> None:
        if self.is_filling or not self.selected_item:
            return
        tx = self.selected_item
        speed = self.speed_var.get()
        self.stop_event.clear()
        self._set_filling(True)
        self._set_action_banner("info", f"Mengisi bagian '{step_key}' form BKU...")
        self.on_log("info", f"Mengisi bagian '{step_key}' form BKU...")

        def worker() -> None:
            engine = ArkasBkuUiaEngine(
                profile=self.profile,
                speed=speed,
                on_log=lambda lvl, msg: self.after(0, lambda l=lvl, m=msg: self.on_log(l, m)),
                stop_event=self.stop_event,
            )
            report = engine.fill_step(step_key, tx)
            self.after(0, lambda: self._on_fill_done(report))

        threading.Thread(target=worker, daemon=True).start()

    def _on_fill_done(self, report: FillReport) -> None:
        self._set_filling(False)
        if report.status == "filled":
            level = "warning" if "perlu cek manual" in report.message.lower() else "success"
        elif report.status in ("manual_required", "aborted", "blocked"):
            level = "warning"
        else:
            level = "error"
        self._set_action_banner(level, report.message)
        self.on_log(level, report.message)

    def _cancel_countdown(self) -> None:
        if self._countdown_id is not None:
            try:
                self.after_cancel(self._countdown_id)
            except Exception:
                pass
            self._countdown_id = None

    def _start_countdown(self, seconds: int) -> None:
        self._cancel_countdown()

        def tick(rem: int) -> None:
            if rem <= 0:
                self._countdown_id = None
                self.on_log("info", "Masa tunggu selesai — silakan coba lagi.")
                return
            msg = f"Terlalu banyak permintaan. Coba lagi dalam {rem} detik..."
            self.on_log("warning", msg)
            if self.action_banner.winfo_manager():
                self.action_status_lbl.configure(text=msg)
            self._countdown_id = self.after(1000, lambda: tick(rem - 1))

        tick(max(1, int(seconds)))

    def _handle_api_error(self, exc: ApiError) -> None:
        if exc.status_code == 401:
            self._cancel_countdown()
            self.on_auth_expired(exc.message)
            return
        self.is_loading = False
        self.queue_error = exc.message
        self.queue_items = []
        self.summary_lbl.configure(text="Gagal memuat antrean BKU")
        self._render_queue_cards()
        self._select_item(None)
        self.on_log("error", exc.message)
        if exc.status_code == 429 and (exc.retry_after or 0) > 0:
            self._start_countdown(int(exc.retry_after or 0))

    def _handle_progress_error(self, exc: ApiError, failed_status: str) -> None:
        if exc.status_code == 401:
            self._cancel_countdown()
            self.on_auth_expired(exc.message)
            return
        self._failed_progress_status = failed_status
        self._set_action_banner("error", f"Gagal menyimpan status BKU: {exc.message}", show_retry=True)
        self.on_log("error", f"Gagal menyimpan status BKU: {exc.message}")
        if exc.status_code == 429 and (exc.retry_after or 0) > 0:
            self._start_countdown(int(exc.retry_after or 0))

    def _on_retry_progress(self) -> None:
        if self._failed_progress_status:
            self._mark_progress(self._failed_progress_status)

    def _mark_progress(self, status: str) -> None:
        if not self.api_client or not self.selected_item:
            return
        sel = self._current_selection()
        if sel is None:
            return
        variant, penganggaran_id, bulan = sel
        client = self.api_client
        item_key = str(self.selected_item.get("item_key"))
        item_fingerprint = str(self.selected_item.get("item_fingerprint"))

        def worker() -> None:
            try:
                client.save_bku_progress(variant, penganggaran_id, bulan, item_key, item_fingerprint, status)
            except ApiError as exc:
                self.after(0, lambda e=exc, s=status: self._handle_progress_error(e, s))
                return
            self.after(0, lambda: self._on_progress_saved(status))

        threading.Thread(target=worker, daemon=True).start()

    def _on_progress_saved(self, status: str) -> None:
        self._cancel_countdown()
        self._clear_action_banner()
        if status in ("done", "skipped") and bool(self.auto_advance_var.get()):
            self._pending_auto_advance = True
        label = {"done": "Selesai", "skipped": "Dilewati", "pending": "Belum"}.get(status, status)
        self.on_log("success", f"Status transaksi BKU disimpan: {label}.")
        self._load_queue()
