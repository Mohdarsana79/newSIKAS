# Spesifikasi Desain: SIKAS AI Copilot Neural TTS (41 Karakter Suara + Bicara Natural)

**Tanggal:** 2026-12-06  
**Status:** Disetujui  
**Ruang Lingkup:** Backend Laravel (BYOK Terenkripsi, Neural TTS Proxy + Cache, Katalog 41 Suara, Uji Koneksi di Profil) & Frontend React/TypeScript (Sanitizer Tabel HTML + Dual Mode, Pemilih 41 Karakter Suara + 4 Gaya Bicara + Fallback Browser Seamless)

---

## 1. Latar Belakang & Masalah yang Diselesaikan

1. **Tabel HTML ikut dibacakan mentah:** `CopilotService::buildSystemPrompt()` menghasilkan tabel data dalam format HTML (`<table>...</table>`), sementara `copilotSpeechSanitizer.ts` sebelumnya hanya meringkas tabel Markdown (`|...|`) lalu menghapus tag HTML sehingga seluruh isi sel tabel dibacakan berderet seperti robot.
2. **Kalimat & pelafalan terasa kaku:** Jawaban chat panjang dan ejaan akronim berjarak (`B O S P`, `R K A S`) menyebabkan intonasi kaku saat dibacakan mesin TTS standar.
3. **Pilihan karakter suara terbatas:** Web Speech API browser pada Windows/Chrome hanya menyediakan 1–2 suara Bahasa Indonesia. Pengguna menginginkan banyak pilihan karakter suara dengan kualitas intonasi alami layaknya manusia.

---

## 2. Arsitektur Solusi (Hybrid Neural TTS BYOK + Fallback Browser)

### 2.1 Penyimpanan Konfigurasi Per Pengguna (BYOK Terenkripsi)
Menambahkan 3 kolom baru pada tabel `users` (migrasi kompatibel PostgreSQL & SQLite):
- `tts_provider` (`string(20)`, default `'browser'`, nilai valid: `'browser' | 'gemini' | 'openai'`)
- `gemini_api_key` (`text`, nullable, di-cast `'encrypted'` dan dimasukkan ke `$hidden` pada `App\Models\User`)
- `openai_api_key` (`text`, nullable, di-cast `'encrypted'` dan dimasukkan ke `$hidden` pada `App\Models\User`)

Helper pada `App\Models\User`:
- `hasGeminiKey(): bool`
- `hasOpenAiKey(): bool`
- `resolvedTtsProvider(): string` — mengembalikan `'gemini'` jika `tts_provider === 'gemini'` dan `hasGeminiKey()`, `'openai'` jika `tts_provider === 'openai'` dan `hasOpenAiKey()`, selain itu `'browser'`.

### 2.2 Katalog Karakter Suara & Gaya Bicara (`App\Config\TtsVoiceCatalog`)
Sumber kebenaran tunggal (Single Source of Truth) untuk:
- **30 Karakter Gemini 2.5 Flash TTS (`gemini-2.5-flash-preview-tts`):** seluruh 30 *prebuilt voices* resmi Google (14 wanita, 16 pria) lengkap dengan label karakter Bahasa Indonesia (`Sulafat`, `Aoede`, `Kore`, `Leda`, `Zephyr`, `Despina`, `Callirrhoe`, `Autonoe`, `Erinome`, `Laomedeia`, `Achernar`, `Gacrux`, `Vindemiatrix`, `Achird`, `Puck`, `Charon`, `Fenrir`, `Orus`, `Enceladus`, `Iapetus`, `Umbriel`, `Algieba`, `Algenib`, `Rasalgethi`, `Alnilam`, `Schedar`, `Pulcherrima`, `Zubenelgenubi`, `Sadachbia`, `Sadaltager`). Default: `Sulafat` (Wanita · Hangat & Ramah).
- **11 Karakter OpenAI TTS (`gpt-4o-mini-tts`):** `coral`, `nova`, `shimmer`, `sage`, `alloy`, `ash`, `ballad`, `echo`, `fable`, `onyx`, `verse` lengkap dengan klasifikasi gender & label karakter Bahasa Indonesia. Default: `coral` (Wanita · Hangat & Natural).
- **4 Gaya/Mood Bicara (`STYLES`):**
  1. `santai` (*Santai & Ramah*, default)
  2. `profesional` (*Profesional & Tenang*)
  3. `ceria` (*Ceria & Bersemangat*)
  4. `tegas` (*Tegas & Ringkas*)

