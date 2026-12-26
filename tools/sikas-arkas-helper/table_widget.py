"""Komponen tabel modern (ttk.Treeview) yang dipakai bersama oleh Tab RKAS dan Tab BKU."""

from __future__ import annotations

import tkinter as tk
from collections.abc import Callable
from tkinter import ttk
from typing import Any

import customtkinter as ctk

# (col_id, heading_text, width, anchor, stretch)
ColumnSpec = tuple[str, str, int, str, bool]


class QueueTableWidget(ctk.CTkFrame):
    """
    Tabel antrean berbasis ttk.Treeview dengan gaya modern:
    - header tegas, baris zebra selang-seling, warna status (SELESAI / LEWATI / CEK ULANG / HAPUS)
    - scrollbar vertikal & horizontal (rapi di jendela sempit maupun maximize)
    - navigasi keyboard panah atas/bawah bawaan Treeview
    - overlay loading / error / empty state yang bersih
    """

    def __init__(
        self,
        master: Any,
        columns: list[ColumnSpec],
        on_select: Callable[[dict[str, Any]], None],
        style_prefix: str = "Queue",
        compact_columns: list[str] | None = None,
        wide_columns: list[str] | None = None,
        compact_breakpoint: int = 760,
        compact_widths: dict[str, int] | None = None,
        tooltip_formatter: Callable[[dict[str, Any]], str] | None = None,
        **kwargs: Any,
    ) -> None:
        is_dark = ctk.get_appearance_mode().lower() == "dark"
        super().__init__(
            master,
            corner_radius=8,
            border_width=1,
            border_color=("#cbd5e1", "#334155"),
            fg_color=("#ffffff", "#0f172a"),
            **kwargs,
        )

        self._columns = columns
        self._col_specs: dict[str, ColumnSpec] = {c[0]: c for c in columns}
        self._compact_columns: list[str] | None = list(compact_columns) if compact_columns else None
        self._wide_columns: list[str] = list(wide_columns) if wide_columns else [c[0] for c in columns]
        self._compact_breakpoint = compact_breakpoint
        self._compact_widths: dict[str, int] = dict(compact_widths or {})
        self._tooltip_formatter = tooltip_formatter
        self._layout_mode: str | None = None
        self._last_layout_width: int = 0
        self._tooltip_after_id: str | None = None
        self._tooltip_win: tk.Toplevel | None = None
        self._tooltip_iid: str | None = None

        self._on_select = on_select
        self._style_name = f"{style_prefix}.Treeview"
        self._heading_style_name = f"{style_prefix}.Treeview.Heading"
        self._iid_to_item: dict[str, dict[str, Any]] = {}
        self._key_to_iid: dict[str, str] = {}
        self._current_selected_iid: str | None = None
        self._suppress_select = False
        self._is_dark = is_dark

        self.grid_rowconfigure(0, weight=1)
        self.grid_columnconfigure(0, weight=1)

        self._configure_styles()

        col_ids = [c[0] for c in columns]
        self.tree = ttk.Treeview(
            self,
            columns=col_ids,
            show="headings",
            selectmode="browse",
            style=self._style_name,
        )

        for col_id, heading, width, anchor, stretch in columns:
            self.tree.heading(col_id, text=heading, anchor=anchor)
            init_minwidth = min(width, 140) if stretch else width
            self.tree.column(
                col_id,
                width=width,
                minwidth=init_minwidth,
                anchor=anchor,
                stretch=stretch,
            )

        self._configure_tags()

        self.v_scroll = ctk.CTkScrollbar(self, orientation="vertical", command=self.tree.yview)
        self.h_scroll = ctk.CTkScrollbar(self, orientation="horizontal", command=self.tree.xview)
        self.tree.configure(yscrollcommand=self.v_scroll.set, xscrollcommand=self.h_scroll.set)

        self.tree.grid(row=0, column=0, sticky="nsew", padx=(2, 0), pady=(2, 0))
        self.v_scroll.grid(row=0, column=1, sticky="ns", padx=(0, 2), pady=(2, 0))
        self.h_scroll.grid(row=1, column=0, sticky="ew", padx=(2, 0), pady=(0, 2))

        self.tree.bind("<<TreeviewSelect>>", self._handle_tree_select)
        self.tree.bind("<Motion>", self._on_tree_motion, add="+")
        self.tree.bind("<Leave>", self._hide_tooltip, add="+")
        self.tree.bind("<ButtonPress>", self._hide_tooltip, add="+")
        self.tree.bind("<MouseWheel>", self._hide_tooltip, add="+")
        self.tree.bind("<Destroy>", self._hide_tooltip, add="+")
        self.bind("<Configure>", self._on_frame_configure, add="+")

        # Overlay state untuk loading / error / empty
        self.overlay_frame = ctk.CTkFrame(self, fg_color=("#f8fafc", "#0f172a"), corner_radius=7)
        self.overlay_frame.grid_rowconfigure(0, weight=1)
        self.overlay_frame.grid_columnconfigure(0, weight=1)

        self.apply_responsive_layout(400)

    def _configure_styles(self) -> None:
        style = ttk.Style(self)
        try:
            if "clam" in style.theme_names():
                style.theme_use("clam")
        except tk.TclError:
            pass

        if self._is_dark:
            body_bg = "#0f172a"
            body_fg = "#e2e8f0"
            hdr_bg = "#1e293b"
            hdr_fg = "#f8fafc"
            hdr_active = "#334155"
            sel_bg = "#1e40af"
            sel_fg = "#ffffff"
            border_clr = "#1e293b"
        else:
            body_bg = "#ffffff"
            body_fg = "#0f172a"
            hdr_bg = "#e2e8f0"
            hdr_fg = "#0f172a"
            hdr_active = "#cbd5e1"
            sel_bg = "#dbeafe"
            sel_fg = "#1e3a8a"
            border_clr = "#e2e8f0"

        style.configure(
            self._style_name,
            background=body_bg,
            fieldbackground=body_bg,
            foreground=body_fg,
            bordercolor=border_clr,
            lightcolor=border_clr,
            darkcolor=border_clr,
            borderwidth=0,
            rowheight=28,
            font=("Segoe UI", 9),
        )
        style.map(
            self._style_name,
            background=[("selected", sel_bg)],
            foreground=[("selected", sel_fg)],
        )
        style.configure(
            self._heading_style_name,
            background=hdr_bg,
            foreground=hdr_fg,
            bordercolor=border_clr,
            relief="flat",
            padding=(6, 5),
            font=("Segoe UI", 9, "bold"),
        )
        style.map(
            self._heading_style_name,
            background=[("active", hdr_active)],
        )

    def _configure_tags(self) -> None:
        if self._is_dark:
            self.tree.tag_configure("odd", background="#0f172a", foreground="#e2e8f0")
            self.tree.tag_configure("even", background="#1e293b", foreground="#e2e8f0")
            self.tree.tag_configure("status_done", background="#064e3b", foreground="#a7f3d0")
            self.tree.tag_configure("status_skipped", background="#451a03", foreground="#fde68a")
            self.tree.tag_configure("status_stale", background="#450a0a", foreground="#fecaca")
            self.tree.tag_configure("action_delete", background="#4c0519", foreground="#fecdd3")
        else:
            self.tree.tag_configure("odd", background="#ffffff", foreground="#0f172a")
            self.tree.tag_configure("even", background="#f8fafc", foreground="#0f172a")
            self.tree.tag_configure("status_done", background="#ecfdf5", foreground="#065f46")
            self.tree.tag_configure("status_skipped", background="#fffbeb", foreground="#92400e")
            self.tree.tag_configure("status_stale", background="#fef2f2", foreground="#991b1b")
            self.tree.tag_configure("action_delete", background="#fff1f2", foreground="#9f1239")

    def _clear_overlay(self) -> None:
        for child in self.overlay_frame.winfo_children():
            child.destroy()
        self.overlay_frame.place_forget()

    def _show_overlay(self) -> ctk.CTkFrame:
        self._clear_overlay()
        inner = ctk.CTkFrame(self.overlay_frame, fg_color="transparent")
        inner.grid(row=0, column=0, padx=16, pady=16, sticky="ew")
        inner.grid_columnconfigure(0, weight=1)
        self.overlay_frame.place(relx=0, rely=0, relwidth=1, relheight=1)
        self.overlay_frame.lift()
        return inner

    def _clear_rows(self) -> None:
        self._hide_tooltip()
        self._suppress_select = True
        try:
            children = self.tree.get_children()
            if children:
                self.tree.delete(*children)
            self._iid_to_item.clear()
            self._key_to_iid.clear()
            self._current_selected_iid = None
        finally:
            self._suppress_select = False

    def show_loading(self, text: str) -> None:
        self._hide_tooltip()
        self._clear_rows()
        inner = self._show_overlay()
        ctk.CTkLabel(
            inner,
            text=text,
            text_color="#64748b",
            font=ctk.CTkFont(size=11),
        ).grid(row=0, column=0, pady=18)

    def show_empty(self, text: str) -> None:
        self._hide_tooltip()
        self._clear_rows()
        inner = self._show_overlay()
        ctk.CTkLabel(
            inner,
            text=text,
            text_color="#64748b",
            font=ctk.CTkFont(size=11),
        ).grid(row=0, column=0, pady=18)

    def show_error(
        self,
        title: str,
        message: str,
        on_retry: Callable[[], None] | None = None,
    ) -> None:
        self._hide_tooltip()
        self._clear_rows()
        inner = self._show_overlay()
        err_box = ctk.CTkFrame(
            inner,
            fg_color=("#fee2e2", "#450a0a"),
            border_width=1,
            border_color=("#fca5a5", "#dc2626"),
            corner_radius=8,
        )
        err_box.grid(row=0, column=0, sticky="ew", padx=8, pady=8)
        err_box.grid_columnconfigure(0, weight=1)

        ctk.CTkLabel(
            err_box,
            text=title,
            text_color=("#991b1b", "#fecaca"),
            font=ctk.CTkFont(size=11, weight="bold"),
            anchor="w",
        ).grid(row=0, column=0, padx=10, pady=(10, 4), sticky="ew")

        ctk.CTkLabel(
            err_box,
            text=message,
            text_color=("#7f1d1d", "#fca5a5"),
            font=ctk.CTkFont(size=10),
            wraplength=360,
            justify="left",
            anchor="w",
        ).grid(row=1, column=0, padx=10, pady=(0, 8), sticky="ew")

        if on_retry is not None:
            ctk.CTkButton(
                err_box,
                text="Coba Muat Ulang",
                height=28,
                font=ctk.CTkFont(size=11, weight="bold"),
                fg_color="#dc2626",
                hover_color="#b91c1c",
                command=on_retry,
            ).grid(row=2, column=0, padx=10, pady=(0, 10), sticky="ew")

    def set_rows(
        self,
        rows: list[tuple[dict[str, Any], tuple[str, ...], str | None]],
        selected_key: str | None = None,
    ) -> None:
        """Mengisi ulang seluruh baris tabel dan menyorot selected_key tanpa memicu rekursi."""
        self._hide_tooltip()
        self._clear_overlay()
        self._suppress_select = True
        try:
            children = self.tree.get_children()
            if children:
                self.tree.delete(*children)
            self._iid_to_item.clear()
            self._key_to_iid.clear()
            self._current_selected_iid = None

            for idx, (item, values, status_tag) in enumerate(rows):
                iid = str(idx)
                zebra = "odd" if idx % 2 == 0 else "even"
                tags = (status_tag,) if status_tag else (zebra,)
                self.tree.insert("", "end", iid=iid, values=values, tags=tags)
                self._iid_to_item[iid] = item
                item_key = item.get("item_key")
                if item_key:
                    self._key_to_iid[str(item_key)] = iid

            if selected_key is not None and str(selected_key) in self._key_to_iid:
                target_iid = self._key_to_iid[str(selected_key)]
                self._current_selected_iid = target_iid
                self.tree.selection_set(target_iid)
                self.tree.focus(target_iid)
                self.tree.see(target_iid)
            else:
                self._current_selected_iid = None
                self.tree.selection_remove(self.tree.selection())
        finally:
            self._suppress_select = False

    def select_key(self, item_key: str | None) -> None:
        """Menyorot baris berdasarkan item_key tanpa memanggil callback on_select."""
        target_iid = self._key_to_iid.get(str(item_key)) if item_key is not None else None
        if target_iid == self._current_selected_iid:
            if target_iid is not None:
                self.tree.see(target_iid)
            return

        self._suppress_select = True
        try:
            self._current_selected_iid = target_iid
            if target_iid is not None:
                self.tree.selection_set(target_iid)
                self.tree.focus(target_iid)
                self.tree.see(target_iid)
            else:
                self.tree.selection_remove(self.tree.selection())
        finally:
            self._suppress_select = False

    def row_count(self) -> int:
        return len(self.tree.get_children())

    def _on_frame_configure(self, event: Any) -> None:
        width = int(getattr(event, "width", 0) or 0)
        if width >= 120:
            self.apply_responsive_layout(width)

    def apply_responsive_layout(self, available_width: int) -> str:
        """Menyesuaikan kolom tampil (compact vs wide), lebar anti-clipping, dan visibilitas h_scroll."""
        if available_width < 120:
            return self._layout_mode or "compact"

        mode = "compact" if self._compact_columns and available_width < self._compact_breakpoint else "wide"
        if mode == self._layout_mode and abs(available_width - self._last_layout_width) < 12:
            return mode

        self._layout_mode = mode
        self._last_layout_width = available_width

        active_cols = self._compact_columns if (mode == "compact" and self._compact_columns) else self._wide_columns
        self.tree.configure(displaycolumns=active_cols)

        usable = max(120, available_width - 24)
        fixed_cols: list[tuple[str, int]] = []
        stretch_cols: list[tuple[str, int]] = []

        for col_id in active_cols:
            spec = self._col_specs.get(col_id)
            if spec is None:
                continue
            _cid, _heading, spec_width, _anchor, stretch = spec
            if stretch:
                stretch_cols.append((col_id, spec_width))
            elif mode == "compact":
                fixed_cols.append((col_id, self._compact_widths.get(col_id, spec_width)))
            else:
                fixed_cols.append((col_id, spec_width))

        fixed_sum = sum(w for _cid, w in fixed_cols)
        total_assigned = fixed_sum

        for col_id, width in fixed_cols:
            self.tree.column(col_id, width=width, minwidth=width, stretch=False)

        if stretch_cols:
            stretch_spec_sum = sum(sw for _cid, sw in stretch_cols) or 1
            if mode == "compact":
                pool = max(140, usable - fixed_sum)
                for col_id, spec_width in stretch_cols:
                    assigned = max(120, int(round(pool * (spec_width / stretch_spec_sum))))
                    self.tree.column(col_id, width=assigned, minwidth=120, stretch=True)
                    total_assigned += assigned
            else:
                remaining = usable - fixed_sum
                for col_id, spec_width in stretch_cols:
                    min_w = 160 if col_id == "uraian" else 140
                    if remaining >= stretch_spec_sum:
                        assigned = max(spec_width, int(round(remaining * (spec_width / stretch_spec_sum))))
                    else:
                        assigned = max(min_w, int(round(max(0, remaining) * (spec_width / stretch_spec_sum))))
                    self.tree.column(col_id, width=assigned, minwidth=min_w, stretch=True)
                    total_assigned += assigned

        if total_assigned <= usable + 4:
            self.h_scroll.grid_remove()
        else:
            self.h_scroll.grid(row=1, column=0, sticky="ew", padx=(2, 0), pady=(0, 2))

        return mode

    def _on_tree_motion(self, event: Any) -> None:
        if self._tooltip_formatter is None:
            return
        try:
            region = self.tree.identify_region(event.x, event.y)
            iid = self.tree.identify_row(event.y)
        except tk.TclError:
            self._hide_tooltip()
            return

        if region not in ("cell", "tree") or not iid or iid not in self._iid_to_item:
            self._hide_tooltip()
            return

        if iid == self._tooltip_iid:
            return

        self._hide_tooltip()
        self._tooltip_iid = iid
        x_root = int(getattr(event, "x_root", 0) or 0)
        y_root = int(getattr(event, "y_root", 0) or 0)
        try:
            self._tooltip_after_id = self.after(
                350,
                lambda target_iid=iid, rx=x_root, ry=y_root: self._show_tooltip_for_iid(target_iid, rx, ry),
            )
        except tk.TclError:
            self._tooltip_after_id = None

    def _show_tooltip_for_iid(self, iid: str, x_root: int, y_root: int) -> None:
        self._tooltip_after_id = None
        if self._tooltip_formatter is None or iid != self._tooltip_iid:
            return
        item = self._iid_to_item.get(iid)
        if item is None:
            return
        try:
            if not self.winfo_exists():
                return
        except tk.TclError:
            return

        text = str(self._tooltip_formatter(item) or "").strip()
        if not text:
            return

        if self._tooltip_win is not None:
            try:
                self._tooltip_win.destroy()
            except tk.TclError:
                pass
            self._tooltip_win = None

        if self._is_dark:
            bg = "#0f172a"
            fg = "#f8fafc"
            border = "#334155"
        else:
            bg = "#ffffff"
            fg = "#0f172a"
            border = "#64748b"

        try:
            win = tk.Toplevel(self)
            win.wm_overrideredirect(True)
            win.wm_attributes("-topmost", True)
            win.configure(bg=border)

            label = tk.Label(
                win,
                text=text,
                bg=bg,
                fg=fg,
                justify="left",
                anchor="w",
                wraplength=360,
                padx=10,
                pady=7,
                font=("Segoe UI", 9),
            )
            label.pack(padx=1, pady=1)
            win.update_idletasks()

            tw = win.winfo_reqwidth()
            th = win.winfo_reqheight()
            sw = win.winfo_screenwidth()
            sh = win.winfo_screenheight()

            px = x_root + 14
            py = y_root + 18
            if px + tw > sw - 8:
                px = max(8, sw - tw - 8)
            if py + th > sh - 8:
                py = max(8, y_root - th - 12)

            win.wm_geometry(f"+{px}+{py}")
            self._tooltip_win = win
        except tk.TclError:
            self._tooltip_win = None

    def _hide_tooltip(self, _event: Any = None) -> None:
        if self._tooltip_after_id is not None:
            try:
                self.after_cancel(self._tooltip_after_id)
            except tk.TclError:
                pass
            self._tooltip_after_id = None
        self._tooltip_iid = None
        if self._tooltip_win is not None:
            try:
                self._tooltip_win.destroy()
            except tk.TclError:
                pass
            self._tooltip_win = None

    def _handle_tree_select(self, _event: Any) -> None:
        if self._suppress_select:
            return
        sel = self.tree.selection()
        if not sel:
            self._current_selected_iid = None
            return
        iid = sel[0]
        if iid == self._current_selected_iid:
            return
        self._current_selected_iid = iid
        item = self._iid_to_item.get(iid)
        if item is not None:
            self._on_select(item)
