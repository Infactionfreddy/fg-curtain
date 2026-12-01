<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Engine;
use FGCurtain\Package;

$root = dirname( __DIR__, 2 ) . '/templates';
$tmp  = sys_get_temp_dir() . '/fgc-bt-' . getmypid();
@mkdir( $tmp, 0777, true );
register_shutdown_function( static function () use ( $tmp ) { exec( 'rm -rf ' . escapeshellarg( $tmp ) ); } );
$sys = array( 'site_name' => 'Testseite', 'site_url' => 'https://x.test', 'login_url' => 'https://x.test/wp-login.php', 'mode' => 'maintenance', 'ende' => '', 'year' => '2026', 'asset_base' => 'https://x.test/t/', 'image_urls' => array( 3 => 'https://x.test/bild.webp' ) );
$soll_modi = array( 'wartung' => array( 'maintenance' ), 'coming-soon' => array( 'coming_soon' ), 'neuer-shop' => array( 'new_shop', 'coming_soon' ) );

foreach ( $soll_modi as $id => $modi ) {
	echo "$id:\n";
	$zip = "$tmp/$id.zip";
	$z   = new ZipArchive();
	$z->open( $zip, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$id", FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		$z->addFile( $f->getPathname(), substr( $f->getPathname(), strlen( "$root/$id/" ) ) );
	}
	$z->close();
	$v = Package::validate( $zip );
	ok( $v['ok'], "Paket gültig {$v['error']}" );
	gleich( $v['manifest']['modes'] ?? null, $modi, 'Modi' );
	$html = Engine::render( (string) file_get_contents( "$root/$id/index.html" ), $v['manifest'], array(), $sys );
	ok( false === strpos( $html, '{{' ), 'keine offenen Platzhalter' );
	ok( false !== strpos( $html, '<meta name="viewport"' ), 'viewport-Meta' );
	ok( false !== strpos( $html, 'lang="de"' ), 'lang="de"' );
	gleich( substr_count( $html, '<h1' ), 1, 'genau eine h1' );
	ok( false !== strpos( $html, 'window.FGC=' ), 'window.FGC eingesetzt' );
	ok( false !== strpos( $html, 'https://x.test/t/style.css' ) && false !== strpos( $html, 'https://x.test/t/script.js' ), 'style.css + script.js eingebunden' );
	ok( false === stripos( $html, 'fonts.googleapis' ) && false === stripos( $html, '//cdn' ), 'keine externen Ressourcen' );
	ok( is_file( "$root/$id/script.js" ), 'script.js vorhanden' );
	ok( (bool) preg_match( '/\[hidden\]\s*\{[^}]*display:\s*none\s*!important/', (string) file_get_contents( "$root/$id/style.css" ) ), 'hidden-Attribut wird von display-Regeln nicht überstimmt (Countdown ohne Datum unsichtbar)' );
}

echo "Funktionen:\n";
foreach ( array_keys( $soll_modi ) as $id ) {
	$m = json_decode( (string) file_get_contents( "$root/$id/template.json" ), true );
	$h = Engine::render( (string) file_get_contents( "$root/$id/index.html" ), $m, array( 'logo' => 3, 'logo_dunkel' => 3 ), $sys );
	ok( (bool) preg_match( '#<source srcset="https://x\.test/bild\.webp" media="\(prefers-color-scheme: dark\)">#', $h ), "$id: Logo für dunklen Modus" );
	ok( false === strpos( Engine::render( (string) file_get_contents( "$root/$id/index.html" ), $m, array( 'logo' => 3 ), $sys ), '<source' ), "$id: ohne Dunkel-Logo kein <source>" );
}
$mw = json_decode( (string) file_get_contents( "$root/wartung/template.json" ), true );
$hw = (string) file_get_contents( "$root/wartung/index.html" );
ok( false !== strpos( Engine::render( $hw, $mw, array( 'fortschritt' => 40 ), $sys ), '40%' ), 'Wartung: Fortschritt 40 → „40%“' );
ok( false === strpos( Engine::render( $hw, $mw, array( 'fortschritt' => 0 ), $sys ), 'class="fortschritt"' ), 'Wartung: Fortschritt 0 → kein Balken' );
$ms = json_decode( (string) file_get_contents( "$root/neuer-shop/template.json" ), true );
$hs = (string) file_get_contents( "$root/neuer-shop/index.html" );
gleich( substr_count( Engine::render( $hs, $ms, array( 'teaser1_bild' => 3, 'teaser1_text' => 'Hoodies' ), $sys ), 'class="kachel"' ), 1, 'Neuer Shop: nur Kachel 1 mit Bild' );
gleich( substr_count( Engine::render( $hs, $ms, array(), $sys ), 'class="kachel"' ), 0, 'Neuer Shop: ohne Bilder keine Kacheln' );
ok( false !== strpos( Engine::render( $hs, $ms, array( 'social' => true, 'instagram' => 'https://instagram.com/royals' ), $sys ), 'https://instagram.com/royals' ), 'Social-Link erscheint' );
ok( false === strpos( Engine::render( $hs, $ms, array( 'social' => false, 'instagram' => 'https://instagram.com/royals' ), $sys ), 'href="https://instagram.com' ), 'Social aus → kein Link' );
foreach ( array( 'coming-soon', 'neuer-shop' ) as $id ) {
	$m = json_decode( (string) file_get_contents( "$root/$id/template.json" ), true );
	ok( in_array( 'start', array_column( $m['fields'], 'key' ), true ), "$id hat Feld start (Countdown)" );
}
ok( false !== strpos( $hw, 'data-countdown="ende"' ), 'Wartung zählt bis zum geplanten Ende' );
ok( false !== strpos( $hs, 'data-countdown="start"' ), 'Neuer Shop zählt bis zur Eröffnung' );
fertig();
