// Browser walk-through against a local test site (see README.md):
// signup page -> form -> confirmation email link -> manage page (switch,
// cancel) -> admin roster check-in, with screenshots in $SHOTS.
// node dev-tests/e2e.test.js http://localhost:8090 <signup page url>
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const BASE = process.argv[2] || 'http://localhost:8090';
const PAGE = process.argv[3];
const SHOTS = process.env.SHOTS || '/tmp/vsu-shots';
const WP = (process.env.WP || 'wp').split(' ');
const WP_PATH = process.env.WP_PATH || '.';
require('fs').mkdirSync(SHOTS, { recursive: true });

let failed = false;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failed = true; };
const mails = () => JSON.parse(execFileSync(WP[0], WP.slice(1).concat(['option', 'get', 'vsu_dev_mails', '--format=json', '--path=' + WP_PATH])).toString() || '[]');
const wpEval = code => execFileSync(WP[0], WP.slice(1).concat(['eval', code, '--path=' + WP_PATH])).toString();
const multi = on => wpEval('vsu_update_settings( array( "multi_shift" => ' + (on ? 1 : 0) + ' ) );');
const linkIn = (html, what) => { const m = html.match(new RegExp('href="([^"]*vsu=' + what + '[^"]*)"')); return m ? m[1].replace(/&#038;|&amp;/g, '&') : null; };

(async () => {
  const browser = await chromium.launch();
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const p = await phone.newPage();

  multi(false); // One form per shift first; "several shifts" further down.
  await p.goto(PAGE);
  ok(await p.locator('.vsu-event').count() === 2, 'signup page shows the 2 released events');
  ok((await p.textContent('.vsu')).includes('More sign ups open'), 'shows when more signups open');
  await p.screenshot({ path: SHOTS + '/signup-page-phone.png', fullPage: true });

  const shift = p.locator('.vsu-shift').nth(2); // Cleanup, 3 spots.
  await shift.locator('summary').click();
  await shift.locator('input[name=name]').fill('Morgan Rivera');
  await shift.locator('input[name=email]').fill('morgan@example.com');
  ok(await shift.locator('input[name=phone]').count() === 0, 'no phone box on the form');
  ok(await shift.locator('select[name=affiliation]').inputValue() === '', 'affiliation starts with nothing picked');
  await shift.locator('select[name=affiliation]').selectOption('Parent of Student');
  await shift.locator('select[name=spots]').selectOption('2');
  await shift.locator('input[name=comment]').fill('Bringing my daughter Sam');
  await shift.screenshot({ path: SHOTS + '/signup-form-phone.png' });
  await p.waitForTimeout(2100);
  await shift.locator('button[type=submit]').click();
  await p.waitForSelector('.vsu-msg-ok');
  ok((await p.textContent('.vsu-msg')).includes('sent you an email'), 'after the form: check your email');
  ok((await p.textContent('#' + (await shift.getAttribute('id')))).includes('1 of 3'), 'pending 2-spot signup holds 2 spots (1 of 3 left)');
  await p.screenshot({ path: SHOTS + '/signup-sent-phone.png' });

  let m = mails().filter(x => x.to === 'morgan@example.com');
  ok(m.length === 1 && /confirm/i.test(m[0].subject), 'confirmation email sent');
  const confirm = linkIn(m[0].message, 'confirm');
  await p.goto(confirm);
  ok((await p.textContent('h1')).includes("You're signed up"), 'confirm link confirms');
  await p.screenshot({ path: SHOTS + '/confirmed-phone.png', fullPage: true });
  ok(await p.locator('.vsu-cal a[href*="calendar.google.com"]').count() === 1, 'confirm page has the Google Calendar link');
  const icsHref = await p.locator('.vsu-cal a[href*="vsu=ics"]').getAttribute('href');
  const icsResp = await p.request.get(icsHref);
  ok(/text\/calendar/.test(icsResp.headers()['content-type']) && (await icsResp.text()).includes('SUMMARY:Volunteer: Football'), 'calendar file downloads');

  m = mails().filter(x => x.to === 'morgan@example.com');
  ok(m.length === 2 && m[1].message.includes('calendar.google.com'), 'confirmed email sent with calendar links');
  ok(m[1].message.includes('Bringing my daughter Sam'), 'confirmed email shows the comment');
  const manage = linkIn(m[1].message, 'manage');
  await p.goto(manage);
  await p.screenshot({ path: SHOTS + '/manage-phone.png', fullPage: true });
  await p.locator('.vsu-choice').first().click();
  await p.locator('form:has(input[value=swap]) button').click();
  await p.waitForSelector('.vsu-msg-ok');
  ok((await p.textContent('.vsu-card')).includes('Setup and first half'), 'switched to the first shift');
  p.once('dialog', d => d.accept());
  await p.locator('form:has(input[value=cancel]) button').click();
  await p.waitForSelector('h1:has-text("cancelled")');
  ok(true, 'cancel works');
  const coord = mails().filter(x => x.to === 'coordinator@example.com');
  ok(coord.length === 2, 'coordinator told about the switch and the cancel');

  // Blocked domain (seed-demo blocks students.example.org).
  await p.goto(PAGE);
  const sh2 = p.locator('.vsu-shift').nth(1);
  await sh2.locator('summary').click();
  await sh2.locator('input[name=name]').fill('Kid');
  await sh2.locator('input[name=email]').fill('kid@students.example.org');
  await p.waitForTimeout(2100);
  ok(await sh2.locator('.vsu-email-warn').isVisible() && (await sh2.locator('.vsu-email-warn').textContent()).includes("can't be used"), 'blocked email domain flagged while typing');
  await sh2.locator('button[type=submit]').click();
  await p.waitForTimeout(500);
  ok(await p.locator('.vsu-msg-err').count() === 0 && await sh2.locator('.vsu-email-warn').isVisible(), 'blocked email domain stops the form before sending');
  await p.screenshot({ path: SHOTS + '/blocked-domain-phone.png' });

  // "Need to change your signup?" (text link under each event).
  await p.goto(PAGE);
  const chg = p.locator('.vsu-change').first();
  await chg.locator('summary').click();
  await chg.locator('input[type=email]').fill('morgan@example.com');
  await p.waitForTimeout(2100);
  await chg.locator('button').click();
  await p.waitForSelector('.vsu-msg-ok');
  ok((await p.textContent('.vsu-msg')).includes('If that email address has any upcoming sign ups'), 'change link: same answer whether or not there are signups');

  // Several shifts at once (Settings switch, on by default): 0.8.0 "Sign up" button + pop-up per event.
  multi(true);
  await p.goto(PAGE);
  ok(await p.locator('.vsu-multi input.vsu-tick:visible').count() === 0, 'no tick boxes in the shift list');
  ok(await p.locator('.vsu-foot .vsu-button-go').count() === 2, 'each event footer has a green Sign up button');
  ok(await p.locator('.vsu-foot .vsu-button-grey').count() === 1, '"Change or Remove Sign Up" only on the event with sign ups');
  const fb = await p.locator('.vsu-foot').first().locator('.vsu-button').evaluateAll(els => els.map(e => e.getBoundingClientRect().top));
  ok(fb.length === 2 && Math.abs(fb[0] - fb[1]) < 2, 'both footer buttons fit on one line on a phone');
  await p.screenshot({ path: SHOTS + '/multi-page-phone.png', fullPage: true });
  await p.locator('.vsu-foot .vsu-button-go').first().click();
  const mod = p.locator('.vsu-modal.vsu-open');
  ok(await mod.count() === 1 && await mod.isVisible(), 'Sign up opens the pop-up');
  await p.keyboard.press('Escape');
  ok(await p.locator('.vsu-modal.vsu-open').count() === 0, 'Esc closes it');
  await p.locator('.vsu-foot .vsu-button-go').first().click();
  const picks = mod.locator('.vsu-shift-pickable');
  await picks.nth(0).locator('input.vsu-tick').check();
  await picks.nth(2).locator('input.vsu-tick').check();
  await picks.nth(2).locator('select').selectOption('2');
  await mod.locator('input[name=name]').fill('Jordan Lee');
  await mod.locator('input[name=email]').fill('jordan@sub.students.example.org');
  ok(await mod.locator('.vsu-email-warn').isVisible(), 'pop-up: blocked domain (subdomain) flagged while typing');
  await p.screenshot({ path: SHOTS + '/blocked-domain-modal-phone.png' });
  await mod.locator('input[name=email]').fill('jordan@example.com');
  ok(await mod.locator('.vsu-email-warn').count() === 0, 'pop-up: warning goes away with a good address');
  await mod.locator('input[name=comment]').fill('Can bring a cooler');
  await p.waitForTimeout(1500);
  await mod.locator('.vsu-su-submit').click();
  ok((await mod.locator('.vsu-multi-err').textContent()).includes('affiliation') && await mod.isVisible(), 'pop-up: affiliation is required');
  await mod.locator('select[name=affiliation]').selectOption('SIMB Member');
  ok((await mod.locator('.vsu-su-submit').textContent()) === 'Sign up for 2 shifts', 'button says "Sign up for 2 shifts"');
  await p.waitForTimeout(1500);
  await p.screenshot({ path: SHOTS + '/multi-form-phone.png' });
  await mod.locator('.vsu-su-submit').click();
  await p.waitForSelector('.vsu-msg-ok');
  m = mails().filter(x => x.to === 'jordan@example.com');
  ok(m.length === 1 && (m[0].message.match(/border:1px solid #e5e7eb/g) || []).length === 2, 'one "please confirm" email listing both shifts');
  await p.goto(linkIn(m[0].message, 'confirm'));
  ok((await p.textContent('h1')).includes("You're signed up") && await p.locator('.vsu-card').count() === 2, 'one link confirms both shifts');
  await p.screenshot({ path: SHOTS + '/multi-confirmed-phone.png', fullPage: true });
  m = mails().filter(x => x.to === 'jordan@example.com');
  ok(m.length === 2 && m[1].subject.includes('2 volunteer shifts'), 'one combined "signed up" email');
  require('fs').writeFileSync(SHOTS + '/multi-email.html', m[1].message);
  // Admin roster on a phone.
  const admin = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const a = await admin.newPage();
  await a.goto(BASE + '/wp-login.php');
  await a.fill('#user_login', 'helper'); await a.fill('#user_pass', 'helper'); await a.click('#wp-submit');
  await a.waitForURL(/vsu=checkin/);
  ok(true, 'check-in helper lands on the phone check-in page');
  ok(await a.locator('.ci-bar [data-cmb-nav]').count() === 1, 'check-in page has the menu board ☰ menu');
  await a.goto(BASE + '/wp-admin/admin.php?page=vsu-rosters');
  await a.locator('table a').first().click();
  await a.screenshot({ path: SHOTS + '/roster-phone.png', fullPage: true });
  await a.locator('button.vsu-checkin').first().click();
  await a.waitForSelector('.vsu-in');
  ok(await a.locator('.vsu-in').count() === 1, 'check-in recorded with time');
  await a.screenshot({ path: SHOTS + '/roster-checked-in-phone.png' });
  // One "Add a volunteer" form for the event: several shifts, a note.
  const addf = a.locator('#vsu-add form');
  await addf.locator('input[name=name]').fill('Casey Walk');
  await addf.locator('input[name=email]').fill('casey@example.com');
  await addf.locator('input[name=comment]').fill('Brought by the band director');
  await addf.locator('select[name=affiliation]').selectOption('Other');
  const ticks = addf.locator('input[name="shifts[]"]');
  const nT = await ticks.count();
  await ticks.nth(0).check(); await ticks.nth(nT - 1).check();
  await addf.locator('.vsu-add-shift').nth(nT - 1).locator('select').selectOption('3');
  await addf.locator('input[name=checkin]').uncheck();
  await a.locator('#vsu-add').screenshot({ path: SHOTS + '/roster-add-form.png' });
  await addf.locator('button').click();
  await a.waitForSelector('.notice');
  const caseyRows = a.locator('tr:has-text("Casey Walk")');
  ok(await caseyRows.count() === 2 && (await caseyRows.nth(1).textContent()).includes('(3 spots)') && (await caseyRows.nth(0).textContent()).includes('Brought by the band director'), 'roster add: one form adds a person to two shifts (one with 3 spots) with a note');
  ok((await caseyRows.nth(0).textContent()).includes('Check in'), 'roster add: not checked in when unticked');
  const resp = await a.goto(BASE + '/wp-admin/admin.php?page=vsu-settings');
  ok((await a.content()).includes('not allowed') || resp.status() === 403, 'helper cannot open settings');

  // Desktop admin screens.
  const desk = await browser.newContext({ viewport: { width: 1400, height: 1000 } , deviceScaleFactor: 1 });
  const d = await desk.newPage();
  await d.goto(BASE + '/wp-login.php');
  await d.fill('#user_login', 'admin'); await d.fill('#user_pass', 'admin'); await d.click('#wp-submit');
  // Edit spots / note on an existing signup (admin).
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-rosters');
  await d.locator('table a').first().click();
  const row = d.locator('tr:has-text("Casey Walk")').first();
  await row.locator('.vsu-edit summary').click();
  await row.locator('select[name=spots]').selectOption('2');
  await row.locator('.vsu-edit input[name=comment]').fill('Plus a friend');
  await d.screenshot({ path: SHOTS + '/roster-edit.png', fullPage: true });
  await row.locator('.vsu-edit button').click();
  await d.waitForSelector('.notice');
  const row2 = await d.locator('tr:has-text("Casey Walk")').first().textContent();
  ok(row2.includes('(2 spots)') && row2.includes('Plus a friend'), 'roster: edit spots and note on a signup');
  await d.screenshot({ path: SHOTS + '/roster-desktop.png', fullPage: true });

  await d.goto(BASE + '/wp-admin/edit.php?post_type=vsu_event');
  await d.screenshot({ path: SHOTS + '/events-list.png' });
  await d.locator('a.row-title').first().click();
  await d.waitForSelector('#vsu-shift-rows');
  const rows = await d.locator('#vsu-shift-rows .vsu-shift-row').count();
  await d.click('#vsu-add-shift');
  ok(await d.locator('#vsu-shift-rows .vsu-shift-row').count() === rows + 1, 'Add a shift adds a row');
  await d.screenshot({ path: SHOTS + '/event-edit.png', fullPage: true });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-volunteers');
  await d.screenshot({ path: SHOTS + '/hours.png' });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-settings');
  await d.screenshot({ path: SHOTS + '/settings.png', fullPage: true });
  await d.goto(BASE + '/wp-admin/edit-tags.php?taxonomy=vsu_group&post_type=vsu_event');
  await d.locator('a.row-title').first().click();
  await d.fill('#vsu_from_name', 'Concessions Volunteers');
  await d.fill('#vsu_from_email', 'concessions@example.org');
  await d.fill('#vsu_signup_url', 'https://example.org/volunteer/concessions/');
  await d.screenshot({ path: SHOTS + '/group-sender.png', fullPage: true });
  await d.click('input[type=submit].button-primary');
  await d.waitForSelector('#message');
  await d.goto(BASE + '/wp-admin/edit-tags.php?taxonomy=vsu_group&post_type=vsu_event');
  ok((await d.textContent('#the-list')).includes('concessions@example.org'), 'group sender saved and shown in the list');
  await d.screenshot({ path: SHOTS + '/groups-list.png' });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-blast');
  await d.selectOption('#vsu-group', await d.locator('#vsu-group option', { hasText: /^Concessions/ }).getAttribute('value'));
  ok((await d.textContent('#vsu-blast-to')).includes('Concessions event'), 'picking a group shows how many of its volunteers get it');
  await d.fill('#vsu-subject', 'Volunteers needed');
  await d.fill('#vsu-message', 'We still need help at the next games.');
  await d.screenshot({ path: SHOTS + '/blast.png', fullPage: true });
  await d.click('button[value=test]');
  await d.waitForSelector('.notice');
  const t = mails().filter(x => /^\[TEST\] Volunteers needed/.test(x.subject)).pop();
  ok(t && t.message.includes('https://example.org/volunteer/concessions/'), 'group blast test: button opens the group signup page');
  ok(t && /concessions@example\.org/.test(JSON.stringify(t.headers)), 'group blast test: replies go to the group sender');
  ok((await d.inputValue('#vsu-group')) !== '0', 'group choice kept after the test');
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-volunteers');
  const href = await d.locator('a:has-text("Download hours")').getAttribute('href');
  const body = await (await d.request.get(href)).text();
  ok(body.includes('Shifts worked') && body.includes('Avery Johnson'), 'hours CSV downloads');

  await browser.close();
  console.log(failed ? 'SOME FAILED' : 'ALL PASS');
  process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
