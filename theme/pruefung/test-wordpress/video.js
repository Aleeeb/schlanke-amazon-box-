// Tierhilfe – Test des Hero-Videos im Browser (Playwright) gegen http://localhost:8099. Siehe LIESMICH.md.
// Prüft: Standbild zuerst (LCP), Video erst nach dem Laden, WebM vor MP4, Pause-Knopf, Anhalten außer Sicht,
// nie am Handy (außer erlaubt), nie bei „Bewegung reduzieren“ oder Datensparmodus. Aufruf: node video.js [pfad]
const { chromium } = require('playwright');
const PFAD = process.argv[2] || '/';
(async () => {
  const b = await chromium.launch(); const out = {};
  const faelle = {
    desktop: { viewport: { width: 1366, height: 900 } },
    handy: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
    ruhig: { viewport: { width: 1366, height: 900 }, reducedMotion: 'reduce' },
    sparen: { viewport: { width: 1366, height: 900 }, sparen: true },
  };
  for (const [name, opt] of Object.entries(faelle)) {
    const { sparen, ...o } = opt;
    const ctx = await b.newContext(o); const p = await ctx.newPage(); const t0 = Date.now(); let videoAb = null; let lcpBild = null;
    if (sparen) await p.addInitScript(() => Object.defineProperty(navigator, 'connection', { value: { saveData: true, effectiveType: '4g' } }));
    await p.addInitScript(() => { new PerformanceObserver(l => l.getEntries().forEach(e => { window.__lcp = (e.element && (e.element.currentSrc || e.element.tagName)) || ''; })).observe({ type: 'largest-contentful-paint', buffered: true }); });
    p.on('request', r => { if (/\.(mp4|webm)/.test(r.url()) && videoAb === null) videoAb = Date.now() - t0; });
    await p.goto('http://localhost:8099' + PFAD, { waitUntil: 'load' }); const geladen = Date.now() - t0; await p.waitForTimeout(2500);
    const r = await p.evaluate(() => { const v = document.querySelector('.th-hero__video'); return { video: !!v, quellen: v ? [...v.querySelectorAll('source')].map(s => s.type) : [], laeuft: v ? !v.paused : false, sichtbar: document.querySelector('.th-hero').classList.contains('ist-video'), pause: !!document.querySelector('.th-hero__pause'), lcp: window.__lcp, bild: (document.querySelector('.th-hero__bild') || {}).currentSrc || '' }; });
    r.ladeEndeMs = geladen; r.videoAnfrageNachMs = videoAb;
    if (r.pause) {
      await p.click('.th-hero__pause');
      r.nachKlick = await p.evaluate(() => ({ pausiert: document.querySelector('.th-hero__video').paused, label: document.querySelector('.th-hero__pause').getAttribute('aria-label'), gedrueckt: document.querySelector('.th-hero__pause').getAttribute('aria-pressed') }));
      await p.click('.th-hero__pause');
      await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(600);
      r.ausserSichtPausiert = await p.evaluate(() => document.querySelector('.th-hero__video').paused);
      await p.evaluate(() => window.scrollTo(0, 0)); await p.waitForTimeout(600);
      r.wiederDaLaeuft = await p.evaluate(() => !document.querySelector('.th-hero__video').paused);
    }
    out[name] = r; await ctx.close();
  }
  console.log(JSON.stringify(out, null, 1)); await b.close();
})();
