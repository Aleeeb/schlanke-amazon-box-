/* Tierhilfe – Rücksprung von der Quellenliste (js/th-quellen.js, defer, ohne jQuery).
 * Jede Quellenzahl im Text (a.ab-fn__link, href="#quelle-sN") bekommt eine Sprungmarke. Der Eintrag in der Quellenliste
 * erhält einen einzigen Pfeil „↑“. Er führt an die Stelle, von der du gekommen bist (Klick auf die Zahl merkt sie sich),
 * sonst an die erste Fundstelle der Quelle. Ohne Skript bleibt alles wie bisher: zurück geht der Browser-Zurück-Knopf. */
(function (d) {
	var l = d.querySelectorAll('a.ab-fn__link[href^="#quelle-"]'), pfeil = {}, i, a, k, z, c, p;
	function merke(e) {
		var m = e.currentTarget, q = pfeil[m.getAttribute('href')];
		if (q) { q.setAttribute('href', '#' + m.id); }
	}
	for (i = 0; i < l.length; i++) {
		a = l[i];
		k = a.getAttribute('href');
		z = d.getElementById(k.slice(1));
		if (!z) { continue; }
		if (!a.id) { a.id = 'fn-text-' + k.slice(8) + '-' + (i + 1); }
		if (!pfeil[k]) {
			p = d.createElement('span');
			p.className = 'th-quelle-zurueck';
			p.appendChild(d.createTextNode(' '));
			c = d.createElement('a');
			c.href = '#' + a.id;
			c.className = 'th-quelle-zurueck__link';
			c.setAttribute('aria-label', 'Zurück zur Textstelle');
			c.title = 'Zurück zur Textstelle';
			c.textContent = '↑';
			p.appendChild(c);
			z.appendChild(p);
			pfeil[k] = c;
		}
		a.addEventListener('click', merke);
	}
})(document);
