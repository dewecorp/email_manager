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
  id                CHAR(64) NOT NULL PRIMARY KEY,
  user_id           BIGINT UNSIGNED NOT NULL,
  code_verifier_enc VARBINARY(512) NOT NULL,
  intent            ENUM('add_account','reconnect') NOT NULL DEFAULT 'add_account',
  target_account_id BIGINT UNSIGNED NULL,
  redirect_after    VARCHAR(255) NULL,
  expires_at        DATETIME NOT NULL,
  consumed_at       DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_states_expiry (expires_at),
  CONSTRAINT fk_states_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_states_account FOREIGN KEY (target_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE rate_limits (
  bucket     VARCHAR(120) NOT NULL PRIMARY KEY,
  hits       INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at   DATETIME NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_rate_reset (reset_at)
) ENGINE=InnoDB;
