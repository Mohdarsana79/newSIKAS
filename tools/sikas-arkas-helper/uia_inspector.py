"""Inspektor Accessibility Tree ARKAS 4 untuk kalibrasi selector & pemeliharaan versi."""

from __future__ import annotations

import argparse
import ctypes
import ctypes.wintypes
import json
import os
import time
from datetime import datetime
from pathlib import Path
from typing import Any

from config_loader import get_logs_dir
from selector_profile import load_bundled_profile

PROCESS_QUERY_LIMITED_INFORMATION = 0x1000
WM_GETOBJECT = 0x003D
OBJID_CLIENT = -4
SMTO_ABORTIFHUNG = 0x0002


def get_pid_for_hwnd(hwnd: int) -> int:
    """Mengambil PID proses dari HWND Windows via Win32 API."""
    if not hwnd:
        return 0
    try:
        pid = ctypes.wintypes.DWORD(0)
        ctypes.windll.user32.GetWindowThreadProcessId(ctypes.wintypes.HWND(hwnd), ctypes.byref(pid))
        return int(pid.value or 0)
    except Exception:
        return 0


def get_process_name_for_hwnd(hwnd: int) -> str:
    """Mengambil nama file proses (.exe) dari HWND Windows via Win32 API tanpa dependensi tambahan."""
    pid_val = get_pid_for_hwnd(hwnd)
    if not pid_val:
        return ""
    try:
        handle = ctypes.windll.kernel32.OpenProcess(PROCESS_QUERY_LIMITED_INFORMATION, False, pid_val)
        if not handle:
            return ""
        try:
            buf_len = ctypes.wintypes.DWORD(512)
            buf = ctypes.create_unicode_buffer(512)
            ok = ctypes.windll.kernel32.QueryFullProcessImageNameW(handle, 0, buf, ctypes.byref(buf_len))
            if ok and buf.value:
                return Path(buf.value).name
        finally:
            ctypes.windll.kernel32.CloseHandle(handle)
    except Exception:
        return ""
    return ""


def find_arkas_window_uia(profile: dict[str, Any]) -> Any | None:
    """
    Mencari jendela utama ARKAS 4 berdasarkan nama proses & judul.

    Secara eksplisit mengecualikan PID Helper sendiri dan proses/judul yang mengandung
    'sikas' atau 'helper' agar tidak pernah salah menargetkan jendela Helper sendiri.
    """
    import uiautomation as auto

    window_cfg = profile.get("window") or {}
    title_patterns = [str(t).lower() for t in (window_cfg.get("title_contains") or ["ARKAS"]) if str(t).strip()]
    proc_patterns = [
        str(p).lower() for p in (window_cfg.get("process_name_contains") or ["arkas_desktop", "arkas"]) if str(p).strip()
    ]
    exclude_patterns = [
        str(e).lower() for e in (window_cfg.get("exclude_process_contains") or ["sikas", "helper"]) if str(e).strip()
    ]
    my_pid = os.getpid()

    root = auto.GetRootControl()
    exact_proc_match: Any | None = None
    both_matches: list[Any] = []
    proc_only_matches: list[Any] = []
    title_only_matches: list[Any] = []

    for child in root.GetChildren():
        try:
            if child.ControlTypeName != "WindowControl":
                continue
            hwnd = int(child.NativeWindowHandle or 0)
            pid = get_pid_for_hwnd(hwnd)
            if pid and pid == my_pid:
                continue

            name = (child.Name or "").strip()
            name_lower = name.lower()
            proc_lower = get_process_name_for_hwnd(hwnd).lower()

            if any(ex in proc_lower for ex in exclude_patterns) or any(ex in name_lower for ex in exclude_patterns):
                continue

            if proc_lower == "arkas_desktop.exe":
                exact_proc_match = child
                break

            title_match = any(pat in name_lower for pat in title_patterns)
            proc_match = any(pat in proc_lower for pat in proc_patterns)

            if title_match and proc_match:
                both_matches.append(child)
            elif proc_match:
                proc_only_matches.append(child)
            elif title_match:
                title_only_matches.append(child)
        except Exception:
            continue

    if exact_proc_match is not None:
        return exact_proc_match
    if both_matches:
        return both_matches[0]
    if proc_only_matches:
        return proc_only_matches[0]
    if title_only_matches:
        return title_only_matches[0]
    return None


def ensure_chromium_accessibility_awake(window_control: Any, timeout_sec: float = 3.0) -> Any | None:
    """
    Membangunkan Chromium/Electron lazy accessibility tree pada ARKAS 4 (WM_GETOBJECT).

    Electron menonaktifkan exposure DOM UIA sampai klien aksesibilitas mengirim
    WM_GETOBJECT ke Chrome_RenderWidgetHostHWND.
    """
    try:
        doc = window_control.DocumentControl(AutomationId="RootWebArea")
        if doc.Exists(0.3, 0.1):
            try:
                if len(doc.GetChildren()) > 0:
                    return doc
            except Exception:
                pass
    except Exception:
        doc = None

    hwnd_win = int(getattr(window_control, "NativeWindowHandle", 0) or 0)
    hwnd_render = 0
    try:
        render_pane = window_control.PaneControl(ClassName="Chrome_RenderWidgetHostHWND")
        if render_pane.Exists(0.5, 0.1):
            hwnd_render = int(getattr(render_pane, "NativeWindowHandle", 0) or 0)
    except Exception:
        pass

    for target_hwnd in (hwnd_render, hwnd_win):
        if target_hwnd:
            try:
                ctypes.windll.user32.SendMessageTimeoutW(
                    target_hwnd,
                    WM_GETOBJECT,
                    0,
                    OBJID_CLIENT,
                    SMTO_ABORTIFHUNG,
                    1000,
                    None,
                )
            except Exception:
                pass

    deadline = time.monotonic() + max(0.2, timeout_sec)
    while time.monotonic() < deadline:
        try:
            doc = window_control.DocumentControl(AutomationId="RootWebArea")
            if doc.Exists(0.2, 0.1):
                children = doc.GetChildren()
                if children:
                    return doc
        except Exception:
            pass
        time.sleep(0.2)

    return doc


