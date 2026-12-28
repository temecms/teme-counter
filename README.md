# Teme Counter

Teme Counter is a free, first-party plugin for Teme 1.23.1 and later. It counts views on your own server without cookies, stored IP addresses, or an external service. Teme displays the counts in the content lists, the editor, and Home, and uses them for **Most read** sorting.

## Set up

1. Install `teme/counter` or add its folder to your site's configured plugin paths.
2. Enable **Teme Counter** in **Plugins** and agree to its capabilities.
3. If another enabled plugin also supplies figures, choose **Teme Counter** for **Figures (views and visitors)** in **Plugins → Provider choices**. When it is the only one, Teme uses it by itself.

Keep Teme's scheduler and queue workers running. The plugin folds completed minutes into daily totals using the site's time zone. Teme refreshes its figures separately, generally every 15 minutes. Version 0.1 counts page views only.

## Settings

In **Settings → From plugins → Teme Counter**, **Keep counts for** offers 3, 6, 13, or 25 months. The default is 13 months. A daily job removes totals older than the selected period.

**Delete all counts** removes every view the plugin has counted, after asking you to confirm. It can't be undone. Teme keeps its own copy of recent figures, which the plugin can't clear, so old numbers can stay in the lists, the editor, Home and **Most read** for up to 30 days.

## Privacy notice

Copy this text to your site's privacy page. Update the retention period in the last sentence if you change the setting.

> This site counts how many times each page is read, on its own server. It uses no cookies, keeps no address or other detail about you, and doesn't count you if your browser asks not to be tracked or if you are signed in. Counts are kept for 13 months.

## Tests

From a Teme development checkout with a dedicated PostgreSQL test database, run `php artisan test /path/to/teme-counter/tests`.
