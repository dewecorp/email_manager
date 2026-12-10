# EMAIL MANAGER — Rancangan Database

MySQL 8.4, InnoDB, `utf8mb4`, `utf8mb4_0900_ai_ci`, semua waktu `DATETIME` UTC (aplikasi menampilkan sesuai zona pengguna).

## Prinsip

- Semua data akun Gmail terikat `user_id` (isolasi antar pengguna aplikasi).
- Kredensial OAuth dipisah dari cache email.
- Tidak menyimpan body email / blob lampiran permanen.
- Foreign key + index untuk semua kolom filter/sort.
- Migrasi berurutan di `database/migrations`, dicatat di `schema_migrations`.

## DDL

```sql
CREATE TABLE schema_migrations (
  version      VARCHAR(50) NOT NULL PRIMARY KEY,
  applied_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(120) NOT NULL,
  email          VARCHAR(254) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('owner','admin') NOT NULL DEFAULT 'owner',
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at  DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE user_sessions (
  id               CHAR(64) NOT NULL PRIMARY KEY,          -- sha256(session_id)
  user_id          BIGINT UNSIGNED NOT NULL,
  ip               VARBINARY(16) NULL,
  user_agent       VARCHAR(255) NULL,
  last_activity_at DATETIME NOT NULL,
  expires_at       DATETIME NOT NULL,
  revoked_at       DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sessions_user (user_id, revoked_at),
  KEY idx_sessions_expiry (expires_at),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE account_categories (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  name        VARCHAR(60) NOT NULL,
  slug        VARCHAR(60) NOT NULL,
  color       VARCHAR(7) NOT NULL DEFAULT '#64748b',
  is_system   TINYINT(1) NOT NULL DEFAULT 0,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_category_user_slug (user_id, slug),
  CONSTRAINT fk_categories_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE google_accounts (
  id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id               BIGINT UNSIGNED NOT NULL,
  google_sub            VARCHAR(64) NOT NULL,       -- Google account identifier (OIDC sub)
  email                 VARCHAR(254) NOT NULL,
  display_name          VARCHAR(150) NULL,
  nickname              VARCHAR(120) NULL,
  avatar_url            VARCHAR(500) NULL,
  category_id           BIGINT UNSIGNED NULL,
  sort_order            INT NOT NULL DEFAULT 0,
  is_default            TINYINT(1) NOT NULL DEFAULT 0,
  is_active             TINYINT(1) NOT NULL DEFAULT 1,
  connection_status     ENUM('connected','needs_reauth','disabled','error') NOT NULL DEFAULT 'connected',
  last_authenticated_at DATETIME NULL,
  last_sync_at          DATETIME NULL,
  last_history_id       BIGINT UNSIGNED NULL,
  last_error            TEXT NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_account_user_sub (user_id, google_sub),
  UNIQUE KEY uq_account_user_email (user_id, email),
  KEY idx_account_user_sort (user_id, sort_order),
  KEY idx_account_status (user_id, connection_status),
  KEY idx_account_sync (is_active, last_sync_at),
  CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_accounts_category FOREIGN KEY (category_id) REFERENCES account_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE oauth_credentials (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id  BIGINT UNSIGNED NOT NULL,
  access_token_enc   MEDIUMBLOB NULL,
  refresh_token_enc  MEDIUMBLOB NULL,
  access_expires_at  DATETIME NULL,
  refresh_expires_at DATETIME NULL,
  token_type         VARCHAR(32) NOT NULL DEFAULT 'Bearer',
  scope              TEXT NULL,
  key_version        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  refresh_fail_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_refreshed_at  DATETIME NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cred_account (google_account_id),
  CONSTRAINT fk_cred_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE account_settings (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id  BIGINT UNSIGNED NOT NULL,
  sync_enabled       TINYINT(1) NOT NULL DEFAULT 1,
  sync_interval_minutes INT UNSIGNED NULL,           -- NULL = ikut global
  notify_new_mail    TINYINT(1) NOT NULL DEFAULT 1,
  next_sync_at       DATETIME NULL,
  signature_html     TEXT NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_account (google_account_id),
  KEY idx_settings_next_sync (sync_enabled, next_sync_at),
  CONSTRAINT fk_settings_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE email_cache (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id BIGINT UNSIGNED NOT NULL,
  gmail_message_id  VARCHAR(32) NOT NULL,
  thread_id         VARCHAR(32) NOT NULL,
  history_id        BIGINT UNSIGNED NULL,
  from_name         VARCHAR(255) NULL,
  from_email        VARCHAR(254) NULL,
  to_emails         JSON NULL,
  cc_emails         JSON NULL,
  subject           VARCHAR(998) NULL,
  snippet           VARCHAR(255) NULL,
  internal_date     DATETIME(3) NOT NULL,
  is_unread         TINYINT(1) NOT NULL DEFAULT 0,
  is_starred        TINYINT(1) NOT NULL DEFAULT 0,
  is_important      TINYINT(1) NOT NULL DEFAULT 0,
  has_attachment    TINYINT(1) NOT NULL DEFAULT 0,
  label_ids         JSON NULL,
  folder            VARCHAR(20) NOT NULL DEFAULT 'inbox'
                    COMMENT 'inbox|sent|draft|archive|spam|trash|all',
  size_estimate     INT UNSIGNED NULL,
  cached_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_msg_account_message (google_account_id, gmail_message_id),
  KEY idx_msg_account_date (google_account_id, internal_date DESC),
  KEY idx_msg_account_folder (google_account_id, folder, internal_date DESC),
  KEY idx_msg_account_unread (google_account_id, is_unread, internal_date DESC),
  KEY idx_msg_thread (google_account_id, thread_id),
  CONSTRAINT fk_msg_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE email_attachments (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_cache_id     BIGINT UNSIGNED NOT NULL,
  gmail_attachment_id VARCHAR(400) NOT NULL,
  filename           VARCHAR(255) NOT NULL,
  mime_type          VARCHAR(120) NOT NULL,
  size_bytes         INT UNSIGNED NOT NULL DEFAULT 0,
  content_id         VARCHAR(255) NULL,
  is_inline          TINYINT(1) NOT NULL DEFAULT 0,
  KEY idx_att_email (email_cache_id),
  CONSTRAINT fk_att_email FOREIGN KEY (email_cache_id) REFERENCES email_cache(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE sync_history (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id BIGINT UNSIGNED NOT NULL,
  user_id           BIGINT UNSIGNED NOT NULL,
  type              ENUM('initial','incremental','manual','scheduled') NOT NULL,
  status            ENUM('running','success','partial','failed') NOT NULL DEFAULT 'running',
  started_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at       DATETIME NULL,
  duration_ms       INT UNSIGNED NULL,
  messages_fetched  INT UNSIGNED NOT NULL DEFAULT 0,
  history_id_from   BIGINT UNSIGNED NULL,
  history_id_to     BIGINT UNSIGNED NULL,
  error_message     TEXT NULL,
  KEY idx_sync_account_time (google_account_id, started_at DESC),
  KEY idx_sync_user_time (user_id, started_at DESC),
  CONSTRAINT fk_sync_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_sync_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE backup_history (
  id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id              BIGINT UNSIGNED NOT NULL,
  filename             VARCHAR(255) NOT NULL,
  file_path            VARCHAR(500) NOT NULL,
  size_bytes           BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256               CHAR(64) NOT NULL,
  includes_credentials TINYINT(1) NOT NULL DEFAULT 1,
  account_count        INT UNSIGNED NOT NULL DEFAULT 0,
  status               ENUM('created','restored','failed','deleted') NOT NULL DEFAULT 'created',
  restored_at          DATETIME NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_backup_user_time (user_id, created_at DESC),
  CONSTRAINT fk_backup_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE application_settings (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  setting_key   VARCHAR(100) NOT NULL,
  setting_value JSON NOT NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_user_key (user_id, setting_key),
  CONSTRAINT fk_appsettings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           BIGINT UNSIGNED NULL,
  google_account_id BIGINT UNSIGNED NULL,
  action            VARCHAR(100) NOT NULL,
  entity_type       VARCHAR(50) NULL,
  entity_id         VARCHAR(64) NULL,
  ip                VARBINARY(16) NULL,
  user_agent        VARCHAR(255) NULL,
  meta              JSON NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_user_time (user_id, created_at DESC),
  KEY idx_audit_action (action, created_at DESC),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_audit_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE oauth_states (
  id             CHAR(64) NOT NULL PRIMARY KEY,      -- sha256(state)
  user_id        BIGINT UNSIGNED NOT NULL,
  code_verifier_enc VARBINARY(512) NOT NULL,
  intent         ENUM('add_account','reconnect') NOT NULL DEFAULT 'add_account',
  target_account_id BIGINT UNSIGNED NULL,
  redirect_after VARCHAR(255) NULL,
  expires_at     DATETIME NOT NULL,
  consumed_at    DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_states_expiry (expires_at),
  CONSTRAINT fk_states_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_states_account FOREIGN KEY (target_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE rate_limits (
  bucket       VARCHAR(120) NOT NULL PRIMARY KEY,
  hits         INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at     DATETIME NOT NULL,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_rate_reset (reset_at)
) ENGINE=InnoDB;
```

