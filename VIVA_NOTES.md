# Viva Notes

## One-Line Definition

CRAS is a web-based analytics system that tracks visitor behavior across integrated websites and helps business owners identify risky behavior patterns and take retention actions.

## Strong Points

- End-to-end working flow from tracking script to dashboard analytics
- Supports multiple websites for one business owner
- Works with WooCommerce, blog, and custom websites
- Tracks page views, clicks, forms, checkout activity, session duration, and blog engagement
- Provides explainable risk diagnosis instead of a black-box score
- Includes retention outreach through SMTP and email queue
- Uses role-based dashboard access
- Provides CSV/PDF reporting

## Honest Limitations

- Risk scoring is rule-based and AI-assisted, not a trained machine learning model in the current version
- Country lookup requires public IP geolocation and will not work fully on localhost
- Real email sending requires valid SMTP credentials
- Production deployment would require HTTPS, stronger privacy controls, cron jobs, and scaling work

## Recommended Wording

Use:

```text
AI-assisted, explainable, rule-based risk scoring
```

Avoid saying:

```text
Fully trained machine learning churn prediction model
```

## Likely Questions

Q: How does the system track visitors?

A: Each website receives a JavaScript tracking script. It captures configured events and sends them to the PHP tracking endpoint, where they are stored in MySQL.

Q: Can it track anonymous visitors?

A: Yes. Anonymous visitors are tracked by a generated session ID. If the visitor later provides an email through checkout, login, newsletter, or form, the system can attach identity data.

Q: How is risk calculated?

A: The system uses explainable behavior rules such as short exits, low engagement, checkout abandonment, repeated product views, and missing purchase completion.

Q: Why use rule-based scoring instead of black-box ML?

A: For this FYP version, explainability and transparency are important. Business owners can understand why a visitor is marked high risk.

Q: How are emails sent?

A: The business owner configures SMTP settings. Retention messages are queued and sent in batches.
