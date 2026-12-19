# Volunteer Signup

WordPress plugin for volunteer signups at school music boosters events: events with timed shifts and spot limits, email-confirmed public signups, reminders with cancel/switch links, a release schedule that opens signups only a few weeks ahead, email blasts to past volunteers, rosters with timestamped check-in, and per-volunteer hours with CSV export.

- Install: download `volunteer-signup.zip` from the [latest release](https://github.com/simbstrongsville/volunteer-signup/releases/latest) and upload it under Plugins > Add New > Upload Plugin. After that, updates show up in Dashboard > Updates like any other plugin.
- Use: see `readme.txt` (setup steps, roles).
- Develop: see `CLAUDE.md` (how it works, house rules, releases) and `dev-tests/README.md`.

No build step: plain PHP 7.4+ and a little vanilla JS. Email goes through `wp_mail()`, so an SMTP plugin such as WP Mail SMTP handles delivery.
