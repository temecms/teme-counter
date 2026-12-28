# Teme findings

- [temecms/teme#1059](https://github.com/temecms/teme/issues/1059) — Fixed in Teme 1.23.1: settings buttons ask for confirmation. **Delete all counts** uses it. Teme 1.23.0 ignores `confirm` on these buttons, so the plugin requires 1.23.1.
- Not filed yet — A figures plugin can't tell Teme to clear its cached figures (`item_figures`). A sync asks for the last two days only, and days or items left out of the answer keep their old rows. After **Delete all counts**, old numbers can stay on Teme's screens for up to 30 days; the confirmation and the README say so.
- [temecms/teme#1056](https://github.com/temecms/teme/issues/1056) — The beacon needs a daily visitor code to count distinct visitors. Counter 0.1 supplies views only.
