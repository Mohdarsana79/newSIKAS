# Desain Fitur Suara SIKAS AI Copilot (TTS Berbicara & STT Mikrofon Dikte)

**Tanggal:** 2026-12-06  
**Status:** Disetujui  
**Ruang Lingkup:** Frontend murni pada modul AI Copilot (`resources/js/Components/Ai/CopilotDrawer.tsx` + utilitas dan komponen baru di `resources/js/Components/Ai/copilot/`). Tidak mengubah backend, tidak menambah migrasi database, dan **0 tambahan token LLM (Rp 0 via Web Speech API)**.

---

## 1. Tujuan & Prinsip

1. Memungkinkan SIKAS AI Copilot membacakan jawaban secara lisan (**Text-to-Speech / TTS**) dengan pelafalan Bahasa Indonesia yang rapi dan natural (otomatis memprioritaskan suara *Natural/Online* seperti `Microsoft Gadis/Ardi Online (Natural)` di Microsoft Edge, dengan fallback suara Bahasa Indonesia lainnya).
2. Menyediakan tombol **Mikrofon Dikte (Speech-to-Text / STT)** di kotak input agar pengguna dapat mendiktekan pertanyaan ke kolom ketik lalu memeriksa/mengeditnya sebelum dikirim.
3. Menjaga biaya operasional **Rp 0** dan **0 tambahan token DeepSeek** karena seluruh pemrosesan suara berjalan di browser.
4. Tetap bersih, modular, dan mudah dirawat melalui pemisahan sanitizer teks, custom hook suara, dan bar pengaturan suara.

---

## 2. Arsitektur Komponen Frontend

### 2.1 `resources/js/Components/Ai/copilot/copilotSpeechSanitizer.ts`
Fungsi murni untuk mengolah teks jawaban AI (Markdown / HTML) sebelum dibacakan TTS:
- **`sanitizeTextForSpeech(raw: string): string`**:
  - Menghapus blok kode (` ```...``` `) dan inline backticks.
  - Mendeteksi blok tabel Markdown (baris dengan pola `| ... |` & separator `| --- |`) dan menggantinya dengan kalimat ringkas *"Rincian lengkap dapat dilihat pada tabel di layar."* agar AI tidak mengeja kolom satu per satu.
  - Menghapus sintaks Markdown (`#`, `**`, `__`, `*`, `>`, bullet `-`/`•`), tag HTML, URL mentah, dan emoji dekoratif.
  - Menormalisasi nominal Rupiah (`Rp 15.000.000`, `Rp1.250.500,00`) menjadi bentuk numerik + `"rupiah"` tanpa titik ribuan (`15000000 rupiah`) sehingga TTS Bahasa Indonesia melafalkannya secara alami (*"lima belas juta rupiah"*).
  - Menormalisasi singkatan umum & istilah SIKAS (`s.d.`, `dst.`, `No.`, `TA`, `BKU`, `RKAS`, `BOSP`, `BOSDA`, `SiLPA`, `SIPLah`, `NTPN`, `LPKB`, `SPJ`, `PPh`, `PPN`).
- **`splitSpeechChunks(text: string, maxLength?: number): string[]`**:
  - Memecah teks lisan menjadi potongan kalimat (`<= 220` karakter) pada batas tanda baca/spasi untuk menghindari bug Chrome `speechSynthesis` yang berhenti di tengah ucapan panjang.

### 2.2 `resources/js/Components/Ai/copilot/useCopilotVoice.ts`
Custom React hook yang mengelola siklus hidup TTS dan STT:
- **Preferensi tersimpan di `localStorage` (`sikas_copilot_voice_prefs`):**
  - `autoSpeak: boolean` (default `false`)
  - `voiceURI: string` (kosong = otomatis pilih suara `id-ID` terbaik)
  - `rate: number` (`0.85 | 1 | 1.15 | 1.3`, default `1`)
- **Pemilihan suara otomatis:**
  - Mengurutkan suara dengan prioritas: (1) Bahasa `id`/`id-ID` yang mengandung `Natural` atau `Online`, (2) Bahasa `id`/`id-ID` lainnya, (3) suara lain bila tidak ada suara Indonesia.