### 2.3 Layanan Sintesis Audio & Cache (`App\Services\Ai\NeuralTtsService`)
- **Gemini 2.5 Flash TTS:**
  - Endpoint: `POST https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-preview-tts:generateContent` dengan header `x-goog-api-key`.
  - Payload memakai `generationConfig.responseModalities = ['AUDIO']` dan `speechConfig.voiceConfig.prebuiltVoiceConfig.voiceName`.
  - Prompt menggabungkan arahan gaya bicara Bahasa Indonesia + teks bersih yang dibacakan.
  - Response `inlineData.data` (base64 PCM 16-bit 24kHz mono) didecode dan dibungkus header **RIFF WAV 44-byte** di PHP murni (`wrapPcmAsWav()`) sehingga mengembalikan `audio/wav` valid untuk semua browser.
- **OpenAI `gpt-4o-mini-tts`:**
  - Endpoint: `POST https://api.openai.com/v1/audio/speech` dengan Bearer token.
  - Payload: `model: 'gpt-4o-mini-tts'`, `voice`, `input`, `instructions` (arahan gaya bicara Bahasa Indonesia), `speed` (`0.75`–`1.5`), `response_format: 'mp3'`.
  - Mengembalikan binary `audio/mpeg`.
- **Caching 2 Lapis:**
  - **Backend (`Cache` Laravel, TTL 24 jam):** key `copilot_tts:v1:` + `hash('sha256', "$provider|$voice|$style|$speed|$text")` menyimpan `['audio_base64', 'mime']` agar permintaan ulang / tes suara tidak memanggil API eksternal dua kali.
  - **Frontend (`Map<string, string>` Blob URL in-memory):** cache per sesi tab + otomatis dibersihkan saat unmount (`URL.revokeObjectURL`).
- **Uji Koneksi:**
  - `testConnection(string $provider, string $apiKey): array` memverifikasi kunci dengan endpoint ringan (`GET /v1beta/models/gemini-2.5-flash-preview-tts` untuk Gemini, `GET /v1/models/gpt-4o-mini-tts` untuk OpenAI) tanpa boros kuota audio.

### 2.4 Rute & Controller
Di `routes/web.php` (dalam grup `auth`, berlaku lintas semua 5 variant secara seragam):
- `POST /profile/tts-settings` → `ProfileController::updateTtsSettings` (`profile.tts-settings`)
- `POST /profile/tts-test` → `ProfileController::testTtsConnection` (`profile.tts-test`)
- `GET /api/ai/copilot/tts-config` → `AiCopilotTtsController::config` (`api.ai.copilot.tts-config`)
- `POST /api/ai/copilot/tts` → `AiCopilotTtsController::synthesize` (`api.ai.copilot.tts`, middleware `throttle:30,1`)

---

## 3. Naturalisasi Kalimat (0 Token LLM Ekstra)

1. **Sanitizer Tabel HTML & Dual Mode (`copilotSpeechSanitizer.ts`):**
   - Menambahkan `replaceHtmlTables(text)` yang mengganti seluruh blok `<table ...>...</table>` (case-insensitive, multiline) dengan kalimat ringkas natural *"Rincian lengkapnya sudah saya susun rapi di tabel layar ya."* **sebelum** penghapusan tag HTML umum.
   - Menambahkan parameter opsi `mode: 'browser' | 'neural'` dan `maxChars` (default `900` untuk mode `neural`):
     - Mode **`neural`**: mempertahankan istilah akrab (`BOSP`, `RKAS`, `BKU`, `SIPLah`, `SiLPA`, `BOSDA`, `Rp 15.000.000`) agar Neural TTS melafalkannya dengan alami tanpa ejaan patah-patah per huruf; memotong teks panjang di batas kalimat terakhir ≤ 900 karakter + penutup *"Selengkapnya bisa dilihat langsung di layar ya."*
     - Mode **`browser`**: tetap mengonversi nominal Rupiah & singkatan untuk kompatibilitas mesin suara OS/browser lokal.
2. **Penghalusan ringan System Prompt (`CopilotService.php`):**
   - Menambahkan panduan singkat pada bagian gaya bicara agar paragraf pembuka & penutup jawaban terasa mengalir dan hangat jika dibacakan secara lisan, tanpa mengubah struktur tabel HTML atau akurasi data.

---

## 4. Antarmuka Pengguna (UI/UX)

