# Spesifikasi Desain: Pengajuan & Pengesahan RKAS Awal dan RKAS Perubahan

- **Tanggal:** 2026-11-26
- **Status:** Disetujui Pengguna
- **Ruang Lingkup:** Menambahkan mekanisme **Pengajuan RKAS Awal** dan **Pengajuan RKAS Perubahan** pada keempat varian BOSP (`reguler`, `kinerja`, `silpa`, `kinerja_silpa`) dengan deteksi otomatis keberadaan akun Kepala Sekolah (`rkas_approve`).

---

## 1. Kemandirian Status & Skema Database

Migrasi `2026_11_26_000002_add_submission_and_perubahan_approval_to_penganggarans_tables.php` menambahkan kolom pada seluruh 4 tabel penganggaran (`penganggarans`, `kinerja_penganggarans`, `silpa_penganggarans`, `kinerja_silpa_penganggarans`):

| Kelompok | Kolom | Tipe | Keterangan |
|---|---|---|---|
| **RKAS Awal** *(tambahan)* | `diajukan_oleh` | foreignId nullable → `users.id` (`nullOnDelete`) | User Bendahara yang mengajukan |
| | `tanggal_pengajuan` | timestamp nullable | Waktu pengajuan RKAS Awal |
| | `catatan_pengajuan` | text nullable | Catatan opsional dari Bendahara |
| | `disahkan_otomatis` | boolean default `false` | `true` jika disahkan otomatis karena tidak ada akun Kepala Sekolah |
| **RKAS Perubahan** *(mandiri)* | `status_persetujuan_perubahan` | string(32) default `'draft'`, index | `draft` \| `menunggu_pengesahan` \| `disetujui` |
| | `diajukan_perubahan_oleh` | foreignId nullable → `users.id` (`nullOnDelete`) | User Bendahara yang mengajukan RKAS Perubahan |
| | `tanggal_pengajuan_perubahan` | timestamp nullable | Waktu pengajuan RKAS Perubahan |
| | `catatan_pengajuan_perubahan` | text nullable | Catatan opsional pengajuan RKAS Perubahan |
| | `persetujuan_perubahan_oleh` | foreignId nullable → `users.id` (`nullOnDelete`) | User Kepala Sekolah yang mengesahkan RKAS Perubahan |
| | `tanggal_persetujuan_perubahan` | timestamp nullable | Waktu pengesahan RKAS Perubahan |
| | `catatan_persetujuan_perubahan` | text nullable | Catatan pengesahan atau revisi Kepala Sekolah untuk RKAS Perubahan |
| | `disahkan_otomatis_perubahan` | boolean default `false` | `true` jika disahkan otomatis tanpa akun Kepala Sekolah |

Nilai `status_persetujuan` dan `status_persetujuan_perubahan`:
- `draft` — belum diajukan (atau dikembalikan Kepala Sekolah untuk revisi, atau ditarik kembali oleh Bendahara).
- `menunggu_pengesahan` — telah diajukan Bendahara dan terdeteksi ada akun Kepala Sekolah (`rkas_approve`).
- `disetujui` — telah disahkan Kepala Sekolah (`disahkan_otomatis = false`, `persetujuan_*_oleh` terisi) atau disahkan otomatis karena tidak ada akun Kepala Sekolah (`disahkan_otomatis = true`).

---

## 2. Aturan Domain & Layanan (`PenganggaranApprovalService`)

1. **Deteksi Akun Kepala Sekolah:** menggunakan `PermissionService::hasAbility($candidate, 'rkas_approve')` pada akun lain (mengecualikan akun pengaju). Role `kepala_sekolah` memiliki `rkas_approve = true` secara bawaan.
2. **Ajukan (`POST /penganggaran/{id}/submit`):**
   - Body: `{ scope: 'rkas' | 'rkas_perubahan', catatan?: string }`.
   - Izin: modul `penganggaran` level `write`.
   - Validasi:
     - Dokumen belum berstatus `menunggu_pengesahan` / `disetujui`.
     - Minimal ada **1 rincian belanja** pada scope terkait (jika kosong tolak HTTP 422).
     - Tidak ada sesi **Pergeseran** berstatus `aktif` atau `menunggu_pengesahan` pada scope terkait.
     - Untuk `scope = rkas`, belum terkunci oleh keberadaan data RKAS Perubahan.
     - Total dianggarkan tidak wajib 100% pagu (peringatan lembut ditampilkan di UI modal, tetap boleh diajukan).
   - **Jika ADA akun Kepala Sekolah (`rkas_approve`):** status → `menunggu_pengesahan`, `disahkan_otomatis = false`, `catatan_persetujuan` lama dibersihkan, kirim notifikasi DB (`rkas_submitted`) + antrean live (`live_rkas_pending_approval` / `live_rkas_perubahan_pending_approval`) ke Kepala Sekolah.
   - **Jika TIDAK ADA akun Kepala Sekolah:** status langsung → `disetujui`, `disahkan_otomatis = true`, `persetujuan_oleh = null`, `tanggal_persetujuan = now()`.
3. **Tarik Pengajuan (`POST /penganggaran/{id}/withdraw`, `penganggaran:write`):**
   - Mengembalikan status `menunggu_pengesahan` → `draft`, membersihkan notifikasi unread pengajuan di Kepala Sekolah.
