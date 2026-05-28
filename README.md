# Customer Retention and Behavioral Analytics System

Customer Retention and Behavioral Analytics System, also called CRAS, is a PHP/MySQL web application for tracking visitor behavior across business websites and helping business owners identify visitors who may disengage or abandon a purchase.

This project was developed as an FYP-II system for the Department of Software Engineering, The Islamia University of Bahawalpur.

## Core Features

- Multi-website management for WooCommerce, blog, and custom business sites
- Lightweight JavaScript tracking script for page views, clicks, forms, checkout activity, blog scroll depth, and session duration
- Visitor identity capture through login, checkout, newsletter, or contact forms
- Real-time dashboard updates for tracked visitors, events, and high-risk activity
- Explainable AI-assisted risk scoring using transparent rule-based behavior signals
- Visitor detail page with risk diagnosis and evidence
- Analytics reports with charts and CSV/PDF export
- Retention outreach module with SMTP settings, email queue, and personalized messages
- Role-based access for system owner and business owners
- Optional two-factor authentication support

## Technology Stack

- Frontend: HTML, CSS, JavaScript, Chart.js
- Backend: PHP
- Database: MySQL
- Server: Apache/XAMPP
- Tracking: JavaScript snippet + PHP collection endpoint

## Installation

1. Start Apache and MySQL from XAMPP.
2. Copy the project folder to:

```text
C:\xampp\htdocs\fyp
```

3. Create a MySQL database:

```sql
CREATE DATABASE customer_retention_system;
```

4. Import the schema:

```text
database/schema.sql
```

5. Confirm database settings in `config/db.php`:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'customer_retention_system');
```

6. Open the system:

```text
http://localhost/fyp/
```

## Basic Usage Flow

1. Register or log in as a business owner.
2. Add a website from the Websites page.
3. Configure tracking preferences for that website.
4. Copy the generated tracking script into the target website.
5. Visit the tracked website and perform actions such as page views, clicks, form submission, product view, cart, checkout, or blog reading.
6. Return to CRAS to view dashboard analytics, visitor records, risk diagnosis, and retention outreach options.

## WooCommerce / Blog Integration

The tracking script can be added manually to any website header. For WordPress-based demo websites, helper plugins are included:

- `setup-blog/cras-blog-tracking.php` adds optimized blog tracking.
- `setup-wordpress/dnk-coupon-guard.php` fixes the local WooCommerce demo coupon conflict.

For a real deployment, the tracking URL should be changed from localhost to the deployed CRAS domain.

## Important Notes

- The risk scoring is AI-assisted and explainable, but it is intentionally rule-based for transparency in this FYP version.
- Localhost IP addresses such as `127.0.0.1` and `::1` represent local test visitors. Country lookup requires a public IP and a geolocation provider.
- Real email delivery requires valid SMTP settings such as Gmail App Password, SendGrid, Mailgun, or business SMTP.
- Do not commit real SMTP passwords, app passwords, or production database credentials.

## Project Structure

```text
api/                 API endpoints and exports
assets/              CSS and static assets
config/              Database configuration
database/            SQL schema and migrations
includes/            Shared PHP helpers
pages/admin/         Dashboard, analytics, websites, visitors, reports, outreach
pages/auth/          Login and registration
tracking/            Behavior collection endpoint
setup-blog/          Optional WordPress blog tracking helper
setup-wordpress/     Optional WooCommerce demo helper
tools/               Local development utilities
```

## Educational Purpose

This repository is prepared for FYP-II demonstration and academic evaluation.
