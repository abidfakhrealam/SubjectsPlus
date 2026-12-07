#!/usr/bin/env node
/**
 * Every staff page linked from the menus, opened as an administrator, with the Content-Security-Policy console
 * messages collected (4.8.5). Run with $sp_csp = "strict" or "strict-styles": fails when a page has an inline
 * script, style or handler the policy refuses (or, on staff pages under strict-styles, would refuse: Report-Only).
 *   SP_BASE=http://localhost SP_ADMIN_EMAIL=… SP_ADMIN_PASS=… node tests/security/sp-csp-crawl.cjs
 * Links that change something (logout, delete, export …) are not followed.
 */
const { chromium } = require('playwright');
const B = (process.env.SP_BASE || 'http://localhost').replace(/\/$/, '');
const ADMIN = [process.env.SP_ADMIN_EMAIL || 'admin@library.edu', process.env.SP_ADMIN_PASS || 'E2e-Admin-Pass-2026!'];
(async () => {
  const b = await chromium.launch(); const c = await b.newContext(); const p = await c.newPage();
  await p.goto(B + '/control/login.php'); await p.fill('input[name=username]', ADMIN[0]); await p.fill('input[name=password]', ADMIN[1]);
  await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => {}), p.click('form[action="login.php"] button[type=submit]')]); // the sign-in robot check (4.8.8) may run first
  const seen = new Set(), queue = [B + '/control/'], bad = {}; let n = 0;
  while (queue.length && n < 120) {
    const u = queue.shift(); if (seen.has(u)) continue; seen.add(u); n++;
    const pg = await c.newPage(); const msgs = [];
    pg.on('console', m => { if (/Content.Security.Policy/i.test(m.text())) msgs.push(m.text().replace(/\s+/g, ' ').slice(0, 150)); });
    await pg.goto(u, { waitUntil: 'networkidle', timeout: 20000 }).catch(() => {});
    if (msgs.length) bad[u.replace(B, '')] = msgs;
    const links = await pg.$$eval('a[href]', as => as.map(a => a.href)).catch(() => []);
    for (const l of links) {
      const x = l.split('#')[0];
      if (x.startsWith(B + '/control/') && !/logout|delete|remove|purge|revert|restore|download|export|\.(zip|csv|xlsx|json)|wintype|action=|del=|\?.*&.*&/i.test(x) && !seen.has(x)) queue.push(x);
    }
    await pg.close();
  }
  for (const [u, m] of Object.entries(bad)) console.log('FAIL ' + u + '\n    ' + [...new Set(m)].slice(0, 3).join('\n    '));
  console.log(`\n${n} staff pages: ${Object.keys(bad).length} with Content-Security-Policy violations`);
  await b.close();
  if (n < 30 || Object.keys(bad).length) process.exit(1);
})().catch(e => { console.error('ERROR', e); process.exit(1); });
