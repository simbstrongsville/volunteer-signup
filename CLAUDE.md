# CLAUDE.md

Guide for any Claude session working on this repo. Read it all before changing
anything. User-facing docs are `readme.txt` (shown in WordPress) and
`README.md`; this file is the "why" and the house rules.

## What this is

A WordPress plugin for volunteer signups on the school music boosters'
website (the same site that runs the `concession-menu-board` plugin). It:

- keeps **events** (a date, optional location/description) with **shifts**
  (name, description, start/end time, number of spots),
- shows open signups on any page via the shortcode `[volunteer_signups]`
  (e.g. in place of the old links on the concessions volunteer page),
- makes a public signup **final only after the email link is clicked**, so we
  know reminders will reach them,
- sends **reminders** with a cancel / switch-shift link,
- **releases** signups on a schedule (every 14 days, events up to 28 days
  out) because kids signed up two months ahead and then didn't show,
- **emails past volunteers** on each release, plus manual blasts,
- gives a **roster** per event with a timestamped **check-in**, and
  **hours / no-show history** per volunteer with CSV export.

## Wording (0.7.5, Bob's request)

- Text people see says **"sign up" / "sign ups"** (two words) everywhere,
  plugin name "Volunteer Sign Up". Code names (`vsu_signup*`, the
  `[volunteer_signups]` shortcode, folder, zip, repo, options) stay as they are.
  New readme sections are `== Volunteer Sign Up (x.y.z) ==`.

## Working rules (from Bob, the owner)

- Bob is the only developer. **Commit and push straight to `main`. No pull
  requests, no feature branches.**
- **Pushing a version bump to `main` publishes a release** that every site
  offers under Dashboard > Updates (see "Releases"). Only bump when you mean
  to ship. Docs-only or test-only changes don't need a bump.
- When you ship, bump the version in **both** places in `volunteer-signup.php`
  (`Version:` header and `VSU_VERSION`), the `Stable tag` in `readme.txt`,
  and add a short `== Volunteer Signup (x.y.z) ==` section at the end of
  `readme.txt` in plain language. Patch bump for fixes, minor for features.
- Bob talks in plain terms. Reply in plain language with where to click in
  WordPress; he isn't a PHP developer. He decides from screenshots: take them
  (phone 390 wide and desktop) for anything visual.
- The repo is **public**. Never commit real names, emails, phone numbers,
  site URLs, tokens or anything from the live site's database.
- Email goes through `wp_mail()` only. The site uses **WP Mail SMTP**; don't
  add another mail path. Don't hard-code a From address.
- No build step, no Composer, no npm. Plain PHP 7.4+ and vanilla ES5-style
  JS. Keep it that way.

## Releases and the WordPress updater

Same setup as concession-menu-board:

- `.github/workflows/release.yml` runs on every push to `main`: reads the
  version from the header and `VSU_VERSION`, **fails if they differ**, skips
  if release `v<version>` exists, otherwise lints PHP, runs
  `bin/build-zip.sh` and publishes release `v<version>` with asset
  `volunteer-signup.zip`.
- `.github/workflows/check.yml` lints and builds the zip on every push.
- `includes/updater.php`: header `Update URI: https://github.com/simbstrongsville/volunteer-signup`
  makes WordPress 5.8+ ask the `update_plugins_github.com` filter; we answer
  from `GET /repos/<repo>/releases/latest`, cached 6 h (1 h after an error)
  in site transient `vsu_github_release`. The asset name must stay
  `volunteer-signup.zip` with folder `volunteer-signup/` inside, or WordPress
  installs it as a different plugin. The plugin row has "Check for updates".
- The repo is public, so sites need no token (`VSU_GITHUB_TOKEN` in
  wp-config.php exists for a private repo).
- First install is by hand: download the zip from the latest release and
  upload it under Plugins > Add New > Upload Plugin.
