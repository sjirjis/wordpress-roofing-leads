// Checks the published site in a real, visible browser at a person's pace. Run: node tests/live-check.mjs [address] [leads|pages|care]
// Uses made-up details only and erases its own data. About 32 seconds between page loads, so a full run takes several minutes.
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const BASE = (process.argv[2] || 'https://stevenjirjisportfolio-d30rdy6d3p.live-website.com/roofing').replace(/\/$/, '');
const ONLY = process.argv[3];
const SHOTS = fileURLToPath(new URL('../screenshots/', import.meta.url));
const PAGES = ['', 'services', 'projects', 'reviews', 'get-a-quote', 'site-care', 'how-it-works', 'privacy', 'texting-terms'];
const errors = [];
let failed = 0;
let passed = 0;
let lastLoad = 0;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const pause = () => wait(1500 + Math.random() * 2000);

async function check(name, fn) {
  try { await fn(); passed++; console.log('  ok    ' + name); }
  catch (e) { failed++; console.log('  FAIL  ' + name + '\n        ' + String(e.message).split('\n').slice(0, 6).join('\n        ')); }
}
async function open(page, path) {
  const gap = /localhost/.test(BASE) ? 0 : lastLoad + 30000 + Math.random() * 5000 - Date.now();
  if (gap > 0) await wait(gap);
  lastLoad = Date.now();
  const res = await page.goto(`${BASE}/${path ? path + '/' : ''}`, { waitUntil: 'load' });
  await pause();
  return res;
}
async function visitor(browser) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  page.on('console', (m) => m.type() === 'error' && !/status of (400|401|403|404|422|429)/.test(m.text()) && errors.push(`${page.url()} ${m.text()}`));
  page.on('pageerror', (e) => errors.push(`${page.url()} ${e.message}`));
  return { context, page };
}
const api = (page, path, body) => page.evaluate(async ([p, b]) => {
  const opts = { headers: { 'X-WP-Nonce': window.LSR.nonce } };
  if (b) Object.assign(opts, { method: 'POST', headers: { ...opts.headers, 'Content-Type': 'application/json' }, body: JSON.stringify(b) });
  const res = await fetch(window.LSR.api + p, opts);
  return { status: res.status, json: await res.json() };
}, [path, body || null]);
const state = async (page) => (await api(page, 'session')).json.state;
const token = () => Array.from({ length: 32 }, () => Math.floor(Math.random() * 16).toString(16)).join('');
const formData = (page) => page.evaluate(() => Object.fromEntries(new FormData(document.getElementById('lsr-form'))));
const steps = (page) => page.locator('#lsr-steps').innerText();
async function openQuote(page) {
  await open(page, 'get-a-quote');
  await page.waitForFunction(() => document.getElementById('lsr-email').value !== '');
}
async function submit(page) {
  await pause();
  const [res] = await Promise.all([page.waitForResponse((r) => r.url().includes('lsr/v1/quote')), page.click('.lsr-send')]);
  await page.waitForFunction(() => !document.querySelector('.lsr-send').disabled);
  return res;
}
async function reset(page) {
  await api(page, 'reset', {});
}

async function leads(browser) {
  const a = await visitor(browser);
  const b = await visitor(browser);
  const page = a.page;
  await openQuote(page);
  await check('new request: saved, checked, sent, owner texted, nothing to the customer without consent', async () => {
    assert.equal(await page.isChecked('#lsr-consent'), false);
    assert.equal((await submit(page)).status(), 200);
    const text = await steps(page);
    for (const s of [/Request saved/, /new customer/, /Added to HubSpot/, /Owner texted/, /permission recorded: no/, /No text to the customer/]) assert.match(text, s);
    assert.deepEqual((await state(page)).texts.map((t) => t.recipient), ['owner']);
  });
  await check('repeat request updates the same record; consent sends one customer text', async () => {
    await page.check('#lsr-consent');
    await submit(page);
    const st = await state(page);
    assert.equal(st.leads.length, 1);
    assert.equal(Number(st.leads[0].submit_count), 2);
    assert.equal(st.texts.filter((t) => t.recipient === 'customer').length, 1);
  });
  await check('same phone, different email: still one record', async () => {
    await page.fill('#lsr-email', 'other.address@example.com');
    await submit(page);
    assert.match(await steps(page), /Matched by phone number/);
    assert.equal((await state(page)).leads.length, 1);
  });
  await page.screenshot({ path: SHOTS + 'live-panel.png', fullPage: true });
  await check('HubSpot down: waits in the failed list, resend delivers once it is back', async () => {
    await page.locator('.lsr-switch').click();
    await wait(2500);
    await submit(page);
    await page.waitForSelector('#lsr-failed li');
    await pause();
    await page.locator('.lsr-switch').click();
    await wait(2500);
    await page.click('#lsr-failed button');
    await page.waitForSelector('#lsr-failed-block', { state: 'hidden' });
    assert.equal((await state(page)).leads[0].crm_status, 'sent');
  });
  await openQuote(b.page);
  await check('two simultaneous copies of one send do the work once (MySQL)', async () => {
    const d = { ...(await formData(b.page)), token: token() };
    const r = await Promise.all([api(b.page, 'quote', d), api(b.page, 'quote', d)]);
    assert.deepEqual(r.map((x) => x.status), [200, 200]);
    const st = await state(b.page);
    assert.deepEqual([st.leads.length, st.texts.length, st.consent.length], [1, 1, 1]);
  });
  await check('two simultaneous different sends for one person make one record (MySQL)', async () => {
    await reset(b.page);
    const d = await formData(b.page);
    const r = await Promise.all([api(b.page, 'quote', { ...d, token: token() }), api(b.page, 'quote', { ...d, token: token() })]);
    assert.deepEqual(r.map((x) => x.status), [200, 200]);
    const st = await state(b.page);
    assert.equal(st.leads.length, 1);
    assert.equal(Number(st.leads[0].submit_count), 2);
  });
  await check('visitors cannot see or resend each other\'s requests', async () => {
    const mine = await state(page);
    const theirs = await state(b.page);
    assert.notEqual(mine.leads[0].id, theirs.leads[0].id);
    assert.ok(!JSON.stringify(theirs).includes(mine.leads[0].email));
    assert.equal((await api(b.page, 'resend', { id: Number(mine.leads[0].id) })).status, 404);
  });
  await check('real contact details refused; outsiders cannot erase everything', async () => {
    const d = { ...(await formData(b.page)), token: token() };
    for (const bad of [{ email: 'someone@gmail.com' }, { phone: '619-867-5309' }]) assert.equal((await api(b.page, 'quote', { ...d, ...bad })).status, 422);
    assert.ok([401, 403].includes((await api(b.page, 'reset-all', {})).status));
  });
  await check('a visitor is stopped after 10 requests an hour', async () => {
    const d = await formData(b.page);
    let last;
    let n = 3; // sent above
    for (; n < 13; n++) { last = (await api(b.page, 'quote', { ...d, token: token() })).status; if (last !== 200) break; await wait(1000); }
    assert.equal(last, 429);
    assert.ok(n === 10 || n === 9, 'stopped after ' + n);
  });
  await openQuote(page);
  await check('reload keeps the data, Reset erases only mine', async () => {
    await page.waitForSelector('#lsr-leads .lsr-record');
    await page.click('#lsr-reset');
    await page.waitForFunction(() => /erased/.test(document.getElementById('lsr-msg').textContent));
    assert.equal((await state(page)).leads.length, 0);
    assert.equal((await state(b.page)).leads.length, 1);
    await reset(b.page);
  });
  await a.context.close();
  await b.context.close();
}

