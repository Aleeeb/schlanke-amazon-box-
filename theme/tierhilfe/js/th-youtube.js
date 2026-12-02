/* Tierhilfe – YouTube-Video erst beim Klick laden (iFrame auf der Seite, datensparsam). Markup: inc/einbettung.php */
document.addEventListener('click', function (e) {
	var b = e.target.closest && e.target.closest('.rh-yt__knopf');
	if (!b) { return; }
	var d = b.parentNode, f = document.createElement('iframe');
	f.src = 'https://www.youtube-nocookie.com/embed/' + d.dataset.id + '?autoplay=1&rel=0&playsinline=1';
	f.title = d.dataset.title || 'YouTube';
	f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
	f.allowFullscreen = true;
	f.referrerPolicy = 'strict-origin-when-cross-origin';
	b.replaceWith(f);
	f.focus();
});
