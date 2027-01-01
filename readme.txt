=== Volunteer Sign Up ===
Requires at least: 6.3
Requires PHP: 7.4
Stable tag: 0.14.0
License: GPL-2.0-or-later

Volunteer signups for every event: shifts with a set number of spots, email-confirmed signups, reminders, scheduled release of signups, email blasts to past volunteers, rosters with check-in, and hours history.

== Description ==

* **Events and shifts.** Each event has a date, an optional description and location, and any number of shifts, each with a name, start and end time, description and number of spots.
* **Signing up.** Put `[volunteer_signups]` on a page. Anyone can sign up with their name and email (phone optional). Their spot is held for a while and only becomes final when they click the link in the confirmation email.
* **Reminders.** Confirmed volunteers get reminder emails (3 days and 1 day before, by default) with a link to cancel or switch to another shift.
* **Release schedule.** Events stay hidden until a release opens them. By default a release happens every 14 days and opens every event within the next 28 days, so nobody signs up two months ahead and forgets. Each event can also be set to "Show now" or "Hold back".
* **Email blasts.** Each release can email everyone who has volunteered before, listing the new events. You can also write a blast by hand.
* **Rosters and check-in.** A roster for each event with a big Check in button that records the time and who checked them in. Works on a phone at the stand. Add walk-ins right on the roster.
* **Hours.** Hours, shifts worked and no-shows for every volunteer, filtered by school year, with CSV downloads.

== Setting up ==

1. Volunteers > Settings: enter the address of your signup page, the reply-to address, and the date and time of the first release. Save.
2. Volunteers > Signup groups (optional): add groups such as "Concessions" if different pages should list different events.
3. Volunteers > Add event: title, date, location, shifts. Pick a signup group. Publish.
4. On your signup page, add a Shortcode block with `[volunteer_signups]`, or `[volunteer_signups group="concessions"]` for one group.

Email goes out through WordPress, so the WP Mail SMTP plugin delivers it. If you use a caching plugin, exclude the signup page.

== Sender addresses (important) ==
WP Mail SMTP on our site sends through the Google Workspace account president@. Every "Sender email" used in a signup group must first be added in that account's Gmail under Settings > Accounts > "Send mail as", and confirmed from that address's own inbox (even if it is already a Workspace user). Also untick "Force From Email" in WP Mail SMTP. An address that isn't on the "Send mail as" list goes out as president@ instead.

== Roles ==

* Administrators can do everything.
* **Volunteer Coordinator**: events, rosters, hours, blasts and settings, nothing else in WordPress.
* **Volunteer Check-in Helper**: only the rosters and the phone check-in page (check in and add walk-ins). Good for the person running the stand. They go straight to the phone check-in page when they sign in.

== Changelog ==

= 0.13.2 =
* "×4" after a name now reads "(4 spots)"; on the sign up page it shares brackets with the note.

= 0.13.1 =
* Sign up pop-up: name and email side by side, Affiliation on its own full-width line.

= 0.13.0 =
* Phone number replaced by a required "Affiliation" pulldown (choices set in Settings).

= 0.9.0 =
* Sign up forms flag a blocked email domain as soon as it's typed, and won't send until it's changed.

= 0.8.4 =
* Sign up pop-up: "not final" is underlined in step 2.

= 0.8.3 =
* Sign up pop-up: step 2 ends "Your spots are not final until you confirm with the email link."

= 0.8.2 =
* Sign up pop-up: steps now say "Tap Sign up, and we will email you a link." and "Check your email and click the link to confirm."

= 0.8.1 =
* Sign up pop-up: the "confirm by email" message is now two numbered steps in a highlighted box above the button.

= 0.8.0 =
* Sign up page: no more tick boxes. Each event has a green "Sign up" button that opens a pop-up to pick shifts and enter details, and a grey "Change or Remove Sign Up" button once people have signed up.

= 0.7.6 =
* "Need to change your sign up?" only shows on events that have someone signed up.

= 0.7.5 =
* Every screen and email now says "sign up" instead of "signup".

= 0.7.4 =
* "Need to change your signup?" sits in a shaded strip across the bottom of each event, so it's clearly for the whole event.

= 0.7.3 =
* Volunteer notes show as plain text (no quotes or italics) on the roster, phone check-in and signup page.

= 0.7.2 =
* Rosters: one "Add a volunteer" form per event (several shifts, spots per shift, a note), and "Edit spots / note" on each signup.

