"""Fungsi murni normalisasi, pemformatan & pencocokan data BKU / Penatausahaan ARKAS 4."""

from __future__ import annotations

import re
from typing import Any, Literal

from matcher import MatchResult, extract_ptk_name_and_id, normalize_text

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

PAJAK_ALIASES: dict[str, tuple[str, ...]] = {
    "ppn": ("ppn", "pajak pertambahan nilai"),
    "pph21": ("pph 21", "pph21", "pph pasal 21"),
    "pph22": ("pph 22", "pph22", "pph pasal 22"),
    "pph23": ("pph 23", "pph23", "pph pasal 23"),
    "pph4": ("pph 4", "pph4", "pph 4(2)", "pph final", "pph pasal 4"),
    "pb1": ("pb1", "pb 1", "pajak daerah", "pajak restoran", "pajak makan minum"),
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


def _canonical_pajak_key(text: str | None) -> str | None:
    norm = normalize_text(text)
    if not norm:
        return None
    compact = re.sub(r"\s+", "", norm)
    for key, aliases in PAJAK_ALIASES.items():
        for alias in aliases:
            alias_norm = normalize_text(alias)
            if alias_norm in norm or re.sub(r"\s+", "", alias_norm) in compact:
                return key
    return None


def match_pajak_option(target_pajak: str | None, options: list[str]) -> MatchResult:
    """Mencocokkan jenis pajak SIKAS (PPN, PPh 21/22/23/4(2), PB1) terhadap opsi dropdown ARKAS."""
    norm_target = normalize_text(target_pajak)
    if not norm_target or not options:
        return MatchResult(status="not_found")

    exact_matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        if normalize_text(opt) == norm_target:
            exact_matches.append((idx, opt))
    if len(exact_matches) == 1:
        idx, text = exact_matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
    if len(exact_matches) > 1:
        return MatchResult(status="ambiguous", candidates=[t for _, t in exact_matches])

    target_key = _canonical_pajak_key(target_pajak)
    if not target_key:
        return MatchResult(status="not_found")

    alias_matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        if _canonical_pajak_key(opt) == target_key:
            alias_matches.append((idx, opt))

    if len(alias_matches) == 1:
        idx, text = alias_matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
    if len(alias_matches) > 1:
        return MatchResult(status="ambiguous", candidates=[t for _, t in alias_matches])
    return MatchResult(status="not_found")


def build_bku_copy_payload(item: dict[str, Any]) -> dict[str, str]:
    """Membangun nilai ringkas siap-salin ke clipboard untuk kartu Belanja maupun Non-Belanja."""
    raw_uraian = str(item.get("uraian_arkas") or item.get("uraian") or "").strip()
    ptk_name, ptk_id = extract_ptk_name_and_id(raw_uraian)
    clean_uraian = ptk_name if (ptk_id and ptk_name) else raw_uraian

    return {
        "uraian": clean_uraian,
        "toko": str(item.get("nama_toko") or item.get("nama_penerima_pembayaran") or "").strip(),
        "nominal": format_bku_nominal(item.get("nominal")),
        "tanggal": format_bku_date(item.get("tanggal")),
        "ntpn": str(item.get("ntpn") or "").strip(),
        "nomor_nota": str(item.get("nomor_nota") or item.get("id_transaksi") or "").strip(),
    }
