/*! Tierhilfe – Daumen hoch und Sortierung der Fotogalerien (Skript). Werte kommen als window.thGal aus inc/galerie-stimmen.php. */
(function () {
	var g = window.thGal;
	var gross = [].slice.call(document.querySelectorAll('.abg-gross'));
	if (!g || !gross.length) return;
	/* Wischen im großen Foto: nach links = nächstes, nach rechts = voriges. */
	var x0, y0;
	document.addEventListener('touchstart', function (e) {
		var o = e.target.closest && e.target.closest('.abg-gross');
		if (!o || e.touches.length !== 1) { x0 = null; return; }
		x0 = e.touches[0].clientX;
		y0 = e.touches[0].clientY;
	}, { passive: true });
	document.addEventListener('touchend', function (e) {
		var o = e.target.closest && e.target.closest('.abg-gross');
		if (!o || x0 === null || x0 === undefined) return;
		var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
		x0 = null;
		if (Math.abs(dx) < 50 || Math.abs(dx) < Math.abs(dy) * 1.5) return;
		var b = o.querySelectorAll('.abg-nav button');
		if (b.length > 2) b[dx < 0 ? 2 : 0].click();
	}, { passive: true });
	/* Beim Öffnen eines großen Fotos die nächsten zwei und das vorige schon laden, damit das Weiterschalten nicht wartet. */
	function vorladen(id) {
		var p = id && document.getElementById(id), i = p && p.querySelector('img');
		if (i) i.loading = 'eager';
		return p;
	}
	document.addEventListener('toggle', function (e) {
		var o = e.target;
		if (!o.classList || !o.classList.contains('abg-gross') || e.newState !== 'open') return;
		var b = o.querySelectorAll('.abg-nav button');
		if (b.length < 3) return;
		var n = vorladen(b[2].getAttribute('popovertarget'));
		var n2 = n && n.querySelectorAll('.abg-nav button')[2];
		if (n2) vorladen(n2.getAttribute('popovertarget'));
		vorladen(b[0].getAttribute('popovertarget'));
	}, true);
	var T = g.t || [];
	var admin = !!g.a;
	var gemerkt = {};
	try { gemerkt = JSON.parse(localStorage.getItem('thGal') || '{}') || {}; } catch (e) { gemerkt = {}; }

	function schluessel(p) {
		var i = p.querySelector('img');
		var m = i && /([^\/]+)\.[a-z0-9]+(\?.*)?$/i.exec(i.getAttribute('src') || '');
		return m ? m[1] : '';
	}
	var posten = [];
	gross.forEach(function (p) {
		var k = schluessel(p);
		var t = document.querySelector('.abg-top [popovertarget="' + p.id + '"].abg-k, .abg-klein [popovertarget="' + p.id + '"].abg-k');
		if (k && t) posten.push({ k: k, p: p, f: t.closest('figure'), c: t.closest('.abg-top, .abg-klein'), nav: p.querySelector('.abg-nav'), n: +(g.n && g.n[k]) || 0 });
	});
	if (!posten.length) return;
	var original = posten.slice();
	var liste = {};
	var gruppen = [];
	posten.forEach(function (x) {
		liste[x.k] = x;
		x.c0 = x.c;
		if (gruppen.indexOf(x.c) < 0) gruppen.push(x.c);
	});

	/* Jede Reihe (oben, Galerie) ordnet sich für sich; die Pfeile im großen Foto laufen durch alle sichtbaren Fotos. */
	/* Foto aus der Galerie auf Reihengröße bringen (größere Datei, Quellenangabe), wenn es nach oben aufsteigt. */
	function hochstufen(x) {
		if (x.hoch) return;
		x.hoch = true;
		var i = x.f.querySelector('img'), pi = x.p.querySelector('img');
		var c = (pi.getAttribute('srcset') || '').split(',').map(function (t) { return t.trim().split(/\s+/); }).filter(function (t) { return parseInt(t[1], 10) >= 700; })[0];
		i.removeAttribute('srcset');
		i.removeAttribute('sizes');
		i.src = c ? c[0] : pi.getAttribute('src');
		var m = /Foto: ([^\u00b7]+?)\s*\u00b7/.exec(x.p.textContent);
		if (m && !x.f.querySelector('.abg-c')) {
			var a = document.createElement('span');
			a.className = 'abg-c';
			a.textContent = 'Foto: ' + m[1];
			x.f.appendChild(a);
		}
	}
	/* Fotos aus der Galerie mit mindestens 3 Daumen steigen nach oben auf, wenn sie mehr haben als das schwächste Foto oben (von Dir nach vorn gestellte bleiben). */
	function aufsteiger() {
		original.forEach(function (x) { x.c = x.c0; });
		var oben = gruppen.filter(function (c) { return c.classList.contains('abg-top'); })[0];
		var unten = gruppen.filter(function (c) { return c.classList.contains('abg-klein'); })[0];
		if (!oben || !unten) return;
		var weg = g.w || [], fest = g.o || [];
		var schwach = original.filter(function (x) { return x.c0 === oben && fest.indexOf(x.k) < 0 && weg.indexOf(x.k) < 0; });
		schwach.sort(function (a, b) { return a.n - b.n || original.indexOf(b) - original.indexOf(a); });
		var stark = original.filter(function (x) { return x.c0 === unten && x.n >= 3 && weg.indexOf(x.k) < 0 && fest.indexOf(x.k) < 0; });
		stark.sort(function (a, b) { return b.n - a.n || original.indexOf(a) - original.indexOf(b); });
		stark.forEach(function (x) {
			var w = schwach[0];
			if (!w || x.n <= w.n) return;
			schwach.shift();
			x.c = oben;
			w.c = unten;
			hochstufen(x);
		});
	}
	function ordnen() {
		aufsteiger();
		var sichtbar = [];
		gruppen.forEach(function (c) {
			var teil = original.filter(function (x) { return x.c === c; });
			var vorn = (g.o || []).map(function (k) { return liste[k]; }).filter(function (x) { return x && x.c === c; });
			var rest = teil.filter(function (x) { return vorn.indexOf(x) < 0; });
			var mit = rest.filter(function (x) { return x.n > 0; });
			var ohne = rest.filter(function (x) { return x.n < 1; });
			mit.sort(function (a, b) { return b.n - a.n || original.indexOf(a) - original.indexOf(b); });
			var alle = vorn.concat(mit, ohne);
			var sicht = alle.filter(function (x) { return admin || (g.w || []).indexOf(x.k) < 0; });
			alle.forEach(function (x) {
				var aus = (g.w || []).indexOf(x.k) >= 0;
				x.f.classList.toggle('th-gal-aus', admin && aus);
				if (!admin && aus) { x.f.remove(); x.p.remove(); }
			});
			sicht.forEach(function (x) { c.appendChild(x.f); });
			sichtbar = sichtbar.concat(sicht);
		});
		sichtbar.forEach(function (x, i) {
			var z = sichtbar.length;
			var vor = sichtbar[(i + z - 1) % z], nach = sichtbar[(i + 1) % z];
			var b = x.nav.querySelectorAll('button');
			b[0].setAttribute('popovertarget', vor.p.id);
			b[1].setAttribute('popovertarget', x.p.id);
			b[2].setAttribute('popovertarget', nach.p.id);
			x.f.querySelector('.abg-k').setAttribute('aria-label', 'Foto ' + (i + 1) + ' vergrößern');
			var c = x.p.querySelector('figcaption');
			if (c && c.firstChild && c.firstChild.nodeType === 3) {
				c.firstChild.nodeValue = c.firstChild.nodeValue.replace(/Foto \d+ von \d+/, 'Foto ' + (i + 1) + ' von ' + z);
			}
		});
	}

	function senden(weg, daten) {
		var kopf = { 'Content-Type': 'application/json' };
		if (admin) kopf['X-WP-Nonce'] = g.a;
		return fetch(g.u + weg, { method: 'POST', headers: kopf, body: JSON.stringify(daten), credentials: admin ? 'same-origin' : 'omit' });
	}
	function knopf(x, text, tun) {
		var b = document.createElement('button');
		b.type = 'button';
		b.textContent = text;
		b.addEventListener('click', tun);
		x.nav.appendChild(b);
		return b;
	}
	function setze(x, daumen, n) {
		daumen.textContent = '👍' + (n > 0 ? ' ' + n : '');
		daumen.setAttribute('aria-label', T[0]);
		var da = !!gemerkt[g.p + ':' + x.k];
		daumen.setAttribute('aria-pressed', da ? 'true' : 'false');
		daumen.disabled = da;
	}
	posten.forEach(function (x) {
		var d = knopf(x, '', function () {
			if (gemerkt[g.p + ':' + x.k]) return;
			gemerkt[g.p + ':' + x.k] = 1;
			try { localStorage.setItem('thGal', JSON.stringify(gemerkt)); } catch (e) {}
			x.n += 1;
			setze(x, d, x.n);
			senden('daumen', { p: g.p, k: x.k }).catch(function () {});
		});
		setze(x, d, x.n);
		if (!admin) return;
		var vorn = knopf(x, T[1], function () { sortiere(x, 'vorn', vorn, T[1]); });
		var aus = knopf(x, (g.w || []).indexOf(x.k) >= 0 ? T[3] : T[2], function () {
			var ist = (g.w || []).indexOf(x.k) >= 0;
			sortiere(x, ist ? 'normal' : 'aus', aus, ist ? T[2] : T[3]);
		});
	});
	function sortiere(x, was, b, danach) {
		senden('sortierung', { p: g.p, k: x.k, a: was }).then(function (r) {
			if (!r.ok) throw 0;
			g.o = (g.o || []).filter(function (k) { return k !== x.k; });
			g.w = (g.w || []).filter(function (k) { return k !== x.k; });
			if (was === 'vorn') g.o.unshift(x.k);
			if (was === 'aus') g.w.push(x.k);
			b.textContent = T[4];
			ordnen();
			setTimeout(function () { b.textContent = danach; }, 1200);
		}).catch(function () { b.textContent = '!'; });
	}
	ordnen();
	var css = document.createElement('style');
	css.textContent = '.abg-gross{touch-action:pan-y pinch-zoom}.abg .abg-gross .abg-nav{flex-wrap:wrap;gap:8px}.abg .abg-gross .abg-nav button{white-space:nowrap;min-width:52px;padding:0 14px!important;font-size:15px!important;line-height:1.2!important}.abg-nav button[aria-pressed=true]{opacity:.75}.abg .th-gal-aus{opacity:.3}';
	document.head.appendChild(css);
})();
