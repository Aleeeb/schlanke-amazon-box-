/* Exit-Pop-up (1AB-Test-Statistik) auf allen Seiten und Beiträgen prüfen: await popupPruefen()
   alt = noch ohne waagerechte Karte, ohneBild = Liste ohne kleines Bild, einzelOhne = große Karte ohne Bild. */
window.popupPruefen = async () => {
	const L = [], o = { seiten: 0, popup: 0, alt: [], ohneBild: [], einzelOhne: [], fehler: 0 };
	for (const t of ['posts', 'pages']) for (let p = 1; p < 9; p++) {
		const r = await fetch('/wp-json/wp/v2/' + t + '?per_page=50&page=' + p + '&_fields=link');
		if (!r.ok) break;
		const j = await r.json(); for (const x of j) L.push(new URL(x.link).pathname);
		if (j.length < 50) break;
	}
	o.seiten = L.length;
	const Q = [...L];
	await Promise.all([1, 2, 3, 4, 5, 6].map(async () => {
		while (Q.length) {
			const u = Q.shift(), T = await fetch(u, { credentials: 'omit' }).then(r => r.text()).catch(() => '');
			if (!T) { o.fehler++; continue; }
			const P = new DOMParser().parseFromString(T, 'text/html').getElementById('ab1p');
			if (!P) continue;
			o.popup++;
			if (!T.includes('min-width:760px){#ab1p')) o.alt.push(u);
			if (P.querySelectorAll('.ab1p-liste li').length > P.querySelectorAll('.ab1p-mini').length) o.ohneBild.push(u);
			if ([...P.querySelectorAll('.ab1p-karte')].some(k => !k.querySelector('img'))) o.einzelOhne.push(u);
		}
	}));
	for (const k of ['alt', 'ohneBild', 'einzelOhne']) o[k] = [o[k].length, ...o[k].slice(0, 3)];
	return JSON.stringify(o);
};
