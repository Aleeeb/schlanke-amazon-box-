/* Tierhilfe – Rücksprung von der Quellenliste (js/th-quellen.js, defer, ohne jQuery).
 * Jede Quellenzahl im Text (a.ab-fn__link, href="#quelle-sN") bekommt eine Sprungmarke; der Eintrag in der Quellenliste
 * erhält je Fundstelle einen Pfeil „↑“ zurück an genau diese Stelle (bei mehreren Fundstellen ↑1, ↑2 …).
 * Ohne Skript bleibt alles wie bisher: Die Zahl springt zur Quelle, zurück geht der Browser-Zurück-Knopf. */
(function (d) {
	var l = d.querySelectorAll('a.ab-fn__link[href^="#quelle-"]'), n = {}, i, a, z, p, k, c, r;
	for (i = 0; i < l.length; i++) {
		a = l[i];
		z = d.getElementById(a.getAttribute('href').slice(1));
		if (!z) { continue; }
		k = a.getAttribute('href');
		n[k] = (n[k] || 0) + 1;
		if (!a.id) { a.id = 'fn-text-' + k.slice(8) + '-' + n[k]; }
		p = z.querySelector('.th-quelle-zurueck');
		if (!p) {
			p = d.createElement('span');
			p.className = 'th-quelle-zurueck';
			p.appendChild(d.createTextNode(' '));
			z.appendChild(p);
		}
		c = d.createElement('a');
		c.href = '#' + a.id;
		c.className = 'th-quelle-zurueck__link';
		c.setAttribute('aria-label', 'Zurück zur Textstelle' + (n[k] > 1 ? ' ' + n[k] : ''));
		c.textContent = '↑' + (n[k] > 1 ? n[k] : '');
		p.appendChild(c);
	}
	// Einzelne Quelle mit mehreren Pfeilen: erste Fundstelle ohne Zahl beschriften (↑1), sobald es mehr als eine gibt.
	for (r = d.querySelectorAll('.th-quelle-zurueck'), i = 0; i < r.length; i++) {
		if (r[i].children.length > 1 && r[i].firstChild.nextSibling) { r[i].children[0].textContent = '↑1'; }
	}
})(document);