## Catatan Desain

- `google_accounts.google_sub` dari klaim OIDC `sub` — stabil walau email berubah; duplikat dicegah `(user_id, google_sub)`.
- `connection_status` hanya `needs_reauth` saat refresh token invalid/dicabut; akun tidak dihapus otomatis.
- `last_history_id` disimpan di akun, bukan kredensial — memudahkan reset sinkronisasi tanpa menyentuh token.
- `email_cache` menyimpan `label_ids` JSON; kolom `folder` adalah hasil turunan untuk query cepat.
- `oauth_states` menyimpan verifier PKCE terenkripsi (bukan plaintext) dan sekali pakai.
- `rate_limits` berbasis DB agar konsisten web+desktop; pembersihan berkala oleh worker.
- Index komposit mengikuti pola query: daftar per akun+folder+tanggal, unread, pencarian cache lokal (opsional nanti).
- Retensi: worker menghapus `email_cache` > 30 hari (konfigurasi), `oauth_states` kedaluwarsa, `rate_limits` reset lama, sesi kedaluwarsa.

## Seed

- Kategori sistem per pengguna: Pribadi, Pekerjaan, Madrasah, Administrasi, Cadangan.
- Pengaturan default: `theme=light`, `language=id`, `sync_interval=5`, `notify_new_mail=true`, `per_page=50`, `session_idle_minutes=120`, `backup_include_credentials=true`.

