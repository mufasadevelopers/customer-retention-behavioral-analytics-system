-- Allow the same browser-generated session id on different tracked websites

ALTER TABLE customers DROP INDEX session_id;
ALTER TABLE customers ADD UNIQUE KEY unique_website_session (website_id, session_id);
