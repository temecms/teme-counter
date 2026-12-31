# Teme Counter

Teme Counter is a free, first-party plugin for Teme 5.0 and later. It counts views and visitors on your own server without cookies, stored IP addresses, or an external service. Teme displays the counts in the content lists, the editor, and Home, and uses them for **Most read** sorting.

## Set up

1. Install `teme/counter` or add its folder to your site's configured plugin paths.
2. Enable **Teme Counter** in **Plugins** and agree to its capabilities.
3. If another enabled plugin also supplies figures, choose **Teme Counter** for **Figures (views and visitors)** in **Plugins → Provider choices**. When it is the only one, Teme uses it by itself.

Keep Teme's scheduler and queue workers running. The plugin folds completed minutes into daily totals using the site's time zone. Teme refreshes its figures separately, generally every 15 minutes.

## How visitors are counted

Teme gives the plugin a code for each reader, made from their address and browser with a secret that is new every day and then thrown away. The plugin never sees the address or the browser. It counts each code once a day, for the site and for each post, and deletes the codes when the day is over.

- Someone who comes on two days counts once on each, so a week's visitors are its days added up.
- People who share an address and use the same browser, as in an office, count as one.
- Someone who changes network, such as from home to mobile data, counts again.

## Settings

On the plugin's page, opened from **Plugins**, **Keep counts for** offers 3, 6, 13, or 25 months. The default is 13 months. A daily job removes totals older than the selected period.

**Delete all counts** removes every view and visitor the plugin has counted, and the numbers Teme shows of them, after asking you to confirm. It can't be undone.

## Known limits

- **Days before version 0.2** have views only. Visitors can't be counted afterwards.
- **Some bots are counted.** A bot that runs a page's scripts looks like a reader.

## Privacy notice

Copy this text to your site's privacy page. Update the retention period in the last sentence if you change the setting.

> This site counts how many times each page is read and by how many people, on its own server. It uses no cookies. To count you once a day, it makes a code from your address and browser, without keeping either, and deletes the code when the day is over. It doesn't count you if your browser asks not to be tracked or if you are signed in. Counts are kept for 13 months.

## Tests

From a Teme development checkout with a dedicated PostgreSQL test database, run `php artisan test /path/to/teme-counter/tests`.