def _safe_rect(control: Any) -> dict[str, int] | None:
    try:
        rect = control.BoundingRectangle
        return {
            "left": int(rect.left),
            "top": int(rect.top),
            "right": int(rect.right),
            "bottom": int(rect.bottom),
            "width": int(rect.width()),
            "height": int(rect.height()),
        }
    except Exception:
        return None


def _safe_value_preview(control: Any, max_len: int = 80) -> str | None:
    try:
        vp = control.GetValuePattern()
        val = vp.Value
        if val:
            text = str(val).replace("\r", " ").replace("\n", " ").strip()
            return text[:max_len] if text else None
    except Exception:
        return None
    return None


def capture_tree_snapshot(
    window_control: Any,
    max_depth: int = 14,
    max_nodes: int = 2500,
) -> dict[str, Any]:
    """Merekam struktur Accessibility Tree dari jendela ARKAS secara aman ke dict JSON."""
    hwnd = int(getattr(window_control, "NativeWindowHandle", 0) or 0)
    nodes: list[dict[str, Any]] = []
    truncated = False

    stack: list[tuple[Any, int, str]] = [(window_control, 0, "0")]
    while stack:
        control, depth, path_id = stack.pop()
        if len(nodes) >= max_nodes:
            truncated = True
            break

        try:
            ctype = str(getattr(control, "ControlTypeName", "") or "")
            name = str(getattr(control, "Name", "") or "")
            auto_id = str(getattr(control, "AutomationId", "") or "")
            class_name = str(getattr(control, "ClassName", "") or "")
            is_enabled = bool(getattr(control, "IsEnabled", True))
            is_offscreen = bool(getattr(control, "IsOffscreen", False))
        except Exception:
            continue

        node: dict[str, Any] = {
            "path": path_id,
            "depth": depth,
            "control_type": ctype,
            "name": name,
            "automation_id": auto_id,
            "class_name": class_name,
            "is_enabled": is_enabled,
            "is_offscreen": is_offscreen,
            "rect": _safe_rect(control),
        }
        val_preview = _safe_value_preview(control)
        if val_preview is not None:
            node["value_preview"] = val_preview

        nodes.append(node)

        if depth >= max_depth:
            continue

        try:
            children = control.GetChildren()
        except Exception:
            children = []

        for idx in range(len(children) - 1, -1, -1):
            stack.append((children[idx], depth + 1, f"{path_id}.{idx}"))

    return {
        "captured_at": datetime.now().isoformat(timespec="seconds"),
        "window_title": str(getattr(window_control, "Name", "") or ""),
        "window_hwnd": hwnd,
        "process_name": get_process_name_for_hwnd(hwnd),
        "max_depth": max_depth,
        "max_nodes": max_nodes,
        "node_count": len(nodes),
        "truncated": truncated,
        "nodes": nodes,
    }


def save_snapshot_to_file(
    profile: dict[str, Any],
    output_path: Path | None = None,
    data_dir: Path | None = None,
    max_depth: int = 14,
    max_nodes: int = 2500,
) -> Path:
    """Mencari jendela ARKAS aktif, merekam snapshot UIA (aman di thread latar), dan menyimpannya ke JSON."""
    import uiautomation as auto

    with auto.UIAutomationInitializerInThread():
        window = find_arkas_window_uia(profile)
        if window is None:
            raise RuntimeError("Jendela ARKAS 4 tidak ditemukan. Pastikan aplikasi ARKAS 4.3.3 sedang terbuka.")

        ensure_chromium_accessibility_awake(window, timeout_sec=3.0)
        snapshot = capture_tree_snapshot(window, max_depth=max_depth, max_nodes=max_nodes)

    if output_path is not None:
        target = Path(output_path)
        target.parent.mkdir(parents=True, exist_ok=True)
    else:
        ts = datetime.now().strftime("%Y%m%d_%H%M%S")
        target = get_logs_dir(data_dir) / f"inspect_{ts}.json"

    target.write_text(json.dumps(snapshot, indent=2, ensure_ascii=False), encoding="utf-8")
    return target


def main() -> int:
    parser = argparse.ArgumentParser(description="Inspeksi Accessibility Tree jendela ARKAS 4.")
    parser.add_argument("--output", "-o", type=Path, default=None, help="Jalur file output JSON snapshot.")
    parser.add_argument("--max-depth", type=int, default=14, help="Kedalaman maksimum traversal UIA.")
    parser.add_argument("--max-nodes", type=int, default=2500, help="Jumlah maksimum node yang direkam.")
    parser.add_argument("--arkas-version", type=str, default="4.3.3", help="Versi profil selector.")
    args = parser.parse_args()

    profile = load_bundled_profile(arkas_version=args.arkas_version)
    saved = save_snapshot_to_file(
        profile=profile,
        output_path=args.output,
        max_depth=args.max_depth,
        max_nodes=args.max_nodes,
    )
    print(f"Snapshot UIA tersimpan: {saved}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