- Updating keeps all data. Upgrade-only work runs off version checks in
  `vsu_maybe_upgrade()` (install.php): tables when `vsu_db_version` !=
  `VSU_DB_VERSION` (bump `VSU_DB_VERSION` whenever a table changes; dbDelta
  adds columns), roles when `vsu_roles_version` != `VSU_VERSION`.
- After a release, confirm it: `gh api repos/simbstrongsville/volunteer-signup/releases/latest`.

## Layout

```
volunteer-signup.php   Header, constants, caps, requires, activation
includes/
  install.php          Tables (dbDelta), roles, upgrade checks, login redirect
  settings.php         vsu_settings() + defaults, local-time helpers (vsu_now etc.)
  events.php           vsu_event CPT, vsu_group taxonomy, visibility/state
  data.php             Shifts, volunteers, signups: create/confirm/cancel/swap/check-in, link tokens
  mail.php             wp_mail wrapper, HTML layout, every automatic email
  calendar.php         Add to calendar: ?vsu=ics .ics download + Google Calendar link
  release.php          Release schedule (window maths, cron run, release-on-save)
  event-tools.php      Create / move / call off events from code, and a summary (used by concession-games)
  blast.php            Blast recipients, queue + one-minute tick, unsubscribe
  public.php           Shortcode, form handler, ?vsu=confirm|manage|unsubscribe pages
  multi.php            Several shifts at once: form, handler, batch emails and confirm
  checkin.php          Phone/tablet check-in page ?vsu=checkin, its admin-ajax calls, menu board ☰ link
  cron.php             15-minute cron: expire holds, reminders, auto release
  updater.php          GitHub release updates
  admin.php            Menu, notices, events list columns, "Copy with shifts"
  admin-groups.php     Signup groups: sender name / email per group
  admin-event.php      Event edit boxes (when/where, shifts editor, release)
  admin-roster.php     Rosters & check-in, walk-ins, roster CSV, vsu_send_csv()
  admin-volunteers.php Hours history, volunteer page, hours/signups CSV
  admin-blast.php      Blast compose / test / send, history
  admin-settings.php   Settings, release status, "Release now"
assets/  public.css (signup list + link pages), public.js (several shifts), admin.css, admin.js, checkin.css/js
dev-tests/  test-flow.php, e2e.test.js, seed-demo.php, mail-catcher.php (not in the zip)
bin/build-zip.sh
```

## Data model

- `vsu_event` (CPT, not public, UI under Volunteers): title, content =
  description (shown on the signup page and in emails). Meta `_vsu_date`
  (Y-m-d), `_vsu_location`, `_vsu_release_mode` (auto|now|hold),
  `_vsu_released_at` (local datetime; '' = not released). Capabilities all
  map to `vsu_manage`.
- `vsu_group` (taxonomy): which page an event shows on;
  `[volunteer_signups group="concessions"]` (slug, comma list ok).
- Table `{prefix}vsu_shifts`: event_id, name, description, start_at, end_at
  (full local datetimes on the event date; end <= start means past
  midnight), spots, sort. Changing the event date re-dates the shifts on save.
- Table `{prefix}vsu_volunteers`: email (unique, lowercase), name, phone,
  created_at, subscribed (blasts).
- Table `{prefix}vsu_signups`: shift_id, event_id, volunteer_id, status,
  source (web|admin), created_at, confirmed_at, cancelled_at, checked_in_at,
  checked_in_by (user id), reminded (bitmask), hours (override, NULL = shift
  length x spots), spots, comment, batch (several-shifts signup, '' = single).
- **All times are local site time** strings (`Settings > General` time
  zone). Use `vsu_now()` (filterable, tests time-travel with it), `vsu_ts()`,
  `vsu_local()`, never `time()` compared with stored strings.
- Deleting an event keeps its shifts and signups so hours history stays
  complete ("(deleted event)"). A shift with confirmed people can't be
  deleted from the editor.
- Options: `vsu_settings`, `vsu_last_release`, `vsu_release_log`,
  `vsu_blast_queue`, `vsu_blast_log`, `vsu_db_version`, `vsu_roles_version`.

