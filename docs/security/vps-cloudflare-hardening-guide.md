# Panduan Hardening VPS, Nginx & Cloudflare untuk `newSIKAS`

Dokumen ini melengkapi **Hardening Fase 1 & Fase 2** di sisi aplikasi agar server VPS produksi terlindungi berlapis (*defense-in-depth*) terhadap scraping/cloning otomatis, *brute-force*, eksploitasi unggahan, serta pencurian sesi — tanpa memengaruhi instalasi **lokal HTTP (Laragon / offline)**.

---

## 1. Checklist `.env` Produksi (VPS HTTPS)

Pastikan variabel berikut aktif pada berkas `.env` server produksi (jangan pernah komit `.env` ke Git):

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://sikas.sekolah.sch.id
FORCE_HTTPS=true

# Jika server berada di belakang Nginx / Cloudflare:
TRUSTED_PROXIES=*

# Keamanan Session Cookie (WAJIB untuk HTTPS VPS; kosongkan/false pada Laragon HTTP lokal!)
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

# Proteksi Keamanan Fase 1 & Fase 2
SECURITY_BLOCK_SCRAPERS=true
SECURITY_HEADERS_ENABLED=true
SECURITY_HSTS_ENABLED=true
SECURITY_HSTS_MAX_AGE=31536000
SECURITY_CSP_ENABLED=true
SECURITY_ROBOTS_TAG="noindex, nofollow, noai, noimageai"
SECURITY_2FA_MAX_ATTEMPTS=5
SECURITY_2FA_DECAY_SECONDS=900
```

> **Catatan Mode Lokal (Laragon HTTP):** Pada PC sekolah non-HTTPS (`http://localhost` atau IP LAN `http://192.168.x.x`), biarkan `FORCE_HTTPS=false` dan `SESSION_SECURE_COOKIE=false` (default) agar cookie sesi login tetap terkirim melalui HTTP lokal.

Setelah memperbarui `.env` di VPS, jalankan:
```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 2. Pemasangan Template Nginx Terhardening

Template siap pakai tersedia di [`nginx-newsikas-hardened.conf`](./nginx-newsikas-hardened.conf). Template ini sudah mencakup:
- Penyembunyian versi server (`server_tokens off` & `fastcgi_hide_header X-Powered-By`).
- Redirect paksa HTTP ke HTTPS (TLS 1.2 & TLS 1.3).
- Pemblokiran bot scraper / pengkloning web (*HTTrack*, *WebCopier*, *GPTBot*, *ClaudeBot*, *Bytespider*, dll.) sebelum menyentuh PHP-FPM.
- Penolakan akses dotfiles (`.env`, `.git`) serta berkas `.sql`, `.bak`, `.log`, `.rsv`, `composer.json`.
- Penonaktifan eksekusi PHP/PHAR di dalam `/storage/` + header `Content-Security-Policy` sandbox untuk berkas `.svg`.
- Rate limiting tingkat Nginx pada endpoint autentikasi (`/login`, `/forgot-password`, `/reset-password`) dan endpoint AI.

Validasi dan muat ulang konfigurasi di VPS Linux:
```bash
sudo nginx -t && sudo systemctl reload nginx
```

---

## 3. Pengaturan Cloudflare (Proteksi Edge & Anti-Scraping)

Jika domain sekolah diproksikan melalui Cloudflare (**Proxied / Orange Cloud**):

1. **SSL/TLS Mode:** Set ke **Full (Strict)** dengan sertifikat **Cloudflare Origin CA** di Nginx (valid hingga 15 tahun).
2. **Origin IP Protection (PENTING agar VPS tidak ditembak langsung):**
   - Konfigurasikan UFW / firewall VPS agar port `80` dan `443` **hanya menerima koneksi dari IP CIDR resmi Cloudflare** (daftar CIDR: `cloudflare.com/ips-v4` & `ips-v6`), bukan dari publik umum.
   - Aktifkan blok `set_real_ip_from` & `real_ip_header CF-Connecting-IP;` di `nginx-newsikas-hardened.conf` agar rate limiting Laravel & `ActivityLogger` mencatat IP klien asli.
3. **Security → Bots:**
   - Aktifkan **Bot Fight Mode** (paket Free) atau **Super Bot Fight Mode** (paket Pro).
   - Aktifkan **Block AI Bots / AI Scrapers & Crawlers**.
4. **Security → WAF (Custom Rules):**
   - Buat rule **Managed Challenge** untuk `/login`, `/forgot-password*`, `/reset-password*` ketika skor ancaman > 10 atau berasal dari jaringan ASN hosting/datacenter asing.
   - Opsional: aktifkan **Cloudflare Turnstile** di halaman login publik bila dibuka untuk internet luas.
5. **Security → Settings:**
   - Security Level: **Medium** atau **High**.
   - Aktifkan **Browser Integrity Check** & **Always Use HTTPS**.

---

## 4. Hardening Sistem Operasi VPS & Database PostgreSQL

1. **Izin Berkas & Kepemilikan:**
   ```bash
   chmod 600 /var/www/newsikas/.env
   chown -R www-data:www-data /var/www/newsikas/storage /var/www/newsikas/bootstrap/cache
   ```
2. **PostgreSQL Loopback Only:**
   - Pastikan `/etc/postgresql/*/main/postgresql.conf` menggunakan `listen_addresses = 'localhost'` agar port `5432` tidak terbuka ke internet.
3. **Firewall VPS (UFW) + Fail2ban:**
   ```bash
   sudo ufw default deny incoming
   sudo ufw default allow outgoing
   sudo ufw allow 22/tcp   # Disarankan batasi hanya dari IP admin / VPN
   sudo ufw allow 80/tcp   # Atau batasi khusus CIDR Cloudflare
   sudo ufw allow 443/tcp  # Atau batasi khusus CIDR Cloudflare
   sudo ufw enable
   ```
   - Pasang `fail2ban` dengan jail `sshd`, `nginx-limit-req`, dan `nginx-botsearch` untuk memblokir IP penyerang otomatis di level iptables.
4. **Kunci SSH:**
   - Nonaktifkan `PasswordAuthentication no` dan `PermitRootLogin no` di `/etc/ssh/sshd_config`; gunakan SSH key (`Ed25519`).
