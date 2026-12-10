CREATE TABLE IF NOT EXISTS email_notifications (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_account_id  BIGINT UNSIGNED NOT NULL,
  user_id            BIGINT UNSIGNED NOT NULL,
  gmail_message_id   VARCHAR(64) NOT NULL,
  title              VARCHAR(255) NOT NULL,
  body               VARCHAR(500) NULL,
  is_read            TINYINT(1) NOT NULL DEFAULT 0,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, is_read, created_at),
  CONSTRAINT fk_notif_account FOREIGN KEY (google_account_id) REFERENCES google_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
