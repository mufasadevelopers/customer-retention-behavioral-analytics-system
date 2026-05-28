-- Add new columns for 2FA and more features
ALTER TABLE admins ADD COLUMN twofa_secret VARCHAR(32) DEFAULT NULL;
ALTER TABLE admins ADD COLUMN twofa_enabled TINYINT(1) DEFAULT 0;