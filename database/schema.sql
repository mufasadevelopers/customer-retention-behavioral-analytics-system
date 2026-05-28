-- Customer Retention and Behavioral Analytics System Database Schema

CREATE DATABASE IF NOT EXISTS customer_retention_system;
USE customer_retention_system;

-- Admin/Business Owner Table
CREATE TABLE IF NOT EXISTS admins (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    business_name VARCHAR(100),
    role ENUM('owner', 'business_owner') DEFAULT 'business_owner',
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    twofa_secret VARCHAR(32) DEFAULT NULL,
    twofa_enabled TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Website Configuration Table (for tracking scripts)
CREATE TABLE IF NOT EXISTS websites (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    website_name VARCHAR(100) NOT NULL,
    website_url VARCHAR(255) NOT NULL,
    tracking_code VARCHAR(50) UNIQUE NOT NULL,
    track_pageviews TINYINT(1) DEFAULT 1,
    track_clicks TINYINT(1) DEFAULT 1,
    track_forms TINYINT(1) DEFAULT 1,
    track_ecommerce TINYINT(1) DEFAULT 1,
    capture_email_popup TINYINT(1) DEFAULT 0,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

-- Customers Table (users from integrated websites)
CREATE TABLE IF NOT EXISTS customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    website_id INT NOT NULL,
    session_id VARCHAR(100) NOT NULL,
    external_id VARCHAR(100),
    name VARCHAR(150),
    email VARCHAR(150),
    ip_address VARCHAR(45),
    user_agent VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    UNIQUE KEY unique_website_session (website_id, session_id)
);

-- Behavior Events Table
CREATE TABLE IF NOT EXISTS behavior_events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT NOT NULL,
    website_id INT NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    event_data TEXT,
    page_url VARCHAR(255),
    session_duration INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE
);

-- Engagement Metrics Table (daily aggregated)
CREATE TABLE IF NOT EXISTS engagement_metrics (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT NOT NULL,
    website_id INT NOT NULL,
    date DATE NOT NULL,
    page_views INT DEFAULT 0,
    sessions INT DEFAULT 0,
    total_duration INT DEFAULT 0,
    avg_duration INT DEFAULT 0,
    last_activity TIMESTAMP NULL,
    churn_risk_score DECIMAL(5,2) DEFAULT 0.00,
    risk_level ENUM('low', 'medium', 'high') DEFAULT 'low',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    UNIQUE KEY unique_customer_date (customer_id, date)
);

-- Analytics Summary Table
CREATE TABLE IF NOT EXISTS analytics_summary (
    id INT PRIMARY KEY AUTO_INCREMENT,
    website_id INT NOT NULL,
    date DATE NOT NULL,
    total_customers INT DEFAULT 0,
    active_customers INT DEFAULT 0,
    total_sessions INT DEFAULT 0,
    total_page_views INT DEFAULT 0,
    avg_session_duration INT DEFAULT 0,
    churn_risk_customers INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (website_id) REFERENCES websites(id) ON DELETE CASCADE,
    UNIQUE KEY unique_website_date (website_id, date)
);

-- Admin Activity Log
CREATE TABLE IF NOT EXISTS admin_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

-- Admin Settings
CREATE TABLE IF NOT EXISTS admin_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    api_url VARCHAR(255) DEFAULT 'http://localhost/fyp',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

-- Notification Settings
CREATE TABLE IF NOT EXISTS notification_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    email_notifications TINYINT(1) DEFAULT 1,
    notify_high_risk TINYINT(1) DEFAULT 1,
    notify_daily_summary TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

-- Retention Email Campaigns
CREATE TABLE IF NOT EXISTS email_campaigns (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    target_segment ENUM('all', 'low', 'medium', 'high') DEFAULT 'high',
    status ENUM('draft', 'queued', 'sent') DEFAULT 'draft',
    queued_count INT DEFAULT 0,
    sent_count INT DEFAULT 0,
    failed_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS email_queue (
    id INT PRIMARY KEY AUTO_INCREMENT,
    campaign_id INT NOT NULL,
    customer_id INT NOT NULL,
    email VARCHAR(150) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    FOREIGN KEY (campaign_id) REFERENCES email_campaigns(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
);

-- SMTP Delivery Settings
CREATE TABLE IF NOT EXISTS smtp_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL UNIQUE,
    smtp_host VARCHAR(255) NOT NULL,
    smtp_port INT NOT NULL DEFAULT 587,
    smtp_encryption ENUM('tls', 'ssl', 'none') DEFAULT 'tls',
    smtp_username VARCHAR(255) NOT NULL,
    smtp_password TEXT NOT NULL,
    from_email VARCHAR(255) NOT NULL,
    from_name VARCHAR(150) DEFAULT 'Customer Retention System',
    reply_to VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);
