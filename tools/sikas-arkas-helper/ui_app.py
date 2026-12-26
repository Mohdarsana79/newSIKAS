"""Antarmuka Floating Side-Panel (CustomTkinter) untuk SIKAS -> ARKAS 4 Auto-Fill Helper."""

from __future__ import annotations

import logging
import re
import threading
import time
from typing import Any

import customtkinter as ctk

from api_client import ApiError, SikasApiClient, exchange_pairing_code
from arkas_uia import ArkasUiaEngine, FillReport
from uia_base import _is_escape_pressed
from bku_panel import BkuPanel
from config_loader import (
    APP_VERSION,
    clear_dpapi_token,
    get_asset_path,
    load_dpapi_token,
    load_helper_config,
    load_settings,
    save_dpapi_token,
    save_settings,
)
from matcher import extract_ptk_name_and_id
from panel_shared import (
    STATUS_BADGE,
    STATUS_FILTERS,
    apply_action_banner,
    format_rupiah,
    pick_next_auto_advance_item,
    truncate_text as _truncate,
)
from selector_profile import load_effective_profile
from table_widget import ColumnSpec, QueueTableWidget
from uia_inspector import save_snapshot_to_file

RKAS_TABLE_COLUMNS: list[ColumnSpec] = [
    ("no", "No", 42, "center", False),
    ("aksi", "Aksi", 68, "center", False),
    ("kegiatan", "Kegiatan", 200, "w", True),
    ("rekening", "Rekening", 136, "w", False),
    ("uraian", "Uraian", 280, "w", True),
    ("bulan", "Bulan", 112, "w", False),
    ("total", "Total", 114, "e", False),
    ("status", "Status", 78, "center", False),
]

RKAS_COMPACT_COLUMNS = ["no", "uraian", "total", "status"]
RKAS_WIDE_COLUMNS = ["no", "uraian", "kegiatan", "rekening", "bulan", "total", "aksi", "status"]
RKAS_COMPACT_WIDTHS = {"no": 34, "total": 96, "status": 64}

logger = logging.getLogger("sikas_arkas_helper")

MODE_LABELS = {
    "awal": "RKAS Awal",
    "perubahan": "RKAS Perubahan",
    "pergeseran": "RKAS Pergeseran",
}
LABEL_TO_MODE = {v: k for k, v in MODE_LABELS.items()}

ACTION_BADGE = {
    "add": ("TAMBAH", "#2563eb"),
    "update": ("UBAH", "#7c3aed"),
    "delete": ("HAPUS", "#dc2626"),
}

ALL_KEGIATAN_LABEL = "Semua Kegiatan"
ALL_BULAN_LABEL = "Semua Bulan"
BULAN_OPTIONS = [
    ALL_BULAN_LABEL,
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
]


def _format_rkas_tooltip(item: dict[str, Any]) -> str:
    uraian = str(item.get("uraian_arkas") or item.get("uraian") or "-")
    keg_kode = str(item.get("kode_kegiatan") or "-")
    keg_nama = str(item.get("nama_kegiatan") or "").strip()
    keg_text = f"{keg_kode} {keg_nama}".strip() if keg_nama else keg_kode
    rek_kode = str(item.get("kode_rekening") or "-")

    alokasi = item.get("alokasi_bulanan") or []
    bulan_parts = []
    for entry in alokasi:
        b_name = str(entry.get("bulan") or "").strip()
        if not b_name:
            continue
        jumlah = entry.get("jumlah")
        if jumlah not in (None, ""):
            bulan_parts.append(f"{b_name} ({jumlah})")
        else:
            bulan_parts.append(b_name)
    bulan_text = ", ".join(bulan_parts) if bulan_parts else "-"

    a_label, _a_color = ACTION_BADGE.get(str(item.get("action_type") or "add"), ("TAMBAH", "#2563eb"))
    p_label, _p_color = STATUS_BADGE.get(str(item.get("progress_status") or "pending"), ("BELUM", "#64748b"))
    total_text = format_rupiah(item.get("total_anggaran"))

    return (
        f"Uraian: {uraian}\n"
        f"Kegiatan: {keg_text}\n"
        f"Rekening: {rek_kode}\n"
        f"Bulan: {bulan_text}\n"
        f"Total: {total_text}  |  {a_label}  |  {p_label}"
    )


def _format_months_badge(alokasi: list[dict[str, Any]]) -> str:
    if not alokasi:
        return "-"
    labels = [str(m.get("bulan") or "")[:3] for m in alokasi if str(m.get("bulan") or "").strip()]
    count = len(labels)
    if count >= 12:
        return "12 bln (Jan–Des)"
    if count > 3:
        return f"{count} bln ({', '.join(labels[:3])}, ...)"
    return ", ".join(labels)


