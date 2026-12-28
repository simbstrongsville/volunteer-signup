# Dev tests

Not in the plugin zip. Each prints `PASS`/`FAIL` lines and `ALL PASS` at the end.

## Local WordPress

wordpress.org downloads may be blocked in Claude's cloud container; GitHub
mirrors work:

```bash
git clone --depth 1 https://github.com/WordPress/wordpress wp-site
git clone --depth 1 https://github.com/WordPress/sqlite-database-integration sqlite
P=wp-site/wp-content/plugins/sqlite-database-integration
cp -R sqlite/packages/plugin-sqlite-database-integration $P
rm $P/wp-includes/database && cp -R sqlite/packages/mysql-on-sqlite/src $P/wp-includes/database
cp $P/db.copy wp-site/wp-content/db.php   # then replace the two {SQLITE_...} placeholders with $P and sqlite-database-integration/load.php
cd wp-site
wp config create --dbname=wp --dbuser=x --dbpass=x --skip-check   # add define('DISABLE_WP_CRON', true);
wp core install --url=http://localhost:8090 --title=Test --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
ln -s /path/to/volunteer-signup wp-content/plugins/volunteer-signup && wp plugin activate volunteer-signup
mkdir -p wp-content/mu-plugins && cp ../volunteer-signup/dev-tests/mail-catcher.php wp-content/mu-plugins/
wp user create helper helper@example.com --role=vsu_checkin_helper --user_pass=helper
php -S localhost:8090 -t .
```

(`wp` is the WP-CLI phar; add `--allow-root` when running as root.)

## Tests

| File | How | Checks |
| --- | --- | --- |
| `test-flow.php` | `wp eval-file dev-tests/test-flow.php` | Release schedule and windows, hold/expire, full shifts, confirm links (forged rejected), reminders once each and skipped when late, swap, cancel, check-in hours, overrides, no-shows, blast recipients, batching, unsubscribe, release blast. Wipes vsu data. Time travel through the `vsu_now` filter. |
| `seed-demo.php` | `wp eval-file dev-tests/seed-demo.php` | Not a test: wipes and seeds demo events, a "Concessions" group, a signup page and 5 volunteers. Prints the signup page URL. |
| `e2e.test.js` | `WP="wp --allow-root" WP_PATH=<site> node dev-tests/e2e.test.js http://localhost:8090 <signup page url>` (after seeding; needs Playwright) | Phone signup form (one form per shift, then several shifts at once with the bottom bar), confirmation email link, switch, cancel, coordinator notices, helper login lands on rosters, check-in, helper locked out of settings, shift editor, group sender, hours CSV. Screenshots go to `$SHOTS` (default `/tmp/vsu-shots`). |
| `checkin.test.js` | `WP="wp --allow-root" WP_PATH=<site> node dev-tests/checkin.test.js http://localhost:8090` (after seeding) | Phone check-in: login redirect, today's event opens, tap in/undo, unconfirmed gets confirmed, search, walk-in, second device syncs. |
| `mail-catcher.php` | mu-plugin | Stores mail in option `vsu_dev_mails` instead of sending. |
