/* Große Schrift (ABC-Knopf "AA"): vergrößert nur den Lesetext. Karten, Knöpfe, Bilder bleiben unverändert. */
window.thSchrift = (d, f) => {
	const w = d.defaultView;
	d.querySelectorAll('[data-th-fs]').forEach(e => { e.style.removeProperty('font-size'); if (e.dataset.thFs !== '-') e.style.fontSize = e.dataset.thFs; e.style.maxWidth = e.dataset.thMw || ''; delete e.dataset.thFs; delete e.dataset.thMw; });
	if (f === 1) return 0;
	const SEL = ['p', 'li', 'blockquote', 'dd', 'dt', 'figcaption', 'td', 'th', 'summary'].map(t => '.th-inhalt ' + t).join(',') + ',.th-seitenleiste p,.th-seitenleiste li';
	const NICHT = '[class*="sab-"],[class*="karte"],[class*="btn"],[class*="knopf"],.wp-block-button,.wp-block-buttons,.ab-dank,.dk-danke,nav,form,button,.th-toc-reihe,.th-toc,[class*="sh-"],[class*="hero"],article,.about,.cards,.card';
	const BUTTON = 'a[class*="btn"],a[class*="button"],a[class*="knopf"],a[style*="999px"],button,[class*="sab-"],[class*="sh-"],img,picture,iframe,video,figure,table';
	const drin = e => { for (let x = e; x && !x.matches('.th-inhalt,.th-seitenleiste,body'); x = x.parentElement) if (x.matches(NICHT)) return true; return false; };
	const liste = [...d.querySelectorAll(SEL)].filter(e => !drin(e) && !e.querySelector(BUTTON) && !e.closest('table')?.querySelector('img')).map(e => { const c = w.getComputedStyle(e); return [e, parseFloat(c.fontSize), c.maxWidth]; });
	liste.forEach(([e, px, mw]) => { e.dataset.thFs = e.style.fontSize || '-'; e.dataset.thMw = e.style.maxWidth; if (mw !== 'none' && !mw.includes('%')) e.style.maxWidth = mw; e.style.setProperty('font-size', (Math.round(px * f * 10) / 10) + 'px', 'important'); });
	return liste.filter(([e, px]) => parseFloat(w.getComputedStyle(e).fontSize) > px * 1.05).length; // nur, was wirklich größer wurde
};
