# Instalasi & Menjalankan (Fase 1)

## Prasyarat

- PHP 8.2+ dengan ekstensi: `curl, json, mbstring, openssl, pdo_mysql, sodium, zip, intl, fileinfo`
- Composer 2.x
- MySQL 8.x (Laragon)
- Node.js 20+ (hanya untuk build aset)

## Langkah

```bash
cd D:\laragon\www\email_manager
composer install
npm install
npm run build

# 1. Konfigurasi
copy .env.example .env
php -r "echo base64_encode(random_bytes(32));"   # tempel ke APP_KEY
# isi DB_*, ADMIN_EMAIL, ADMIN_PASSWORD, GOOGLE_* di .env

# 2. Database
php bin/migrate.php
php bin/seed.php

# 3. Akses lewat Apache Laragon
# Subfolder otomatis: http://localhost/email_manager (tanpa port)
```

Buka `http://localhost/email_manager` → login dengan `ADMIN_EMAIL` / `ADMIN_PASSWORD` dari `.env`.

> Setelah login pertama, ganti password admin. Fitur ganti password menyusul di Fase 7.

## Produksi (Apache/Nginx)

- Document root harus menunjuk ke `public/`, bukan root proyek.
- `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`, `APP_URL=https://domain`.
- Pastikan `storage/`, `app/`, `config/`, `.env` tidak dapat diakses dari web.
- Folder `storage/sessions` harus ada dan writable (755/775). Sesi disimpan di sana; PHP GC dimatikan agar hosting tidak memutus sesi sebelum batas idle.
- Idle logout 120 menit (rolling). Cek di `/api/v1/health` → `session.idle_minutes`, `gc_maxlifetime`, `custom_save_path`, `save_path_writable`.
- Aktifkan HTTPS. `GOOGLE_REDIRECT_URIhttps://domain/oauth/google/callback` harus terdaftar di Google Cloud Console.

### cPanel / shared hosting

Domain menampilkan halaman default cPanel karena document root tidak punya file index.
Proyek sudah menyertakan `index.php` di root sebagai front controller cadangan.

1. Unggah **seluruh isi proyek** ke `public_html` (termasuk file tersembunyi `.htaccess` dan `.env`).
   Di cPanel File Manager aktifkan **Settings → Show Hidden Files (dotfiles)** sebelum upload.
2. Set `APP_URL=https://domain` (tanpa subfolder) lalu sesuaikan `DB_*`, `APP_KEY`, `ADMIN_*`, `GOOGLE_*`.
3. Idealnya ubah **Document Root** domain ke `public_html/public` (cPanel → Domains).
   Jika tidak bisa diubah, `index.php` di root otomatis meneruskan request ke `public/index.php`.
4. Jalankan `php bin/migrate.php` dan `php bin/seed.php` lewat Terminal cPanel atau cron sekali jalan.

> Peringatan keamanan: bila `.htaccess` root tidak ikut terunggah, file `.env`, `storage/`, dan `app/`
> bisa diakses langsung dari browser. Pastikan `.htaccess` ada, atau pindahkan proyek ke luar
> `public_html` dan arahkan Document Root ke folder `public/`.

## Perintah

| Perintah | Fungsi |
|---|---|
| `php bin/migrate.php` | Terapkan migrasi baru |
| `php bin/seed.php` | Buat owner + kategori + pengaturan default (idempoten) |
| `php bin/seed.php --reset-password` | Setel ulang password owner dari `ADMIN_PASSWORD` di `.env` |
| `php bin/reset-password.php --email=... --password=...` | Setel ulang password user (bcrypt, cabut semua sesi) |
| `npm run build` | Build Tailwind + salin SweetAlert2 |
| `npm run dev:css` | Watch CSS saat mengembangkan UI |

> `public/assets/css/app.css` adalah hasil build dan **wajib ikut di-commit**.
> Tanpa file itu (mis. zip dari repo tanpa build), UI tampil tanpa style/scroll.
> `public/assets/vendor/` tetap tidak di-commit; di hosting jalankan `npm run build`
> atau unggah hasilnya sekali.

## Struktur Saat Ini

- `app/Core` — router, request/response, container, config, view, logger.
- `app/Controllers` — Auth, Dashboard, Page, Health.
- `app/Middleware` — Auth, CSRF, SecurityHeaders.
- `app/Security` — session, CSRF, rate limiter, audit, `CredentialCipher` AES-256-GCM.
- `app/Services/OAuth` — `GoogleOAuthService`, `StateStore` (PKCE), `TokenService` (refresh otomatis).
- `app/Services` — `AccountService`, `CategoryService`.
- `app/Helpers` — fungsi global + ikon SVG.
- `database/migrations` — 3 migrasi (14 tabel).
- `resources/views` — layout, login, dashboard, akun, auth manager, placeholder.
- `public` — front controller + aset.

