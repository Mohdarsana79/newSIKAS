from matcher import (
    compute_changed_fields,
    extract_ptk_name_and_id,
    format_harga_input,
    get_satuan_fallback_queries,
    get_satuan_search_queries,
    is_forbidden_button,
    match_closest_satuan_option,
    match_code_option,
    match_month_option,
    match_satuan_option,
    match_uraian_option,
)


def test_match_code_option_exact_and_no_partial_collision() -> None:
    options = [
        "03.03.10. - Kegiatan Sepuluh",
        "03.03.01. - Penyusunan Kurikulum",
        "03.03.11. - Kegiatan Sebelas",
    ]
    res = match_code_option("03.03.01", options)
    assert res.status == "exact"
    assert res.index == 1

    res_partial = match_code_option("03.03.1", options)
    assert res_partial.status == "not_found"


def test_match_code_option_handles_rekening_and_trailing_dot() -> None:
    options = [
        "5.1.02.01.01.0024 - Belanja ATK",
        "5.1.02.01.01.0025 - Belanja Kertas",
    ]
    res = match_code_option("5.1.02.01.01.0024.", options)
    assert res.status == "exact"
    assert res.index == 0


def test_match_uraian_option_exact_ambiguous_and_not_found() -> None:
    # Exact
    res = match_uraian_option("Kertas HVS A4 70 gram", ["Kertas HVS A4 70 gram | Rp 55.000", "Spidol Hitam"])
    assert res.status == "exact"
    assert res.index == 0

    # Ambiguous without matching ID
    dup_options = [
        "Kertas HVS A4 70 gram | ID: 1001",
        "Kertas HVS A4 70 gram | ID: 1002",
    ]
    assert match_uraian_option("Kertas HVS A4 70 gram", dup_options).status == "ambiguous"

    # Disambiguated with id_barang_arkas
    res_id = match_uraian_option("Kertas HVS A4 70 gram", dup_options, id_barang_arkas="1002")
    assert res_id.status == "exact"
    assert res_id.index == 1

    # Not found (never guesses closest)
    assert match_uraian_option("Kertas HVS A4 80 gram", ["Kertas HVS A4 70 gram"]).status == "not_found"

    # Format ARKAS 4.3.3: 'kode_barang | uraian'
    arkas_rows = [
        "1.1.12.01.01.0012.00174-1-510201010012 | Bahan Lainnya-",
        "1.1.12.01.01.0012.00175-1-510201010012 | Bahan Lainnya-",
    ]
    res_arkas_id = match_uraian_option(
        "Bahan Lainnya-Bahan Lainnya",
        arkas_rows,
        id_barang_arkas="1.1.12.01.01.0012.00175-1-510201010012",
    )
    assert res_arkas_id.status == "exact"
    assert res_arkas_id.index == 1


def test_match_month_option() -> None:
    options = ["Januari", "Februari", "Maret", "Agustus", "Desember"]
    assert match_month_option("jan", options).index == 0
    assert match_month_option("AGUSTUS", options).index == 3
    assert match_month_option("des", options).index == 4
    assert match_month_option("unknown", options).status == "not_found"


def test_format_harga_input() -> None:
    assert format_harga_input(55000.0) == "55000"
    assert format_harga_input("75000.00") == "75000"
    assert format_harga_input(12500.5) == "12500.5"
    assert format_harga_input(None) == "0"


def test_is_forbidden_button() -> None:
    forbidden = ["Simpan", "Masukkan ke Anggaran", "Hapus", "Ya, Hapus"]
    assert is_forbidden_button("Simpan", forbidden) is True
    assert is_forbidden_button("simpan data", forbidden) is True
    assert is_forbidden_button("Masukkan ke Anggaran", forbidden) is True
    assert is_forbidden_button("Ya, Hapus", forbidden) is True
    assert is_forbidden_button("+ Tambah Bulan", forbidden) is False


def test_compute_changed_fields() -> None:
    before = {
        "kode_kegiatan": "03.03.01",
        "kode_rekening": "5.1.02.01.01.0024",
        "uraian": "Kertas HVS",
        "harga_satuan": 50000,
        "bulan": "Januari",
        "jumlah": 2,
        "satuan": "Rim",
    }
    after = {
        **before,
        "harga_satuan": 55000,
        "jumlah": 4,
    }
    assert compute_changed_fields(before, after) == ["harga_satuan", "bulan"]


def test_match_satuan_option_with_synonyms() -> None:
    assert match_satuan_option("OK", ["kegiatan", "orang / kegiatan"]).index == 1
    assert match_satuan_option("OK", ["boks", "dokumen"]).status == "not_found"
    assert match_satuan_option("OB", ["bulan", "orang / bulan"]).index == 1
    assert match_satuan_option("kali", ["Kali", "Buah"]).index == 0
    assert "kegiatan" in get_satuan_search_queries("OK")
    assert match_satuan_option("Jam pelajaran", ["orang / jam pelajaran", "hari"]).index == 0
    assert "orang / jam pelajaran" in get_satuan_search_queries("Jam pelajaran")
    assert match_satuan_option("0rang / hari", ["orang / hari", "bulan"]).index == 0
    assert match_satuan_option("box", ["boks", "rim"]).index == 0
    assert match_satuan_option("Jam pelajaran", ["jpl", "bulan"]).index == 0


def test_satuan_fallback_queries_and_closest_match() -> None:
    tried = get_satuan_search_queries("Jam pelajaran")
    fb = get_satuan_fallback_queries("Jam pelajaran", already_tried=tried)
    assert "jam" in fb
    assert fb[-1] == ""

    assert match_closest_satuan_option("Jam pelajaran", ["bulan", "hari", "jam", "orang / kegiatan"]).index == 2
    assert match_closest_satuan_option("Jam pelajaran", ["bulan", "orang / jam", "paket"]).index == 1
    assert match_closest_satuan_option("Jam pelajaran", ["buah", "rim", "sak"], min_score=0.25).status == "not_found"


def test_extract_ptk_name_and_id_and_match_uraian() -> None:
    assert extract_ptk_name_and_id("SELPIANTI (1137778679230193)") == ("SELPIANTI", "1137778679230193")
    assert extract_ptk_name_and_id("Panduan Guru IPA (Edisi Revisi)") == ("Panduan Guru IPA (Edisi Revisi)", None)
    assert extract_ptk_name_and_id("Amplop Putih (Pakai Lem)") == ("Amplop Putih (Pakai Lem)", None)

    res_ptk = match_uraian_option("SELPIANTI (1137778679230193)", ["SELPIANTI", "BUDI"])
    assert res_ptk.status == "exact"
    assert res_ptk.index == 0

    res_dup = match_uraian_option("AHMAD (1111111111111111)", ["AHMAD", "AHMAD"])
    assert res_dup.status == "ambiguous"

    res_disambig = match_uraian_option(
        "AHMAD (1111111111111111)",
        ["AHMAD | 1111111111111111", "AHMAD | 2222222222222222"],
    )
    assert res_disambig.status == "exact"
    assert res_disambig.index == 0
