/*
 * Tierhilfe – Customizer-Steuerleiste (nur für angemeldete Redakteure im Customizer).
 * 1. Farbpaket wählen: setzt alle Farbfelder auf die Werte des Pakets (danach frei änderbar).
 * 2. Export: „Herunterladen“ speichert das JSON aus dem Textfeld als Datei – im Browser, ohne Server-Anfrage.
 * Daten: window.tierhilfePakete und window.tierhilfeSeite (aus inc/customizer.php).
 */
(function (api) {
	var pakete = window.tierhilfePakete || {};

	api('th_farbpaket', function (einstellung) {
		einstellung.bind(function (neu) {
			var paket = pakete[neu];
			if (!paket) { return; }
			Object.keys(paket).forEach(function (schluessel) {
				var feld = api('th_' + schluessel);
				if (feld) { feld.set(paket[schluessel]); }
			});
		});
	});

	document.addEventListener('click', function (e) {
		if (!e.target.classList || !e.target.classList.contains('th-export-laden')) { return; }
		var feld = e.target.closest('li').querySelector('.th-export-text');
		var blob = new Blob([feld.value], { type: 'application/json' });
		var link = document.createElement('a');
		link.href = URL.createObjectURL(blob);
		link.download = 'tierhilfe-' + (window.tierhilfeSeite || 'einstellungen') + '.json';
		document.body.appendChild(link);
		link.click();
		setTimeout(function () { URL.revokeObjectURL(link.href); link.remove(); }, 500);
	});
}(wp.customize));
