# Videxpulse Push & PWA (WordPress Plugin)

[![WordPress](https://img.shields.io/badge/WordPress-6.2%2B-21759b.svg)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4.svg)](https://www.php.net/)
[![License: GPL v2+](https://img.shields.io/badge/License-GPL%20v2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

Connect your WordPress site to **[Videxpulse](https://videxpulse.cloud)** for Web Push Notifications, automatic new-post push alerts, custom opt-in bells, and Progressive Web App (PWA) support.

---

## Features

- **Web Push Notifications (VAPID & FCM)**: Integrates the bundled Videxpulse Web SDK (`assets/js/videxpulse-web-sdk.js`) with customizable opt-in bell and slide prompt managed from your Videxpulse Dashboard.
- **Automatic New-Post Push Alerts**: Automatically dispatches a broadcast push notification (with post title, excerpt, featured image, and permalink) when a post transitions to `publish`.
- **Per-Post Editor Metabox**: Lets authors opt in or out per post before publishing, with a last-pushed timestamp.
- **Progressive Web App (PWA) Integration**: Syncs your Videxpulse Web App Manifest, icons, theme colors, offline caching rules, wildcard cache exclusions, and custom PWA install banner.
- **Root-Scoped Service Worker (`/videxpulse-push-sw.js`)**: Automatically serves `/videxpulse-push-sw.js` at your site root with `Service-Worker-Allowed: /`—no manual FTP upload required.
- **Security & WordPress Standards**:
  - `ABSPATH` direct-access guards on every PHP file.
  - `manage_options` capability checks and WordPress nonces on all admin forms and post actions.
  - Strict sanitization (`sanitize_text_field`, `esc_url_raw`, `sanitize_key`) and late escaping (`esc_html`, `esc_attr`, `esc_url`).
  - Videxpulse **Secret Key** stays strictly on the WordPress server; visitors receive only short-lived publish tokens via `/wp-json/videxpulse/v1/token`.

---

## Requirements

- WordPress **6.2** or higher
- PHP **8.1** or higher
- A free or paid app on [videxpulse.cloud](https://videxpulse.cloud)

---

## Installation

### Option 1: Upload ZIP in WordPress Admin
1. Download or package `videxpulse-push-pwa.zip`.
2. In WordPress Admin, go to **Plugins → Add New → Upload Plugin**.
3. Upload the ZIP file and click **Install Now**, then **Activate Plugin**.

### Option 2: Install via Git
```bash
cd /path/to/wordpress/wp-content/plugins
git clone https://github.com/muraliwebworld/videxpulse-push-pwa.git
```
Then activate **Videxpulse Push & PWA** in **Plugins**.

---

## Configuration

1. Sign in to [videxpulse.cloud](https://videxpulse.cloud) and open **Quickstart & API** (or **App Settings**) to copy your **App ID**, **API Key**, and **Secret Key**.
2. In WordPress Admin, open **Settings → Videxpulse Push & PWA**.
3. Enter your **Videxpulse Server URL** (default `https://videxpulse.cloud`), **App ID**, **API Key**, and **Secret Key**.
4. Click **Save Settings**, then click **Test Connection** to verify short-lived SDK token minting.
5. Configure **Auto-Push on Post Publish**, post types, and notification templates (`{post_title}`, `{post_excerpt}`, `{site_name}`), or send a **Test Broadcast** directly from the settings page.

---

## Architecture & Endpoints

- **Frontend SDK Loader**: `assets/js/frontend-init.js` dynamically loads `assets/js/videxpulse-web-sdk.js` and calls `mountVidexpulsePrompt`.
- **Short-Lived Token Endpoint**: `GET /wp-json/videxpulse/v1/token` (`includes/class-vxp-rest.php`) mints a browser publish token server-side without exposing your Secret Key.
- **Service Worker Route**: `GET /videxpulse-push-sw.js` (`includes/class-vxp-frontend.php`) serves your Videxpulse Push + PWA Service Worker at root scope (`/`).

---

## Related Videxpulse Repositories

- **Web Push SDK**: https://github.com/muraliwebworld/videxpulse-push-notification-web-sdk
- **Android SDK**: https://github.com/muraliwebworld/videxpulse-push-notification-android-sdk
- **Android Example App**: https://github.com/muraliwebworld/videxpulse-demo-android-app-push-notification
- **iOS SDK**: https://github.com/muraliwebworld/videxpulse-push-notification-ios-sdk
- **iOS Example App**: https://github.com/muraliwebworld/videxpulse-demo-ios-app-push-notification

---

## License

This plugin is licensed under the **GPL v2 or later** (`GPL-2.0-or-later`).
