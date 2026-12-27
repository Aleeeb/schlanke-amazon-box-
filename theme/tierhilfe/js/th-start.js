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
		/* beta.171: Mit der Maus ist der Pfeil kein eigenes Ziel. Das Untermenue oeffnet beim Zeigen, ein Klick folgt dem Menuepunkt. */
		var a = li.querySelector(':scope > a');
		if (e.detail > 0 && a && a.getAttribute('href') !== '#' && li.parentNode.classList.contains('th-menue') && window.matchMedia('(min-width: 1100px) and (hover: hover) and (pointer: fine)').matches) {
			window.location.href = a.href;
			return;
		}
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

/* Nachtmodus: helle Karten im Inhalt automatisch abdunkeln, auch solche mit eigenem CSS. */
(function () {
  var wurzel = document.documentElement;
  var dunkelSystem = window.matchMedia('(prefers-color-scheme: dark)');
  function istNacht() {
    var m = wurzel.getAttribute('data-th-modus');
    return m === 'dunkel' || (m === 'auto' && dunkelSystem.matches);
  }
  function hell(farbe) {
    var z = (farbe.match(/[\d.]+/g) || []).map(Number);
    if (z.length < 3) { return false; }
    var f = farbe.indexOf('color(') === 0 ? 255 : 1;
    var alpha = z.length > 3 ? z[3] : 1;
    return alpha > 0.55 && (0.2126 * z[0] + 0.7152 * z[1] + 0.0722 * z[2]) * f > 185;
  }
  function pruefen() {
    var alle = document.querySelectorAll('.th-nachtkarte');
    Array.prototype.forEach.call(alle, function (e) { e.classList.remove('th-nachtkarte'); });
    if (!istNacht()) { return; }
    var liste = document.querySelectorAll('.th-haupt *, .th-seitenleiste *, .th-autor, .th-autor *');
    var treffer = [];
    Array.prototype.forEach.call(liste, function (e) {
      if (/^(IMG|VIDEO|SVG|PATH|IFRAME|CANVAS|PICTURE|SOURCE|OPTION)$/i.test(e.nodeName)) { return; }
      if (e.offsetWidth < 40 || e.offsetHeight < 14) { return; }
      if (/^(A|BUTTON)$/.test(e.nodeName) && e.offsetWidth < 320 && e.offsetHeight < 90) { return; }
      var s = getComputedStyle(e);
      var verlauf = s.backgroundImage.indexOf('gradient') > -1 && s.backgroundImage.indexOf('url(') === -1 &&
        (s.backgroundImage.match(/(rgba?|color)\([^)]*\)/g) || []).some(hell);
      if (hell(s.backgroundColor) || verlauf) { treffer.push(e); }
    });
    treffer.forEach(function (e) { e.classList.add('th-nachtkarte'); });
  }
  var warten;
  function spaeter() { clearTimeout(warten); warten = setTimeout(pruefen, 60); }
  new MutationObserver(spaeter).observe(wurzel, { attributes: true, attributeFilter: ['data-th-modus'] });
  if (dunkelSystem.addEventListener) { dunkelSystem.addEventListener('change', spaeter); }
  if (document.readyState === 'complete') { pruefen(); } else { document.addEventListener('DOMContentLoaded', pruefen); window.addEventListener('load', spaeter); }
  /* Nachträglich eingefügte Karten (z. B. Browser-Check) ebenfalls abdunkeln; höchstens zehnmal je Seite. */
  var haupt = document.querySelector('.th-haupt'), rest = 10;
  if (haupt) {
    var waechter = new MutationObserver(function (m) {
      if (!istNacht() || !m.some(function (x) { return x.addedNodes.length && x.addedNodes[0].nodeType === 1; })) { return; }
      if (!rest--) { waechter.disconnect(); return; }
      spaeter();
    });
    waechter.observe(haupt, { childList: true, subtree: true });
  }
}());
