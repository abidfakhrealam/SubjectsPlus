#!/usr/bin/env node
/**
 * Performance budget (4.8.8): loads the main public and staff pages 5 times each in Chromium and checks the
 * median against tests/perf/budget.json: time to the first byte from the server, HTML size, JavaScript and CSS
 * sent, number of requests, and DOMContentLoaded. Run after tests/e2e/sp-e2e.cjs on the same installation.
 *
 *   SP_BASE=http://localhost node tests/perf/sp-perf.cjs [--runs=5] [--json=out.json]
 *
 * Exits 1 when a page is over budget. The measurements are printed (and written to --json) so a slow change
 * shows up in the CI log before it reaches the budget.
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const B = (process.env.SP_BASE || 'http://localhost').replace(/\/$/, '');
const ADMIN = [process.env.SP_ADMIN_EMAIL || 'admin@library.edu', process.env.SP_ADMIN_PASS || 'E2e-Admin-Pass-2026!'];
const RUNS = +((process.argv.find(a => a.startsWith('--runs=')) || '').split('=')[1] || 5);
const OUT = (process.argv.find(a => a.startsWith('--json=')) || '').split('=')[1] || '';
const budget = JSON.parse(fs.readFileSync(path.join(__dirname, 'budget.json'), 'utf8'));
const median = a => { const s = [...a].sort((x, y) => x - y); return s[Math.floor(s.length / 2)]; };

async function measure(ctx, url) {
  const page = await ctx.newPage();
  const sizes = { js: 0, css: 0, html: 0, requests: 0 };
  page.on('response', async r => {
    sizes.requests++;
    const type = r.request().resourceType();
    let len = +(r.headers()['content-length'] || 0);
    if (!len) { try { len = (await r.body()).length; } catch (e) { len = 0; } }
    if (type === 'script') sizes.js += len; else if (type === 'stylesheet') sizes.css += len; else if (type === 'document') sizes.html += len;
  });
  await page.goto(B + url, { waitUntil: 'load' });
  await page.waitForTimeout(300);
  const t = await page.evaluate(() => { const n = performance.getEntriesByType('navigation')[0]; return { server: n.responseStart - n.requestStart, dom: n.domContentLoadedEventEnd - n.startTime }; });
  await page.close();
  return { server_ms: t.server, dom_ready_ms: t.dom, html_kb: sizes.html / 1024, js_kb: sizes.js / 1024, css_kb: sizes.css / 1024, requests: sizes.requests };
}

(async () => {
  const browser = await chromium.launch();
  const anon = await browser.newContext({ serviceWorkers: 'block' });
  const staff = await browser.newContext({ serviceWorkers: 'block' });
  const lp = await staff.newPage();
  await lp.goto(B + '/control/login.php');
  await lp.fill('input[name=username]', ADMIN[0]); await lp.fill('input[name=password]', ADMIN[1]);
  await Promise.all([lp.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => {}), lp.click('form[action="login.php"] button[type=submit]')]); // the sign-in robot check (4.8.8) may run first
  await lp.close();
  const results = {};
  let over = 0;
  for (const [url, own] of Object.entries(budget.pages)) {
    const lim = { ...budget.defaults, ...own };
    const ctx = own.staff ? staff : anon;
    await measure(ctx, url); // warm the server's caches (opcache, query cache) once
    const runs = [];
    for (let i = 0; i < RUNS; i++) runs.push(await measure(ctx, url));
    const m = {};
    for (const k of ['server_ms', 'dom_ready_ms', 'html_kb', 'js_kb', 'css_kb', 'requests']) m[k] = Math.round(median(runs.map(r => r[k])) * 10) / 10;
    const bad = Object.keys(m).filter(k => lim[k] && m[k] > lim[k]);
    over += bad.length;
    results[url] = { ...m, over: bad };
    console.log(`${bad.length ? 'OVER' : 'ok  '} ${url.padEnd(42)} server ${String(m.server_ms).padStart(6)} ms  dom ${String(m.dom_ready_ms).padStart(6)} ms  html ${m.html_kb} kB  js ${m.js_kb} kB  css ${m.css_kb} kB  ${m.requests} requests`
      + (bad.length ? '  ← over: ' + bad.map(k => `${k} ${m[k]} > ${lim[k]}`).join(', ') : ''));
  }
  await browser.close();
  if (OUT) fs.writeFileSync(OUT, JSON.stringify(results, null, 2));
  console.log(over ? `${over} measurement(s) over budget (tests/perf/budget.json)` : 'All pages within the performance budget.');
  process.exit(over ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
