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
  id               CHAR(64) NOT NULL PRIMARY KEY,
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
  google_sub            VARCHAR(64) NOT NULL,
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
  id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id     BIGINT UNSIGNED NOT NULL,
  sync_enabled          TINYINT(1) NOT NULL DEFAULT 1,
  sync_interval_minutes INT UNSIGNED NULL,
  notify_new_mail       TINYINT(1) NOT NULL DEFAULT 1,
  next_sync_at          DATETIME NULL,
  signature_html        TEXT NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_account (google_account_id),
  KEY idx_settings_next_sync (sync_enabled, next_sync_at),
  CONSTRAINT fk_settings_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;
