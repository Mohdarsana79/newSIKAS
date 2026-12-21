import sys
from pathlib import Path

HELPER_DIR = Path(__file__).resolve().parent.parent
if str(HELPER_DIR) not in sys.path:
    sys.path.insert(0, str(HELPER_DIR))
