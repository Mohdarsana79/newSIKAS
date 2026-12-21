from bku_matcher import (
    build_bku_copy_payload,
    format_bku_date,
    format_bku_nominal,
    format_rupiah_plain,
    group_bku_items_by_kegiatan_rekening,
    normalize_jenis_transaksi,
    normalize_npwp,
    parse_iso_date_parts,
)


def test_date_helpers() -> None:
    assert format_bku_date("2026-12-07") == "07/12/2026"
    assert parse_iso_date_parts("2026-06-10") == (10, "Juni", 2026)
    assert parse_iso_date_parts("invalid") is None


def test_npwp_jenis_and_nominal_helpers() -> None:
    assert normalize_npwp("01.234.567.8-901.000") == "012345678901000"
    assert normalize_jenis_transaksi("non-tunai") == "non_tunai"
    assert normalize_jenis_transaksi("Non Tunai") == "non_tunai"
    assert normalize_jenis_transaksi("tunai") == "tunai"
    assert format_bku_nominal(150000.0) == "150000"
    assert format_bku_nominal("25000.50") == "25000.5"
    assert format_rupiah_plain(1600) == "1.600"
    assert format_rupiah_plain(1250000.0) == "1.250.000"


def test_group_bku_items_by_kegiatan_rekening() -> None:
    items = [
        {"uraian": "Kertas HVS", "kode_kegiatan": "03.03.01.", "kode_rekening": "5.1.02.01.01.0024"},
        {"uraian": "Spidol", "kode_kegiatan": "03.03.01", "kode_rekening": "5.1.02.01.01.0024"},
        {"uraian": "Konsumsi", "kode_kegiatan": "04.06.02.", "kode_rekening": "5.1.02.01.01.0055"},
    ]
    groups = group_bku_items_by_kegiatan_rekening(items)
    assert len(groups) == 2
    assert len(groups[0]["items"]) == 2
    assert groups[0]["kode_kegiatan"] == "03.03.01."
    assert len(groups[1]["items"]) == 1
    assert groups[1]["kode_rekening"] == "5.1.02.01.01.0055"


def test_build_bku_copy_payload_strips_ptk_nuptk() -> None:
    payload = build_bku_copy_payload(
        {
            "uraian_arkas": "SELPIANTI (1137778679230193)",
            "nama_toko": "SELPIANTI",
            "nominal": 360000.0,
            "tanggal": "2026-01-31",
            "ntpn": "ABC123",
            "nomor_nota": "BNU-01",
        }
    )
    assert payload["uraian"] == "SELPIANTI"
    assert payload["nominal"] == "360000"
    assert payload["tanggal"] == "31/01/2026"
    assert payload["ntpn"] == "ABC123"