## Tabel Drive Manager (migrasi `006_drive_manager.sql`)

- `drive_files` - cache metadata file/folder: `file_id`, `parent_id`, `name`, `mime_type`, `size`, `is_folder`, `is_trashed`, `is_starred`, `is_shared`, `is_public`, `public_role`, `shared_with_me`, `owner_email`, `modified_time`, `web_view_link`, `thumbnail_link`, `cached_at`. Unique `(google_account_id, file_id)`. `is_public`/`public_role` diisi dari permission `type=anyone` (migrasi `008_drive_public_status.sql`).
- `drive_sync_state` - `page_token` untuk `changes.list`, `root_folder_id` (ID folder root asli akun, dipetakan ke alias `root`), `last_sync_at`, `last_error`, `files_cached`.
- `drive_quota` - `limit_bytes`, `usage_bytes`, `usage_in_drive`, `usage_in_trash`, `refreshed_at`.
- `drive_folder_sync` - `(google_account_id, folder_id, synced_at)`, penanda hydrate isi folder langsung dari Drive (migrasi `009_drive_folder_sync.sql`).

Isi file tidak pernah disimpan; hanya metadata + link. Sinkronisasi pertama memakai `files.list` (non-trashed dan trashed), lalu incremental memakai `changes.getStartPageToken` + `changes.list`.