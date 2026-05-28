-- Sample Data for Testing
-- Run this after importing schema.sql

USE customer_retention_system;

-- Insert sample admin (password: admin123)
INSERT INTO admins (name, email, password, business_name) VALUES 
('Abdul Aziz', 'admin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Test Business');

-- Get the admin ID (assuming it's 1)
-- Insert sample websites
INSERT INTO websites (admin_id, website_name, website_url, tracking_code, status) VALUES 
(1, 'Test Website 1', 'https://example1.com', 'abc123def456ghi789', 'active'),
(1, 'Test Website 2', 'https://example2.com', 'xyz789uvw456rst123', 'active');

-- Insert sample customers
INSERT INTO customers (website_id, session_id, ip_address, user_agent) VALUES 
(1, 'sess_001_abc123', '192.168.1.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'),
(1, 'sess_002_def456', '192.168.1.2', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)'),
(1, 'sess_003_ghi789', '192.168.1.3', 'Mozilla/5.0 (iPhone; CPU iPhone OS 14_0 like Mac OS X)'),
(2, 'sess_004_jkl012', '192.168.1.4', 'Mozilla/5.0 (Linux; Android 11)'),
(2, 'sess_005_mno345', '192.168.1.5', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');

-- Insert sample engagement metrics (last 7 days)
-- Customer 1: High risk (inactive, low engagement)
INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, churn_risk_score, risk_level) VALUES 
(1, 1, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 2, 1, 30, 30, 85.00, 'high'),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 1, 1, 15, 15, 85.00, 'high'),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 0, 0, 0, 0, 90.00, 'high'),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 0, 0, 0, 0, 95.00, 'high'),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 0, 0, 0, 0, 95.00, 'high'),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 0, 0, 0, 0, 100.00, 'high'),
(1, 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 0, 0, 0, 0, 100.00, 'high');

-- Customer 2: Medium risk
INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, churn_risk_score, risk_level) VALUES 
(2, 1, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 5, 2, 120, 60, 45.00, 'medium'),
(2, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 4, 1, 90, 90, 50.00, 'medium'),
(2, 1, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 3, 1, 60, 60, 55.00, 'medium'),
(2, 1, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 2, 1, 45, 45, 60.00, 'medium'),
(2, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 3, 1, 75, 75, 55.00, 'medium'),
(2, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 4, 2, 100, 50, 50.00, 'medium'),
(2, 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 5, 2, 130, 65, 45.00, 'medium');

-- Customer 3: Low risk (active, high engagement)
INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, churn_risk_score, risk_level) VALUES 
(3, 1, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 10, 4, 300, 75, 15.00, 'low'),
(3, 1, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 12, 5, 360, 72, 12.00, 'low'),
(3, 1, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 8, 3, 240, 80, 18.00, 'low'),
(3, 1, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 15, 6, 450, 75, 10.00, 'low'),
(3, 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 9, 4, 280, 70, 15.00, 'low'),
(3, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 11, 5, 330, 66, 12.00, 'low'),
(3, 1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 14, 5, 400, 80, 8.00, 'low');

-- Customer 4: Medium risk
INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, churn_risk_score, risk_level) VALUES 
(4, 2, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 6, 2, 150, 75, 40.00, 'medium'),
(4, 2, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 5, 2, 120, 60, 45.00, 'medium'),
(4, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 4, 1, 90, 90, 50.00, 'medium'),
(4, 2, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 3, 1, 60, 60, 55.00, 'medium'),
(4, 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 5, 2, 110, 55, 45.00, 'medium'),
(4, 2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 6, 2, 140, 70, 40.00, 'medium'),
(4, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 4, 1, 80, 80, 50.00, 'medium');

-- Customer 5: Low risk
INSERT INTO engagement_metrics (customer_id, website_id, date, page_views, sessions, total_duration, avg_duration, churn_risk_score, risk_level) VALUES 
(5, 2, DATE_SUB(CURDATE(), INTERVAL 7 DAY), 8, 3, 200, 67, 20.00, 'low'),
(5, 2, DATE_SUB(CURDATE(), INTERVAL 6 DAY), 10, 4, 280, 70, 15.00, 'low'),
(5, 2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), 7, 3, 180, 60, 22.00, 'low'),
(5, 2, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 9, 4, 250, 63, 18.00, 'low'),
(5, 2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 11, 4, 320, 80, 12.00, 'low'),
(5, 2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 8, 3, 210, 70, 18.00, 'low'),
(5, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 12, 5, 350, 70, 10.00, 'low');

-- Sample behavior events
INSERT INTO behavior_events (customer_id, website_id, event_type, event_data, page_url) VALUES 
(1, 1, 'pageview', '{"page": "/home"}', 'https://example1.com/home'),
(1, 1, 'click', '{"element": "button", "text": "Learn More"}', 'https://example1.com/home'),
(2, 1, 'pageview', '{"page": "/products"}', 'https://example1.com/products'),
(2, 1, 'pageview', '{"page": "/contact"}', 'https://example1.com/contact'),
(3, 1, 'pageview', '{"page": "/home"}', 'https://example1.com/home'),
(3, 1, 'pageview', '{"page": "/blog"}', 'https://example1.com/blog'),
(3, 1, 'pageview', '{"page": "/pricing"}', 'https://example1.com/pricing'),
(3, 1, 'click', '{"element": "button", "text": "Sign Up"}', 'https://example1.com/pricing');
