"""Fungsi murni normalisasi & pencocokan dropdown RKAS ARKAS 4 tanpa menebak."""

from __future__ import annotations

import difflib
import re
from dataclasses import dataclass, field
from typing import Any, Literal

MONTH_ALIASES: dict[str, str] = {
    "jan": "januari",
    "januari": "januari",
    "feb": "februari",
    "februari": "februari",
    "mar": "maret",
    "maret": "maret",
    "apr": "april",
    "april": "april",
    "mei": "mei",
    "may": "mei",
    "jun": "juni",
    "juni": "juni",
    "jul": "juli",
    "juli": "juli",
    "agu": "agustus",
    "agt": "agustus",
    "ags": "agustus",
    "aug": "agustus",
    "agustus": "agustus",
    "sep": "september",
    "sept": "september",
    "september": "september",
    "okt": "oktober",
    "oct": "oktober",
    "oktober": "oktober",
    "nov": "november",
    "nop": "november",
    "november": "november",
    "des": "desember",
    "dec": "desember",
    "desember": "desember",
}

SATUAN_SYNONYM_GROUPS: list[tuple[str, ...]] = [
    ("ok", "orang/kegiatan", "o/k", "org/keg", "orang kegiatan"),
    ("ob", "orang/bulan", "o/b", "org/bln", "per bulan", "orang bulan"),
    ("oj", "orang/jam", "o/j", "org/jam", "orang jam"),
    ("oh", "orang/hari", "o/h", "org/hr", "org/hari", "orang hari"),
    ("jp", "jpl", "jam pelajaran", "jam/pelajaran", "ojp", "orang/jam pelajaran", "org/jam pelajaran", "orang/jam/pelajaran", "org/jam/pelajaran"),
    ("bh", "buah", "pcs"),
    ("lbr", "lembar"),
    ("btl", "botol"),
    ("pkt", "paket"),
    ("exp", "eks", "eksemplar", "exemplar"),
    ("dus", "dos"),
    ("kotak", "box", "boks"),
    ("ls", "lumpsum", "lump sum"),
    ("kl", "kali"),
    ("bln", "bulan"),
    ("thn", "tahun"),
    ("org", "orang"),
    ("keg", "kegiatan"),
    ("stel", "set"),
    ("ream", "rim"),
    ("pack", "pak"),
]

# Query pencarian terbaik di dropdown ARKAS 4.3.3 untuk tiap kode satuan singkat
SATUAN_SEARCH_HINTS: dict[str, list[str]] = {
    "ok": ["kegiatan", "orang / kegiatan"],
    "ob": ["orang / bulan", "bulan"],
    "oj": ["orang / jam", "jam"],
    "oh": ["orang / hari", "hari"],
    "jp": ["jam pelajaran", "orang / jam pelajaran", "jpl", "pelajaran"],
    "jam pelajaran": ["jam pelajaran", "orang / jam pelajaran", "jpl", "pelajaran"],
    "jpl": ["jpl", "jam pelajaran", "orang / jam pelajaran"],
    "orang/jam pelajaran": ["orang / jam pelajaran", "jam pelajaran"],
    "orang/hari": ["orang / hari", "hari"],
    "orang/kegiatan": ["orang / kegiatan", "kegiatan"],
    "orang/bulan": ["orang / bulan", "bulan"],
    "orang/jam": ["orang / jam", "jam"],
    "box": ["boks", "kotak"],
    "kotak": ["kotak", "boks"],
    "bh": ["buah"],
    "pcs": ["buah"],
    "lbr": ["lembar"],
    "btl": ["botol"],
    "pkt": ["paket"],
    "exp": ["eksemplar"],
    "eks": ["eksemplar"],
    "exemplar": ["eksemplar"],
    "dus": ["dos", "dus"],
    "ls": ["lumpsum"],
    "kl": ["kali"],
    "bln": ["bulan"],
    "thn": ["tahun"],
    "org": ["orang"],
    "keg": ["kegiatan"],
    "ream": ["rim"],
    "pack": ["pak"],
}


