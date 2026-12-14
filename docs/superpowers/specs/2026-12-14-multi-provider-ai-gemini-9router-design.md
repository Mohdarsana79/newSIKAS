# Spesifikasi Desain: Dukungan Multi-Provider AI LLM (DeepSeek, Google Gemini & 9router / AI Lokal)

**Tanggal:** 2026-12-14  
**Status:** Menunggu Review Pengguna  
**Ruang Lingkup:** Backend Laravel (Multi-Provider AI Catalog, Resolver, Unified OpenAI-Compatible LLM Service, Fallback Opsional, Migrasi `users`) & Frontend React/TypeScript (Form Multi-Provider di Profil Desktop & Mobile, Sinkronisasi Status AI di Seluruh Fitur SIKAS)

---

## 1. Latar Belakang & Tujuan

Saat ini seluruh fitur AI berbasis teks/penalaran di SIKAS (`CopilotService`, `BkuAuditScanner`, `BkuAuditOrchestrator`, `ArkasDiagnosticService`, `RkasAiReviewController`, `PbdAiPlannerService`/`PbdArkasController`, dan `BukuKasUmumController`) terikat langsung ke `DeepSeekService` serta membaca `$user->deepseek_api_key` dan model DeepSeek secara eksplisit.

Pengguna membutuhkan fleksibilitas untuk menambahkan:
1. **Google Gemini API (LLM)** sebagai alternatif/pendamping DeepSeek dengan memanfaatkan kolom `gemini_api_key` yang sudah ada (saat ini baru dipakai untuk Gemini Neural TTS).
2. **9router / AI Lokal** (serta gateway OpenAI-compatible lain seperti **Ollama**, **LM Studio**, atau **custom endpoint** baik di `localhost`, IP LAN, maupun VPS HTTPS) agar SIKAS dapat mengakses model lokal maupun proxy router multi-provider melalui satu antarmuka yang seragam.

---

## 2. Keputusan Desain yang Disepakati

1. **Multi-Provider di Profil Pengguna:** Mendukung tiga pilihan provider LLM aktif: `deepseek`, `gemini`, dan `local` (dengan preset UI cepat: `9router`, `ollama`, `lmstudio`, dan `custom`).
2. **Shared Gemini API Key:** Kolom `gemini_api_key` yang sudah ada di tabel `users` dipakai bersama antara **Gemini LLM** dan **Gemini Neural TTS**. Pengguna cukup mengisi satu kunci API Gemini di Profil untuk menggunakan keduanya.
3. **Provider Aktif + Fallback Opsional:** Pengguna memilih satu provider utama aktif (`ai_provider`), ditambah opsi satu provider cadangan (`ai_fallback_provider`) yang **nonaktif secara default (`null`)** agar tidak diam-diam menguras kuota provider berbayar ketika provider utama bermasalah.
4. **Resolusi Kredensial Berjenjang:** Sistem memprioritaskan pengaturan AI pada Profil user yang sedang login. Jika profil user tersebut belum terkonfigurasi, sistem otomatis mengambil konfigurasi AI milik akun ber-role `bendahara` (Bendahara / Admin sekolah) yang sudah terkonfigurasi pada database sekolah yang sama.
5. **Fleksibilitas Endpoint Lokal / 9router:** Input Base URL untuk provider `local` menerima `http://` maupun `https://` (`localhost`, IP LAN, atau domain VPS), dengan validasi keamanan skema/URL dan API Key bersifat opsional.
6. **Arsitektur Unified OpenAI-Compatible (`AiLlmService` + `AiProviderResolver`):** Seluruh ketiga provider (DeepSeek, Gemini OpenAI-compatible endpoint, dan 9router/Ollama/LM Studio) dipanggil melalui protokol OpenAI-compatible (`/models` dan `/chat/completions`, termasuk `tools` / *function calling* untuk `CopilotService`).

---

## 3. Skema Database & Model `User`

