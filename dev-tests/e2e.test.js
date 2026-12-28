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
const linkIn = (html, what) => { const m = html.match(new RegExp('href="([^"]*vsu=' + what + '[^"]*)"')); return m ? m[1].replace(/&#038;|&amp;/g, '&') : null; };

(async () => {
  const browser = await chromium.launch();
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const p = await phone.newPage();

  await p.goto(PAGE);
  ok(await p.locator('.vsu-event').count() === 2, 'signup page shows the 2 released events');
  ok((await p.textContent('.vsu')).includes('More signups open'), 'shows when more signups open');
  await p.screenshot({ path: SHOTS + '/signup-page-phone.png', fullPage: true });

  const shift = p.locator('.vsu-shift').nth(2); // Cleanup, 3 spots.
  await shift.locator('summary').click();
  await shift.locator('input[name=name]').fill('Morgan Rivera');
  await shift.locator('input[name=email]').fill('morgan@example.com');
  await shift.locator('input[name=phone]').fill('440-555-0199');
  await shift.screenshot({ path: SHOTS + '/signup-form-phone.png' });
  await p.waitForTimeout(2100);
  await shift.locator('button[type=submit]').click();
  await p.waitForSelector('.vsu-msg-ok');
  ok((await p.textContent('.vsu-msg')).includes('sent you an email'), 'after the form: check your email');
  ok((await p.textContent('#' + (await shift.getAttribute('id')))).includes('2 of 3'), 'pending signup holds a spot (2 of 3 left)');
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
  await sh2.locator('button[type=submit]').click();
  await p.waitForSelector('.vsu-msg-err');
  ok((await p.textContent('.vsu-msg')).includes("can't be used"), 'blocked email domain refused');
  await p.screenshot({ path: SHOTS + '/blocked-domain-phone.png' });
  // Admin roster on a phone.
  const admin = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const a = await admin.newPage();
  await a.goto(BASE + '/wp-login.php');
  await a.fill('#user_login', 'helper'); await a.fill('#user_pass', 'helper'); await a.click('#wp-submit');
  await a.waitForURL(/vsu=checkin/);
  ok(true, 'check-in helper lands on the phone check-in page');
  await a.goto(BASE + '/wp-admin/admin.php?page=vsu-rosters');
  await a.locator('table a').first().click();
  await a.screenshot({ path: SHOTS + '/roster-phone.png', fullPage: true });
  await a.locator('button.vsu-checkin').first().click();
  await a.waitForSelector('.vsu-in');
  ok(await a.locator('.vsu-in').count() === 1, 'check-in recorded with time');
  await a.screenshot({ path: SHOTS + '/roster-checked-in-phone.png' });
  const resp = await a.goto(BASE + '/wp-admin/admin.php?page=vsu-settings');
  ok((await a.content()).includes('not allowed') || resp.status() === 403, 'helper cannot open settings');

  // Desktop admin screens.
  const desk = await browser.newContext({ viewport: { width: 1400, height: 1000 } , deviceScaleFactor: 1 });
  const d = await desk.newPage();
  await d.goto(BASE + '/wp-login.php');
  await d.fill('#user_login', 'admin'); await d.fill('#user_pass', 'admin'); await d.click('#wp-submit');
  await d.goto(BASE + '/wp-admin/edit.php?post_type=vsu_event');
  await d.screenshot({ path: SHOTS + '/events-list.png' });
  await d.locator('a.row-title').first().click();
  await d.waitForSelector('#vsu-shift-rows');
  await d.click('#vsu-add-shift');
  ok(await d.locator('#vsu-shift-rows .vsu-shift-row').count() === 4, 'Add a shift adds a row');
  await d.screenshot({ path: SHOTS + '/event-edit.png', fullPage: true });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-volunteers');
  await d.screenshot({ path: SHOTS + '/hours.png' });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-settings');
  await d.screenshot({ path: SHOTS + '/settings.png', fullPage: true });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-blast');
  await d.screenshot({ path: SHOTS + '/blast.png' });
  await d.goto(BASE + '/wp-admin/admin.php?page=vsu-volunteers');
  const href = await d.locator('a:has-text("Download hours")').getAttribute('href');
  const body = await (await d.request.get(href)).text();
  ok(body.includes('Shifts worked') && body.includes('Avery Johnson'), 'hours CSV downloads');

  await browser.close();
  console.log(failed ? 'SOME FAILED' : 'ALL PASS');
  process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
