/* Tierhilfe – „Nach oben“-Link (js/th-oben.js, defer, ohne jQuery): blendet ihn nur beim Hochscrollen ein, nach gut einer Bildschirmhöhe.
 * Beim Runterscrollen und ganz oben bleibt er weg. Ohne Skript bleibt er unsichtbar; der Link selbst (#top) braucht kein Skript. */
(function (w, d) {
	var b = d.querySelector('.th-oben'), l = 0, an = 0, t = 0;
	if (!b) { return; }
	w.addEventListener('scroll', function () {
		if (t) { return; }
		t = w.requestAnimationFrame(function () {
			var y = w.pageYOffset, n = an;
			if (y < w.innerHeight * 1.2 || y > l + 6) { n = 0; } else if (y < l - 6) { n = 1; }
			if (n !== an) { an = n; b.classList.toggle('ist-sichtbar', !!n); }
			l = y; t = 0;
		});
	}, { passive: true });
	// Tippen sofort ausführen (stoppt auch ein noch laufendes Wischen), nicht erst über die Sprungmarke #top.
	b.addEventListener('click', function (e) {
		e.preventDefault();
		var s = w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
		w.scrollTo({ top: 0, behavior: s });
	});
})(window, document);
