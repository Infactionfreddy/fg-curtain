<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Updater;

echo "Release-Auswertung:\n";
$base = 'https://github.com/Infactionfreddy/wp-wartungsmodus/releases/download/v1.2.3/';
$ok   = array( 'tag_name' => 'v1.2.3', 'html_url' => 'https://github.com/x', 'body' => "Requires PHP: 8.0\nTested up to: 6.8", 'assets' => array(
	array( 'name' => 'wp-wartungsmodus-1.2.3.zip', 'browser_download_url' => $base . 'wp-wartungsmodus-1.2.3.zip' ),
	array( 'name' => 'wp-wartungsmodus-1.2.3.zip.sig', 'browser_download_url' => $base . 'wp-wartungsmodus-1.2.3.zip.sig' ),
) );
$r = Updater::instance()->parse_release( $ok );
ok( $r && '1.2.3' === $r['version'] && '8.0' === $r['requires_php'] && '6.8' === $r['tested'], 'Gültiges Release erkannt (Version, Anforderungen)' );
$no_sig = $ok; array_pop( $no_sig['assets'] );
ok( null === Updater::instance()->parse_release( $no_sig ), 'Release ohne Signatur wird ignoriert' );
$foreign = $ok; $foreign['assets'][0]['browser_download_url'] = 'https://github.com/evil/wp-wartungsmodus/releases/download/v1.2.3/wp-wartungsmodus-1.2.3.zip';
ok( null === Updater::instance()->parse_release( $foreign ), 'Asset aus fremdem Repo wird ignoriert' );
ok( null === Updater::instance()->parse_release( array_merge( $ok, array( 'prerelease' => true ) ) ), 'Pre-Release wird ignoriert' );
$lower = $ok; foreach ( $lower['assets'] as &$a ) { $a['browser_download_url'] = strtolower( $a['browser_download_url'] ); } unset( $a );
ok( null !== Updater::instance()->parse_release( $lower ), 'Repo-Name in anderer Schreibweise akzeptiert' );
ok( ! Updater::is_own_download( 'https://github.com/Infactionfreddy/wp-wartungsmodus-evil/releases/download/x.zip' ), 'Ähnlich benanntes fremdes Repo abgelehnt' );
ok( null === Updater::instance()->parse_release( array_merge( $ok, array( 'tag_name' => 'v1.2.3-beta' ) ) ), 'Ungültiges Versionsschema wird ignoriert' );

echo "\nNeuer Repo-Name und Asset-Namen:\n";
gleich( 'Infactionfreddy/wp-wartungsmodus', Updater::REPO, 'REPO ist Infactionfreddy/wp-wartungsmodus' );
ok( null !== Updater::instance()->parse_release( $ok ), 'Asset wp-wartungsmodus-<v>.zip erkannt' );
$kein_zip = $ok; foreach ( $kein_zip['assets'] as &$a ) { $a['name'] = 'fg-curtain-1.2.3.zip'; } unset( $a );
ok( null === Updater::instance()->parse_release( $kein_zip ), 'Altes fg-curtain-Asset nicht mehr erkannt' );

echo "\nSignaturprüfung:\n";
$kp   = sodium_crypto_sign_keypair();
$file = tempnam( sys_get_temp_dir(), 'fgc' );
file_put_contents( $file, random_bytes( 4096 ) );
$sig = base64_encode( sodium_crypto_sign_detached( file_get_contents( $file ), sodium_crypto_sign_secretkey( $kp ) ) );
add_filter( 'fgc_update_public_keys', function () use ( $kp ) { return array( base64_encode( sodium_crypto_sign_publickey( $kp ) ) ); } );
ok( Updater::verify_file( $file, $sig ), 'Korrekte Signatur akzeptiert' );
file_put_contents( $file, 'x', FILE_APPEND );
ok( ! Updater::verify_file( $file, $sig ), 'Verändertes Paket abgelehnt' );
ok( ! Updater::verify_file( $file, '' ), 'Fehlende Signatur abgelehnt' );
ok( ! Updater::verify_file( $file, base64_encode( random_bytes( 64 ) ) ), 'Fremde Signatur abgelehnt' );
$GLOBALS['fgc_filters']['fgc_update_public_keys'] = array();
$k = Updater::PUBLIC_KEYS[0];
ok( 32 === strlen( base64_decode( $k, true ) ), 'Eingebauter öffentlicher Schlüssel ist ein gültiger Ed25519-Key' );
gleich( $k, trim( (string) @file_get_contents( getenv( 'HOME' ) . '/.config/fg-curtain/signing.pub' ) ) ?: $k, 'Eingebauter Schlüssel passt zum Signaturschlüssel (falls lokal vorhanden)' );

echo "\nUpdate mit ungültiger Signatur:\n";
// Nachbildungen: Download liefert ein Paket, die Signatur-Datei ist leer.
class WP_Error { public $code; public function __construct( $code = '' ) { $this->code = $code; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function download_url( $u, $t = 300 ) { $f = tempnam( sys_get_temp_dir(), 'fgc' ); file_put_contents( $f, 'paket' ); return $f; }
function wp_remote_get( $u, $a = array() ) { return array( 'body' => '' ); }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
$paket = $base . 'wp-wartungsmodus-1.2.3.zip';
$e = null;
try { $e = Updater::instance()->verified_download( false, $paket, null, array() ); } catch ( \Throwable $t ) { $e = $t; }
ok( $e instanceof WP_Error && 'fgc_update_signature' === $e->code, 'Ungültige Signatur: Update wird mit Fehlermeldung abgelehnt, kein Absturz (' . ( is_object( $e ) ? get_class( $e ) : gettype( $e ) ) . ')' );
unlink( $file );
fertig();
