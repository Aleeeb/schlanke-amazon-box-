// Browser-Test der Testseite: node browsertest.js <url> <screenshot-präfix>
const { chromium } = require('playwright');
(async () => {
  const url = process.argv[2], pre = process.argv[3] || 'shot';
  const b = await chromium.launch();
  const res = {};
  for (const vp of [{ w: 1280, h: 800, n: 'desktop' }, { w: 390, h: 844, n: 'handy' }]) {
    const p = await b.newPage({ viewport: { width: vp.w, height: vp.h } });
    const errors = [];
    p.on('pageerror', e => errors.push('JS: ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && !/youtube|openstreetmap|none\.mp4|net::ERR|Failed to load resource/i.test(m.text())) errors.push('Konsole: ' + m.text()); });
    // externe Adressen nicht laden (kein Netz nötig)
    await p.route(/^https?:\/\/(?!127\.0\.0\.1)/, r => r.abort());
    await p.goto(url, { waitUntil: 'load' });
    await p.waitForTimeout(200);
    const r = {};
    const bg = sel => p.evaluate(s => { const e = document.querySelector(s); return e ? getComputedStyle(e).backgroundImage : 'fehlt'; }, sel);
    r.jsOk = await p.evaluate(() => window.jsOk);
    r.jqOk = await p.evaluate(() => window.jqOk === true);
    r.migrate = await p.evaluate(() => !!(window.jQuery && jQuery.migrateVersion));
    r.bgVorScroll = (await bg('.hero-bg')).slice(0, 30);
    r.kartenSrcVorScroll = await p.evaluate(() => { const f = document.querySelector('iframe[width="400"]'); return f ? f.getAttribute('src') : 'fehlt'; });
    r.logoLazy = await p.evaluate(() => document.querySelector('.site-header img').getAttribute('loading'));
    r.hauptbild = await p.evaluate(() => { const i = document.querySelector('img[alt="Hauptbild"]'); return (i.getAttribute('loading') || '-') + '/' + (i.getAttribute('fetchpriority') || '-'); });
    r.aehnlichLazy = await p.evaluate(() => document.querySelector('img[alt="aehnlich"]').getAttribute('loading'));
    r.stylesInline = await p.evaluate(() => [...document.head.querySelectorAll('style')].reduce((a, s) => a + s.textContent.length, 0));
    // langsam ganz nach unten scrollen
    const H = await p.evaluate(() => document.body.scrollHeight);
    for (let y = 0; y <= H; y += 300) { await p.evaluate(y => window.scrollTo(0, y), y); await p.waitForTimeout(40); }
    await p.waitForTimeout(300);
    r.bgNachScroll = (await bg('.hero-bg')).slice(0, 30);
    r.kartenSrcNachScroll = await p.evaluate(() => { const f = document.querySelector('iframe[width="400"]'); return f ? f.getAttribute('src') : 'fehlt'; });
    r.customCssWirkt = await p.evaluate(() => { const d = document.createElement('div'); d.className = 'custom-rule'; document.body.appendChild(d); const c = getComputedStyle(d).color; d.remove(); return c; });
    r.themeCssWirkt = await p.evaluate(() => getComputedStyle(document.querySelector('.site-header')).backgroundColor);
    // Klickvorschau
    const fc = await p.$('.abspeed-fc');
    if (fc) { await fc.scrollIntoViewIfNeeded(); await fc.click(); await p.waitForTimeout(200); r.klickvorschau = await p.evaluate(() => !!document.querySelector('.abspeed-fc iframe')); }
    await p.evaluate(() => window.scrollTo(0, 0)); await p.waitForTimeout(200);
    await p.screenshot({ path: pre + '-' + vp.n + '.png', fullPage: true });
    r.fehler = errors;
    res[vp.n] = r;
    await p.close();
  }
  console.log(JSON.stringify(res, null, 1));
  await b.close();
})();
