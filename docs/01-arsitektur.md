# EMAIL MANAGER — Rancangan Arsitektur

Status: DRAFT — menunggu persetujuan.

## 1. Ringkasan

Satu codebase PHP 8.4 (native, MVC sederhana) melayani dua bentuk distribusi:

| Bentuk | Frontend | Backend | Database |
|---|---|---|---|
| Web | Browser (PWA) | Apache/Nginx + PHP-FPM | MySQL 8.x |
| Desktop Windows | Tauri WebView2 (memuat UI yang sama) | PHP 8.4 sidecar (built-in server, port lokal acak) | MySQL 8.x lokal (portable) |

Prinsip: **satu API, satu skema DB, satu logika OAuth**. Desktop tidak punya implementasi OAuth/API terpisah.

## 2. Stack & Dependency

- PHP `>=8.4`, strict types, PSR-4 autoload via Composer.
- `google/apiclient:^2.18` — OAuth + Gmail API.
- `vlucas/phpdotenv:^5.6` — konfigurasi `.env`.
- Tanpa framework; router + DI container kecil buatan sendiri.
- MySQL 8.4, InnoDB, `utf8mb4_0900_ai_ci`.
- Frontend: Tailwind CSS (build via CLI, output statis), JS vanilla ES modules, Fetch API, SweetAlert2 (npm, disalin ke `public/assets/vendor`).
- PWA: `manifest.webmanifest` + service worker (cache app shell saja; data selalu dari API).
- Desktop: Tauri 2 (`/desktop`), WebView2, sidecar `php.exe`, secure storage via DPAPI (plugin `tauri-plugin-stronghold`/`keyring`).

## 3. Struktur Direktori

```
/app
  /Controllers        Api\*, Web\*
  /Models             Repository/ActiveRecord ringan (PDO)
  /Services
    /Google           GoogleClientFactory
    /OAuth            OAuthFlowService, TokenService, StateStore
    /Gmail            MessageService, LabelService, SendService, HistorySyncService, AttachmentService
    /Backup           BackupService, RestoreService, Crypto\BackupCipher
    /Security         Crypto\CredentialCipher, Csrf, RateLimiter, AuditLogger, SessionManager
    /Sync             SyncOrchestrator, Backoff
  /Middleware         Auth, Csrf, RateLimit, Json, SecurityHeaders
  /Helpers            Env, Json, Log, Str
/config               app.php, database.php, google.php, security.php
/database
  /migrations         *.sql berurutan + tabel schema_migrations
  /seeds              kategori sistem
/public               document root (index.php, .htaccess, assets, uploads)
/resources/views      layouts, dashboard, accounts, inbox, settings, auth
/routes               web.php, api.php, cli.php
/storage/logs|cache|backups|locks   (diblokir dari web)
/desktop              src-tauri
/bin                  migrate.php, worker.php, backup-cli.php
/docs
```

`storage/`, `/app`, `/config`, `/database`, `/resources` berada di luar document root di produksi; `.htaccess` + `public/index.php` front controller.

## 4. Lapisan & Alur Request

```
Browser/PWA ──HTTPS──> public/index.php
  → Middleware (SecurityHeaders → Session → Auth → CSRF → RateLimit)
  → Router (routes/api.php | routes/web.php)
  → Controller → Service → Model (PDO prepared) → MySQL
                 └──────> Google API (server-side only)
  → JSON response (API) / View (web)
```

- REST API ` /api/v1/...` — JSON, CSRF header `X-CSRF-Token`, sesi cookie `__Host-em_session` (HttpOnly, Secure, SameSite=Lax).
- Web shell dirender PHP, data diambil via Fetch ke API yang sama — tidak ada duplikasi logika.
- Error format seragam: `{ "ok": false, "error": { "code", "message", "details? } }`, HTTP status tepat.
- Semua respons API `Cache-Control: no-store` untuk data sensitif.

## 5. Modul Inti

### 5.1 OAuth & Token
- `OAuthFlowService`: start (state + PKCE S256, simpan hash state + verifier terenkripsi), callback (validasi state sekali pakai, tukar code, ambil `sub` + profil), upsert akun.
- `TokenService`: `getValidAccessToken(accountId)` — pakai access token jika sisa > 120 detik; jika tidak, ambil lock (`GET_LOCK('tok:<id>')`), refresh, enkripsi ulang, update. `invalid_grant` → status `needs_reauth`, bukan hapus akun.
- Backoff eksponensial untuk error 429/5xx Google: 1s, 2s, 4s, 8s, maks 3 percobaan per request; sync berikutnya dijadwalkan ulang.
- Client secret hanya di `.env`, tidak pernah dikirim ke browser.

### 5.2 Sinkronisasi
- Incremental via `users.history.list` dengan `startHistoryId` tersimpan (`google_accounts.last_history_id`).
- `historyId` kedaluwarsa (HTTP 404) → full sync terbatas (default: 500 pesan terbaru / 90 hari), bukan seluruh mailbox.
- Pagination `nextPageToken`, batch metadata (`format=metadata`, `metadataHeaders=From,To,Cc,Subject,Date`).
- Worker CLI `bin/worker.php` dijalankan cron tiap menit; memilih akun yang `next_run_at <= NOW()` dan belum berjalan; lock per akun mencegah tumpang tindih.
- Sync pertama = `initial`, sisanya `incremental`; semua tercatat di `sync_history`.