def normalize_satuan(text: str | None) -> str:
    norm = normalize_text(text)
    norm = re.sub(r"\s*/\s*", "/", norm)
    norm = re.sub(r"\b0rang\b", "orang", norm)
    return norm


def get_satuan_search_queries(target_satuan: str) -> list[str]:
    """Mengembalikan urutan kata kunci pencarian satuan (raw + sinonim ARKAS 4.3.3)."""
    raw = str(target_satuan or "").strip()
    norm = normalize_satuan(raw)
    queries: list[str] = []
    if raw:
        queries.append(raw)
    for hint in SATUAN_SEARCH_HINTS.get(norm, []):
        if normalize_satuan(hint) != norm and hint not in queries:
            queries.append(hint)
    return queries


def get_satuan_fallback_queries(target_satuan: str, already_tried: list[str] | None = None) -> list[str]:
    """
    Kata kunci fallback untuk mencari satuan terdekat di dropdown ARKAS 4.3.3 ketika
    pencarian eksak & sinonim tidak menemukan hasil. Diakhiri string kosong ('') untuk
    membaca seluruh opsi default ARKAS sebagai upaya terakhir.
    """
    norm = normalize_satuan(target_satuan)
    tried_norm = {normalize_satuan(q) for q in (already_tried or []) if str(q or "").strip()}
    filler = {"per", "di", "ke", "dan", "yang"}

    raw_tokens = re.findall(r"[a-z0-9]+", norm)
    tokens = [t for t in raw_tokens if t not in filler and (len(t) > 1 or len(raw_tokens) == 1)]

    candidates: list[str] = []
    # Kombinasi parsial untuk satuan 3+ kata (mis. 'orang / jam pelajaran' -> 'orang / jam')
    if len(tokens) >= 3:
        candidates.append(" / ".join(tokens[:2]))
        candidates.append(" / ".join(tokens[1:]))

    # Token tunggal (mis. 'jam pelajaran' -> 'jam', 'pelajaran')
    for tok in tokens:
        candidates.append(tok)

    result: list[str] = []
    seen: set[str] = set()
    for cand in candidates:
        c_norm = normalize_satuan(cand)
        if not c_norm or c_norm in tried_norm or c_norm in seen:
            continue
        seen.add(c_norm)
        result.append(cand)

    # Selalu akhiri dengan '' untuk membaca opsi default dropdown ARKAS bila semua token nihil
    result.append("")
    return result


def match_closest_satuan_option(target_satuan: str, options: list[str], min_score: float = 0.2) -> MatchResult:
    """
    Mencari satuan terdekat dari daftar opsi ARKAS berdasarkan kemiripan token & karakter.
    Selalu mendahulukan kecocokan eksak/sinonim melalui match_satuan_option().
    """
    exact_or_syn = match_satuan_option(target_satuan, options)
    if exact_or_syn.status == "exact":
        return exact_or_syn

    norm_target = normalize_satuan(target_satuan)
    if not norm_target or not options:
        return MatchResult(status="not_found")

    t_tokens = set(re.findall(r"[a-z0-9]+", norm_target))
    best_score = -1.0
    best_len = 10**9
    best_idx: int | None = None
    best_text: str | None = None

    for idx, opt in enumerate(options):
        parts = [p.strip() for p in str(opt).split(" | ") if p.strip()] or [str(opt).strip()]
        opt_best_score = -1.0
        opt_best_len = 10**9
        for part in parts:
            norm_cand = normalize_satuan(part)
            if not norm_cand:
                continue
            o_tokens = set(re.findall(r"[a-z0-9]+", norm_cand))
            inter = len(t_tokens & o_tokens)
            union = max(len(t_tokens | o_tokens), 1)
            token_overlap = inter / union
            token_recall = inter / max(len(t_tokens), 1)
            prefix_bonus = 0.15 if (norm_cand.startswith(norm_target) or norm_target.startswith(norm_cand)) else 0.0
            char_ratio = difflib.SequenceMatcher(None, norm_target, norm_cand).ratio()
            score = 0.45 * token_recall + 0.25 * token_overlap + 0.30 * char_ratio + prefix_bonus
            if score > opt_best_score or (score == opt_best_score and len(norm_cand) < opt_best_len):
                opt_best_score = score
                opt_best_len = len(norm_cand)

        if opt_best_score > best_score or (
            opt_best_score == best_score and opt_best_len < best_len
        ):
            best_score = opt_best_score
            best_len = opt_best_len
            best_idx = idx
            best_text = opt

    if best_idx is not None and best_text is not None and best_score >= min_score:
        return MatchResult(status="exact", index=best_idx, matched_text=best_text, candidates=[best_text])
    return MatchResult(status="not_found")


