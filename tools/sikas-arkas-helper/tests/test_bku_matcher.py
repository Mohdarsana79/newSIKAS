from bku_matcher import (
    build_bku_copy_payload,
    format_bku_date,
    format_bku_nominal,
    match_pajak_option,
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


def test_match_pajak_option() -> None:
    options = ["PPN (11%)", "PPh Pasal 21", "PPh Pasal 23", "Pajak Daerah (PB1)"]
    assert match_pajak_option("PPN", options).index == 0
    assert match_pajak_option("PPh 21", options).index == 1
    assert match_pajak_option("PPh 23", options).index == 2
    assert match_pajak_option("PB1", options).index == 3
    assert match_pajak_option("PPh 22", options).status == "not_found"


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
