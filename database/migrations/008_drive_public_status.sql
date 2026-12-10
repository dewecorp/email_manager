-- Status akses publik per file/folder Drive.

ALTER TABLE drive_files
    ADD COLUMN is_public TINYINT(1) NULL AFTER is_shared,
    ADD COLUMN public_role VARCHAR(20) NULL AFTER is_public;
