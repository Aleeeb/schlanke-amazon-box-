/* Tierhilfe – Seitenleiste mitwachsen lassen: nur wenn sie neben dem Artikel steht. Läuft vor DOMContentLoaded,
   damit das Produkt-Skript (sab-rn) den zusätzlichen Platz mitnimmt: lädt beim Hinscrollen, nie doppelt. */
(function () {
	var leiste = document.querySelector('.th-seitenleiste');
	var spalte = document.querySelector('.th-spalte');
	var vorrat = document.getElementById('th-leiste-vorrat');
	if (!leiste || !spalte || !vorrat || leiste.getBoundingClientRect().left < spalte.getBoundingClientRect().right - 10) {
		return;
	}
	var reserve = null;
	var karten = [];
	function hoehe(el) {
		var k = Array.prototype.filter.call(el.children, function (e) { return e.offsetHeight; });
		return k.length ? k[k.length - 1].getBoundingClientRect().bottom - k[0].getBoundingClientRect().top : 0;
	}
	// Noch leere Produktplätze laden erst beim Hinscrollen: ihre spätere Höhe gleich mitrechnen.
	function passt() {
		var fest = reserve && reserve.style.position;
		if (reserve) {
			reserve.style.position = 'static';
		}
		var ok = passtOhne();
		if (reserve) {
			reserve.style.position = fest || '';
		}
		return ok;
	}
	function passtOhne() {
		var leer = Array.prototype.filter.call(leiste.querySelectorAll('.sab-rn'), function (e) { return !e.children.length; }).length;
		return hoehe(leiste) + leer * 540 <= hoehe(spalte);
	}
	var schon = {};
	Array.prototype.forEach.call(document.querySelectorAll('.th-seitenleiste a[href], .th-spalte a[href]'), function (a) {
		schon[a.pathname] = 1;
	});
	var links = Array.prototype.filter.call(vorrat.content.querySelectorAll('a'), function (a) {
		return !schon[new URL(a.getAttribute('href'), location.href).pathname];
	});
	var titel = vorrat.getAttribute('data-titel').split('|');
	var muster = leiste.querySelector('.widget_nav_menu h2, .widget_nav_menu h3, .widget h2, .widget h3');
	var produkte = leiste.querySelectorAll('.sab-rn').length;
	// Wie viele sichtbare Blöcke stehen seit dem letzten Amazon-Kasten (Produkt oder Amazon-Knopf)?
	var AMZ = '.sab-rn, .sab-wbtn, a[href*="amzn."], a[href*="amazon."]';
	function seitAmazon() {
		var n = 0;
		for (var e = reserve ? reserve.previousElementSibling : leiste.lastElementChild; e; e = e.previousElementSibling) {
			if (e.matches(AMZ) || e.querySelector(AMZ)) {
				return n;
			}
			if (e.offsetHeight || e.classList.contains('th-zusatz')) {
				n++;
			}
		}
		return n;
	}
	// Reserve ganz unten: angeheftet (sticky), nie höher als der sichtbare Bildschirm.
	var rv = document.getElementById('th-leiste-reserve');
	function reserveBauen() {
		if (!rv) {
			return;
		}
		reserve = document.createElement('div');
		reserve.className = 'th-reserve th-zusatz';
		var beliebt = rv.content.querySelector('.th-reserve__beliebt');
		if (beliebt && !leiste.querySelector('.th-top')) {
			beliebt = document.importNode(beliebt, true);
			Array.prototype.forEach.call(beliebt.querySelectorAll('a'), function (a) {
				if (schon[new URL(a.getAttribute('href'), location.href).pathname]) {
					a.parentNode.removeChild(a);
				}
			});
			if (beliebt.querySelector('a')) {
				karten.push(beliebt);
			}
		}
		// Kurzes Inhaltsverzeichnis aus den Zwischenüberschriften des Artikels.
		var kopfzeilen = Array.prototype.filter.call(spalte.querySelectorAll('article h2[id], .th-inhalt h2[id]'), function (h) {
			return h.offsetHeight && !h.closest('.th-toc, .th-weiterlesen, .comments-area');
		});
		if (kopfzeilen.length >= 3) {
			var toc = document.createElement('section');
			toc.className = 'widget th-widget th-reserve__toc-box';
			var t = document.createElement(muster ? muster.tagName : 'h2');
			t.className = muster ? muster.className : '';
			t.textContent = rv.getAttribute('data-toc');
			toc.appendChild(t);
			var ul = document.createElement('ul');
			ul.className = 'th-reserve__toc';
			kopfzeilen.slice(0, 8).forEach(function (h) {
				var li = document.createElement('li');
				var a = document.createElement('a');
				a.href = '#' + h.id;
				a.textContent = h.textContent.trim();
				li.appendChild(a);
				ul.appendChild(li);
			});
			toc.appendChild(ul);
			karten.push(toc);
		}
		var foto = rv.content.querySelector('.th-reserve__foto');
		if (foto) {
			karten.push(document.importNode(foto, true));
		}
		if (!karten.length) {
			reserve = null;
			return;
		}
		karten.forEach(function (k) { reserve.appendChild(k); });
		leiste.appendChild(reserve);
		// Das Inhaltsverzeichnis zeigt, wo man gerade liest.
		var anker = reserve.querySelectorAll('.th-reserve__toc a');
		if (anker.length && 'IntersectionObserver' in window) {
			var io = new IntersectionObserver(function (eintraege) {
				eintraege.forEach(function (e) {
					if (e.isIntersecting) {
						Array.prototype.forEach.call(anker, function (a) {
							a.classList.toggle('ist-hier', a.getAttribute('href') === '#' + e.target.id);
						});
					}
				});
			}, { rootMargin: '0px 0px -70% 0px' });
			Array.prototype.forEach.call(anker, function (a) {
				var h = document.getElementById(a.getAttribute('href').slice(1));
				if (h) {
					io.observe(h);
				}
			});
		}
	}
	// Sichtbar bleibt, was auf den Bildschirm passt: erst das Bild, dann Beliebte Artikel, zuletzt das Inhaltsverzeichnis.
	function reserveAnpassen() {
		if (!reserve) {
			return;
		}
		var oben = parseFloat(getComputedStyle(reserve).top) || 0;
		karten.forEach(function (k) { k.hidden = false; });
		var rang = karten.slice().sort(function (a, b) {
			var w = function (k) { return k.classList.contains('th-reserve__foto') ? 0 : k.classList.contains('th-reserve__beliebt') ? 1 : 2; };
			return w(a) - w(b);
		});
		for (var j = 0; j < rang.length && reserve.offsetHeight > window.innerHeight - oben - 16; j++) {
			rang[j].hidden = true;
		}
		reserve.hidden = !karten.some(function (k) { return !k.hidden; }) || reserve.offsetHeight > window.innerHeight - oben - 16;
	}
	reserveBauen();
	var neu = [];
	for (var i = 0; i < titel.length && links.length >= 2; i++) {
		var box = document.createElement('section');
		box.className = 'widget th-widget th-zusatz';
		var kopf = document.createElement(muster ? muster.tagName : 'h2');
		kopf.className = muster ? muster.className : '';
		kopf.textContent = titel[i];
		box.appendChild(kopf);
		links.splice(0, 4).forEach(function (a) { box.appendChild(document.importNode(a, true)); });
		leiste.insertBefore(box, reserve);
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
			leiste.insertBefore(platz, reserve);
			if (passt()) {
				neu.push(platz);
				produkte++;
			} else {
				leiste.removeChild(platz);
			}
		}
	}
	if (reserve && !passt()) {
		// Passt nicht einmal die Reserve unter den Artikel, entfällt sie (der Artikel ist dann kurz genug).
		leiste.removeChild(reserve);
		reserve = null;
	}
	// Nach dem vollständigen Laden nachmessen: nie länger als der Artikel.
	window.addEventListener('load', function () {
		reserveAnpassen();
		while (neu.length && !passt()) {
			leiste.removeChild(neu.pop());
		}
		if (reserve && !passt()) {
			reserve.hidden = true;
		}
	});
	var zeit = 0;
	window.addEventListener('resize', function () {
		clearTimeout(zeit);
		zeit = setTimeout(reserveAnpassen, 150);
	});
})();
