/* Große Schrift (ABC-Knopf "AA"): vergrößert nur den Lesetext. Karten, Knöpfe, Bilder bleiben unverändert. */
window.thSchrift = (d, f) => {
	const w = d.defaultView;
	d.querySelectorAll('[data-th-fs]').forEach(e => { e.style.fontSize = e.dataset.thFs === '-' ? '' : e.dataset.thFs; delete e.dataset.thFs; });
	if (f === 1) return 0;
	const SEL = ['p', 'li', 'blockquote', 'dd', 'dt', 'figcaption', 'td', 'th', 'summary'].map(t => '.th-inhalt ' + t).join(',') + ',.th-seitenleiste p,.th-seitenleiste li';
	const NICHT = '[class*="sab-"],[class*="karte"],[class*="btn"],[class*="knopf"],.wp-block-button,.wp-block-buttons,.ab-dank,.dk-danke,nav:not(.th-toc),form,button';
	const BUTTON = 'a[class*="btn"],a[class*="button"],a[class*="knopf"],a[style*="999px"],button,[class*="sab-"]';
	const drin = e => { for (let x = e; x && !x.matches('.th-inhalt,.th-seitenleiste,body'); x = x.parentElement) if (x.matches(NICHT)) return true; return false; };
	const liste = [...d.querySelectorAll(SEL)].filter(e => !drin(e) && !e.querySelector(BUTTON)).map(e => [e, parseFloat(w.getComputedStyle(e).fontSize)]);
	liste.forEach(([e, px]) => { e.dataset.thFs = e.style.fontSize || '-'; e.style.fontSize = (Math.round(px * f * 10) / 10) + 'px'; });
	return liste.length;
};