1. **Profil Pengguna (`AiVoiceApiForm.tsx` + `Edit.tsx`):**
   - Kartu pengaturan **Suara AI Copilot (Neural TTS)** sejajar dengan `DeepSeekApiForm.tsx` (desktop & mobile bottom sheet).
   - Pilihan 3 mode provider: **Browser (Gratis)**, **Gemini 2.5 Flash TTS (30 Suara)**, **OpenAI TTS (11 Suara)**.
   - Input kunci API terenkripsi dengan tombol **Uji Koneksi**, **Simpan**, dan **Hapus Kunci**, serta tautan panduan ke Google AI Studio / OpenAI Platform.
2. **Pengaturan Suara Copilot (`CopilotVoiceSettingsBar.tsx` + `useCopilotVoice.ts`):**
   - Menampilkan badge mesin aktif (`Gemini Neural · 30 Suara` / `OpenAI Neural · 11 Suara` / `Browser Gratis`) + link cepat ke `/profile` bila masih di mode Browser.
   - Filter gender cepat (**Semua / Wanita / Pria**) dan daftar pilihan karakter dengan label deskriptif Bahasa Indonesia.
   - Pemilih **Gaya Bicara** (4 mood) saat mode Neural aktif, pemilih **Kecepatan** (`0.85x`, `1x`, `1.15x`, `1.3x`), dan tombol **Tes Suara** (dengan status *"Menyiapkan..."* & *"Hentikan"*).
   - Fallback otomatis ke Web Speech API browser jika API Neural gagal/kuota habis, disertai banner info singkat agar audio tetap terdengar tanpa error buntu.

---

## 5. Rencana Verifikasi

1. **Feature & Unit Test PHPUnit (`tests/Feature/CopilotNeuralTtsTest.php`):**
   - Penyimpanan & enkripsi `tts_provider`, `gemini_api_key`, `openai_api_key` via `profile.tts-settings`, dan jaminan API key tidak pernah bocor di `tts-config`.
   - Uji `NeuralTtsService::wrapPcmAsWav()` menghasilkan header RIFF/WAVE 44-byte valid.
   - Uji `POST /api/ai/copilot/tts` dengan `Http::fake()` untuk Gemini (return `audio/wav` + cache hit pada request kedua) dan OpenAI (return `audio/mpeg` + cache hit).
   - Uji validasi input & penolakan bila API key belum terkonfigurasi.
2. **Verifikasi Sanitizer (`node --experimental-strip-types`):**
   - Tabel HTML (`<table>...</table>`) diringkas utuh tanpa membaca isi sel.
   - Mode `neural` mempertahankan `BOSP`/`RKAS` natural dan memotong teks panjang rapi di batas kalimat ≤ 900 karakter.
3. **Full Test Suite & Build Produksi:**
   - `composer test` (seluruh PHPUnit suite lulus)
   - `npm run build` (`tsc && vite build` lulus tanpa error)

---

## 6. Pembaruan: True Real-Time Audio Streaming & Sinkronisasi Cerdas (2026-12-06)

### Masalah
Endpoint non-streaming (`:generateContent`) menunggu 100% file audio (~900 karakter ≈ 40–50 detik audio) selesai disintesis sebelum mengirim byte pertama ke browser (8–18 detik). Selain itu, bubble teks muncul jauh lebih dulu sebelum suara siap.

### Solusi
1. **Endpoint Streaming PCM 24kHz (`POST /api/ai/copilot/tts/stream`):**
   - Men-stream raw PCM 24kHz 16-bit signed Little-Endian mono (`application/octet-stream`, `X-Accel-Buffering: no`, `Cache-Control: no-cache, no-transform`, `X-Tts-Sample-Rate: 24000`) menggunakan `StreamedResponse` dengan flush di setiap chunk.
   - **Gemini 2.5 Flash TTS:** memanggil `:streamGenerateContent?alt=sse` (hanya 1 request API, aman bagi kuota RPM free tier), membaca event SSE secara inkremental, men-decode `inlineData.data` menjadi raw PCM, lalu langsung mengalirkan chunk ke browser begitu tiba (~1,5–3 detik).
   - **OpenAI `gpt-4o-mini-tts`:** memanggil `/v1/audio/speech` dengan `response_format: 'pcm'` (format identik 24kHz 16-bit LE mono) dan mengalirkan setiap potongan 8KB secara langsung.
   - **Cache Server 24 Jam:** seluruh PCM yang mengalir diakumulasi di server lalu disimpan di `Cache` (`copilot_tts_pcm:v1:...`); permintaan ulang langsung dialirkan dari cache dalam < 50ms.
   - **Perampingan Style Prompt:** arahan gaya bicara di `TtsVoiceCatalog` dipadatkan agar lebih ringan diproses pada tahap awal inferensi.
