/*
 * Unterstützer-Kasten in der Seitenleiste (uh-box) anpassen, Stand 28.12.2026.
 * Im angemeldeten wp-admin der jeweiligen Seite ausführen (z. B. auf wp-admin/widgets.php).
 *   await uhUmbau(false)  -> nur anzeigen, was sich ändern würde
 *   await uhUmbau(true)   -> speichern; "vorher" im Ergebnis aufheben (zum Zurückstellen)
 * Rattenhilfe hat keinen uh-Kasten, dort kommt die Änderung mit 1AB SEO 0.22.7.
 */
(function (global) {
	var STERN = '<svg class="uh-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6.1L12 16.8 6.6 19.7l1.1-6.1-4.5-4.2 6.1-.8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';
	function de(name) {
		return 'Speichere Dir die Links gern als Lesezeichen. So kannst Du ' + name + ' auch beim nächsten Mal unterstützen, ohne Mehrkosten.';
	}
	var SEITEN = {
		'schneckenhilfe.de': { tip: de('Schneckenhilfe'), ersetze: [['darüber einkaufst', 'darüber bestellst'], ['ohnehin online einkaufst', 'ohnehin online bestellst']] },
		'federhilfe.de': { tip: de('Federhilfe'), ersetze: [['darüber einkaufst', 'darüber bestellst']] },
		'zeckenhilfe.de': { tip: de('Zeckenhilfe'), ersetze: [['darüber einkaufst', 'darüber bestellst']] },
		'hilftachtsam.de': { tip: de('Hilftachtsam'), ersetze: [['darüber einkaufst', 'darüber bestellst']] },
		'maulwurfhilfe.de': { tip: de('Maulwurfhilfe'), ersetze: [['darüber einkaufst', 'darüber bestellst'], ['>Bei Amazon einkaufen<', '>Über Amazon unterstützen<'], ['>Bei eBay einkaufen<', '>Über eBay unterstützen<'], ['<p>Hier kannst Du starten:</p>\n', '']] },
		'ayuda-babosas.com': {
			tip: 'Si lo deseas, guarda estos enlaces como marcador. Así puedes apoyar Ayuda-babosas también la próxima vez, sin coste adicional.',
			ersetze: [['Si compras a través de ellos', 'Si haces un pedido a través de ellos'], ['Si compras por Internet de todos modos', 'Si de todos modos vas a hacer un pedido por Internet'], ['>Comprar en Amazon<', '>Apoyar vía Amazon<'], ['>Comprar en eBay<', '>Apoyar vía eBay<']]
		},
		'aide-limaces.info': {
			tip: 'Si vous le souhaitez, enregistrez ces liens dans vos favoris. Vous pourrez ainsi soutenir Aide-Limaces la prochaine fois aussi, sans coût supplémentaire.',
			ersetze: [['Si vous achetez par leur intermédiaire', 'Si vous commandez par leur intermédiaire'], ['Si vous faites de toute façon des achats en ligne', 'Si vous commandez de toute façon en ligne']]
		},
		'slughelp.com': {
			tip: 'If you like, bookmark these links. That way you can support SlugHelp next time too, at no extra cost.',
			ersetze: [['If you purchase through them', 'If you order through them'], ['If you shop online anyway', 'If you are ordering online anyway']]
		}
	};

	/* Reine Textumformung; meldet, was nicht gefunden wurde. */
	function umbauen(html, plan) {
		var fehlt = [], neu = html;
		plan.ersetze.forEach(function (paar) {
			if (neu.indexOf(paar[0]) === -1) { fehlt.push(paar[0]); return; }
			neu = neu.split(paar[0]).join(paar[1]);
		});
		var tipRe = /<p class="uh-tip">[\s\S]*?<\/p>\n?/;
		if (!tipRe.test(neu) || neu.indexOf('<p class="uh-thanks">') === -1) {
			fehlt.push('uh-tip oder uh-thanks');
		} else {
			neu = neu.replace(tipRe, '');
			neu = neu.replace('<p class="uh-thanks">', function (m) { return '<p class="uh-tip">' + STERN + '<span>' + plan.tip + '</span></p>\n' + m; });
		}
		var links = function (s) { return (s.match(/href="[^"]*"/g) || []).join(); };
		if (links(html) !== links(neu)) { fehlt.push('ABBRUCH: Links haben sich geändert'); }
		return { neu: neu, fehlt: fehlt };
	}

	async function uhUmbau(speichern) {
		var host = location.hostname.replace(/^www\./, ''), plan = SEITEN[host];
		if (!plan) { return 'Kein Plan für ' + host; }
		var alle = await wp.apiFetch({ path: '/wp/v2/widgets?context=edit&per_page=100' });
		var treffer = alle.filter(function (w) {
			return w.sidebar !== 'wp_inactive_widgets' && w.instance && w.instance.raw && String(w.instance.raw.content).indexOf('uh-support') !== -1;
		});
		if (treffer.length !== 1) { return 'Erwartet genau einen Kasten, gefunden: ' + treffer.length; }
		var w = treffer[0], vorher = w.instance.raw.content, r = umbauen(vorher, plan);
		if (r.fehlt.length) { return { id: w.id, gespeichert: false, fehlt: r.fehlt, vorher: vorher }; }
		if (speichern) {
			await wp.apiFetch({ path: '/wp/v2/widgets/' + w.id, method: 'POST', data: { instance: { raw: { content: r.neu } } } });
		}
		return { id: w.id, gespeichert: !!speichern, vorher: vorher, nachher: r.neu };
	}

	global.uhUmbau = uhUmbau;
	if (typeof module !== 'undefined') { module.exports = { umbauen: umbauen, SEITEN: SEITEN }; }
})(typeof window !== 'undefined' ? window : globalThis);