async function pages(browser) {
  const { context, page } = await visitor(browser);
  for (const path of PAGES) {
    await check('/' + path + ' at desktop and phone width', async () => {
      const res = await open(page, path);
      assert.equal(res.status(), 200);
      assert.equal(await page.locator('h1').count(), 1);
      assert.match(await page.locator('.demo-banner').innerText(), /Demo site\. The business is made up\./);
      assert.match(await page.locator('.upwork a').getAttribute('href'), /upwork\.com\/freelancers\/~01fefd062f114e8558/);
      assert.doesNotMatch(await page.content(), /<b>(Warning|Fatal error|Notice|Deprecated)<\/b>/);
      if (!path) await page.screenshot({ path: SHOTS + 'live-desktop.png' });
      for (const width of [1440, 390]) {
        await page.setViewportSize({ width, height: 844 });
        await wait(600);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'sideways scroll at ' + width);
      }
      if (!path) await page.screenshot({ path: SHOTS + 'live-mobile.png' });
      await page.setViewportSize({ width: 1440, height: 900 });
    });
  }
  await context.close();
}

async function care(browser) {
  const { context, page } = await visitor(browser);
  const counts = () => page.locator('.care-counts li b').allInnerTexts();
  const when = () => page.locator('.care-when').innerText();
  await open(page, 'site-care');
  await check('"Add sample clutter" then "Run cleanup now" shows the new result', async () => {
    await page.click('[data-care="clutter"]');
    await page.waitForFunction(() => /Added/.test(document.getElementById('care-msg').textContent));
    await wait(6500);
    await page.click('[data-care="run"]');
    await wait(6000);
    const c = await counts();
    assert.ok(c.length === 6, 'no results shown after the cleanup');
    assert.equal(c[2], '2');
    assert.equal(c[4], '3');
    console.log('        shown: ' + (await when()) + ' | ' + c.join(', '));
  });
  await page.screenshot({ path: SHOTS + 'live-care.png', fullPage: true });
  await check('a new visitor sees that same latest result', async () => {
    const seen = await when();
    const v = await visitor(browser);
    await open(v.page, 'site-care');
    await v.page.waitForSelector('.care-when');
    assert.equal(await v.page.locator('.care-when').innerText(), seen);
    await v.context.close();
  });
  await check('put the sample clutter back for the next visitor', async () => {
    await page.click('[data-care="clutter"]');
    await page.waitForFunction(() => /Added/.test(document.getElementById('care-msg').textContent));
  });
  await context.close();
}

const browser = await chromium.launch({ channel: 'msedge', headless: /localhost/.test(BASE), ignoreDefaultArgs: ['--no-sandbox'] });
try {
  for (const [name, fn] of Object.entries({ leads, care, pages })) {
    if (ONLY && ONLY !== name) continue;
    console.log(name);
    try { await fn(browser); } catch (e) { failed++; console.log('  FAIL  ' + name + ' stopped: ' + e.message); }
  }
} finally { await browser.close(); }
if (errors.length) console.log('Browser errors:\n' + errors.join('\n'));
console.log(`${passed} passed, ${failed} failed, ${errors.length} browser errors`);
process.exitCode = failed || errors.length ? 1 : 0;
