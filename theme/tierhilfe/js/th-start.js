/* Tierhilfe – Frontend-Skript (defer, ohne jQuery, max. 3 KB): Handy-Menü, Untermenüs,
 * Kopf beim Scrollen, Hero-Video nach dem Laden. Ohne Skript bleibt alles benutzbar. */
(function () {
	var kopf = document.getElementById('th-kopf');
	if (kopf) {
		var knopf = kopf.querySelector('.th-menue-knopf');
		var auf = function (el, b, ja) {
			el.classList.toggle('ist-offen', ja);
			b.setAttribute('aria-expanded', ja ? 'true' : 'false');
		};
		var zu = function (ausser) {
			kopf.querySelectorAll('.th-menue > .ist-offen').forEach(function (x) {
				if (x !== ausser) { auf(x, x.querySelector('.th-unter-knopf'), false); }
			});
		};
		document.addEventListener('click', function (e) {
			if (!kopf.contains(e.target)) { zu(); }
		});
		knopf.addEventListener('click', function () {
			auf(kopf, knopf, !kopf.classList.contains('ist-offen'));
		});
		kopf.addEventListener('click', function (e) {
			var b = e.target.closest('.th-unter-knopf');
			if (!b) { return; }
			var li = b.parentNode;
			var ja = !li.classList.contains('ist-offen');
			zu(li);
			auf(li, b, ja);
		});
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') { return; }
			var li = kopf.querySelector('.th-menue > .ist-offen');
			if (li) { auf(li, li.querySelector('.th-unter-knopf'), false); li.querySelector('a').focus(); }
			else if (kopf.classList.contains('ist-offen')) { auf(kopf, knopf, false); knopf.focus(); }
		});
		var warte = false;
		window.addEventListener('scroll', function () {
			if (warte) { return; }
			warte = true;
			requestAnimationFrame(function () {
				kopf.classList.toggle('ist-gescrollt', window.scrollY > 40);
				warte = false;
			});
		}, { passive: true });
	}

	var hero = document.querySelector('[data-th-video]');
	if (!hero) { return; }
	var netz = navigator.connection || {};
	var ruhig = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	if (ruhig || netz.saveData || window.innerWidth < +hero.dataset.thVideoAb) { return; }
	window.addEventListener('load', function () {
		setTimeout(function () {
			var v = document.createElement('video');
			v.className = 'th-hero__video';
			v.muted = v.loop = v.playsInline = v.autoplay = true;
			v.setAttribute('aria-hidden', 'true');
			v.src = hero.dataset.thVideo;
			v.addEventListener('playing', function () { hero.classList.add('ist-video'); }, { once: true });
			hero.insertBefore(v, hero.firstChild);
			var p = document.createElement('button');
			p.type = 'button';
			p.className = 'th-hero__pause';
			p.setAttribute('aria-label', hero.dataset.thPause);
			p.setAttribute('aria-pressed', 'false');
			p.addEventListener('click', function () {
				var an = v.paused;
				if (an) { v.play(); } else { v.pause(); }
				p.setAttribute('aria-pressed', an ? 'false' : 'true');
				p.setAttribute('aria-label', an ? hero.dataset.thPause : hero.dataset.thAbspielen);
			});
			hero.appendChild(p);
		}, 300);
	});
}());
