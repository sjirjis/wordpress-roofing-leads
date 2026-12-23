// End-to-end tests in a real browser against a freshly started site. Run: npm test
// Runs three independent groups side by side, each with its own server: site pages (4320), simulated HubSpot (4321),
// "real" mode against a local mock (4322). One group only: node tests/e2e.mjs site|leads|real
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';
import { startMock } from './hubspot-mock.mjs';

const ROOT = fileURLToPath(new URL('..', import.meta.url));
const SHOTS = fileURLToPath(new URL('../screenshots/', import.meta.url));
const PORTS = { site: 4320, leads: 4321, real: 4322 };
const GROUP = process.argv[2];
const PORT = PORTS[GROUP];
const BASE = `http://localhost:${PORT}`;
const errors = [];
let passed = 0;

async function check(name, fn) {
  const t = Date.now();
  await fn();
  passed++;
  console.log(`  ok  ${name} (${((Date.now() - t) / 1000).toFixed(1)}s)`);
}

async function startSite(env = {}) {
  try {
    await fetch(BASE);
    throw new Error('Something is already running on port ' + PORT + '. Stop it first.');
  } catch (e) {
    if (e.message.startsWith('Something')) throw e;
  }
  const child = spawn(process.execPath, ['start.mjs'], { cwd: ROOT, env: { ...process.env, LSR_HUBSPOT_KEY: '', PORT: String(PORT), ...env } });
  let out = '';
  child.stdout.on('data', (d) => (out += d));
  child.stderr.on('data', (d) => (out += d));
  const until = Date.now() + 300000;
  while (!out.includes('Ready!')) {
    if (child.exitCode !== null || Date.now() > until) throw new Error('Server did not start:\n' + out);
    await new Promise((r) => setTimeout(r, 500));
  }
  return async () => {
    if (child.exitCode !== null || child.signalCode !== null) return;
    const gone = new Promise((r) => child.once('exit', r));
    child.kill();
    await gone;
  };
}

/** A new visitor: own browser context, so own cookie. */
async function visitor(browser, width = 1440) {
  const context = await browser.newContext({ viewport: { width, height: width < 500 ? 844 : 900 } });
  const page = await context.newPage();
  // Failed requests the tests provoke on purpose (422, 429, 404, 401) log a browser message; anything else is a bug.
  page.on('console', (m) => m.type() === 'error' && !/status of (401|404|422|429)/.test(m.text()) && errors.push(`${page.url()} ${m.text()}`));
  page.on('pageerror', (e) => errors.push(`${page.url()} ${e.message}`));
  return { context, page };
}

async function openQuote(page) {
  await page.goto(BASE + '/get-a-quote/');
  await page.waitForFunction(() => document.getElementById('lsr-email').value !== '');
}

/** Press the button and wait for the answer. */
async function submit(page) {
  const [res] = await Promise.all([page.waitForResponse((r) => r.url().includes('lsr/v1/quote')), page.click('.lsr-send')]);
  await page.waitForFunction(() => !document.querySelector('.lsr-send').disabled);
  return res;
}

/** Call an endpoint from inside the page, with the page's cookie and nonce. */
function api(page, path, body) {
  return page.evaluate(async ([p, b]) => {
    const opts = { headers: { 'X-WP-Nonce': window.LSR.nonce } };
    if (b) Object.assign(opts, { method: 'POST', headers: { ...opts.headers, 'Content-Type': 'application/json' }, body: JSON.stringify(b) });
    const res = await fetch(window.LSR.api + p, opts);
    return { status: res.status, json: await res.json() };
  }, [path, body || null]);
}

