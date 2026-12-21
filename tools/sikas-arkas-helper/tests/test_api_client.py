from unittest.mock import MagicMock

import pytest
import requests

from api_client import ApiError, SikasApiClient, exchange_pairing_code


def _make_response(status_code: int, json_data: dict | None = None, headers: dict | None = None) -> MagicMock:
    resp = MagicMock()
    resp.status_code = status_code
    resp.headers = headers or {}
    if json_data is None:
        resp.json.side_effect = ValueError("not json")
    else:
        resp.json.return_value = json_data
    return resp


def test_client_sends_auth_headers_and_returns_json() -> None:
    session = MagicMock()
    session.request.return_value = _make_response(200, {"status": "ok"})

    client = SikasApiClient("https://sikas.test/", "tok64", "123456", device_name="PC-TEST", session=session)
    data = client.ping()

    assert data == {"status": "ok"}
    kwargs = session.request.call_args.kwargs
    assert kwargs["url"] == "https://sikas.test/arkas-agent/ping"
    assert kwargs["headers"]["X-Arkas-Sync-Token"] == "tok64"
    assert kwargs["headers"]["X-Arkas-Sync-Pin"] == "123456"
    assert kwargs["headers"]["Accept"] == "application/json"


def test_client_handles_401_422_429_500() -> None:
    session = MagicMock()
    client = SikasApiClient("https://sikas.test", "tok", "1234", session=session)

    session.request.return_value = _make_response(401, {"message": "PIN salah"})
    with pytest.raises(ApiError) as exc401:
        client.get_options()
    assert exc401.value.status_code == 401
    assert "PIN salah" in exc401.value.message

    session.request.return_value = _make_response(422, {"errors": {"mode": ["Mode tidak valid."]}})
    with pytest.raises(ApiError) as exc422:
        client.get_queue("silpa", 1, "perubahan")
    assert exc422.value.status_code == 422
    assert "Mode tidak valid" in exc422.value.message

    session.request.return_value = _make_response(429, {"message": "Terkunci", "retry_after": 120})
    with pytest.raises(ApiError) as exc429:
        client.ping()
    assert exc429.value.status_code == 429
    assert exc429.value.retry_after == 120

    session.request.return_value = _make_response(500, {})
    with pytest.raises(ApiError) as exc500:
        client.get_options()
    assert exc500.value.status_code == 500


def test_client_handles_connection_error() -> None:
    session = MagicMock()
    session.request.side_effect = requests.exceptions.ConnectionError("refused")

    client = SikasApiClient("http://127.0.0.1:8000", "tok", "1234", session=session)
    with pytest.raises(ApiError) as exc:
        client.ping()
    assert "Tidak dapat terhubung" in exc.value.message


def test_client_bku_endpoints() -> None:
    session = MagicMock()
    session.request.return_value = _make_response(200, {"status": "ok"})
    client = SikasApiClient("https://sikas.test", "tok64", "123456", device_name="PC-BKU", session=session)

    client.get_bku_options()
    assert session.request.call_args.kwargs["url"] == "https://sikas.test/arkas-agent/bku/options"

    client.get_bku_queue("reguler", 3, 6)
    kwargs = session.request.call_args.kwargs
    assert kwargs["url"] == "https://sikas.test/arkas-agent/bku/queue"
    assert kwargs["params"] == {"variant": "reguler", "penganggaran_id": 3, "bulan": 6}

    client.save_bku_progress("reguler", 3, 6, "a" * 64, "b" * 64, "done")
    kwargs = session.request.call_args.kwargs
    assert kwargs["url"] == "https://sikas.test/arkas-agent/bku/progress"
    assert kwargs["json"]["bulan"] == 6
    assert kwargs["json"]["status"] == "done"


def test_exchange_pairing_code_success_and_errors() -> None:
    session = MagicMock()
    session.request.return_value = _make_response(200, {"status": "ok", "sync_token": "tok_paired_64"})

    token = exchange_pairing_code("https://sikas.test/", "482-915", "123456", session=session)
    assert token == "tok_paired_64"
    kwargs = session.request.call_args.kwargs
    assert kwargs["url"] == "https://sikas.test/arkas-agent/helper/pair"
    assert kwargs["json"] == {"pairing_code": "482915", "pin": "123456"}

    with pytest.raises(ApiError) as bad_len:
        exchange_pairing_code("https://sikas.test", "123", "123456", session=session)
    assert "6 digit" in bad_len.value.message

    session.request.return_value = _make_response(401, {"message": "Kode Pairing tidak valid"})
    with pytest.raises(ApiError) as exc401:
        exchange_pairing_code("https://sikas.test", "123456", "000000", session=session)
    assert exc401.value.status_code == 401

    session.request.return_value = _make_response(429, {"message": "Terkunci", "retry_after": 300})
    with pytest.raises(ApiError) as exc429:
        exchange_pairing_code("https://sikas.test", "123456", "000000", session=session)
    assert exc429.value.status_code == 429
    assert exc429.value.retry_after == 300
