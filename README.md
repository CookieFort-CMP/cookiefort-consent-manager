# CookieFort Consent Manager

WordPress plugin that connects a site to [CookieFort](https://cookiefort.com) with a Property ID and injects the consent widget. When the property is in GA4 mode, it also loads `gtag.js` with a denied Consent Mode default until the visitor chooses. If the WP Consent API plugin is active, CookieFort registers with it and copies the visitor's choice into its categories.

- Version: 1.0.4
- License: GPL-2.0-or-later
- WordPress.org: https://wordpress.org/plugins/cookiefort-consent-manager/
- Requires WordPress 6.0+ and PHP 7.4+

Install from the WordPress plugin directory, then enter your Property ID in the CookieFort admin menu.