2. **Frontend `PcmStreamPlayer` (`resources/js/Components/Ai/copilot/pcmStreamPlayer.ts`):**
   - Memutar chunk PCM 24kHz secara gapless memakai Web Audio API (`AudioContext` + penjadwalan `AudioBufferSourceNode`), lengkap dengan *1-byte carry-over buffer* agar sampel 16-bit tidak pernah pecah di batas chunk jaringan, dan dukungan kecepatan (`0.85x–1.3x`).
   - Memanggil `unlockAudio()` tepat saat user mengirim pesan (user gesture) agar autoplay tidak diblokir browser.
   - Memicu callback `onFirstAudioReady()` tepat ketika chunk pertama mulai berbunyi, serta menyimpan gabungan PCM dalam memori tab untuk putar ulang instan 0ms.
3. **Sinkronisasi Cerdas Teks & Suara di `CopilotDrawer.tsx`:**
   - Saat **Auto-Speak ON** & Neural TTS aktif: setelah respons teks DeepSeek diterima, indikator mengetik berubah singkat menjadi *"Menyiapkan suara & jawaban..."* sembari memulai streaming audio.
   - Begitu `onFirstAudioReady()` terpanggil (~1,5–3 detik), bubble teks tampil **bersamaan persis** dengan AI mulai berbicara.
   - **Pengaman Anti-Macet (5 detik):** jika koneksi lambat melebihi 5 detik atau terjadi fallback/error, teks langsung ditampilkan agar chat tidak pernah terasa macet.
   - Batas teks Neural TTS tetap **~900 karakter** agar hampir seluruh jawaban tetap dibacakan tuntas.

---

## 7. Pembaruan: Microsoft Edge Neural TTS (`edge`) + Sinkron Penuh Teks & Suara (2026-12-06)

### Temuan Pengukuran Riil
Pengukuran langsung terhadap `gemini-2.5-flash-preview-tts:streamGenerateContent?alt=sse` menunjukkan model preview Google mengembalikan **1 chunk utuh setelah ~23–25 detik** bahkan untuk kalimat 130 karakter. Akibatnya pengaman timeout 5 detik selalu tercapai lebih dulu sebelum suara siap.

### Solusi
1. **Provider Baru `edge` (Microsoft Edge Neural TTS — Gratis Rp 0, Tanpa API Key):**
   - Memasang `msedge-tts@^2.1.1` (mendukung protokol autentikasi Microsoft `Sec-MS-GEC V2`) dengan worker Node.js `scripts/edge-tts-worker.mjs` yang dipanggil oleh `NeuralTtsService::synthesizeEdge()` melalui `Symfony\Component\Process\Process` dengan flag `--dns-result-order=ipv4first` dan input STDIN JSON.
   - Menyediakan **12 karakter suara Neural** yang fasih Bahasa Indonesia (`id-ID-GadisNeural`, `id-ID-ArdiNeural`, plus 10 karakter `MultilingualNeural`: `Ava`, `Emma`, `Seraphina`, `Vivienne`, `Xiaoxiao`, `Andrew`, `Brian`, `Florian`, `Remy`, `Giuseppe`) lengkap dengan pemetaan prosody SSML (`rate` & `pitch`) untuk 4 gaya bicara.
   - Output MP3 24kHz ringan (`audio/mpeg`) di-cache 24 jam di server dan in-memory Blob URL di browser; selesai ~3 detik pada mesin lokal (~7× lebih cepat dari Gemini).
2. **Sinkron Penuh Teks & Suara di `CopilotDrawer.tsx`:**
   - Saat **Auto-Speak ON**, bubble teks ditahan hingga audio benar-benar mulai berbunyi (`onFirstAudioReady` pada `playing` / chunk pertama), sehingga teks & suara muncul **bersamaan persis**.
   - Pengaman anti-macet disesuaikan (18 detik untuk `edge`/`openai`, 40 detik untuk `gemini`) dan dilengkapi tombol **"Tampilkan teks dulu"** pada indikator loading bila pengguna ingin membaca langsung tanpa menunggu.