- **TTS:** `speakMessage(messageId, rawContent)`, `speakSample()`, `stopSpeaking()`, `speakingMessageId`, `isSpeaking`.
  - Menggunakan antrean chunk berurutan (`utterance.onend` → chunk berikutnya) dengan token generasi (`speechSessionRef`) agar pembatalan/pergantian pesan tidak bertabrakan.
  - Otomatis berhenti saat drawer ditutup/di-minimize, obrolan dibersihkan, komponen unmount, atau saat pengguna mulai merekam mikrofon (*barge-in*).
- **STT:** `startListening(baseInput, onTranscriptChange)`, `stopListening()`, `toggleListening(...)`, `isListening`, `sttError`.
  - Memakai `SpeechRecognition` / `webkitSpeechRecognition` (`lang = 'id-ID'`, `interimResults = true`, `continuous = false`).
  - Menggabungkan teks eksisting di kolom input (`baseInput`) dengan transkrip suara secara *live* tanpa menimpa ketikan sebelumnya.
  - Memberikan pesan error ramah Bahasa Indonesia (`not-allowed`, `no-speech`, `audio-capture`, `network`).

### 2.3 `resources/js/Components/Ai/copilot/CopilotVoiceSettingsBar.tsx`
Bar pengaturan suara inline (gaya seragam dengan bar konfirmasi reset di `CopilotDrawer`):
- Dropdown pilihan suara Bahasa Indonesia (menampilkan label *(Natural)* jika suara Natural terdeteksi, serta info tip memakai Microsoft Edge bila suara Natural tidak tersedia).
- Pemilih kecepatan bicara (`0.85x`, `1x`, `1.15x`, `1.3x`).
- Tombol **Uji Suara** / **Hentikan** dan tombol **Tutup**.

### 2.4 Integrasi di `resources/js/Components/Ai/CopilotDrawer.tsx`
- **Header:** Tombol toggle **Auto-Bicara** (`Volume2` / `VolumeX`, menyala hijau *lime* saat aktif) + tombol **Pengaturan Suara** (`SlidersHorizontal`, hanya tampil saat TTS didukung browser).
- **Setiap Bubble Pesan AI:** Tombol **Bacakan** / **Hentikan** 1-klik di sebelah tombol **Salin** pada baris meta jam.
- **Kotak Input:** Tombol **Mikrofon** (`Mic` / `Square` dengan animasi merah saat merekam) di kiri tombol **Kirim**, plus banner indikator *"Mendengarkan... silakan berbicara"* atau pesan error mikrofon.
- **Auto-Bicara:** Ketika jawaban AI baru tiba (sukses) dan `autoSpeak === true`, otomatis membacakan pesan baru tersebut.

---

## 3. Verifikasi

- Uji logika sanitizer `copilotSpeechSanitizer.ts` untuk Markdown, tabel, Rupiah, singkatan SIKAS, dan pemecahan chunk.
- Kompilasi TypeScript ketat dan bundling produksi via `npm run build` (`tsc && vite build`).

---

## Pembaruan STT: Mode Anti-Putus + Auto-Kirim Jeda 3,5 Detik (2026-12-06)

- **`recognition.continuous = true`** dengan buffer sesi (`committedTranscriptRef`) dan **auto-resume otomatis** jika browser menutup sesi lebih awal sebelum batas jeda hening berakhir, serta mengabaikan error `no-speech` sementara di tengah kalimat.
- **Timer jeda hening 3,5 detik (`STT_SILENCE_AUTO_SEND_MS = 3500`):** setiap kata baru me-reset timer; setelah hening 3,5 detik, rekaman berhenti dan pesan **langsung dikirim otomatis** ke SIKAS AI Copilot (batas aman awal 8 detik jika tidak ada ucapan sama sekali).
- **Pre-unlock AudioContext saat klik Mikrofon** agar balasan Auto-Speak setelah auto-kirim tidak diblokir kebijakan autoplay browser.
- **Banner Mendengarkan:** menyediakan tombol **Kirim Sekarang** dan **Batal**; setelah pesan terkirim, mikrofon mati otomatis hingga pengguna menekan mikrofon lagi.
