// Phone/tablet check-in page (includes/checkin.php) against a seeded local site.
// Adds an event dated today, then: login redirect, auto-open today's event,
// tap to check in, undo, search, walk-in, second device sees the change.
// WP="wp --allow-root" WP_PATH=<site> node dev-tests/checkin.test.js http://localhost:8090
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const BASE = process.argv[2] || 'http://localhost:8090';
const SHOTS = process.env.SHOTS || '/tmp/vsu-shots';
const WP = (process.env.WP || 'wp').split(' ');
const WP_PATH = process.env.WP_PATH || '.';
let failed = false;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failed = true; };
const wp = (code) => execFileSync(WP[0], WP.slice(1).concat(['eval', code, '--path=' + WP_PATH])).toString();

wp(`require_once VSU_DIR . 'includes/admin-event.php';
$id = wp_insert_post( array( 'post_type' => 'vsu_event', 'post_status' => 'publish', 'post_title' => 'Basketball Concessions' ) );
update_post_meta( $id, '_vsu_date', vsu_today() );
update_post_meta( $id, '_vsu_location', 'High School Cafeteria' );
vsu_save_shift_rows( $id, vsu_today(), array( array( 'name' => 'JV Game', 'start' => '17:00', 'end' => '19:00', 'spots' => 4 ), array( 'name' => 'Varsity Game', 'start' => '19:00', 'end' => '21:00', 'spots' => 4 ) ) );
$sh = vsu_event_shifts( $id );
foreach ( array( 'Casey Morgan', 'Drew Allen', 'Jamie Fox', 'Pat Kim', 'Robin Diaz' ) as $i => $n ) {
  $v = vsu_upsert_volunteer( strtolower( str_replace( ' ', '.', $n ) ) . '@example.com', $n, '', vsu_affiliations()[ $i % 6 ] );
  vsu_create_signup( $sh[ $i % 2 ], $v, 3 === $i ? 'pending' : 'confirmed', 'web' );
}
// 35 past events; the newest one has a check-in and a no-show.
for ( $n = 1; $n <= 35; $n++ ) {
  $id = wp_insert_post( array( 'post_type' => 'vsu_event', 'post_status' => 'publish', 'post_title' => 'Past game ' . $n ) );
  $d = substr( vsu_add_days( vsu_today() . ' 12:00:00', -7 * $n ), 0, 10 );
  update_post_meta( $id, '_vsu_date', $d );
  if ( 1 === $n ) {
    vsu_save_shift_rows( $id, $d, array( array( 'name' => 'Varsity Game', 'start' => '19:00', 'end' => '21:00', 'spots' => 4 ) ) );
    $sh = vsu_event_shifts( $id );
    foreach ( array( 'Casey Morgan', 'Drew Allen' ) as $i => $name ) {
      $s = vsu_create_signup( $sh[0], vsu_upsert_volunteer( strtolower( str_replace( ' ', '.', $name ) ) . '@example.com', $name ), 'confirmed', 'web' );
      if ( ! $i ) { vsu_check_in( is_object( $s ) ? $s->id : $s, 1 ); }
    }
  }
}`);