def _satuan_group_index(norm_satuan: str) -> int | None:
    for idx, group in enumerate(SATUAN_SYNONYM_GROUPS):
        if norm_satuan in group:
            return idx
    return None


def match_satuan_option(target_satuan: str, options: list[str]) -> MatchResult:
    """Mencocokkan opsi dropdown Satuan ARKAS 4.3.3 dengan dukungan sinonim standar SIKAS."""
    norm_target = normalize_satuan(target_satuan)
    if not norm_target:
        return MatchResult(status="not_found")

    exact_matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        cols = [normalize_satuan(part) for part in str(opt).split(" | ")]
        if normalize_satuan(opt) == norm_target or norm_target in cols:
            exact_matches.append((idx, opt))

    if len(exact_matches) == 1:
        idx, text = exact_matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
    if len(exact_matches) > 1:
        return MatchResult(status="ambiguous", candidates=[t for _, t in exact_matches])

    target_group = _satuan_group_index(norm_target)
    if target_group is None:
        return MatchResult(status="not_found")

    syn_matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        cols = [normalize_satuan(part) for part in str(opt).split(" | ")]
        if any(_satuan_group_index(c) == target_group for c in cols):
            syn_matches.append((idx, opt))

    if len(syn_matches) == 1:
        idx, text = syn_matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
    if len(syn_matches) > 1:
        return MatchResult(status="ambiguous", candidates=[t for _, t in syn_matches])

    return MatchResult(status="not_found")


@dataclass(frozen=True)
class MatchResult:
    status: Literal["exact", "ambiguous", "not_found"]
    index: int | None = None
    matched_text: str | None = None
    candidates: list[str] = field(default_factory=list)


def normalize_text(text: str | None) -> str:
    if not text:
        return ""
    collapsed = re.sub(r"\s+", " ", str(text).strip())
    return collapsed.lower()


def normalize_code(code: str | None) -> str:
    if not code:
        return ""
    return re.sub(r"\s+", "", str(code).strip()).rstrip(".").lower()


def _extract_leading_code(option_text: str) -> str:
    """Mengambil token kode di awal opsi dropdown (sebelum spasi, '-', '|', atau ':')."""
    raw = str(option_text).strip()
    if not raw:
        return ""
    match = re.match(r"^([0-9]+(?:\.[0-9]+)*\.?)(?=\s|$|[-–—|:])", raw)
    if match:
        return normalize_code(match.group(1))
    return ""


def match_code_option(target_code: str, options: list[str]) -> MatchResult:
    """Mencocokkan kode kegiatan / rekening secara eksak (anti-partial match seperti 03.03.1 vs 03.03.10)."""
    norm_target = normalize_code(target_code)
    if not norm_target:
        return MatchResult(status="not_found")

    exact_matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        leading = _extract_leading_code(opt)
        if leading and leading == norm_target:
            exact_matches.append((idx, opt))
            continue

        # Fallback: cocokkan token kode utuh bila opsi menaruh kode setelah teks pembuka
        pattern = r"(?<![0-9.])" + re.escape(norm_target) + r"\.?(?![0-9.])"
        if re.search(pattern, str(opt).lower()):
            exact_matches.append((idx, opt))

    if len(exact_matches) == 1:
        idx, text = exact_matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
    if len(exact_matches) > 1:
        return MatchResult(
            status="ambiguous",
            candidates=[text for _, text in exact_matches],
        )
    return MatchResult(status="not_found")


