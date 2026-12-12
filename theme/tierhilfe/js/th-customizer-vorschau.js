/*
 * Tierhilfe – Live-Vorschau im Customizer (nur in der Vorschau geladen, nie für Besucher).
 * Setzt jede geänderte Design-Variable sofort auf <html>, ohne Neuladen.
 * Daten: window.tierhilfeWerte und window.tierhilfeSchriften (aus inc/customizer.php).
 */
(function (api) {
	var werte = window.tierhilfeWerte || {};
	var schriften = window.tierhilfeSchriften || {};
	var wurzel = document.documentElement;

	Object.keys(werte).forEach(function (schluessel) {
		var w = werte[schluessel];
		api('th_' + schluessel, function (einstellung) {
			einstellung.bind(function (neu) {
				var css = neu;
				if (w.typ === 'schrift') {
					css = schriften[neu] || schriften.system;
				} else if (w.typ === 'zahl') {
					css = neu + w.einheit;
				}
				wurzel.style.setProperty(w.var, css);
			});
		});
	});
}(wp.customize));
