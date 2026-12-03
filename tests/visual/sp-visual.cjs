#!/usr/bin/env node
/**
 * Every theme, looked at (4.8.4): the home, databases, guide and search pages of every theme on a
 * desktop and a phone screen. Each page is screenshot into tests/e2e/results/visual/ with an index.html
 * contact sheet (CI keeps it as an artifact), and checked for the things that show a broken theme:
 *  - a stylesheet, script, font or image of this site that does not load
 *  - a page wider than a phone screen (sideways scrolling)
 *  - an empty main area, or the theme's fonts not in use
 * Run after tests/e2e/sp-e2e.cjs on the same test installation.
 *
 *   SP_BASE=http://localhost SP_ROOT=/var/www/html node tests/visual/sp-visual.cjs
 */
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const B = (process.env.SP_BASE || 'http://localhost').replace(/\/$/, '');
const ROOT = process.env.SP_ROOT || '/var/www/html';
const PREFIX = (process.env.SP_HELPER_PREFIX || 'sudo -u www-data php').split(' ').filter(Boolean);
const HELPER = fs.existsSync(path.join(ROOT, 'tests/security/helper.php')) ? path.join(ROOT, 'tests/security/helper.php') : path.join(__dirname, '../security/helper.php');
const OUT = path.join(__dirname, '../e2e/results/visual');
const sql = q => execFileSync(PREFIX[0], [...PREFIX.slice(1), HELPER, ROOT, 'sql', q], { encoding: 'utf8' }).trim();

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const themes = fs.readdirSync(path.join(ROOT, 'subjects/themes')).filter(t => t !== 'base' && fs.existsSync(path.join(ROOT, 'subjects/themes', t, 'theme.json'))).sort();
  const saved = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'theme.active'");
  const guide = sql('SELECT shortform FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1');
  let coll = '';
  try { coll = sql('SELECT shortform FROM collection WHERE published = 1 ORDER BY sort LIMIT 1'); } catch (e) { coll = ''; }
  const pages = [['home', '/subjects/'], ['databases', '/subjects/databases.php'], ['guide', '/subjects/guide.php?subject=' + encodeURIComponent(guide)], ['search', '/subjects/search.php?searchterm=research'],
    ['collections', '/subjects/collection.php'], ...(coll ? [['collection', '/subjects/collection.php?d=' + encodeURIComponent(coll)]] : []),
    ['staff', '/subjects/staff.php'], ['faq', '/subjects/faq.php'], ['videos', '/subjects/video.php'], ['request', '/subjects/request.php'], ['talkback', '/subjects/talkback.php']];
  const views = [['desktop', { width: 1280, height: 900 }], ['phone', { width: 390, height: 844 }]];
  const browser = await chromium.launch();
  const problems = [];
  const shots = [];
  try {
    for (const t of themes) {
      sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('theme.active', '"${t}"', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '"${t}"'`);
      const fonts = (JSON.parse(fs.readFileSync(path.join(ROOT, 'subjects/themes', t, 'theme.json'), 'utf8')).tokens || {})['--sp-font-body'] || '';
      const want = (fonts.match(/^\s*"?([^",]+)"?/) || [, ''])[1].trim();
      for (const [vname, viewport] of views) {
        const ctx = await browser.newContext({ viewport });
        for (const [pname, url] of pages) {
          const page = await ctx.newPage();
          const failed = [];
          page.on('response', r => { if (r.status() >= 400 && r.url().startsWith(B)) failed.push(`${r.status()} ${r.url().replace(B, '')}`); });
          page.on('requestfailed', r => { if (r.url().startsWith(B)) failed.push(`failed ${r.url().replace(B, '')}`); });
          const jsErr = [];
          page.on('pageerror', err => jsErr.push(String(err.message || err).slice(0, 120)));
          const res = await page.goto(B + url, { waitUntil: 'networkidle' });
          const m = await page.evaluate(async (want) => {
            await document.fonts.ready;
            const main = document.querySelector('#sp-main-content, main');
            return {
              wide: document.documentElement.scrollWidth,
              main: main ? main.getBoundingClientRect().height : 0,
              font: getComputedStyle(document.body).fontFamily,
              fontOk: !want || document.fonts.check(`16px "${want}"`) || /system-ui|sans-serif|serif/.test(want),
            };
          }, want);
          const id = `${t}-${pname}-${vname}`;
          const file = path.join(OUT, id + '.png');
          await page.screenshot({ path: file, fullPage: vname === 'desktop' && pname === 'home' });
          shots.push([t, pname, vname, id + '.png']);
          const p = [];
          if (!res || res.status() !== 200) p.push(`HTTP ${res ? res.status() : 'none'}`);
          if (failed.length) p.push('not loaded: ' + failed.slice(0, 3).join(', '));
          if (m.wide > viewport.width + 1) p.push(`${m.wide}px wide on a ${viewport.width}px screen`);
          if (m.main < 80) p.push('main area empty');
          if (!m.fontOk) p.push(`font "${want}" not in use (${m.font.slice(0, 40)})`);
          if (jsErr.length) p.push('JavaScript error: ' + jsErr[0]);
          if (p.length) problems.push(`${id}: ${p.join('; ')}`);
          console.log(`${p.length ? 'FAIL' : 'PASS'} ${id}${p.length ? ' — ' + p.join('; ') : ''}`);
          await page.close();
        }
        await ctx.close();
      }
    }
  } finally {
    if (saved) sql(`UPDATE sp_setting SET setting_value = '${saved.replace(/'/g, "''")}' WHERE setting_key = 'theme.active'`);
    await browser.close();
  }
  const rows = themes.map(t => `<h2>${t}</h2><div class="row">` + shots.filter(s => s[0] === t).map(s => `<figure><a href="${s[3]}"><img src="${s[3]}" loading="lazy" alt="${s[0]} ${s[1]} ${s[2]}"></a><figcaption>${s[1]} · ${s[2]}</figcaption></figure>`).join('') + '</div>').join('\n');
  fs.writeFileSync(path.join(OUT, 'index.html'), `<!doctype html><meta charset="utf-8"><title>SubjectsPlus themes</title><style>body{font:14px system-ui;margin:20px}.row{display:flex;gap:12px;overflow-x:auto}figure{margin:0}img{width:240px;border:1px solid #ccc}</style><h1>Every theme, every page</h1>${rows}`);
  console.log(`\n${themes.length} themes × ${pages.length} pages × ${views.length} screens: ${problems.length} problem(s). Screenshots: tests/e2e/results/visual/index.html`);
  process.exit(problems.length ? 1 : 0);
})().catch(e => { console.error('ERROR', e); process.exit(1); });