class HelperApp(ctk.CTk):
    """Floating side-panel split vertikal proporsional always-on-top untuk ARKAS 4.3.3."""

    def __init__(self) -> None:
        super().__init__()

        ctk.set_appearance_mode("System")
        ctk.set_default_color_theme("blue")

        self.settings = load_settings()
        self.helper_cfg = load_helper_config()
        self._dpapi_token = load_dpapi_token()
        self._auth_mode: str = "saved" if (self.helper_cfg.get("sync_token") or self._dpapi_token) else "pairing"
        self._last_detail_width = 0

        self.title(f"SIKAS → ARKAS 4 Helper v{APP_VERSION}")
        ico_path = get_asset_path("sikas.ico")
        if ico_path.is_file():
            try:
                self.iconbitmap(str(ico_path))
            except Exception:
                pass
        self.geometry(self._initial_geometry())
        self.minsize(400, 580)
        self.attributes("-topmost", bool(self.settings.get("always_on_top", True)))

        # State aplikasi
        self.api_client: SikasApiClient | None = None
        self.profile: dict[str, Any] = {}
        self.profile_source: str = "bundled"
        self.options_data: dict[str, Any] = {"years": [], "penganggarans": []}
        self.queue_items: list[dict[str, Any]] = []
        self.filtered_items: list[dict[str, Any]] = []
        self.queue_summary: dict[str, int] = {"total": 0, "pending": 0, "done": 0, "skipped": 0, "stale": 0}
        self.queue_error: str | None = None
        self.is_loading_queue = False
        self.selected_item: dict[str, Any] | None = None
        self.month_vars: list[tuple[dict[str, Any], ctk.BooleanVar]] = []
        self.show_per_field = False

        self.stop_event = threading.Event()
        self.is_filling = False
        self.is_batch_running = False
        self._stop_overlay: ctk.CTkToplevel | None = None
        self._stop_overlay_lbl: ctk.CTkLabel | None = None
        self._stop_overlay_btn: ctk.CTkButton | None = None
        self._connect_countdown_id: str | None = None
        self._main_countdown_id: str | None = None
        self._failed_progress_status: str | None = None
        self.auto_advance_var = ctk.BooleanVar(value=bool(self.settings.get("auto_advance_next", True)))
        self._pending_auto_advance = False
        self._preserve_banner_on_next_load = False
        self.active_tab = "RKAS"
        self._bku_loaded = False

        # Mapping dropdown filter aktif
        self._year_map: dict[str, int] = {}
        self._variant_map: dict[str, dict[str, Any]] = {}
        self._pergeseran_map: dict[str, dict[str, Any]] = {}
        self._kegiatan_map: dict[str, str] = {}

        # Container layar utama
        self.grid_rowconfigure(0, weight=1)
        self.grid_columnconfigure(0, weight=1)

        self.connect_frame = ctk.CTkFrame(self, fg_color="transparent")
        self.main_frame = ctk.CTkFrame(self, fg_color="transparent")

        self._build_connect_screen()
        self._build_main_screen()
        self._show_connect_screen()

        self.protocol("WM_DELETE_WINDOW", self._on_close)

    def _initial_geometry(self) -> str:
        try:
            screen_w = int(self.winfo_screenwidth())
            screen_h = int(self.winfo_screenheight())
        except Exception:
            screen_w, screen_h = 1366, 768

        default_w = 440
        default_h = min(820, max(640, screen_h - 80))
        default_x = max(0, screen_w - default_w - 15)
        default_y = 24

        raw = str(self.settings.get("window_geometry") or "").strip()
        match = re.match(r"^(\d+)x(\d+)(?:([+-]\d+)([+-]\d+))?$", raw)
        if match:
            w = max(420, int(match.group(1)))
            h = min(max(640, int(match.group(2))), max(640, screen_h - 60))
            if match.group(3) is not None and match.group(4) is not None:
                return f"{w}x{h}{match.group(3)}{match.group(4)}"
            return f"{w}x{h}+{max(0, screen_w - w - 15)}+{default_y}"

        return f"{default_w}x{default_h}+{default_x}+{default_y}"

    def _on_close(self) -> None:
        self.stop_event.set()
        self._hide_stop_overlay()
        save_settings(
            {
                "always_on_top": bool(self.topmost_var.get()),
                "typing_speed": self.speed_var.get(),
                "window_geometry": self.geometry(),
                "last_server_url": self.url_entry.get().strip().rstrip("/"),
                "auto_advance_next": bool(self.auto_advance_var.get()),
            }
        )
        self.destroy()

    def _show_connect_screen(self) -> None:
        self.main_frame.grid_forget()
        self.connect_frame.grid(row=0, column=0, sticky="nsew", padx=14, pady=14)

    def _show_main_screen(self) -> None:
        self.connect_frame.grid_forget()
        self.main_frame.grid(row=0, column=0, sticky="nsew", padx=8, pady=6)

    # ─────────────────────────── LAYAR KONEKSI ───────────────────────────

    def _build_connect_screen(self) -> None:
        frame = self.connect_frame
        frame.grid_columnconfigure(0, weight=1)

        ctk.CTkLabel(
            frame,
            text=f"SIKAS → ARKAS 4 Helper v{APP_VERSION}",
            font=ctk.CTkFont(size=18, weight="bold"),
        ).grid(row=0, column=0, pady=(12, 2), sticky="w")

        ctk.CTkLabel(
            frame,
            text="Auto-Fill RKAS & BKU via Frontend UI Automation\n(Tidak menyentuh arkas.db • RKAS Auto-Simpan & Input Sekaligus)",
            justify="left",
            text_color="#64748b",
            font=ctk.CTkFont(size=11),
        ).grid(row=1, column=0, pady=(0, 12), sticky="w")

        self.saved_badge_lbl = ctk.CTkLabel(
            frame,
            text="",
            justify="left",
            fg_color=("#dcfce7", "#064e3b"),
            text_color=("#166534", "#a7f3d0"),
            corner_radius=8,
            padx=10,
            pady=8,
            font=ctk.CTkFont(size=11),
        )

        ctk.CTkLabel(frame, text="URL Server SIKAS", font=ctk.CTkFont(size=12, weight="bold")).grid(
            row=3, column=0, sticky="w"
        )
        self.url_entry = ctk.CTkEntry(frame, placeholder_text="http://localhost atau https://sikas.sekolah.id")
        self.url_entry.grid(row=4, column=0, sticky="ew", pady=(4, 10))
        default_url = self.helper_cfg.get("server_url") or self.settings.get("last_server_url") or ""
        if default_url:
            self.url_entry.insert(0, default_url)

        # Panel dinamis auth mode: "saved" | "pairing" | "manual"
        self.auth_section = ctk.CTkFrame(frame, fg_color="transparent")
        self.auth_section.grid(row=5, column=0, sticky="ew")
        self.auth_section.grid_columnconfigure(0, weight=1)

        self.pairing_lbl = ctk.CTkLabel(
            self.auth_section,
            text="Kode Pairing 6 Digit (dari Pengaturan SIKAS • 1× pakai)",
            font=ctk.CTkFont(size=12, weight="bold"),
        )
        self.pairing_entry = ctk.CTkEntry(
            self.auth_section,
            placeholder_text="Contoh: 482-915",
            font=ctk.CTkFont(size=14, weight="bold"),
        )
        self.pairing_entry.bind("<Return>", lambda _e: self._on_connect_click())

        self.token_lbl = ctk.CTkLabel(
            self.auth_section,
            text="Sync Token (manual)",
            font=ctk.CTkFont(size=12, weight="bold"),
        )
        self.token_entry = ctk.CTkEntry(self.auth_section, placeholder_text="Token 64 karakter", show="•")
        if self.helper_cfg.get("sync_token"):
            self.token_entry.insert(0, str(self.helper_cfg["sync_token"]))

        self.auth_switch_btn = ctk.CTkButton(
            self.auth_section,
            text="",
            height=24,
            fg_color="transparent",
            hover_color=("#e2e8f0", "#1e293b"),
            text_color=("#2563eb", "#60a5fa"),
            font=ctk.CTkFont(size=10, weight="bold"),
            command=self._on_toggle_auth_mode,
        )

        ctk.CTkLabel(
            frame,
            text="PIN Sinkronisasi (4–6 Digit — tidak disimpan ke disk)",
            font=ctk.CTkFont(size=12, weight="bold"),
        ).grid(row=6, column=0, sticky="w")
        self.pin_entry = ctk.CTkEntry(frame, placeholder_text="Masukkan PIN", show="•")
        self.pin_entry.grid(row=7, column=0, sticky="ew", pady=(4, 14))
        self.pin_entry.bind("<Return>", lambda _e: self._on_connect_click())

        self.connect_btn = ctk.CTkButton(
            frame,
            text="Hubungkan & Verifikasi",
            height=38,
            command=self._on_connect_click,
        )
        self.connect_btn.grid(row=8, column=0, sticky="ew", pady=(0, 10))

        self.connect_status_lbl = ctk.CTkLabel(
            frame,
            text="",
            wraplength=390,
            justify="left",
            font=ctk.CTkFont(size=11),
        )
        self.connect_status_lbl.grid(row=9, column=0, sticky="ew")

        self.topmost_var = ctk.BooleanVar(value=bool(self.settings.get("always_on_top", True)))
        ctk.CTkCheckBox(
            frame,
            text="Always-on-Top (tetap di atas ARKAS)",
            variable=self.topmost_var,
            command=self._toggle_topmost,
            font=ctk.CTkFont(size=11),
        ).grid(row=10, column=0, sticky="w", pady=(18, 0))

        self._apply_auth_mode_ui()

    def _apply_auth_mode_ui(self) -> None:
        self.saved_badge_lbl.grid_forget()
        self.pairing_lbl.grid_forget()
        self.pairing_entry.grid_forget()
        self.token_lbl.grid_forget()
        self.token_entry.grid_forget()
        self.auth_switch_btn.grid_forget()

        if self._auth_mode == "saved":
            src = "sikas-helper.json" if self.helper_cfg.get("sync_token") else "Windows DPAPI (terenkripsi)"
            self.saved_badge_lbl.configure(
                text=f"✓ Token tersimpan ({src}) siap digunakan.\nSilakan masukkan PIN Sinkronisasi untuk memulai sesi."
            )
            self.saved_badge_lbl.grid(row=2, column=0, sticky="ew", pady=(0, 10))
            self.auth_switch_btn.configure(text="Pairing Ulang / Ganti Token")
            self.auth_switch_btn.grid(row=0, column=0, sticky="e", pady=(0, 6))
        elif self._auth_mode == "pairing":
            self.pairing_lbl.grid(row=0, column=0, sticky="w")
            self.pairing_entry.grid(row=1, column=0, sticky="ew", pady=(4, 2))
            self.auth_switch_btn.configure(text="Pakai Token Manual")
            self.auth_switch_btn.grid(row=2, column=0, sticky="e", pady=(0, 8))
        else:
            self.token_lbl.grid(row=0, column=0, sticky="w")
            self.token_entry.grid(row=1, column=0, sticky="ew", pady=(4, 2))
            self.auth_switch_btn.configure(text="Pakai Kode Pairing 6 Digit")
            self.auth_switch_btn.grid(row=2, column=0, sticky="e", pady=(0, 8))

    def _on_toggle_auth_mode(self) -> None:
        if self._auth_mode == "saved":
            self._auth_mode = "pairing"
        elif self._auth_mode == "pairing":
            self._auth_mode = "manual"
        else:
            self._auth_mode = "pairing"
        self._apply_auth_mode_ui()

    def _toggle_topmost(self) -> None:
        self.attributes("-topmost", bool(self.topmost_var.get()))

    def _on_connect_click(self) -> None:
        url = self.url_entry.get().strip().rstrip("/")
        pin = self.pin_entry.get().strip()
        mode = self._auth_mode

        if not url or not pin:
            self.connect_status_lbl.configure(
                text="URL Server dan PIN Sinkronisasi wajib diisi.",
                text_color="#dc2626",
            )
            return

        pairing_code = ""
        token = ""
        used_dpapi_saved = False
        if mode == "pairing":
            pairing_code = re.sub(r"\D+", "", self.pairing_entry.get())
            if len(pairing_code) != 6:
                self.connect_status_lbl.configure(
                    text="Kode Pairing harus terdiri dari 6 digit angka.",
                    text_color="#dc2626",
                )
                return
        elif mode == "saved":
            if self.helper_cfg.get("sync_token"):
                token = str(self.helper_cfg["sync_token"]).strip()
            else:
                token = self._dpapi_token
                used_dpapi_saved = True
            if not token:
                self._auth_mode = "pairing"
                self._apply_auth_mode_ui()
                self.connect_status_lbl.configure(
                    text="Token tersimpan tidak tersedia — silakan masukkan Kode Pairing 6 Digit.",
                    text_color="#dc2626",
                )
                return
        else:
            token = self.token_entry.get().strip()
            if not token:
                self.connect_status_lbl.configure(
                    text="Sync Token wajib diisi pada mode manual.",
                    text_color="#dc2626",
                )
                return

        self.connect_btn.configure(state="disabled", text="Menghubungkan...")
        self.connect_status_lbl.configure(
            text="Menukar Kode Pairing 6 Digit..." if mode == "pairing" else "Memverifikasi koneksi ke server SIKAS...",
            text_color="#64748b",
        )

        def worker() -> None:
            try:
                resolved_token = token
                if mode == "pairing":
                    resolved_token = exchange_pairing_code(url, pairing_code, pin)
                client = SikasApiClient(base_url=url, sync_token=resolved_token, pin=pin)
                client.ping()
                if mode in ("pairing", "manual") or (mode == "saved" and not used_dpapi_saved):
                    save_dpapi_token(resolved_token)
                profile, source = load_effective_profile(api_client=client, arkas_version="4.3.3")
                options = client.get_options()
            except ApiError as exc:
                self.after(
                    0,
                    lambda e=exc, stale_dpapi=used_dpapi_saved: self._handle_connect_error(
                        e, stale_dpapi_token=stale_dpapi
                    ),
                )
                return
            except Exception as exc:
                self.after(0, lambda e=str(exc): self._handle_connect_error(f"Gagal terhubung: {e}"))
                return

            self.after(
                0,
                lambda tok=resolved_token: self._handle_connect_success(
                    client, profile, source, options, url, saved_token=tok
                ),
            )

        threading.Thread(target=worker, daemon=True).start()

    def _cancel_countdown(self, attr_name: str) -> None:
        timer_id = getattr(self, attr_name, None)
        if timer_id is not None:
            try:
                self.after_cancel(timer_id)
            except Exception:
                pass
            setattr(self, attr_name, None)

    def _start_connect_countdown(self, seconds: int) -> None:
        self._cancel_countdown("_connect_countdown_id")
        remaining = max(1, int(seconds))

        def tick(rem: int) -> None:
            if rem <= 0:
                self._connect_countdown_id = None
                self.connect_btn.configure(state="normal", text="Hubungkan & Verifikasi")
                self.connect_status_lbl.configure(
                    text="Silakan coba hubungkan kembali.",
                    text_color="#64748b",
                )
                return
            self.connect_btn.configure(state="disabled", text=f"Tunggu ({rem} dtk)")
            self.connect_status_lbl.configure(
                text=f"Terlalu banyak percobaan. Coba lagi dalam {rem} detik...",
                text_color="#b45309",
            )
            self._connect_countdown_id = self.after(1000, lambda: tick(rem - 1))

        tick(remaining)

    def _start_main_countdown(self, seconds: int, prefix_msg: str) -> None:
        self._cancel_countdown("_main_countdown_id")
        remaining = max(1, int(seconds))

        def tick(rem: int) -> None:
            if rem <= 0:
                self._main_countdown_id = None
                self._set_footer_log("info", "Masa tunggu selesai — silakan coba lagi.")
                return
            msg = f"{prefix_msg} Coba lagi dalam {rem} detik..."
            self._set_footer_log("warning", msg)
            if self.action_banner.winfo_manager():
                self.action_status_lbl.configure(text=msg)
            self._main_countdown_id = self.after(1000, lambda: tick(rem - 1))

        tick(remaining)

    def _handle_connect_error(self, error: ApiError | str, *, stale_dpapi_token: bool = False) -> None:
        if isinstance(error, ApiError) and error.status_code == 429 and (error.retry_after or 0) > 0:
            self._start_connect_countdown(int(error.retry_after or 0))
            return
        self._cancel_countdown("_connect_countdown_id")
        msg = error.message if isinstance(error, ApiError) else str(error)
        if stale_dpapi_token and isinstance(error, ApiError) and error.status_code == 401:
            clear_dpapi_token()
            self._dpapi_token = ""
            self._auth_mode = "pairing"
            self._apply_auth_mode_ui()
            msg = f"{msg} Token tersimpan di Windows DPAPI telah dibersihkan — silakan buat Kode Pairing baru."
        self.connect_btn.configure(state="normal", text="Hubungkan & Verifikasi")
        self.connect_status_lbl.configure(text=msg, text_color="#dc2626")

    def _handle_connect_success(
        self,
        client: SikasApiClient,
        profile: dict[str, Any],
        source: str,
        options: dict[str, Any],
        url: str,
        *,
        saved_token: str = "",
    ) -> None:
        self.api_client = client
        self.profile = profile
        self.profile_source = source
        self.options_data = options
        if saved_token:
            self._dpapi_token = saved_token
            self._auth_mode = "saved"
            self._apply_auth_mode_ui()

        save_settings(
            {
                "always_on_top": bool(self.topmost_var.get()),
                "typing_speed": self.speed_var.get(),
                "window_geometry": self.geometry(),
                "last_server_url": url,
                "auto_advance_next": bool(self.auto_advance_var.get()),
            }
        )

        self.connect_btn.configure(state="normal", text="Hubungkan & Verifikasi")
        self.pin_entry.delete(0, "end")
        self.pairing_entry.delete(0, "end")

        prof_ver = profile.get("profile_version", "?")
        self.conn_info_lbl.configure(text=f"Terhubung • Profil v{prof_ver} ({source})")
        self._show_main_screen()
        self._populate_year_options()

    # ─────────────────────────── LAYAR ANTREAN ───────────────────────────

    def _build_main_screen(self) -> None:
        root = self.main_frame
        root.grid_columnconfigure(0, weight=1)
        # Row 2 memuat panel aktif (RKAS atau BKU) dan menyerap seluruh sisa tinggi layar
        root.grid_rowconfigure(2, weight=1, minsize=340)

        # Row 0: Bar atas
        topbar = ctk.CTkFrame(root, corner_radius=8)
        topbar.grid(row=0, column=0, sticky="ew", pady=(0, 4))
        topbar.grid_columnconfigure(0, weight=1)

        self.conn_info_lbl = ctk.CTkLabel(
            topbar,
            text="Terhubung",
            font=ctk.CTkFont(size=11, weight="bold"),
            anchor="w",
        )
        self.conn_info_lbl.grid(row=0, column=0, padx=8, pady=4, sticky="w")

        ctk.CTkCheckBox(
            topbar,
            text="Pin",
            variable=self.topmost_var,
            command=self._toggle_topmost,
            width=44,
            checkbox_width=15,
            checkbox_height=15,
            font=ctk.CTkFont(size=10),
        ).grid(row=0, column=1, padx=3)

        ctk.CTkButton(topbar, text="↻", width=28, height=24, command=self._refresh_all).grid(row=0, column=2, padx=2)
        ctk.CTkButton(
            topbar,
            text="Putus",
            width=44,
            height=24,
            fg_color="#64748b",
            hover_color="#475569",
            font=ctk.CTkFont(size=10),
            command=self._disconnect,
        ).grid(row=0, column=3, padx=(2, 6), pady=4)

        # Row 1: Tab switcher [ RKAS | BKU ]
        self.tab_switcher = ctk.CTkSegmentedButton(
            root,
            values=["RKAS", "BKU"],
            height=28,
            font=ctk.CTkFont(size=11, weight="bold"),
            command=self._on_tab_change,
        )
        self.tab_switcher.grid(row=1, column=0, sticky="ew", pady=(0, 4))
        self.tab_switcher.set("RKAS")

        # Row 2: Container RKAS (dipakai default saat tab == 'RKAS')
        self.rkas_container = ctk.CTkFrame(root, fg_color="transparent")
        self.rkas_container.grid(row=2, column=0, sticky="nsew")
        self.rkas_container.grid_columnconfigure(0, weight=1)
        self.rkas_container.grid_rowconfigure(2, weight=1, minsize=200)

        # Panel filter RKAS
        filters = ctk.CTkFrame(self.rkas_container, corner_radius=8)
        filters.grid(row=0, column=0, sticky="ew", pady=(0, 4))
        filters.grid_columnconfigure(0, weight=0)
        filters.grid_columnconfigure(1, weight=1)
        filters.grid_columnconfigure(2, weight=1)

        self.year_var = ctk.StringVar(value="-")
        self.year_menu = ctk.CTkOptionMenu(
            filters,
            variable=self.year_var,
            values=["-"],
            width=76,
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

        self.mode_var = ctk.StringVar(value="RKAS Awal")
        self.mode_menu = ctk.CTkOptionMenu(
            filters,
            variable=self.mode_var,
            values=list(MODE_LABELS.values()),
            height=26,
            font=ctk.CTkFont(size=11),
            command=self._on_mode_change,
        )
        self.mode_menu.grid(row=0, column=2, padx=(2, 6), pady=(6, 3), sticky="ew")

        # Baris 1 (hanya tampil saat mode == pergeseran)
        self.pergeseran_var = ctk.StringVar(value="-")
        self.pergeseran_menu = ctk.CTkOptionMenu(
            filters,
            variable=self.pergeseran_var,
            values=["-"],
            height=26,
            font=ctk.CTkFont(size=11),
            command=lambda _v: self._load_queue(),
        )

        # Baris 2: Filter Kegiatan + Bulan + Status
        keg_row = ctk.CTkFrame(filters, fg_color="transparent")
        keg_row.grid(row=2, column=0, columnspan=3, sticky="ew", padx=6, pady=2)
        keg_row.grid_columnconfigure(0, weight=1)
        keg_row.grid_columnconfigure(1, weight=0)
        keg_row.grid_columnconfigure(2, weight=0)

        self.kegiatan_filter_var = ctk.StringVar(value=ALL_KEGIATAN_LABEL)
        self.kegiatan_filter_menu = ctk.CTkOptionMenu(
            keg_row,
            variable=self.kegiatan_filter_var,
            values=[ALL_KEGIATAN_LABEL],
            height=26,
            font=ctk.CTkFont(size=10),
            command=lambda _v: self._apply_local_filter(),
        )
        self.kegiatan_filter_menu.grid(row=0, column=0, padx=(0, 3), sticky="ew")

        self.bulan_filter_var = ctk.StringVar(value=ALL_BULAN_LABEL)
        self.bulan_filter_menu = ctk.CTkOptionMenu(
            keg_row,
            variable=self.bulan_filter_var,
            values=BULAN_OPTIONS,
            width=98,
            height=26,
            font=ctk.CTkFont(size=10),
            command=lambda _v: self._apply_local_filter(),
        )
        self.bulan_filter_menu.grid(row=0, column=1, padx=(0, 3), sticky="ew")

        self.status_filter_var = ctk.StringVar(value="Semua")
        self.status_filter_menu = ctk.CTkOptionMenu(
            keg_row,
            variable=self.status_filter_var,
            values=list(STATUS_FILTERS.keys()),
            width=84,
            height=26,
            font=ctk.CTkFont(size=10),
            command=lambda _v: self._apply_local_filter(),
        )
        self.status_filter_menu.grid(row=0, column=2, sticky="ew")

        # Baris 3: Search + Clear
        search_row = ctk.CTkFrame(filters, fg_color="transparent")
        search_row.grid(row=3, column=0, columnspan=3, sticky="ew", padx=6, pady=(2, 6))
        search_row.grid_columnconfigure(0, weight=1)

        self.search_entry = ctk.CTkEntry(
            search_row,
            height=26,
            font=ctk.CTkFont(size=11),
            placeholder_text="Cari uraian / kode / rekening...",
        )
        self.search_entry.grid(row=0, column=0, sticky="ew")
        self.search_entry.bind("<KeyRelease>", lambda _e: self._apply_local_filter())

        ctk.CTkButton(
            search_row,
            text="×",
            width=26,
            height=26,
            fg_color="#64748b",
            hover_color="#475569",
            font=ctk.CTkFont(size=12, weight="bold"),
            command=self._clear_search,
        ).grid(row=0, column=1, padx=(3, 0))

        # Row 1: Ringkasan progres RKAS
        self.summary_lbl = ctk.CTkLabel(
            self.rkas_container,
            text="0 / 0 Selesai",
            font=ctk.CTkFont(size=11, weight="bold"),
            anchor="w",
        )
        self.summary_lbl.grid(row=1, column=0, sticky="ew", padx=4, pady=(0, 2))

        # Row 2: Tabel antrean SIKAS (DOMINAN & SCROLLABLE)
        self.queue_table = QueueTableWidget(
            self.rkas_container,
            columns=RKAS_TABLE_COLUMNS,
            on_select=self._on_table_select,
            style_prefix="Rkas",
            compact_columns=RKAS_COMPACT_COLUMNS,
            wide_columns=RKAS_WIDE_COLUMNS,
            compact_widths=RKAS_COMPACT_WIDTHS,
            tooltip_formatter=_format_rkas_tooltip,
        )
        self.queue_table.grid(row=2, column=0, sticky="nsew", pady=(0, 4))
        self.list_frame = self.queue_table

        # Row 3: Panel detail item terpilih (RINGKAS & ANTI-TERPOTONG)
        self.detail_frame = ctk.CTkFrame(self.rkas_container, corner_radius=8)
        self.detail_frame.grid(row=3, column=0, sticky="ew", pady=(0, 4))
        self.detail_frame.grid_columnconfigure(0, weight=1)
        self.detail_frame.bind("<Configure>", self._on_detail_resize)

        detail_header = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        detail_header.grid(row=0, column=0, sticky="ew", padx=8, pady=(6, 1))
        detail_header.grid_columnconfigure(0, weight=1)

        self.detail_title_lbl = ctk.CTkLabel(
            detail_header,
            text="Pilih 1 item dari daftar kegiatan di atas.",
            font=ctk.CTkFont(size=12, weight="bold"),
            justify="left",
            wraplength=335,
            anchor="w",
        )
        self.detail_title_lbl.grid(row=0, column=0, sticky="ew")

        self.copy_uraian_btn = ctk.CTkButton(
            detail_header,
            text="Salin",
            width=52,
            height=22,
            font=ctk.CTkFont(size=10),
            fg_color="#475569",
            hover_color="#334155",
            state="disabled",
            command=self._on_copy_uraian_click,
        )
        self.copy_uraian_btn.grid(row=0, column=1, padx=(6, 0), sticky="ne")

        self.detail_meta_lbl = ctk.CTkLabel(
            self.detail_frame,
            text="",
            font=ctk.CTkFont(size=10),
            text_color="#64748b",
            justify="left",
            wraplength=400,
            anchor="w",
        )
        self.detail_meta_lbl.grid(row=1, column=0, sticky="ew", padx=8, pady=(0, 3))

        self.diff_lbl = ctk.CTkLabel(
            self.detail_frame,
            text="",
            font=ctk.CTkFont(size=10),
            justify="left",
            wraplength=400,
            anchor="w",
            fg_color=("#ede9fe", "#2e1065"),
            corner_radius=6,
            padx=6,
            pady=3,
        )

        # Area checkbox bulan RINGKAS (CTkFrame biasa 4 kolom agar tidak memakan tinggi layar)
        self.months_frame = ctk.CTkFrame(self.detail_frame, fg_color=("gray94", "gray17"), corner_radius=6)
        self.months_frame.grid(row=3, column=0, sticky="ew", padx=8, pady=(0, 4))
        self.months_frame.grid_columnconfigure((0, 1, 2, 3), weight=1)

        # Banner status / error langsung di atas tombol Isi Form agar selalu terbaca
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
            command=self._on_retry_progress_click,
        )

        # Bar aksi 1: Isi & Simpan + Input Sekaligus + kecepatan + toggle Per Field
        action_top = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        action_top.grid(row=5, column=0, sticky="ew", padx=8, pady=(0, 3))
        action_top.grid_columnconfigure(0, weight=1)
        action_top.grid_columnconfigure(1, weight=1)

        self.fill_btn = ctk.CTkButton(
            action_top,
            text="Isi & Simpan",
            height=30,
            font=ctk.CTkFont(size=11, weight="bold"),
            state="disabled",
            command=self._on_fill_click,
        )
        self.fill_btn.grid(row=0, column=0, padx=(0, 2), sticky="ew")

        self.batch_btn = ctk.CTkButton(
            action_top,
            text="Input Sekaligus",
            height=30,
            font=ctk.CTkFont(size=11, weight="bold"),
            fg_color="#059669",
            hover_color="#047857",
            state="disabled",
            command=self._on_batch_click,
        )
        self.batch_btn.grid(row=0, column=1, padx=2, sticky="ew")

        self.speed_var = ctk.StringVar(value=str(self.settings.get("typing_speed") or "normal"))
        self.speed_menu = ctk.CTkOptionMenu(
            action_top,
            variable=self.speed_var,
            values=["normal", "slow"],
            width=70,
            height=30,
            font=ctk.CTkFont(size=10),
        )
        self.speed_menu.grid(row=0, column=2, padx=(2, 0))

        self.per_field_toggle_btn = ctk.CTkButton(
            action_top,
            text="Per Field ▾",
            width=72,
            height=30,
            fg_color="#475569",
            hover_color="#334155",
            font=ctk.CTkFont(size=10),
            command=self._toggle_per_field_bar,
        )
        self.per_field_toggle_btn.grid(row=0, column=3, padx=(4, 0))

        # Bar Isi Per Field (tersembunyi secara default supaya hemat tinggi)
        self.field_bar = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        for i in range(5):
            self.field_bar.grid_columnconfigure(i, weight=1)

        self.field_btns: list[ctk.CTkButton] = []
        for idx, (label, key) in enumerate(
            [
                ("Keg", "kegiatan"),
                ("Rek", "rekening"),
                ("Uraian", "uraian"),
                ("Harga", "harga_satuan"),
                ("Bulan", "bulan"),
            ]
        ):
            btn = ctk.CTkButton(
                self.field_bar,
                text=label,
                height=24,
                font=ctk.CTkFont(size=10),
                fg_color="#475569",
                hover_color="#334155",
                state="disabled",
                command=lambda k=key: self._on_fill_single_field(k),
            )
            btn.grid(row=0, column=idx, padx=1, sticky="ew")
            self.field_btns.append(btn)

        # Bar aksi 2: Status progres
        status_bar = ctk.CTkFrame(self.detail_frame, fg_color="transparent")
        status_bar.grid(row=7, column=0, sticky="ew", padx=8, pady=(1, 6))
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

        self.auto_advance_chk = ctk.CTkCheckBox(
            status_bar,
            text="Auto",
            variable=self.auto_advance_var,
            width=52,
            checkbox_width=14,
            checkbox_height=14,
            font=ctk.CTkFont(size=10),
        )
        self.auto_advance_chk.grid(row=0, column=3, padx=(4, 0), sticky="e")

        # Row 2 (alternatif): Panel BKU / Penatausahaan (di-mount saat tab == 'BKU')
        self.bku_panel = BkuPanel(
            root,
            speed_var=self.speed_var,
            auto_advance_var=self.auto_advance_var,
            on_log=self._set_footer_log,
            on_fill_state_change=self._apply_window_fill_yield,
            on_auth_expired=self._on_auth_expired_from_panel,
        )

        # Row 3: Footer log + tombol Inspeksi (dipakai bersama oleh tab RKAS & BKU)
        footer = ctk.CTkFrame(root, corner_radius=8)
        footer.grid(row=3, column=0, sticky="ew")
        footer.grid_columnconfigure(0, weight=1)

        self.log_lbl = ctk.CTkLabel(
            footer,
            text="",
            justify="left",
            wraplength=305,
            font=ctk.CTkFont(size=10),
            anchor="w",
        )
        self.log_lbl.grid(row=0, column=0, padx=8, pady=5, sticky="ew")

        self.inspect_btn = ctk.CTkButton(
            footer,
            text="Inspeksi UI",
            width=78,
            height=24,
            font=ctk.CTkFont(size=10),
            fg_color="#334155",
            hover_color="#1e293b",
            command=self._on_inspect_click,
        )
        self.inspect_btn.grid(row=0, column=1, padx=(0, 6), pady=5)

    def _toggle_per_field_bar(self) -> None:
        self.show_per_field = not self.show_per_field
        if self.show_per_field:
            self.field_bar.grid(row=6, column=0, sticky="ew", padx=8, pady=(0, 3))
            self.per_field_toggle_btn.configure(text="Per Field ▴")
        else:
            self.field_bar.grid_forget()
            self.per_field_toggle_btn.configure(text="Per Field ▾")

    def _clear_action_banner(self) -> None:
        self._failed_progress_status = None
        self.action_retry_btn.grid_forget()
        self.action_banner.grid_forget()

    def _on_retry_progress_click(self) -> None:
        if self._failed_progress_status:
            status = self._failed_progress_status
            self._mark_progress(status)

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
            grid_row=4,
        )

    def _clear_search(self) -> None:
        self.search_entry.delete(0, "end")
        self._apply_local_filter()

    def _set_footer_log(self, level: str, message: str) -> None:
        colors = {
            "info": ("#334155", "#cbd5e1"),
            "success": ("#047857", "#6ee7b7"),
            "warning": ("#b45309", "#fcd34d"),
            "error": ("#b91c1c", "#fca5a5"),
        }
        self.log_lbl.configure(text=message, text_color=colors.get(level, colors["info"]))
        logger.info("[%s] %s", level, message)

    def _on_tab_change(self, tab_name: str) -> None:
        self.active_tab = tab_name
        if tab_name == "BKU":
            self.rkas_container.grid_forget()
            self.bku_panel.grid(row=2, column=0, sticky="nsew")
            if self.api_client and not self._bku_loaded:
                self._bku_loaded = True
                self.bku_panel.load_options(self.api_client, self.profile)
        else:
            self.bku_panel.grid_forget()
            self.rkas_container.grid(row=2, column=0, sticky="nsew")

    def _apply_window_fill_yield(self, filling: bool) -> None:
        if filling:
            try:
                self.attributes("-topmost", False)
                self.lower()
                self.update_idletasks()
            except Exception:
                pass
        else:
            try:
                self.attributes("-topmost", bool(self.topmost_var.get()))
                self.lift()
            except Exception:
                pass

    def _on_auth_expired_from_panel(self, message: str) -> None:
        self.api_client = None
        self._bku_loaded = False
        self.connect_status_lbl.configure(text=message, text_color="#dc2626")
        self._show_connect_screen()

    def _disconnect(self) -> None:
        self.stop_event.set()
        self._hide_stop_overlay()
        self.is_batch_running = False
        self.api_client = None
        self._bku_loaded = False
        self.queue_items = []
        self.queue_error = None
        self.selected_item = None
        self.bku_panel.reset_state()
        self.active_tab = "RKAS"
        self.tab_switcher.set("RKAS")
        self.bku_panel.grid_forget()
        self.rkas_container.grid(row=2, column=0, sticky="nsew")
        self.connect_status_lbl.configure(text="Sesi diputus. Masukkan PIN untuk terhubung kembali.", text_color="#64748b")
        self._show_connect_screen()

    def _refresh_all(self) -> None:
        if not self.api_client:
            return
        if self.active_tab == "BKU":
            self._bku_loaded = True
            self.bku_panel.load_options(self.api_client, self.profile)
            return
        client = self.api_client

        def worker() -> None:
            try:
                options = client.get_options()
            except ApiError as exc:
                self.after(0, lambda e=exc: self._handle_api_error(e))
                return
            self.after(0, lambda: self._on_options_refreshed(options))

        threading.Thread(target=worker, daemon=True).start()

    def _on_options_refreshed(self, options: dict[str, Any]) -> None:
        self.options_data = options
        self._load_queue()

    def _handle_api_error(self, exc: ApiError) -> None:
        if exc.status_code == 401:
            self._cancel_countdown("_main_countdown_id")
            self.api_client = None
            self.connect_status_lbl.configure(text=exc.message, text_color="#dc2626")
            self._show_connect_screen()
            return
        self.is_loading_queue = False
        self.queue_error = exc.message
        self.queue_items = []
        self.summary_lbl.configure(text="Gagal memuat antrean RKAS")
        self._render_queue_cards()
        self._select_item(None)
        self._set_footer_log("error", exc.message)
        if exc.status_code == 429 and (exc.retry_after or 0) > 0:
            self._start_main_countdown(int(exc.retry_after or 0), "Terlalu banyak permintaan.")

    def _handle_progress_error(self, exc: ApiError, failed_status: str) -> None:
        if exc.status_code == 401:
            self._cancel_countdown("_main_countdown_id")
            self.api_client = None
            self.connect_status_lbl.configure(text=exc.message, text_color="#dc2626")
            self._show_connect_screen()
            return
        # Pertahankan antrean lokal & item terpilih, tampilkan error + tombol Coba Lagi
        self._failed_progress_status = failed_status
        self._set_action_banner("error", f"Gagal menyimpan status: {exc.message}", show_retry=True)
        self._set_footer_log("error", f"Gagal menyimpan status: {exc.message}")
        if exc.status_code == 429 and (exc.retry_after or 0) > 0:
            self._start_main_countdown(int(exc.retry_after or 0), "Terlalu banyak permintaan.")

    # ─────────────────────────── FILTER & DATA ───────────────────────────

    def _populate_year_options(self) -> None:
        years = self.options_data.get("years") or []
        self._year_map = {}
        labels: list[str] = []
        for entry in years:
            tahun = int(entry.get("tahun_anggaran") or 0)
            if tahun <= 0:
                continue
            label = str(tahun)
            self._year_map[label] = tahun
            labels.append(label)

        if not labels:
            self.year_menu.configure(values=["-"])
            self.year_var.set("-")
            self.variant_menu.configure(values=["-"])
            self.variant_var.set("-")
            self._set_footer_log("warning", "Belum ada data penganggaran di server SIKAS.")
            return

        self.year_menu.configure(values=labels)
        self.year_var.set(labels[0])
        self._on_year_change(labels[0])

    def _on_year_change(self, year_label: str) -> None:
        tahun = self._year_map.get(year_label)
        self._variant_map = {}
        labels: list[str] = []
        for year_entry in self.options_data.get("years") or []:
            if int(year_entry.get("tahun_anggaran") or 0) != tahun:
                continue
            for v in year_entry.get("variants") or []:
                lbl = str(v.get("variant_title") or v.get("variant"))
                self._variant_map[lbl] = v
                labels.append(lbl)

        if not labels:
            self.variant_menu.configure(values=["-"])
            self.variant_var.set("-")
            return

        self.variant_menu.configure(values=labels)
        self.variant_var.set(labels[0])
        self._on_variant_change(labels[0])

    def _on_variant_change(self, variant_label: str) -> None:
        v_entry = self._variant_map.get(variant_label) or {}
        modes = [MODE_LABELS["awal"]]
        if v_entry.get("supports_perubahan"):
            modes.append(MODE_LABELS["perubahan"])
        pergeserans = v_entry.get("pergeserans") or []
        if pergeserans:
            modes.append(MODE_LABELS["pergeseran"])

        self.mode_menu.configure(values=modes)
        if self.mode_var.get() not in modes:
            self.mode_var.set(modes[0])

        self._populate_pergeseran_options(pergeserans)
        self._on_mode_change(self.mode_var.get())

    def _populate_pergeseran_options(self, pergeserans: list[dict[str, Any]]) -> None:
        self._pergeseran_map = {}
        labels: list[str] = []
        for sess in pergeserans:
            lbl = f"#{sess.get('urutan')} {sess.get('scope_label')} ({sess.get('status')})"
            self._pergeseran_map[lbl] = sess
            labels.append(lbl)

        if labels:
            self.pergeseran_menu.configure(values=labels)
            self.pergeseran_var.set(labels[0])
        else:
            self.pergeseran_menu.configure(values=["-"])
            self.pergeseran_var.set("-")

    def _on_mode_change(self, mode_label: str) -> None:
        mode = LABEL_TO_MODE.get(mode_label, "awal")
        if mode == "pergeseran":
            self.pergeseran_menu.grid(row=1, column=0, columnspan=3, padx=6, pady=2, sticky="ew")
        else:
            self.pergeseran_menu.grid_forget()
        self._load_queue()

    def _populate_kegiatan_filter(self) -> None:
        prev_label = self.kegiatan_filter_var.get()
        seen: dict[str, str] = {}
        for item in self.queue_items:
            kode = str(item.get("kode_kegiatan") or "").strip()
            nama = str(item.get("nama_kegiatan") or "").strip()
            if not kode or kode in seen:
                continue
            seen[kode] = nama

        self._kegiatan_map = {}
        labels = [ALL_KEGIATAN_LABEL]
        for kode in sorted(seen.keys()):
            nama_short = _truncate(seen[kode], 32)
            lbl = f"{kode} — {nama_short}" if nama_short else kode
            self._kegiatan_map[lbl] = kode
            labels.append(lbl)

        self.kegiatan_filter_menu.configure(values=labels)
        if prev_label in labels:
            self.kegiatan_filter_var.set(prev_label)
        else:
            self.kegiatan_filter_var.set(ALL_KEGIATAN_LABEL)

    def _current_selection(self) -> tuple[str, int, str, int] | None:
        v_entry = self._variant_map.get(self.variant_var.get())
        if not v_entry:
            return None
        variant = str(v_entry.get("variant"))
        penganggaran_id = int(v_entry.get("penganggaran_id"))
        mode = LABEL_TO_MODE.get(self.mode_var.get(), "awal")
        pergeseran_id = 0
        if mode == "pergeseran":
            sess = self._pergeseran_map.get(self.pergeseran_var.get())
            if not sess:
                return None
            pergeseran_id = int(sess.get("id"))
        return variant, penganggaran_id, mode, pergeseran_id

    def _load_queue(self) -> None:
        if not self.api_client:
            return
        sel = self._current_selection()
        if sel is None:
            self.queue_items = []
            self.queue_error = None
            self.is_loading_queue = False
            self._apply_local_filter()
            return

        variant, penganggaran_id, mode, pergeseran_id = sel
        client = self.api_client
        self.is_loading_queue = True
        self.queue_error = None
        self._render_queue_cards()
        self._set_footer_log("info", "Memuat antrean RKAS dari SIKAS...")

        def worker() -> None:
            try:
                data = client.get_queue(variant, penganggaran_id, mode, pergeseran_id)
            except ApiError as exc:
                self.after(0, lambda e=exc: self._handle_api_error(e))
                return
            except Exception as exc:
                self.after(
                    0,
                    lambda e=str(exc): self._handle_api_error(ApiError(f"Gagal memuat antrean: {e}")),
                )
                return
            self.after(0, lambda: self._on_queue_loaded(data))

        threading.Thread(target=worker, daemon=True).start()

    def _on_queue_loaded(self, data: dict[str, Any]) -> None:
        prev_key = self.selected_item.get("item_key") if self.selected_item else None
        should_advance = self._pending_auto_advance
        preserve_banner = self._preserve_banner_on_next_load
        self._pending_auto_advance = False
        self._preserve_banner_on_next_load = False
        self.is_loading_queue = False
        self.queue_error = None
        self.queue_items = list(data.get("items") or [])
        self.queue_summary = dict(data.get("summary") or {})

        self._populate_kegiatan_filter()
        self._apply_local_filter(
            keep_key=prev_key,
            auto_advance_from_key=prev_key if should_advance else None,
            preserve_banner=preserve_banner,
        )

        total = int(self.queue_summary.get("total") or 0)
        if not preserve_banner:
            self._set_footer_log("info", f"Siap: {total} item RKAS dimuat dari SIKAS.")

    def _apply_local_filter(
        self,
        keep_key: str | None = None,
        auto_advance_from_key: str | None = None,
        preserve_banner: bool = False,
    ) -> None:
        if self.queue_error or self.is_loading_queue:
            self._render_queue_cards()
            return

        status_filter = STATUS_FILTERS.get(self.status_filter_var.get(), "all")
        keg_label = self.kegiatan_filter_var.get()
        keg_code = self._kegiatan_map.get(keg_label, "") if keg_label != ALL_KEGIATAN_LABEL else ""
        bulan_filter = self.bulan_filter_var.get()
        query = self.search_entry.get().strip().lower()

        filtered: list[dict[str, Any]] = []
        for item in self.queue_items:
            if keg_code and str(item.get("kode_kegiatan") or "").strip() != keg_code:
                continue
            if bulan_filter != ALL_BULAN_LABEL:
                has_month = any(
                    str(m.get("bulan") or "").strip().lower() == bulan_filter.lower()
                    for m in (item.get("alokasi_bulanan") or [])
                )
                if not has_month:
                    continue
            if status_filter != "all" and item.get("progress_status") != status_filter:
                continue
            if query:
                haystack = " ".join(
                    [
                        str(item.get("kode_kegiatan") or ""),
                        str(item.get("nama_kegiatan") or ""),
                        str(item.get("kode_rekening") or ""),
                        str(item.get("uraian") or ""),
                        str(item.get("uraian_arkas") or ""),
                    ]
                ).lower()
                if query not in haystack:
                    continue
            filtered.append(item)

        self.filtered_items = filtered

        stale = int(self.queue_summary.get("stale") or 0)
        done = int(self.queue_summary.get("done") or 0)
        total = int(self.queue_summary.get("total") or 0)
        summary_text = f"Menampilkan {len(filtered)} dari {total} item  •  {done} Selesai"
        if stale > 0:
            summary_text += f"  •  ⚠ {stale} Cek Ulang"
        self.summary_lbl.configure(text=summary_text)

        if auto_advance_from_key and filtered:
            next_item = pick_next_auto_advance_item(filtered, auto_advance_from_key)
            if next_item is not None:
                self._select_item(next_item, rerender=True, preserve_banner=preserve_banner)
                return

        if keep_key:
            reselected = next((it for it in filtered if it.get("item_key") == keep_key), None)
            if reselected:
                self._select_item(reselected, rerender=True, preserve_banner=preserve_banner)
                return

        if filtered:
            self._select_item(filtered[0], rerender=True, preserve_banner=preserve_banner)
        else:
            self._select_item(None, preserve_banner=preserve_banner)
            self._render_queue_cards()
        self._refresh_batch_button()

    def _on_table_select(self, item: dict[str, Any]) -> None:
        self._select_item(item, rerender=False)

    def _on_detail_resize(self, event: Any) -> None:
        width = int(getattr(event, "width", 0) or 0)
        if width < 180 or abs(width - self._last_detail_width) < 16:
            return
        self._last_detail_width = width
        self.detail_title_lbl.configure(wraplength=max(180, width - 84))
        self.detail_meta_lbl.configure(wraplength=max(200, width - 24))
        self.diff_lbl.configure(wraplength=max(200, width - 24))

    def _render_queue_cards(self) -> None:
        if self.is_loading_queue:
            self.queue_table.show_loading("⏳ Memuat data RKAS dari SIKAS...")
            return

        if self.queue_error:
            self.queue_table.show_error(
                "⚠ Gagal memuat data dari SIKAS",
                self.queue_error,
                on_retry=self._load_queue,
            )
            return

        if not self.filtered_items:
            self.queue_table.show_empty("Tidak ada item RKAS sesuai filter.")
            return

        selected_key = self.selected_item.get("item_key") if self.selected_item else None
        rows: list[tuple[dict[str, Any], tuple[str, ...], str | None]] = []

        for idx, item in enumerate(self.filtered_items, start=1):
            uraian = str(item.get("uraian_arkas") or item.get("uraian") or "-")
            p_status = str(item.get("progress_status") or "pending")
            p_label, _p_color = STATUS_BADGE.get(p_status, ("BELUM", "#64748b"))
            a_type = str(item.get("action_type") or "add")
            a_label, _a_color = ACTION_BADGE.get(a_type, ("TAMBAH", "#2563eb"))

            keg_kode = str(item.get("kode_kegiatan") or "-")
            keg_nama = str(item.get("nama_kegiatan") or "").strip()
            keg_text = f"{keg_kode} {keg_nama}".strip() if keg_nama else keg_kode
            rek_kode = str(item.get("kode_rekening") or "-")
            months = _format_months_badge(item.get("alokasi_bulanan") or []) or "-"
            total_text = format_rupiah(item.get("total_anggaran"))

            status_tag: str | None = None
            if a_type == "delete":
                status_tag = "action_delete"
            elif p_status == "done":
                status_tag = "status_done"
            elif p_status == "skipped":
                status_tag = "status_skipped"
            elif p_status == "stale":
                status_tag = "status_stale"

            values = (str(idx), a_label, keg_text, rek_kode, uraian, months, total_text, p_label)
            rows.append((item, values, status_tag))

        self.queue_table.set_rows(rows, selected_key=str(selected_key) if selected_key else None)

    def _select_item(self, item: dict[str, Any] | None, rerender: bool = False, preserve_banner: bool = False) -> None:
        self.selected_item = item
        for child in self.months_frame.winfo_children():
            child.destroy()
        self.month_vars = []

        if item is None:
            self.detail_title_lbl.configure(text="Pilih 1 item dari daftar kegiatan di atas.")
            self.detail_meta_lbl.configure(text="")
            self.copy_uraian_btn.configure(state="disabled")
            self.diff_lbl.grid_forget()
            self.months_frame.grid(row=3, column=0, sticky="ew", padx=8, pady=(0, 4))
            if not preserve_banner:
                self._clear_action_banner()
            self.fill_btn.configure(state="disabled", text="Isi & Simpan")
            for btn in self.field_btns:
                btn.configure(state="disabled")
            self.done_btn.configure(state="disabled")
            self.skip_btn.configure(state="disabled")
            self.reset_btn.configure(state="disabled")
            self._refresh_batch_button()
            return

        uraian = str(item.get("uraian_arkas") or item.get("uraian") or "-")
        self.detail_title_lbl.configure(text=_truncate(uraian, 78))
        self.copy_uraian_btn.configure(state="normal")
        self.detail_meta_lbl.configure(
            text=(
                f"Keg: {item.get('kode_kegiatan') or '-'}  |  Rek: {item.get('kode_rekening') or '-'}\n"
                f"Harga: {format_rupiah(item.get('harga_satuan'))} / {item.get('satuan') or '-'}  |  "
                f"Total: {format_rupiah(item.get('total_anggaran'))}"
            )
        )

        action_type = str(item.get("action_type") or "add")
        if action_type == "update" and isinstance(item.get("before"), dict) and isinstance(item.get("after"), dict):
            b = item["before"]
            a = item["after"]
            self.diff_lbl.configure(
                text=(
                    f"Sebelum: {b.get('bulan')} • {b.get('jumlah')} {b.get('satuan')} × {format_rupiah(b.get('harga_satuan'))}\n"
                    f"Sesudah: {a.get('bulan')} • {a.get('jumlah')} {a.get('satuan')} × {format_rupiah(a.get('harga_satuan'))}"
                )
            )
            self.diff_lbl.grid(row=2, column=0, sticky="ew", padx=8, pady=(0, 3))
        else:
            self.diff_lbl.grid_forget()

        is_delete = action_type == "delete"
        if is_delete:
            # Item HAPUS hanya berupa pengingat manual — sembunyikan checkbox bulan & tampilkan banner instruksi
            self.months_frame.grid_forget()
            self._set_action_banner(
                "warning",
                "Item ini DIHAPUS di SIKAS. Hapus baris terkait secara manual di ARKAS 4, lalu klik '✓ Selesai'.",
            )
            self.fill_btn.configure(state="disabled", text="Hapus Manual di ARKAS")
            for btn in self.field_btns:
                btn.configure(state="disabled")
        else:
            self.months_frame.grid(row=3, column=0, sticky="ew", padx=8, pady=(0, 4))
            if not preserve_banner:
                self._clear_action_banner()

            # Checkbox bulan (4 kolom rapat di dalam CTkFrame biasa)
            alokasi = item.get("alokasi_bulanan") or []
            for idx, m in enumerate(alokasi):
                var = ctk.BooleanVar(value=True)
                bulan_short = str(m.get("bulan") or "")[:3]
                cb = ctk.CTkCheckBox(
                    self.months_frame,
                    text=f"{bulan_short} ({m.get('jumlah')})",
                    variable=var,
                    font=ctk.CTkFont(size=10),
                    checkbox_width=14,
                    checkbox_height=14,
                )
                cb.grid(row=idx // 4, column=idx % 4, sticky="w", padx=(4, 4), pady=2)
                self.month_vars.append((m, var))

            self.fill_btn.configure(
                state="normal",
                text="Isi Perubahan" if action_type == "update" else "Isi & Simpan",
            )
            for btn in self.field_btns:
                btn.configure(state="normal")

        self.done_btn.configure(state="normal")
        self.skip_btn.configure(state="normal")
        self.reset_btn.configure(state="normal")
        self._refresh_batch_button()

        if rerender:
            self._render_queue_cards()
        else:
            self.queue_table.select_key(item.get("item_key"))

    def _selected_months(self) -> list[dict[str, Any]]:
        return [m for m, var in self.month_vars if var.get()]

    def _get_batch_targets(self) -> list[dict[str, Any]]:
        """Mengembalikan seluruh item TAMBAH berstatus BELUM pada daftar yang sedang tampil."""
        return [
            item
            for item in self.filtered_items
            if str(item.get("action_type") or "add") == "add"
            and str(item.get("progress_status") or "pending") == "pending"
        ]

    def _refresh_batch_button(self) -> None:
        if self.is_filling:
            self.batch_btn.configure(
                state="normal",
                text="■ STOP (ESC)",
                fg_color="#dc2626",
                hover_color="#b91c1c",
            )
            return
        targets = self._get_batch_targets()
        count = len(targets)
        if count > 0:
            self.batch_btn.configure(
                state="normal",
                text=f"Input Sekaligus ({count})",
                fg_color="#059669",
                hover_color="#047857",
            )
        else:
            self.batch_btn.configure(
                state="disabled",
                text="Input Sekaligus",
                fg_color="#059669",
                hover_color="#047857",
            )

    def _request_stop(self) -> None:
        self.stop_event.set()
        if self._stop_overlay_lbl is not None:
            try:
                self._stop_overlay_lbl.configure(text="Menghentikan proses...")
            except Exception:
                pass
        if self._stop_overlay_btn is not None:
            try:
                self._stop_overlay_btn.configure(state="disabled", text="Stop...")
            except Exception:
                pass
        self._set_footer_log("warning", "Menghentikan auto-fill setelah langkah saat ini...")

    def _show_stop_overlay(self, text: str) -> None:
        self._hide_stop_overlay()
        try:
            overlay = ctk.CTkToplevel(self)
            overlay.overrideredirect(True)
            overlay.attributes("-topmost", True)
            overlay.configure(fg_color=("#1e293b", "#0f172a"))

            screen_w = int(self.winfo_screenwidth())
            w, h = 308, 46
            x = max(0, screen_w - w - 16)
            y = 12
            overlay.geometry(f"{w}x{h}+{x}+{y}")

            inner = ctk.CTkFrame(overlay, fg_color=("#1e293b", "#0f172a"), border_width=1, border_color="#475569", corner_radius=8)
            inner.pack(fill="both", expand=True)
            inner.grid_columnconfigure(0, weight=1)

            lbl = ctk.CTkLabel(
                inner,
                text=text,
                font=ctk.CTkFont(size=11, weight="bold"),
                text_color="#f8fafc",
                anchor="w",
                justify="left",
            )
            lbl.grid(row=0, column=0, padx=(10, 6), pady=8, sticky="ew")

            stop_btn = ctk.CTkButton(
                inner,
                text="■ STOP",
                width=74,
                height=28,
                font=ctk.CTkFont(size=11, weight="bold"),
                fg_color="#dc2626",
                hover_color="#b91c1c",
                command=self._request_stop,
            )
            stop_btn.grid(row=0, column=1, padx=(0, 8), pady=8)

            self._stop_overlay = overlay
            self._stop_overlay_lbl = lbl
            self._stop_overlay_btn = stop_btn
            overlay.lift()
            overlay.update_idletasks()
        except Exception:
            self._stop_overlay = None
            self._stop_overlay_lbl = None
            self._stop_overlay_btn = None

    def _update_stop_overlay(self, text: str) -> None:
        if self._stop_overlay_lbl is None:
            return
        try:
            self._stop_overlay_lbl.configure(text=text)
        except Exception:
            pass

    def _hide_stop_overlay(self) -> None:
        overlay = self._stop_overlay
        self._stop_overlay = None
        self._stop_overlay_lbl = None
        self._stop_overlay_btn = None
        if overlay is not None:
            try:
                overlay.destroy()
            except Exception:
                pass

    # ─────────────────────────── EKSEKUSI AUTO-FILL ───────────────────────────

    def _set_filling_state(self, filling: bool) -> None:
        self.is_filling = filling
        if filling:
            self.fill_btn.configure(
                state="normal",
                text="Batalkan (ESC)",
                fg_color="#dc2626",
                hover_color="#b91c1c",
            )
            self.batch_btn.configure(
                state="normal",
                text="■ STOP (ESC)",
                fg_color="#dc2626",
                hover_color="#b91c1c",
            )
            for btn in self.field_btns:
                btn.configure(state="disabled")
            # Sementara turunkan jendela Helper agar tidak menutupi kolom kanan modal ARKAS (Harga/Tambah Bulan)
            try:
                self.attributes("-topmost", False)
                self.lower()
                self.update_idletasks()
            except Exception:
                pass
        else:
            self._hide_stop_overlay()
            try:
                self.attributes("-topmost", bool(self.topmost_var.get()))
                self.lift()
            except Exception:
                pass
            self.fill_btn.configure(
                fg_color=("#3B8ED0", "#1F6AA5"),
                hover_color=("#36719F", "#144870"),
            )
            self._select_item(self.selected_item, preserve_banner=True)

    def _on_fill_click(self) -> None:
        if self.is_filling:
            self._request_stop()
            return
        if not self.selected_item:
            return
        item = self.selected_item
        months = self._selected_months()
        speed = self.speed_var.get()
        sel = self._current_selection()
        client = self.api_client

        self.stop_event.clear()
        self._set_filling_state(True)
        uraian_short = _truncate(str(item.get("uraian_arkas") or item.get("uraian") or "-"), 24)
        self._show_stop_overlay(f"Isi & Simpan: {uraian_short}")
        self._set_action_banner("info", "Mengisi & menyimpan form ARKAS 4... Tekan STOP / ESC untuk membatalkan.")
        self._set_footer_log("info", "Mengisi & menyimpan form ARKAS 4... Tekan STOP / ESC untuk membatalkan.")

        def worker() -> None:
            engine = ArkasUiaEngine(
                profile=self.profile,
                speed=speed,
                on_log=lambda lvl, msg: self.after(0, lambda l=lvl, m=msg: self._set_footer_log(l, m)),
                stop_event=self.stop_event,
            )
            report = engine.fill_item(
                item,
                selected_months=months,
                auto_open_modal=True,
                auto_submit=True,
            )
            if report.status == "saved" and client is not None and sel is not None:
                variant, penganggaran_id, mode, pergeseran_id = sel
                try:
                    client.save_progress(
                        variant=variant,
                        penganggaran_id=penganggaran_id,
                        mode=mode,
                        item_key=str(item.get("item_key")),
                        item_fingerprint=str(item.get("item_fingerprint")),
                        status="done",
                        pergeseran_id=pergeseran_id,
                    )
                except ApiError as exc:
                    self.after(0, lambda r=report, e=exc: self._on_single_saved_progress_error(r, e))
                    return
                self.after(0, lambda r=report: self._on_single_auto_saved(r))
                return
            self.after(0, lambda r=report: self._on_fill_done(r))

        threading.Thread(target=worker, daemon=True).start()

    def _on_single_auto_saved(self, report: FillReport) -> None:
        self._set_filling_state(False)
        self._cancel_countdown("_main_countdown_id")
        level = "warning" if report.warnings else "success"
        msg = (
            f"✓ Tersimpan di ARKAS & ditandai Selesai. {' '.join(report.warnings)}"
            if report.warnings
            else "✓ Tersimpan otomatis di ARKAS & status ditandai Selesai."
        )
        self._set_action_banner(level, msg)
        self._set_footer_log(level, msg)
        self._preserve_banner_on_next_load = True
        if bool(self.auto_advance_var.get()):
            self._pending_auto_advance = True
        self._load_queue()

    def _on_single_saved_progress_error(self, report: FillReport, exc: ApiError) -> None:
        self._set_filling_state(False)
        self._handle_progress_error(exc, "done")
        self._set_footer_log(
            "warning",
            f"Data sudah tersimpan di ARKAS, tetapi gagal memperbarui status di SIKAS: {exc.message}",
        )

    def _sleep_between_items(self, speed: str) -> bool:
        """Jeda antar item batch; mengembalikan True bila dihentikan pengguna."""
        timings = (self.profile.get("timings_ms") or {}).get(speed) or {}
        ms = int(timings.get("between_items", 1000 if speed == "slow" else 600))
        deadline = time.monotonic() + max(0.1, ms / 1000.0)
        while time.monotonic() < deadline:
            if self.stop_event.is_set() or _is_escape_pressed():
                return True
            time.sleep(0.05)
        return False

    def _on_batch_click(self) -> None:
        if self.is_filling:
            self._request_stop()
            return
        if not self.api_client:
            return
        sel = self._current_selection()
        if sel is None:
            return
        targets = self._get_batch_targets()
        if not targets:
            self._set_action_banner(
                "warning",
                "Tidak ada item TAMBAH berstatus BELUM pada daftar yang sedang tampil.",
            )
            return

        total = len(targets)
        speed = self.speed_var.get()
        client = self.api_client
        variant, penganggaran_id, mode, pergeseran_id = sel

        self.is_batch_running = True
        self.stop_event.clear()
        self._set_filling_state(True)
        self._show_stop_overlay(f"Input Sekaligus 0/{total}...")
        self._set_action_banner(
            "info",
            f"Menjalankan Input Sekaligus ({total} item)... Tekan STOP / ESC untuk berhenti.",
        )
        self._set_footer_log("info", f"Memulai Input Sekaligus untuk {total} item...")

        def worker() -> None:
            saved_count = 0
            closest_warnings: list[str] = []
            stopped_by_user = False
            abort_msg = ""
            failed_item: dict[str, Any] | None = None
            failed_reason = ""
            progress_error: ApiError | None = None

            engine = ArkasUiaEngine(
                profile=self.profile,
                speed=speed,
                on_log=lambda lvl, msg: self.after(0, lambda l=lvl, m=msg: self._set_footer_log(l, m)),
                stop_event=self.stop_event,
            )

            try:
                for idx, item in enumerate(targets, start=1):
                    if self.stop_event.is_set() or _is_escape_pressed():
                        stopped_by_user = True
                        break

                    uraian_label = _truncate(str(item.get("uraian_arkas") or item.get("uraian") or "-"), 24)
                    self.after(
                        0,
                        lambda i=idx, t=total, u=uraian_label, it=item: (
                            self._update_stop_overlay(f"Input {i}/{t}: {u}"),
                            self._select_item(it, rerender=False, preserve_banner=True),
                        ),
                    )

                    months = list(item.get("alokasi_bulanan") or [])
                    report = engine.fill_item(
                        item,
                        selected_months=months,
                        auto_open_modal=True,
                        auto_submit=True,
                    )

                    if report.status == "saved":
                        try:
                            client.save_progress(
                                variant=variant,
                                penganggaran_id=penganggaran_id,
                                mode=mode,
                                item_key=str(item.get("item_key")),
                                item_fingerprint=str(item.get("item_fingerprint")),
                                status="done",
                                pergeseran_id=pergeseran_id,
                            )
                        except ApiError as exc:
                            progress_error = exc
                            failed_item = item
                            break

                        saved_count += 1
                        if report.warnings:
                            closest_warnings.append(f"{uraian_label}: {' '.join(report.warnings)}")

                        def _mark_local_done(it: dict[str, Any] = item, s: int = saved_count, t: int = total) -> None:
                            it["progress_status"] = "done"
                            self._render_queue_cards()
                            self._set_footer_log("success", f"[{s}/{t}] Tersimpan & Selesai: {uraian_label}")

                        self.after(0, _mark_local_done)

                        if idx < total and self._sleep_between_items(speed):
                            stopped_by_user = True
                            break
                    elif report.status == "aborted":
                        stopped_by_user = True
                        abort_msg = report.message
                        break
                    else:
                        failed_item = item
                        failed_reason = report.message
                        break
            finally:
                self.after(
                    0,
                    lambda: self._on_batch_done(
                        total=total,
                        saved_count=saved_count,
                        stopped_by_user=stopped_by_user,
                        abort_msg=abort_msg,
                        failed_item=failed_item,
                        failed_reason=failed_reason,
                        progress_error=progress_error,
                        closest_warnings=closest_warnings,
                    ),
                )

        threading.Thread(target=worker, daemon=True).start()

    def _on_batch_done(
        self,
        *,
        total: int,
        saved_count: int,
        stopped_by_user: bool,
        abort_msg: str,
        failed_item: dict[str, Any] | None,
        failed_reason: str,
        progress_error: ApiError | None,
        closest_warnings: list[str],
    ) -> None:
        self.is_batch_running = False
        self._set_filling_state(False)

        if progress_error is not None:
            if failed_item is not None:
                self._select_item(failed_item, rerender=False, preserve_banner=True)
            self._handle_progress_error(progress_error, "done")
            self._set_footer_log(
                "warning",
                f"Batch berhenti setelah {saved_count}/{total} item: tersimpan di ARKAS tetapi gagal update status SIKAS.",
            )
            return

        if failed_item is not None:
            failed_key = str(failed_item.get("item_key") or "")
            failed_name = _truncate(str(failed_item.get("uraian_arkas") or failed_item.get("uraian") or "-"), 36)
            msg = (
                f"Berhenti di '{failed_name}' ({saved_count}/{total} berhasil disimpan): {failed_reason}"
            )
            self._select_item(failed_item, rerender=False, preserve_banner=True)
            self._set_action_banner("warning", msg)
            self._set_footer_log("warning", msg)
            if failed_key:
                self._preserve_banner_on_next_load = True
                self._load_queue()
            return

        if stopped_by_user:
            msg = f"⏸ Input Sekaligus dihentikan: {saved_count}/{total} item tersimpan & ditandai Selesai."
            if abort_msg and "Fokus" in abort_msg:
                msg = f"⏸ {abort_msg} ({saved_count}/{total} item tersimpan & ditandai Selesai)."
            self._set_action_banner("warning", msg)
            self._set_footer_log("warning", msg)
            self._preserve_banner_on_next_load = True
            self._load_queue()
            return

        msg = f"✓ Input Sekaligus selesai: {saved_count}/{total} item tersimpan & ditandai Selesai."
        level = "success"
        if closest_warnings:
            level = "warning"
            msg += f" ({len(closest_warnings)} item memakai satuan terdekat — silakan cek di ARKAS.)"
        self._set_action_banner(level, msg)
        self._set_footer_log(level, msg)
        self._preserve_banner_on_next_load = True
        self._load_queue()

    def _on_fill_single_field(self, field_key: str) -> None:
        if self.is_filling or not self.selected_item:
            return
        item = self.selected_item
        months = self._selected_months()
        speed = self.speed_var.get()

        self.stop_event.clear()
        self._set_filling_state(True)
        self._set_action_banner("info", f"Mengisi field '{field_key}'...")
        self._set_footer_log("info", f"Mengisi field '{field_key}'...")

        def worker() -> None:
            engine = ArkasUiaEngine(
                profile=self.profile,
                speed=speed,
                on_log=lambda lvl, msg: self.after(0, lambda l=lvl, m=msg: self._set_footer_log(l, m)),
                stop_event=self.stop_event,
            )
            report = engine.fill_single_field(field_key, item, selected_months=months)
            self.after(0, lambda: self._on_fill_done(report))

        threading.Thread(target=worker, daemon=True).start()

    def _on_fill_done(self, report: FillReport) -> None:
        self._set_filling_state(False)
        if report.status == "filled":
            level = "warning" if "perlu cek manual" in report.message.lower() else "success"
            self._set_action_banner(level, report.message)
            self._set_footer_log(level, report.message)
        elif report.status in ("manual_required", "aborted", "blocked"):
            self._set_action_banner("warning", report.message)
            self._set_footer_log("warning", report.message)
        else:
            self._set_action_banner("error", report.message)
            self._set_footer_log("error", report.message)

    def _mark_progress(self, status: str) -> None:
        if not self.api_client or not self.selected_item:
            return
        sel = self._current_selection()
        if sel is None:
            return

        variant, penganggaran_id, mode, pergeseran_id = sel
        item = self.selected_item
        client = self.api_client
        item_key = str(item.get("item_key"))
        item_fingerprint = str(item.get("item_fingerprint"))

        def worker() -> None:
            try:
                client.save_progress(
                    variant=variant,
                    penganggaran_id=penganggaran_id,
                    mode=mode,
                    item_key=item_key,
                    item_fingerprint=item_fingerprint,
                    status=status,
                    pergeseran_id=pergeseran_id,
                )
            except ApiError as exc:
                self.after(0, lambda e=exc, s=status: self._handle_progress_error(e, s))
                return
            self.after(0, lambda: self._on_progress_saved(status))

        threading.Thread(target=worker, daemon=True).start()

    def _on_copy_uraian_click(self) -> None:
        if not self.selected_item:
            return
        raw = str(self.selected_item.get("uraian_arkas") or self.selected_item.get("uraian") or "").strip()
        if not raw:
            return
        ptk_name, ptk_id = extract_ptk_name_and_id(raw)
        text_to_copy = ptk_name if (ptk_id and ptk_name) else raw
        try:
            import pyperclip

            pyperclip.copy(text_to_copy)
            self._set_footer_log("info", f"Uraian disalin ke clipboard: {text_to_copy}")
        except Exception as exc:
            self._set_footer_log("error", f"Gagal menyalin uraian: {exc}")

    def _on_progress_saved(self, status: str) -> None:
        self._cancel_countdown("_main_countdown_id")
        self._clear_action_banner()
        if status in ("done", "skipped") and bool(self.auto_advance_var.get()):
            self._pending_auto_advance = True
        label = {"done": "Selesai", "skipped": "Dilewati", "pending": "Belum"}.get(status, status)
        self._set_footer_log("success", f"Status item disimpan: {label}.")
        self._load_queue()

    def _on_inspect_click(self) -> None:
        self.inspect_btn.configure(state="disabled", text="Merekam...")
        self._set_footer_log("info", "Merekam Accessibility Tree ARKAS 4...")

        def worker() -> None:
            try:
                saved_path = save_snapshot_to_file(profile=self.profile)
            except Exception as exc:
                self.after(0, lambda e=str(exc): self._on_inspect_done(None, e))
                return
            self.after(0, lambda p=saved_path: self._on_inspect_done(p, None))

        threading.Thread(target=worker, daemon=True).start()

    def _on_inspect_done(self, saved_path: Any, error_msg: str | None) -> None:
        self.inspect_btn.configure(state="normal", text="Inspeksi UI")
        if error_msg:
            self._set_footer_log("error", f"Inspeksi gagal: {error_msg}")
            return
        self._set_footer_log("success", f"Snapshot UIA disimpan: {saved_path}")
