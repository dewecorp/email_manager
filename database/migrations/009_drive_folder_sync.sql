-- Catatan waktu hydrate isi folder langsung dari Drive.
-- Dipakai agar folder yang dibuka berulang tidak memanggil Drive API terus-menerus.

CREATE TABLE IF NOT EXISTS drive_folder_sync (
    google_account_id BIGINT UNSIGNED NOT NULL,
    folder_id VARCHAR(191) NOT NULL,
    synced_at DATETIME NOT NULL,
    PRIMARY KEY (google_account_id, folder_id),
    CONSTRAINT fk_drive_folder_sync_account FOREIGN KEY (google_account_id)
        REFERENCES google_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
