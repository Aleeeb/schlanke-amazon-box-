/* Spielt eine Theme-ZIP aus dem Repo ein. Auf /wp-admin/theme-install.php?upload in der Konsole:
   await themeEinspielen({commit:'…',version:'1.0.0-beta.179',sha:'…',erlaubt:['1.0.0-beta.177','1.0.0-beta.178']})
   Bricht ab, wenn die Prüfsumme nicht passt oder auf der Website eine andere (z. B. neuere) Version liegt. Leert danach den Varnish-Speicher. */
window.themeEinspielen = async ({ commit, version, sha, erlaubt }) => {
	const ver = async () => ((await fetch('/wp-content/themes/tierhilfe/style.css?nc=' + Date.now(), { cache: 'no-store' }).then(r => r.text())).match(/Version:\s*(\S+)/) || [])[1];
	const out = { host: location.host, vor: await ver() };
	if (!erlaubt.includes(out.vor)) return JSON.stringify({ ...out, abbruch: 'andere Version auf der Website' });
	const name = 'tierhilfe-' + version + '.zip';
	const b = await fetch('https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/' + commit + '/theme/' + name).then(r => r.arrayBuffer());
	const h = [...new Uint8Array(await crypto.subtle.digest('SHA-256', b))].map(x => x.toString(16).padStart(2, '0')).join('');
	if (h !== sha) return JSON.stringify({ ...out, abbruch: 'Prüfsumme' });
	const f = document.querySelector('form.wp-upload-form'), fd = new FormData(f);
	fd.set('themezip', new File([b], name, { type: 'application/zip' })); fd.set('install-theme-submit', '1');
	const d = new DOMParser().parseFromString(await fetch(f.action, { method: 'POST', body: fd, credentials: 'include' }).then(r => r.text()), 'text/html');
	const a = d.querySelector('a.update-from-upload-overwrite');
	if (!a) return JSON.stringify({ ...out, abbruch: 'kein Ersetzen-Link' });
	await fetch(a.getAttribute('href'), { credentials: 'include' }).then(r => r.text());
	out.nach = await ver();
	const p = document.querySelector('#wp-admin-bar-purge-varnish-cache-all a, #wp-admin-bar-purge-varnish-cache a');
	out.speicher = p ? (await fetch(p.href, { credentials: 'include' })).status : 'kein Knopf';
	return JSON.stringify(out);
};
