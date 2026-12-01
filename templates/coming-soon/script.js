/* FG Curtain – Countdown + automatisches Neuladen. Liest window.FGC (vom Plugin gesetzt). */
(function () {
	'use strict';
	var d = window.FGC || {};
	var box = document.querySelector('[data-countdown]');
	var info = document.querySelector('[data-countdown-info]');
	if (!box || !info) { return; }
	var quelle = box.getAttribute('data-countdown'); // "start" oder "ende"
	var wert = d[quelle] || (quelle === 'start' ? d.ende : '');
	var ziel = Date.parse(wert || '');
	if (!ziel || isNaN(ziel)) { return; }

	var teile = {};
	['tage', 'std', 'min', 'sek'].forEach(function (k) { teile[k] = box.querySelector('[data-t="' + k + '"]'); });
	var zweistellig = function (n) { return (n < 10 ? '0' : '') + n; };
	var label = info.getAttribute('data-label') || '';
	info.textContent = label + ' ' + new Date(ziel).toLocaleString('de-DE', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }) + ' Uhr';
	info.hidden = false;

	var zaehler;
	function fertig() {
		if (zaehler) { clearInterval(zaehler); }
		box.hidden = true;
		info.textContent = 'Gleich geht’s los …';
		// Erst nach 5 s neu laden, danach höchstens 10× im Minutentakt (falls die Sperre noch nicht aufgehoben ist).
		var n = 0;
		try { n = +(sessionStorage.getItem('fgc-neu') || 0); sessionStorage.setItem('fgc-neu', String(n + 1)); } catch (e) { /* privat-Modus */ }
		if (n < 10) { setTimeout(function () { location.reload(); }, n === 0 ? 5000 : 60000); }
	}
	function tick() {
		var rest = Math.max(0, Math.floor((ziel - Date.now()) / 1000));
		teile.tage.textContent = Math.floor(rest / 86400);
		teile.std.textContent = zweistellig(Math.floor(rest % 86400 / 3600));
		teile.min.textContent = zweistellig(Math.floor(rest % 3600 / 60));
		teile.sek.textContent = zweistellig(rest % 60);
		if (rest === 0) { fertig(); }
	}
	if (ziel <= Date.now()) { fertig(); return; }
	try { sessionStorage.removeItem('fgc-neu'); } catch (e) { /* privat-Modus */ }
	box.hidden = false;
	tick();
	zaehler = setInterval(tick, 1000);
}());