## Signup lifecycle

- Form (admin-post `vsu_signup`, works logged out) -> status `pending`,
  holds a spot for `hold_minutes` (120) -> email with confirm link.
  Honeypot + 2-second minimum + 15/hour/IP rate limit. Emails from
  "Blocked email domains" (setting `blocked_domains`, one per line, also
  blocks subdomains; `vsu_email_blocked()`) are refused on the public form
  only; roster walk-in adds by staff are allowed (0.2.0). 0.9.0 (Bob's request): public.js
  flags a blocked domain while typing (`.vsu-email-warn` under the email
  box, submit held); the list rides on the shortcode's `data-vsu-blocked`,
  message `vsu_blocked_message()`. The server check stays. Same email + same
  shift again: resends the link (or says "already signed up"). Overlapping
  confirmed shift: refused.
- `?vsu=confirm&t=<token>`: confirms if there's still room (an `expired`
  signup can still confirm if the shift isn't full), sends "You're signed
  up". GET confirms on purpose (one click from email).
- `?vsu=ics&t=<token>` (confirmed signups only) downloads a .ics (UTC times,
  2-hour alarm, manage link in the notes); with a Google Calendar link it
  appears in the "You're signed up" email, the confirm page and the manage
  page (0.2.0, Bob's request).
- `?vsu=manage&t=<token>`: switch to another open shift at the same event,
  or cancel. Both are POST buttons (mail scanners prefetch GET links, so GET
  must never change anything except confirm). The event's group Sender
  email is told about switches and cancels (0.7.0).
- Tokens are `<signup id>-<hmac>` from `wp_salt('auth')`; nothing secret is
  stored and every email carries the same working link. Rotating the salts
  breaks old links.
- Reminders (`reminder_days`, default "3,1"): bit i = reminder i sent.
  Sending one also sets the bigger ones; confirming late pre-sets those
  already due, so nobody gets "3 days to go" after signing up the day before.
- Spots used = confirmed + pending still inside the hold. Race on the last
  spot: insert, recount, delete if over.
- Check-in only for confirmed signups. Hours count only when checked in.
  No-show = confirmed, shift over, no check-in.

## Signup page layout (0.2.1, Bob asked for less height)

- Event header is one line: title, then short date ("Tue, Dec 29") and
  location beside it. Bob's events often share a title, so the date must stay
  visible in the header.
- Each shift is one row: name + short time ("5:00 – 7:00 PM"), description
  in small text below the name, "3 of 4 left", and a Sign up pill. The whole
  row is the `<summary>` of a `<details>`; the form (name, email, phone,
  button in one wrapping row) opens underneath. No JavaScript.
- Keep it compact when adding things; don't go back to stacked blocks.

## Spots, comments, several shifts (0.4.0, Bob's requests)

- Signups have `spots` (default 1, at most setting `max_spots`, 4) and
  `comment` (setting `ask_comment`). Spots used, hours (length x spots),
  roster/check-in totals, CSVs and emails all count spots.
- Several shifts at once (`includes/multi.php`, `assets/public.js`,
  setting `multi_shift`, on). Bob said "we might remove it": keep it behind
  the switch and self-contained. Off = the 0.2.1 one-form-per-shift layout,
  spots and comment still work. The shortcode becomes one form: a checkbox
  per open shift (spots picker shows once ticked), one fields block below
  (hidden until something is ticked when JS runs), and a fixed bottom bar
  "N shifts · M spots [Continue]" that hides while the form is on screen.
  No popup. Works without JS.
- Handler `vsu_signup_multi`: checks every pick first (room, already
  signed up, overlap with confirmed shifts, overlap between picks) and
  refuses the lot, naming the shifts (`vsu_bad` in the redirect). Creates
  pending signups sharing a `batch` id (DB v3), sends ONE "please confirm"
  email; its link (first signup's token) confirms the batch
  (`vsu_confirm_batch()`), suppressing the per-signup confirmed email via
  `$GLOBALS['vsu_batch_confirming']` and sending one combined email with
  per-shift calendar and manage links. After that, everything is per signup.

## Sign up button + pop-up (0.8.0, Bob's request, replaces the tick list)

- With `multi_shift` on, the list has no controls (`vsu_render_shift_plain()`).
  Each event card's shaded footer (`vsu_event_footer_html()`, `.vsu-foot`)
  has a green "Sign up" (`.vsu-button-go`, left) and, when
  `vsu_event_has_signups()`, a grey "Change or Remove Sign Up"
  (`.vsu-button-grey`, right). Both fit one line at 390 wide; keep it so.
  No open shifts: "All spots filled" (or "Sign ups are closed").
- Each opens a pop-up `div.vsu-modal` (`#vsu-su-<event>` / `#vsu-chg-<event>`),
  printed after the list: Sign up = that event's open shifts (tick + spots,
  single shift pre-ticked) + fields, posts to `vsu_signup_multi`; Change =
  email box, posts to `vsu_resend_links`. No JS: the buttons are #links and
  CSS `:target` shows it; public.js adds Esc/backdrop close, focus, scroll
  lock, "Sign up for N shifts" and a check before sending. One event per
  sign up now (Bob was told).
- 0.8.1 (Bob picked B): above the button, `ol.vsu-steps` (amber-edged box,
  numbered circles, normal text size): "Tap Sign up, and we'll email you one
  link." / "**Check your email and click the link to confirm.** Your spots are
  not final until you confirm with the email link." (0.8.2/0.8.3 wording, "not final" underlined in 0.8.4; step 1 "Tap Sign up, and we will email you a link.")
  The names note sits as small text under the Note box.
- The 0.4.0 notes below about the tick boxes and bottom bar are history.

## Affiliation instead of phone (0.13.0, Bob's request)

- No phone anywhere people see (forms, roster, check-in call button, volunteer
  page, emails, CSVs). The `phone` column and old numbers stay stored; Bob
  didn't ask to erase them.
- `volunteers.affiliation` (DB v4), refreshed on every sign up like the name.
  Setting `affiliations` (one per line, Settings > "Affiliation choices";
  default SIMB Member, Key Club Member, Tri-M Member, Parent of Student,
  Student, Other). `vsu_affiliations()`, `vsu_clean_affiliation()` (only listed
  values), `vsu_affiliation_select()`: **required, starts on "Choose…"**
  (Bob). Required on the public forms, roster add and check-in add (server
  checks too); optional on the volunteer edit page. An empty list hides the
  pulldown and the requirement. 0.13.1: in the pop-up, name + email share
  the first row (half each); Affiliation and Note get full-width rows.

## Names on the signup page (0.6.0, Bob's request)

- `vsu_shift_people_html()` (public.php) lists confirmed signups under each
  shift (both layouts), comma-separated on one wrapping line (0.6.1): name
  as typed, then one set of brackets "(N spots, comment)" (0.13.2; roster and
  check-in say "(N spots)" too); `.vsu-people`, 0.8em,
  muted. Setting `show_names` (on); the forms then say names and comments
  show on the page. Never show emails or phone numbers here.

## "Need to change your signup?" (0.7.0, Bob's request)

- A `<details>` text link under each event (`vsu_change_link_html()`):
  email box -> admin-post `vsu_resend_links` -> `vsu_send_links_email()`
  lists that address's upcoming confirmed/pending signups with manage (and
  confirm) links. Always the same "if that address has signups" answer
  (never reveal who signed up), IP rate limit, and one email per address
  per 10 min. Inputs use `form=""` and the `<form>`s print after the list
  (`vsu_change_forms_html()`) because forms can't nest inside the
  several-shifts form. 0.7.4 (Bob picked it from sketches): the link sits
  centered in a slim shaded footer strip across the whole event card
  (negative margins in public.css), not lined up with the names. 0.7.6:
  hidden when the event has no confirmed or pending signups.
- Cancel/switch notices (`vsu_notify_coordinator()`) go to the event's
  group Sender email (`vsu_event_group_email()`) only; Bob had the
  `notify_email` setting removed (no group email = no notice).

## Sender per signup group (0.4.0)

- Term meta `vsu_from_name` / `vsu_from_email` on `vsu_group`, edited on
  the Signup groups screen (`admin-groups.php`, plus an "Emails come from"
  column). `vsu_mail( ..., array( 'events' => ids ) )` asks
  `vsu_mail_sender()`: if every event resolves to the same group sender
  (first group with one set), use it via `wp_mail_from` /
  `wp_mail_from_name` filters and make it the Reply-To; otherwise the
  Settings From name and WP Mail SMTP's address. Manual blasts (all open
  events) therefore use Settings. Still only `wp_mail()`; no hard-coded
  address. WP Mail SMTP's "Force From Email" overrides it.
