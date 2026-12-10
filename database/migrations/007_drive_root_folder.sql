-- Simpan ID folder root Drive per akun agar parent root-level dipetakan ke alias "root".

ALTER TABLE drive_sync_state
    ADD COLUMN root_folder_id VARCHAR(200) NULL AFTER page_token;
