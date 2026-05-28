-- Create the Super Owner Account
-- Run this SQL to create your owner account

USE customer_retention_system;

INSERT INTO admins (name, email, password, business_name, role, status) VALUES 
('System Owner', 'owner@admin.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'CRAS HQ', 'owner', 'active');

-- Password for this account is: admin123
