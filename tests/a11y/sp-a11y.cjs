#!/usr/bin/env node
/**
 * Accessibility checks (axe-core, WCAG 2.1 A and AA) on the public pages of every theme and on the main
 * staff pages. Run after tests/e2e/sp-e2e.cjs on the same test installation (it uses that suite's
 * administrator account and sample content).
 *
 *   SP_BASE=http://localhost SP_ROOT=/var/www/html node tests/a11y/sp-a11y.cjs [--update-baseline]
 *
 * Serious and critical problems fail the run unless tests/a11y/baseline.json lists them (known
 * problems, page and rule, with how many elements): new ones fail, fixed ones are reported so the
 * baseline can shrink. --update-baseline rewrites it from this run. The theme is switched with
 * tests/security/helper.php (SP_HELPER_PREFIX, default "sudo -u www-data php") and put back afterwards.
 */
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const B = (process.env.SP_BASE || 'http://localhost').replace(/\/$/, '');
const ROOT = process.env.SP_ROOT || '/var/www/html';
const PREFIX = (process.env.SP_HELPER_PREFIX || 'sudo -u www-data php').split(' ').filter(Boolean);
const HELPER = fs.existsSync(path.join(ROOT, 'tests/security/helper.php')) ? path.join(ROOT, 'tests/security/helper.php') : path.join(__dirname, '../security/helper.php');
const ADMIN = [process.env.SP_ADMIN_EMAIL || 'admin@library.edu', process.env.SP_ADMIN_PASS || 'E2e-Admin-Pass-2026!'];
const BASELINE = path.join(__dirname, 'baseline.json');
const UPDATE = process.argv.includes('--update-baseline');
const AXE = require.resolve('axe-core/axe.min.js');

