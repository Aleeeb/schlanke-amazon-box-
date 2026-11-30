/*
 * Tierhilfe – nur für die statische Vorschau (nicht Teil des Themes).
 * Kleine Leiste unten rechts: Farbpaket der acht Seiten umschalten, Seiten wechseln.
 * Direkt aufrufen: index.html#paket=feder (schnecke, feder, zecke, maulwurf, achtsam).
 * Die Farben sind eine Kopie aus inc/werte.php (tierhilfe_farbpakete); pruefung/pruefe-theme.php prüft den Gleichstand.
 */
(function () {
	var pakete = {
		schnecke: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#1d6b4a',
			farbe_akzent: '#f2b84b',
			farbe_akzent_text: '#2a1f00',
			farbe_flaeche: '#f4efe4',
			farbe_flaeche_2: '#e7efe7',
			farbe_fuss: '#173f30',
			farbe_fuss_text: '#e7f0ea',
		},
		feder: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#155a96',
			farbe_akzent: '#e8833a',
			farbe_akzent_text: '#2b1300',
			farbe_flaeche: '#eef3f8',
			farbe_flaeche_2: '#f6efe6',
			farbe_fuss: '#12395e',
			farbe_fuss_text: '#e6eef6',
		},
		zecke: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#4a6a1f',
			farbe_akzent: '#c8372d',
			farbe_akzent_text: '#ffffff',
			farbe_flaeche: '#f2f0e4',
			farbe_flaeche_2: '#eaf0e0',
			farbe_fuss: '#2b3f16',
			farbe_fuss_text: '#eef3e4',
		},
		maulwurf: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#6b4a2e',
			farbe_akzent: '#7bb662',
			farbe_akzent_text: '#10240a',
			farbe_flaeche: '#f5eee5',
			farbe_flaeche_2: '#eaf1e4',
			farbe_fuss: '#3a2818',
			farbe_fuss_text: '#f3ebe1',
		},
		achtsam: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#2f5aae',
			farbe_akzent: '#b9a6e3',
			farbe_akzent_text: '#1e1433',
			farbe_flaeche: '#f1f0f8',
			farbe_flaeche_2: '#f6f1ea',
			farbe_fuss: '#1e3566',
			farbe_fuss_text: '#e9eef9',
		},
	};
	var seiten = [
		['schnecke', 'schneckenhilfe.de, slughelp.com, ayuda-babosas.com, aide-limaces.info'],
		['feder', 'federhilfe.de'],
		['zecke', 'zeckenhilfe.de'],
		['maulwurf', 'maulwurfhilfe.de'],
		['achtsam', 'hilftachtsam.de']
	];
	var wurzel = document.documentElement;
	var setze = function (name) {
		var paket = pakete[name];
		Object.keys(paket).forEach(function (schluessel) {
			wurzel.style.setProperty('--th-' + schluessel.replace(/^farbe_/, '').replace(/_/g, '-'), paket[schluessel]);
		});
		try { localStorage.setItem('th-vorschau-paket', name); } catch (e) { /* ohne Speicher geht es auch */ }
	};
	var leiste = document.createElement('div');
	leiste.className = 'vorschau-leiste';
	var html = '<label>Farbpaket <select>';
	seiten.forEach(function (s) { html += '<option value="' + s[0] + '" title="' + s[1] + '">' + s[0].charAt(0).toUpperCase() + s[0].slice(1) + '</option>'; });
	html += '</select></label><nav><a href="index.html">Start</a><a href="beitrag.html">Beitrag</a><a href="archiv.html">Archiv</a><a href="leinwand.html">Leinwand</a></nav>';
	leiste.innerHTML = html;
	document.body.appendChild(leiste);
	var auswahl = leiste.querySelector('select');
	var gemerkt = 'schnecke';
	try { gemerkt = localStorage.getItem('th-vorschau-paket') || 'schnecke'; } catch (e) { /* leer */ }
	var aus_adresse = location.hash.match(/paket=(\w+)/);
	if (aus_adresse && pakete[aus_adresse[1]]) { gemerkt = aus_adresse[1]; }
	auswahl.value = gemerkt;
	setze(gemerkt);
	auswahl.addEventListener('change', function () { setze(auswahl.value); });
}());
