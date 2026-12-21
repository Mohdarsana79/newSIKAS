"""Fungsi murni normalisasi, pemformatan & pengelompokan data BKU / Penatausahaan ARKAS 4."""

from __future__ import annotations

import re
from typing import Any, Literal

from matcher import extract_ptk_name_and_id, normalize_text

MONTH_ID_NAMES = {
    1: "Januari",
    2: "Februari",
    3: "Maret",
    4: "April",
    5: "Mei",
    6: "Juni",
    7: "Juli",
    8: "Agustus",
    9: "September",
    10: "Oktober",
    11: "November",
    12: "Desember",
}


def parse_iso_date_parts(iso_date: str | None) -> tuple[int, str, int] | None:
    """Mengubah 'YYYY-MM-DD' menjadi (day, month_name_id, year)."""
    raw = str(iso_date or "").strip()
    match = re.match(r"^(\d{4})-(\d{1,2})-(\d{1,2})", raw)
    if not match:
        return None
    year, month, day = int(match.group(1)), int(match.group(2)), int(match.group(3))
    month_name = MONTH_ID_NAMES.get(month)
    if not month_name or not (1 <= day <= 31):
        return None
    return (day, month_name, year)


def format_bku_date(iso_date: str | None) -> str:
    """Mengubah 'YYYY-MM-DD' menjadi 'DD/MM/YYYY' untuk input tanggal form BKU ARKAS."""
    raw = str(iso_date or "").strip()
    match = re.match(r"^(\d{4})-(\d{1,2})-(\d{1,2})", raw)
    if not match:
        return raw
    year, month, day = int(match.group(1)), int(match.group(2)), int(match.group(3))
    return f"{day:02d}/{month:02d}/{year:04d}"


def normalize_npwp(npwp: str | None) -> str:
    """Membersihkan NPWP menjadi digit saja (maks. 16 digit)."""
    digits = re.sub(r"\D+", "", str(npwp or ""))
    return digits[:16]


def normalize_jenis_transaksi(jenis: str | None) -> Literal["tunai", "non_tunai"]:
    norm = normalize_text(jenis).replace("-", " ").replace("_", " ")
    if "non" in norm:
        return "non_tunai"
    return "tunai"


def format_bku_nominal(value: float | int | str | None) -> str:
    """Memformat nominal transaksi/pajak menjadi string angka bersih tanpa 'Rp'."""
    if value is None or str(value).strip() == "":
        return "0"
    try:
        numeric = float(value)
    except (TypeError, ValueError):
        return re.sub(r"[^0-9]", "", str(value)) or "0"
    if numeric.is_integer():
        return str(int(numeric))
    return f"{numeric:.2f}".rstrip("0").rstrip(".")


def format_rupiah_plain(value: float | int | str | None) -> str:
    """Memformat nominal menjadi angka dengan pemisah ribuan titik (mis. 1.600) untuk pencocokan teks ARKAS."""
    try:
        num = int(round(float(value or 0)))
    except (TypeError, ValueError):
        return ""
    return f"{num:,}".replace(",", ".")


def group_bku_items_by_kegiatan_rekening(
    items: list[dict[str, Any]],
    fallback_keg: str = "",
    fallback_rek: str = "",
) -> list[dict[str, Any]]:
    """
    Mengelompokkan rincian item BKU berdasarkan pasangan (kode_kegiatan, kode_rekening)
    sambil mempertahankan urutan kemunculan pertama agar sesuai dengan slot kegiatanList.{keg_index} di ARKAS 4.3.3.
    """
    fkeg = str(fallback_keg or "").strip()
    frek = str(fallback_rek or "").strip()
    if not items:
        if fkeg or frek:
            return [{"kode_kegiatan": fkeg, "kode_rekening": frek, "items": []}]
        return []

    groups: list[dict[str, Any]] = []
    index_map: dict[tuple[str, str], int] = {}
    for detail in items:
        keg = str(detail.get("kode_kegiatan") or fkeg).strip()
        rek = str(detail.get("kode_rekening") or frek).strip()
        key = (keg.rstrip(".").lower(), rek.rstrip(".").lower())
        if key not in index_map:
            index_map[key] = len(groups)
            groups.append({"kode_kegiatan": keg, "kode_rekening": rek, "items": []})
        groups[index_map[key]]["items"].append(detail)
    return groups


def build_bku_copy_payload(tx: dict[str, Any]) -> dict[str, str]:
    """Menyusun teks salin cepat untuk transaksi kas/pajak non-belanja & fallback manual."""
    uraian_raw = str(tx.get("uraian_arkas") or tx.get("uraian") or tx.get("nama_toko") or "").strip()
    ptk_name, _ptk_id = extract_ptk_name_and_id(uraian_raw)
    uraian_clean = ptk_name if _ptk_id else uraian_raw
    return {
        "uraian": uraian_clean,
        "nominal": format_bku_nominal(tx.get("nominal", tx.get("dibelanjakan", 0))),
        "tanggal": format_bku_date(tx.get("tanggal")),
        "ntpn": str(tx.get("ntpn") or "").strip(),
        "nomor_nota": str(tx.get("nomor_nota") or tx.get("id_transaksi") or "").strip(),
    }