### 5.3 Email (cache vs live)
- Cache DB hanya metadata + snippet (maks 200 char). **Isi penuh, HTML, dan lampiran tidak disimpan permanen** — diambil live dari Gmail saat dibuka, attachment di-stream (proxy) saat diunduh.
- Semua aksi (read, star, archive, trash, spam, label, kirim) memanggil Gmail API lebih dulu; cache diperbarui setelah sukses.
- Compose: `messages.send` (raw MIME, base64url), attachment upload multipart, draft via `drafts.create/update/send`.
- Batas upload attachment dari aplikasi: 20 MB per file (Gmail 25 MB total pesan) — divalidasi server.

### 5.4 Backup & Restore
Format `.emgm.zip`:
```
manifest.json   -> format, version, kdf(alg=argon2id13, salt, opslimit, memlimit), nonce, aad_sha256, created_at, app_version, includes_credentials
data.enc        -> AES-256-GCM( gzip(JSON payload) )
```
- Kunci: `sodium_crypto_pwhash(32, password, salt, opslimit=3, memlimit=256MB, ALG_ARGON2ID13)`.
- AAD = byte `manifest.json`; GCM tag 16 byte disimpan di akhir `data.enc`.
- Payload: daftar akun (email, nama, nickname, kategori, urutan, default, pengaturan), preferensi aplikasi, kredensial OAuth **terenkripsi ulang dengan kunci turunan backup** bila `includes_credentials=true`.
- Mode aman: `includes_credentials=false` → akun dipulihkan dengan status `needs_reauth`, data tidak dihapus.
- Restore: validasi struktur + checksum → preview akun → pilih akun → transaksi DB → re-enkripsi dengan `APP_KEY` aktif → cek/refresh token per akun → tampilkan hasil per akun.
- Backup disimpan di `storage/backups` dengan nama acak + hash; unduh sekali via endpoint ber-otorisasi; tidak ada akses langsung web.

### 5.5 Keamanan
- Login aplikasi: Argon2id (`password_hash(PASSWORD_ARGON2ID)`), rate limit 5 gagal/15 menit per IP+email.
- Sesi: `session_regenerate_id(true)` saat login, idle timeout (default 120 menit), absolut 14 hari, tabel `user_sessions` untuk revoke semua perangkat.
- CSRF: token per sesi + rotasi saat login; header wajib untuk semua request non-GET.
- Kredensial OAuth: AES-256-GCM, nonce 12 byte acak per record, AAD = `account:<id>|user:<id>|v:<key_version>`; `APP_KEY` 32 byte di `.env` (web) / DPAPI (desktop), terpisah dari DB.
- Audit log untuk: login, logout, tambah/hapus akun, reconnect, disconnect, backup, restore, perubahan pengaturan sensitif.
- Header: CSP ketat (nonce untuk script inline minimal), `X-Frame-Options: DENY`, `Referrer-Policy`, HSTS di produksi.
- Upload: validasi MIME via finfo, whitelist ekstensi, nama acak, disimpan di luar web root atau diakses via controller.

## 6. Kontrak API (ringkas)

```
POST   /api/v1/auth/login | logout | logout-all
GET    /api/v1/auth/me

GET    /api/v1/dashboard
GET    /api/v1/accounts
POST   /api/v1/accounts/oauth/start        -> { auth_url }
GET    /oauth/google/callback              (redirect, bukan API)
PATCH  /api/v1/accounts/{id}
DELETE /api/v1/accounts/{id}?revoke=1
POST   /api/v1/accounts/{id}/reconnect
POST   /api/v1/accounts/{id}/disconnect
POST   /api/v1/accounts/reorder
GET    /api/v1/accounts/{id}/auth-status

GET    /api/v1/messages?account_ids=&folder=&q=&page=&per_page=
GET    /api/v1/messages/{accountId}/{messageId}
POST   /api/v1/messages/{accountId}/{messageId}/modify
POST   /api/v1/messages/{accountId}/{messageId}/trash|untrash
POST   /api/v1/messages/send
POST   /api/v1/messages/{accountId}/drafts
GET    /api/v1/attachments/{accountId}/{messageId}/{attachmentId}

GET    /api/v1/search
POST   /api/v1/sync/run | /api/v1/accounts/{id}/sync
GET    /api/v1/sync/history

POST   /api/v1/backup            -> membuat file, return id
GET    /api/v1/backups
GET    /api/v1/backups/{id}/download
POST   /api/v1/restore/preview
POST   /api/v1/restore/apply

GET/PUT /api/v1/settings
GET    /api/v1/audit-logs
```

## 7. Desktop (Tauri)

- Tauri 2 membungkus UI yang sama; saat start: cek MySQL lokal → jalankan migrasi → spawn sidecar `php -S 127.0.0.1:<port acak> -t public` → inject `APP_KEY` dari DPAPI via environment proses.
- Port acak + token lokal (`DESKTOP_TOKEN`) untuk mencegah proses lain memanggil API lokal.
- Notifikasi desktop via plugin notification; background sync mengandalkan worker yang dijalankan scheduler internal aplikasi (bukan Windows Service) — sesuai izin pengguna.
- PWA tetap bisa dipasang dari deployment web; keduanya memakai API yang sama.

## 8. Keputusan yang Perlu Disetujui

1. **DB desktop**: MySQL portable lokal (disarankan, konsisten) vs SQLite (lebih ringan, perlu abstraksi query).
2. **Google OAuth client**: tipe *Web application* untuk web+desktop (disarankan) vs client terpisah per platform.
3. **Scope**: `mail.google.com`, `gmail.modify`, `gmail.send`, `drive`, `openid`, `email`, `profile` — butuh verifikasi Google untuk produksi publik (restricted scopes). Mode testing dibatasi 100 user test.
4. **Backup default**: sertakan kredensial terenkripsi (disarankan) dengan opsi "tanpa kredensial".
5. **Retensi cache email**: metadata saja + TTL 30 hari (disarankan) vs simpan isi penuh.
