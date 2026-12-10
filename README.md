# Teme Counter

Teme Counter is a free, first-party plugin for Teme 1.23 and later in the 1.x series. It counts views on your own server without cookies, stored IP addresses, or an external service. Teme displays the counts in the content lists, the editor, and Home, and uses them for **Most read** sorting.

## Set up

1. Install `teme/counter` or add its folder to your site's configured plugin paths.
2. Enable **Teme Counter** in **Plugins** and agree to its capabilities.
3. In **Plugins → Provider choices**, choose **Teme Counter** for **Figures (views and visitors)**.

Keep Teme's scheduler and queue workers running. The plugin folds completed minutes into daily totals using the site's time zone. Teme refreshes its figures separately, generally every 15 minutes. Version 0.1 counts page views only.

## Settings

In **Settings → From plugins → Teme Counter**, **Keep counts for** offers 3, 6, 13, or 25 months. The default is 13 months. A daily job removes totals older than the selected period.

## Privacy notice

Copy this text to your site's privacy page. Update the retention period in the last sentence if you change the setting.

> This site counts how many times each page is read, on its own server. It uses no cookies, keeps no address or other detail about you, and doesn't count you if your browser asks not to be tracked or if you are signed in. Counts are kept for 13 months.

## Tests

From a Teme 1.23 development checkout with a dedicated PostgreSQL test database, run `php artisan test /path/to/teme-counter/tests`.
