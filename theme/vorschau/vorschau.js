/*
 * Tierhilfe – nur für die statische Vorschau (nicht Teil des Themes).
 * Kleine Leiste unten rechts: Farbpaket der acht Seiten umschalten, Seiten wechseln.
 * Direkt aufrufen: index.html#paket=feder (schnecke, feder, zecke, maulwurf, maulwurf_petrol, maulwurf_schiefer, achtsam).
 * Schrift: index.html#schrift=fraunces-nunito (system, fraunces-nunito, fraunces-inter, nunito, inter).
 * Mit #leiste=aus ohne Leiste (für Bilder und die Seite maulwurf-varianten.html).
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
		maulwurf_petrol: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#17605a',
			farbe_akzent: '#dda15e',
			farbe_akzent_text: '#2b1a05',
			farbe_flaeche: '#edf3f1',
			farbe_flaeche_2: '#f6efe4',
			farbe_fuss: '#0f3a37',
			farbe_fuss_text: '#e3f0ed',
		},
		maulwurf_schiefer: {
			farbe_leit_text: '#ffffff',
			farbe_hintergrund: '#fffcf7',
			farbe_text: '#1f2a24',
			farbe_text_leise: '#545e58',
			farbe_linie: '#e2dccf',
			farbe_leit: '#4f565d',
			farbe_akzent: '#7bb662',
			farbe_akzent_text: '#10240a',
			farbe_flaeche: '#f1efeb',
			farbe_flaeche_2: '#eaf1e4',
			farbe_fuss: '#2c3136',
			farbe_fuss_text: '#eceae6',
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
		['maulwurf', 'maulwurfhilfe.de (Variante Erdbraun)'],
		['maulwurf_petrol', 'maulwurfhilfe.de (Variante Petrol)'],
		['maulwurf_schiefer', 'maulwurfhilfe.de (Variante Schiefer)'],
		['achtsam', 'hilftachtsam.de']
	];
	var stapel = {
		system: 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
		fraunces: '"Fraunces TH",Georgia,serif',
		nunito: '"Nunito TH",system-ui,sans-serif',
		inter: '"Inter TH",system-ui,sans-serif'
	};
	var schriften = {
		system: ['system', 'system', 'Systemschrift'],
		'fraunces-nunito': ['fraunces', 'nunito', 'Fraunces + Nunito'],
		'fraunces-inter': ['fraunces', 'inter', 'Fraunces + Inter'],
		nunito: ['nunito', 'nunito', 'Nunito'],
		inter: ['inter', 'inter', 'Inter']
	};
	var wurzel = document.documentElement;
	var schrift = function (name) {
		var s = schriften[name] || schriften.system;
		wurzel.style.setProperty('--th-schrift-titel', stapel[s[0]]);
		wurzel.style.setProperty('--th-schrift-text', stapel[s[1]]);
		if (/leiste=aus/.test(location.hash)) { return; }
		try { localStorage.setItem('th-vorschau-schrift', name); } catch (e) { /* ohne Speicher geht es auch */ }
	};
	var setze = function (name) {
		var paket = pakete[name];
		Object.keys(paket).forEach(function (schluessel) {
			wurzel.style.setProperty('--th-' + schluessel.replace(/^farbe_/, '').replace(/_/g, '-'), paket[schluessel]);
		});
		if (/leiste=aus/.test(location.hash)) { return; }
		try { localStorage.setItem('th-vorschau-paket', name); } catch (e) { /* ohne Speicher geht es auch */ }
	};
	var leiste = document.createElement('div');
	leiste.className = 'vorschau-leiste';
	var html = '<label>Farbpaket <select>';
	seiten.forEach(function (s) { html += '<option value="' + s[0] + '" title="' + s[1] + '">' + (s[0].charAt(0).toUpperCase() + s[0].slice(1)).replace('_', ' – ') + '</option>'; });
	html += '</select></label><label>Schrift <select class="vorschau-schrift">';
	Object.keys(schriften).forEach(function (k) { html += '<option value="' + k + '">' + schriften[k][2] + '</option>'; });
	html += '</select></label><nav><a href="index.html">Start</a><a href="beitrag.html">Beitrag</a><a href="archiv.html">Archiv</a><a href="leinwand.html">Leinwand</a><a href="video-kopf.html">Video-Kopf</a><a href="maulwurf-varianten.html">Maulwurf ×3</a></nav>';
	leiste.innerHTML = html;
	if (!/leiste=aus/.test(location.hash)) { document.body.appendChild(leiste); }
	var auswahl = leiste.querySelector('select');
	var gemerkt = 'schnecke';
	try { gemerkt = localStorage.getItem('th-vorschau-paket') || 'schnecke'; } catch (e) { /* leer */ }
	var aus_adresse = location.hash.match(/paket=(\w+)/);
	if (aus_adresse && pakete[aus_adresse[1]]) { gemerkt = aus_adresse[1]; }
	auswahl.value = gemerkt;
	setze(gemerkt);
	auswahl.addEventListener('change', function () { setze(auswahl.value); });
	var schrift_auswahl = leiste.querySelector('.vorschau-schrift');
	var schrift_gemerkt = 'system';
	try { schrift_gemerkt = localStorage.getItem('th-vorschau-schrift') || 'system'; } catch (e) { /* leer */ }
	var schrift_adresse = location.hash.match(/schrift=([\w-]+)/);
	if (schrift_adresse && schriften[schrift_adresse[1]]) { schrift_gemerkt = schrift_adresse[1]; }
	schrift_auswahl.value = schrift_gemerkt;
	schrift(schrift_gemerkt);
	schrift_auswahl.addEventListener('change', function () { schrift(schrift_auswahl.value); });
}());