## Uji Fase 1

1. `php bin/migrate.php` → semua tabel dibuat.
2. `php bin/seed.php` → user owner + 5 kategori + 7 pengaturan.
3. Buka `/login` → halaman tampil.
4. Login salah 6x → HTTP 429.
5. Login benar → `/dashboard`, statistik 0, empty state akun.
6. Refresh halaman → sesi bertahan.
7. Logout → kembali ke `/login`.
8. Logout semua perangkat → sesi lain langsung invalid.
9. `curl /api/v1/health` → `{"ok":true,...}`.
10. POST tanpa header `X-CSRF-Token` → HTTP 419.

## Konfigurasi Google OAuth

Kredensial diatur dari dashboard, bukan `.env`.

1. Masuk sebagai owner/admin → **Pengaturan → Integrasi Google OAuth**.
2. Ikuti panduan di halaman tersebut (sudah memuat tautan langsung ke Google Cloud Console):
   - Buat/pilih project, aktifkan **Gmail API** dan **Google Drive API**. Tanpa Drive API, sinkronisasi Drive gagal `403 accessNotConfigured`.
   - Isi **OAuth consent screen** (External/Internal, test users bila masih Testing).
   - Buat OAuth client ID tipe **Web application**.
   - Daftarkan **Authorized redirect URI** persis seperti kolom Redirect URI di form, misalnya `https://domain-anda/oauth/google/callback` atau `http://localhost/email_manager/oauth/google/callback` untuk lokal.
   - Salin **Client ID** dan **Client secret** ke form, lalu **Simpan Kredensial**.
3. Nilai disimpan di `storage/config/google_oauth.json` dengan secret terenkripsi AES-256-GCM (`APP_KEY`). Folder `storage` tidak ikut ditimpa saat update.
4. `.env` hanya fallback: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`. Tombol **Hapus dari Dashboard** kembali memakai nilai ini.
5. Pastikan `APP_URL` sama dengan origin yang dipakai.
6. Tambahkan akun lewat `/accounts`. Jika belum dikonfigurasi, tombol tambah akun otomatis dinonaktifkan.

## Uji Fase 2

1. `php tests/phase2.php` → enkripsi, tamper detection, AAD, state sekali pakai.
2. `tests/phase2.ps1` → proteksi API, halaman akun/auth manager, kategori CRUD, CSRF, validasi.
3. Dengan kredensial Google asli: tambah akun → cek tabel `google_accounts` dan `oauth_credentials` (blob, bukan plaintext).
4. Tambah akun yang sama → tidak ada duplikat, token diperbarui.
5. Reconnect akun yang masih valid → ditolak (`already_connected`).
6. Authentication Manager menampilkan status token tanpa nilai token.
7. Disconnect → kredensial lokal dihapus, akun tetap ada, status `needs_reauth`.
8. Hapus akun → baris akun, kredensial, cache, dan pengaturan ikut terhapus.

> Catatan: pengujian penuh OAuth butuh client ID/secret Google. Tanpa itu, seluruh alur lain tetap diuji dan tombol OAuth menampilkan pesan konfigurasi.

## Uji Fase 3

1. `php tests/phase3.php` → MIME builder, sanitizer HTML, mapper folder/alamat, cache, filter, pencarian, ownership, metadata lampiran.
2. `tests/phase3.ps1` → proteksi API pesan/label/sync, halaman inbox/pencarian/sinkronisasi, validasi ID, CSRF, pengiriman tanpa akun.
3. Dengan akun Gmail asli: `/sync` → **Sinkronkan semua** → daftar pesan muncul di `/inbox` dengan penanda akun.
4. Klik email → isi penuh dimuat live dari Gmail, status unread berubah, gambar eksternal diblokir sampai tombol **Tampilkan gambar** ditekan.
5. Balas/teruskan/kirim email + lampiran → pesan benar-benar terkirim di akun Gmail asli; lampiran > 20 MB per file atau > 25 MB total ditolak.
6. Star/arsip/sampah/spam/label → status berubah di Gmail dan cache lokal ikut diperbarui.
7. `/accounts` → menu **Kelola label** → buat/ubah/hapus label user; label sistem tidak dapat diubah.
8. Jalankan `php bin/worker.php --limit=5` → akun yang jatuh tempo tersinkron, riwayat tercatat di `/sync`.

### Cron worker (produksi)

```
*/5 * * * * php /path/email_manager/bin/worker.php --limit=20
```

Windows Task Scheduler: buat tugas tiap 5 menit dengan aksi `php.exe D:\path\email_manager\bin\worker.php --limit=20`.