= 0.7.1 =
* "Need to change your signup?" lines up with the shift names.

= 0.7.0 =
* "Need to change your signup?" link on the signup page emails people their cancel/switch links again.
* Cancel and switch notices go to the signup group's Sender email.

= 0.6.1 =
* Names under each shift are on one line, separated by commas.

= 0.6.0 =
* The signup page lists who is signed up for each shift, with their comments.
* Menu Editors (from the menu board plugin) can use the phone check-in page.
* The phone check-in page has the ⋯ menu to get back to the menu board and the sales tally.

= 0.5.1 =
* A blast sent by a signup group goes only to people who volunteered at that group's events.

= 0.5.0 =
* Email blasts can be sent by a signup group (its sender, its signup page link, its events).
* Each signup group can have its own signup page link.

= 0.4.0 =
* Several spots in one signup (e.g. a parent with their kids), and an optional comment box.
* Several shifts at once: tick shifts, fill in one form, confirm with one email. Can be turned off in Settings.
* Each signup group can have its own sender name and email.

= 0.3.0 =
* Phone and tablet check-in page: tap names to check people in, add walk-ins, stays in sync across devices.

= 0.2.1 =
* Signup page takes about half the height: one line per shift, shorter event headers, form opens under the shift.

= 0.2.0 =
* Blocked email domains: a list in Settings of email domains that can't be used to sign up.
* "Add it to your calendar" links (Google Calendar, and a file for Apple Calendar, Outlook and others).

= 0.1.0 =
* First version.

== Volunteer Signup (0.1.0) ==
The first version: events with shifts, email-confirmed signups, reminders with cancel and switch links, signups that open every two weeks, email blasts, rosters with check-in, and volunteer hours.

== Volunteer Signup (0.2.0) ==
The "You're signed up" email and page now have "Add it to your calendar" buttons: one for Google Calendar and one that works with Apple Calendar, Outlook and most phones. The calendar entry has the shift time, the place, the notes, and a reminder 2 hours before.

Also new: Volunteers > Settings has a "Blocked email domains" box. Anyone whose email ends in one of those domains is asked to use a different address. Staff can still add anyone on a roster.

== Volunteer Signup (0.2.1) ==
The signup page is about half as tall. Each shift is now one line with its time, spots left and a Sign up button, and the event's date and place sit next to its name. Tap a shift (or its Sign up button) to open the form right under it.

== Volunteer Signup (0.3.0) ==
New phone and tablet check-in page. Open it from Volunteers > Phone check-in (or the "Open phone check-in" button on a roster) and add it to the phone's home screen. It asks for a WordPress sign-in once, then opens today's event by itself.
- Tap a name to check them in (the time is saved). Tap again to undo.
- "Find a name" box, and "+ Walk-in" for people who weren't signed up.
- Several phones or tablets can be used at once; each one refreshes every 15 seconds.
- The ⋯ menu on the menu board's phone page links here too (menu board 0.11.1).

== Volunteer Signup (0.4.0) ==
Several spots in one signup: people can pick how many spots they want in a shift (for example a parent bringing two kids). The most per signup is set in Volunteers > Settings > "Spots per signup" (4 to start; 1 turns it off). Rosters, the phone check-in page and the hours history show "×2", and hours count for each spot.

Comment box: an optional comment on the signup form ("e.g. names of others coming with you"). It shows on the roster, the check-in page and in the emails. Turn it off in Settings > "Comment box".

Several shifts at once (a trial): people tick the shifts they want, a bar at the bottom of the screen shows "2 shifts · 3 spots" with a Continue button, and one form at the bottom signs them up for all of them. They get one email with one confirm link, then one "You're signed up" email listing every shift with its own calendar and cancel/switch links. To go back to one form per shift, untick Volunteers > Settings > "Several shifts at once".

Sender per signup group: Volunteers > Signup groups, click a group, fill in "Sender name" and "Sender email". Every email about that group's events comes from that name and address, and replies go there. Emails covering several groups (like release emails) use Settings. If WP Mail SMTP has "Force From Email" ticked, it will replace the address, so untick it there, and use an address your mail account is allowed to send from.

== Volunteer Signup (0.5.0) ==
Email blasts can now be sent by a signup group. On Volunteers > Email blast, pick the group under "Sent by". The email then comes from that group's sender name and email, and its "Sign up to volunteer" button opens the group's signup page. If "List the events" is ticked, only that group's open events are listed. It still goes to every past volunteer. "Send a test to me" uses the same group.

