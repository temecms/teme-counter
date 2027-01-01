# Changelog

## 0.2.0 — 2027-01-01

It needs Teme 5.0.

- **Visitors are counted** beside views, for the site and for each post, each once a day. Teme gives the plugin a code for each reader that changes every day; the codes are deleted when the day is over (temecms/teme#1056). Days counted before the update have views only.
- **Delete all counts** clears the numbers on Teme's own screens too, at once (temecms/teme#1902).
- The privacy notice in the README says how visitors are told apart. If you copied the earlier one to your site, copy this one.

## 0.1.1 — 2026-12-28

- Require Teme 1.24 or later. 0.1.0 also named Teme 1.23, where it could not be installed.

## 0.1.0 — 2026-12-28

- Count first-party page views using Teme's beacon.
- Fold views into site and item totals for Teme's figures provider.
- Prune daily totals according to the site's retention setting.
- Delete all counts from the plugin's settings page, after a confirmation.