const sql = q => execFileSync(PREFIX[0], [...PREFIX.slice(1), HELPER, ROOT, 'sql', q], { encoding: 'utf8' }).trim();
const setTheme = t => sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('theme.active', '"${t}"', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '"${t}"'`);

async function audit(page, url) {
  await page.goto(B + url, { waitUntil: 'networkidle' });
  await page.addScriptTag({ path: AXE });
  const r = await page.evaluate(async () => (await window.axe.run(document, {
    runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
    resultTypes: ['violations'],
  })).violations.map(v => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.length, sample: (v.nodes[0] && v.nodes[0].target.join(' ')) || '' })));
  return r.filter(v => v.impact === 'serious' || v.impact === 'critical');
}

(async () => {
  const baseline = fs.existsSync(BASELINE) ? JSON.parse(fs.readFileSync(BASELINE, 'utf8')) : {};
  const found = {};
  const themes = fs.readdirSync(path.join(ROOT, 'subjects/themes')).filter(t => t !== 'base' && fs.existsSync(path.join(ROOT, 'subjects/themes', t, 'theme.json'))).sort();
  const saved = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'theme.active'");
  const guide = sql('SELECT shortform FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1');
  let coll = '';
  try { coll = sql('SELECT shortform FROM collection WHERE published = 1 ORDER BY sort LIMIT 1'); } catch (e) { coll = ''; }
  const pub = ['/subjects/', '/subjects/databases.php', '/subjects/faq.php', '/subjects/staff.php', '/subjects/search.php?searchterm=research',
    '/subjects/collection.php', ...(coll ? ['/subjects/collection.php?d=' + encodeURIComponent(coll)] : []), '/subjects/video.php', '/subjects/request.php',
    '/subjects/talkback.php', '/subjects/guide.php?subject=' + encodeURIComponent(guide)];
  // 4.8.8: reading lists (one list with two titles) and the chat button on every public page
  const setting = (k, v) => sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('${k}', '${v}', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '${v}'`);
  setting('readinglists.enabled', 'true'); setting('chat.mode', '"builtin"'); setting('chat.whatsapp', '"+91 98765 43210"');
  sql("DELETE i FROM sp_reading_item i JOIN sp_reading_list l USING (list_id) WHERE l.course_code = 'A11Y101'"); sql("DELETE FROM sp_reading_list WHERE course_code = 'A11Y101'");
  sql("INSERT INTO sp_reading_list (title, course_code, term, instructor, source, visible, updated_at) VALUES ('Accessibility test list', 'A11Y101', 'Spring', 'A. Teacher', 'csv', 1, NOW())");
  const rl = sql("SELECT list_id FROM sp_reading_list WHERE course_code = 'A11Y101'");
  sql(`INSERT INTO sp_reading_item (list_id, position, section, title, author, year, isbn, record_id, required, avail_status, avail_text, avail_checked_at) VALUES (${rl}, 1, 'Week 1', 'First title', 'Author, A.', '2020', '', '101', 1, 'available', '1 of 2 available · 330 ABC', NOW()), (${rl}, 2, 'Week 1', 'Second title', '', '', '', '102', 0, 'out', 'None available · 1 on loan', NOW())`);
  pub.push('/subjects/reading-list.php', '/subjects/reading-list.php?list=' + rl, '/subjects/offline.php',
    '/subjects/cite.php?mode=manual&type=article&authors=Smith%2C+Jo&title=A+test&container=Journal&year=2020&volume=1&pages=1-2'); // 4.8.8
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ bypassCSP: true }); // axe is added as a script the policy would refuse
  const page = await ctx.newPage();
  try {
    for (const t of themes) {
      setTheme(t);
      for (const u of pub) for (const v of await audit(page, u)) found[`${t} ${u.replace(/subject=.*/, 'subject=…')}|${v.id}`] = v;
    }
    // the chat panel, open
    await page.goto(B + '/subjects/', { waitUntil: 'networkidle' });
    await page.click('.sp-chat-launch'); await page.waitForSelector('.sp-chat-panel__text');
    await page.addScriptTag({ path: AXE });
    const chatV = await page.evaluate(async () => (await window.axe.run(document.getElementById('sp-chat'), { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] }))
      .violations.map(v => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.length, sample: (v.nodes[0] && v.nodes[0].target.join(' ')) || '' })));
    for (const v of chatV.filter(x => x.impact === 'serious' || x.impact === 'critical')) found[`chat panel|${v.id}`] = v;
    if (saved) sql(`UPDATE sp_setting SET setting_value = '${saved.replace(/'/g, "''")}' WHERE setting_key = 'theme.active'`);
    for (const v of await audit(page, '/control/login.php')) found[`staff /control/login.php|${v.id}`] = v;
    await page.goto(B + '/control/login.php');
    await page.fill('input[name=username]', ADMIN[0]); await page.fill('input[name=password]', ADMIN[1]);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => {}), page.click('form[action="login.php"] button[type=submit]')]); // the sign-in robot check (4.8.8) may run first
    for (const u of ['/control/', '/control/guides/', '/control/records/', '/control/faq/', '/control/talkback/', '/control/admin/', '/control/admin/themes.php',
      '/control/guides/reading_lists.php', '/control/guides/reading_lists.php?list=' + rl, '/control/admin/reading_lists.php', '/control/admin/chat.php', '/control/chat/',
      '/control/guides/content_health.php', '/control/admin/alerts.php', '/control/admin/sso_roles.php', '/control/admin/study_tools.php', '/control/admin/form_security.php', '/control/admin/stats.php'])
      for (const v of await audit(page, u)) found[`staff ${u}|${v.id}`] = v;
  } finally {
    await browser.close();
    sql("DELETE FROM sp_setting WHERE setting_key IN ('readinglists.enabled', 'chat.mode', 'chat.whatsapp')");
    sql(`DELETE FROM sp_reading_item WHERE list_id = ${rl}`); sql(`DELETE FROM sp_reading_list WHERE list_id = ${rl}`);
  }

  if (UPDATE) {
    const out = {};
    for (const k of Object.keys(found).sort()) out[k] = found[k].nodes;
    fs.writeFileSync(BASELINE, JSON.stringify(out, null, 2) + '\n');
    console.log(`Baseline written: ${Object.keys(out).length} known problems.`);
    return;
  }
  let fail = 0;
  for (const [k, v] of Object.entries(found)) {
    const allowed = baseline[k];
    if (allowed === undefined || v.nodes > allowed) {
      fail++;
      console.log(`FAIL ${k.replace('|', ' · ')} — ${v.impact}: ${v.help} (${v.nodes} element${v.nodes > 1 ? 's' : ''}, e.g. ${v.sample})`);
    }
  }
  const fixed = Object.keys(baseline).filter(k => !found[k]);
  for (const k of fixed) console.log(`fixed ${k.replace('|', ' · ')} (remove it from tests/a11y/baseline.json)`);
  console.log(`\n${themes.length} themes × ${pub.length} public pages + 19 staff pages + the chat panel: ${fail} new problem(s), ${Object.keys(found).length - fail} known, ${fixed.length} fixed`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error('ERROR', e); process.exit(1); });
