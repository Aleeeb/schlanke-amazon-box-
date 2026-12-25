/* Tierhilfe – Frontend-Skript (defer, ohne jQuery): Handy-Menü, Untermenüs, Kopf beim Scrollen.
 * Video: js/th-video.js. Ohne Skript bleibt alles benutzbar. */
(function () {
	var kopf = document.getElementById('th-kopf');
	if (!kopf) { return; }
	var knopf = kopf.querySelector('.th-menue-knopf');
	var auf = function (el, b, ja) {
		el.classList.toggle('ist-offen', ja);
		b.setAttribute('aria-expanded', ja);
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
	/* Breite Untermenüs stehen direkt unter ihrem Menüpunkt und ragen nie aus dem Fenster. */
	var nav = kopf.querySelector('.th-nav');
	var lege = function () {
		if (!nav) { return; }
		var breit = window.matchMedia('(min-width: 1100px)').matches;
		kopf.querySelectorAll('.th-menue > li > .sub-menu').forEach(function (m) {
			var li = m.parentNode;
			if (window.getComputedStyle(li).position !== 'static' || !breit) { m.style.left = ''; m.style.right = ''; return; }
			var n = nav.getBoundingClientRect();
			var links = Math.min(li.getBoundingClientRect().left - n.left, n.width - m.offsetWidth);
			m.style.left = Math.max(links, 16 - n.left) + 'px';
			m.style.right = 'auto';
		});
	};
	lege();
	window.addEventListener('load', lege);
	window.addEventListener('resize', lege);
	kopf.addEventListener('pointerover', lege);
	kopf.addEventListener('focusin', lege);
}());

/* Seitenleiste nicht länger als der Inhalt: überzählige Widgets von unten ausblenden (Suche und „Beliebte Artikel“ bleiben). */
(function(){
var sb=document.querySelector('.th-seitenleiste');
if(!sb)return;
var col=sb.parentElement.querySelector('.th-spalte');
function passe(){
var w=[].filter.call(sb.children,function(e){return !e.matches('.th-beliebt,.widget_search,script,style')});
w.forEach(function(e){e.classList.remove('th-zuviel')});
if(!col||innerWidth<960)return;
/* Höhe des Inhalts ohne die durch die Seitenleiste gestreckte Spalte */
sb.style.display='none';var k=col.lastElementChild,h=k?k.getBoundingClientRect().bottom-col.getBoundingClientRect().top:0;sb.style.display='';
var fest=0;[].forEach.call(sb.children,function(e){if(e.matches('.th-beliebt,.widget_search'))fest+=e.offsetHeight+24});
var summe=fest;
w.forEach(function(e){var x=e.offsetHeight+24;if(summe+x>h)e.classList.add('th-zuviel');else summe+=x});
}
addEventListener('load',passe);
var t;addEventListener('resize',function(){clearTimeout(t);t=setTimeout(passe,200)});
}());