def _strip_option_suffix(option_text: str) -> str:
    """Mengambil teks uraian utama bila dropdown menampilkan format 'Nama Barang | Rp 55.000'."""
    text = str(option_text).strip()
    for sep in (" | ", " — "):
        if sep in text:
            return text.split(sep, 1)[0].strip()
    return text


def extract_ptk_name_and_id(text: str | None) -> tuple[str, str | None]:
    """
    Memisahkan format PTK 'NAMA (NUPTK)' menjadi ('NAMA', 'NUPTK').
    Hanya memotong tanda kurung berisi angka 8-20 digit (NUPTK/NIP/NIK) agar label seperti
    '(Edisi Revisi)' atau '(Lakban)' tetap utuh.
    """
    raw = str(text or "").strip()
    if not raw:
        return ("", None)
    match = re.match(r"^(.+?)\s*\(\s*(\d{8,20})\s*\)$", raw)
    if match:
        return (match.group(1).strip(), match.group(2).strip())
    return (raw, None)


def match_uraian_option(
    target_uraian: str,
    options: list[str],
    id_barang_arkas: str | None = None,
) -> MatchResult:
    """
    Mencocokkan uraian barang/PTK ARKAS secara eksak.

    Prioritas 1: Jika id_barang_arkas tersedia dan cocok eksak di kolom kode opsi dropdown
                 (format ARKAS 4.3.3: '1.1.12.01.01.0012.00175-1-510201010012 | Bahan Lainnya-...').
    Prioritas 2: Pencocokan eksak berbasis teks uraian ternormalisasi.
    Prioritas 3: Fallback PTK 'NAMA (NUPTK)' -> cocokkan eksak 'NAMA' (disambiguasi NUPTK bila >1).
    Tidak pernah memilih tebakan terdekat: jika >1 kandidat sama persis kembalikan 'ambiguous',
    jika 0 kandidat kembalikan 'not_found'.
    """
    norm_target = normalize_text(target_uraian)
    norm_id = normalize_text(id_barang_arkas) if id_barang_arkas else ""

    if not norm_target and not norm_id:
        return MatchResult(status="not_found")

    # 1. Kecocokan eksak berdasarkan id_barang_arkas (kolom kode barang di dropdown ARKAS 4.3.3)
    if norm_id:
        id_matches: list[tuple[int, str]] = []
        for idx, opt in enumerate(options):
            opt_norm = normalize_text(opt)
            col0_norm = normalize_text(_strip_option_suffix(opt))
            if col0_norm == norm_id or opt_norm.startswith(norm_id + " ") or opt_norm.startswith(norm_id + "|"):
                id_matches.append((idx, opt))
        if len(id_matches) == 1:
            idx, text = id_matches[0]
            return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
        if len(id_matches) > 1:
            return MatchResult(status="ambiguous", candidates=[t for _, t in id_matches])

    if not norm_target:
        return MatchResult(status="not_found")

    # 2. Kecocokan eksak berdasarkan teks uraian (seluruh teks maupun tiap kolom dipisah ' | ')
    exact_matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        norm_full = normalize_text(opt)
        norm_main = normalize_text(_strip_option_suffix(opt))
        cols = [normalize_text(part) for part in str(opt).split(" | ")]
        if norm_full == norm_target or norm_main == norm_target or norm_target in cols:
            exact_matches.append((idx, opt))

    if len(exact_matches) == 1:
        idx, text = exact_matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])

    if len(exact_matches) > 1:
        if norm_id:
            by_id = [(i, t) for i, t in exact_matches if norm_id in normalize_text(t)]
            if len(by_id) == 1:
                idx, text = by_id[0]
                return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
        return MatchResult(
            status="ambiguous",
            candidates=[text for _, text in exact_matches],
        )

    # 3. Fallback PTK 'NAMA (NUPTK)' -> di dropdown ARKAS 4.3.3 sering tampil 'NAMA' saja
    ptk_name, ptk_id = extract_ptk_name_and_id(target_uraian)
    if ptk_id:
        norm_ptk = normalize_text(ptk_name)
        ptk_matches: list[tuple[int, str]] = []
        for idx, opt in enumerate(options):
            norm_full = normalize_text(opt)
            norm_main = normalize_text(_strip_option_suffix(opt))
            cols = [normalize_text(part) for part in str(opt).split(" | ")]
            if norm_full == norm_ptk or norm_main == norm_ptk or norm_ptk in cols:
                ptk_matches.append((idx, opt))

        if len(ptk_matches) == 1:
            idx, text = ptk_matches[0]
            return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])

        if len(ptk_matches) > 1:
            by_ptk_id = [(i, t) for i, t in ptk_matches if ptk_id in normalize_text(t)]
            if len(by_ptk_id) == 1:
                idx, text = by_ptk_id[0]
                return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
            return MatchResult(
                status="ambiguous",
                candidates=[text for _, text in ptk_matches],
            )

    return MatchResult(status="not_found")