### 3.1 Migrasi Tabel `users`
Menambahkan 9 kolom baru pada tabel `users` (kompatibel PostgreSQL dan SQLite untuk pengujian):

| Kolom | Tipe | Default / Nullability | Keterangan |
|---|---|---|---|
| `ai_provider` | `string(30)` | `'deepseek'`, not null | Provider LLM aktif: `'deepseek' \| 'gemini' \| 'local'` |
| `ai_fallback_provider` | `string(30)` | `null`, nullable | Provider cadangan opsional: `null \| 'deepseek' \| 'gemini' \| 'local'` |
| `gemini_model_chat` | `string(100)` | `null`, nullable | Model Gemini untuk chat/tools/review (default katalog: `gemini-2.5-flash`) |
| `gemini_model_reasoner` | `string(100)` | `null`, nullable | Model Gemini untuk audit penalaran (default katalog: `gemini-2.5-pro`) |
| `local_ai_preset` | `string(30)` | `null`, nullable | Preset UI: `'9router' \| 'ollama' \| 'lmstudio' \| 'custom'` |
| `local_ai_base_url` | `string(255)` | `null`, nullable | Base URL endpoint OpenAI-compatible (mis. `http://localhost:20128/v1`) |
| `local_ai_api_key` | `text` | `null`, nullable | API Key opsional untuk 9router/gateway lokal/VPS |
| `local_ai_model_chat` | `string(120)` | `null`, nullable | Nama model/combo untuk chat, tools, RKAS, PBD, BKU, diagnostik |
| `local_ai_model_reasoner` | `string(120)` | `null`, nullable | Nama model/combo opsional untuk audit BKU (jika kosong, memakai `local_ai_model_chat`) |

Kolom eksisting tetap dipertahankan tanpa perubahan destruktif:
- `deepseek_api_key` (`encrypted`, `$hidden`)
- `deepseek_model_chat`
- `deepseek_model_reasoner`
- `gemini_api_key` (`encrypted`, `$hidden` — dipakai bersama Gemini LLM & TTS)

### 3.2 Pembaruan `App\Models\User` & `ActivityLogger`
- **`$fillable`:** Menambahkan ke-9 kolom baru di atas.
- **`$hidden`:** Menambahkan `'local_ai_api_key'` bersama `'deepseek_api_key'`, `'gemini_api_key'`, dan `'openai_api_key'`.
- **`casts()`:** Menambahkan `'local_ai_api_key' => 'encrypted'`.
- **Helper baru pada `App\Models\User`:**
  - `hasLocalAiKey(): bool` — bernilai `true` bila `local_ai_api_key` tidak kosong.
  - `hasLocalAiConfig(): bool` — bernilai `true` bila `local_ai_base_url` dan `local_ai_model_chat` sama-sama terisi.
  - `hasProviderConfigured(string $provider): bool` — mengecek kesiapan masing-masing provider (`deepseek` → `hasDeepSeekKey()`, `gemini` → `hasGeminiKey()`, `local` → `hasLocalAiConfig()`).
  - `hasOwnAiLlmConfigured(): bool` — mengecek apakah provider aktif user (`$this->ai_provider ?: 'deepseek'`) sudah terkonfigurasi pada profilnya sendiri.
- **`App\Services\ActivityLogger`:** Token `'api_key'` pada `SENSITIVE_KEY_TOKENS` otomatis menyensor `local_ai_api_key` dan `gemini_api_key`; unit test akan ditambahkan untuk memastikan tidak ada kebocoran API key ke tabel `activity_logs`.

---

## 4. Arsitektur Backend (`app/Config` & `app/Services/Ai`)

### 4.1 `App\Config\AiProviderCatalog` & `config/services.php`
`AiProviderCatalog` menjadi sumber kebenaran tunggal untuk definisi provider, preset lokal, dan model bawaan:
- **Konstanta Provider:**
  - `PROVIDER_DEEPSEEK = 'deepseek'`
  - `PROVIDER_GEMINI = 'gemini'`
  - `PROVIDER_LOCAL = 'local'`
  - `PROVIDERS = ['deepseek', 'gemini', 'local']`
