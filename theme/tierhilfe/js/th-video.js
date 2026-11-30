/* Tierhilfe – Hero-Video nach dem Laden (Regeln: inc/hero.php); Pause-Knopf, hält außer Sicht an. */
(function () {
	var h = document.querySelector('.th-hero[data-th-video]'), n = navigator.connection || {}, d = h && h.dataset;
	if (!h || n.saveData || /2g/.test(n.effectiveType) || innerWidth < +d.thVideoAb || matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
	addEventListener('load', function () {
		setTimeout(function () {
			var v = document.createElement('video'), p = document.createElement('button'), an = false;
			var los = function (ja) { if (ja) { v.play().catch(function () {}); } else { v.pause(); } };
			v.className = 'th-hero__video';
			v.muted = v.loop = v.playsInline = v.autoplay = true;
			v.setAttribute('aria-hidden', 'true');
			[['webm', d.thWebm], ['mp4', d.thVideo]].forEach(function (q) {
				if (q[1]) { var s = document.createElement('source'); s.type = 'video/' + q[0]; s.src = q[1]; v.append(s); }
			});
			v.onplaying = function () { h.classList.add('ist-video'); };
			p.type = 'button';
			p.className = 'th-hero__pause';
			p.onclick = function () {
				an = !an;
				los(an);
				p.setAttribute('aria-pressed', !an);
				p.setAttribute('aria-label', an ? d.thPause : d.thAbspielen);
			};
			p.onclick();
			h.prepend(v);
			h.append(p);
			new IntersectionObserver(function (e) { if (an) { los(e[0].isIntersecting); } }).observe(h);
		}, 300);
	});
}());