const state = async (page) => (await api(page, 'session')).json.state;
const formData = (page) => page.evaluate(() => Object.fromEntries(new FormData(document.getElementById('lsr-form'))));
const token = () => Array.from({ length: 32 }, () => Math.floor(Math.random() * 16).toString(16)).join('');
const steps = (page) => page.locator('#lsr-steps').innerText();
const noSideways = (page) => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function adminResetAll(browser) {
  const { context, page } = await visitor(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password'); // Playground's local default.
  await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
  await openQuote(page);
  const res = await api(page, 'reset-all', {});
  assert.equal(res.status, 200);
  await context.close();
}

/** Press the button and wait for the report to be replaced. */
async function runCleanup(page) {
  await page.waitForSelector('.care[data-fresh]');
  await Promise.all([page.waitForResponse((r) => r.url().includes('lsr-care/v1/run')), page.click('[data-care="run"]')]);
  await page.waitForFunction(() => /Done/.test(document.getElementById('care-msg').textContent));
}

const PAGES = ['', 'services', 'projects', 'reviews', 'get-a-quote', 'site-care', 'how-it-works', 'privacy', 'texting-terms'];

async function siteRun(browser) {
  console.log('\nSite pages and site care');
  const { context, page } = await visitor(browser);

  await check('every page loads at 1440 and 390 with no sideways scroll, banner and Upwork link present', async () => {
    const phone = await visitor(browser, 390);
    for (const p of [page, phone.page]) {
      for (const path of PAGES) {
        const res = await p.goto(`${BASE}/${path ? path + '/' : ''}`, { waitUntil: 'networkidle' });
        assert.equal(res.status(), 200, path);
        assert.ok(await noSideways(p), 'sideways scroll on ' + path);
        assert.equal(await p.locator('h1').count(), 1, 'one h1 on ' + path);
        assert.match(await p.locator('.demo-banner').innerText(), /Demo site\. The business is made up\./);
        assert.match(await p.locator('.upwork a').getAttribute('href'), /upwork\.com\/freelancers\/~01fefd062f114e8558/);
        assert.doesNotMatch(await p.content(), /<b>(Warning|Fatal error|Notice|Deprecated)<\/b>/, path);
      }
    }
    await phone.page.goto(BASE);
    await phone.page.click('.menu-btn');
    assert.ok(await phone.page.locator('#site-nav a', { hasText: 'Site care' }).isVisible(), 'phone menu opens');
    await phone.context.close();
  });

  await check('site care: cleanup removes the sample clutter and keeps real pages', async () => {
    await page.goto(BASE + '/site-care/');
    await runCleanup(page);
    const counts = await page.locator('.care-counts li b').allInnerTexts();
    // revisions, expired entries, trash, comments, files, space freed
    assert.ok(Number(counts[0]) >= 3, 'revisions ' + counts);
    assert.ok(Number(counts[1]) >= 2, 'transients ' + counts);
    assert.equal(counts[2], '2');
    assert.ok(Number(counts[3]) >= 3, 'comments ' + counts);
    assert.equal(counts[4], '3');
    for (const path of PAGES) assert.equal((await page.request.get(`${BASE}/${path ? path + '/' : ''}`)).status(), 200);
    await page.locator('.care summary').click();
    assert.match(await page.locator('.care details').innerText(), /lsr-demo-export\.tmp/);
  });

  await check('a saved copy of a page with an expired security code still works', async () => {
    const c = await visitor(browser);
    await c.page.route(/\/(site-care|get-a-quote)\/$/, async (route) => {
      const res = await route.fetch();
      const body = (await res.text()).replace(/"nonce":"[a-z0-9]+"/g, '"nonce":"0123456789"').replace(/<p class="care-when">[^<]*/, '<p class="care-when">OLD COPY');
      await route.fulfill({ response: res, body });
    });
    await c.page.goto(BASE + '/site-care/');
    await c.page.waitForSelector('.care[data-fresh]');
    assert.doesNotMatch(await c.page.locator('.care').innerText(), /OLD COPY/);
    await c.page.waitForTimeout(5500);
    await runCleanup(c.page);
    await openQuote(c.page);
    assert.equal((await submit(c.page)).status(), 200);
    await c.context.close();
  });
  errors.splice(0, errors.length, ...errors.filter((e) => !/status of 403/.test(e)));

  await check('site care: a second run finds nothing, new clutter can be added', async () => {
    await page.waitForTimeout(5500);
    await runCleanup(page);
    const counts = await page.locator('.care-counts li b').allInnerTexts();
    assert.deepEqual([counts[2], counts[4]], ['0', '0']);
    await page.waitForTimeout(5500);
    await page.click('[data-care="clutter"]');
    await page.waitForFunction(() => /Added/.test(document.getElementById('care-msg').textContent));
  });

  await check('screenshots', async () => {
    await page.goto(BASE, { waitUntil: 'networkidle' });
    await page.screenshot({ path: SHOTS + 'desktop.png', fullPage: false });
    const phone = await visitor(browser, 390);
    await phone.page.goto(BASE, { waitUntil: 'networkidle' });
    await phone.page.screenshot({ path: SHOTS + 'mobile.png' });
    await phone.context.close();
  });

  await context.close();
}

async function simulatedRun(browser) {
  console.log('\nSimulated HubSpot');
  const a = await visitor(browser);
  const b = await visitor(browser);
  const page = a.page;

  await check('consent box starts unticked and samples are made up', async () => {
    await openQuote(page);
    assert.equal(await page.isChecked('#lsr-consent'), false);
    const d = await formData(page);
    assert.match(d.email, /@example\.com$/);
    assert.match(d.phone, /555-01\d\d$/);
  });

  await check('new lead, keyboard only, without consent: saved, checked, sent, owner texted, no customer text', async () => {
    await page.focus('#lsr-name');
    for (let i = 0; i < 20 && !(await page.evaluate(() => document.activeElement.classList.contains('lsr-send'))); i++) await page.keyboard.press('Tab');
    await Promise.all([page.waitForResponse((r) => r.url().includes('lsr/v1/quote')), page.keyboard.press('Enter')]);
    await page.waitForSelector('#lsr-steps [data-step="customer_text"]');
    const text = await steps(page);
    for (const s of [/Request saved/, /new customer/, /Added to HubSpot/, /Owner texted/, /permission recorded: no/, /No text to the customer/]) assert.match(text, s);
    const st = await state(page);
    assert.equal(st.leads.length, 1);
    assert.equal(st.consent[0].consented, '0');
    assert.deepEqual(st.texts.map((t) => t.recipient), ['owner']);
  });

  await check('repeat lead updates the same record, and consent sends one customer text', async () => {
    await page.check('#lsr-consent');
    await submit(page);
    assert.match(await page.locator('#lsr-msg').innerText(), /already a customer/i);
    assert.match(await steps(page), /Already a customer, updated/);
    const st = await state(page);
    assert.equal(st.leads.length, 1);
    assert.equal(Number(st.leads[0].submit_count), 2);
    assert.equal(st.texts.filter((t) => t.recipient === 'customer').length, 1);
    await page.screenshot({ path: SHOTS + 'panel.png', fullPage: true });
  });

  await check('same phone with a different email is still recognized', async () => {
    await page.fill('#lsr-email', 'other.address@example.com');
    await submit(page);
    assert.match(await steps(page), /Matched by phone number/);
    assert.equal((await state(page)).leads.length, 1);
  });

  await check('double-clicking the button makes one lead and one owner text', async () => {
    const c = await visitor(browser);
    await openQuote(c.page);
    await c.page.dblclick('.lsr-send');
    await c.page.waitForSelector('#lsr-steps [data-step="customer_text"]');
    await c.page.waitForTimeout(1500);
    const st = await state(c.page);
    assert.equal(st.leads.length, 1);
    assert.equal(Number(st.leads[0].submit_count), 1);
    assert.equal(st.texts.length, 1);
    await c.context.close();
  });

  await check('two simultaneous copies of one send do the work once', async () => {
    const c = await visitor(browser);
    await openQuote(c.page);
    const d = { ...(await formData(c.page)), token: token() };
    const [x, y] = await Promise.all([api(c.page, 'quote', d), api(c.page, 'quote', d)]);
    assert.deepEqual([x.status, y.status], [200, 200]);
    const st = await state(c.page);
    assert.equal(st.leads.length, 1);
    assert.equal(st.texts.length, 1);
    assert.equal(st.consent.length, 1);
    await c.context.close();
  });

  await check('two simultaneous different sends for one person make one record', async () => {
    const c = await visitor(browser);
    await openQuote(c.page);
    const d = await formData(c.page);
    const both = await Promise.all([api(c.page, 'quote', { ...d, token: token() }), api(c.page, 'quote', { ...d, token: token() })]);
    assert.deepEqual(both.map((r) => r.status), [200, 200]);
    assert.deepEqual(both.map((r) => r.json.result.outcome).sort(), ['new', 'updated']);
    const st = await state(c.page);
    assert.equal(st.leads.length, 1);
    assert.equal(Number(st.leads[0].submit_count), 2);
    await c.context.close();
  });

  await check('HubSpot down: lead waits in the failed list, for this visitor only', async () => {
    await api(page, 'reset', {});
    await openQuote(page);
    await page.locator('.lsr-switch').click();
    await page.waitForFunction(() => document.getElementById('lsr-fail').checked);
    await submit(page);
    await page.waitForSelector('#lsr-failed li');
    assert.match(await steps(page), /HubSpot did not take it/);
    assert.match(await steps(page), /Owner texted/);

    await openQuote(b.page);
    assert.equal(await b.page.isChecked('#lsr-fail'), false);
    await submit(b.page);
    assert.match(await steps(b.page), /Added to HubSpot/);
  });

  await check('resend fails while the switch is on, delivers once it is off', async () => {
    await page.click('#lsr-failed button');
    await page.waitForFunction(() => /Still not through/.test(document.getElementById('lsr-msg').textContent));
    await page.locator('.lsr-switch').click();
    await page.waitForFunction(() => !document.getElementById('lsr-fail').checked);
    await page.click('#lsr-failed button');
    await page.waitForSelector('#lsr-failed-block', { state: 'hidden' });
    const st = await state(page);
    assert.equal(st.leads[0].crm_status, 'sent');
    assert.match(await steps(page), /Added to HubSpot/);
  });

  await check('one visitor cannot see or resend another visitor\'s lead', async () => {
    const mine = await state(page);
    const theirs = await state(b.page);
    assert.equal(mine.leads.length, 1);
    assert.equal(theirs.leads.length, 1);
    assert.notEqual(mine.leads[0].id, theirs.leads[0].id);
    assert.ok(!JSON.stringify(theirs).includes(mine.leads[0].email));
    assert.equal((await api(b.page, 'resend', { id: Number(mine.leads[0].id) })).status, 404);
  });

  await check('real contact details are refused; outsiders cannot write or erase everything', async () => {
    const d = { ...(await formData(page)), token: token() };
    for (const bad of [{ email: 'someone@gmail.com' }, { phone: '619-867-5309' }, { name: 'me@gmail.com' }]) {
      assert.equal((await api(page, 'quote', { ...d, ...bad })).status, 422, JSON.stringify(bad));
    }
    assert.equal((await api(page, 'quote', { ...d, website: 'http://spam' })).status, 400, 'honeypot');
    const noNonce = await page.evaluate(async () => (await fetch('/wp-json/lsr/v1/reset', { method: 'POST' })).status);
    assert.ok([401, 403].includes(noNonce));
    assert.ok([401, 403].includes((await api(page, 'reset-all', {})).status));
    await page.fill('#lsr-email', 'someone@gmail.com');
    await submit(page);
    assert.match(await page.locator('.lsr-error').innerText(), /example\.com/);
  });
  errors.splice(0, errors.length, ...errors.filter((e) => !/status of (400|403)/.test(e)));

  await check('reload keeps the data', async () => {
    await openQuote(page);
    await page.waitForSelector('#lsr-leads .lsr-record');
    assert.equal(await page.locator('#lsr-leads .lsr-record').count(), 1);
  });

  await check('"Reset my demo" clears only my data', async () => {
    await page.click('#lsr-reset');
    await page.waitForFunction(() => /erased/.test(document.getElementById('lsr-msg').textContent));
    const st = await state(page);
    assert.deepEqual([st.leads, st.events, st.texts, st.consent].map((x) => x.length), [0, 0, 0, 0]);
    assert.equal((await state(b.page)).leads.length, 1);
  });

  await check('nightly reset is scheduled and clears everyone', async () => {
    assert.ok((await state(page)).next_reset * 1000 > Date.now() - 86400000);
    await adminResetAll(browser);
    const st = await state(b.page);
    assert.deepEqual([st.leads, st.events, st.texts, st.consent].map((x) => x.length), [0, 0, 0, 0]);
  });

  await check('one visitor is limited to 10 requests an hour', async () => {
    const c = await visitor(browser);
    await openQuote(c.page);
    const d = await formData(c.page);
    const codes = [];
    for (let i = 0; i < 11; i++) codes.push((await api(c.page, 'quote', { ...d, token: token() })).status);
    assert.deepEqual(codes, [...Array(10).fill(200), 429]);
    await c.context.close();
  });

  console.log('  (closing visitors)');
  await a.context.close();
  await b.context.close();
}

async function realModeRun(browser, mock) {
  console.log('\nReal HubSpot mode against the local mock');
  const a = await visitor(browser);
  const page = a.page;
  const calls = (method) => mock.log.filter((l) => l.method === method);
  const existing = JSON.stringify(mock.contacts.get('101'));
  let myId;

  await check('the panel does not claim a live HubSpot connection', async () => {
    await openQuote(page);
    assert.match(await page.locator('#lsr-mode').innerText(), /Simulated \(local test server\)/);
  });

  await check('new lead is created with the key in the header', async () => {
    await submit(page);
    const post = calls('POST')[0];
    assert.equal(post.path, '/crm/objects/2026-09/contacts');
    assert.equal(post.auth, 'Bearer test-key-not-real');
    assert.match(post.body.properties.email, /@example\.com$/);
    myId = [...mock.contacts.keys()].find((k) => k !== '101');
    assert.ok(myId);
    assert.ok(!(await page.content()).includes('test-key-not-real'), 'key never reaches the page');
  });

  await check('repeat lead updates the contact the demo created, by id', async () => {
    await submit(page);
    assert.equal(calls('PATCH').at(-1).id, myId);
    assert.equal(mock.contacts.size, 2);
  });

  await check('an email already in HubSpot is left unchanged, with a plain message', async () => {
    const c = await visitor(browser);
    await openQuote(c.page);
    await c.page.fill('#lsr-email', 'already.here@example.com');
    await c.page.fill('#lsr-phone', '(208) 555-0111');
    await submit(c.page);
    assert.match(await c.page.locator('#lsr-msg').innerText(), /left unchanged/);
    assert.match(await steps(c.page), /Already in HubSpot\. Left unchanged\./);
    assert.match(await c.page.locator('#lsr-leads').innerText(), /left as is/);
    // Sending again must still not touch it, and resetting must not delete it.
    await submit(c.page);
    await c.page.click('#lsr-reset');
    await c.page.waitForFunction(() => /erased/.test(document.getElementById('lsr-msg').textContent));
    assert.equal(JSON.stringify(mock.contacts.get('101')), existing);
    await openQuote(c.page);
    await c.page.fill('#lsr-email', 'already.here@example.com');
    await submit(c.page); // left in place for the nightly reset below
    await c.context.close();
  });

  await check('a typed real email never reaches HubSpot', async () => {
    const before = mock.log.length;
    const d = { ...(await formData(page)), token: token() };
    for (const email of ['stranger@gmail.com', 'x@example.com.evil.io', 'x@notexample.com']) {
      assert.equal((await api(page, 'quote', { ...d, email })).status, 422, email);
    }
    assert.equal(mock.log.length, before);
  });

  await check('HubSpot down: failed list, then resend delivers', async () => {
    const c = await visitor(browser);
    await openQuote(c.page);
    mock.state.down = true;
    await submit(c.page);
    await c.page.waitForSelector('#lsr-failed li');
    assert.match(await c.page.locator('#lsr-failed').innerText(), /error 503/);
    mock.state.down = false;
    await c.page.click('#lsr-failed button');
    await c.page.waitForSelector('#lsr-failed-block', { state: 'hidden' });
    assert.equal(mock.contacts.size, 3);
    await c.context.close();
  });

  await check('"Reset my demo" deletes only that visitor\'s own contact', async () => {
    await page.click('#lsr-reset');
    await page.waitForFunction(() => /erased/.test(document.getElementById('lsr-msg').textContent));
    assert.deepEqual(calls('DELETE').map((l) => l.id), [myId]);
    assert.equal(mock.contacts.size, 2);
  });

  await check('nightly reset deletes every contact the demo created, and nothing else', async () => {
    await adminResetAll(browser);
    assert.deepEqual([...mock.contacts.keys()], ['101']);
    assert.equal(JSON.stringify(mock.contacts.get('101')), existing);
    assert.ok(!mock.log.some((l) => l.id === '101'), 'no request ever named the existing contact');
    assert.ok(!mock.log.some((l) => l.query), 'no update-by-email requests');
  });

  await a.context.close();
}

async function runGroup() {
  const browser = await chromium.launch({ channel: 'msedge' });
  let stop;
  let mock;
  try {
    if (GROUP === 'real') mock = await startMock();
    stop = await startSite(mock ? { LSR_HUBSPOT_KEY: 'test-key-not-real', LSR_HUBSPOT_BASE: mock.url } : {});
    if (GROUP === 'site') await siteRun(browser);
    if (GROUP === 'leads') await simulatedRun(browser);
    if (GROUP === 'real') await realModeRun(browser, mock);
    assert.deepEqual(errors, [], 'console errors');
    console.log(`\nGroup ${GROUP}: all ${passed} checks passed, no console errors.`);
  } catch (e) {
    console.error(`\nGroup ${GROUP} FAILED after`, passed, 'passing checks:\n', e);
    console.error(errors.join('\n'));
    process.exitCode = 1;
  } finally {
    await stop?.().catch(() => {});
    await mock?.close();
    await browser.close();
  }
}

/** Run every group at once, each in its own process, and print each one's output in one piece. */
async function runAll() {
  const results = await Promise.all(Object.keys(PORTS).map((g) => new Promise((done) => {
    const child = spawn(process.execPath, [fileURLToPath(import.meta.url), g], { cwd: ROOT });
    let out = '';
    child.stdout.on('data', (d) => (out += d));
    child.stderr.on('data', (d) => (out += d));
    child.once('close', (code) => { console.log(out); done(code === 0 ? (out.match(/^  ok  /gm) || []).length : null); });
  })));
  if (results.includes(null)) {
    console.error('FAILED: see the group above.');
    process.exitCode = 1;
  } else {
    console.log(`All ${results.reduce((x, y) => x + y, 0)} checks passed.`);
  }
}

if (!GROUP) await runAll();
else if (PORT) await runGroup();
else throw new Error('Unknown group: ' + GROUP);
