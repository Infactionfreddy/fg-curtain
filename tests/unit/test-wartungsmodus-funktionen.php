<?php
require __DIR__ . '/bootstrap.php';

use FGCurtain\Access;
use FGCurtain\Engine;
use FGCurtain\Gate;
use FGCurtain\Schedule;
use FGCurtain\Settings;

echo "Wartungsmodus-Funktionen:\n";
$maintenance = Gate::evaluate_self_test( 503, array(), '', 'maintenance' );
ok( $maintenance['ok'], 'Selbsttest akzeptiert Wartung mit HTTP 503' );
$coming = Gate::evaluate_self_test( 200, array( 'x-robots-tag' => 'noindex, nofollow' ), '', 'coming_soon' );
ok( $coming['ok'], 'Selbsttest akzeptiert Coming soon mit HTTP 200 und X-Robots-Tag' );
$new_shop = Gate::evaluate_self_test( 200, array(), '<meta name="robots" content="noindex, nofollow">', 'new_shop' );
ok( $new_shop['ok'], 'Selbsttest akzeptiert noindex-Meta in der Antwort' );
$missing_index = Gate::evaluate_self_test( 200, array(), '<html></html>', 'coming_soon' );
ok( ! $missing_index['ok'], 'Selbsttest beanstandet fehlendes noindex' );
$basic_auth = Gate::evaluate_self_test( 401, array(), '', 'maintenance' );
ok( $basic_auth['basic_auth'] && 'info' === $basic_auth['notice'] && false !== strpos( $basic_auth['message'], 'Basic-Auth' ), 'Selbsttest erkennt Basic-Auth als Hinweis statt Fehler' );

$settings = array( 'mode' => 'maintenance', 'end' => 0 );
ok( ! Schedule::long_running( $settings, 100, 100 + DAY_IN_SECONDS, 24 ), 'Langläufer-Schwelle greift erst nach mehr als 24 Stunden' );
ok( Schedule::long_running( $settings, 100, 100 + DAY_IN_SECONDS + 1, 24 ), 'Langläufer-Schwelle ist überschritten' );
ok( ! Schedule::long_running( array( 'mode' => 'off', 'end' => 0 ), 100, 100 + 90000, 24 ), 'Ausgeschalteter Modus ist kein Langläufer' );
ok( ! Schedule::long_running( array( 'mode' => 'maintenance', 'end' => 500 ), 100, 100 + 90000, 24 ), 'Modus mit geplantem Ende ist kein Langläufer' );
ok( ! Schedule::long_running( array( 'mode' => 'maintenance', 'start' => 100000, 'end' => 0 ), 100, 100 + 90000, 24 ), 'Noch nicht gestarteter Modus ist kein Langläufer' );

gleich( Settings::clean_http_url( 'https://example.test/rechtliches' ), 'https://example.test/rechtliches', 'HTTP(S)-URL wird akzeptiert' );
gleich( Settings::clean_http_url( 'javascript:alert(1)' ), '', 'Nicht-HTTP(S)-URL wird verworfen' );
gleich( Settings::clean_http_url( 'mailto:team@example.test' ), '', 'Mailto-URL wird verworfen' );
gleich( Settings::clean_http_url( 'https://user:secret@example.test/' ), '', 'URLs mit Zugangsdaten werden verworfen' );

$paths = Access::clean_allow_paths( "/mein-konto/\n/wp-json/wc/store/*\n/datenschutz/\n/bad/*/path\n/../privat/\n/*" );
gleich( $paths['paths'], array( '/mein-konto/', '/wp-json/wc/store/*', '/datenschutz/' ), 'Erlaubte Pfade und abschließender Wildcard werden behalten' );
gleich( $paths['invalid'], array( 4, 5, 6 ), 'Ungültige Wildcards, Traversal und freie Root werden gemeldet' );
ok( Access::allowed_path( '/wp-json/wc/store/cart', '/wp-json/wc/store/*' ), 'Abschließender Wildcard erlaubt den Pfad-Präfix' );
ok( ! Access::allowed_path( '/privat/', '/datenschutz/' ), 'Nicht konfigurierter Pfad bleibt gesperrt' );
ok( Access::allowed_path( '/wp-admin/options.php', '' ), 'Immer freie Admin-Pfade werden als frei angezeigt' );
$too_many = Access::clean_allow_paths( implode( "\n", array_fill( 0, 51, '/pfad/' ) ) );
ok( 1 === count( $too_many['invalid'] ) && 51 === $too_many['invalid'][0], 'Mehr als 50 Pfadzeilen werden verworfen' );

$system = array(
	'site_name' => 'Shop', 'site_url' => 'https://shop.example.test/', 'login_url' => 'https://shop.example.test/wp-login.php',
	'impressum_url' => 'https://shop.example.test/impressum/', 'datenschutz_url' => 'https://shop.example.test/datenschutz/',
	'social1_label' => 'Mastodon', 'social1_url' => 'https://social.example.test/@shop',
	'social2_label' => 'Instagram', 'social2_url' => 'https://instagram.example.test/shop',
	'mode' => 'coming_soon', 'ende' => '', 'year' => '2026', 'asset_base' => 'https://shop.example.test/templates/', 'image_urls' => array(),
);
foreach ( array( 'wartung', 'coming-soon', 'neuer-shop' ) as $template ) {
	$html = file_get_contents( dirname( __DIR__, 2 ) . '/templates/' . $template . '/index.html' );
	$out  = Engine::render( $html, array( 'fields' => array() ), array(), $system );
	ok( false !== strpos( $out, 'https://shop.example.test/impressum/' ) && false !== strpos( $out, 'https://shop.example.test/datenschutz/' ), $template . ': Rechtliche Links werden ausgegeben' );
	ok( false !== strpos( $out, 'Mastodon</a>' ) && false !== strpos( $out, 'rel="noopener noreferrer"' ), $template . ': Social-Link wird sicher ausgegeben' );
	$without_links = $system;
	$without_links['login_url'] = '';
	$without_links['impressum_url'] = '';
	$without_links['datenschutz_url'] = '';
	$without_links['social1_url'] = '';
	$without_links['social2_url'] = '';
	$empty = Engine::render( $html, array( 'fields' => array() ), array(), $without_links );
	ok( false === strpos( $empty, 'Anmelden</a>' ) && false === strpos( $empty, '>Impressum</a>' ) && false === strpos( $empty, 'Mastodon</a>' ), $template . ': leere optionale Links bleiben verborgen' );
}
ok( ! Access::allowed_path( '/mein-konto-geheim/', '/mein-konto/' ), 'Ohne Stern nur dieser Pfad und darunter' );
ok( Access::allowed_path( '/mein-konto/bestellung/5', '/mein-konto' ), 'Unterpfade eines Eintrags ohne Schrägstrich am Ende' );
ok( ! Access::allowed_path( '/mein-konto-geheim', '/mein-konto' ), 'Kein Präfix-Treffer ohne Stern' );
ok( Access::allowed_path( '/shop/hoodie', '/shop/*' ), 'Stern am Ende = Präfix' );
ok( ! Access::allowed_path( '/irgendwas/', '/*' ), 'Laufzeit: /* gibt nie alles frei' );
ok( ! Access::allowed_path( '/irgendwas/', '/' ), 'Laufzeit: / gibt nie alles frei' );
ok( ! Access::allowed_path( '/x', '/%2e%2e/*' ), 'Prozentzeichen im Eintrag wirkt nicht' );
fertig();