Each group has a new "Signup page link" box under Volunteers > Signup groups: put the address of the page that shows that group's signups. Blank = the signup page in Settings. The automatic email when new signups open uses the group's sender and link too, when all the newly opened events are in the same group.

Remember: every group sender email must be set up as a "Send mail as" address in president@'s Gmail (see "Sender addresses" above).

== Volunteer Signup (0.5.1) ==
A blast with a group picked under "Sent by" now goes only to people who have confirmed a signup for one of that group's events (and haven't unsubscribed). The line at the top of the Email blast page shows how many people that is as soon as you pick the group. Pick "No group" to send to every past volunteer. The automatic email when new signups open still goes to every past volunteer.

== Volunteer Signup (0.6.0) ==
The signup page now shows who is signed up under each shift: each volunteer's name (as they typed it), "×2" if they took more than one spot, and their comment, in smaller text. Only confirmed signups are listed. The signup form says "Your name and comment will show on this page." To hide the names, untick Volunteers > Settings > "Show who signed up".

The phone check-in page now has the same ⋯ menu (top right) as the menu board's phone page and the sales tally, so you can go back to "Menu board" or "Sales tally", or log out. It needs the Concession Menu Board plugin; without it the button doesn't show.

Menu Editors (the menu board's volunteer role) can now open the phone check-in page and check people in, the same as a Volunteer Check-in Helper. They find it in the ⋯ menu on the menu board's phone page ("Volunteer check-in"). After logging in they still land on the menu board.

== Volunteer Signup (0.6.1) ==
The names under each shift now run on one line, separated by commas, with each comment in brackets after the name, e.g. "Avery Johnson ×2 (Bringing my son Alex), Riley Chen, Sam Patel". Long lists wrap onto the next line.

== Volunteer Signup (0.7.0) ==
"Need to change your signup?": a small text link under each event on the signup page. Clicking it opens a box for an email address. We then email that address a list of its upcoming shifts, each with its "Cancel or switch" link (and a confirm link for any not confirmed yet). The page always gives the same answer, so nobody can use it to find out who signed up, and the same address gets this email at most once every 10 minutes.

Cancel and switch notices now go to the event's signup group "Sender email" (Volunteers > Signup groups), so each group's address gets its own notices. The old "Tell me about changes" box in Settings is gone. A group without a Sender email gets no notices. Emails that aren't about one group (like a blast with no group picked) still use the sender in Settings.

== Volunteer Signup (0.7.1) ==
The "Need to change your signup?" link and the names under each shift now line up with the shift names, past the tick boxes.

== Volunteer Signup (0.7.2) ==
Rosters (Volunteers > Rosters & check-in, open an event):
- One "Add a volunteer" form at the bottom (the "+ Add a volunteer" button jumps there). Type the name, email, phone and a note once, tick one or more shifts, and pick the spots for each ticked shift. "Check them in" only checks people in for ticked shifts that have already started, so adding someone ahead of time never checks them in.
- Every signup has "Edit spots / note" under the name to change the number of spots or the note later.
Staff can add people to a full shift on purpose; the public form can't.

== Volunteer Signup (0.7.3) ==
A volunteer's note now shows as plain text, without quote marks or slanted letters, on the roster, the phone check-in page and the signup page.

== Volunteer Signup (0.7.4) ==
The "Need to change your signup?" link now sits centered in a light grey strip across the bottom of each event box, so it reads as being for the whole event and not just the last shift.

== Volunteer Sign Up (0.7.5) ==
Every screen and email now says "sign up" (two words) instead of "signup": the sign up page, emails, the check-in page and the WordPress screens, and the plugin is now listed as "Volunteer Sign Up". The page shortcode [volunteer_signups] and all links stay the same, so nothing needs changing on the site.

== Volunteer Sign Up (0.7.6) ==
The "Need to change your sign up?" strip only shows on an event once someone has signed up for it (including people who haven't clicked their confirm email yet).

== Volunteer Sign Up (0.8.0) ==
New sign up page layout (when Settings > "Several shifts at once" is on, which it is by default):
- The list of shifts is just the shifts, spots left and who's signed up. No tick boxes and no bar at the bottom of the screen.
- At the bottom of each event there's a green "Sign up" button. It opens a pop-up for that event: tick one or more shifts, pick the spots, and type your name, email, phone and note once. The button says how many shifts you picked ("Sign up for 2 shifts").
- Once anyone has signed up for the event, a grey "Change or Remove Sign Up" button shows on the right. It opens a pop-up where people type their email and get their change / cancel links.
- An event with no open shifts shows "All spots filled" instead of the Sign up button.
People now sign up for one event at a time.

== Volunteer Sign Up (0.8.1) ==
In the Sign up pop-up, the confirm message is easier to see: two numbered steps in a yellow box just above the green button (1. Tap Sign up, and we'll email you one link. 2. Click the link to confirm. Your spots are final once you do.). "Your name and note will show on this page." now sits right under the Note box.

== Volunteer Sign Up (0.8.2) ==
In the Sign up pop-up, step 1 now reads "Tap Sign up, and we will email you a link." and step 2 "Check your email and click the link to confirm." (in bold).

== Volunteer Sign Up (0.8.3) ==
In the Sign up pop-up, step 2 now ends "Your spots are not final until you confirm with the email link."

== Volunteer Sign Up (0.8.4) ==
In the Sign up pop-up, the words "not final" in step 2 are underlined.

== Volunteer Sign Up (0.9.0) ==
If someone types an email address from one of the "Blocked email domains" (Volunteers > Settings), the sign up form now flags it right away: the email box turns red and the "please use a different email address" message shows under it. The form won't send until they change it. The site still checks again when the form is sent.

== Volunteer Sign Up (0.10.0) ==
On the phone check-in page, the menu is now a ☰ button at the top left, the same as on the menu board, sales tally and inventory pages. It needs Concession Menu Board 0.12.0 or newer, so update that plugin too.

== Volunteer Sign Up (0.11.0) ==
Phone check-in page:
- New tabs at the bottom: Past, Today and Upcoming. Upcoming lists every event ahead with how many spots are filled; tap one to see who has signed up. Past lists older events, newest first, with who was checked in and who didn't show.
- The page starts on Today, and today's event still opens by itself. If there's no event today, it shows the next one.
- Check-in and walk-ins open on the day of the event. On a past event you can still check someone in, after an "are you sure?".
- The page is now the same green as the inventory page, and the Log out link at the bottom is gone (it's in the ☰ menu).

== Volunteer Sign Up (0.12.0) ==
Phone check-in page:
- "+ Walk-in" is now "+ Add", and it's on upcoming events too. Type a name and email, pick the shift and how many spots, and they're on the roster right away, with no confirm email to click. They still get the usual reminders.
- On today's event, tick "They're here now, check them in" or leave it off to just put them on the roster. It starts ticked from an hour before the first shift.
- You can add someone to a full shift. The list of shifts shows which ones are full.
- The "Full rosters" link on the Past tab is gone. Rosters are still in WordPress under Volunteers.

== Volunteer Sign Up (0.13.0) ==
The phone number is gone from the sign up forms, rosters, phone check-in, volunteer pages, emails and downloads. In its place is an "Affiliation" pulldown that everyone must fill in; it starts on "Choose…" so nothing is picked for them.
- Change the choices under Volunteers > Settings > Affiliation choices: one per line, in the order you want. Type a new line to add one, delete a line to remove one. The first list is SIMB Member, Key Club Member, Tri-M Member, Parent of Student, Student, Other.
- Staff adding someone (roster "Add a volunteer" or "+ Add" on the check-in page) pick it too.
- The affiliation shows on the roster (under the email), on the check-in page (under the name), on each volunteer's page (where you can change it) and in the CSV downloads.
- Phone numbers people typed before are still stored, just no longer shown or asked for.

== Volunteer Sign Up (0.13.1) ==
In the Sign up pop-up, Your name and Email now each take half of the first line, and Affiliation has its own full-width line below them, so long choices show in full.

== Volunteer Sign Up (0.13.2) ==
Someone who took more than one spot now shows as "Name (4 spots)" instead of "Name ×4". On the sign up page, a note goes in the same brackets: "Name (4 spots, bringing my son)". The roster and the check-in page say "(4 spots)" too.

== Volunteer Sign Up (0.14.0) ==
Works with the Concession Games plugin, which can now create the sign ups for a whole season of games and move them when a game moves.
- An event can be "called off", which happens when its game is cancelled there. It comes off the sign up page, no reminders go out, and nobody counts as a no-show. The people who signed up stay on the roster so you can tell them.
- To put a called-off event back on by hand, edit it and pick "Automatic" or "Show now" in the Sign up page box.
