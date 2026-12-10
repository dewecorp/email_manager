-- Drive manager metadata cache.
-- Hanya metadata + link yang disimpan; isi file tetap di Google Drive.

CREATE TABLE drive_files (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id BIGINT UNSIGNED NOT NULL,
  file_id           VARCHAR(120) NOT NULL,
  parent_id         VARCHAR(120) NULL,
  name              VARCHAR(400) NOT NULL DEFAULT '',
  mime_type         VARCHAR(160) NOT NULL DEFAULT 'application/octet-stream',
  size              BIGINT UNSIGNED NULL,
  is_folder         TINYINT(1) NOT NULL DEFAULT 0,
  is_trashed        TINYINT(1) NOT NULL DEFAULT 0,
  is_starred        TINYINT(1) NOT NULL DEFAULT 0,
  is_shared         TINYINT(1) NOT NULL DEFAULT 0,
  shared_with_me    TINYINT(1) NOT NULL DEFAULT 0,
  owner_email       VARCHAR(254) NULL,
  modified_time     DATETIME NULL,
  created_time      DATETIME NULL,
  web_view_link     VARCHAR(1000) NULL,
  icon_link         VARCHAR(1000) NULL,
  thumbnail_link    VARCHAR(1000) NULL,
  mime_shortcut     VARCHAR(160) NULL,
  cached_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_drive_files_account_file (google_account_id, file_id),
  KEY idx_drive_files_parent (google_account_id, parent_id, is_trashed),
  KEY idx_drive_files_name (google_account_id, name),
  KEY idx_drive_files_modified (google_account_id, modified_time),
  KEY idx_drive_files_cached (google_account_id, cached_at),
  CONSTRAINT fk_drive_files_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE drive_sync_state (
  google_account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  page_token        VARCHAR(512) NULL,
  last_sync_at      DATETIME NULL,
  last_error        TEXT NULL,
  files_cached      INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_drive_sync_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE drive_quota (
  google_account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  limit_bytes       BIGINT UNSIGNED NULL,
  usage_bytes       BIGINT UNSIGNED NULL,
  usage_in_drive    BIGINT UNSIGNED NULL,
  usage_in_trash    BIGINT UNSIGNED NULL,
  refreshed_at      DATETIME NULL,
  CONSTRAINT fk_drive_quota_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;
