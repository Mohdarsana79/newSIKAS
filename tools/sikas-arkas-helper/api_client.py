"""Klien HTTP REST untuk berkomunikasi dengan endpoint /arkas-agent/* di server SIKAS."""

from __future__ import annotations

import os
import re
from typing import Any

import requests


def exchange_pairing_code(
    base_url: str,
    pairing_code: str,
    pin: str,
    *,
    session: requests.Session | None = None,
    timeout: int = 20,
) -> str:
    """Menukar Kode Pairing 6 Digit + PIN Sinkronisasi ke server SIKAS menjadi Helper sync_token."""
    clean_url = base_url.strip().rstrip("/")
    digits = re.sub(r"\D+", "", str(pairing_code or ""))
    clean_pin = str(pin or "").strip()

    if not clean_url:
        raise ApiError("URL server SIKAS belum diisi.")
    if len(digits) != 6:
        raise ApiError("Kode Pairing harus terdiri dari 6 digit angka.")
    if not clean_pin:
        raise ApiError("PIN Sinkronisasi wajib diisi.")

    sess = session if session is not None else requests.Session()
    try:
        response = sess.request(
            method="POST",
            url=f"{clean_url}/arkas-agent/helper/pair",
            headers={"Accept": "application/json"},
            json={"pairing_code": digits, "pin": clean_pin},
            timeout=timeout,
        )
    except requests.exceptions.SSLError as exc:
        raise ApiError(
            "Sertifikat HTTPS server SIKAS tidak valid atau tidak dipercaya. "
            "Periksa URL server atau koneksi jaringan Anda."
        ) from exc
    except requests.exceptions.Timeout as exc:
        raise ApiError("Waktu tunggu koneksi ke server SIKAS habis (timeout). Periksa jaringan lalu coba lagi.") from exc
    except requests.exceptions.ConnectionError as exc:
        raise ApiError("Tidak dapat terhubung ke server SIKAS. Pastikan URL benar dan server sedang aktif.") from exc
    except requests.exceptions.RequestException as exc:
        raise ApiError(f"Kesalahan jaringan saat melakukan pairing: {exc}") from exc

    helper_client = SikasApiClient(clean_url, "", clean_pin, session=sess, timeout=timeout)
    if response.status_code >= 400:
        raise helper_client._parse_error_response(response)

    try:
        data = response.json()
    except ValueError as exc:
        raise ApiError(
            "Respons pairing dari server SIKAS bukan JSON valid.",
            status_code=response.status_code,
        ) from exc

    token = str((data or {}).get("sync_token") or "").strip() if isinstance(data, dict) else ""
    if not token:
        raise ApiError("Server SIKAS tidak mengembalikan sync_token yang valid.", status_code=response.status_code)
    return token


class ApiError(Exception):
    """Error terstruktur dari komunikasi API SIKAS."""

    def __init__(
        self,
        message: str,
        status_code: int | None = None,
        retry_after: int | None = None,
    ) -> None:
        super().__init__(message)
        self.message = message
        self.status_code = status_code
        self.retry_after = retry_after


