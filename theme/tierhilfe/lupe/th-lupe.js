/*! Tierhilfe – Bildlupe (Skript). Texte kommen als window.thLupe aus inc/lupe.php. */
(function () {
	var links = document.querySelectorAll('figure.rh-hoch a.rh-zoom');
	if (!links.length) return;
	var texte = window.thLupe || ['', ''];
	var maus = window.matchMedia('(hover: hover) and (pointer: fine)');
	var lupe, feld, warte;

	function el(tag, cls) {
		var e = document.createElement(tag);
		e.className = cls;
		return e;
	}
	function zwischen(v, a, b) {
		return Math.max(a, Math.min(b, v));
	}
	/* Lupe wie im Online-Shop: Rahmen auf dem Bild, vergrößerter Ausschnitt links daneben. */
	function lupeAus() {
		clearTimeout(warte);
		warte = null;
		if (lupe) lupe.remove();
		if (feld) feld.remove();
		lupe = feld = null;
	}
	function lupeAn(a, x, y) {
		var r = a.querySelector('img').getBoundingClientRect();
		var breit = Math.min(520, r.left - 28);
		if (breit < 260) return;
		var hoch = Math.min(520, window.innerHeight - 16);
		lupe = el('div', 'rhz-lupe');
		feld = el('div', 'rhz-feld');
		feld.style.width = breit + 'px';
		feld.style.height = hoch + 'px';
		feld.style.left = (r.left - breit - 16) + 'px';
		feld.style.top = zwischen(r.top, 8, window.innerHeight - hoch - 8) + 'px';
		feld.style.backgroundImage = 'url("' + a.href + '")';
		document.body.appendChild(lupe);
		document.body.appendChild(feld);
		bewegen(a, x, y);
	}
	function bewegen(a, x, y) {
		if (!lupe) return;
		var r = a.querySelector('img').getBoundingClientRect();
		/* 1024 px ist die Breite der großen Datei, mindestens dreifach vergrößern. */
		var faktor = Math.max(3, 1024 / r.width);
		var b = Math.min(r.width, feld.offsetWidth / faktor);
		var h = Math.min(r.height, feld.offsetHeight / faktor);
		var lx = zwischen(x - r.left - b / 2, 0, r.width - b);
		var ly = zwischen(y - r.top - h / 2, 0, r.height - h);
		lupe.style.width = b + 'px';
		lupe.style.height = h + 'px';
		lupe.style.left = (r.left + lx) + 'px';
		lupe.style.top = (r.top + ly) + 'px';
		feld.style.backgroundSize = (r.width * faktor) + 'px ' + (r.height * faktor) + 'px';
		feld.style.backgroundPosition = (-lx * faktor) + 'px ' + (-ly * faktor) + 'px';
	}
	/* Große Ansicht nach Klick; zweiter Klick zoomt hinein. */
	function gross(a) {
		lupeAus();
		var img = a.querySelector('img');
		var box = el('div', 'rhz-gross');
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-label', img.alt || texte[0]);
		var zu = el('button', 'rhz-zu');
		zu.type = 'button';
		zu.setAttribute('aria-label', texte[1]);
		zu.textContent = '×';
		var flaeche = el('div', 'rhz-flaeche');
		var bild = document.createElement('img');
		bild.src = a.href;
		bild.alt = img.alt;
		var text = el('p', 'rhz-text');
		text.textContent = img.alt;
		flaeche.appendChild(bild);
		box.append(zu, flaeche, text);

		function schliessen() {
			document.removeEventListener('keydown', taste);
			document.documentElement.classList.remove('rhz-offen');
			box.remove();
			a.focus({ preventScroll: true });
		}
		function taste(e) {
			if (e.key === 'Escape') schliessen();
			if (e.key === 'Tab') { e.preventDefault(); zu.focus(); }
		}
		function schieben(px, py) {
			var f = flaeche.getBoundingClientRect();
			flaeche.scrollLeft = (flaeche.scrollWidth - f.width) * zwischen((px - f.left) / f.width, 0, 1);
			flaeche.scrollTop = (flaeche.scrollHeight - f.height) * zwischen((py - f.top) / f.height, 0, 1);
		}
		zu.addEventListener('click', schliessen);
		flaeche.addEventListener('click', function (e) {
			if (e.target !== bild) { schliessen(); return; }
			if (box.classList.toggle('ist-nah')) {
				bild.style.width = Math.round(Math.max(bild.naturalWidth, flaeche.clientWidth * 1.6)) + 'px';
				schieben(e.clientX, e.clientY);
			} else {
				bild.style.width = '';
			}
		});
		flaeche.addEventListener('mousemove', function (e) {
			if (maus.matches && box.classList.contains('ist-nah')) schieben(e.clientX, e.clientY);
		});
		document.addEventListener('keydown', taste);
		document.documentElement.classList.add('rhz-offen');
		document.body.appendChild(box);
		zu.focus();
	}
	links.forEach(function (a) {
		a.addEventListener('click', function (e) {
			if (e.metaKey || e.ctrlKey || e.shiftKey) return;
			e.preventDefault();
			e.stopPropagation();
			gross(a);
		});
		var x = 0, y = 0;
		a.addEventListener('mousemove', function (e) {
			if (!maus.matches) return;
			x = e.clientX;
			y = e.clientY;
			if (lupe) bewegen(a, x, y);
			else if (!warte) warte = setTimeout(function () { warte = null; lupeAn(a, x, y); }, 280);
		});
		/* Große Datei schon beim ersten Überfahren laden, damit die Lupe nicht leer bleibt. */
		a.addEventListener('mouseenter', function () {
			if (maus.matches) new Image().src = a.href;
		}, { once: true });
		a.addEventListener('mouseleave', lupeAus);
	});
	window.addEventListener('scroll', lupeAus, { passive: true });
})();
