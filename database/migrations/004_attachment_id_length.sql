-- Gmail attachment IDs can be much longer than the original VARCHAR(400).
-- Store them as TEXT so caching never truncates or rejects a valid payload.
ALTER TABLE email_attachments
  MODIFY gmail_attachment_id TEXT CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