- **Preset Lokal (`LOCAL_PRESETS`):**
  - `'9router'` → Base URL default `http://localhost:20128/v1`, label `9router (Proxy AI Lokal)`
  - `'ollama'` → Base URL default `http://localhost:11434/v1`, label `Ollama (AI Lokal Offline)`
  - `'lmstudio'` → Base URL default `http://localhost:1234/v1`, label `LM Studio (AI Lokal Offline)`
  - `'custom'` → Base URL default `''`, label `Custom OpenAI-Compatible Endpoint`
- **Model Bawaan:**
  - `deepseek`: chat `deepseek-chat`, reasoner `deepseek-reasoner`
  - `gemini`: chat `gemini-2.5-flash`, reasoner `gemini-2.5-pro`
  - `local`: diisi pengguna melalui `local_ai_model_chat` dan `local_ai_model_reasoner` (reasoner otomatis fallback ke `local_ai_model_chat` jika dikosongkan).
- **Entri baru di `config/services.php`:**
  - `services.gemini.openai_base_url` → `env('GEMINI_OPENAI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai')`
  - `services.local_ai.default_base_url` → `env('LOCAL_AI_BASE_URL', 'http://localhost:20128/v1')`

### 4.2 `App\Services\Ai\ResolvedAiConfig` (Readonly DTO)
Menyimpan konfigurasi siap-eksekusi untuk satu target pemanggilan LLM:
- `provider`: `'deepseek' | 'gemini' | 'local'`
- `label`: string label ramah-baca (mis. `'DeepSeek'`, `'Google Gemini'`, `'9router (Proxy AI Lokal)'`)
- `baseUrl`: string Base URL yang sudah dinormalisasi
- `apiKey`: `?string` (boleh `null` untuk provider `local` tanpa autentikasi)
- `chatModel`: string
- `reasonerModel`: string
- `source`: `'self' | 'bendahara'`
- `isFallback`: bool

### 4.3 `App\Services\Ai\AiProviderResolver`
Bertanggung jawab mengubah objek `?User` menjadi daftar konfigurasi siap pakai:
1. **`resolveChainFor(?User $user): array`** (mengembalikan 0–2 instance `ResolvedAiConfig`):
   - **Penentuan sumber konfigurasi (`source`):**
     - Jika `$user` ada dan `$user->hasOwnAiLlmConfigured()` bernilai `true` → gunakan `$user` sebagai sumber (`source = 'self'`).
     - Jika tidak → cari akun pertama dengan `role = 'bendahara'` (urut `id asc`) yang memiliki `hasOwnAiLlmConfigured() === true` → gunakan akun tersebut sebagai sumber (`source = 'bendahara'`).
     - Jika keduanya tidak ditemukan → kembalikan `[]`.
   - **Penyusunan rantai (`primary` + `fallback`):**
     - Tambahkan konfigurasi `primary` berdasarkan `ai_provider` dari user sumber.
     - Jika `ai_fallback_provider` pada user sumber tidak `null`, valid, berbeda dari `ai_provider`, dan `hasProviderConfigured($fallbackProvider)` pada user sumber tersebut bernilai `true`, tambahkan konfigurasi `fallback` dengan `isFallback = true`.
2. **`isConfiguredFor(?User $user): bool`** — mengembalikan `! empty($this->resolveChainFor($user))`.
3. **`activeSummaryFor(?User $user): array`** — mengembalikan ringkasan aman untuk UI tanpa mengekspos API key:
   `['configured' => bool, 'provider' => ?string, 'label' => ?string, 'source' => ?string, 'chat_model' => ?string, 'reasoner_model' => ?string, 'fallback_provider' => ?string, 'fallback_label' => ?string]`.

