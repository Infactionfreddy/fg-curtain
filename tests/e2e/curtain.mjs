// FG Curtain – End-to-End-Tests gegen eine laufende WordPress-Instanz (mit WooCommerce) – siehe tests/e2e/README.md.
// Umgebung: FGC_BASE (z. B. http://localhost:8088), FGC_WPCLI (Befehl für WP-CLI, z. B. "/pfad/local/wp"),
//           FGC_ADMIN_USER / FGC_ADMIN_PASS (Administrator), FGC_DEBUG_LOG (optional: Pfad zu debug.log).
// Verändert die Instanz (Einstellungen, Testbenutzer fgc-kunde/fgc-redakteur, Testtemplate e2e-test) und räumt am Ende auf.
import { chromium } from 'playwright';
import { execSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const BASE = process.env.FGC_BASE || 'http://localhost:8088';
const WPCLI = process.env.FGC_WPCLI;
const ADMIN = { user: process.env.FGC_ADMIN_USER, pass: process.env.FGC_ADMIN_PASS };
if (!WPCLI || !ADMIN.user || !ADMIN.pass) { console.error('FGC_WPCLI, FGC_ADMIN_USER, FGC_ADMIN_PASS setzen (siehe README)'); process.exit(2); }

let fails = 0, count = 0;
const check = (cond, name, extra = '') => { count++; if (!cond) fails++; console.log(`  ${cond ? '✔' : '✘'} ${name}${cond ? '' : ' ' + extra}`); };
const wp = (args) => execSync(`${WPCLI} ${args}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
const php = (code) => wp(`eval ${JSON.stringify(code)}`);
const setS = (obj) => php(`FGCurtain\\Settings::update(json_decode('${JSON.stringify(obj).replace(/'/g, "\\'")}', true)); FGCurtain\\Gate::instance()->tick();`);
const KPASS = 'Fgc-E2e-' + Math.random().toString(36).slice(2, 10) + '!9';

const browser = await chromium.launch({ channel: 'chrome' });
const ctx = async () => browser.newContext({ locale: 'de-DE' });
async function login(c, user, pass) {
	const p = await c.newPage();
	await p.goto(BASE + '/wp-login.php');
	await p.fill('#user_login', user); await p.fill('#user_pass', pass);
	await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
	return p;
}
async function get(c, url, opts = {}) {
	const r = await c.request.fetch(BASE + url, { maxRedirects: 0, failOnStatusCode: false, ...opts });
	return { status: r.status(), headers: r.headers(), body: await r.text() };
}
const h1 = (body) => (body.match(/<h1[^>]*>([^<]*)/) || [])[1] || '';

// ---------- Vorbereitung ----------
const log0 = process.env.FGC_DEBUG_LOG && fs.existsSync(process.env.FGC_DEBUG_LOG) ? fs.statSync(process.env.FGC_DEBUG_LOG).size : 0;
for (const [u, role] of [['fgc-kunde', 'customer'], ['fgc-redakteur', 'editor']]) {
	try { wp(`user delete ${u} --yes`); } catch { /* gab es nicht */ }
	wp(`user create ${u} ${u}@example.com --role=${role} --user_pass='${KPASS}'`);
}
const before = php('echo wp_json_encode(get_option("fgc_settings"));');
setS({ mode: 'maintenance', scope: 'site', template: 'wartung', start: 0, end: 0, ips: '', roles: ['administrator', 'editor', 'shop_manager'] });
const token = php('echo FGCurtain\\Settings::get("preview_token");');

try {
	console.log('Wartung, ganze Website:');
	const gast = await ctx();
	let r = await get(gast, '/');
	check(r.status === 503, 'Gast / → 503', r.status);
	check(/^\d+$/.test(r.headers['retry-after'] || ''), 'Retry-After gesetzt', r.headers['retry-after']);
	check(/no-cache|no-store/.test(r.headers['cache-control'] || ''), 'nicht cachebar');
	check(h1(r.body) === 'Wir sind gleich zurück', 'Wartungs-Template', h1(r.body));
	r = await get(gast, '/wp-login.php'); check(r.status === 200, 'Login erreichbar', r.status);
	r = await get(gast, '/wp-json/wp/v2/posts'); check(r.status === 503 && r.body.includes('fgc_gesperrt'), 'Gast-REST gesperrt', r.status);
	r = await get(gast, '/wp-json/wc/v3/wc_paypal/webhook', { method: 'POST', data: '{}' });
	check(r.status !== 503 && !r.body.includes('fgc_gesperrt') && !r.body.includes('<h1'), 'PayPal-Webhook passiert', r.status);
	r = await get(gast, '/?wc-api=WC_Gateway_Paypal'); check(r.status !== 503, '?wc-api= passiert', r.status);

	const admin = await ctx();
	const ap = await login(admin, ADMIN.user, ADMIN.pass);
	await ap.goto(BASE + '/');
	check(!(await ap.content()).includes('Wir sind gleich zurück'), 'Admin sieht die Website');
	check(await ap.locator('#wp-admin-bar-fgc-status').count() === 1, 'Adminleiste zeigt Hinweis');

	const kunde = await ctx();
	await login(kunde, 'fgc-kunde', KPASS);
	r = await get(kunde, '/'); check(r.status === 503, 'angemeldeter Kunde → Sperrseite', r.status);
	r = await get(kunde, '/wp-json/wp/v2/posts'); check(r.status === 503, 'angemeldeter Kunde ohne REST-Nonce → REST gesperrt', r.status);
	const restNonce = await ap.evaluate(() => (window.wpApiSettings && window.wpApiSettings.nonce) || '');
	await ap.goto(BASE + '/wp-admin/');
	const n2 = await ap.evaluate(() => (window.wpApiSettings && window.wpApiSettings.nonce) || '');
	r = await get(admin, '/wp-json/wp/v2/pages?per_page=1', { headers: { 'X-WP-Nonce': n2 || restNonce } });
	check(r.status === 200, 'Admin mit REST-Nonce (Editor) → REST frei', r.status);

	console.log('Vorschau-Link:');
	const vor = await ctx();
	const vp = await vor.newPage();
	await vp.goto(BASE + '/?fgc-vorschau=' + token);
	check(!vp.url().includes('fgc-vorschau'), 'Token aus der Adresse entfernt', vp.url());
	r = await get(vor, '/'); check(r.status === 200 && !r.body.includes('Wir sind gleich zurück'), 'mit Vorschau-Cookie → Website', r.status);
	check(/no-store/.test(r.headers['cache-control'] || ''), 'durchgelassene Seite nicht cachebar (sonst sehen alle sie)', r.headers['cache-control']);
	php('FGCurtain\\Settings::update(array("preview_token" => FGCurtain\\Settings::new_token()));');
	r = await get(vor, '/'); check(r.status === 503, 'neuer Schlüssel → altes Cookie ungültig', r.status);
	r = await get(await ctx(), '/?fgc-vorschau=falsch'); check(r.status === 503, 'falscher Schlüssel → Sperrseite', r.status);

	console.log('IP-Liste:');
	setS({ ips: '172.16.0.0/12\n192.168.0.0/16\n10.0.0.0/8\n127.0.0.1\n::1' });
	r = await get(await ctx(), '/'); check(r.status === 200, 'IP in Liste → Website', r.status);
	setS({ ips: '' });

	console.log('Neuer Shop, nur Shop:');
	setS({ mode: 'new_shop', template: 'neuer-shop', scope: 'shop' });
	r = await get(await ctx(), '/'); check(r.status === 200 && !r.body.includes('class="kicker">Neuer Shop<'), 'Startseite normal', h1(r.body));
	r = await get(await ctx(), '/shop/');
	check(r.status === 200 && r.body.includes('class="kicker">Neuer Shop<'), 'Shop → Neuer-Shop-Seite', `${r.status} ${h1(r.body)}`);
	check((r.headers['x-robots-tag'] || '').includes('noindex'), 'noindex gesetzt');
	// 1.2.0: Bestellen über die Schnittstelle ist mit dem Shop gesperrt (vorher offen).
	r = await get(await ctx(), '/wp-json/wc/store/v1/products');
	check(r.status === 403, 'Store-API Produkte → 403', r.status);
	r = await get(await ctx(), '/wp-json/wc/store/v1/cart');
	check(r.status === 403, 'Store-API Warenkorb → 403', r.status);
	r = await get(await ctx(), '/?wc-ajax=get_refreshed_fragments');
	check(r.body.includes('class="kicker">Neuer Shop<'), '?wc-ajax= → Sperrseite', r.status);
	r = await get(await ctx(), '/wp-json/wp/v2/pages');
	check(r.status === 200, 'WP-REST außerhalb des Shops bleibt offen', r.status);
	{
		const pid = String(php('echo (wc_get_products(array("type"=>"simple","status"=>"publish","limit"=>1,"return"=>"ids"))[0] ?? 0);')).trim();
		const c = await ctx();
		await get(c, '/?add-to-cart=' + pid);
		const ck = (await c.cookies()).map((x) => x.name);
		check(pid !== '0' && !ck.includes('woocommerce_items_in_cart'), '?add-to-cart= legt nichts in den Warenkorb', `id ${pid} ${ck.join(',')}`);
		// 1.2.1: freie Pfade und andere Schreibweisen öffnen das Kaufen nicht.
		const c2 = await ctx();
		await c2.request.post(BASE + '/wp-admin/admin-ajax.php', { form: { action: 'woocommerce_add_to_cart', product_id: pid, quantity: '1' }, failOnStatusCode: false });
		check(!(await c2.cookies()).some((x) => x.name === 'woocommerce_items_in_cart'), 'admin-ajax add_to_cart legt nichts in den Warenkorb');
		const rr = await c2.request.post(BASE + '/', { form: { rest_route: '/wc/store/v1/cart' }, failOnStatusCode: false });
		check(rr.status() === 403, 'POST rest_route=/wc/store/… → 403', rr.status());
		const rc = await c2.request.get(BASE + '/wp-json/WC/Store/v1/cart', { failOnStatusCode: false });
		check(rc.status() === 403 || rc.status() === 404, 'Store-API in anderer Schreibweise gesperrt', rc.status());
	}

	console.log('Nur Shop ohne WooCommerce:');
	wp('plugin deactivate woocommerce');
	try {
		r = await get(await ctx(), '/'); check(r.status === 200, 'Startseite normal', r.status);
		r = await get(await ctx(), '/shop/'); check(!r.body.includes('class="kicker">Neuer Shop<'), '/shop/ nicht gesperrt', r.status);
		await ap.goto(BASE + '/wp-admin/admin.php?page=fg-curtain&tab=status');
		check((await ap.content()).includes('WooCommerce ist nicht aktiv'), 'Admin-Hinweis ohne WooCommerce');
	} finally { wp('plugin activate woocommerce'); }

	console.log('Geplantes Ende:');
	setS({ mode: 'maintenance', template: 'wartung', scope: 'site', end: Math.floor(Date.now() / 1000) + 20 });
	r = await get(await ctx(), '/'); check(r.status === 503, 'vor dem Ende gesperrt', r.status);
	await new Promise((res) => setTimeout(res, 23000));
	r = await get(await ctx(), '/'); check(r.status === 200, 'nach dem Ende automatisch frei', r.status);
	check(php('echo FGCurtain\\Settings::get("mode");') === 'off', 'Modus steht auf off');
	check(php('echo get_option("fgc_cache_state");').startsWith('off|'), 'Cache-Zustand auf off (Cache geleert)');
	check(php('echo wp_json_encode(FGCurtain\\Log::all());').includes('Geplantes Ende erreicht'), 'Protokolleintrag');

	console.log('Redaktion:');
	setS({ mode: 'maintenance', template: 'wartung', end: 0 });
	const red = await ctx();
	const rp = await login(red, 'fgc-redakteur', KPASS);
	await rp.goto(BASE + '/wp-admin/admin.php?page=fg-curtain&tab=status');
	const tabs = await rp.locator('.nav-tab').allInnerTexts();
	check(tabs.length === 1 && tabs[0] === 'Inhalte', 'Redakteur sieht nur „Inhalte“', tabs.join(','));
	await rp.fill('#fgc-f-titel', 'Kurze Pause <3');
	await Promise.all([rp.waitForNavigation(), rp.click('#submit')]);
	check((await rp.content()).includes('Inhalte gespeichert'), 'Speichern bestätigt');
	r = await get(await ctx(), '/'); check(h1(r.body) === 'Kurze Pause &lt;3', 'Gast sieht neuen Titel (maskiert)', h1(r.body));
	const nonce = await rp.evaluate(async (b) => { const t = await (await fetch(b + '/wp-admin/admin.php?page=fg-curtain')).text(); return (t.match(/name="_wpnonce" value="([^"]+)"/) || [])[1]; }, BASE);
	const forb = await red.request.post(BASE + '/wp-admin/admin-post.php', { form: { action: 'fgc_save_status', _wpnonce: nonce || 'x', mode: 'off', template: 'wartung', scope: 'site' }, failOnStatusCode: false, maxRedirects: 0 });
	check(forb.status() === 403, 'Redakteur darf Modus nicht ändern', forb.status());
	check(php('echo FGCurtain\\Settings::get("mode");') === 'maintenance', 'Modus unverändert');

	console.log('Template-Upload:');
	const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'fgc-e2e-'));
	const src = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../templates/coming-soon');
	for (const [name, extra] of [['boese', 'evil.php'], ['gut', null]]) {
		const d = path.join(tmp, name); fs.mkdirSync(d);
		for (const f of fs.readdirSync(src)) fs.copyFileSync(path.join(src, f), path.join(d, f));
		const m = JSON.parse(fs.readFileSync(path.join(d, 'template.json'), 'utf8')); m.id = 'e2e-test'; m.name = 'E2E-Test';
		fs.writeFileSync(path.join(d, 'template.json'), JSON.stringify(m));
		if (extra) fs.writeFileSync(path.join(d, extra), '<?php echo 1;');
		execSync(`cd "${d}" && zip -qr ../${name}.zip .`);
	}
	await ap.goto(BASE + '/wp-admin/admin.php?page=fg-curtain&tab=templates');
	await ap.setInputFiles('input[name=paket]', path.join(tmp, 'boese.zip'));
	await Promise.all([ap.waitForNavigation(), ap.click('input[type=submit][value=Hochladen]')]);
	check((await ap.content()).includes('Dateityp nicht erlaubt: evil.php'), 'Paket mit PHP abgelehnt');
	check(php('echo is_dir(FGCurtain\\Templates::upload_root() . "/e2e-test") ? "ja" : "nein";') === 'nein', 'nichts entpackt');
	await ap.setInputFiles('input[name=paket]', path.join(tmp, 'gut.zip'));
	await Promise.all([ap.waitForNavigation(), ap.click('input[type=submit][value=Hochladen]')]);
	check(/Template „E2E-Test“ [\d.]+ installiert/.test(await ap.content()), 'gültiges Paket installiert');
	r = await get(await ctx(), '/wp-content/uploads/fg-curtain/e2e-test/style.css'); check(r.status === 200, 'Template-Assets erreichbar', r.status);
	php('FGCurtain\\Templates::delete("e2e-test");');
	fs.rmSync(tmp, { recursive: true, force: true });
} finally {
	php(`update_option("fgc_settings", json_decode(${JSON.stringify(before)}, true)); FGCurtain\\Gate::instance()->tick();`);
	for (const u of ['fgc-kunde', 'fgc-redakteur']) { try { wp(`user delete ${u} --yes`); } catch { /* */ } }
	await browser.close();
}

if (process.env.FGC_DEBUG_LOG && fs.existsSync(process.env.FGC_DEBUG_LOG)) {
	const neu = fs.readFileSync(process.env.FGC_DEBUG_LOG, 'utf8').slice(log0).split('\n').filter((l) => /PHP (Fatal|Warning|Notice|Deprecated)/.test(l) && /fg-curtain/.test(l));
	check(neu.length === 0, 'keine PHP-Meldungen aus fg-curtain', neu.slice(0, 3).join(' | '));
}
console.log(`${count - fails}/${count} bestanden`);
process.exit(fails ? 1 : 0);
