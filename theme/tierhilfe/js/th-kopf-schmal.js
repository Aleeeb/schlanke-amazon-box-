/* Tierhilfe: Kopfzeile wird beim Scrollen schmal, unter der Maus wieder etwas größer (Option kopf_schmal). */
(function () {
	var k = document.querySelector('.th-kopf');
	if (!k || ['sticky', 'fixed'].indexOf(getComputedStyle(k).position) < 0) { return; }
	var knopf = k.querySelector('.th-menue-knopf');
	var warte;
	function offen() { return !!knopf && knopf.getAttribute('aria-expanded') === 'true' && knopf.offsetParent !== null; }
	function messen() {
		var war = k.className;
		var aus = document.createElement('style');
		aus.textContent = '.th-kopf,.th-kopf *{transition:none!important}';
		document.head.appendChild(aus);
		k.classList.remove('th-schmal', 'th-gross');
		var voll = k.getBoundingClientRect().height;
		k.classList.add('th-schmal');
		var schmal = k.getBoundingClientRect().height;
		k.classList.add('th-gross');
		var gross = k.getBoundingClientRect().height;
		k.className = war;
		k.style.setProperty('--th-diff', Math.max(0, voll - schmal) + 'px');
		k.style.setProperty('--th-diff-gross', Math.max(0, voll - gross) + 'px');
		aus.remove();
	}
	function pruefen() {
		if (offen()) { k.classList.remove('th-schmal'); return; }
		if (window.scrollY > 140) { k.classList.add('th-schmal'); } else if (window.scrollY < 10) { k.classList.remove('th-schmal'); }
	}
	function gross(an, nach) {
		clearTimeout(warte);
		warte = setTimeout(function () { k.classList.toggle('th-gross', an); }, nach);
	}
	if (!offen()) { messen(); }
	pruefen();
	window.addEventListener('scroll', pruefen, { passive: true });
	window.addEventListener('resize', function () { if (!offen()) { messen(); } pruefen(); });
	window.addEventListener('load', function () { if (!offen()) { messen(); } });
	if (knopf) { knopf.addEventListener('click', function () { setTimeout(pruefen, 0); }); }
	/* beta.171: Vergroessern nur, wenn die Maus auf freier Flaeche ruht. Auf Tag/Nacht-Knopf, Links und Suche bleibt alles still, sonst rutscht das Ziel weg. */
	k.addEventListener('pointerover', function (e) {
		if (e.pointerType !== 'mouse') { return; }
		if (e.target.closest('.th-modus-knopf,.th-drei-knopf,.th-kopf__suche')) { clearTimeout(warte); } else if (!k.classList.contains('th-gross')) { gross(true, 350); }
	});
	k.addEventListener('pointerleave', function () { gross(false, 300); });
	k.addEventListener('focusin', function (e) { if (e.target.matches(':focus-visible')) { gross(true, 0); } });
	k.addEventListener('focusout', function () { gross(false, 300); });
}());