### 4.4 `App\Services\Ai\AiLlmService`
Satu layanan terpusat untuk semua komunikasi LLM berbasis protokol OpenAI-compatible:
- **Metode Publik:**
  - `testConnection(string $provider, array $params): array` — menguji kredensial/endpoint via `GET {baseUrl}/models` dan mengembalikan daftar ID model bersih (`models[]`). Khusus respons Gemini yang mengembalikan format `models/gemini-...`, prefix `models/` otomatis dihapus agar langsung siap dipakai di `chat/completions`.
  - `callChatForUser(User $user, array $messages, array $options = []): array`
  - `callReasonerForUser(User $user, array $messages, array $options = []): array`
  - `callChatWithToolsForUser(User $user, array $messages, array $tools = [], array $options = []): array`
- **Perilaku Transport & Payload:**
  - Mengirim `POST {baseUrl}/chat/completions` dengan `acceptJson()` dan timeout sesuai kebutuhan fitur.
  - Header `Authorization: Bearer {apiKey}` **hanya ditambahkan jika `apiKey` tidak kosong** (sehingga kompatibel penuh dengan Ollama/LM Studio tanpa API key).
  - Untuk `callReasonerForUser`, opsi `model` menggunakan `reasonerModel` dari `ResolvedAiConfig`; tetap meneruskan `reasoning_content` apabila dikembalikan oleh model penalaran (mis. `deepseek-reasoner` atau router yang mendukungnya) dan mengembalikan `null` bila provider lain tidak menyertakan field tersebut.
  - Output terstandardisasi: `['success' => bool, 'content' => string, 'reasoning_content' => ?string, 'message' => array, 'tool_calls' => array, 'finish_reason' => ?string, 'usage' => array, 'provider_used' => string, 'model_used' => string, 'used_fallback' => bool, 'error_type' => ?string, 'message' => ?string]`.
- **Aturan Fallback & Error Handling:**
  - Request pertama dikirim ke `primary` (`chain[0]`).
  - Apabila `chain[1]` (fallback) tersedia, retry ke fallback **hanya** dilakukan jika kegagalan disebabkan oleh:
    1. Exception koneksi / timeout jaringan (`ConnectionException` atau `RequestException` transport).
    2. HTTP `402` (saldo/kuota habis).
    3. HTTP `429` (rate limit).
    4. HTTP `5xx` (gangguan upstream server).
  - HTTP `400` (payload/parameter tidak valid) serta HTTP `401`/`403` (kunci API tidak valid atau ditolak) **tidak** di-retry ke fallback, melainkan langsung mengembalikan pesan error yang spesifik menyebut nama providernya (`DeepSeek`, `Google Gemini`, atau `9router / AI Lokal`).
  - Khusus provider `local`, kegagalan koneksi menghasilkan pesan diagnostik yang jelas: menyebut Base URL tujuan dan mengingatkan agar service (mis. 9router di `http://localhost:20128/v1`) dipastikan aktif.
- **Validasi Keamanan URL Custom (`normalizeAndValidateBaseUrl`):**
  - Wajib menggunakan skema `http` atau `https` (menolak `file://`, `ftp://`, `gopher://`, `javascript:`, dll.).
  - Wajib memiliki `host` valid dan **tidak boleh** mengandung kredensial embedded (`user` atau `pass` di URL).
  - Menormalkan trailing slash (`rtrim($url, '/')`) serta memastikan tidak ada spasi liar.

### 4.5 Migrasi Pemanggil AI Eksisting & Kompatibilitas
Seluruh 7 pemanggil LLM di aplikasi dimigrasikan ke `AiLlmService` + `AiProviderResolver`:
1. `App\Services\Ai\CopilotService` (`callChatWithToolsForUser` & `callChatForUser`)
2. `App\Services\Ai\BkuAuditScanner` (`callReasonerForUser`)
3. `App\Services\Ai\Audit\BkuAuditOrchestrator` (`callReasonerForUser`)
4. `App\Services\Ai\ArkasDiagnosticService` (`callChatForUser`)
5. `App\Http\Controllers\RkasAiReviewController` (`callChatForUser`)
6. `App\Services\Pbd\PbdAiPlannerService` & `App\Http\Controllers\PbdArkasController` (`callChatForUser`)
7. `App\Http\Controllers\BukuKasUmumController` (`callChatForUser`)

