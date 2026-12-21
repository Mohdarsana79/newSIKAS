"""Konstanta dan helper UI bersama untuk Tab RKAS (ui_app.py) dan Tab BKU (bku_panel.py)."""

from __future__ import annotations

from typing import Any

import customtkinter as ctk

STATUS_FILTERS: dict[str, str] = {
    "Semua": "all",
    "Belum": "pending",
    "Selesai": "done",
    "Lewati": "skipped",
    "Cek Ulang": "stale",
}

STATUS_BADGE: dict[str, tuple[str, str]] = {
    "pending": ("BELUM", "#64748b"),
    "done": ("SELESAI", "#059669"),
    "skipped": ("LEWATI", "#d97706"),
    "stale": ("CEK ULANG", "#b45309"),
}

BANNER_PALETTE: dict[str, tuple[tuple[str, str], tuple[str, str]]] = {
    "info": (("#dbeafe", "#1e3a5f"), ("#1e40af", "#bfdbfe")),
    "success": (("#dcfce7", "#064e3b"), ("#166534", "#a7f3d0")),
    "warning": (("#fef3c7", "#451a03"), ("#92400e", "#fcd34d")),
    "error": (("#fee2e2", "#450a0a"), ("#991b1b", "#fecaca")),
}


def format_rupiah(value: float | int | str | None) -> str:
    """Memformat nominal menjadi string Rupiah dengan pemisah ribuan titik."""
    try:
        num = int(round(float(value or 0)))
    except (TypeError, ValueError):
        num = 0
    return f"Rp {num:,}".replace(",", ".")


def truncate_text(text: str, max_len: int) -> str:
    """Memotong teks panjang dengan elipsis bila melebihi max_len."""
    s = str(text or "").strip()
    return s if len(s) <= max_len else s[: max_len - 3] + "..."


def pick_next_auto_advance_item(
    filtered_items: list[dict[str, Any]],
    from_key: str,
) -> dict[str, Any] | None:
    """Memilih item pending/stale berikutnya secara melingkar (wrap-around) setelah from_key."""
    if not filtered_items:
        return None
    start_idx = next(
        (i for i, it in enumerate(filtered_items) if it.get("item_key") == from_key),
        -1,
    )
    ordered = filtered_items[start_idx + 1 :] + filtered_items[: start_idx + 1]
    return next(
        (
            it
            for it in ordered
            if it.get("item_key") != from_key and it.get("progress_status") in ("pending", "stale")
        ),
        None,
    )


def apply_action_banner(
    banner_frame: ctk.CTkFrame,
    status_lbl: ctk.CTkLabel,
    retry_btn: ctk.CTkButton,
    level: str | None,
    message: str = "",
    *,
    show_retry: bool = False,
    grid_row: int = 3,
    wrap_with_retry: int = 310,
    wrap_full: int = 390,
) -> None:
    """Merender atau menyembunyikan banner status/peringatan/error secara seragam di panel RKAS & BKU."""
    if not level or not message:
        retry_btn.grid_forget()
        banner_frame.grid_forget()
        return

    fg, tc = BANNER_PALETTE.get(level, BANNER_PALETTE["info"])
    banner_frame.configure(fg_color=fg)
    status_lbl.configure(
        text=message,
        fg_color=fg,
        text_color=tc,
        wraplength=wrap_with_retry if show_retry else wrap_full,
    )
    if show_retry:
        retry_btn.grid(row=0, column=1, padx=(0, 6), pady=4, sticky="e")
    else:
        retry_btn.grid_forget()
    banner_frame.grid(row=grid_row, column=0, sticky="ew", padx=8, pady=(0, 4))
