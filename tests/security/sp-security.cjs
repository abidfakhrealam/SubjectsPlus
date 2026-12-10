#!/usr/bin/env node
/**
 * Security regression tests. Run after tests/e2e/sp-e2e.cjs on the same test installation (it
 * uses the administrator and the records-only staff account that suite creates).
 *
 *   SP_BASE=http://localhost SP_ROOT=/var/www/html node tests/security/sp-security.cjs
 *
 * SP_ROOT is the installed copy; tests/security/helper.php is run there as the web server user
 * (SP_HELPER_PREFIX, default "sudo -u www-data php") to read the database and change config.php.
 * config.php is put back at the end. A small SMTP server on 127.0.0.1:SP_TEST_SMTP_PORT (2526)
 * catches the site's mail. Use a test installation only.
 */
const { chromium } = require('playwright');
const { execFileSync, spawn } = require('child_process');
const crypto = require('crypto');
const net = require('net');
const fs = require('fs');
const path = require('path');

const B = (process.env.SP_BASE || 'http://localhost').replace(/\/$/, '');
const ROOT = process.env.SP_ROOT || '/var/www/html';
const PREFIX = (process.env.SP_HELPER_PREFIX || 'sudo -u www-data php').split(' ').filter(Boolean);
const HELPER = fs.existsSync(path.join(ROOT, 'tests/security/helper.php')) ? path.join(ROOT, 'tests/security/helper.php') : path.join(__dirname, 'helper.php');
const SMTP_PORT = +(process.env.SP_TEST_SMTP_PORT || 2526);
const ADMIN = [process.env.SP_ADMIN_EMAIL || 'admin@library.edu', process.env.SP_ADMIN_PASS || 'E2e-Admin-Pass-2026!'];
const STAFF = ['e2e.staff@library.edu', 'E2e-Staff-Pass-2026!'];

const results = [];
const ok = (id, pass, detail = '') => { results.push([id, !!pass]); console.log(`${pass ? 'PASS' : 'FAIL'} ${id}${detail ? ' — ' + detail : ''}`); };
const helper = (args, input) => execFileSync(PREFIX[0], [...PREFIX.slice(1), HELPER, ROOT, ...args], { input, encoding: 'utf8' }).trim();
const sql = q => helper(['sql', q]);
// PHP's opcache rechecks a changed file only every opcache.revalidate_freq (2) seconds, counted in
// whole seconds: wait a little over 3 s after changing config.php
const config = values => { helper(['config', ...Object.entries(values).flatMap(([k, v]) => [k, JSON.stringify(v)])]); Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 3300); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

// ---- a minimal SMTP server that keeps every message
const mails = [];
const smtp = net.createServer(sock => {
  let data = false, buf = [], rest = '';
  const w = s => sock.write(s + '\r\n');
  w('220 test');
  sock.on('data', chunk => {
    rest += chunk.toString('utf8');
    let i;
    while ((i = rest.indexOf('\r\n')) >= 0) {
      const line = rest.slice(0, i); rest = rest.slice(i + 2);
      if (data) { if (line === '.') { mails.push(buf.join('\n')); buf = []; data = false; w('250 ok'); } else buf.push(line); continue; }
      const cmd = line.slice(0, 4).toUpperCase();
      if (cmd === 'EHLO' || cmd === 'HELO') w('250 test'); else if (cmd === 'DATA') { data = true; w('354 go'); } else if (cmd === 'QUIT') { w('221 bye'); sock.end(); } else w('250 ok');
    }
  });
  sock.on('error', () => {});
});
const waitMail = async (re, ms = 8000) => { for (let t = 0; t < ms; t += 250) { const m = mails.find(x => re.test(x)); if (m) return m; await sleep(250); } return ''; };

async function signIn(browser, [email, pass]) {
  const ctx = await browser.newContext();
  const p = await ctx.newPage();
  await p.goto(B + '/control/login.php');
  await p.fill('input[name=username]', email); await p.fill('input[name=password]', pass);
  await p.click('form[action="login.php"] button[type=submit]');
  await p.waitForURL(u => !/login\.php/.test(u.toString()), { timeout: 15000 }).catch(() => {}); // 4.8.8: the robot check may run first
  if (/login\.php/.test(p.url())) throw new Error('could not sign in as ' + email);
  ctx.csrf = await p.locator('meta[name=sp-csrf]').getAttribute('content');
  await p.close();
  return ctx;
}
const H = ctx => ({ Origin: B, Referer: B + '/control/', 'X-CSRF-Token': ctx.csrf || '' });