Controller penentu kesiapan AI (`AiCopilotController`, `BkuAuditController`, `PbdArkasController`, `ProfileController`) beralih mengecek `AiProviderResolver::isConfiguredFor($user)` dan tetap menyertakan field kompatibilitas (`has_api_key` / `hasApiKey`) ditambah metadata `ai_summary` / `aiSummary`. `DeepSeekService` dipertahankan sementara sebagai wrapper/legacy compatibility layer agar tidak memutus kontrak eksternal atau test lama.

---

## 5. Route, Controller & Antarmuka Pengguna (UI/UX)

### 5.1 Route & `ProfileController`
Di `routes/web.php` (dalam grup `auth`):
- `POST /profile/ai-settings` → `ProfileController::updateAiSettings` (`profile.ai-settings`)
- `POST /profile/ai-test` → `ProfileController::testAiConnection` (`profile.ai-test`)
- Route lama `profile.deepseek-settings` dan `profile.deepseek-test` tetap dipertahankan sebagai alias kompatibilitas ke `ProfileController`.

Pada `ProfileController::edit()`:
- Mengirimkan props `aiLlmConfig` (terdiri atas `provider`, `fallbackProvider`, status `hasKey` per provider tanpa mengirim plaintext API key, `deepseekModelChat`, `deepseekModelReasoner`, `geminiModelChat`, `geminiModelReasoner`, `localPreset`, `localBaseUrl`, `localHasKey`, `localModelChat`, `localModelReasoner`, dan `isConfigured`) bersama props kompatibilitas `hasDeepSeekKey`, `hasGeminiKey`, `hasOpenAiKey`.
- Validasi pada `updateAiSettings` dan `testAiConnection` memverifikasi provider yang valid (`deepseek`, `gemini`, `local`), preset lokal (`9router`, `ollama`, `lmstudio`, `custom`), serta validasi URL `local_ai_base_url` via aturan `AiLlmService::normalizeAndValidateBaseUrl`.

### 5.2 Antarmuka Profil (`AiLlmProviderForm.tsx` & `AiVoiceApiForm.tsx`)
Menggantikan `DeepSeekApiForm.tsx` pada `resources/js/Pages/Profile/Edit.tsx` (Desktop & Mobile `BottomSheet`) dengan komponen **`resources/js/Pages/Profile/Partials/AiLlmProviderForm.tsx`** bergaya NeoBento/Finora:
- **Pemilih Provider Utama (3 Kartu):** DeepSeek, Google Gemini, dan 9router / AI Lokal, masing-masing menampilkan lencana status (`Aktif`, `Tersimpan`, atau `Belum Diatur`).
- **Panel Pengaturan Per Provider:**
  - **DeepSeek:** Input API Key terenkripsi + tombol hapus kunci, pilihan model Chat (`deepseek-chat`) & Reasoner (`deepseek-reasoner`), tombol **Test Koneksi**.
  - **Google Gemini:** Input `gemini_api_key` dengan keterangan **"Digunakan bersama dengan Suara AI (Gemini TTS)"** (jika sudah terisi dari form Suara AI, otomatis terdeteksi tersimpan tanpa perlu input ulang), pilihan model Chat (`gemini-2.5-flash`) & Reasoner (`gemini-2.5-pro`), tombol **Test & Muat Model** untuk mengambil daftar model aktif dari Gemini API, plus input manual bila ingin mengisi nama model lain.
  - **9router / AI Lokal:** Tombol preset cepat 1-klik (**9router**, **Ollama**, **LM Studio**, **Custom**), input **Base URL** (terisi otomatis oleh preset, bebas diedit untuk localhost/LAN/VPS), input **API Key (Opsional)**, tombol **Test & Muat Model** yang menampilkan daftar model/combo dari endpoint `/models` agar bisa diklik untuk mengisi model Chat/Reasoner, serta input **Model Chat / Copilot** (wajib untuk mode lokal) dan **Model Reasoner / Audit** (opsional — jika kosong otomatis memakai Model Chat).
