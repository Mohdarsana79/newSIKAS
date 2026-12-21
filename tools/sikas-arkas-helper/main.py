"""Entry point aplikasi SIKAS -> ARKAS 4 Auto-Fill Helper."""

from __future__ import annotations

import ctypes
import logging
from logging.handlers import RotatingFileHandler

from config_loader import get_logs_dir
from ui_app import HelperApp


def _setup_logging() -> None:
    log_file = get_logs_dir() / "helper.log"
    handler = RotatingFileHandler(
        log_file,
        maxBytes=1_000_000,
        backupCount=3,
        encoding="utf-8",
    )
    formatter = logging.Formatter("%(asctime)s [%(levelname)s] %(name)s: %(message)s")
    handler.setFormatter(formatter)

    root = logging.getLogger("sikas_arkas_helper")
    root.setLevel(logging.INFO)
    if not root.handlers:
        root.addHandler(handler)


def _enable_dpi_awareness() -> None:
    try:
        ctypes.windll.shcore.SetProcessDpiAwareness(1)
    except Exception:
        try:
            ctypes.windll.user32.SetProcessDPIAware()
        except Exception:
            pass


def main() -> int:
    _enable_dpi_awareness()
    _setup_logging()
    app = HelperApp()
    app.mainloop()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