4. **Buka Kembali Draft (`POST /penganggaran/{id}/reopen`, `penganggaran:write`):**
   - Hanya diperbolehkan bila status `disetujui`, `disahkan_otomatis === true`, dan (untuk RKAS Awal) belum ada RKAS Perubahan. Mengembalikan status → `draft`.
5. **Sahkan (`POST /penganggaran/{id}/approve`, ability `rkas_approve`):**
   - Mencegah self-approval jika `$diajukanOleh === $approver->id` (HTTP 403).
   - Mengubah status → `disetujui`, `disahkan_otomatis = false`, menyimpan `persetujuan_*_oleh`, `tanggal_persetujuan_*`, `catatan_persetujuan_*`, membersihkan notif pengajuan, dan mengirim notif `rkas_approved` ke Bendahara.
6. **Minta Revisi (`POST /penganggaran/{id}/revise`, ability `rkas_approve`):**
   - Wajib mengisi `catatan`. Mencegah self-revise.
   - Mengembalikan status `menunggu_pengesahan` → `draft`, menyimpan catatan revisi ke `catatan_persetujuan` / `catatan_persetujuan_perubahan`, membersihkan notif pengajuan, dan mengirim notif `rkas_submission_revision_requested` ke Bendahara.
7. **Batalkan Pengesahan (`POST /penganggaran/{id}/unapprove`, ability `rkas_approve`):**
   - Mengembalikan `disetujui` → `draft` untuk `scope` terkait dan mengirim notif `rkas_unapproved` ke Bendahara.
8. **Kunci Mutasi Sementara Selama `menunggu_pengesahan`:**
   - Guard server-side `assertNotPendingApproval` pada mutasi `RkasController` (`store`, `updateGroup`, `destroyGroup`, `pullArkasRkas`), `RkasPerubahanController` (`salinDariRkas`, `store`, `update`, `deleteAll`, `pullArkasRkasPerubahan`), dan `RkasPergeseranService::start()`.
   - Setelah berstatus `disetujui`, pengeditan normal tetap fleksibel seperti perilaku SIKAS sebelumnya.

---

## 3. Antarmuka Pengguna Frontend

1. **`RkasApprovalBanner.tsx`** (digunakan pada `Rkas/Index.tsx` dan `RkasPerubahan/Index.tsx`):
   - Menerima `scope: 'rkas' | 'rkas_perubahan'`, `hasKepalaSekolahApprover`, `canApprove`, `canSubmit`, `itemsCount`, `isLockedByPerubahan`, `isPergeseranBusy`, `paguTotalRaw`, `dianggarkanTotal`.
   - **Status `draft`:**
     - Bendahara melihat tombol kanan **"Ajukan RKAS Awal"** / **"Ajukan RKAS Perubahan"** (atau **"Ajukan & Sahkan ..."** jika tanpa akun Kepala Sekolah). Modal menampilkan ringkasan Pagu vs Dianggarkan (peringatan lembut bila selisih ≠ 0) + catatan opsional. Bila sebelumnya dikembalikan Kepsek untuk revisi (`catatan_persetujuan` terisi pada status `draft`), catatan revisi tampil mencolok.
     - Kepala Sekolah melihat status *"Draft — Belum Diajukan Bendahara"*.
   - **Status `menunggu_pengesahan`:**
     - Kepala Sekolah melihat info pengaju, waktu, catatan Bendahara, serta tombol **"Sahkan RKAS Awal/Perubahan"** dan **"Minta Revisi"**.
     - Bendahara melihat info menunggu pengesahan + tombol **"Tarik Pengajuan"**; tombol mutasi di halaman RKAS/RKAS Perubahan dikunci sementara.
   - **Status `disetujui`:**
     - Jika disahkan Kepsek (`!disahkan_otomatis`): badge **"Disahkan Kepsek"** + nama/waktu/catatan Kepsek + tombol **Batalkan Persetujuan** (Kepsek).
     - Jika disahkan otomatis (`disahkan_otomatis`): badge **"Disahkan Otomatis (Tanpa Akun Kepsek)"** + tombol **Buka Kembali Draft** (Bendahara, bila belum terkunci RKAS Perubahan).
2. **`Penganggaran/Index.tsx` & `PenganggaranController.php`:**
   - Kartu Reguler membaca `status_persetujuan` & `disahkan_otomatis`; kartu Perubahan membaca `status_persetujuan_perubahan` & `disahkan_otomatis_perubahan`.
   - Badge menampilkan: **Draft**, **Menunggu Pengesahan**, **Disahkan Kepsek**, atau **Disahkan Otomatis**.

---

## 4. Pengujian & Quality Gates

- `tests/Feature/RkasSubmissionApprovalTest.php`: uji lengkap RKAS Awal & RKAS Perubahan (tanpa akun Kepsek auto-approve + reopen; dengan akun Kepsek submit → pending → lock 422 → withdraw → resubmit → revise → resubmit → approve; kemandirian status Awal vs Perubahan; RBAC & anti self-approval; notifikasi lonceng).
- Perbarui `tests/Feature/SmartNotificationTest.php` untuk selaras dengan antrean live `menunggu_pengesahan`.
- `php artisan migrate --force`, `vendor/bin/pint`, `composer test`, `npm run build`, dan `/code-review` dua sumbu.
