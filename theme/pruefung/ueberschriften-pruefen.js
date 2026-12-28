/* Prüft Überschriften in Handybreite auf der geöffneten Seite (eigene Domain). Ändert nichts an der Website.
   thUeber(basis, anzahl) lädt Artikel in ein 360 px breites Fenster und misst normal und mit Stufe „sehr groß“. */
window.thUeber = async (basis, anzahl) => {
	const txt = async u => (await fetch(u)).text();
	const js = await txt(basis + 'theme/tierhilfe/js/th-drei.js');
	const css = await txt(basis + 'theme/tierhilfe/style.css');
	const stil = css.slice(css.indexOf('/* beta.192'));
	let urls = [];
	for (const art of ['posts', 'pages']) {
		try { urls.push(...(await (await fetch('/?rest_route=/wp/v2/' + art + '&per_page=100&_fields=link')).json()).map(p => p.link)); } catch (e) {}
	}
	const schritt = Math.max(1, Math.floor(urls.length / anzahl));
	urls = urls.filter((u, i) => i % schritt === 0).slice(0, anzahl);
	const warte = ms => new Promise(r => setTimeout(r, ms));
	const sum = { seiten: 0, ueberschriften: 0, normal: {}, gross: {}, beispiele: [] };
	for (const u of urls) {
		const html = await txt(u);
		const f = document.createElement('iframe');
		f.style.cssText = 'position:fixed;left:-2000px;top:0;width:360px;height:760px;max-width:none;border:0';
		f.srcdoc = html.replace(/<script\b[\s\S]*?<\/script>/gi, '').replace(/<head([^>]*)>/i, '<head$1><base href="' + u + '">');
		document.body.appendChild(f);
		await new Promise(r => { f.onload = r; setTimeout(r, 12000); });
		await warte(400);
		const d = f.contentDocument, w = f.contentWindow;
		const hs = () => [...d.querySelectorAll('.th-inhalt :is(h1,h2,h3,h4),.th-titel,.th-hero__titel')].filter(e => e.getClientRects().length);
		const messen = ziel => {
			const p = d.querySelector('.th-inhalt > p'), text = p ? parseFloat(w.getComputedStyle(p).fontSize) : 19;
			for (const h of hs()) {
				const gr = parseFloat(w.getComputedStyle(h).fontSize), arten = [];
				const r = d.createRange(); r.selectNodeContents(h);
				const zeilen = new Set([...r.getClientRects()].filter(x => x.width > 2).map(x => Math.round((x.top + x.bottom) / 2 / 12))).size;
				if (h.getBoundingClientRect().right > 361 || h.scrollWidth > h.clientWidth + 1) arten.push('laeuft_raus');
				if (zeilen >= 4) arten.push('vier_zeilen_und_mehr');
				if (gr < text - 0.5) arten.push('kleiner_als_text');
				const tw = d.createTreeWalker(h, 4); let t;
				while ((t = tw.nextNode())) {
					const re = /[^\s\-–|\/&]{5,}/g; let m;
					while ((m = re.exec(t.data))) { const x = d.createRange(); x.setStart(t, m.index); x.setEnd(t, m.index + m[0].length); if (x.getClientRects().length > 1) arten.push('wort_getrennt'); }
				}
				for (const a of new Set(arten)) {
					ziel[a] = (ziel[a] || 0) + 1;
					if (a !== 'kleiner_als_text' && sum.beispiele.length < 14) sum.beispiele.push([ziel === sum.normal ? 'normal' : 'gross', a, zeilen, gr, h.textContent.trim().slice(0, 60)]);
				}
			}
		};
		sum.seiten++; sum.ueberschriften += hs().length;
		messen(sum.normal);
		const m = d.querySelector('.th-modus-knopf');
		if (m) {
			d.querySelectorAll('.th-drei-knopf,.th-drei-fenster').forEach(e => e.remove());
			const st = d.createElement('style'); st.textContent = stil; d.head.appendChild(st);
			m.insertAdjacentHTML('afterend', '<button type="button" class="th-drei-knopf" data-quellen="[]" hidden></button>');
			const alt = localStorage.getItem('th-schrift');
			localStorage.setItem('th-schrift', '2');
			const s = d.createElement('script'); s.textContent = js; d.body.appendChild(s);
			alt === null ? localStorage.removeItem('th-schrift') : localStorage.setItem('th-schrift', alt);
			await warte(400);
			messen(sum.gross);
		}
		f.remove();
	}
	return JSON.stringify(sum);
};
