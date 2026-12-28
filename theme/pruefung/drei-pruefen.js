/* Prüft den dritten Kopf-Knopf (nach drei-einsetzen.js + thDreiVorbereiten): je Seite und Breite Kopfzeile ohne/mit Knopf,
   Fenster im Bild, Partnerlinks gefunden. thDreiPruefen(['/', '/artikel/']) füllt window.thDrei. */
window.thDreiPruefen = async (seiten, breiten = [320, 360, 390, 768, 1024, 1100, 1180, 1280, 1600]) => {
	const E = window.thDrei = { fertig: false, funde: [], n: 0, links: {} };
	const warte = ms => new Promise(r => setTimeout(r, ms));
	const messen = d => {
		const k = d.querySelector('.th-kopf');
		return { h: Math.round(k.getBoundingClientRect().height), zeilen: new Set([...d.querySelectorAll('.th-menue>li')].filter(e => e.offsetWidth).map(e => Math.round(e.getBoundingClientRect().top))).size, quer: d.documentElement.scrollWidth - d.documentElement.clientWidth, logo: d.querySelector('.th-marke img')?.getBoundingClientRect().width | 0 };
	};
	for (const u of seiten) for (const b of breiten) for (const v of ['a', 'b', 'c']) {
		if (v !== 'a' && ![360, 1100, 1280].includes(b)) continue;
		const f = document.createElement('iframe');
		f.style.cssText = 'position:fixed;left:0;top:0;height:800px;border:0;z-index:99999;width:' + b + 'px';
		f.src = u; document.body.appendChild(f);
		await new Promise(r => { f.onload = r; setTimeout(r, 12000); }); await warte(900);
		if (!f.contentDocument || !f.contentDocument.querySelector('.th-kopf')) {
			const h = (await (await fetch(u)).text()).replace(/<head[^>]*>/i, m => m + '<base href="' + location.origin + u + '">');
			f.removeAttribute('src'); f.srcdoc = h;
			await new Promise(r => { f.onload = r; setTimeout(r, 12000); }); await warte(1200);
		}
		const d = f.contentDocument, w = f.contentWindow;
		if (!d || !d.querySelector('.th-modus-knopf')) { E.funde.push(u + ' nicht geladen @' + b); f.remove(); continue; }
		const a = messen(d);
		window.thDreiEinsetzen(w, v, 0, seiten.slice(1)); await warte(500);
		const n = messen(d), k = d.querySelector('.th-drei-knopf'), wo = u + ' ' + v + ' @' + b;
		E.n++;
		if (k.hidden || !k.offsetWidth) E.funde.push('Knopf fehlt ' + wo);
		if (n.h > a.h + 3) E.funde.push('Kopf höher ' + a.h + '>' + n.h + ' ' + wo);
		if (n.zeilen > a.zeilen) E.funde.push('Menü bricht um ' + wo);
		if (n.quer > a.quer) E.funde.push('seitlich raus ' + n.quer + ' ' + wo);
		if (n.logo < 120) E.funde.push('Logo ' + a.logo + '>' + n.logo + ' ' + wo);
		if (v !== 'c') {
			k.click(); await warte(900);
			const p = d.querySelector('.th-drei-fenster');
			if (!p) E.funde.push('kein Fenster ' + wo);
			else {
				const r = p.getBoundingClientRect(), vw = d.documentElement.clientWidth;
				if (r.left < 0 || r.right > vw || r.bottom > 800) E.funde.push('Fenster ragt raus ' + Math.round(r.left) + '-' + Math.round(r.right) + ' ' + wo);
				if (v === 'a') { const l = [...p.querySelectorAll('[data-th-drei-link]')].map(x => x.textContent); E.links[u] = l.join(' | '); if (!l.length) E.funde.push('keine Partnerlinks ' + wo); }
			}
		} else { for (let i = 0; i < 3; i++) { k.click(); await warte(200); } const z = messen(d); if (z.quer > a.quer) E.funde.push('seitlich raus nach Schrift ' + wo); }
		f.remove();
	}
	E.fertig = true;
};
