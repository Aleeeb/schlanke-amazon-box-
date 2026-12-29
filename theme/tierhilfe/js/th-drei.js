/* Tierhilfe: dritter Kopf-Knopf (ABC-Test): a Unterstützen, b Teilen, c Größere Schrift. */
(function () {
	var d = document, w = window, knopf = d.querySelector('.th-drei-knopf');
	if (!knopf) { return; }

	var TEXTE = {
		de: { a: 'Unterstützen', b: 'Teilen', c: 'Größere Schrift', zu: 'Schließen', herz: 'Deine Unterstützung hält diese Seite am Leben', nichts: 'Wenn Du ohnehin bestellst: Über diese Links unterstützt Du uns, ohne Mehrkosten.', leiter: 'Zu den Partnerlinks', kopieren: 'Link kopieren', kopiert: 'Link kopiert', mail: 'Per E-Mail', ansicht: 'Darstellung', auto: 'Automatisch', hell: 'Hell', dunkel: 'Dunkel', stufe: ['normal', 'groß', 'sehr groß'] },
		es: { a: 'Apoyar', b: 'Compartir', c: 'Letra más grande', zu: 'Cerrar', herz: 'Tu apoyo mantiene viva esta web', nichts: 'Si vas a comprar de todos modos, con estos enlaces nos apoyas sin coste extra.', leiter: 'Ver los enlaces de afiliado', kopieren: 'Copiar enlace', kopiert: 'Enlace copiado', mail: 'Por correo', ansicht: 'Apariencia', auto: 'Automático', hell: 'Claro', dunkel: 'Oscuro', stufe: ['normal', 'grande', 'muy grande'] },
		fr: { a: 'Soutenir', b: 'Partager', c: 'Agrandir le texte', zu: 'Fermer', herz: 'Votre soutien fait vivre ce site', nichts: 'Si vous commandez de toute façon, ces liens nous soutiennent sans frais supplémentaires.', leiter: 'Voir les liens partenaires', kopieren: 'Copier le lien', kopiert: 'Lien copié', mail: 'Par e-mail', ansicht: 'Affichage', auto: 'Automatique', hell: 'Clair', dunkel: 'Sombre', stufe: ['normal', 'grand', 'très grand'] },
		en: { a: 'Support us', b: 'Share', c: 'Larger text', zu: 'Close', herz: 'Your support keeps this site going', nichts: 'If you are ordering anyway, these links support us at no extra cost.', leiter: 'See the affiliate links', kopieren: 'Copy link', kopiert: 'Link copied', mail: 'By e-mail', ansicht: 'Appearance', auto: 'Automatic', hell: 'Light', dunkel: 'Dark', stufe: ['normal', 'large', 'very large'] }
	};
	var T = TEXTE[(d.documentElement.lang || 'de').slice(0, 2)] || TEXTE.en;
	var FAKTOR = [1, 1.15, 1.3], SPEICHER = 'th-schrift';
	var SYMBOL = {
		a: '<path d="M12 20s-7-4.4-8.7-8.9C2.2 7.9 4.2 5 7.3 5c2 0 3.7 1.1 4.7 2.8C13 6.1 14.7 5 16.7 5c3.1 0 5.1 2.9 4 6.1C19 15.6 12 20 12 20z"/>',
		b: '<circle cx="18" cy="5" r="2.6"/><circle cx="6" cy="12" r="2.6"/><circle cx="18" cy="19" r="2.6"/><path d="M8.3 10.7l7.4-4.400M8.3 13.300l7.4 4.400"/>',
		c: '<path d="M2.5 19L8 5.500 13.500 19M4.600 14.500h6.800M14.500 19l3.500-8.500 3.500 8.500M15.800 16h4.400"/>'
	};

	function lesen() { try { return Math.max(0, Math.min(2, parseInt(localStorage.getItem(SPEICHER), 10) || 0)); } catch (e) { return 0; } }
	var stufe = lesen();
	var vorschau = (/[?&]th-drei=([abc])\b/.exec(location.search) || [])[1];
	// Wer große Schrift eingestellt hat, behält den AA-Knopf und zählt nicht mit.
	var variante = vorschau || (stufe ? 'c' : 'abc'.charAt(Math.floor(Date.now() / 86400000) % 3));
	var zaehlt = !vorschau && !stufe, gemeldet = {};

	function melden(ereignis) {
		if (!zaehlt || gemeldet[ereignis]) { return; }
		gemeldet[ereignis] = 1;
		d.dispatchEvent(new CustomEvent('th-drei', { detail: { v: variante, e: ereignis } }));
	}

	/* ---------- Große Schrift: Lesetext wächst, Überschriften halb so stark; Karten, Knöpfe, Bilder bleiben. ---------- */
	var SEL = ['p', 'li', 'blockquote', 'dd', 'dt', 'figcaption', 'td', 'th', 'summary', 'h2', 'h3', 'h4', 'h5', 'h6'].map(function (t) { return '.th-inhalt ' + t; }).join(',') + ',.th-seitenleiste p,.th-seitenleiste li,.th-artikel__kopf .th-titel';
	var NICHT = '[class*="sab-"],[class*="karte"],[class*="btn"],[class*="knopf"],.wp-block-button,.wp-block-buttons,.ab-dank,.dk-danke,nav,form,button,.th-toc-reihe,.th-toc,[class*="sh-"],[class*="hero"],article,.about,.cards,.card';
	var BEIWERK = 'a[class*="btn"],a[class*="button"],a[class*="knopf"],a[style*="999px"],button,[class*="sab-"],[class*="sh-"],img,picture,iframe,video,figure,table';
	var gross = [];
	function ausgenommen(e) {
		for (var x = e; x && !x.matches('.th-inhalt,.th-seitenleiste,.th-artikel__kopf,body'); x = x.parentElement) { if (x.matches(NICHT)) { return true; } }
		var tabelle = e.closest('table');
		return !!e.querySelector(BEIWERK) || !!(tabelle && tabelle.querySelector('img'));
	}
	// Alle Seiten: Alles mit eigenem Text im Hauptbereich und in der Seitenleiste wächst (auch Karten, Kacheln, Hero, Vortitel).
	// Nur Knöpfe, Menüs, Formulare, Reiter, Labels und Zusatz-Hinweise (cta/ebay) bleiben.
	var UEBERSICHT = true;
	var UEBERSICHT_NICHT = 'script,style,noscript,svg,button,nav,form,label,select,option,textarea,input,summary,[class*="btn"],[class*="knopf"],[class*="cta"],[class*="ebay"],[class*="th-drei"],[class*="th-modus"],[role="tab"],[role="button"],a[style*="999px"],.th-oben,.th-toc-reihe,.th-leiste,.th-sprachen,.wp-block-button,.screen-reader-text';
	// Nur bis <main>/<body> prüfen: Seiten-Klassen im body (z. B. „…-cta…“ im Vorlagennamen) dürfen nichts ausnehmen.
	function uebersichtAus(e) {
		for (var x = e; x && x !== d.body && x.tagName !== 'MAIN'; x = x.parentElement) { if (x.matches(UEBERSICHT_NICHT)) { return true; } }
		return false;
	}
	function uebersicht() {
		var treffer = [];
		Array.prototype.forEach.call(d.querySelectorAll('main *, .th-seitenleiste *'), function (e) {
			if (uebersichtAus(e)) { return; }
			var eigen = Array.prototype.some.call(e.childNodes, function (n) { return n.nodeType === 3 && n.nodeValue.trim().length > 1; });
			if (eigen) { treffer.push(e); }
		});
		return treffer;
	}
	function schrift(f) {
		gross.forEach(function (g) { g[0].style.fontSize = g[1]; g[0].style.maxWidth = g[2]; g[0].removeAttribute('data-th-gross'); });
		gross = [];
		if (f === 1) { return; }
		var elemente = Array.prototype.filter.call(d.querySelectorAll(SEL), function (e) { return !ausgenommen(e); });
		if (UEBERSICHT) {
			uebersicht().forEach(function (e) { if (elemente.indexOf(e) < 0) { elemente.push(e); } });
		}
		var liste = elemente.map(function (e) {
			var c = getComputedStyle(e);
			return [e, parseFloat(c.fontSize), c.maxWidth];
		});
		// Überschriften wachsen nur halb so stark (weniger Umbrüche), aber nie bleiben sie kleiner als der Lesetext.
		var absatz = liste.filter(function (l) { return l[0].tagName === 'P'; })[0], text = (absatz ? absatz[1] : 19) * f;
		liste.forEach(function (l) {
			var e = l[0], neu = /^H[1-6]$/.test(e.tagName) ? Math.max(l[1] * (1 + (f - 1) / 2), Math.min(l[1] * f, text)) : l[1] * f;
			gross.push([e, e.style.fontSize, e.style.maxWidth]);
			if (l[2] !== 'none' && l[2].indexOf('%') < 0) { e.style.maxWidth = l[2]; }
			e.setAttribute('data-th-gross', '');
			e.style.setProperty('font-size', Math.round(neu * 10) / 10 + 'px', 'important');
		});
	}
	if (stufe) { schrift(FAKTOR[stufe]); }
	var breite = w.innerWidth, warte;
	w.addEventListener('resize', function () {
		if (!stufe || w.innerWidth === breite) { return; }
		breite = w.innerWidth;
		clearTimeout(warte);
		warte = setTimeout(function () { schrift(FAKTOR[stufe]); }, 200);
	});

	/* ---------- Fenster unter dem Knopf ---------- */
	var fenster = null, anker = null, perMaus = false, rollStart = 0, auf, zuWarte;
	var MAUS = w.matchMedia('(hover:hover) and (pointer:fine)').matches;
	function el(name, klasse, text) {
		var e = d.createElement(name);
		if (klasse) { e.className = klasse; }
		if (text) { e.textContent = text; }
		return e;
	}
	function schliessen(fokus) {
		clearTimeout(zuWarte);
		if (!fenster) { return; }
		fenster.remove();
		fenster = null;
		if (anker.hasAttribute('aria-expanded')) { anker.setAttribute('aria-expanded', 'false'); }
		if (fokus) { anker.focus(); }
	}
	function oeffnen(titel, von, maus) {
		schliessen();
		anker = von || knopf;
		perMaus = !!maus;
		rollStart = w.scrollY;
		fenster = el('div', 'th-drei-fenster');
		fenster.setAttribute('role', 'dialog');
		fenster.setAttribute('aria-label', titel);
		var zu = el('button', 'th-drei-zu', '×');
		zu.type = 'button';
		zu.setAttribute('aria-label', T.zu);
		zu.addEventListener('click', function () { schliessen(true); });
		fenster.appendChild(zu);
		fenster.appendChild(el('p', 'th-drei-titel', titel));
		if (MAUS) {
			fenster.addEventListener('pointerenter', function () { clearTimeout(zuWarte); });
			fenster.addEventListener('pointerleave', weg);
		}
		d.body.appendChild(fenster);
		var r = anker.getBoundingClientRect(), breit = fenster.offsetWidth, platz = d.documentElement.clientWidth;
		fenster.style.top = Math.round(r.bottom + 8) + 'px';
		fenster.style.left = Math.round(Math.max(8, Math.min(r.right - breit, platz - breit - 8))) + 'px';
		if (anker.hasAttribute('aria-expanded')) { anker.setAttribute('aria-expanded', 'true'); }
		if (!maus) { zu.focus(); }
		return fenster;
	}
	// Maus weg: nur ein per Maus geöffnetes Fenster schließt sich von selbst.
	function weg() {
		clearTimeout(auf);
		clearTimeout(zuWarte);
		if (fenster && perMaus) { zuWarte = setTimeout(function () { schliessen(); }, 350); }
	}
	// Beim Drüberfahren öffnen (nur mit Maus; am Handy bleibt alles beim Antippen).
	function beimDrueber(von, zeigen) {
		if (!MAUS) { return; }
		von.addEventListener('pointerenter', function () {
			von.removeAttribute('title'); // Sonst liegt der Kurzhinweis über dem Fenster.
			clearTimeout(zuWarte);
			clearTimeout(auf);
			if (fenster && anker === von) { return; }
			auf = setTimeout(function () { zeigen(true); }, 120);
		});
		von.addEventListener('pointerleave', weg);
	}
	function reihe(f, text, href, aktion) {
		var a = el(href ? 'a' : 'button', 'th-drei-wahl', text);
		if (href) { a.href = href; a.target = '_blank'; a.rel = 'noopener'; } else { a.type = 'button'; }
		// Wer im Fenster etwas wählt, zählt als angeklickt und genutzt; bloßes Drüberfahren zählt nicht.
		a.addEventListener('click', function () { if (anker === knopf) { melden('c'); melden('s'); } if (aktion) { aktion(a); } });
		f.appendChild(a);
		return a;
	}
	function gewaehlt(a, ja) { a.setAttribute('aria-pressed', ja ? 'true' : 'false'); }

	/* ---------- a: Partnerlinks aus dem Unterstützer-Kasten der Seite ---------- */
	var KASTEN = '.uh-box,.ab-widget--affiliate';
	function kastenHolen() {
		var hier = d.querySelector(KASTEN);
		if (hier) { return Promise.resolve(hier); }
		var quellen = [];
		try { quellen = JSON.parse(knopf.getAttribute('data-quellen')) || []; } catch (e) {}
		return quellen.reduce(function (kette, url) {
			return kette.then(function (k) {
				return k || fetch(url).then(function (r) { return r.text(); }).then(function (h) {
					return new DOMParser().parseFromString(h, 'text/html').querySelector(KASTEN);
				}).catch(function () { return null; });
			});
		}, Promise.resolve(null));
	}
	function herz(maus) {
		var f = oeffnen(T.herz, knopf, maus);
		f.appendChild(el('p', '', T.nichts));
		kastenHolen().then(function (k) {
			if (fenster !== f) { return; }
			var links = k ? k.querySelectorAll('a.uh-btn,a.ab-btn') : [];
			Array.prototype.forEach.call(links, function (link) {
				var a = reihe(f, link.textContent.trim(), link.href);
				a.rel = link.rel || 'sponsored nofollow noopener';
				a.setAttribute('data-th-drei-link', '');
			});
			// Pflichthinweise wortgleich aus dem Kasten.
			var hinweis = k && k.querySelector('.uh-note,.ab-hinweis');
			if (hinweis) { f.appendChild(el('p', 'th-drei-klein', hinweis.textContent.trim())); }
			var amazon = k && Array.prototype.filter.call(k.querySelectorAll('p'), function (p) { return p !== hinweis && /Amazon[- ]?(Partner|Associate)|Partenaire Amazon|Afiliado de Amazon/i.test(p.textContent); })[0];
			if (amazon) { f.appendChild(el('p', 'th-drei-klein', amazon.textContent.trim())); }
			if (!links.length) {
				var quellen = [];
				try { quellen = JSON.parse(knopf.getAttribute('data-quellen')) || []; } catch (e) {}
				if (quellen[0]) { reihe(f, T.leiter, quellen[0]); }
			}
		});
	}

	/* ---------- b: Teilen ---------- */
	function teilen(maus) {
		var adresse = location.href.split('#')[0].replace(/([?&])th-drei=[abc]&?/, '$1').replace(/[?&]$/, ''), titel = d.title;
		if (navigator.share && w.matchMedia('(pointer:coarse)').matches) {
			navigator.share({ title: titel, url: adresse }).then(function () { melden('s'); }).catch(function () {});
			return;
		}
		var f = oeffnen(T.b, knopf, maus);
		reihe(f, T.kopieren, '', function (a) {
			if (navigator.clipboard) { navigator.clipboard.writeText(adresse).then(function () { a.textContent = T.kopiert; }); } else { w.prompt(T.kopieren, adresse); }
		});
		reihe(f, 'WhatsApp', 'https://wa.me/?text=' + encodeURIComponent(titel + ' ' + adresse));
		reihe(f, T.mail, 'mailto:?subject=' + encodeURIComponent(titel) + '&body=' + encodeURIComponent(adresse));
	}

	/* ---------- c: Schrift in drei Stufen ---------- */
	function beschriften() {
		var text = T[variante] + (variante === 'c' ? ' (' + T.stufe[stufe] + ')' : '');
		knopf.setAttribute('aria-label', text);
		knopf.title = text;
		knopf.setAttribute('data-stufe', stufe);
	}
	function setzen(neu) {
		stufe = neu;
		try { if (stufe) { localStorage.setItem(SPEICHER, stufe); } else { localStorage.removeItem(SPEICHER); } } catch (e) {}
		schrift(FAKTOR[stufe]);
		beschriften();
		if (MAUS) { knopf.removeAttribute('title'); }
		if (fenster && anker === knopf) { Array.prototype.forEach.call(fenster.querySelectorAll('.th-drei-wahl'), function (a, i) { gewaehlt(a, i === stufe); }); }
		melden('s');
	}
	function stufen(maus) {
		var f = oeffnen(T.c, knopf, maus);
		T.stufe.forEach(function (name, i) {
			gewaehlt(reihe(f, name.charAt(0).toUpperCase() + name.slice(1), '', function () { setzen(i); }), i === stufe);
		});
	}

	knopf.setAttribute('data-variante', variante);
	knopf.innerHTML = '<svg class="th-symbol" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + SYMBOL[variante] + '</svg>';
	if (variante === 'c') { knopf.removeAttribute('aria-haspopup'); knopf.removeAttribute('aria-expanded'); }
	beschriften();
	knopf.hidden = false;
	melden('i');

	knopf.addEventListener('click', function () {
		clearTimeout(auf);
		melden('c');
		if (variante === 'c') { setzen((stufe + 1) % 3); return; }
		if (fenster && anker === knopf) {
			if (perMaus) { perMaus = false; clearTimeout(zuWarte); } else { schliessen(); }
			return;
		}
		if (variante === 'a') { herz(); } else { teilen(); }
	});
	beimDrueber(knopf, variante === 'a' ? herz : variante === 'b' ? teilen : stufen);

	/* ---------- Hell/Dunkel: beim Drüberfahren alle drei zur Wahl ---------- */
	var modus = d.querySelector('.th-modus-knopf');
	// Der Schalter wechselt Auto → Hell → Dunkel. Für eine direkte Wahl wird der Vorgänger gemerkt und
	// einmal geklickt; so gelten Schalter-Skript und Zählung unverändert.
	var VORHER = { hell: 'auto', dunkel: 'hell', auto: 'dunkel' };
	function ansicht(maus) {
		var f = oeffnen(T.ansicht, modus, maus);
		['auto', 'hell', 'dunkel'].forEach(function (wert) {
			var a = reihe(f, T[wert], '', function () {
				if (modus.getAttribute('data-modus') !== wert) {
					try { if (VORHER[wert] === 'auto') { localStorage.removeItem('th-modus'); } else { localStorage.setItem('th-modus', VORHER[wert]); } } catch (e) {}
					modus.click();
					modus.removeAttribute('title');
				}
				schliessen();
			});
			gewaehlt(a, modus.getAttribute('data-modus') === wert);
		});
	}
	if (modus) {
		beimDrueber(modus, ansicht);
		modus.addEventListener('click', function () { clearTimeout(auf); schliessen(); });
	}

	d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { schliessen(true); } });
	d.addEventListener('click', function (e) { if (fenster && !fenster.contains(e.target) && !anker.contains(e.target)) { schliessen(); } });
	w.addEventListener('scroll', function () { if (fenster && Math.abs(w.scrollY - rollStart) > 80) { schliessen(); } }, { passive: true });
}());
