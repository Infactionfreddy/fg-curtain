/* FG Curtain – Verwaltung: Medienauswahl, passende Modi je Template, Link kopieren, Löschen bestätigen. */
(function ($) {
	'use strict';

	// Bild wählen / entfernen (Feldtyp image).
	$(document).on('click', '.fgc-bild-wahl', function (e) {
		e.preventDefault();
		var box = $(this).closest('.fgc-bild');
		var frame = wp.media({ title: 'Bild wählen', button: { text: 'Übernehmen' }, library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var url = (a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url);
			box.find('input[type=hidden]').val(a.id);
			box.find('img').attr('src', url).prop('hidden', false);
			box.find('.fgc-bild-weg').prop('hidden', false);
		});
		frame.open();
	});
	$(document).on('click', '.fgc-bild-weg', function (e) {
		e.preventDefault();
		var box = $(this).closest('.fgc-bild');
		box.find('input[type=hidden]').val('0');
		box.find('img').attr('src', '').prop('hidden', true);
		$(this).prop('hidden', true);
	});

	// Nur Modi anbieten, die das gewählte Template kann.
	function modi() {
		var opt = $('#fgc-template option:selected');
		if (!opt.length) { return; }
		var erlaubt = String(opt.data('modes') || '').split(' ');
		$('.fgc-mode').each(function () {
			var m = $(this).data('mode');
			var ok = m === 'off' || erlaubt.indexOf(m) !== -1;
			$(this).toggle(ok).next('br').toggle(ok);
			if (!ok && $(this).find('input').prop('checked')) { $('.fgc-mode[data-mode=off] input').prop('checked', true); }
		});
	}
	$(document).on('change', '#fgc-template', modi);
	$(modi);

	// Vorschau-Link kopieren.
	$(document).on('click', '.fgc-kopieren', function () {
		var feld = $('.fgc-link');
		var knopf = $(this);
		var fertig = function () { knopf.text('Kopiert'); setTimeout(function () { knopf.text('Kopieren'); }, 2000); };
		if (navigator.clipboard) { navigator.clipboard.writeText(feld.val()).then(fertig); } else { feld.trigger('select'); document.execCommand('copy'); fertig(); }
	});

	// Löschen bestätigen.
	$(document).on('click', '.fgc-loeschen', function (e) {
		if (!window.confirm('Template wirklich löschen?')) { e.preventDefault(); }
	});
}(jQuery));