class SikasApiClient:
    """Klien REST terautentikasi menggunakan X-Arkas-Sync-Token + X-Arkas-Sync-Pin."""

    def __init__(
        self,
        base_url: str,
        sync_token: str,
        pin: str,
        device_name: str | None = None,
        session: requests.Session | None = None,
        timeout: int = 20,
    ) -> None:
        self.base_url = base_url.strip().rstrip("/")
        self.sync_token = sync_token.strip()
        self.pin = pin.strip()
        self.device_name = (device_name or os.environ.get("COMPUTERNAME") or "Laptop Windows").strip()[:120]
        self.session = session if session is not None else requests.Session()
        self.timeout = timeout

    def _headers(self) -> dict[str, str]:
        return {
            "X-Arkas-Sync-Token": self.sync_token,
            "X-Arkas-Sync-Pin": self.pin,
            "Accept": "application/json",
        }

    def _url(self, path: str) -> str:
        return f"{self.base_url}/{path.lstrip('/')}"

    def _parse_error_response(self, response: requests.Response) -> ApiError:
        status = response.status_code
        payload: dict[str, Any] = {}
        try:
            decoded = response.json()
            if isinstance(decoded, dict):
                payload = decoded
        except ValueError:
            payload = {}

        retry_after: int | None = None
        if status == 429:
            raw_retry = payload.get("retry_after") or response.headers.get("Retry-After")
            try:
                retry_after = int(raw_retry) if raw_retry is not None else None
            except (TypeError, ValueError):
                retry_after = None

            msg = payload.get("message") or (
                f"Terlalu banyak percobaan gagal. Coba lagi dalam {retry_after} detik."
                if retry_after
                else "Terlalu banyak percobaan gagal. Tunggu beberapa saat lalu coba lagi."
            )
            return ApiError(str(msg), status_code=429, retry_after=retry_after)

        if status == 401:
            msg = payload.get("message") or "Token atau PIN Sinkronisasi tidak valid."
            return ApiError(str(msg), status_code=401)

        if status == 422:
            errors = payload.get("errors")
            if isinstance(errors, dict):
                for messages in errors.values():
                    if isinstance(messages, list) and messages:
                        return ApiError(str(messages[0]), status_code=422)
                    if isinstance(messages, str) and messages.strip():
                        return ApiError(messages.strip(), status_code=422)
            msg = payload.get("message") or "Permintaan tidak valid (HTTP 422)."
            return ApiError(str(msg), status_code=422)

        if status >= 500:
            raw_msg = str(payload.get("message") or "").strip()
            if not raw_msg or raw_msg.lower() == "server error":
                msg = (
                    f"Terjadi kesalahan di server SIKAS (HTTP {status}). "
                    "Periksa storage/logs/laravel.log atau pastikan migrasi database terbaru sudah dijalankan."
                )
            else:
                msg = f"{raw_msg} (HTTP {status})"
            return ApiError(msg, status_code=status)

        msg = payload.get("message") or f"Gagal menghubungi server SIKAS (HTTP {status})."
        return ApiError(str(msg), status_code=status)

    def _request(
        self,
        method: str,
        path: str,
        *,
        params: dict[str, Any] | None = None,
        json_body: dict[str, Any] | None = None,
    ) -> dict[str, Any]:
        if not self.base_url:
            raise ApiError("URL server SIKAS belum diisi.")

        try:
            response = self.session.request(
                method=method,
                url=self._url(path),
                headers=self._headers(),
                params=params,
                json=json_body,
                timeout=self.timeout,
            )
        except requests.exceptions.SSLError as exc:
            raise ApiError(
                "Sertifikat HTTPS server SIKAS tidak valid atau tidak dipercaya. "
                "Periksa URL server atau koneksi jaringan Anda."
            ) from exc
        except requests.exceptions.Timeout as exc:
            raise ApiError("Waktu tunggu koneksi ke server SIKAS habis (timeout). Periksa jaringan lalu coba lagi.") from exc
        except requests.exceptions.ConnectionError as exc:
            raise ApiError("Tidak dapat terhubung ke server SIKAS. Pastikan URL benar dan server sedang aktif.") from exc
        except requests.exceptions.RequestException as exc:
            raise ApiError(f"Kesalahan jaringan saat menghubungi SIKAS: {exc}") from exc

        if response.status_code >= 400:
            raise self._parse_error_response(response)

        try:
            data = response.json()
        except ValueError as exc:
            raise ApiError(
                "Respons server SIKAS bukan JSON valid. Pastikan URL mengarah ke root aplikasi SIKAS.",
                status_code=response.status_code,
            ) from exc

        if not isinstance(data, dict):
            raise ApiError("Format respons server SIKAS tidak sesuai.", status_code=response.status_code)

        return data

    def ping(self) -> dict[str, Any]:
        return self._request("POST", "/arkas-agent/ping", json_body={"device_name": self.device_name})

    def get_options(self) -> dict[str, Any]:
        return self._request("GET", "/arkas-agent/rkas/options")

    def get_queue(
        self,
        variant: str,
        penganggaran_id: int,
        mode: str,
        pergeseran_id: int = 0,
    ) -> dict[str, Any]:
        params: dict[str, Any] = {
            "variant": variant,
            "penganggaran_id": int(penganggaran_id),
            "mode": mode,
        }
        if mode == "pergeseran":
            params["pergeseran_id"] = int(pergeseran_id)
        return self._request("GET", "/arkas-agent/rkas/queue", params=params)

    def save_progress(
        self,
        variant: str,
        penganggaran_id: int,
        mode: str,
        item_key: str,
        item_fingerprint: str,
        status: str,
        pergeseran_id: int = 0,
    ) -> dict[str, Any]:
        body: dict[str, Any] = {
            "variant": variant,
            "penganggaran_id": int(penganggaran_id),
            "mode": mode,
            "pergeseran_id": int(pergeseran_id) if mode == "pergeseran" else 0,
            "item_key": item_key,
            "item_fingerprint": item_fingerprint,
            "status": status,
            "device_name": self.device_name,
        }
        return self._request("POST", "/arkas-agent/rkas/progress", json_body=body)

    def get_profile(self, arkas_version: str = "4.3.3") -> dict[str, Any]:
        return self._request("GET", "/arkas-agent/rkas/profile", params={"arkas_version": arkas_version})

    def get_bku_options(self) -> dict[str, Any]:
        return self._request("GET", "/arkas-agent/bku/options")

    def get_bku_queue(
        self,
        variant: str,
        penganggaran_id: int,
        bulan: int,
    ) -> dict[str, Any]:
        params: dict[str, Any] = {
            "variant": variant,
            "penganggaran_id": int(penganggaran_id),
            "bulan": int(bulan),
        }
        return self._request("GET", "/arkas-agent/bku/queue", params=params)

    def save_bku_progress(
        self,
        variant: str,
        penganggaran_id: int,
        bulan: int,
        item_key: str,
        item_fingerprint: str,
        status: str,
    ) -> dict[str, Any]:
        body: dict[str, Any] = {
            "variant": variant,
            "penganggaran_id": int(penganggaran_id),
            "bulan": int(bulan),
            "item_key": item_key,
            "item_fingerprint": item_fingerprint,
            "status": status,
            "device_name": self.device_name,
        }
        return self._request("POST", "/arkas-agent/bku/progress", json_body=body)
