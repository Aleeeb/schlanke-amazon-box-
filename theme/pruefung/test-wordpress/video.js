// Tierhilfe – Test im Browser (Playwright) gegen eine Test-WordPress-Seite unter http://localhost:8099. Siehe LIESMICH.md.
const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const out = {};
 for (const [name, opt] of Object.entries({ desktop: { viewport: { width: 1366, height: 900 } }, handy: { viewport: { width: 390, height: 844 } }, ruhig: { viewport: { width: 1366, height: 900 }, reducedMotion: 'reduce' } })) {
  const ctx = await b.newContext(opt); const p = await ctx.newPage(); const t0 = Date.now(); let videoAb = null;
  p.on('request', r => { if (r.url().endsWith('.mp4') && videoAb === null) videoAb = Date.now() - t0; });
  await p.goto('http://localhost:8099/'); await p.waitForTimeout(1500);
  const r = await p.evaluate(() => ({ video: !!document.querySelector('.th-hero__video'), pause: !!document.querySelector('.th-hero__pause'), klasse: document.querySelector('.th-hero').className }));
  r.videoAnfrageNachMs = videoAb;
  if (r.pause) { await p.click('.th-hero__pause'); r.nachKlick = await p.evaluate(() => ({ pausiert: document.querySelector('.th-hero__video').paused, label: document.querySelector('.th-hero__pause').getAttribute('aria-label') })); }
  out[name] = r; await ctx.close(); }
 console.log(JSON.stringify(out)); await b.close(); })();
