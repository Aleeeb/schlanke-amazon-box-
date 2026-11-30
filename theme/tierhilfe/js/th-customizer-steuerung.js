/*
 * Tierhilfe – Customizer-Steuerleiste (nur für angemeldete Redakteure im Customizer).
 * 1. Farbpaket wählen: setzt alle Farbfelder auf die Werte des Pakets (danach frei änderbar).
 * 2. Export: „Herunterladen“ speichert das JSON aus dem Textfeld als Datei – im Browser, ohne Server-Anfrage.
 * 3. Größen-Hinweis: Video über 5 MB bzw. eigene Schrift über 60 KB → gelber Hinweis am Feld (Größe aus der Mediathek).
 * Daten: window.tierhilfePakete, window.tierhilfeSeite und window.tierhilfeGrenzen (aus inc/customizer.php).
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

	var grenzen = window.tierhilfeGrenzen || {};
	var groesse = function (bytes) {
		return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.round(bytes / 1024) + ' KB';
	};
	Object.keys(grenzen).forEach(function (id) {
		api(id, function (einstellung) {
			var pruefe = function (anhang) {
				api.control(id, function (feld) {
					feld.notifications.remove('th_gross');
					if (!anhang || !window.wp.media) { return; }
					var a = wp.media.attachment(anhang);
					a.fetch().then(function () {
						var bytes = a.get('filesizeInBytes') || 0;
						if (bytes > grenzen[id][0] && einstellung.get() === anhang) {
							feld.notifications.add(new api.Notification('th_gross', { type: 'warning', message: grenzen[id][1].replace('%s', groesse(bytes)) }));
						}
					});
				});
			};
			einstellung.bind(pruefe);
			api.bind('ready', function () { pruefe(einstellung.get()); });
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