- **Bob's mail setup (keep this note):** WP Mail SMTP sends through the
  Google Workspace account president@. Every group "Sender email" must be
  added in president@'s Gmail under Settings > Accounts > "Send mail as"
  and confirmed from that address's inbox, even if it's already a
  Workspace user; "Force From Email" must be off. An address not on that
  list goes out as president@. Remind Bob of this when senders come up.
- 0.5.0: term meta `vsu_signup_url` ("Signup page link"); `vsu_signup_url(
  $group_id )` falls back to Settings. The Email blast page has a "Sent by"
  group picker: job `group` sets the sender (`vsu_mail( ..., array( 'group'
  => id ) )` -> `vsu_group_sender()`), the button link, and (with "list
  events") lists only that group's open events. 0.5.1 (Bob: yes): a manual
  blast with a group goes only to that group's past volunteers
  (`vsu_blast_recipients( $group )`, confirmed signup at an event in the
  group); release blasts still go to everyone. Release blasts use `vsu_events_group()` when all
  newly opened events share one group.

## Roster add / edit (0.7.2, Bob's request)

- One "Add a volunteer" form per event (`vsu_roster_add_form()`, do
  `add_multi`): name/email/phone/note once, tick shifts, spots per ticked
  shift; check-in applies only to ticked shifts already started. Uses
  `vsu_add_walkin( ..., $spots, $comment )`; staff may overbook. Each row
  has "Edit spots / note" (do `edit`, `vsu_manage`).

## Phone / tablet check-in (0.3.0, Bob's request)

- `/?vsu=checkin[&event=<id>]`: standalone page (no wp-admin chrome), needs
  a signed-in user with `vsu_checkin`; signed-out visitors go to wp-login and
  come back. One event dated today opens by itself.
- Bottom tabs like the inventory page (0.11.0, Bob's request): Past, Today,
  Upcoming (`&tab=`, `&pg=`; `vsu_checkin_events()`). Always starts on
  Today; with nothing today it shows the next event. Upcoming events have no
  check-in (also refused by the server) and show spots filled; past ones ask before a check-in. Same green as the
  inventory page. Log out only shows here when there's no ☰ menu.
- One big row per volunteer: tap = check in (saved time and user, same as
  the roster), tap again + confirm = undo. Unconfirmed signups are listed
  greyed; checking one in confirms it. Search, "+ Add" dialog
  (`vsu_add_walkin()`, shared with the roster; 0.12.0, Bob's request: also on
  upcoming events, signed up but not checked in; today a tick decides; staff may
  overbook; no email is sent), phone icon = tel: link.
- admin-ajax actions `vsu_ci_data`, `vsu_ci_toggle`, `vsu_ci_add` (nonce
  `vsu_checkin`); each returns the whole event so devices stay in step, and
  the page polls every 15 s while visible.
- Check-in Helpers land here after login. "Phone check-in" is in the
  Volunteers menu and on every roster. The concession-menu-board ☰ menu
  shows "Volunteer check-in" through its `cmb_nav_links` filter (needs
  menu board 0.11.1+). 0.10.0: the check-in page has that
  same ☰ button first in `.ci-bar`, left (`vsu_checkin_nav_button()`), when the
  menu board plugin is 0.12.0 or newer. The menu board's Concessions Lead role
  (0.12.0) carries `vsu_checkin`.
- No no-login link on purpose: the roster has names and phone numbers.
  Ask Bob before adding one.

## Release schedule (Bob's main ask, keep it)

- Settings: `auto_release`, `next_release` ('Y-m-d H:i'), `release_every_days`
  (14), `lookahead_days` (28), `blast_on_release`.
- The cron run opens every `auto` event dated today..today+lookahead,
  stamps `_vsu_released_at`, moves `next_release` forward by whole periods,
  and (if on) queues one blast listing just the newly opened events.
- An `auto` event saved later that already falls inside the last release's
  window shows immediately (no blast). `now` shows on publish; `hold` never.
  The event box can also take a released event off the page again.
- "Release now" in Settings runs a release off-schedule without moving the
  schedule.
- The shortcode shows "More signups open <date>" when a release is scheduled.

## Events from code, and called off (0.14.0)

- `concession-games` (the boosters' game schedule) calls `includes/event-tools.php`:
  `vsu_create_event()`, `vsu_move_event()`, `vsu_call_off_event()`,
  `vsu_put_back_event()`, `vsu_events_summary()`. Keep names and arguments. They
  don't check capabilities: its users (Concessions Lead) don't have `vsu_manage`.
- Called off = meta `_vsu_called_off` holding the release mode to go back to, and
  mode `hold`. Plain `hold` still sends reminders; called off doesn't, can't be
  confirmed, and never counts as a no-show. Picking another release mode in the
  event box puts it back on.
- `vsu_move_event()` clears reminders that aren't due yet for the new time, so
  they go out again.

## Email and blasts

- `vsu_mail()` adds HTML headers, Reply-To (setting), optional From name
  (otherwise WP Mail SMTP's), and List-Unsubscribe + one-click POST for blasts.
- Blast recipients: anyone with a `confirmed_at` ever and `subscribed = 1`.
  Jobs live in `vsu_blast_queue` and send `blast_batch` (40) per tick; the
  tick reschedules itself every minute while work remains. WP-Cron only runs
  on visits; a real server cron calling wp-cron.php makes timing exact.
- Unsubscribe link: `?vsu=unsubscribe&v=<id>&k=<hmac>` -> confirm button ->
  "keep sending" undo. Confirmations and reminders still go to unsubscribed
  people (they're about shifts they signed up for).

## Access

- `vsu_manage`: events, groups, hours, blasts, settings, cancel/hours edits
  on rosters. `vsu_checkin`: rosters, check-in, add walk-ins.
- Roles: Administrator (both), **Volunteer Coordinator** (both + read),
  **Volunteer Check-in Helper** (`vsu_checkin` + read). Menu board's
  **Menu Editor** (`cmb_menu_editor`) gets `vsu_checkin` through a
  `user_has_cap` filter (0.6.0, Bob's request; the menu board re-creates its
  role on update, so don't add the cap to the role) and keeps landing on
  the menu board after login. Users without
  `edit_posts` who can check in land on the rosters after login.

## Testing before you push

1. `find . -name '*.php' -print0 | xargs -0 -n1 php -l`
2. `bin/build-zip.sh`; the zip must have `volunteer-signup/` at its root.
3. Local WordPress per `dev-tests/README.md`, then `wp eval-file
   dev-tests/test-flow.php`, `seed-demo.php`, and `e2e.test.js`.
4. Screenshot visual changes for Bob (phone and desktop).

## Ideas not built yet (ask Bob first)

- Limit signups per person per release, or flag repeat no-shows on the roster.
- Text-message reminders.
- Emailing volunteers when an admin changes a shift's time.
