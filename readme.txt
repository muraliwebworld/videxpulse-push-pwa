=== Videxpulse Push & PWA ===
Contributors: muralidharanramasamy
Tags: push notifications, web push, pwa, progressive web app, firebase, fcm, vapid, notifications
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send Web Push Notifications on new WordPress posts and enable installable Progressive Web App (PWA) features using Videxpulse.

== Description ==

**Videxpulse Push & PWA** connects your WordPress website to the [Videxpulse](https://videxpulse.cloud) Push Notification & PWA platform.

= Key Features =
* **Web Push Notifications**: Supports Web Push (VAPID) and Firebase Cloud Messaging (FCM) with customizable opt-in bell & slide prompt configured in your Videxpulse dashboard.
* **Automatic Post Push Alerts**: Automatically sends a broadcast push notification (with post title, excerpt, featured image, and permalink) when a post is published.
* **Per-Post Control**: Includes a post editor metabox so authors can opt in or out before publishing.
* **Progressive Web App (PWA) Support**: Automatically injects your Videxpulse Web App Manifest, theme color, Apple touch icons, offline Service Worker caching, wildcard cache exclusions, and custom PWA install banner.
* **Root-Scoped Service Worker**: Serves `/videxpulse-push-sw.js` directly from your WordPress site root with `Service-Worker-Allowed: /`—no manual FTP file upload required.
* **Security First**: Your Videxpulse Secret Key stays strictly on your WordPress server; visitors receive only short-lived publish tokens via `/wp-json/videxpulse/v1/token`.

== Installation ==

1. Upload the `videxpulse-push-pwa` folder to `/wp-content/plugins/` or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate **Videxpulse Push & PWA** through the **Plugins** menu in WordPress.
3. Go to **Videxpulse** in the WordPress admin sidebar and enter your Videxpulse **App ID**, **API Key**, and **Secret Key**.
4. Click **Test Connection** to verify credentials, then configure Auto-Push and PWA options.

== Frequently Asked Questions ==

= Where do I get my App ID, API Key, and Secret Key? =
Sign in to [videxpulse.cloud](https://videxpulse.cloud), select or create your app, and copy your credentials from **Quickstart & API** or **App Settings**.

= Is my Videxpulse Secret Key exposed to website visitors? =
No. Your Secret Key is stored server-side in WordPress options and is only used in server-to-server HTTPS requests to mint short-lived tokens or dispatch post notifications.

= Do I need to manually upload a Service Worker file? =
No. The plugin automatically serves `/videxpulse-push-sw.js` at your site root.

== Changelog ==

= 1.0.4 =
* Added **Default Visitor Topics** setting and post-level **Target Topic (Optional)** in the post editor metabox for Firebase & Web Push topic subscriptions and topic notifications.
* Updated Web SDK (`subscribeToTopics` / `unsubscribeFromTopics`) and `/wp-json/videxpulse/v1/token` (`topic` capability).

= 1.0.3 =
* Moved plugin settings to a dedicated top-level **Videxpulse** admin sidebar menu.
* Updated post editor push checkbox: enabled by default on new posts, automatically unchecked after publish, and opt-in for post updates (compatible with both Classic Editor and Block Editor).
* Added explanatory note under **Auto-Push on Post Publish** in plugin settings.

= 1.0.2 =
* Pass `tokenEndpoint` (`wp-json/videxpulse/v1/token`) in `frontend-init.js` instead of falling back to `/api/videxpulse/token`.
* Return `baseUrl`, `appId`, `publishToken`, and `expiresInSeconds` from `/wp-json/videxpulse/v1/token`.

= 1.0.1 =
* Preserve POST method and API credential headers across HTTP redirects in `VXP_PWA_Api_Client::post_json()` and trim API/Secret keys before sending.

= 1.0.0 =
* Initial release with Web Push opt-in, automatic post publish push notifications, root `/videxpulse-push-sw.js` Service Worker, and Videxpulse PWA integration.
