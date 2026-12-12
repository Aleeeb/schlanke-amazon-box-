// Tierhilfe – Test im Browser (Playwright) gegen eine Test-WordPress-Seite unter http://localhost:8099. Siehe LIESMICH.md.
const { chromium } = require('playwright');
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1366, height: 900 } }); const p = await ctx.newPage();
  const fehler = []; p.on('pageerror', e => fehler.push(String(e))); p.on('console', m => { if (m.type() === 'error') fehler.push(m.text()); });
  await p.goto('http://localhost:8099/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'passwort123'); await p.click('#wp-submit'); await p.waitForLoadState();
  await p.goto('http://localhost:8099/wp-admin/customize.php?th_lang=de_DE', { waitUntil: 'load' });
  await p.waitForFunction(() => window.wp && wp.customize && wp.customize.previewer && document.querySelector('#customize-preview iframe'));
  await p.waitForTimeout(3000);
  const r = {};
  r.abschnitte = await p.evaluate(() => wp.customize.panel('tierhilfe').sections().map(s => s.params.title));
  r.einstellungen = await p.evaluate(() => Object.keys(wp.customize.settings.settings).filter(k => k.startsWith('th_')).length);
  const frame = () => p.frames().find(f => f.url().includes('customize_changeset_uuid'));
  r.vorher = await frame().evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--th-leit').trim());
  await p.evaluate(() => wp.customize('th_farbe_leit').set('#aa3300'));
  await p.waitForTimeout(700);
  r.nachLive = await frame().evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--th-leit').trim());
  await p.evaluate(() => wp.customize('th_radius').set(4)); await p.waitForTimeout(500);
  r.radiusLive = await frame().evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--th-radius').trim());
  await p.evaluate(() => wp.customize('th_farbpaket').set('maulwurf_petrol')); await p.waitForTimeout(700);
  r.paketLeit = await p.evaluate(() => wp.customize('th_farbe_leit').get());
  r.paketLive = await frame().evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--th-leit').trim());
  r.exportJson = await p.evaluate(() => { const t = document.querySelector('.th-export-text'); try { return Object.keys(JSON.parse(t.value)); } catch (e) { return 'kaputt'; } });
  // Neu in beta.2: Hero-/Video-Felder, Schriftdatei, 5-MB-Hinweis (GROSS = Anhang-ID einer Videodatei über 5 MB).
  r.heroFelder = await p.evaluate(() => wp.customize.section('th_hero').controls().map(c => c.id));
  r.schriftFelder = await p.evaluate(() => wp.customize.section('th_schrift').controls().map(c => c.id));
  r.schriftAuswahl = await p.evaluate(() => [...wp.customize.control('th_schrift_text').container[0].querySelectorAll('option')].map(o => o.value));
  if (process.env.GROSS) {
    await p.evaluate((id) => wp.customize('th_hero_video').set(+id), process.env.GROSS); await p.waitForTimeout(2500);
    r.videoHinweis = await p.evaluate(() => { const n = wp.customize.control('th_hero_video').notifications('th_gross'); return n ? n.message : null; });
    await p.evaluate((id) => wp.customize('th_hero_video').set(+id), process.env.KLEIN || 0); await p.waitForTimeout(2500);
    r.hinweisNachKleinem = await p.evaluate(() => wp.customize.control('th_hero_video').notifications.has('th_gross'));
  }
  await p.evaluate(() => wp.customize.section('th_hero').expand()); await p.waitForTimeout(600);
  await p.screenshot({ path: process.argv[2] + '/customizer-hero.png' });
  await p.evaluate(() => wp.customize.section('th_farben').expand()); await p.waitForTimeout(600);
  await p.screenshot({ path: process.argv[2] + '/customizer.png' });
  r.fehler = fehler;
  console.log(JSON.stringify(r, null, 1)); await b.close();
})();
