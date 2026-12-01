<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Access;
use FGCurtain\Ip;
use FGCurtain\Settings;

$salt = 'test-salz';
$set  = array_merge( Settings::defaults(), array( 'mode' => 'maintenance', 'preview_token' => str_repeat( 'a', 32 ), 'ips' => "203.0.113.0/24\n2001:db8::/32", 'allow_paths' => Settings::WEBHOOKS . "\n/api/status" ) );

function ctx( array $over = array() ) {
	return array_merge(
		array( 'path' => '/', 'query' => array(), 'logged_in' => false, 'roles' => array(), 'ip' => '198.51.100.1', 'preview_cookie' => '', 'salt' => 'test-salz', 'is_rest' => false, 'is_cli' => false, 'woo_active' => true, 'is_shop_page' => false, 'template_asset' => false ),
		$over
	);
}
function d( array $over, array $set ) {
	return Access::decide( ctx( $over ), $set );
}

echo "Gäste:\n";
gleich( d( array(), $set ), 'gate', 'Gast / → gate' );
foreach ( array( '/wp-login.php', '/wp-admin/', '/wp-admin/admin-ajax.php', '/wp-cron.php', '/robots.txt', '/favicon.ico' ) as $p ) {
	gleich( d( array( 'path' => $p ), $set ), 'pass', "Gast $p → pass" );
}
gleich( d( array( 'path' => '/wp-admin' ), $set ), 'pass', 'Gast /wp-admin ohne Schrägstrich → pass' );
gleich( d( array( 'path' => '/wp-login.php.html' ), $set ), 'gate', '/wp-login.php.html → gate (kein Präfix-Trick)' );

echo "Webhooks:\n";
gleich( d( array( 'path' => '/wc-api/paypal' ), $set ), 'pass', '/wc-api/paypal → pass' );
gleich( d( array( 'query' => array( 'wc-api' => 'WC_Gateway_Paypal' ) ), $set ), 'pass', '?wc-api= → pass' );
gleich( d( array( 'path' => '/wp-json/wc/v3/wc_paypal/webhook', 'is_rest' => true ), $set ), 'pass', 'PayPal-Webhook → pass' );
gleich( d( array( 'path' => '/wp-json/wc-stripe/v1/webhook', 'is_rest' => true ), $set ), 'pass', 'Stripe-Webhook → pass' );
gleich( d( array( 'path' => '/wp-json/wp/v2/posts', 'is_rest' => true ), $set ), 'gate', 'Gast REST posts → gate' );
gleich( d( array( 'path' => '/wc-api/../shop/' ), $set ), 'gate', '/wc-api/../shop/ → gate (Traversal)' );
gleich( d( array( 'path' => '/wc-api/%2e%2e/shop/' ), $set ), 'gate', 'kodiertes Traversal → gate' );
gleich( d( array( 'path' => '//wc-api/x' ), $set ), 'pass', 'doppelter Schrägstrich normalisiert → pass' );
gleich( d( array( 'path' => '/api/status' ), $set ), 'pass', 'eigener Zusatzpfad → pass' );

echo "Angemeldete:\n";
gleich( d( array( 'logged_in' => true, 'roles' => array( 'administrator' ) ), $set ), 'pass', 'Administrator → pass' );
gleich( d( array( 'logged_in' => true, 'roles' => array( 'customer' ) ), $set ), 'gate', 'Kunde → gate' );
gleich( d( array( 'logged_in' => true, 'roles' => array( 'subscriber' ) ), $set ), 'gate', 'Abonnent → gate' );
gleich( d( array( 'logged_in' => true, 'roles' => array( 'editor' ), 'is_rest' => true, 'path' => '/wp-json/wp/v2/pages/5' ), $set ), 'pass', 'Redakteur REST → pass' );
gleich( d( array( 'logged_in' => true, 'roles' => array( 'customer' ), 'is_rest' => true, 'path' => '/wp-json/wp/v2/posts' ), $set ), 'pass', 'angemeldeter Kunde REST → pass (REST für Angemeldete frei)' );
$ohne = array_merge( $set, array( 'roles' => array() ) );
gleich( d( array( 'logged_in' => true, 'roles' => array( 'administrator' ) ), $ohne ), 'pass', 'leere Rollenliste: Admin trotzdem pass' );
gleich( d( array( 'logged_in' => true, 'roles' => array( 'editor' ) ), $ohne ), 'gate', 'leere Rollenliste: Redakteur gate' );

echo "Vorschau-Link:\n";
$gut = Access::preview_cookie_value( str_repeat( 'a', 32 ), $salt );
gleich( d( array( 'preview_cookie' => $gut ), $set ), 'pass', 'gültiges Vorschau-Cookie → pass' );
gleich( d( array( 'preview_cookie' => Access::preview_cookie_value( str_repeat( 'b', 32 ), $salt ) ), $set ), 'gate', 'Cookie zu altem Token → gate' );
gleich( d( array( 'preview_cookie' => 'quatsch' ), $set ), 'gate', 'falsches Cookie → gate' );
ok( ! Access::preview_cookie_ok( $gut, str_repeat( 'a', 32 ), 'anderes-salz' ), 'anderes Salz → ungültig' );
ok( false === strpos( $gut, str_repeat( 'a', 32 ) ), 'Cookie enthält den Token nicht im Klartext' );

echo "IP-Liste:\n";
gleich( d( array( 'ip' => '203.0.113.7' ), $set ), 'pass', '203.0.113.7 in /24 → pass' );
gleich( d( array( 'ip' => '2001:db8::1' ), $set ), 'pass', '2001:db8::1 in /32 → pass' );
gleich( d( array( 'ip' => '198.51.100.1' ), $set ), 'gate', '198.51.100.1 → gate' );
ok( Ip::in_list( '10.0.0.5', '10.0.0.5, 192.168.0.0/16' ), 'Einzel-IP mit Komma-Liste' );
ok( ! Ip::in_list( 'kaputt', '0.0.0.0/0' ), 'ungültige IP nie in Liste' );
ok( ! Ip::in_list( '10.0.0.1', '10.0.0.0/33' ), 'ungültiges Präfix ignoriert' );
ok( Ip::in_list( '172.21.0.1', '172.16.0.0/12' ), '172.21.0.1 in 172.16.0.0/12' );

echo "Sonstiges:\n";
gleich( d( array( 'is_cli' => true ), $set ), 'pass', 'WP-CLI → pass' );
gleich( d( array( 'template_asset' => true ), $set ), 'pass', 'Template-Asset → pass' );
gleich( d( array(), array_merge( $set, array( 'mode' => 'off' ) ) ), 'pass', 'Modus off → pass' );

echo "Bereich nur Shop:\n";
$shop = array_merge( $set, array( 'scope' => 'shop' ) );
gleich( d( array( 'woo_active' => false, 'is_shop_page' => true ), $shop ), 'pass', 'ohne WooCommerce → nichts gesperrt' );
gleich( d( array( 'woo_active' => true, 'is_shop_page' => false ), $shop ), 'pass', 'Nicht-Shop-Seite → pass' );
gleich( d( array( 'woo_active' => true, 'is_shop_page' => true ), $shop ), 'gate', 'Shop-Seite → gate' );
fertig();
