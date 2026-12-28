/* Vergleicht je Seite und Breite Layout ohne und mit großer Schrift. Im Browser auf der Website ausführen (nach schrift-stufen.js):
   thPruefe(12) startet im Hintergrund, Ergebnis in window.thErgebnis. */
window.thSeiten = async (max) => {
	const txt = async u => (await fetch(u)).text();
	const locs = x => [...x.matchAll(/<loc>\s*(?:<!\[CDATA\[)?([^<\]]+)/g)].map(m => m[1].trim());
	let idx = locs(await txt('/wp-sitemap.xml'));
	if (!idx.length) idx = locs(await txt('/sitemap_index.xml'));
	let urls = [];
	for (const s of idx.filter(u => /\.xml/.test(u) && !/user|taxonom|tag|author/.test(u))) urls.push(...locs(await txt(s)));
	if (!urls.length) urls = idx.filter(u => !/\.xml/.test(u));
	urls = [...new Set(urls)].filter(u => u.startsWith(location.origin) && !/\.(jpg|png|webp)$/.test(u));
	const art = { karte: /class="[^"]*sab-karte[ "]/, karten3: /sab-karten(?![^"]*einzel)/, schmal: /sab-karte-schmal/, tabelle: /<table/, galerie: /wp-block-gallery/, spalten: /wp-block-columns/, knopf: /wp-block-button/, video: /<video|<iframe|youtube/, abkarten: /class="ab-karten/, links: /alignleft|alignright/, details: /<details/, zitat: /<blockquote/ };
	const info = [];
	for (let i = 0; i < urls.length; i += 8) info.push(...await Promise.all(urls.slice(i, i + 8).map(async u => { const h = (await txt(u)).replace(/<(style|script)[\s\S]*?<\/\1>/g, ''); return { u, a: Object.keys(art).filter(k => art[k].test(h)), l: h.length }; })));
	const wahl = [location.origin + '/'], zahl = {};
	while (wahl.length < max) {
		let best = null, p = 0;
		for (const s of info) { if (wahl.includes(s.u)) continue; const n = s.a.reduce((x, k) => x + 1 / Math.pow(3, zahl[k] || 0), 0) + s.l / 1e7; if (n > p) { p = n; best = s; } }
		if (!best) break;
		wahl.push(best.u); best.a.forEach(k => zahl[k] = (zahl[k] || 0) + 1);
	}
	return { gesamt: urls.length, wahl, zahl };
};
window.thMessen = (d) => {
	const w = d.defaultView, vw = d.documentElement.clientWidth;
	const name = e => e.tagName.toLowerCase() + '.' + String(e.className.baseVal ?? e.className).trim().split(/\s+/).slice(0, 2).join('.');
	const fest = [...d.body.querySelectorAll('img,video,iframe,[class*="sab-karte"],[class*="sab-wb"],.ab-karte,.rh-karte,a[class*="btn"],button,.wp-block-button__link,[class*="cta"],[class*="knopf"]')].map(e => { const r = e.getBoundingClientRect(); return [e, r.width, r.height]; });
	const raus = new Set(), eng = new Set();
	d.querySelectorAll('.th-inhalt *,.th-seitenleiste *').forEach(e => {
		if (!e.offsetWidth) return;
		const c = w.getComputedStyle(e);
		if (c.position === 'absolute' || c.position === 'fixed') return;
		let scroll = false;
		for (let x = e.parentElement; x && x !== d.body; x = x.parentElement) if (/auto|scroll|hidden|clip/.test(w.getComputedStyle(x).overflowX)) { scroll = true; break; }
		if (!scroll && e.getBoundingClientRect().right > vw + 2) raus.add(e);
		if (c.display !== 'inline' && e.scrollWidth > e.clientWidth + 3 && !/auto|scroll/.test(c.overflowX)) eng.add(e);
		if (/hidden|clip/.test(c.overflowY) && e.scrollHeight > e.clientHeight + 4 && e.textContent.trim()) eng.add(e);
	});
	return { quer: d.documentElement.scrollWidth - vw, fest, raus, eng, name };
};
window.thPruefe = async (max = 12, breiten = [360, 390, 768, 1024, 1280], faktor = 1.3, seiten) => {
	window.thErgebnis = { fertig: false, funde: {}, seiten: 0, texte: 0 };
	const E = window.thErgebnis, plan = seiten ? { wahl: seiten } : await window.thSeiten(max);
	E.gesamt = plan.gesamt; E.formate = plan.zahl;
	const melde = (art, was, wo) => { const k = art + ' ' + was; (E.funde[k] = E.funde[k] || []).length < 3 ? E.funde[k].push(wo) : 0; };
	for (const u of plan.wahl) {
		const f = document.createElement('iframe');
		f.style.cssText = 'position:fixed;left:0;top:0;height:900px;border:0;z-index:99999;width:390px';
		f.src = u;
		document.body.appendChild(f);
		await new Promise(r => { f.onload = r; setTimeout(r, 15000); });
		await new Promise(r => setTimeout(r, 1200));
		const pfad = u.replace(location.origin, '');
		if (!f.contentDocument || !f.contentDocument.querySelector('.th-kopf')) { // Seite verbietet das Einbetten: Quelltext direkt einsetzen
			const h = (await (await fetch(u)).text()).replace(/<head[^>]*>/i, m => m + '<base href="' + u + '">');
			f.removeAttribute('src'); f.srcdoc = h;
			await new Promise(r => { f.onload = r; setTimeout(r, 15000); });
			await new Promise(r => setTimeout(r, 1500));
		}
		const d = f.contentDocument;
		if (!d || !d.querySelector('.th-kopf')) { melde('nicht-geladen', '', pfad); f.remove(); continue; }
		d.querySelectorAll('img[loading="lazy"]').forEach(i => i.loading = 'eager');
		await new Promise(r => setTimeout(r, 800));
		E.seiten++;
		for (const b of breiten) {
			f.style.width = b + 'px';
			await new Promise(r => setTimeout(r, 250));
			const a = window.thMessen(d);
			E.texte += window.thSchrift(d, faktor);
			const n = window.thMessen(d);
			if (n.quer > a.quer) melde('seitlich-raus', (n.quer - a.quer) + 'px', pfad + ' @' + b);
			n.fest.forEach(([e, bw, bh], i) => { const [, aw, ah] = a.fest[i]; if (Math.abs(bw - aw) > 2 || Math.abs(bh - ah) > 2) melde('groesse', a.name(e), pfad + ' @' + b + ' ' + Math.round(aw) + 'x' + Math.round(ah) + '>' + Math.round(bw) + 'x' + Math.round(bh)); });
			n.raus.forEach(e => a.raus.has(e) || melde('ragt-raus', a.name(e), pfad + ' @' + b));
			n.eng.forEach(e => a.eng.has(e) || melde('abgeschnitten', a.name(e), pfad + ' @' + b));
			window.thSchrift(d, 1);
		}
		f.remove();
	}
	E.fertig = true;
};
