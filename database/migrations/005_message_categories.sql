-- Gmail-style inbox categories (Primary, Social, Promotions, Updates, Forums).
ALTER TABLE email_cache
  ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'primary' AFTER folder,
  ADD KEY idx_msg_account_category (google_account_id, category, internal_date DESC);

UPDATE email_cache
SET category = CASE
    WHEN label_ids IS NOT NULL AND JSON_CONTAINS(label_ids, '"CATEGORY_SOCIAL"') THEN 'social'
    WHEN label_ids IS NOT NULL AND JSON_CONTAINS(label_ids, '"CATEGORY_PROMOTIONS"') THEN 'promotions'
    WHEN label_ids IS NOT NULL AND JSON_CONTAINS(label_ids, '"CATEGORY_UPDATES"') THEN 'updates'
    WHEN label_ids IS NOT NULL AND JSON_CONTAINS(label_ids, '"CATEGORY_FORUMS"') THEN 'forums'
    ELSE 'primary'
END;