(async () => {
  const browser = await chromium.launch();
  const add = async (p, name, email, shift, more) => {
    await p.click('#ci-add-open');
    await p.fill('#ci-add-form input[name=name]', name); await p.fill('#ci-add-form input[name=email]', email); await p.selectOption('#ci-add-form select[name=affiliation]', 'Student');
    await p.selectOption('#ci-add-shift', { index: shift });
    if (more) await more();
    await p.click('#ci-add-go'); await p.waitForSelector('.ci-person:has-text("' + name + '")');
  };
  const login = async (ctx) => {
    const p = await ctx.newPage();
    await p.goto(BASE + '/?vsu=checkin');
    ok(/wp-login\.php/.test(p.url()), 'signed-out visit goes to the login page');
    await p.fill('#user_login', 'helper'); await p.fill('#user_pass', 'helper'); await p.click('#wp-submit');
    await p.waitForSelector('.ci-person');
    return p;
  };
  const phone = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const p = await login(phone);
  ok((await p.textContent('.ci-bar-title')).includes('Basketball Concessions'), "today's event opens by itself");
  ok(await p.locator('.ci-person').count() === 5, 'all 5 signups listed');
  ok((await p.textContent('#ci-count')).includes('0 of 4'), 'count shows 0 of 4 (one not confirmed)');
  await p.screenshot({ path: SHOTS + '/checkin-phone.png' });

  await p.locator('.ci-person', { hasText: 'Casey Morgan' }).locator('.ci-tap').click();
  await p.waitForFunction(() => document.querySelector('#ci-count').textContent.indexOf('1 of 4') === 0);
  await p.waitForTimeout(500);
  ok(await p.locator('.ci-in').count() === 1, 'tap checks in');
  await p.locator('.ci-person', { hasText: 'Pat Kim' }).locator('.ci-tap').click();
  await p.waitForFunction(() => document.querySelector('#ci-count').textContent.indexOf('2 of 5') === 0);
  ok(true, 'checking in an unconfirmed signup confirms it (2 of 5)');
  await p.waitForTimeout(400);
  await p.screenshot({ path: SHOTS + '/checkin-phone-tapped.png' });

  // Second device sees it on its next refresh.
  const tab = await browser.newContext({ viewport: { width: 1024, height: 768 }, deviceScaleFactor: 2 });
  const t = await login(tab);
  ok(await t.locator('.ci-in').count() === 2, 'tablet shows the same check-ins');
  await t.screenshot({ path: SHOTS + '/checkin-tablet.png' });

  p.once('dialog', d => d.accept());
  await p.locator('.ci-person', { hasText: 'Pat Kim' }).locator('.ci-tap').click();
  await p.waitForFunction(() => document.querySelector('#ci-count').textContent.indexOf('1 of') === 0);
  ok(true, 'tap again (with confirm) undoes');

  await p.fill('#ci-search', 'drew');
  ok(await p.locator('.ci-person').count() === 1, 'search narrows the list');
  await p.fill('#ci-search', '');

  await p.click('#ci-add-open');
  await p.fill('#ci-add-form input[name=name]', 'Walk In Person');
  await p.fill('#ci-add-form input[name=email]', 'walkin@example.com');
  await p.selectOption('#ci-add-form select[name=affiliation]', 'Key Club Member');
  await p.selectOption('#ci-add-shift', { index: 1 });
  await p.uncheck('#ci-add-form [name=checkin]');
  ok((await p.textContent('#ci-add-go')) === 'Add', 'button says Add when not checking in');
  await p.check('#ci-add-form [name=checkin]');
  ok((await p.textContent('#ci-add-go')) === 'Add and check in', 'button says Add and check in');
  await p.screenshot({ path: SHOTS + '/checkin-walkin-phone.png' });
  await p.click('#ci-add-form button[type=submit]');
  await p.waitForSelector('.ci-person:has-text("Walk In Person").ci-in');
  ok(true, 'walk-in added and checked in');

  await add(p, 'Later Today', 'later@example.com', 0, async () => { await p.uncheck('#ci-add-form [name=checkin]'); });
  ok(await p.locator('.ci-person:has-text("Later Today"):not(.ci-in)').count() === 1, 'today without the tick: on the roster, not checked in');

  await t.waitForSelector('.ci-person:has-text("Walk In Person")', { timeout: 20000 });
  ok(true, 'tablet picks up the walk-in within 15 s');

  const out = wp(`global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . vsu_table( 'signups' ) . " s JOIN {$wpdb->posts} p ON p.ID = s.event_id WHERE p.post_title = 'Basketball Concessions' AND s.checked_in_at IS NOT NULL AND s.checked_in_by > 0" );`);
  ok(out.trim() === '2', 'database has 2 check-ins with who did them');

  await p.goto(BASE + '/?vsu=checkin&event=999999');
  ok((await p.textContent('.ci-tabs [aria-current]')) === 'Today', 'bad event id falls back to Today');

  // Tabs.
  ok((await p.locator('.ci-tabs a').allTextContents()).join() === 'Past,Today,Upcoming', 'three tabs');
  ok(await p.locator('.ci-back').count() === 0, "no back arrow on the day's only event");
  await p.click('.ci-tabs >> text=Upcoming');
  const up = await p.locator('.ci-events li').allInnerTexts();
  ok(up.length === 4 && up[0].includes('Berea-Midpark') && up[0].includes('5 of 15 spots filled'), 'upcoming, soonest first, spots filled: ' + up.length + ' ' + up[0].replace(/\n/g, ' | '));
  ok(await p.locator('text=Log out').count() === 0, 'no Log out link (menu board menu is there)');
  await p.screenshot({ path: SHOTS + '/checkin-upcoming-phone.png' });
  await p.click('.ci-events a'); await p.waitForSelector('.ci-person');
  ok(await p.locator('.ci-person').count() === 5 && await p.locator('button.ci-tap').count() === 0, 'upcoming event has no check-in');
  ok((await p.textContent('#ci-count')) === '5 of 15 filled', 'header counts spots filled');
  ok((await p.textContent('.ci-tabs [aria-current]')) === 'Upcoming', 'Upcoming stays marked');
  await p.screenshot({ path: SHOTS + '/checkin-upcoming-event-phone.png' });
  const early = await p.evaluate(async () => {
    const C = window.VSU_CI, id = C.data.shifts[0].people[0].id, sh = C.data.shifts[0].id;
    const send = async (q) => (await (await fetch(C.ajax, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: q + '&nonce=' + C.nonce })).json()).success;
    return [await send('action=vsu_ci_toggle&on=1&signup=' + id), await send('action=vsu_ci_add&name=Jamie Early&email=a@example.com&affiliation=Student&shift=' + sh)];
  });
  ok(!early[0] && early[1], 'server refuses early check-in, allows adding');
  await p.reload(); await p.waitForSelector('.ci-person');
  ok(await p.locator('.ci-in').count() === 0, 'added ahead of time is never checked in');
  wp("delete_option( 'vsu_dev_mails' );");
  await add(p, 'Morgan Ahead', 'morgan.ahead@example.com', 2, async () => {
    ok(await p.locator('#ci-add-form [name=checkin]').count() === 0, 'no check-in tick before the day');
    await p.selectOption('#ci-add-form [name=spots]', '2');
    await p.screenshot({ path: SHOTS + '/checkin-add-upcoming-phone.png' });
  });
  ok((await p.locator('.ci-person', { hasText: 'Morgan Ahead' }).innerText()).includes('(2 spots)'), 'added to an upcoming shift with 2 spots');
  await p.screenshot({ path: SHOTS + '/checkin-upcoming-added-phone.png' });
  ok(wp("echo count( (array) get_option( 'vsu_dev_mails', array() ) );").trim() === '0', 'no email sent');
  await p.click('#ci-add-open');
  await p.fill('#ci-add-form input[name=name]', 'Morgan Ahead'); await p.fill('#ci-add-form input[name=email]', 'morgan.ahead@example.com'); await p.selectOption('#ci-add-form select[name=affiliation]', 'Parent of Student');
  await p.selectOption('#ci-add-shift', { index: 2 });
  await p.click('#ci-add-go'); await p.waitForFunction(() => document.querySelector('#ci-add-err').textContent);
  ok((await p.textContent('#ci-add-err')).includes('already on this shift'), 'adding twice says so');
  await p.click('#ci-add-cancel');
  await p.click('.ci-back');
  ok(await p.locator('.ci-events li').count() === 4, 'back arrow returns to Upcoming');

  await p.click('.ci-tabs >> text=Past');
  let past = await p.locator('.ci-events li').allInnerTexts();
  ok(past.length === 30 && past[0].includes('Past game 1') && past[0].includes('1 of 2 checked in'), 'past, newest first: ' + past[0].replace(/\n/g, ' | '));
  await p.screenshot({ path: SHOTS + '/checkin-past-phone.png' });
  await p.click('text=Older events');
  ok(await p.locator('.ci-events li').count() === 5, 'second page of past events');
  ok(await p.locator('text=Full rosters').count() === 0, 'no Full rosters link');
  await p.click('text=‹ Back'); await p.click('.ci-events a'); await p.waitForSelector('.ci-person');
  await p.screenshot({ path: SHOTS + '/checkin-past-event-phone.png' });
  let asked = '';
  p.once('dialog', d => { asked = d.message(); d.dismiss(); });
  await p.locator('.ci-person:not(.ci-in) .ci-tap').click();
  await p.waitForTimeout(300);
  ok(asked.includes('is over') && await p.locator('.ci-in').count() === 1, 'past event asks before checking in');

  await t.goto(BASE + '/?vsu=checkin&tab=upcoming');
  await t.screenshot({ path: SHOTS + '/checkin-upcoming-tablet.png' });

  wp("foreach ( vsu_checkin_events( 'today' ) as $id ) wp_trash_post( $id );");
  await p.goto(BASE + '/?vsu=checkin');
  ok((await p.textContent('.ci-main')).includes('No event today') && await p.locator('.ci-events li').count() === 1 && (await p.textContent('.ci-tabs [aria-current]')) === 'Today', 'nothing today: says so and shows the next event');
  await p.screenshot({ path: SHOTS + '/checkin-events-phone.png' });

  await browser.close();
  console.log(failed ? 'SOME FAILED' : 'ALL PASS');
  process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
