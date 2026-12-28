/* Setzt den dritten Kopf-Knopf vorab in eine laufende Seite ein (nur im eigenen Browser, ändert nichts an der Website).
   thDreiVorbereiten(basis) lädt Dateien von basis, thDreiEinsetzen(fensterDerSeite, variante, stufe) setzt ein. */
window.thDreiVorbereiten = async (basis) => {
	const txt = async u => (await fetch(u)).text();
	const css = await txt(basis + 'theme/tierhilfe/style.css');
	window.thDreiDateien = { js: await txt(basis + 'theme/tierhilfe/js/th-drei.js'), css: css.slice(css.indexOf('/* beta.192')) };
};
window.thDreiEinsetzen = (w, variante, stufe, quellen = []) => {
	const d = w.document, m = d.querySelector('.th-modus-knopf');
	if (!m) return false;
	d.querySelectorAll('.th-drei-knopf,.th-drei-fenster,#th-drei-css').forEach(e => e.remove());
	const st = d.createElement('style'); st.id = 'th-drei-css'; st.textContent = window.thDreiDateien.css; d.head.appendChild(st);
	m.insertAdjacentHTML('afterend', '<button type="button" class="th-drei-knopf" hidden></button>');
	m.nextElementSibling.setAttribute('data-quellen', JSON.stringify(quellen));
	try { stufe ? w.localStorage.setItem('th-schrift', stufe) : w.localStorage.removeItem('th-schrift'); } catch (e) {}
	const s = d.createElement('script');
	s.textContent = window.thDreiDateien.js.replace(/var vorschau = [^\n]*\n/, "var vorschau = '" + variante + "';\n");
	d.body.appendChild(s);
	return true;
};
