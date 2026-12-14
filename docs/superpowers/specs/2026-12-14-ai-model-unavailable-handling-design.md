# Spesifikasi Desain: Penanganan Error Model AI Tidak Tersedia & Uji Model Langsung

**Tanggal:** 2026-12-14  
**Status:** Disetujui  
**Ruang Lingkup:** Backend Laravel (`AiLlmService`, `CopilotService`, `ProfileController`) & Frontend React/TypeScript (`AiLlmProviderForm.tsx`, `CopilotDrawer.tsx`, `copilot/types.ts`)

---

## 1. Latar Belakang & Masalah yang Diselesaikan

Saat memakai gateway **9router** (atau endpoint AI lainnya), endpoint `/models` terkadang tetap mencantumkan nama model yang sudah dihapus/tidak tersedia di upstream. Ketika pengguna memilih model tersebut (misalnya `antigravity/gemini-3.6-flash-high`) dan menjalankan chat/audit di SIKAS, 9router membungkus error upstream `404 NOT_FOUND` ke dalam status luar **HTTP 503**:

```text
9router (Proxy AI Lokal) error (HTTP 503): [antigravity/gemini-3.6-flash-high] [404]: {
  "error": { "code": 404, "message": "Requested entity was not found.", "status": "NOT_FOUND" }
} (reset after 2m)
```

Dampaknya:
1. Pengguna melihat raw JSON teknis berbahasa Inggris di layar, alih-alih penjelasan yang mudah dipahami bahwa model tersebut tidak tersedia lagi.
2. Di halaman **Profil Pengguna**, tombol **Test & Muat Model** hanya memanggil `GET /models`, sehingga belum memverifikasi apakah model yang dipilih benar-benar dapat merespons pada `POST /chat/completions`.
3. Di **CopilotDrawer**, saat error model terjadi, belum ada tombol pintas untuk langsung menuju Profil dan mengganti model.

---

## 2. Desain Solusi

### 2.1 Klasifikasi Error Model Tidak Tersedia (`AiLlmService`)
Menambahkan konstanta publik `ERROR_MODEL_UNAVAILABLE = 'MODEL_UNAVAILABLE'` dan `ERROR_NO_API_KEY = 'NO_API_KEY'` pada `App\Services\Ai\AiLlmService`.

Deteksi terpusat melalui `isModelUnavailableError(int $statusCode, string $rawError, bool $isCompletionCall = false): bool` berlaku untuk **semua provider** (`deepseek`, `gemini`, `local`) apabila status HTTP termasuk `400`, `404`, `422`, `500`, atau `503` dan memenuhi salah satu sinyal berikut:
- Payload (case-insensitive) mengandung:
  - `requested entity was not found`
  - `model_not_found`
  - `not_found` (kata utuh / `"status": "not_found"`)
  - `[404]` atau `"code": 404`
  - Pola `model ... (not found | does not exist | unavailable | not available | not supported | deprecated | removed)`
  - `unknown model` atau `no such model`
- Atau `$isCompletionCall === true && $statusCode === 404` (selama respons bukan halaman HTML salah URL seperti `<!doctype html` / `<html`).

**Pesan & Perilaku Fallback:**
- Format pesan ramah melalui `formatModelUnavailableMessage(string $label, ?string $model)`:
  > `Model "<model>" tidak tersedia lagi atau tidak ditemukan pada <label>. Silakan pilih atau cari model lain yang tersedia di menu Profil Pengguna.`
- Raw error tetap dicatat di `Log::warning(...)`, tetapi tidak ditampilkan mentah ke pengguna.
- Pada `sendCompletionRequest()`, respons gagal karena model tidak tersedia mengembalikan `'error_type' => 'MODEL_UNAVAILABLE'` dan `'retryable' => true` sehingga **Provider Cadangan (Fallback)** tetap dicoba apabila diaktifkan oleh pengguna; jika fallback nonaktif atau ikut gagal, pesan ramah tersebut dikembalikan ke UI.

### 2.2 Uji Model Langsung (`AiLlmService::testModel` & `ProfileController::testAiConnection`)
- Menambahkan helper `resolveTestEndpoint(string $provider, array $params): array` pada `AiLlmService` agar `testConnection()` dan `testModel()` berbagi validasi endpoint/kunci API tanpa duplikasi kode.
- Menambahkan `AiLlmService::testModel(string $provider, string $model, array $params = []): array` yang mengirim ping ringan ke `POST {baseUrl}/chat/completions` (`messages` singkat, `max_tokens: 16`, `temperature: 0`, `timeout: 20`):
  - Jika sukses (HTTP 2xx): mengembalikan `['success' => true, 'message' => "Model \"{$model}\" pada {$label} tersedia dan siap digunakan!", 'model' => $model]`.
  - Jika gagal karena model tidak tersedia: mengembalikan `error_type: 'MODEL_UNAVAILABLE'` dengan pesan ramah menyebut nama model.
- `ProfileController::testAiConnection()` menerima parameter opsional:
  - `mode`: `'models'` (default) | `'model'`
  - `model`: string opsional (jika kosong dan `mode === 'model'`, otomatis memakai model chat tersimpan pada user untuk provider terkait).

### 2.3 Propagasi `error_type` & Antarmuka Pengguna
1. **`App\Services\Ai\CopilotService::chat()`:** Meneruskan `'error_type' => $response['error_type'] ?? null` ketika pemanggilan LLM gagal.
2. **`resources/js/Pages/Profile/Partials/AiLlmProviderForm.tsx`:**
   - Menambahkan tombol **"Uji Model"** di sebelah tombol **"Test & Muat Model"** / **"Uji Koneksi API"** yang memanggil `POST /profile/ai-test` dengan `mode: 'model'` dan nama model Chat aktif saat ini.
3. **`resources/js/Components/Ai/copilot/types.ts` & `CopilotDrawer.tsx`:**
   - Menambahkan `error_type?: string` pada tipe `Message`.
   - Menangkap `error_type` pada respons sukses-false maupun error Axios, dan menampilkan tombol pintas **"Ganti Model di Profil →"** di dalam bubble pesan asisten bila `msg.error_type === 'MODEL_UNAVAILABLE'`.

---

## 3. Rencana Pengujian & Verifikasi

1. **`tests/Unit/Services/Ai/AiLlmServiceTest.php`:**
   - Simulasi persis payload 9router `HTTP 503` membungkus `[antigravity/gemini-3.6-flash-high] [404] Requested entity was not found.` (`NOT_FOUND`):
     - Tanpa fallback: mengembalikan `error_type: 'MODEL_UNAVAILABLE'` dan pesan ramah menyebut `antigravity/gemini-3.6-flash-high`, tanpa membocorkan raw JSON.
     - Dengan fallback aktif (Gemini): otomatis berpindah ke Gemini dan mengembalikan `used_fallback: true`.
   - Simulasi `HTTP 404` pada Gemini/DeepSeek menghasilkan `MODEL_UNAVAILABLE`.
   - Pengujian `testModel()` berhasil pada HTTP 200 dan mendeteksi `MODEL_UNAVAILABLE` pada HTTP 503 `[404]`.
2. **`tests/Feature/ProfileAiSettingsTest.php`:**
   - Pengujian `POST /profile/ai-test` dengan `mode: 'model'` untuk skenario sukses (200) dan model tidak ditemukan (503/404).
3. **Verifikasi Build & Review:**
   - `vendor/bin/pint`, `php artisan test` pada suite AI/PBD/BKU, `npm run build` (`tsc && vite build`), serta `/code-review` dua sumbu (**Standards** & **Spec**).