- **Pengaturan Provider Cadangan (Fallback):**
  - Dropdown pilihan: **Nonaktif (Default)**, **DeepSeek**, **Google Gemini**, **9router / AI Lokal**, lengkap dengan indikator peringatan jika provider cadangan yang dipilih belum dikonfigurasi.
- **Sinkronisasi dengan `AiVoiceApiForm.tsx`:**
  - Setelah menyimpan atau menghapus `gemini_api_key` di salah satu form, Inertia memperbarui shared props halaman sehingga indikator `hasGeminiKey` di kedua kartu selalu sinkron.

### 5.3 Pembaruan Label & Status Fitur AI di Seluruh Aplikasi
Memperbarui tampilan/pesan status di `Profile/Edit.tsx`, `ProfileHeroCard.tsx`, `CopilotDrawer.tsx`, `BkuAuditModal.tsx`, `RkasAiReviewModal.tsx`, `ArkasDiagnosticModal.tsx`, `RaporAnalysisTab.tsx`, dan `Bku.tsx`:
- Skor kesiapan akun pada Profil (`readinessChecks`) membaca status kesiapan AI secara umum (`hasAiConfigured`), tidak lagi khusus `hasDeepSeekKey`.
- Pesan belum terkonfigurasi dan badge provider aktif menyebut nama provider aktif user secara akurat (atau keterangan *"Menggunakan konfigurasi AI Bendahara/Admin"* bila user non-bendahara mewarisi pengaturan sekolah).

---

## 6. Rencana Pengujian & Verifikasi

1. **Automated Tests (`composer test`):**
   - `tests/Unit/Services/Ai/AiProviderResolverTest.php`:
     - Prioritas konfigurasi user sendiri vs fallback ke akun ber-role `bendahara`.
     - Pembentukan rantai `[primary]` saat fallback nonaktif, dan `[primary, fallback]` saat fallback aktif serta valid.
     - Fallback tidak disertakan jika sama dengan primary atau belum dikonfigurasi.
   - `tests/Unit/Services/Ai/AiLlmServiceTest.php` (menggunakan `Http::fake()`):
     - Pengujian `testConnection`, `callChatForUser`, `callReasonerForUser`, dan `callChatWithToolsForUser` untuk DeepSeek, Gemini (termasuk penghapusan prefix `models/`), dan 9router/Ollama (memastikan header `Authorization` tidak dikirim bila API key kosong).
     - Pengujian retry ke fallback pada HTTP `429`, `402`, `500`, dan timeout/connection error; serta memastikan **tidak** melakukan fallback pada HTTP `400` atau saat fallback dimatikan.
     - Pengujian penolakan skema URL tidak aman (`file://`, `ftp://`, URL berkredensial `user:pass@`).
   - `tests/Feature/ProfileAiSettingsTest.php`:
     - Simpan, perbarui, dan hapus kredensial untuk masing-masing provider via `profile.ai-settings`.
     - Shared `gemini_api_key` tetap berfungsi dengan endpoint TTS dan sinkron pada `ProfileController::edit()`.
     - Validasi payload input dan verifikasi penyensoran `local_ai_api_key` / `gemini_api_key` pada `ActivityLogger`.
2. **Typecheck & Build Frontend:**
   - Menjalankan `npm run build` (`tsc && vite build`) dan memastikan nol error TypeScript.
3. **Code Review Pasca-Implementasi (`/code-review`):**
   - Setelah implementasi selesai, menjalankan review dua sumbu (**Standards** terhadap `AGENTS.md` + baseline smells, dan **Spec** terhadap dokumen spesifikasi ini).
