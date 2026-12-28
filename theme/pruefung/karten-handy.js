/* Kartenprüfung am Handy (beta.178): in der Browser-Konsole einer der Websites ausführen, dann
   await kartenHandy.lauf(14,[320,340,360,375,390,414,430,480])  → prüft echte Seiten ohne Anmeldung auf Überschneidungen,
   abgeschnittenen Knopftext, Karten außerhalb und seitliches Scrollen.
   await kartenHandy.zeig('/pfad/',[360,390,430],0)              → zeigt den n-ten Kartenblock nebeneinander in diesen Breiten.
   kartenHandy.alle([340,390]); später kartenHandy.stand()       → prüft im Hintergrund alle Seiten und Beiträge mit Karten. */
window.kartenHandy = (() => {
	const warte = ms => new Promise(r => setTimeout(r, ms));
	const lade = async (f, u) => {
		const t = await fetch(u, { credentials: 'omit', cache: 'no-store' }).then(r => r.text());
		f.srcdoc = t.replace(/<head([^>]*)>/i, '<head$1><base href="' + location.origin + u + '">');
		await new Promise(r => { f.onload = r; });
	};
	const bloecke = d => [...d.querySelectorAll('.sab-karten:not(.sab-karten-einzel)')].filter(g => g.offsetWidth && !/repeat\(1,/.test(g.getAttribute('style') || ''));
	const finde = async () => {
		const L = [];
		for (const t of ['posts', 'pages']) for (let p = 1; p < 6; p++) {
			const r = await fetch('/wp-json/wp/v2/' + t + '?per_page=50&page=' + p + '&_fields=link,content');
			if (!r.ok) break;
			const j = await r.json();
			for (const x of j) if (/class="sab-karten"[^>]*repeat\([2-4]/.test(x.content.rendered)) L.push(new URL(x.link).pathname);
			if (j.length < 50) break;
		}
		return L;
	};
	const pruef = async (u, W) => {
		const f = document.createElement('iframe');
		f.style.cssText = 'position:fixed;left:0;top:0;height:900px;opacity:.01;border:0;z-index:-1;width:390px';
		document.body.append(f);
		await lade(f, u); await warte(500);
		const d = f.contentDocument, s = d.createElement('style');
		s.textContent = '*{content-visibility:visible!important}'; d.head.append(s);
		const o = {};
		for (const w of W) {
			f.style.width = w + 'px'; await warte(120);
			const F = [], sp = {}; let n = 0;
			for (const g of bloecke(d)) {
				sp[f.contentWindow.getComputedStyle(g).gridTemplateColumns.split(' ').length] = 1;
				for (const k of g.querySelectorAll('.sab-karte')) {
					if (!k.offsetWidth) continue;
					n++;
					const kr = k.getBoundingClientRect();
					const T = ['.sab-karte-titel', '.sab-etikett', '.sab-bild img', '.sab-karte-btn', '.sab-karte-ebay', '.sab-karte-rez'].map(q => [q.slice(5), k.querySelector(q)]).filter(x => x[1] && x[1].offsetWidth).map(([a, e]) => [a, e, e.getBoundingClientRect()]);
					for (const [a, e, r] of T) {
						if (r.left < kr.left - 1 || r.right > kr.right + 1 || r.bottom > kr.bottom + 1) F.push(a + ' ausserhalb');
						if (/btn/.test(a) && (e.scrollWidth > e.clientWidth + 1 || e.scrollHeight > e.clientHeight + 2)) F.push('knopftext ' + e.innerText);
						for (const [b, e2, q] of T) if (a < b && !e.contains(e2) && !e2.contains(e) && Math.min(r.right, q.right) - Math.max(r.left, q.left) > 1 && Math.min(r.bottom, q.bottom) - Math.max(r.top, q.top) > 1) F.push(a + '/' + b);
					}
				}
			}
			if (d.documentElement.scrollWidth - d.documentElement.clientWidth > 1) F.push('breit');
			o[w] = [n, Object.keys(sp).join('/'), F];
		}
		f.remove();
		return o;
	};
	const lauf = async (max, W) => {
		const L = await finde(), S = L.filter((x, i) => i % Math.max(1, Math.ceil(L.length / max)) === 0), agg = {}, spa = {}; let k = 0;
		for (const u of S) {
			const r = await pruef(u, W).catch(e => { agg['FEHLER ' + e.message.slice(0, 40)] = u; return {}; });
			for (const w in r) {
				k += r[w][0]; if (r[w][1]) (spa[w] = spa[w] || {})[r[w][1]] = 1;
				for (const x of r[w][2]) { const q = w + ' ' + x; agg[q] = agg[q] || [0, u]; agg[q][0]++; }
			}
		}
		return JSON.stringify({ gefunden: L.length, seiten: S.length, karten: k, beispiele: S.slice(0, 2), spalten: Object.entries(spa).map(([a, b]) => a + ':' + Object.keys(b).join(',')).join(' '), agg });
	};
	const zeig = async (u, ws, i = 0) => {
		document.querySelectorAll('.zz').forEach(e => e.remove());
		const h = document.createElement('div');
		h.className = 'zz'; h.style.cssText = 'position:fixed;inset:0;z-index:999999;background:#999;display:flex;gap:12px';
		document.body.append(h);
		const F = ws.map(w => { const f = document.createElement('iframe'); f.style.cssText = 'border:0;height:100%;flex:none;width:' + w + 'px'; h.append(f); return f; });
		await Promise.all(F.map(f => lade(f, u))); await warte(1200);
		for (const f of F) {
			const g = bloecke(f.contentDocument)[i];
			if (!g) return 'kein Kartenblock';
			for (let k = 0; k < 3; k++) { g.scrollIntoView({ block: 'start', behavior: 'instant' }); f.contentWindow.scrollBy({ top: -75, behavior: 'instant' }); await warte(300); }
		}
		return 'ok';
	};
	/* Alle Seiten und Beiträge mit Karten (auch Einzelkarten), im Hintergrund; Stand jederzeit mit kartenHandy.stand(). */
	const S = { fertig: false, gesamt: 0, seiten: 0, karten: 0, schmal: [], agg: {} };
	const alle = async W => {
		const L = [];
		for (const t of ['posts', 'pages']) for (let p = 1; p < 9; p++) {
			const r = await fetch('/wp-json/wp/v2/' + t + '?per_page=50&page=' + p + '&_fields=link,content');
			if (!r.ok) break;
			const j = await r.json();
			for (const x of j) if (/sab-karte/.test(x.content.rendered)) L.push(new URL(x.link).pathname);
			if (j.length < 50) break;
		}
		S.gesamt = L.length;
		const eine = async u => {
			const f = document.createElement('iframe');
			f.style.cssText = 'position:fixed;left:0;top:0;height:900px;opacity:.01;border:0;z-index:-1;width:390px';
			document.body.append(f);
			try {
				await lade(f, u); await warte(600);
				const d = f.contentDocument, st = d.createElement('style');
				st.textContent = '*{content-visibility:visible!important}'; d.head.append(st);
				if (d.querySelector('.sab-schmal .sab-karte')) S.schmal.push(u);
				for (const w of W) {
					f.style.width = w + 'px'; await warte(150);
					const F = new Set();
					for (const k of d.querySelectorAll('.sab-karte')) {
						if (!k.offsetWidth) continue;
						S.karten++;
						const kr = k.getBoundingClientRect(), art = k.classList.contains('sab-karte-einzel') ? 'Einzelkarte ' : '';
						if (kr.right > d.documentElement.clientWidth + 1 || kr.left < -1) F.add(art + 'Karte ragt aus dem Bildschirm');
						for (const b of k.querySelectorAll('.sab-karte-btn,.sab-karte-cta-l,.sab-karte-titel,.sab-karte-ebay')) {
							if (!b.offsetWidth) continue;
							const r = b.getBoundingClientRect(), n = b.classList[0].slice(10);
							if (r.right > kr.right + 1 || r.left < kr.left - 1) F.add(art + n + ' ragt heraus');
							if (/btn|cta/.test(n) && b.scrollWidth > b.clientWidth + 1 && b.clientWidth) F.add(art + n + ' Text abgeschnitten');
						}
					}
					if (w >= 600) for (const l of d.querySelectorAll('.sab-karte>a.sab-bild')) { // flache Karten: niedrig, Bild klein, Knopf bündig neben dem Bild
						const k = l.parentElement, art = f.contentWindow.getComputedStyle(l).display, im = l.querySelector('img'), t = l.querySelector('.sab-karte-titel'), b = l.querySelector('.sab-karte-btn,.sab-karte-cta-l');
						if (!k.offsetWidth || !im || !t || !(art === 'grid' || art === 'contents')) continue;
						S.flach = (S.flach || 0) + 1;
						const ir = im.getBoundingClientRect(), tr = t.getBoundingClientRect(), kh = k.offsetHeight;
						if (kh > 240) F.add('flach: Karte zu hoch');
						if (ir.height > 160 || Math.abs(ir.height - ir.width) > 60) F.add('flach: Bild verzerrt oder zu groß');
						if (tr.left < ir.right - 1) F.add('flach: Titel nicht neben dem Bild');
						if (tr.top > ir.bottom) F.add('flach: Titel unter dem Bild');
						if (b && b.classList.contains('sab-karte-btn') && Math.abs(b.getBoundingClientRect().left - tr.left) > 12) F.add('flach: Knopf nicht bündig');
					}
					if (d.documentElement.scrollWidth - d.documentElement.clientWidth > 1) F.add('Seite breiter als Bildschirm');
					for (const x of F) { const q = w + ' ' + x; (S.agg[q] = S.agg[q] || []).push(u); }
				}
			} catch (e) { (S.agg['FEHLER ' + e.message.slice(0, 60)] = S.agg['FEHLER ' + e.message.slice(0, 60)] || []).push(u); }
			f.remove(); S.seiten++;
		};
		const Q = [...L];
		await Promise.all([1, 2, 3, 4].map(async () => { while (Q.length) await eine(Q.shift()); }));
		S.fertig = true;
	};
	const stand = () => JSON.stringify({ ...S, schmal: [S.schmal.length, ...S.schmal.slice(0, 3)], agg: Object.fromEntries(Object.entries(S.agg).map(([a, b]) => [a, [b.length, ...b.slice(0, 2)]])) });
	return { finde, pruef, lauf, zeig, alle, stand };
})();