def match_month_option(target_bulan: str, options: list[str]) -> MatchResult:
    """Mencocokkan nama bulan Januari–Desember secara case-insensitive."""
    key = normalize_text(target_bulan)
    canonical = MONTH_ALIASES.get(key, key)
    if not canonical:
        return MatchResult(status="not_found")

    matches: list[tuple[int, str]] = []
    for idx, opt in enumerate(options):
        opt_norm = normalize_text(opt)
        opt_canon = MONTH_ALIASES.get(opt_norm, opt_norm)
        if opt_canon == canonical:
            matches.append((idx, opt))

    if len(matches) == 1:
        idx, text = matches[0]
        return MatchResult(status="exact", index=idx, matched_text=text, candidates=[text])
    if len(matches) > 1:
        return MatchResult(status="ambiguous", candidates=[text for _, text in matches])
    return MatchResult(status="not_found")


def format_harga_input(harga: float | int | str | None) -> str:
    """Memformat nominal harga satuan menjadi string angka bersih tanpa '.0' atau simbol 'Rp'."""
    if harga is None or str(harga).strip() == "":
        return "0"
    try:
        numeric = float(harga)
    except (TypeError, ValueError):
        return re.sub(r"[^0-9]", "", str(harga)) or "0"
    if numeric.is_integer():
        return str(int(numeric))
    return f"{numeric:.2f}".rstrip("0").rstrip(".")


def is_forbidden_button(label: str | None, forbidden_labels: list[str]) -> bool:
    """Memeriksa secara case-insensitive apakah sebuah tombol termasuk tombol terlarang."""
    norm_label = normalize_text(label)
    if not norm_label:
        return False
    for forbidden in forbidden_labels:
        norm_forbidden = normalize_text(forbidden)
        if norm_forbidden and (norm_label == norm_forbidden or norm_forbidden in norm_label):
            return True
    return False


def compute_changed_fields(before: dict[str, Any] | None, after: dict[str, Any] | None) -> list[str]:
    """Menentukan field RKAS mana yang berubah antara snapshot 'before' dan 'after' pada mode update."""
    if not isinstance(after, dict):
        return []
    if not isinstance(before, dict):
        return ["kegiatan", "rekening", "uraian", "harga_satuan", "bulan"]

    changed: list[str] = []

    if normalize_code(before.get("kode_kegiatan")) != normalize_code(after.get("kode_kegiatan")):
        changed.append("kegiatan")

    if normalize_code(before.get("kode_rekening")) != normalize_code(after.get("kode_rekening")):
        changed.append("rekening")

    before_uraian = before.get("uraian_arkas") or before.get("uraian") or ""
    after_uraian = after.get("uraian_arkas") or after.get("uraian") or ""
    if normalize_text(before_uraian) != normalize_text(after_uraian):
        changed.append("uraian")

    try:
        harga_changed = abs(float(before.get("harga_satuan") or 0) - float(after.get("harga_satuan") or 0)) >= 0.01
    except (TypeError, ValueError):
        harga_changed = True
    if harga_changed:
        changed.append("harga_satuan")

    bulan_changed = (
        normalize_text(before.get("bulan")) != normalize_text(after.get("bulan"))
        or int(before.get("jumlah") or 0) != int(after.get("jumlah") or 0)
        or normalize_text(before.get("satuan")) != normalize_text(after.get("satuan"))
    )
    if bulan_changed:
        changed.append("bulan")

    return changed