(async () => {
  await new Promise((res, rej) => smtp.listen(SMTP_PORT, '127.0.0.1', res).on('error', rej));
  sql('DELETE FROM rate_limit'); sql('DELETE FROM login_attempt');
  config({ email_host: '127.0.0.1', email_port: SMTP_PORT, email_smtp_auth: false, talkback_use_email: true, sp_csp: 'strict', sp_password_reset: true });

  const browser = await chromium.launch();
  const csp = [];
  const watch = ctx => ctx.on('page', p => p.on('console', m => { if (/Content.Security.Policy/i.test(m.text())) csp.push(p.url() + ': ' + m.text().slice(0, 160)); }));
  try {
    const admin = await signIn(browser, ADMIN); watch(admin);
    const staff = await signIn(browser, STAFF); watch(staff);
    const anon = await browser.newContext(); watch(anon);

    // module permissions: records-only staff
    for (const p of ['/control/faq/index.php', '/control/talkback/index.php', '/control/videos/index.php', '/control/videos/ingest.php']) {
      const s = await staff.request.get(B + p, { maxRedirects: 0 }), a = await admin.request.get(B + p, { maxRedirects: 0 });
      ok('permissions: ' + p, s.status() === 302 && a.status() === 200, `staff ${s.status()}, admin ${a.status()}`);
    }
    for (const p of ['/control/videos/video_bits.php', '/control/faq/faq_bits.php', '/control/talkback/tb_bits.php']) {
      const s = await staff.request.post(B + p, { headers: H(staff), form: { type: 'ingest', action: 'x', foreign_id: 'x' } });
      ok('permissions: POST ' + p, s.status() === 403 && !/session token/i.test(await s.text()), `staff (valid token) HTTP ${s.status()}`);
    }

    // CSRF token on staff requests that change data
    const noTok = await admin.request.post(B + '/control/talkback/tb_bits.php', { headers: { Origin: B, Referer: B + '/control/' }, form: { type: 'x' } });
    const badTok = await admin.request.post(B + '/control/talkback/tb_bits.php', { headers: { ...H(admin), 'X-CSRF-Token': 'x' + admin.csrf }, form: { type: 'x' } });
    const goodTok = await admin.request.post(B + '/control/talkback/tb_bits.php', { headers: H(admin), form: { type: 'x' } });
    ok('CSRF: request without the token refused', noTok.status() === 403 && /session token/i.test(await noTok.text()), `HTTP ${noTok.status()}`);
    ok('CSRF: wrong token refused', badTok.status() === 403, `HTTP ${badTok.status()}`);
    ok('CSRF: right token accepted', goodTok.status() === 200, `HTTP ${goodTok.status()}`);
    const cross = await admin.request.post(B + '/control/talkback/tb_bits.php', { headers: { ...H(admin), Origin: 'https://evil.example' }, form: { type: 'x' } });
    ok('CSRF: other-origin request refused', cross.status() === 403, `HTTP ${cross.status()}`);

    // video thumbnails: no file:// or internal fetches
    const fid = 'sec-' + Date.now();
    const v = await admin.request.post(B + '/control/videos/video_bits.php', { headers: H(admin), form: {
      type: 'ingest', foreign_id: fid, title: 'Security test video', description: 'd', source: 'YouTube', duration: '1', upload_date: '2026-12-01',
      thumbnail_small: 'file:///etc/passwd', thumbnail_medium: 'http://127.0.0.1/control/includes/config.php' } });
    const vid = sql(`SELECT video_id FROM video WHERE foreign_id = '${fid}'`);
    const thumbs = ['_small.jpg', '_medium.jpg'].map(s => path.join(ROOT, 'assets/images/video_thumbs', vid + s));
    ok('SSRF: video thumbnails', v.status() === 200 && vid && thumbs.every(f => !fs.existsSync(f)), `HTTP ${v.status()}, video ${vid || '-'}, files written ${thumbs.filter(f => fs.existsSync(f)).length}`);
    if (vid) sql(`DELETE FROM video WHERE video_id = ${+vid}`);

    // RSS proxy
    const feed = (ctx, url) => ctx.request.post(B + '/subjects/includes/feedme.php', { headers: ctx === anon ? {} : H(ctx), form: { type: 'RSS', feed: url } });
    const f1 = await feed(anon, 'file:///etc/passwd'), f2 = await feed(anon, 'http://127.0.0.1/oai/oai.php?verb=ListRecords');
    const f2t = await f2.text();
    ok('SSRF: feed proxy refuses file:// and internal addresses', f1.status() === 400 && !/root:/.test(await f1.text()) && !/ListRecords|OAI-PMH/.test(f2t), `file:// ${f1.status()}, 127.0.0.1 ${f2.status()}`);
    const other = await feed(anon, 'https://feeds.example.org/not-on-any-guide.xml');
    ok('feed proxy: anonymous visitors only get feeds used in a guide box', other.status() === 403, `unknown feed HTTP ${other.status()}`);
    sql("INSERT INTO pluslet (title, body, type, extra) VALUES ('Security test feed', 'https://feeds.example.org/on-a-guide.xml', 'Feed', '')");
    const known = await feed(anon, 'https://feeds.example.org/on-a-guide.xml'), staffFeed = await feed(admin, 'https://feeds.example.org/not-on-any-guide.xml');
    sql("DELETE FROM pluslet WHERE title = 'Security test feed' AND type = 'Feed'");
    ok('feed proxy: configured feed and staff preview allowed', known.status() !== 403 && staffFeed.status() !== 403, `configured ${known.status()}, staff ${staffFeed.status()}`);
    let limited = 0;
    // 64: the limit (30 a minute) counts in fixed minutes, so requests that straddle a minute boundary split in two
    for (let i = 0; i < 64; i++) if ((await feed(anon, 'https://feeds.example.org/r' + i)).status() === 429) limited++;
    ok('feed proxy rate limit', limited > 0, `${limited} of 64 rapid requests answered 429`);
    for (const p of ['/assets/cache/recordlist.xml', '/assets/cache/htmlpurifier/', '/control/includes/config.php.security-test', '/tests/security/helper.php',
      '/subjects/themes/base/pages/faq.php', '/subjects/themes/splux/pages/includes/splux-site-header.php', '/subjects/themes/base/pages.lock.json']) {
      const r = await anon.request.get(B + p, { maxRedirects: 0 });
      ok('not served: ' + p, [403, 404].includes(r.status()) || (r.status() === 200 && (await r.text()).trim() === ''), `HTTP ${r.status()}`);
    }

    const css = await anon.request.get(B + '/subjects/themes/base/css/base.css');
    ok('theme stylesheets are served from subjects/themes/', css.status() === 200 && /text\/css/.test(css.headers()['content-type'] || ''), `HTTP ${css.status()}`);

    // every theme, Splux included: public pages work, no PHP errors
    const themes = fs.readdirSync(path.join(ROOT, 'subjects/themes')).filter(t => t !== 'base' && fs.existsSync(path.join(ROOT, 'subjects/themes', t, 'theme.json')));
    const savedTheme = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'theme.active'");
    const gsf = sql('SELECT shortform FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1');
    const bad = [];
    for (const t of themes) {
      sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('theme.active', '"${t}"', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '"${t}"'`);
      if (sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'theme.active'") !== `"${t}"`) { bad.push(`${t}: could not select it`); continue; }
      for (const p of ['/subjects/', '/subjects/databases.php', '/subjects/faq.php', '/subjects/guide.php?subject=' + encodeURIComponent(gsf)]) {
        const r = await anon.request.get(B + p); const t2 = await r.text();
        if (r.status() !== 200 || !t2.includes(`data-sp-theme="${t}"`) || /Warning|Fatal error|Notice: /.test(t2) || !/<\/html>/i.test(t2)) bad.push(`${t} ${p} ${r.status()}`);
      }
    }
    // parent and child guides (4.8.6): a child is listed inside its parent, once; the name opens the guide, a button shows the children
    sql("DELETE FROM subject WHERE shortform IN ('sec-parent', 'sec-kid-a', 'sec-kid-b')");
    sql("INSERT INTO subject (subject, active, shortform, type, description) VALUES ('Zeta Parent Studies', 1, 'sec-parent', 'Subject', 'Parent guide'), ('Zeta Kid Alpha', 1, 'sec-kid-a', 'Subject', ''), ('Zeta Kid Beta', 1, 'sec-kid-b', 'Subject', '')");
    sql("INSERT INTO subject_subject (subject_parent, subject_child) SELECT p.subject_id, c.subject_id FROM subject p, subject c WHERE p.shortform = 'sec-parent' AND c.shortform IN ('sec-kid-a', 'sec-kid-b')");
    const pcBad = [];
    for (const t of ['mosaic', 'atlas', 'ledger', 'commons', 'verdigris', 'jgu']) {
      sql(`UPDATE sp_setting SET setting_value = '"${t}"' WHERE setting_key = 'theme.active'`);
      const h = await (await anon.request.get(B + '/subjects/')).text();
      const panel = (h.split('id="sp-guides-subject"')[1] || '').split('role="tabpanel"')[0].split('</section>')[0];
      const kidLinks = (panel.match(/subject=sec-kid-a"/g) || []).length;
      if (kidLinks !== 1) pcBad.push(`${t}: child listed ${kidLinks} times in the Subject panel`);
      if (!/sp-kid-chips|data-sp-group-toggle/.test(panel)) pcBad.push(`${t}: no group in the Subject panel`);
      if (t !== 'commons' && t !== 'verdigris' && !/<a class="sp-guide-group__title" href="[^"]*sec-parent"/.test(h)) pcBad.push(`${t}: parent name is not a link`);
    }
    sql("UPDATE sp_setting SET setting_value = '\"mosaic\"' WHERE setting_key = 'theme.active'");
    const pg = await anon.newPage();
    await pg.goto(B + '/subjects/');
    const tog = pg.locator('[data-sp-group-toggle][aria-controls]').filter({ hasText: '2' }).first();
    const kids = pg.locator('#' + await tog.getAttribute('aria-controls'));
    const pcBefore = [await tog.getAttribute('aria-expanded'), await kids.isVisible()];
    await tog.click();
    const pcAfter = [await tog.getAttribute('aria-expanded'), await kids.isVisible()];
    ok('parent guides: child guides listed once, inside the parent, on every homepage', pcBad.length === 0, pcBad.join('; '));
    ok('parent guides: the button shows and hides the child guides', pcBefore[0] === 'false' && !pcBefore[1] && pcAfter[0] === 'true' && pcAfter[1], JSON.stringify([pcBefore, pcAfter]));
    await pg.goto(B + '/subjects/guide.php?subject=sec-kid-a');
    const partOf = await pg.locator('.sp-guide-band__part a').first().textContent().catch(() => '');
    await pg.goto(B + '/subjects/guide.php?subject=sec-parent');
    const group = await pg.locator('.sp-guide-kids a').count();
    const sr = await (await anon.request.get(B + '/subjects/search.php?searchterm=Zeta+Kid')).text();
    ok('parent guides: "Part of" and "Guides in this group" on guide pages, "in …" in search', partOf === 'Zeta Parent Studies' && group === 2 && /in Zeta Parent Studies/.test(sr), `part of: ${partOf}; group: ${group}`);
    await pg.close();
    sql("DELETE ss FROM subject_subject ss JOIN subject s ON s.subject_id = ss.subject_parent WHERE s.shortform = 'sec-parent'");
    sql("DELETE FROM subject WHERE shortform IN ('sec-parent', 'sec-kid-a', 'sec-kid-b')");

    // every location of a database (4.8.6): one entry, the main link chosen in the record, the others "Also available"
    sql("DELETE l, lt FROM location l JOIN location_title lt ON lt.location_id = l.location_id JOIN title t ON t.title_id = lt.title_id WHERE t.title = 'Zeta Multi Database'");
    sql("DELETE FROM title WHERE title = 'Zeta Multi Database'");
    sql("INSERT INTO title (title, description) VALUES ('Zeta Multi Database', 'Two links and a printed copy')");
    const zt = sql("SELECT title_id FROM title WHERE title = 'Zeta Multi Database'");
    sql("INSERT INTO location (format, call_number, location, access_restrictions, eres_display, display_note, ctags, helpguide, record_status) VALUES (1, '', 'https://first.example.org/', 1, 'Y', '', '', '', 'Active'), (1, '', 'https://second.example.org/', 1, 'Y', 'Mirror', '', '', 'Active'), (2, '', 'Z999 .Z4', 1, 'Y', 'Printed volumes', '', '', 'Active')");
    sql(`INSERT INTO location_title (title_id, location_id) SELECT ${zt}, location_id FROM location WHERE location IN ('https://first.example.org/', 'https://second.example.org/', 'Z999 .Z4')`);
    sql(`INSERT INTO \`rank\` (\`rank\`, title_id, subject_id, source_id, dbbysub_active, best_bet) SELECT 0, ${zt}, subject_id, 1, 1, 0 FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1`);
    const second = sql("SELECT location_id FROM location WHERE location = 'https://second.example.org/'");
    sql(`UPDATE title SET primary_location_id = ${second} WHERE title_id = ${zt}`);
    try { for (const f of fs.readdirSync(path.join(ROOT, 'assets/cache')).filter(x => /^sp-finder-/.test(x))) fs.unlinkSync(path.join(ROOT, 'assets/cache', f)); } catch (e) { /* no cache */ }
    const fz = await (await anon.request.get(B + '/subjects/databases.php?q=Zeta+Multi')).text();
    const cz = ((await (await anon.request.get(B + '/subjects/databases.php?letter=Z')).text()).split('item_listing')[1] || '').split('</table>')[0];
    const go = await anon.request.get(`${B}/subjects/record.php?id=${zt}`, { maxRedirects: 0 });
    const dz = await (await anon.request.get(`${B}/subjects/record.php?id=${zt}&view=details`)).text();
    ok('databases: one entry per record, every location listed', (fz.match(/class="sp-finder__item"/g) || []).length === 1 && /Also available/.test(fz) && /first\.example\.org/.test(fz) && /Z999 \.Z4/.test(fz)
      && (cz.match(/Zeta Multi Database/g) || []).length === 1 && /Also available:/.test(cz), `finder entries: ${(fz.match(/class="sp-finder__item"/g) || []).length}; classic: ${(cz.match(/Zeta Multi Database/g) || []).length}`);
    ok('databases: the record opens its main link; the details page lists the others', go.headers().location === 'https://second.example.org/' && /Printed volumes/.test(dz) && /loc=\d+/.test(dz), go.headers().location || '');

    // 4.8.7: "Was this helpful?" on FAQs, search insights, opening hours, staff directory
    sql('DELETE FROM rate_limit'); sql('DELETE FROM sp_feedback'); sql('DELETE FROM sp_search_log');
    const faqId = sql('SELECT MIN(faq_id) FROM faq');
    const fbPost = (form, headers = {}) => anon.request.post(B + '/subjects/feedback.php', { form: { type: 'faq', id: faqId, ...form }, headers: { Accept: 'application/json', ...headers } });
    const fb1 = await (await fbPost({ vote: 'no' })).json();
    const fb2 = await (await fbPost({ note: 'The VPN steps are missing' })).json();
    const fb3 = await (await fbPost({ vote: 'yes' })).json();
    const fb4 = await fbPost({ vote: 'yes' }, { Origin: 'https://evil.example' });
    const fb5 = await (await fbPost({ note: 'buy now http://spam.example' })).json();
    ok('FAQ feedback: one vote per visitor and day, a note after "No", other sites and links refused', fb1.result === 'ok' && fb2.result === 'ok' && fb3.result === 'again' && fb4.status() === 403 && fb5.result !== 'ok'
      && sql('SELECT COUNT(*) FROM sp_feedback') === '1' && sql('SELECT note FROM sp_feedback') === 'The VPN steps are missing', JSON.stringify([fb1, fb2, fb3, fb4.status(), fb5]));
    const fp = await anon.newPage();
    sql('DELETE FROM rate_limit');
    await fp.goto(`${B}/subjects/faq.php?faq_id=${faqId}`);
    await fp.click('.sp-feedback__btn[value=yes]');
    await fp.waitForSelector('[data-sp-fb-thanks]:not([hidden])', { timeout: 5000 }).catch(() => null);
    ok('FAQ feedback: the buttons work in the page', await fp.isVisible('[data-sp-fb-thanks]') && sql('SELECT COUNT(*) FROM sp_feedback WHERE helpful = 1') === '1');
    await fp.close();
    const fr = await admin.newPage();
    await fr.goto(B + '/control/faq/feedback.php');
    ok('FAQ feedback: staff see the counts and notes', /The VPN steps are missing/.test(await fr.textContent('body')) && await fr.locator('meter').count() >= 1);

    for (const q of ['pubmd', 'pubmd', 'qqzzxx nothing', 'someone@example.org', 'student 12345678']) await anon.request.get(B + '/subjects/search.php?searchterm=' + encodeURIComponent(q));
    const dym = await (await anon.request.get(B + '/subjects/search.php?searchterm=pubmd')).text();
    ok('search: "Did you mean" offers a known spelling', /Did you mean <a href="search\.php\?searchterm=pubmed"><strong>pubmed<\/strong><\/a>\?/.test(dym));
    ok('search: only words are counted, never addresses or long numbers', sql("SELECT searches FROM sp_search_log WHERE term = 'pubmd'") === '3' && sql("SELECT COUNT(*) FROM sp_search_log WHERE term LIKE '%@%' OR term LIKE '%12345678%'") === '0');
    await fr.goto(B + '/control/admin/search_insights.php');
    const siText = await fr.textContent('body');
    ok('search: Admin → Search Insights lists what found nothing', /qqzzxx nothing/.test(siText) && /Searches that found nothing/.test(siText));

    await fr.goto(B + '/control/admin/institution.php');
    await fr.fill('#f-hours-mon', '9 to 25');
    await Promise.all([fr.waitForLoadState('domcontentloaded'), fr.click('button[name=save]')]);
    const badHours = /Write the hours as/.test(await fr.textContent('body'));
    const days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    for (const d of days) await fr.fill('#f-hours-' + d, '00:00-24:00');
    await fr.fill('#f-hours-exceptions', '2031-01-01 closed New Year');
    await Promise.all([fr.waitForLoadState('domcontentloaded'), fr.click('button[name=save]')]);
    const savedMon = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'hours.mon'");
    const homeH = await (await anon.request.get(B + '/subjects/')).text();
    ok('hours: wrong hours refused, the homepage says "Open now"', badHours && savedMon === '"00:00-24:00"' && /Open now · until 24:00/.test(homeH) && /This week(&#039;|')s hours/.test(homeH), savedMon);
    sql("DELETE FROM sp_setting WHERE setting_key LIKE 'hours.%'");

    const sd = await anon.newPage();
    await sd.goto(B + '/subjects/staff.php');
    const cards = await sd.locator('.sp-staffdir__card').count();
    await sd.fill('#sp-staffdir-q', 'zzzz-nobody');
    const hiddenAll = await sd.locator('.sp-staffdir__card:visible').count();
    ok('staff directory: a card per person, the filter hides the others', cards >= 1 && hiddenAll === 0 && await sd.isVisible('[data-sp-staffdir-none]'));
    await sd.close(); await fr.close();

    // 4.8.8: accessible guide tabs (no jQuery UI tabs), "On this tab", Site Health backups, Admin → Upgrade
    const gid = sql("SELECT subject_id FROM subject WHERE shortform = 'general'");
    sql(`DELETE FROM tab WHERE subject_id = ${gid} AND label LIKE 'Zeta %'`);
    const ti = +sql(`SELECT COALESCE(MAX(tab_index), -1) + 1 FROM tab WHERE subject_id = ${gid}`); // tab_index must follow on
    sql(`INSERT INTO tab (subject_id, label, tab_index, external_url, visibility, parent, children, extra) VALUES (${gid}, 'Zeta One', ${ti}, '', 1, '', '', ''), (${gid}, 'Zeta Two', ${ti + 1}, '', 1, '', '', ''), (${gid}, 'Zeta Site', ${ti + 2}, 'https://example.org/', 1, '', '', '')`);
    sql(`INSERT INTO section (section_index, layout, tab_id) SELECT 0, '4-4-4', tab_id FROM tab WHERE subject_id = ${gid} AND label = 'Zeta One'`);
    const zsec = sql(`SELECT s.section_id FROM section s JOIN tab t USING (tab_id) WHERE t.subject_id = ${gid} AND t.label = 'Zeta One'`);
    for (const b of ['Zeta box A', 'Zeta box B', 'Zeta box C', 'Zeta box D']) {
      sql(`INSERT INTO pluslet (title, body, local_file, clone, type, extra, hide_titlebar, collapse_body, titlebar_styling, favorite_box, master, target_blank_links) VALUES ('${b}', '<p>${b} text</p>', '', 0, 'Basic', '', 0, 0, '', 0, 0, 0)`);
      sql(`INSERT INTO pluslet_section (pluslet_id, section_id, pcolumn, prow) SELECT MAX(pluslet_id), ${zsec}, 0, 1 FROM pluslet WHERE title = '${b}'`);
    }
    sql("UPDATE sp_setting SET setting_value = '\"atlas\"' WHERE setting_key = 'theme.active'");
    const tp2 = await anon.newPage();
    await tp2.goto(B + '/subjects/guide.php?subject=general');
    const idxOne = await tp2.evaluate(() => [...document.querySelectorAll('[role=tab]')].findIndex(a => a.textContent.trim() === 'Zeta One'));
    const aria = await tp2.evaluate(() => ({ list: !!document.querySelector('[role=tablist]'), tabs: document.querySelectorAll('[role=tab]').length, panels: document.querySelectorAll('[role=tabpanel]').length,
      oneInTabOrder: [...document.querySelectorAll('[role=tab]')].filter(a => a.tabIndex === 0).length, jqueryUiTabs: document.getElementById('tabs').classList.contains('ui-widget-content') }));
    await tp2.click(`[role=tab] >> nth=${idxOne}`);
    const tocOk = await tp2.locator('.sp-guide-toc li').count();
    await tp2.keyboard.press('ArrowRight');
    const afterKey = await tp2.evaluate(() => [document.activeElement.textContent.trim(), document.activeElement.getAttribute('aria-selected'), location.hash]);
    ok('guide tabs: ARIA tabs with one tab in the Tab order and arrow keys, without jQuery UI tabs', aria.list && aria.tabs >= 4 && aria.panels === aria.tabs && aria.oneInTabOrder === 1 && !aria.jqueryUiTabs
      && afterKey[0] === 'Zeta Two' && afterKey[1] === 'true' && /^#tab-\d+$/.test(afterKey[2]), JSON.stringify([aria, afterKey]));
    ok('guide tabs: "On this tab" lists the boxes of a long tab', tocOk === 4, String(tocOk));
    await tp2.goto(`${B}/subjects/guide.php?subject=general#tab-${idxOne}`);
    ok('guide tabs: #tab-N opens that tab', await tp2.evaluate(i => document.querySelectorAll('[role=tab]')[i].getAttribute('aria-selected'), idxOne) === 'true');
    await tp2.close();
    sql(`DELETE ps FROM pluslet_section ps WHERE ps.section_id = ${zsec}`); sql("DELETE FROM pluslet WHERE title LIKE 'Zeta box %'");
    sql(`DELETE FROM section WHERE section_id = ${zsec}`); sql(`DELETE FROM tab WHERE subject_id = ${gid} AND label LIKE 'Zeta %'`);
    sql("UPDATE sp_setting SET setting_value = '\"mosaic\"' WHERE setting_key = 'theme.active'");
    const hp = await admin.newPage();
    await hp.goto(B + '/control/admin/health.php');
    const healthText = await hp.textContent('body');
    ok('Site Health: shows the last scheduled backup (or how to set it up)', /Last backup|Scheduled backups/.test(healthText));
    await hp.goto(B + '/control/admin/upgrade.php');
    ok('Admin → Upgrade still opens', /Upgrade to SubjectsPlus/.test(await hp.textContent('body')));
    await hp.close();

    if (savedTheme) sql(`UPDATE sp_setting SET setting_value = '${savedTheme.replace(/'/g, "''")}' WHERE setting_key = 'theme.active'`);
    else sql("DELETE FROM sp_setting WHERE setting_key = 'theme.active'");
    ok(`all ${themes.length} themes render the public pages`, ['mosaic', 'atlas', 'ledger', 'commons', 'verdigris', 'jgu', 'splux'].every(x => themes.includes(x)) && bad.length === 0, bad.slice(0, 4).join('; '));

    // 4.8.9: Verdigris — the "toolbar" header and the "discovery" homepage
    {
      const set = (k, v) => sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('${k}', '${v.replace(/'/g, "''")}', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)`);
      const keys = ['theme.active', 'chat.mode', 'home.announcement', ...['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'].map(d => 'hours.' + d)];
      const saved = {}; for (const k of keys) saved[k] = sql(`SELECT setting_value FROM sp_setting WHERE setting_key = '${k}'`);
      set('theme.active', '"verdigris"'); set('chat.mode', '"off"'); set('home.announcement', '"Zeta <b>notice</b>"');
      for (const d of ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']) set('hours.' + d, '"00:00-24:00"');
      sql("INSERT INTO faq (question, answer, keywords) VALUES ('Zeta FAQ <img src=x onerror=alert(1)>', 'answer', 'zeta')");
      sql("INSERT INTO talkback (question, q_from, date_submitted, answer, display, tbtags, cattags) VALUES ('Zeta shown <script>alert(1)</script>?', 'x', NOW(), 'Zeta answer', 'Yes', '', ''), ('Zeta hidden question?', 'x', NOW(), 'Zeta secret answer', 'No', '', '')");
      const h = await (await anon.request.get(B + '/subjects/')).text();
      const nDb = +sql("SELECT COUNT(DISTINCT t.title_id) FROM title t JOIN location_title lt ON lt.title_id = t.title_id JOIN location l ON l.location_id = lt.location_id WHERE l.eres_display = 'Y'");
      const tileDb = (h.match(/<span class="sp-tiles__n">(\d+)<\/span><strong>Databases A–Z/) || [])[1];
      ok('Verdigris: toolbar header with hours now, Ask a librarian (TalkBack while chat is off) and staff sign-in', /data-sp-layout-header="toolbar"/.test(h) && /class="sp-toolbar__hours">[^<]*<span class="sp-toolbar__dot"[^>]*><\/span>Open now/.test(h)
        && /<a class="sp-toolbar__link sp-toolbar__ask" href="[^"]*talkback\.php">/.test(h) && /class="sp-toolbar__link sp-toolbar__staff" href="[^"]*\/control\/"/.test(h));
      ok('Verdigris: discovery homepage with a scoped search, totals from the database, hours tile and help band', /data-sp-layout-home="discovery"/.test(h) && /<select name="category" id="sp-home-q-in">/.test(h)
        && +tileDb === nDb && /sp-hours-tile/.test(h) && /Zeta notice/.test(h) && !/<b>notice/.test(h) && /class="sp-help-band"/.test(h), `databases tile ${tileDb}, records ${nDb}`);
      ok('Verdigris: FAQ and TalkBack text is plain text; only TalkBack answers shown publicly appear', /Zeta FAQ/.test(h) && !/<img src=x/.test(h)
        && /Zeta shown/.test(h) && !/<script>alert/.test(h) && !/Zeta secret answer/.test(h));
      set('chat.mode', '"builtin"');
      const vp = await anon.newPage();
      await vp.goto(B + '/subjects/', { waitUntil: 'networkidle' });
      const askChat = await vp.getAttribute('.sp-toolbar__ask', 'data-sp-chat-open');
      await vp.click('.sp-toolbar__ask'); await vp.waitForTimeout(300);
      const panel = await vp.isVisible('#sp-chat-panel');
      await vp.keyboard.press('Escape'); await vp.locator('body').click({ position: { x: 3, y: 400 } });
      await vp.keyboard.press('/');
      const slash = await vp.evaluate(() => document.activeElement && document.activeElement.id);
      await vp.fill('#sp-home-q', 'zeta'); await vp.selectOption('#sp-home-q-in', 'records');
      await Promise.all([vp.waitForNavigation(), vp.press('#sp-home-q', 'Enter')]);
      ok('Verdigris: "Ask a librarian" opens the chat panel when chat is on; "/" jumps to the search; the scope reaches search.php',
        askChat !== null && panel && slash === 'sp-home-q' && /search\.php\?searchterm=zeta&category=records/.test(vp.url()), JSON.stringify([askChat, panel, slash, vp.url().slice(-50)]));
      await vp.close();
      sql("DELETE FROM faq WHERE question LIKE 'Zeta FAQ%'"); sql("DELETE FROM talkback WHERE question LIKE 'Zeta %'");
      for (const k of keys) { if (saved[k]) set(k, saved[k]); else sql(`DELETE FROM sp_setting WHERE setting_key = '${k}'`); }
    }

    // 4.8.9: JGU — the Global Library look; logo, menu and footer links come from the settings file it ships with
    {
      const set = (k, v) => sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('${k}', '${v.replace(/'/g, "''")}', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)`);
      const keys = ['theme.active', 'brand.logo_url', 'brand.logo_alt', 'brand.home_url', 'nav.items', 'nav.footer_links', 'nav.quick_links', 'footer.copyright', 'footer.show_powered_by'];
      const saved = {}; for (const k of keys) saved[k] = sql(`SELECT setting_value FROM sp_setting WHERE setting_key = '${k}'`);
      const ip = await admin.newPage();
      await ip.goto(B + '/control/admin/themes.php');
      await ip.setInputFiles('#f-import', path.join(ROOT, 'subjects/themes/jgu/settings/jgu-settings.json'));
      await Promise.all([ip.waitForNavigation(), ip.click('button[name="import"]')]);
      const imported = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'theme.active'") === '"jgu"';
      await ip.close();
      const h = await (await anon.request.get(B + '/subjects/')).text();
      ok('JGU: the bundled settings file imports in Theme Manager and switches the theme on', imported && /data-sp-layout-header="logo-bar"/.test(h) && /data-sp-layout-home="tabs-sidebar"/.test(h));
      ok('JGU: logo, menu and quick links come from settings; "Powered by" hidden as the file asks',
        /<img class="sp-brand__logo" src="\/subjects\/themes\/jgu\/images\/jgu-logo\.webp" alt="Global Library, O\.P\. Jindal Global University: Research Guides">/.test(h)
        && />A-Z List of Databases</.test(h) && /href="https:\/\/pure\.jgu\.edu\.in\/">Publications Repository \(PURE\)/.test(h) && !/Powered by/.test(h));
      const assets = await Promise.all(['/subjects/themes/jgu/images/jgu-logo.webp', '/subjects/themes/jgu/css/theme.css', '/assets/fonts/open-sans/open-sans-latin-400-normal.woff2', '/subjects/themes/jgu/images/preview.png']
        .map(u => anon.request.get(B + u).then(r => r.status())));
      ok('JGU: logo, stylesheet, Open Sans (served from this site) and preview load', assets.every(x => x === 200), assets.join(','));
      const jp = await anon.newPage();
      await jp.goto(B + '/subjects/', { waitUntil: 'networkidle' });
      const look = await jp.evaluate(() => {
        const cs = e => e ? getComputedStyle(e) : null;
        const t = document.querySelector('.sp-brand__logo + .sp-brand__text');
        return [cs(document.querySelector('.sp-site-header')).backgroundColor, cs(document.querySelector('.sp-header-bar')).backgroundColor,
          cs(document.querySelector('.sp-site-footer')).backgroundColor, t ? t.getBoundingClientRect().width <= 1 && t.textContent.trim() !== '' : false, document.fonts.check('16px "Open Sans"')];
      });
      ok('JGU: navy logo bar, teal menu bar and footer, brand text kept for screen readers only, Open Sans in use',
        look[0] === 'rgb(6, 51, 109)' && look[1] === 'rgb(51, 92, 103)' && look[2] === 'rgb(51, 92, 103)' && look[3] === true && look[4] === true, JSON.stringify(look));
      await jp.close();
      for (const k of keys) { if (saved[k]) set(k, saved[k]); else sql(`DELETE FROM sp_setting WHERE setting_key = '${k}'`); }
    }

    // 4.8.8 wave 2: course reading lists (Koha, Alma/Leganto, CSV) against a pretend catalogue on 127.0.0.1:8099
    {
      const MOCK = +(process.env.SP_TEST_MOCK_PORT || 8099);
      const mock = spawn('php', ['-S', `127.0.0.1:${MOCK}`, '-t', require('os').tmpdir(), path.join(__dirname, '..', 'fixtures', 'mock-catalogue.php')], { stdio: 'ignore' });
      await sleep(800);
      config({ sp_alma_api_host: `http://127.0.0.1:${MOCK}` });
      sql('DELETE FROM sp_reading_item'); sql('DELETE FROM sp_reading_list'); sql("DELETE FROM sp_state WHERE name LIKE 'readinglists.%'");
      try {
        const rp = await admin.newPage();
        const staffDenied = (await staff.request.get(B + '/control/admin/reading_lists.php', { maxRedirects: 0 })).status();
        await rp.goto(B + '/control/admin/reading_lists.php');
        await rp.check('#f-readinglists-enabled');
        await rp.fill('#f-readinglists-koha_url', `http://127.0.0.1:${MOCK}`);
        await rp.selectOption('#f-readinglists-koha_auth', 'oauth');
        await rp.fill('#f-readinglists-koha_user', 'sp-test');
        await rp.fill('#f-koha-secret', 'sp-secret');
        await rp.fill('#f-alma-key', 'alma-test-key');
        await rp.fill('#f-readinglists-alma_link', 'https://primo.example.edu/discovery/fulldisplay?docid=alma{mms_id}&vid=INST:VIEW');
        await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button[name=test]')]);
        const rtext = await rp.textContent('main, body');
        ok('reading lists: settings saved, Koha (OAuth2 client) and Alma connections tested', /Koha: Connected to Koha/.test(rtext) && /Alma: Connected to Alma/.test(rtext) && staffDenied !== 200, `staff ${staffDenied}`);
        const ks = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'readinglists.koha_secret'"), ak = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'readinglists.alma_key'");
        ok('reading lists: the Koha secret and the Alma key are stored encrypted', /^"e1:/.test(ks) && !ks.includes('sp-secret') && /^"e1:/.test(ak) && !ak.includes('alma-test-key'));

        // a list made by hand, titles from Koha (record number and ISBN), a CSV file
        await rp.goto(B + '/control/guides/reading_lists.php');
        await rp.fill('#rl-title', 'Economics 100 test list'); await rp.fill('#rl-course_code', 'ECO100');
        await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button:has-text("Create list")')]);
        const lid = +new URL(rp.url()).searchParams.get('list');
        await rp.fill('#rl-koha', '101\n9780306406157\n103\n999');
        await rp.fill('#rl-koha-section', 'Week 1');
        await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button:has-text("Look up and add")')]);
        const kt = await rp.textContent('body');
        ok('reading lists: titles looked up in Koha by record number and ISBN, with availability', /3 titles added from Koha/.test(kt) && /Not found in Koha: 999/.test(kt) && /1 of 2 available · 330 MAN/.test(kt)
          && /None available · 1 on loan/.test(kt) && /Library use only/.test(kt) && sql(`SELECT record_id FROM sp_reading_item WHERE list_id = ${lid} AND isbn = '9780306406157'`) === '102');
        await rp.setInputFiles('#rl-csv', { name: 'list.csv', mimeType: 'text/csv', buffer: Buffer.from('title;author;record_id;section;required;url\n"Evil <img src=x onerror=alert(1)>";Someone;104;Week 2;yes;javascript:alert(1)\n;no title;;;;\n') });
        await rp.selectOption('#rl-mode', 'append');
        await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button:has-text("Upload")')]);
        ok('reading lists: CSV upload (semicolons, markup removed, rows without a title skipped, no javascript: links)', /1 titles imported/.test(await rp.textContent('body')) && /Row 3 has no title/.test(await rp.textContent('body'))
          && sql(`SELECT url FROM sp_reading_item WHERE list_id = ${lid} AND record_id = '104'`) === '' && sql(`SELECT required FROM sp_reading_item WHERE list_id = ${lid} AND record_id = '104'`) === '1');

        // Alma / Leganto course import
        await rp.goto(B + '/control/guides/reading_lists.php');
        await rp.fill('#rl-code', 'ECO101');
        await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button:has-text("Find the course")')]);
        await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button:has-text("Import")')]);
        const aid = +new URL(rp.url()).searchParams.get('list');
        const at = await rp.textContent('body');
        ok('reading lists: a course imported from Alma/Leganto with sections and availability', /2 titles imported from Alma/.test(at) && /2 of 3 available · Main Library 338.5 VAR/.test(at) && /Available online/.test(at)
          && sql(`SELECT CONCAT(course_code, '|', term, '|', instructor, '|', source) FROM sp_reading_list WHERE list_id = ${aid}`) === 'ECO101|Autumn|Asha Rao|alma');
        await rp.close();

        // public pages
        const pp = await anon.newPage();
        await pp.goto(B + '/subjects/reading-list.php?q=ECO1');
        const idx = await pp.locator('.sp-reading-lists__item').count();
        await pp.goto(`${B}/subjects/reading-list.php?list=${lid}`);
        const imgs = await pp.locator('.sp-reading-list img').count();
        const evilText = (await pp.locator('.sp-reading-item__title', { hasText: 'Evil' }).textContent()).trim();
        const badges = await pp.locator('.sp-avail').allTextContents();
        ok('reading lists: public page lists the courses and shows a list, titles as text only', idx === 2 && imgs === 0 && evilText === 'Evil' && badges.some(b => /1 of 2 available/.test(b))
          && await pp.locator('.sp-badge--required').count() === 1, JSON.stringify(badges));
        await pp.goto(`${B}/subjects/reading-list.php?list=${aid}`);
        ok('reading lists: Alma titles link to the discovery page', await pp.locator('a[href="https://primo.example.edu/discovery/fulldisplay?docid=alma991000001&vid=INST:VIEW"]').count() === 1);
        // out-of-date availability is brought up to date by the page
        sql(`UPDATE sp_reading_item SET avail_status = '', avail_text = '', avail_checked_at = NULL WHERE list_id = ${lid} AND record_id = '101'`); sql('DELETE FROM rate_limit');
        const stale = /data-sp-reading-list="\d+" data-stale="1"/.test(await (await anon.request.get(`${B}/subjects/reading-list.php?list=${lid}`)).text()) ? '1' : '';
        await pp.goto(`${B}/subjects/reading-list.php?list=${lid}`);
        const fresh = await pp.waitForFunction(() => [...document.querySelectorAll('.sp-avail')].some(b => /1 of 2 available/.test(b.textContent)), null, { timeout: 8000 }).then(() => true, () => false);
        ok('reading lists: availability older than the cache time is checked again from the page', stale === '1' && fresh);
        sql(`UPDATE sp_reading_list SET visible = 0 WHERE list_id = ${aid}`);
        const hiddenSt = (await anon.request.get(`${B}/subjects/reading-list.php?list=${aid}`)).status();
        const hiddenJson = (await anon.request.get(`${B}/subjects/reading-list.php?list=${aid}&format=json`)).status();
        ok('reading lists: a hidden list is not shown', hiddenSt === 404 && hiddenJson === 404, `${hiddenSt} ${hiddenJson}`);
        // in a guide: the Reading List box
        const gid2 = sql("SELECT subject_id FROM subject WHERE shortform = 'general'");
        const tab0 = sql(`SELECT tab_id FROM tab WHERE subject_id = ${gid2} ORDER BY tab_index LIMIT 1`);
        const sec0 = sql(`SELECT section_id FROM section WHERE tab_id = ${tab0} ORDER BY section_index LIMIT 1`);
        sql(`INSERT INTO pluslet (title, body, local_file, clone, type, extra, hide_titlebar, collapse_body, titlebar_styling, favorite_box, master, target_blank_links) VALUES ('Course readings box', '', '', 0, 'ReadingList', '{"list":"${lid}"}', 0, 0, '', 0, 0, 0)`);
        sql(`INSERT INTO pluslet_section (pluslet_id, section_id, pcolumn, prow) SELECT MAX(pluslet_id), ${sec0}, 0, 0 FROM pluslet WHERE title = 'Course readings box'`);
        await pp.goto(B + '/subjects/guide.php?subject=general');
        ok('reading lists: the Reading List box shows the list in a guide', await pp.locator('.type-readinglist .sp-reading-item').count() === 4 && await pp.locator('.type-readinglist a:has-text("Open the whole list")').count() === 1);
        const ep = await admin.newPage();
        await ep.goto(`${B}/control/guides/guide.php?subject_id=${gid2}`);
        ok('reading lists: the box is offered in the guide editor', await ep.locator('#pluslet-id-ReadingList').count() === 1);
        await ep.close(); await pp.close();
        sql("DELETE ps FROM pluslet_section ps JOIN pluslet p USING (pluslet_id) WHERE p.title = 'Course readings box'"); sql("DELETE FROM pluslet WHERE title = 'Course readings box'");
      } finally {
        mock.kill();
      }
    }

    // 4.8.8 wave 2: "Ask a librarian" chat
    {
      sql("DELETE FROM sp_chat_message"); sql("DELETE FROM sp_chat_session"); sql("DELETE FROM sp_chat_agent"); sql('DELETE FROM rate_limit');
      const cp = await admin.newPage();
      await cp.goto(B + '/control/admin/chat.php');
      await cp.selectOption('#f-chat-mode', 'builtin');
      await cp.selectOption('#f-chat-hours', 'staff');
      await cp.fill('#f-chat-whatsapp', '+91 98765 43210');
      await cp.fill('#f-chat-teams', 'https://evil.example/teams');
      await Promise.all([cp.waitForLoadState('domcontentloaded'), cp.click('button[name=save]')]);
      const refused = /A Teams link starting with/.test(await cp.textContent('body'));
      await cp.fill('#f-chat-teams', 'https://teams.microsoft.com/l/chat/0/0?users=library@example.edu');
      await Promise.all([cp.waitForLoadState('domcontentloaded'), cp.click('button[name=save]')]);
      ok('chat: setup saved, a link that is not a Teams link refused', refused && /Chat setup saved/.test(await cp.textContent('body')));

      const vp = await anon.newPage();
      await vp.goto(B + '/subjects/');
      await vp.click('.sp-chat-launch');
      await vp.waitForSelector('.sp-chat-panel__text');
      const offline = await vp.textContent('.sp-chat-panel');
      const wa = await vp.getAttribute('.sp-chat-link--whatsapp', 'href'), teams = await vp.getAttribute('.sp-chat-link--teams', 'href');
      ok('chat: nobody available → offline text with the WhatsApp and Teams links', /Nobody is available/.test(offline) && wa === 'https://wa.me/919876543210' && /^https:\/\/teams\.microsoft\.com\//.test(teams) && await vp.locator('#sp-chat-question').count() === 0);

      // a librarian becomes available in the console
      const staffChat = (await staff.request.get(B + '/control/chat/api.php?action=state', { maxRedirects: 0 })).status();
      await cp.goto(B + '/control/chat/');
      await cp.check('#sp-chat-available');
      await cp.waitForFunction(() => /1 person available/.test(document.getElementById('sp-chat-presence').textContent), null, { timeout: 8000 });
      ok('chat: only staff with the TalkBack permission use the console; the Chat menu is shown', staffChat === 403 && await cp.locator('.sp-staff-nav a[href$="chat/"]').count() >= 1, `staff ${staffChat}`);

      await vp.reload();
      await vp.click('.sp-chat-launch');
      await vp.waitForSelector('#sp-chat-question');
      await vp.fill('#sp-chat-name', 'Ravi');
      await vp.fill('#sp-chat-question', 'Where are <img src=x onerror="window.__xss=1"> economics books?');
      await vp.click('.sp-chat-start button[type=submit]');
      await vp.waitForSelector('.sp-chat-log .sp-chat-msg--visitor');
      const tokenStored = await vp.evaluate(() => JSON.parse(sessionStorage.getItem('sp-chat-session') || '{}').token || '');
      ok('chat: a visitor starts a chat; only a hash of its key is stored', tokenStored.length === 64 && sql('SELECT token_hash FROM sp_chat_session') === crypto.createHash('sha256').update(tokenStored).digest('hex'));

      await cp.waitForSelector('.sp-chat-queue__item--waiting', { timeout: 8000 });
      await cp.click('.sp-chat-queue__item--waiting');
      await cp.waitForSelector('#sp-chat-log .sp-chat-msg--visitor');
      const staffSees = await cp.evaluate(() => [document.querySelectorAll('#sp-chat-log img').length, document.querySelector('#sp-chat-log .sp-chat-msg--visitor .sp-chat-msg__body').textContent]);
      await cp.fill('#sp-chat-text', 'Hello Ravi, see https://example.org/economics for the shelves.');
      await cp.click('#sp-chat-reply button[type=submit]');
      await vp.waitForSelector('.sp-chat-msg--staff', { timeout: 10000 });
      const vis = await vp.evaluate(() => ({ img: document.querySelectorAll('.sp-chat-panel img').length, xss: !!window.__xss, link: (document.querySelector('.sp-chat-msg--staff a') || {}).rel || '', who: document.querySelector('.sp-chat-msg--staff .sp-chat-msg__meta').textContent }));
      ok('chat: the librarian answers, the visitor sees it; messages are text only', staffSees[0] === 0 && /<img src=x/.test(staffSees[1]) && vis.img === 0 && !vis.xss && /noopener/.test(vis.link) && /\S+ · \d\d:\d\d/.test(vis.who) && sql("SELECT status FROM sp_chat_session") === 'active', JSON.stringify([staffSees, vis]));

      // on to another page of the site: the chat goes on
      await vp.goto(B + '/subjects/databases.php');
      await vp.click('.sp-chat-launch');
      await vp.waitForSelector('.sp-chat-msg--staff', { timeout: 8000 });
      await vp.fill('#sp-chat-message', 'Thanks!');
      await vp.press('#sp-chat-message', 'Enter');
      await cp.waitForFunction(() => /Thanks!/.test(document.getElementById('sp-chat-log').textContent), null, { timeout: 10000 });
      ok('chat: the chat goes on across pages', true);

      cp.once('dialog', d => d.accept());
      await cp.click('#sp-chat-end');
      await vp.waitForSelector('.sp-chat-star', { timeout: 12000 });
      await vp.click('.sp-chat-star >> nth=4');
      await vp.waitForSelector('.sp-chat-rate >> text=Thank you');
      ok('chat: the librarian ends the chat, the visitor rates it', sql('SELECT CONCAT(status, rating) FROM sp_chat_session') === 'closed5');
      await cp.goto(B + '/control/chat/index.php?view=history');
      ok('chat: History lists the chat with its rating', /Ravi/.test(await cp.textContent('body')) && /5\/5/.test(await cp.textContent('body')));

      // the endpoint: same site only, its own header, the key, the hourly limit
      const ep = B + '/subjects/chat.php';
      const sid = sql('SELECT session_id FROM sp_chat_session');
      const cross = (await anon.request.post(ep, { headers: { Origin: 'https://evil.example', 'X-Requested-With': 'sp-chat' }, form: { action: 'start', question: 'x' } })).status();
      const noHdr = (await anon.request.post(ep, { headers: { Origin: B }, form: { action: 'start', question: 'x' } })).status();
      const badKey = (await anon.request.get(`${ep}?action=poll&session=${sid}&after=0`, { headers: { 'X-Chat-Token': 'a'.repeat(64) } })).status();
      const trap = (await anon.request.post(ep, { headers: { Origin: B, 'X-Requested-With': 'sp-chat' }, form: { action: 'start', question: 'hello', sp_website: 'http://spam.example' } })).status();
      sql("INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('chat.per_hour', '2', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '2'"); sql('DELETE FROM rate_limit');
      const starts = [];
      for (let i = 0; i < 3; i++) starts.push((await anon.request.post(ep, { headers: { Origin: B, 'X-Requested-With': 'sp-chat' }, form: { action: 'start', question: 'question ' + i } })).status());
      ok('chat: other sites, requests without the header, wrong keys, the hidden field and too many chats are refused', cross === 403 && noHdr === 403 && badKey === 404 && trap === 400 && starts.join() === '200,200,429', JSON.stringify([cross, noHdr, badKey, trap, starts]));
      sql("DELETE FROM sp_setting WHERE setting_key = 'chat.per_hour'");

      // opening hours: chat follows them (chat.hours = library)
      sql("INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('chat.hours', '\"library\"', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '\"library\"'");
      for (const d of ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']) sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('hours.${d}', '"closed"', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '"closed"'`);
      const closedSt = await (await anon.request.get(ep + '?action=status')).json();
      sql("DELETE FROM sp_setting WHERE setting_key LIKE 'hours.%'");
      const openSt = await (await anon.request.get(ep + '?action=status')).json();
      ok('chat: offered only during opening hours (when set)', closedSt.online === false && openSt.online === true, JSON.stringify([closedSt, openSt]));

      // LibChat: its widget in the panel, its servers allowed by the Content-Security-Policy
      sql("UPDATE sp_setting SET setting_value = '\"libchat\"' WHERE setting_key = 'chat.mode'");
      sql("INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('chat.libchat_script', '\"https://example.libanswers.com/load_chat.php?hash=abc123\"', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = '\"https://example.libanswers.com/load_chat.php?hash=abc123\"'");
      const lr = await anon.request.get(B + '/subjects/');
      const cspH = lr.headers()['content-security-policy'] || '';
      await vp.evaluate(() => sessionStorage.clear());
      await vp.goto(B + '/subjects/');
      await vp.click('.sp-chat-launch');
      ok('chat: LibChat mode loads its widget into the panel and allows its servers', /script-src[^;]*https:\/\/example\.libanswers\.com/.test(cspH) && await vp.locator('#libchat_abc123').count() === 1
        && await vp.locator('script[src^="https://example.libanswers.com/load_chat.php"]').count() === 1, cspH.slice(0, 200));
      sql("UPDATE sp_setting SET setting_value = '\"off\"' WHERE setting_key = 'chat.mode'");
      ok('chat: switched off → no button', !/sp-chat-config/.test(await (await anon.request.get(B + '/subjects/')).text()));
      await vp.close(); await cp.close();
      sql("DELETE FROM sp_setting WHERE setting_key LIKE 'chat.%'"); sql('DELETE FROM sp_chat_agent'); sql('DELETE FROM rate_limit');
    }

    // 4.8.8 waves 3 and 4: a pretend Crossref, Open Library and alert webhook on the mock catalogue
    const MOCK2 = +(process.env.SP_TEST_MOCK_PORT || 8099);
    const mock2 = spawn('php', ['-S', `127.0.0.1:${MOCK2}`, '-t', require('os').tmpdir(), path.join(__dirname, '..', 'fixtures', 'mock-catalogue.php')], { stdio: 'ignore' });
    const hookLog = path.join(require('os').tmpdir(), 'sp-mock-hook.log');
    for (const f of [hookLog, path.join(require('os').tmpdir(), 'sp-mock-catalogue.log')]) { try { fs.unlinkSync(f); } catch (e) { /* none yet */ } }
    await sleep(800);
    config({ sp_crossref_api: `http://127.0.0.1:${MOCK2}`, sp_openlibrary_api: `http://127.0.0.1:${MOCK2}`, sp_alerts_allow_http_webhook: true });
    // a wrong password through the sign-in form (with its session token); returns the page
    const failLogin = async (ctx, email) => {
      const html = await (await ctx.request.get(B + '/control/login.php')).text();
      const tok = (/name="sp_login_csrf" value="([^"]+)"/.exec(html) || [])[1] || '';
      return (await ctx.request.post(B + '/control/login.php', { form: { username: email, password: 'wrong', thecount: '1', sp_login_csrf: tok } })).text();
    };
    const setS = (k, v) => sql(`INSERT INTO sp_setting (setting_key, setting_value, updated_by, updated_at) VALUES ('${k}', '${JSON.stringify(v).replace(/'/g, "''")}', NULL, NOW()) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)`);
    try {
      // ---- citation helper
      sql("DELETE FROM sp_state WHERE name LIKE 'cite.%'"); sql('DELETE FROM rate_limit');
      const cp = await anon.newPage();
      await cp.goto(B + '/subjects/cite.php?q=' + encodeURIComponent('https://doi.org/10.1234/ABC.2021'));
      const apa = (await cp.locator('#sp-cite-apa').innerHTML()).trim();
      const copyShown = await cp.locator('.sp-cite__copy').first().isVisible();
      ok('citation helper: a DOI (Crossref) in APA, with copy buttons', apa === 'Garcia, M., &amp; Lee, K. S. (2021). Deep learning for libraries. <i>Library Journal</i>, <i>12</i>(4), 101–115. https://doi.org/10.1234/abc.2021' && copyShown, apa);
      const ieee = await cp.locator('#sp-cite-ieee').textContent();
      ok('citation helper: the same work in MLA, Chicago, Harvard and IEEE', /“Deep learning for libraries\.” Library Journal, vol\. 12, no\. 4, 2021, pp\. 101–115\./.test(await cp.locator('#sp-cite-mla').textContent())
        && /Garcia, Maria, and Kim S\. Lee\. 2021\./.test(await cp.locator('#sp-cite-chicago').textContent()) && /Garcia, M\. and Lee, K\. S\. \(2021\) ‘Deep/.test(await cp.locator('#sp-cite-harvard').textContent())
        && /M\. Garcia and K\. S\. Lee, “Deep learning for libraries,” Library Journal, vol\. 12, no\. 4, pp\. 101–115, 2021, doi: 10\.1234\/abc\.2021\./.test(ieee), ieee);
      const ris = await anon.request.get(B + '/subjects/cite.php?q=10.1234/abc.2021&export=ris');
      const bib = await (await anon.request.get(B + '/subjects/cite.php?q=10.1234/abc.2021&export=bibtex')).text();
      ok('citation helper: RIS and BibTeX for reference managers, the look-up kept', /research-info-systems/.test(ris.headers()['content-type']) && /TY {2}- JOUR[\s\S]*AU {2}- Garcia, Maria[\s\S]*SP {2}- 101[\s\S]*EP {2}- 115/.test(await ris.text())
        && /@article\{Garcia2021,[\s\S]*pages = \{101--115\}/.test(bib) && fs.readFileSync(path.join(require('os').tmpdir(), 'sp-mock-catalogue.log'), 'utf8').split('\n').filter(l => /\/works\//.test(l)).length === 1);
      await cp.goto(B + '/subjects/cite.php?q=9780141036144');
      const ol = await cp.locator('#sp-cite-apa').textContent();
      await cp.goto(B + '/subjects/cite.php?q=978-0-306-40615-7');
      const kohaBook = await cp.locator('#sp-cite-apa').textContent();
      ok('citation helper: ISBNs from the Koha catalogue, then Open Library', ol === 'Orwell, G. (2008). Nineteen eighty-four. Penguin.' && /^Smith, A\. \(1776\)\. The wealth of nations\./.test(kohaBook), `${ol} | ${kohaBook}`);
      await cp.goto(B + '/subjects/cite.php?mode=manual&type=web&title=' + encodeURIComponent('<img src=x onerror=alert(1)> Page') + '&url=javascript:alert(1)&container=Site');
      ok('citation helper: typed details are text only, no javascript: links', await cp.locator('.sp-cite img, .sp-cite a[href^="javascript"]').count() === 0 && /Page/.test(await cp.locator('#sp-cite-apa').textContent()));
      await cp.goto(B + '/subjects/cite.php?q=hello');
      ok('citation helper: something that is not a DOI or ISBN is explained', /Enter a DOI/.test(await cp.locator('.sp-cite__error').textContent()));
      await cp.close();

      // ---- Content Health
      sql("INSERT INTO faq (question, answer, keywords) VALUES ('Content health test question', '', 'x')");
      const hp = await staff.newPage();
      await hp.goto(B + '/control/guides/content_health.php');
      const cards = await hp.locator('.sp-health-card').count();
      const faqRow = await hp.locator('tr', { hasText: 'Content health test question' }).textContent().catch(() => '');
      const csv = await (await staff.request.get(B + '/control/guides/content_health.php?download=1&area=faqs')).text();
      ok('Content Health: scores for five areas, an FAQ without an answer listed, CSV', cards === 5 && /Problem/.test(faqRow) && /No answer/.test(faqRow) && /^﻿?Area,Item,Severity,Issue/.test(csv) && /Content health test question/.test(csv), faqRow);
      await hp.close();
      const ap = await admin.newPage();
      const gid = sql("SELECT subject_id FROM subject WHERE shortform = 'general'");
      const owner = sql(`SELECT s.email FROM staff_subject ss JOIN staff s USING (staff_id) WHERE ss.subject_id = ${gid} AND s.active = 1 LIMIT 1`);
      sql(`UPDATE subject SET last_modified = '2019-01-01 00:00:00' WHERE subject_id = ${gid}`);
      await ap.goto(B + '/control/guides/content_health.php?area=guides');
      const stale = await ap.locator('tr', { hasText: 'Not changed for more than 12 months' }).count();
      mails.length = 0;
      await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.click('button:has-text("Email the guide owners now")')]);
      const ownerMail = owner ? await waitMail(new RegExp('To:[^\\n]*' + owner.replace(/[.@]/g, '\\$&') + '[\\s\\S]*Content Health', 'i')) : '';
      ok('Content Health: out-of-date guides found, owners emailed their own list', stale >= 1 && (!owner || /Not changed for more than 12 months/.test(ownerMail.replace(/=\r?\n/g, ''))), owner);
      sql(`UPDATE subject SET last_modified = NOW() WHERE subject_id = ${gid}`); sql("DELETE FROM faq WHERE question = 'Content health test question'");

      // ---- guides readable offline
      const octx = await browser.newContext(); watch(octx);
      const op = await octx.newPage();
      await op.goto(B + '/subjects/guide.php?subject=general');
      await op.waitForFunction(() => navigator.serviceWorker && navigator.serviceWorker.controller, null, { timeout: 10000 }).catch(() => {});
      if (!(await op.evaluate(() => !!navigator.serviceWorker.controller))) await op.reload();
      await op.click('.sp-offline-save__btn');
      await op.waitForFunction(() => /Saved/.test(document.querySelector('.sp-offline-save__status').textContent), null, { timeout: 15000 });
      const guideTitle = await op.title();
      await octx.setOffline(true);
      await op.goto(B + '/subjects/guide.php?subject=general').catch(() => {});
      const offTitle = await op.title();
      const offNote = await op.locator('.sp-offline-note').count();
      await op.goto(B + '/subjects/faq.php').catch(() => {});
      await op.waitForSelector('#sp-offline-list li', { timeout: 8000 }).catch(() => {});
      const listed = await op.locator('#sp-offline-list a').allTextContents();
      await octx.setOffline(false);
      ok('offline guides: a saved guide opens without a connection; other pages show the guides on this device', offTitle === guideTitle && offNote === 1 && listed.some(t => t === guideTitle), JSON.stringify([guideTitle, offTitle, offNote, listed]));
      await octx.close();
      setS('offline.enabled', false);
      ok('offline guides: switched off → the page removes the service worker', /data-sp-offline[^>]*data-off="1"/.test(await (await anon.request.get(B + '/subjects/guide.php?subject=general')).text()));
      sql("DELETE FROM sp_setting WHERE setting_key = 'offline.enabled'");

      // ---- Citation Helper box in a guide
      const tab1 = sql(`SELECT tab_id FROM tab WHERE subject_id = ${gid} ORDER BY tab_index LIMIT 1`);
      const sec1 = sql(`SELECT section_id FROM section WHERE tab_id = ${tab1} ORDER BY section_index LIMIT 1`);
      sql("INSERT INTO pluslet (title, body, local_file, clone, type, extra, hide_titlebar, collapse_body, titlebar_styling, favorite_box, master, target_blank_links) VALUES ('Cite box test', '', '', 0, 'CitationHelper', '', 0, 0, '', 0, 0, 0)");
      sql(`INSERT INTO pluslet_section (pluslet_id, section_id, pcolumn, prow) SELECT MAX(pluslet_id), ${sec1}, 0, 0 FROM pluslet WHERE title = 'Cite box test'`);
      const gp = await anon.newPage();
      await gp.goto(B + '/subjects/guide.php?subject=general');
      await gp.fill('.type-citationhelper input[name=q]', '10.1234/abc.2021');
      await Promise.all([gp.waitForLoadState('domcontentloaded'), gp.click('.type-citationhelper button[type=submit]')]);
      ok('citation helper: the guide box opens the reference', /cite\.php\?q=/.test(gp.url()) && /Deep learning for libraries/.test(await gp.locator('#sp-cite-apa').textContent()));
      await gp.close();
      sql("DELETE ps FROM pluslet_section ps JOIN pluslet p USING (pluslet_id) WHERE p.title = 'Cite box test'"); sql("DELETE FROM pluslet WHERE title = 'Cite box test'");

      // ---- analytics by subject
      sql("DELETE FROM stats WHERE page_title = 'perf-subject-test'");
      sql("INSERT IGNORE INTO discipline (discipline, sort) VALUES ('Economics test subject', 99)");
      const did = sql("SELECT discipline_id FROM discipline WHERE discipline = 'Economics test subject'");
      sql(`INSERT IGNORE INTO subject_discipline (subject_id, discipline_id) VALUES (${gid}, ${did})`);
      const now = Math.floor(Date.now() / 1000);
      for (const ev of ['view', 'view', 'view', 'tab_click', 'link']) sql(`INSERT INTO stats (date, page_title, subject_short_form, event_type, link_url) VALUES (${now}, 'perf-subject-test', 'general', '${ev}', 'https://example.org/x')`);
      await ap.goto(B + '/control/admin/stats.php?range=7');
      const subjCells = await ap.locator('tr', { hasText: 'Economics test subject' }).first().locator('td, th').allTextContents().catch(() => []);
      const subjRow = subjCells.map(c => c.trim()).join('|');
      const subjCsv = await (await admin.request.get(B + '/control/admin/stats.php?range=7&export=subjects')).text();
      await ap.click('a:has-text("Economics test subject")');
      const drill = await ap.locator('tr', { hasText: sql(`SELECT subject FROM subject WHERE subject_id = ${gid}`).replace(/&amp;/g, '&') }).count();
      ok('analytics by subject: guides, views, tab and link clicks per subject area', subjRow === 'Economics test subject|1|3|1|1|0|0', subjRow);
      ok('analytics by subject: CSV export and drill-down', /subject_id,subject,guides,views/.test(subjCsv) && /Economics test subject/.test(subjCsv) && drill >= 1, subjCsv.slice(0, 120));
      sql("DELETE FROM stats WHERE page_title = 'perf-subject-test'"); sql(`DELETE FROM subject_discipline WHERE discipline_id = ${did}`); sql(`DELETE FROM discipline WHERE discipline_id = ${did}`);

      // ---- bulk database import from vendor files
      sql("DELETE l, lt FROM location l JOIN location_title lt USING (location_id) JOIN title t ON t.title_id = lt.title_id WHERE t.title LIKE 'Vendor import test %'"); sql("DELETE FROM title WHERE title LIKE 'Vendor import test %'");
      const vp = await admin.newPage();
      await vp.goto(B + '/control/records/import_export.php?tab=vendor');
      await vp.setInputFiles('#ie-file-vendor', { name: 'az_export.csv', mimeType: 'text/csv', buffer: Buffer.from(
        'ID,Name,URL,Description,Vendor,Subjects,Alt Names\n1,Vendor import test Alpha,https://alpha.example.com/db,"Full text of <b>news</b>",Alpha Corp,General,Alpha Plus\n'
        + '2,Vendor import test Beta,https://ezproxy.example.edu/login?url=https://beta.example.com/,Beta database,Beta Inc,Nothing Matching,\n2,Vendor import test Beta,https://ezproxy.example.edu/login?url=https://beta.example.com/,dup,,,\n') });
      await Promise.all([vp.waitForLoadState('domcontentloaded'), vp.click('form:has(#ie-file-vendor) button[type=submit]')]);
      const prev = await vp.textContent('body');
      await Promise.all([vp.waitForLoadState('domcontentloaded'), vp.click('button:has-text("Import")')]);
      const alpha = sql("SELECT CONCAT(t.vendor, '|', l.location, '|', t.alternate_title) FROM title t JOIN location_title lt USING (title_id) JOIN location l USING (location_id) WHERE t.title = 'Vendor import test Alpha'");
      const beta = sql("SELECT l.location FROM title t JOIN location_title lt USING (title_id) JOIN location l USING (location_id) WHERE t.title = 'Vendor import test Beta'");
      ok('vendor import: an A–Z export (LibGuides style) adds databases with vendor, alternate title and the target of proxy links', /Import 2 row/.test(prev) && alpha === 'Alpha Corp|https://alpha.example.com/db|Alpha Plus' && beta === 'https://beta.example.com/', `${alpha} | ${beta}`);
      const marc = '<?xml version="1.0"?><collection xmlns="http://www.loc.gov/MARC21/slim"><record><datafield tag="245" ind1="0" ind2="0"><subfield code="a">Vendor import test Gamma :</subfield><subfield code="b">a MARC database</subfield></datafield>'
        + '<datafield tag="856" ind1="4" ind2="0"><subfield code="u">https://gamma.example.org/</subfield></datafield><datafield tag="520" ind1=" " ind2=" "><subfield code="a">Gamma covers everything.</subfield></datafield><datafield tag="710" ind1="2" ind2=" "><subfield code="a">Gamma Publishing</subfield></datafield></record></collection>';
      await vp.goto(B + '/control/records/import_export.php?tab=vendor');
      await vp.setInputFiles('#ie-file-vendor', { name: 'dbs.xml', mimeType: 'application/xml', buffer: Buffer.from(marc) });
      await Promise.all([vp.waitForLoadState('domcontentloaded'), vp.click('form:has(#ie-file-vendor) button[type=submit]')]);
      await Promise.all([vp.waitForLoadState('domcontentloaded'), vp.click('button:has-text("Import")')]);
      ok('vendor import: MARCXML records of databases', sql("SELECT CONCAT(t.title, '|', t.vendor) FROM title t WHERE t.title LIKE 'Vendor import test Gamma%'") === 'Vendor import test Gamma: a MARC database|Gamma Publishing');
      await vp.close();

      // ---- alerts: settings, failed sign-ins, the webhook; database link alerts
      setS('alerts.audit_to', 'alerts@library.edu'); setS('alerts.settings', true); setS('alerts.failed_threshold', 3); setS('alerts.webhook', `http://127.0.0.1:${MOCK2}/hook`);
      sql('DELETE FROM rate_limit'); mails.length = 0;
      await ap.goto(B + '/control/admin/study_tools.php');
      await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.click('button[name=save]')]);
      const setMail = await waitMail(/Settings, themes, plugins and upgrades/);
      for (let i = 0; i < 3; i++) await failLogin(anon, 'nobody' + i + '@library.edu');
      const failMail = await waitMail(/Many failed sign-ins/);
      await sleep(500);
      const hook = fs.existsSync(hookLog) ? fs.readFileSync(hookLog, 'utf8') : '';
      ok('alerts: settings changes and failed sign-ins are emailed and posted to the webhook', /To:[^\n]*alerts@library\.edu/i.test(setMail) && /failed or blocked sign-ins/.test(failMail.replace(/=\r?\n/g, '')) && /"text":"\[[^\]]*\] \*Settings/.test(hook), hook.slice(0, 200));
      sql('DELETE FROM login_attempt');
      // a broken database link: reported once, then "working again"
      const rid = sql("SELECT title_id FROM title WHERE title = 'Vendor import test Alpha'");
      const h = crypto.createHash('sha1').update('https://alpha.example.com/db').digest('hex');
      sql(`INSERT INTO link_check (url_hash, url, status, result, message, fail_count, first_failed_at, checked_at) VALUES ('${h}', 'https://alpha.example.com/db', 404, 'broken', 'Not Found', 2, NOW(), NOW()) ON DUPLICATE KEY UPDATE status = 404, result = 'broken', fail_count = 2, alerted_at = NULL`);
      sql(`INSERT IGNORE INTO link_check_source (url_hash, source_type, source_id, detail) VALUES ('${h}', 'record', ${rid}, 'URL')`);
      mails.length = 0; sql('DELETE FROM rate_limit');
      // run asynchronously: the test's mail server must be able to answer meanwhile
      const helperAsync = args => new Promise((res, rej) => require('child_process').execFile(PREFIX[0], [...PREFIX.slice(1), HELPER, ROOT, ...args], { encoding: 'utf8' }, (err, out) => err ? rej(err) : res(out.trim())));
      const first = await helperAsync(['link-alerts']), again = await helperAsync(['link-alerts']);
      const linkMail = await waitMail(/Database links: 1 broken/);
      sql(`UPDATE link_check SET result = 'ok', status = 200, fail_count = 0 WHERE url_hash = '${h}'`);
      const fixedRun = await helperAsync(['link-alerts']);
      await ap.goto(B + '/control/admin/alerts.php');
      ok('alerts: a broken database link is reported once, and again when it works', first === '1 0' && again === '0 0' && fixedRun === '0 1' && /Broken: Vendor import test Alpha/.test(linkMail.replace(/=\r?\n/g, '')), `${first}/${again}/${fixedRun}`);
      sql(`DELETE FROM link_check_source WHERE url_hash = '${h}'`); sql(`DELETE FROM link_check WHERE url_hash = '${h}'`);
      sql("DELETE l, lt FROM location l JOIN location_title lt USING (location_id) JOIN title t ON t.title_id = lt.title_id WHERE t.title LIKE 'Vendor import test %'"); sql("DELETE FROM title WHERE title LIKE 'Vendor import test %'");
      sql("DELETE FROM sp_setting WHERE setting_key LIKE 'alerts.%'");

      // ---- single sign-on groups → permissions
      sql("DELETE FROM sp_sso_group"); sql("DELETE FROM staff WHERE email IN ('sso.new@library.edu', 'sso.none@library.edu')"); sql('DELETE FROM login_attempt');
      await ap.goto(B + '/control/admin/sso_roles.php');
      await ap.fill('#sso-g-new', 'Library-Staff'); await ap.check('#sso-new-talkback'); await ap.check('#sso-new-faq');
      await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.click('button:has-text("Add the mapping")')]);
      await ap.fill('#sso-g-new', 'library-admins'); await ap.check('#sso-new-records');
      await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.click('button:has-text("Add the mapping")')]);
      await ap.fill('#sso-try-g', 'LIBRARY-STAFF\nsomething-else');
      await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.click('button:has-text("Show the permissions")')]);
      const tryIt = await ap.textContent('.sp-sso-result');
      const noProv = helper(['sso-groups', 'sso.new@library.edu', 'library-staff']);
      setS('sso.provision', true);
      const prov = helper(['sso-groups', 'sso.new@library.edu', 'library-staff', 'Nia', 'New']);
      const add = helper(['sso-groups', STAFF[0], 'library-admins']);
      const staffBefore = sql(`SELECT ptags FROM staff WHERE email = '${STAFF[0]}'`);
      setS('sso.sync', 'exact');
      const exact = helper(['sso-groups', STAFF[0], 'library-staff']);
      setS('sso.require_group', true);
      const none = helper(['sso-groups', STAFF[0], 'students']);
      const newName = sql("SELECT CONCAT(fname, ' ', lname, '|', active) FROM staff WHERE email = 'sso.new@library.edu'");
      const ssoAudit = +sql("SELECT COUNT(*) FROM audit_log WHERE action IN ('sso.provision', 'sso.roles') AND created_at > NOW() - INTERVAL 5 MINUTE");
      ok('single sign-on roles: groups map to permissions (add or exact), accounts created, others refused', /talkback, faq/.test(tryIt) && noProv === 'refused\t(no account)'
        && prov === 'signed-in\ttalkback|faq' && newName === 'Nia New|1' && /records/.test(add) && exact === 'signed-in\tfaq|talkback' && /^refused/.test(none) && ssoAudit >= 2,
        JSON.stringify([tryIt, noProv, prov, add, staffBefore, exact, none, newName, ssoAudit]));
      sql(`UPDATE staff SET ptags = '${staffBefore.replace(/'/g, "''")}' WHERE email = '${STAFF[0]}'`);
      sql("DELETE FROM sp_sso_group"); sql("DELETE FROM staff WHERE email = 'sso.new@library.edu'"); sql("DELETE FROM sp_setting WHERE setting_key LIKE 'sso.%'");
      await ap.close();

      // ---- sign-in page protection
      sql('DELETE FROM login_attempt'); sql('DELETE FROM rate_limit');
      const lctx = await browser.newContext(); watch(lctx);
      const lp = await lctx.newPage();
      await lp.goto(B + '/control/login.php');
      await lp.fill('input[name=username]', ADMIN[0]); await lp.fill('input[name=password]', ADMIN[1]);
      await lp.evaluate(() => { document.querySelector('input[name=sp_website]').value = 'http://spam.example'; });
      await Promise.all([lp.waitForLoadState('domcontentloaded'), lp.click('form[action="login.php"] button[type=submit]')]);
      const trapped = /login\.php/.test(lp.url()) && /could not be checked/.test(await lp.textContent('body'));
      for (let i = 0; i < 3; i++) await failLogin(lctx, 'nobody@library.edu');
      await lp.goto(B + '/control/login.php');
      const powField = await lp.locator('form[action="login.php"] input[name=sp_fg_pow]').count();
      const csrfTok = await lp.getAttribute('input[name=sp_login_csrf]', 'value');
      const noPow = await (await lctx.request.post(B + '/control/login.php', { form: { username: ADMIN[0], password: ADMIN[1], thecount: '1', sp_login_csrf: csrfTok } })).text();
      await lp.goto(B + '/control/login.php');
      await lp.fill('input[name=username]', ADMIN[0]); await lp.fill('input[name=password]', ADMIN[1]);
      await lp.click('form[action="login.php"] button[type=submit]');
      await lp.waitForURL(u => !/login\.php/.test(u.toString()), { timeout: 15000 }).catch(() => {});
      ok('sign-in protection: hidden field refused; after 3 failures a robot check, which a browser passes', trapped && powField === 1 && /needs JavaScript/.test(noPow) && !/login\.php/.test(lp.url()), `${trapped} ${powField} ${lp.url()}`);
      await lctx.close();
      sql('DELETE FROM login_attempt'); sql('DELETE FROM rate_limit');
      setS('signin.per_hour', 5);
      const codes = [];
      for (let i = 0; i < 6; i++) codes.push(/Too many sign-in attempts from your network/.test(await failLogin(anon, 'x' + i + '@library.edu')));
      ok('sign-in protection: attempts per address per hour', codes.slice(0, 5).every(c => !c) && codes[5] === true, JSON.stringify(codes));
      sql("DELETE FROM sp_setting WHERE setting_key LIKE 'signin.%'"); sql('DELETE FROM login_attempt'); sql('DELETE FROM rate_limit');
    } finally {
      mock2.kill();
    }

    // OAI-PMH: published guides only, no PHP errors
    const pub = sql("SELECT subject_id, subject FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1").split('\t');
    const hid = sql("SELECT subject_id, subject FROM subject WHERE active = 0 ORDER BY subject_id LIMIT 1").split('\t');
    const g = async id => (await anon.request.get(`${B}/oai/oai.php?verb=GetRecord&identifier=${id}`)).text();
    const gp = await g(pub[0]), gh = hid[0] ? await g(hid[0]) : '', gm = await g(99999), lr = await (await anon.request.get(B + '/oai/oai.php?verb=ListRecords')).text();
    ok('OAI: unpublished guides hidden', gp.includes(pub[1]) && (!hid[1] || (!gh.includes(hid[1]) && !lr.includes(hid[1]))), `published "${pub[1]}" shown; unpublished "${hid[1] || '-'}" hidden`);
    ok('OAI: no PHP errors or server paths', ![gp, gh, gm, lr].some(t => /Warning|Notice|Fatal error|\/var\/www|Stack trace/.test(t)), '4 responses');

    // TalkBack in a browser (4.8.6: the built-in check runs in the page); mail: From is the site, Reply-To the visitor
    sql('DELETE FROM rate_limit'); sql('DELETE FROM sp_form_event');
    const tbq = 'Security test ' + Date.now();
    const tp = await anon.newPage();
    await tp.goto(B + '/subjects/talkback.php');
    await tp.fill('#tb_comment', tbq); await tp.fill('#tb_email', 'visitor@example.org');
    await sleep(4500);
    await Promise.all([tp.waitForLoadState('domcontentloaded'), tp.click('button[name=submit_comment]')]);
    ok('form security: TalkBack sent from a browser passes the built-in check', /Thank you for your feedback/.test(await tp.textContent('body')) && sql(`SELECT display FROM talkback WHERE question = '${tbq}'`) === 'No');
    await tp.close();
    const tm = await waitMail(/Reply-To:.*visitor@example\.org/i, 5000) || mails.find(m => /talkback|comment/i.test(m)) || '';
    const from = (tm.match(/^From: (.*)$/mi) || [, ''])[1];
    ok('TalkBack mail sender', tm && !/visitor@example\.org/.test(from), `From: ${from || '(no mail)'}`);

    // form security (4.8.6): what scripts send without the page is refused or held
    const tbCount = () => +sql('SELECT COUNT(*) FROM talkback');
    const fgToken = async page => { const h = await (await anon.request.get(B + '/subjects/' + page)).text(); return (h.match(/name="sp_fg" value="([^"]+)"/) || [, ''])[1]; };
    const powOf = (nonce, bits = 14) => { for (let c = 0; ; c++) { const h = crypto.createHash('sha256').update(nonce + ':' + c).digest(); if ((h.readUInt32BE(0) >>> (32 - bits)) === 0) return String(c); } };
    const tbPost = form => anon.request.post(B + '/subjects/talkback.php', { form: { submit_comment: '', ...form } });
    let tb0 = tbCount();
    await tbPost({ the_suggestion: 'no token ' + Date.now() });
    ok('form security: a post without the form token is refused', tbCount() === tb0 && /token/.test(sql("SELECT reason FROM sp_form_event ORDER BY event_id DESC LIMIT 1")));
    let t = await fgToken('talkback.php');
    await tbPost({ the_suggestion: 'too fast', sp_fg: t, sp_fg_pow: powOf(t.split('.')[2]) });
    ok('form security: a form sent within seconds is refused', tbCount() === tb0 && sql("SELECT reason FROM sp_form_event ORDER BY event_id DESC LIMIT 1") === 'too_fast');
    t = await fgToken('talkback.php'); await sleep(4300);
    await tbPost({ the_suggestion: 'trap', sp_fg: t, sp_fg_pow: powOf(t.split('.')[2]), sp_website: 'https://spam.example' });
    ok('form security: a filled trap field is refused', tbCount() === tb0 && sql("SELECT reason FROM sp_form_event ORDER BY event_id DESC LIMIT 1") === 'trap');
    t = await fgToken('talkback.php'); await sleep(4300);
    const forged = t.replace(/\.[0-9a-f]{32}$/, '.' + '0'.repeat(32));
    await tbPost({ the_suggestion: 'forged', sp_fg: forged, sp_fg_pow: powOf(t.split('.')[2]) });
    await tbPost({ the_suggestion: 'bad answer', sp_fg: t, sp_fg_pow: '1' });
    ok('form security: a forged token or a wrong check answer is refused', tbCount() === tb0, sql("SELECT GROUP_CONCAT(reason) FROM (SELECT reason FROM sp_form_event ORDER BY event_id DESC LIMIT 2) x"));
    sql('DELETE FROM rate_limit');
    t = await fgToken('talkback.php'); await sleep(4300);
    const good = { the_suggestion: 'replay ' + Date.now(), sp_fg: t, sp_fg_pow: powOf(t.split('.')[2]) };
    await tbPost(good); await tbPost(good);
    ok('form security: a form token works once', tbCount() === tb0 + 1 && sql("SELECT reason FROM sp_form_event ORDER BY event_id DESC LIMIT 1") === 'reused');
    const m0 = mails.length;
    t = await fgToken('talkback.php'); await sleep(4300);
    const spamQ = 'cheap pills http://a.example http://b.example http://c.example ' + Date.now();
    await tbPost({ the_suggestion: spamQ, sp_fg: t, sp_fg_pow: powOf(t.split('.')[2]) });
    await sleep(1500);
    ok('form security: a doubtful question is held, not mailed', sql(`SELECT display FROM talkback WHERE question LIKE 'cheap pills%${spamQ.slice(-13)}'`) === 'Spam' && !mails.slice(m0).some(m => /cheap pills/.test(m)));
    for (let i = 0; i < 6; i++) { t = await fgToken('talkback.php'); await tbPost({ the_suggestion: 'flood', sp_fg: t, sp_fg_pow: powOf(t.split('.')[2]) }); }
    ok('form security: refused attempts are counted', +sql("SELECT COUNT(*) FROM sp_form_event WHERE form = 'talkback'") >= 6);
    const sv = await admin.newPage();
    await sv.goto(B + '/control/talkback/index.php');
    const spamLink = await sv.locator('a[href="index.php?filter=spam"]').count();
    const listed = (await sv.textContent('body')).includes(spamQ.slice(-13));
    await sv.goto(B + '/control/talkback/index.php?filter=spam');
    const id = sql(`SELECT talkback_id FROM talkback WHERE display = 'Spam' ORDER BY talkback_id DESC LIMIT 1`);
    await sv.check(`#tb-${id}`);
    await Promise.all([sv.waitForLoadState('domcontentloaded'), sv.click('button[name=spam_action][value=approve]')]);
    ok('form security: staff see held questions apart and can approve them', spamLink === 1 && !listed && sql(`SELECT display FROM talkback WHERE talkback_id = ${id}`) === 'No');
    // the e-resource request form: too fast is refused
    const rq = await anon.newPage();
    await rq.goto(B + '/subjects/request.php');
    await rq.fill('#r_title', 'Quick DB'); await rq.fill('#r_name', 'Bot'); await rq.fill('#r_email', 'bot@example.org');
    await Promise.all([rq.waitForLoadState('domcontentloaded'), rq.click('form.sp-request-form button[type=submit]')]);
    ok('form security: e-resource request sent within seconds is refused', /very quick/.test(await rq.textContent('main')));
    await rq.close();
    // Admin → Form Security: the secret key is stored encrypted; the service's host is allowed only when a form uses it
    await sv.goto(B + '/control/admin/form_security.php');
    await sv.selectOption('#f-forms-captcha_service', 'turnstile');
    await sv.fill('#f-forms-captcha_site_key', '1x00000000000000000000AA');
    await sv.fill('#f-captcha-secret', 'test-secret-value-123');
    await sv.selectOption('#f-forms-talkback-challenge', 'turnstile');
    await Promise.all([sv.waitForLoadState('domcontentloaded'), sv.click('button[name=save]')]);
    const stored = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'forms.captcha_secret'");
    const tbHead = await anon.request.get(B + '/subjects/talkback.php');
    const cspT = tbHead.headers()['content-security-policy'] || '';
    const tbHtml = await tbHead.text();
    ok('form security: secret key stored encrypted', /saved/i.test(await sv.textContent('body')) && /^"e1:/.test(stored) && !stored.includes('test-secret-value'));
    ok('form security: the chosen service is loaded and allowed by the CSP', /challenges\.cloudflare\.com/.test(cspT) && /class="cf-turnstile"/.test(tbHtml));
    t = (tbHtml.match(/name="sp_fg" value="([^"]+)"/) || [, ''])[1]; await sleep(4300); tb0 = tbCount();
    sql('DELETE FROM rate_limit');
    await tbPost({ the_suggestion: 'no captcha answer', sp_fg: t });
    ok('form security: a missing service answer is refused (fails closed)', tbCount() === tb0 && sql("SELECT reason FROM sp_form_event ORDER BY event_id DESC LIMIT 1") === 'challenge');
    sql("DELETE FROM sp_setting WHERE setting_key LIKE 'forms.%'"); sql('DELETE FROM rate_limit');
    const cspAfter = (await anon.request.get(B + '/subjects/talkback.php')).headers()['content-security-policy'] || '';
    ok('form security: no outside host in the CSP when no form uses a service', !/cloudflare|hcaptcha|recaptcha/.test(cspAfter));
    await sv.close();

    // usage recording switch, then the beacon rate limit
    const UA = { 'User-Agent': 'Mozilla/5.0 (X11; Linux x86_64) Chrome/140 Safari/537.36' };
    config({ stats_record_usage: false });
    let before = +sql('SELECT COUNT(*) FROM stats');
    for (let i = 0; i < 5; i++) await anon.request.get(`${B}/subjects/track.php?page_title=sec-off${i}&event_type=view`, { headers: UA });
    const offAdded = +sql('SELECT COUNT(*) FROM stats') - before;
    ok('usage recording can be switched off', offAdded === 0, `${offAdded} rows added with $stats_record_usage = FALSE: ` + sql("SELECT page_title FROM stats ORDER BY stats_id DESC LIMIT 3").replace(/\n/g, ', '));
    config({ stats_record_usage: true });
    before = +sql('SELECT COUNT(*) FROM stats');
    // 260: the limit (120 a minute) counts in fixed minutes, so hits that straddle a minute boundary split in two;
    // over at most two minutes, at most 240 can be recorded
    for (let i = 0; i < 260; i++) await anon.request.get(`${B}/subjects/track.php?page_title=sec${i}&event_type=view`, { headers: UA });
    const added = +sql('SELECT COUNT(*) FROM stats') - before;
    ok('usage beacon rate limit', added > 0 && added <= 240, `${added} of 260 rapid hits recorded`);
    sql("DELETE FROM stats WHERE page_title LIKE 'sec%'");

    // removed and guarded entry points
    ok('old forgotpassword.php is gone', (await anon.request.get(B + '/control/forgotpassword.php')).status() === 404);
    ok('update.php changes nothing on an up-to-date site', /Already Updated/i.test(await (await anon.request.get(B + '/control/update.php?step=1')).text()));

    // idle sign-out
    const idle = await signIn(browser, STAFF);
    const sid = (await idle.cookies(B)).find(c => /^(PHPSESSID|SP|SESS)/i.test(c.name) || c.httpOnly);
    helper(['age-session', sid.value, String(3 * 3600)]);
    const ip = await idle.newPage();
    await ip.goto(B + '/control/records/');
    ok('idle staff session is signed out', /login\.php/.test(ip.url()) && /without activity/i.test(await ip.textContent('body')), ip.url().replace(B, ''));
    await idle.close();

    // a password change elsewhere ends the account's other sessions (checked every 5 minutes)
    const elsewhere = await signIn(browser, STAFF);
    const osid = (await elsewhere.cookies(B)).find(c => /^(PHPSESSID|SP|SESS)/i.test(c.name) || c.httpOnly);
    const oldHash = sql(`SELECT password FROM staff WHERE email = '${STAFF[0]}'`);
    sql(`UPDATE staff SET password = CONCAT(password, 'x') WHERE email = '${STAFF[0]}'`);
    helper(['age-session', osid.value, '0', '1']);
    const op = await elsewhere.newPage();
    await op.goto(B + '/control/records/');
    ok('password changed elsewhere: other sessions are signed out', /login\.php/.test(op.url()) && /account changed/i.test(await op.textContent('body')), op.url().replace(B, ''));
    sql(`UPDATE staff SET password = '${oldHash.replace(/'/g, "''")}' WHERE email = '${STAFF[0]}'`);
    await elsewhere.close();

    // strict Content-Security-Policy
    const hdr = (await anon.request.get(B + '/subjects/')).headers()['content-security-policy'] || '';
    const scriptSrc = (hdr.match(/script-src[^;]*/) || [''])[0];
    ok('CSP: script-src has a nonce and no unsafe-inline', /'nonce-[A-Za-z0-9+/=_-]{16,}'/.test(scriptSrc) && !/unsafe-inline/.test(scriptSrc), scriptSrc.slice(0, 90));
    const guide = sql('SELECT shortform FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1');
    const pages = [[anon, '/subjects/'], [anon, '/subjects/databases.php'], [anon, '/subjects/faq.php'], [anon, '/subjects/talkback.php'], [anon, '/subjects/staff.php'],
      [anon, '/subjects/guide.php?subject=' + encodeURIComponent(guide)], [admin, '/control/'], [admin, '/control/guides/'], [admin, '/control/records/'],
      [admin, '/control/faq/'], [admin, '/control/talkback/'], [admin, '/control/admin/'], [admin, '/control/admin/health.php'], [staff, '/control/records/']];
    for (const [ctx, p] of pages) { const pg = await ctx.newPage(); await pg.goto(B + p, { waitUntil: 'networkidle' }).catch(() => {}); await pg.close(); }
    ok('CSP: no violations on ' + pages.length + ' public and staff pages', csp.length === 0, csp.slice(0, 3).join(' | '));

    // $sp_csp = 'strict-styles': public pages of every theme with <style> blocks under the nonce
    config({ sp_csp: 'strict-styles' });
    const st = (await anon.request.get(B + '/subjects/')).headers()['content-security-policy'] || '';
    ok('CSP strict-styles: style-src has a nonce, style attributes stay allowed', /style-src 'self' 'nonce-[^']+'/.test(st) && /style-src-attr 'unsafe-inline'/.test(st) && !/style-src [^;]*unsafe-inline/.test(st), (st.match(/style-src[^;]*;[^;]*/) || [''])[0].slice(0, 120));
    const savedT = sql("SELECT setting_value FROM sp_setting WHERE setting_key = 'theme.active'");
    const csp2 = [];
    for (const t of ['mosaic', 'atlas', 'ledger', 'commons', 'verdigris', 'jgu', 'splux']) {
      sql(`UPDATE sp_setting SET setting_value = '"${t}"' WHERE setting_key = 'theme.active'`);
      for (const u of ['/subjects/', '/subjects/databases.php', '/subjects/guide.php?subject=' + encodeURIComponent(guide), '/subjects/search.php?searchterm=research', '/subjects/faq.php']) {
        const pg = await anon.newPage(); const v = []; pg.on('console', m => { if (/Content.Security.Policy/i.test(m.text())) v.push(m.text().slice(0, 140)); });
        await pg.goto(B + u, { waitUntil: 'networkidle' }).catch(() => {}); await pg.close();
        if (v.length) csp2.push(`${t} ${u}: ${v[0]}`);
      }
    }
    sql(`UPDATE sp_setting SET setting_value = '${savedT.replace(/'/g, "''")}' WHERE setting_key = 'theme.active'`);
    // staff pages (4.8.5): <style> blocks carry the nonce; the Report-Only style rule lists any that would be refused
    {
      const sa = await signIn(browser, ADMIN); const rep = [];
      for (const u of ['/control/', '/control/admin/user.php', '/control/admin/guide_collections.php', '/control/admin/health.php', '/control/admin/audit_log.php',
        '/control/admin/database_updates.php', '/control/records/', '/control/records/import_export.php', '/control/two-factor.php', '/control/admin/access.php']) {
        const pg = await sa.newPage(); pg.on('console', m => { if (/Report Only/i.test(m.text()) && /style/i.test(m.text())) rep.push(u + ': ' + m.text().slice(0, 120)); });
        await pg.goto(B + u, { waitUntil: 'networkidle' }).catch(() => {}); await pg.close();
      }
      const hdr = (await sa.request.get(B + '/control/')).headers()['content-security-policy-report-only'] || '';
      ok('CSP strict-styles: staff pages report-only for <style>, none refused on 10 pages', /style-src 'self' 'nonce-/.test(hdr) && rep.length === 0, rep.slice(0, 2).join(' | ') || 'no reports');
      await sa.close();
    }
    config({ sp_csp: 'strict' });
    ok('CSP strict-styles: no violations on public pages of seven themes', csp2.length === 0, csp2.slice(0, 2).join(' | '));

    // staff HTML cleaning (setting on)
    const dirty = '<p onclick="x()">Hi <a href="javascript:alert(1)">a</a></p><script>alert(1)</script><iframe src="https://www.youtube.com/embed/x"></iframe><iframe src="https://evil.example/"></iframe><table><tr><td>t</td></tr></table>';
    const asStaff = helper(['sanitize', '0'], dirty), asAdmin = helper(['sanitize', '1'], dirty);
    ok('staff HTML: scripts, handlers and unknown iframes removed for non-admins', !/script|onclick|javascript:|evil\.example/.test(asStaff) && /youtube\.com\/embed/.test(asStaff) && /<table>/.test(asStaff), asStaff.slice(0, 100));
    ok('staff HTML: administrators keep their HTML', asAdmin === dirty);
    const adminAll = helper(['sanitize', '1', 'all'], dirty), rawAll = helper(['sanitize', '1', 'all', '1'], dirty), rawStaff = helper(['sanitize', '0', 'true', '1'], dirty);
    ok("staff HTML 'all': administrators cleaned too, the raw_html permission keeps HTML", !/script|onclick/.test(adminAll) && rawAll === dirty && rawStaff === dirty, adminAll.slice(0, 60));

    // two-factor sign-in after single sign-on (4.8.5)
    {
      const em = 'e2e.staff@library.edu';
      const before = sql(`SELECT totp_enabled FROM staff WHERE email = '${em}'`);
      sql(`UPDATE staff SET totp_enabled = 1 WHERE email = '${em}'`);
      const withCode = helper(['sso', em]), trusted = helper(['sso', em, '1']);
      sql(`UPDATE staff SET totp_enabled = 0 WHERE email = '${em}'`);
      const without = helper(['sso', em]);
      sql(`UPDATE staff SET totp_enabled = ${+before || 0} WHERE email = '${em}'`);
      ok('two-factor: asked after single sign-on too (unless the provider is trusted)', withCode === 'pending' && trusted === 'signed-in' && without === 'signed-in', `${withCode} / trusted ${trusted} / off ${without}`);
    }

    // suggestions as you type without jQuery (4.8.5): ARIA combobox, keyboard, opens the guide
    {
      const gname = sql('SELECT subject FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1');
      const sp = await anon.newPage(); const errs = []; sp.on('pageerror', x => errs.push(String(x)));
      await sp.goto(B + '/subjects/noguide.php', { waitUntil: 'networkidle' });
      const box = sp.locator('input[data-sp-suggest]').first();
      await box.fill(gname.slice(0, 4));
      const opt = sp.locator('[role="listbox"] [role="option"]').first();
      let shown = false; try { await opt.waitFor({ timeout: 4000 }); shown = true; } catch (x) { shown = false; }
      const expanded = await box.getAttribute('aria-expanded');
      if (shown) { await box.press('ArrowDown'); await Promise.all([sp.waitForNavigation({ timeout: 5000 }).catch(() => {}), box.press('Enter')]); }
      ok('suggestions: listbox appears, keyboard opens the guide, no jQuery', shown && expanded === 'true' && /guide\.php|subject=/.test(sp.url()) && errs.length === 0, `${shown ? 'shown' : 'none'} → ${sp.url().replace(B, '')}${errs[0] ? ' ' + errs[0] : ''}`);
      await sp.close();
    }

    // guide collections (4.8.5): drafts hidden, text escaped everywhere, admin changes need the token
    {
      const hasColl = sql("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'collection' AND column_name = 'published'") === '1';
      if (hasColl) {
        sql("DELETE FROM collection WHERE shortform IN ('sec-pub', 'sec-draft')");
        sql(`INSERT INTO collection (title, description, shortform, published, featured, sort) VALUES ('Sec <img src=x onerror=alert(1)> pub', 'D <script>alert(2)</script>', 'sec-pub', 1, 1, 90), ('Sec draft', 'x', 'sec-draft', 0, 0, 91)`);
        const gid = sql('SELECT subject_id FROM subject WHERE active = 1 ORDER BY subject_id LIMIT 1');
        sql(`INSERT INTO collection_subject (collection_id, subject_id, sort) SELECT collection_id, ${+gid}, 1 FROM collection WHERE shortform = 'sec-pub'`);
        const pages = ['/subjects/collection.php', '/subjects/collection.php?d=sec-pub', '/subjects/search.php?searchterm=Sec', '/subjects/'];
        const raw = [];
        for (const u of pages) { const t = await (await anon.request.get(B + u)).text(); if (/<img src=x onerror|<script>alert\(2\)/.test(t)) raw.push(u); }
        ok('collections: titles and descriptions are escaped on 4 pages', raw.length === 0, raw.join(', ') || 'escaped');
        const dr = await anon.request.get(B + '/subjects/collection.php?d=sec-draft');
        const listed = /sec-draft/.test(await (await anon.request.get(B + '/subjects/collection.php')).text());
        ok('collections: a draft is not shown to visitors', dr.status() === 404 && !listed, `HTTP ${dr.status()}, listed: ${listed}`);
        const cid = sql("SELECT collection_id FROM collection WHERE shortform = 'sec-pub'");
        const adm = await signIn(browser, ADMIN);
        const noTok = await adm.request.post(B + '/control/admin/guide_collections.php?id=' + cid, { form: { do: 'delete' }, headers: { Origin: B, Referer: B + '/control/' } });
        const still = sql("SELECT COUNT(*) FROM collection WHERE shortform = 'sec-pub'");
        ok('collections: admin change without the CSRF token refused', noTok.status() === 403 && still === '1', `HTTP ${noTok.status()}`);
        const ap = await adm.newPage(); await ap.goto(B + '/control/admin/guide_collections.php?id=' + cid);
        await ap.setInputFiles('#gc-cover', { name: 'cover.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('<?php echo "x"; ?>') });
        await ap.click('form[enctype] button[type=submit]');
        const coverRow = sql("SELECT cover FROM collection WHERE shortform = 'sec-pub'");
        const left = fs.existsSync(path.join(ROOT, 'assets/images/collections')) ? fs.readdirSync(path.join(ROOT, 'assets/images/collections')).filter(f => !/^\d+\.(jpg|png|webp)$/.test(f)) : [];
        ok('collections: a cover that is not an image is refused', coverRow === '' && left.length === 0 && /JPEG, PNG or WebP/.test(await ap.textContent('body')), `cover="${coverRow}"`);
        await adm.close();
        sql("DELETE cs FROM collection_subject cs JOIN collection c ON c.collection_id = cs.collection_id WHERE c.shortform IN ('sec-pub', 'sec-draft')");
        sql("DELETE FROM collection WHERE shortform IN ('sec-pub', 'sec-draft')");
      }
    }

    // utf8mb4
    const cs = helper(['charset']).split('\n');
    ok('database: every text column is utf8mb4_unicode_ci', cs[0] === '0', `${cs[0]} other columns`);
    ok('database: emoji are stored', cs[1] === 'emoji ok', cs[1]);

    // two-factor sign-in (records-only staff account): set up, sign in with a code, then with a recovery code
    {
      const totp = (secret, step) => {
        const alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = '';
        for (const ch of secret.replace(/\s+/g, '')) bits += alpha.indexOf(ch).toString(2).padStart(5, '0');
        const key = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)));
        const msg = Buffer.alloc(8); msg.writeUInt32BE(Math.floor(step / 2 ** 32), 0); msg.writeUInt32BE(step >>> 0, 4);
        const h = crypto.createHmac('sha1', key).update(msg).digest(); const o = h[19] & 15;
        return String(((h[o] & 127) << 24 | h[o + 1] << 16 | h[o + 2] << 8 | h[o + 3]) % 1e6).padStart(6, '0');
      };
      const tf = await signIn(browser, STAFF); const tp = await tf.newPage();
      await tp.goto(B + '/control/two-factor.php');
      const secret = (await tp.textContent('.sp-totp-key')).trim();
      const qrDrawn = await tp.locator('.sp-totp-qr img').count();
      const step = Math.floor(Date.now() / 30000);
      await tp.fill('#tf-confirm', totp(secret, step));
      await Promise.all([tp.waitForLoadState('domcontentloaded'), tp.click('button:has-text("Switch on")')]);
      const codes = await tp.locator('.sp-recovery__codes code').allTextContents();
      ok('two-factor: set up with an authenticator code, QR drawn, 10 recovery codes', codes.length === 10 && qrDrawn === 1, `${codes.length} codes`);
      ok('two-factor: only the encrypted secret is stored', !sql(`SELECT totp_secret FROM staff WHERE email = '${STAFF[0]}'`).includes(secret.replace(/\s+/g, '')));
      await tf.close();
      // sign in again: password, then a code
      const c2 = await browser.newContext(); const p2 = await c2.newPage();
      await p2.goto(B + '/control/login.php'); await p2.fill('input[name=username]', STAFF[0]); await p2.fill('input[name=password]', STAFF[1]);
      await Promise.all([p2.waitForLoadState('domcontentloaded'), p2.click('form[action="login.php"] button[type=submit]')]);
      const asked = await p2.locator('#sp_totp').count();
      const blocked = (await c2.request.get(B + '/control/records/', { maxRedirects: 0 })).status();
      await p2.fill('#sp_totp', '000000'); await Promise.all([p2.waitForLoadState('domcontentloaded'), p2.click('button:has-text("Verify")')]);
      const wrong = /did not work/.test(await p2.textContent('body'));
      await p2.fill('#sp_totp', totp(secret, step + 1)); await Promise.all([p2.waitForLoadState('domcontentloaded'), p2.click('button:has-text("Verify")')]);
      ok('two-factor: password alone does not sign in; a wrong code is refused; the right code signs in', asked === 1 && blocked === 302 && wrong && !/login\.php/.test(p2.url()), `asked ${asked}, staff page before the code ${blocked}, after: ${p2.url().replace(B, '')}`);
      await c2.close();
      const c3 = await browser.newContext(); const p3 = await c3.newPage();
      await p3.goto(B + '/control/login.php'); await p3.fill('input[name=username]', STAFF[0]); await p3.fill('input[name=password]', STAFF[1]);
      await Promise.all([p3.waitForLoadState('domcontentloaded'), p3.click('form[action="login.php"] button[type=submit]')]);
      await p3.fill('#sp_totp', codes[0]); await Promise.all([p3.waitForLoadState('domcontentloaded'), p3.click('button:has-text("Verify")')]);
      const rcOk = !/login\.php/.test(p3.url());
      await c3.close();
      const c4 = await browser.newContext(); const p4 = await c4.newPage();
      await p4.goto(B + '/control/login.php'); await p4.fill('input[name=username]', STAFF[0]); await p4.fill('input[name=password]', STAFF[1]);
      await Promise.all([p4.waitForLoadState('domcontentloaded'), p4.click('form[action="login.php"] button[type=submit]')]);
      await p4.fill('#sp_totp', codes[0]); await Promise.all([p4.waitForLoadState('domcontentloaded'), p4.click('button:has-text("Verify")')]);
      ok('two-factor: a recovery code works once', rcOk && /login\.php/.test(p4.url()));
      await c4.close();
      // an administrator switches it off again (lost phone)
      const ap = await admin.newPage(); const sidStaff = sql(`SELECT staff_id FROM staff WHERE email = '${STAFF[0]}'`);
      await ap.goto(B + '/control/admin/user.php?staff_id=' + sidStaff);
      ap.on('dialog', d => d.accept());
      await Promise.all([ap.waitForLoadState('domcontentloaded'), ap.click('button[name=sp_reset_2fa]')]);
      ok('two-factor: an administrator can switch it off for someone', sql(`SELECT totp_enabled FROM staff WHERE email = '${STAFF[0]}'`) === '0');
      await ap.close();
      sql('DELETE FROM rate_limit');
    }

    // self-service password reset (records-only staff account; run last, it changes the password)
    sql('DELETE FROM sp_password_reset'); sql('DELETE FROM rate_limit');
    const rp = await anon.newPage();
    await rp.goto(B + '/control/login.php');
    ok('password reset: link on the sign-in page', await rp.locator('a[href="password-reset.php"]').count() === 1);
    const ask = async email => { await rp.goto(B + '/control/password-reset.php'); await rp.fill('#email', email); await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button[type=submit]')]); return (await rp.textContent('main')).replace(/\s+/g, ''); };
    const n0 = mails.length;
    const a1 = await ask('nobody@example.org'); await sleep(1500);
    const a2 = await ask(STAFF[0]);
    ok('password reset: same answer for every address, no mail for unknown ones', a1 === a2 && !mails.slice(n0).some(m => /nobody@example\.org/.test(m)));
    const rm = (await waitMail(/password-reset\.php\?token=/)).replace(/=\r?\n/g, '').replace(/=3D/g, '=');
    const link = (rm.match(/https?:\/\/[^\s"'<>]+password-reset\.php\?token=[0-9a-f]{64}/) || [])[0];
    ok('password reset: single-use link mailed', !!link);
    if (link) {
      const token = link.split('token=')[1];
      ok('password reset: only a hash of the link is stored', sql('SELECT token_hash FROM sp_password_reset') === crypto.createHash('sha256').update(token).digest('hex'));
      const NEW = 'Sec-Test-Pass-' + Date.now();
      await rp.goto(link); await rp.fill('#password', NEW); await rp.fill('#password_confirm', NEW);
      await Promise.all([rp.waitForLoadState('domcontentloaded'), rp.click('button[type=submit]')]);
      ok('password reset: new password set', /has been changed/.test(await rp.textContent('main')));
      await rp.goto(link);
      ok('password reset: link works once', /not valid any more/.test(await rp.textContent('main')));
      const again = await signIn(browser, [STAFF[0], NEW]).then(c => c.close().then(() => true), () => false);
      ok('password reset: sign-in with the new password', again);
    }
    ok('password reset: audit log', /password\.reset_request/.test(sql("SELECT action FROM audit_log WHERE action LIKE 'password.reset%'")));
  } finally {
    await browser.close();
    helper(['config-restore']);
    smtp.close();
  }
  const failed = results.filter(r => !r[1]);
  console.log(`\n${results.length - failed.length} passed, ${failed.length} failed`);
  process.exit(failed.length ? 1 : 0);
})().catch(e => { console.error('ERROR', e); try { helper(['config-restore']); } catch (x) {} process.exit(1); });
