// Tierhilfe – Test im Browser (Playwright) gegen eine Test-WordPress-Seite unter http://localhost:8099. Siehe LIESMICH.md.
// Prüft gerenderte Seiten: Tippflächen, Kontraste, H1, Überlauf, Konsole, CLS/LCP, Menü mit/ohne JS.
const { chromium } = require('playwright');
const BASIS = process.env.BASIS || 'http://localhost:8099';
const SEITEN = JSON.parse(process.env.SEITEN || '{"start":"/","beitrag":"/?p=8","archiv":"/?cat=2","suche":"/?s=schnecke","fehler":"/?p=99999","leinwand":"/?page_id=20"}');
const BILDER = process.env.BILDER || '';
const GERAETE = { handy: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true }, desktop: { viewport: { width: 1366, height: 900 } } };
(async () => {
  const browser = await chromium.launch();
  const bericht = {};
  for (const [gname, g] of Object.entries(GERAETE)) {
    for (const [sname, pfad] of Object.entries(SEITEN)) {
      const ctx = await browser.newContext({ ...g, deviceScaleFactor: 1 });
      const page = await ctx.newPage();
      const fehler = [];
      page.on('console', m => { if (m.type() === 'error') fehler.push(m.text()); });
      page.on('pageerror', e => fehler.push(String(e)));
      await page.addInitScript(() => {
        window.__cls = 0; window.__lcp = 0;
        new PerformanceObserver(l => l.getEntries().forEach(e => { if (!e.hadRecentInput) window.__cls += e.value; })).observe({ type: 'layout-shift', buffered: true });
        new PerformanceObserver(l => l.getEntries().forEach(e => { window.__lcp = e.startTime; })).observe({ type: 'largest-contentful-paint', buffered: true });
      });
      await page.goto(BASIS + pfad, { waitUntil: 'load' });
      await page.waitForTimeout(800);
      const r = await page.evaluate(() => {
        const lum = c => { const m = c.match(/[\d.]+/g); if (!m) return null; const f = c.startsWith('color(') ? 1 : 255; const [r, g, b] = m.slice(0, 3).map(v => { v = v / f; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return { L: .2126 * r + .7152 * g + .0722 * b, a: m[3] === undefined ? 1 : +m[3] }; };
        const bgOf = el => { while (el && el.nodeType === 1) { const s = getComputedStyle(el); if (s.backgroundImage !== 'none' && !s.backgroundImage.startsWith('url("data')) return 'bild'; const l = lum(s.backgroundColor); if (l && l.a > .5) return s.backgroundColor; el = el.parentElement; } return 'rgb(255,255,255)'; };
        const sichtbar = el => { const b = el.getBoundingClientRect(); const s = getComputedStyle(el); return b.width > 0 && b.height > 0 && s.visibility !== 'hidden' && s.opacity !== '0'; };
        // Tippflächen
        const klein = [];
        document.querySelectorAll('a, button, input:not([type=hidden]), select, textarea, summary').forEach(el => {
          if (!sichtbar(el)) return;
          if (el.closest('#wpadminbar')) return;
          const imText = el.tagName === 'A' && el.closest('p, li, td, figcaption, blockquote, .comment-content') && !el.closest('.th-menue, .th-widget, .th-fuss__menue, .sm-pbtns, .nav-links, #toc_container, .abh_tabs, .ab1wl, .sh-danke, .th-infos');
          const b = el.getBoundingClientRect();
          if (imText || el.closest('.ab1wl') || el.matches(".th-karte__link") || (el.type === "checkbox" && el.labels && el.labels.length)) return; // Links im Fließtext sind nach WCAG 2.5.5/2.5.8 ausgenommen
          if (b.height < 44 || b.width < 44) klein.push(`${el.tagName.toLowerCase()}.${(el.className||'').toString().split(' ')[0]} "${(el.innerText||el.value||el.getAttribute('aria-label')||'').trim().slice(0,30)}" ${Math.round(b.width)}x${Math.round(b.height)}`);
        });
        // Kontraste
        const schwach = []; let minimum = 99;
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const gesehen = new Set();
        while (walker.nextNode()) {
          const t = walker.currentNode; if (!t.textContent.trim()) continue;
          const el = t.parentElement; if (!el || gesehen.has(el) || !sichtbar(el) || el.closest('.screen-reader-text, script, style, #wpadminbar')) continue; gesehen.add(el);
          const s = getComputedStyle(el); const bg = bgOf(el); if (bg === 'bild') continue;
          const a = lum(s.color), b = lum(bg); if (!a || !b) continue;
          const k = (Math.max(a.L, b.L) + .05) / (Math.min(a.L, b.L) + .05);
          const gross = parseFloat(s.fontSize) >= 24 || (parseFloat(s.fontSize) >= 18.66 && +s.fontWeight >= 700);
          const soll = gross ? 3 : 4.5; minimum = Math.min(minimum, k);
          if (k < soll) schwach.push(`${el.tagName.toLowerCase()}.${(el.className||'').toString().split(' ')[0]} "${t.textContent.trim().slice(0,25)}" ${k.toFixed(2)} (${s.color} auf ${bg})`);
        }
        return { h1: document.querySelectorAll('h1').length, ueberlauf: document.documentElement.scrollWidth - document.documentElement.clientWidth, klein, schwach, minimum: +minimum.toFixed(2), cls: +window.__cls.toFixed(4), lcp: Math.round(window.__lcp) };
      });
      r.konsole = fehler;
      if (BILDER) await page.screenshot({ path: `${BILDER}/${sname}-${gname}.png`, fullPage: true });
      bericht[`${sname}/${gname}`] = r;
      await ctx.close();
    }
  }
  // Menü-Tests
  const menue = {};
  for (const js of [true, false]) {
    const ctx = await browser.newContext({ ...GERAETE.handy, javaScriptEnabled: js });
    const p = await ctx.newPage(); await p.goto(BASIS + '/');
    const nav = async () => p.evaluate(() => getComputedStyle(document.getElementById('th-navigation')).display);
    const unter = async () => p.evaluate(() => { const u = document.querySelector('.th-menue .sub-menu'); return u ? getComputedStyle(u).display : 'fehlt'; });
    const m = { navAnfang: await nav(), unterAnfang: await unter() };
    if (js) {
      await p.click('.th-menue-knopf'); m.navNachKlick = await nav();
      await p.click('.th-unter-knopf'); m.unterNachKlick = await unter();
      m.ariaUnter = await p.getAttribute('.th-unter-knopf', 'aria-expanded');
      await p.keyboard.press('Escape'); m.unterNachEsc = await unter();
      await p.keyboard.press('Escape'); m.navNachEsc = await nav();
    }
    menue[js ? 'mitJS' : 'ohneJS'] = m; await ctx.close();
  }
  // Desktop: Untermenü per Tastatur (Tab-Fokus)
  { const ctx = await browser.newContext(GERAETE.desktop); const p = await ctx.newPage(); await p.goto(BASIS + '/');
    await p.focus('.th-menue > .menu-item-has-children > a'); await p.keyboard.press('Tab'); await p.keyboard.press('Tab');
    menue.desktopTastatur = await p.evaluate(() => { const a = document.activeElement; return { fokus: a.textContent.trim().slice(0,30), imUntermenue: !!a.closest('.sub-menu'), sichtbar: getComputedStyle(a.closest('.sub-menu') || document.body).visibility }; });
    await ctx.close(); }
  bericht.menue = menue;
  console.log(JSON.stringify(bericht, null, 1));
  await browser.close();
})();
