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
  $v = vsu_upsert_volunteer( strtolower( str_replace( ' ', '.', $n ) ) . '@example.com', $n, '440-555-02' . ( 10 + $i ) );
  vsu_create_signup( $sh[ $i % 2 ], $v, 3 === $i ? 'pending' : 'confirmed', 'web' );
}`);

(async () => {
  const browser = await chromium.launch();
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
  await p.selectOption('#ci-add-shift', { index: 1 });
  await p.screenshot({ path: SHOTS + '/checkin-walkin-phone.png' });
  await p.click('#ci-add-form button[type=submit]');
  await p.waitForSelector('.ci-person:has-text("Walk In Person").ci-in');
  ok(true, 'walk-in added and checked in');

  await t.waitForSelector('.ci-person:has-text("Walk In Person")', { timeout: 20000 });
  ok(true, 'tablet picks up the walk-in within 15 s');

  const out = wp(`global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . vsu_table( 'signups' ) . " s JOIN {$wpdb->posts} p ON p.ID = s.event_id WHERE p.post_title = 'Basketball Concessions' AND s.checked_in_at IS NOT NULL AND s.checked_in_by > 0" );`);
  ok(out.trim() === '2', 'database has 2 check-ins with who did them');

  await p.goto(BASE + '/?vsu=checkin&event=999999');
  ok(await p.locator('.ci-events').count() === 1, 'bad event id shows the event list');
  await p.screenshot({ path: SHOTS + '/checkin-events-phone.png' });

  await browser.close();
  console.log(failed ? 'SOME FAILED' : 'ALL PASS');
  process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
