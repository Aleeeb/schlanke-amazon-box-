/* Tierhilfe – Seitenleiste mitwachsen lassen: nur wenn sie neben dem Artikel steht. Läuft vor DOMContentLoaded,
   damit das Produkt-Skript (sab-rn) den zusätzlichen Platz mitnimmt: lädt beim Hinscrollen, nie doppelt. */
(function () {
	var leiste = document.querySelector('.th-seitenleiste');
	var spalte = document.querySelector('.th-spalte');
	var vorrat = document.getElementById('th-leiste-vorrat');
	if (!leiste || !spalte || !vorrat || leiste.getBoundingClientRect().left < spalte.getBoundingClientRect().right - 10) {
		return;
	}
	function hoehe(el) {
		var k = Array.prototype.filter.call(el.children, function (e) { return e.offsetHeight; });
		return k.length ? k[k.length - 1].getBoundingClientRect().bottom - k[0].getBoundingClientRect().top : 0;
	}
	// Noch leere Produktplätze laden erst beim Hinscrollen: ihre spätere Höhe gleich mitrechnen.
	function passt() {
		var leer = Array.prototype.filter.call(leiste.querySelectorAll('.sab-rn'), function (e) { return !e.children.length; }).length;
		return hoehe(leiste) + leer * 540 <= hoehe(spalte);
	}
	var schon = {};
	Array.prototype.forEach.call(document.querySelectorAll('.th-seitenleiste a[href], .th-spalte a[href]'), function (a) {
		schon[a.pathname] = 1;
	});
	var links = Array.prototype.filter.call(vorrat.content.querySelectorAll('a'), function (a) {
		return !schon[new URL(a.href).pathname];
	});
	var titel = vorrat.getAttribute('data-titel').split('|');
	var muster = leiste.querySelector('.widget_nav_menu h2, .widget_nav_menu h3, .widget h2, .widget h3');
	var produkte = leiste.querySelectorAll('.sab-rn').length;
	// Wie viele sichtbare Blöcke stehen seit dem letzten Amazon-Kasten (Produkt oder Amazon-Knopf)?
	var AMZ = '.sab-rn, .sab-wbtn, a[href*="amzn."], a[href*="amazon."]';
	function seitAmazon() {
		var n = 0;
		for (var e = leiste.lastElementChild; e; e = e.previousElementSibling) {
			if (e.matches(AMZ) || e.querySelector(AMZ)) {
				return n;
			}
			if (e.offsetHeight || e.classList.contains('th-zusatz')) {
				n++;
			}
		}
		return n;
	}
	var neu = [];
	for (var i = 0; i < titel.length && links.length >= 2; i++) {
		var box = document.createElement('section');
		box.className = 'widget th-widget th-zusatz';
		var kopf = document.createElement(muster ? muster.tagName : 'h2');
		kopf.className = muster ? muster.className : '';
		kopf.textContent = titel[i];
		box.appendChild(kopf);
		links.splice(0, 4).forEach(function (a) { box.appendChild(document.importNode(a, true)); });
		leiste.appendChild(box);
		if (!passt()) {
			leiste.removeChild(box);
			break;
		}
		neu.push(box);
		// Höchstens 5 Produktplätze in der ganzen Leiste; ein neuer erst, wenn seit dem letzten Amazon-Kasten mindestens 5 andere Blöcke stehen.
		if (produkte > 0 && produkte < 5 && seitAmazon() >= 5) {
			var platz = document.createElement('section');
			platz.className = 'th-zusatz';
			platz.innerHTML = '<div class="sab-rn" data-o="s"></div>';
			leiste.appendChild(platz);
			if (passt()) {
				neu.push(platz);
				produkte++;
			} else {
				leiste.removeChild(platz);
			}
		}
	}
	// Nach dem vollständigen Laden nachmessen: nie länger als der Artikel.
	window.addEventListener('load', function () {
		while (neu.length && !passt()) {
			leiste.removeChild(neu.pop());
		}
		// Reicht der Vorrat nicht bis zum Artikelende (sehr lange Artikel), wandert der letzte Empfehlungsblock mit.
		var rest = neu.filter(function (e) { return e.querySelector('.th-mini'); }).pop();
		if (rest) {
			leiste.appendChild(rest);
			rest.style.position = 'sticky';
			rest.style.top = '7rem';
		}
	});
})();
