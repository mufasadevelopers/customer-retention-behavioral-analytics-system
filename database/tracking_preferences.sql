-- Per-website behavior tracking configuration

ALTER TABLE websites ADD COLUMN track_pageviews TINYINT(1) DEFAULT 1;
ALTER TABLE websites ADD COLUMN track_clicks TINYINT(1) DEFAULT 1;
ALTER TABLE websites ADD COLUMN track_forms TINYINT(1) DEFAULT 1;
ALTER TABLE websites ADD COLUMN track_ecommerce TINYINT(1) DEFAULT 1;
ALTER TABLE websites ADD COLUMN capture_email_popup TINYINT(1) DEFAULT 0;
