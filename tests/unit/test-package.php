<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Package;
use FGCurtain\Templates;

$tmp = sys_get_temp_dir() . '/fgc-test-' . getmypid();
@mkdir( $tmp, 0777, true );
register_shutdown_function( static function () use ( $tmp ) { exec( 'rm -rf ' . escapeshellarg( $tmp ) ); } );

function manifest( array $over = array() ) {
	return json_encode( array_merge( array( 'id' => 'mein-template', 'name' => 'Mein Template', 'version' => '1.0.0', 'modes' => array( 'new_shop' ), 'fields' => array( array( 'key' => 'titel', 'type' => 'text' ) ) ), $over ) );
}
/** ZIP aus Dateiname => Inhalt bauen. */
function zipit( $path, array $files ) {
	$z = new ZipArchive();
	$z->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( $files as $name => $content ) {
		$z->addFromString( $name, $content );
	}
	$z->close();
	return $path;
}
$basis = array( 'template.json' => manifest(), 'index.html' => '<html><head></head><body>{{titel}}</body></html>', 'style.css' => 'body{}', 'img/bg.webp' => 'x' );

echo "Prüfen:\n";
$v = Package::validate( zipit( "$tmp/ok.zip", $basis ) );
ok( $v['ok'], 'gültiges Paket' );
gleich( $v['manifest']['id'] ?? null, 'mein-template', 'Manifest gelesen' );
$v = Package::validate( zipit( "$tmp/a.zip", array_diff_key( $basis, array( 'index.html' => 1 ) ) ) );
gleich( $v['error'], 'index.html fehlt', 'fehlende index.html' );
$v = Package::validate( zipit( "$tmp/b.zip", $basis + array( 'evil.php' => '<?php' ) ) );
gleich( $v['error'], 'Dateityp nicht erlaubt: evil.php', 'PHP-Datei abgelehnt' );
$v = Package::validate( zipit( "$tmp/b2.zip", $basis + array( 'img/x.PHTML' => '<?php' ) ) );
ok( ! $v['ok'], '.PHTML (Großschreibung) abgelehnt' );
$v = Package::validate( zipit( "$tmp/c.zip", $basis + array( '../../x.html' => 'x' ) ) );
gleich( $v['error'], 'Ungültiger Pfad: ../../x.html', 'Pfad mit .. abgelehnt' );
$v = Package::validate( zipit( "$tmp/d.zip", $basis + array( '/etc/x.html' => 'x' ) ) );
ok( ! $v['ok'] && 0 === strpos( $v['error'], 'Ungültiger Pfad' ), 'absoluter Pfad abgelehnt' );
$viele = $basis;
for ( $i = 0; $i < 300; $i++ ) {
	$viele[ "img/$i.txt" ] = 'x';
}
$v = Package::validate( zipit( "$tmp/e.zip", $viele ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'Dateien' ), 'mehr als 300 Dateien abgelehnt' );
$v = Package::validate( zipit( "$tmp/f.zip", array( 'template.json' => manifest( array( 'id' => 'Royals Launch' ) ) ) + $basis ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'id' ), 'ungültige id abgelehnt' );
$v = Package::validate( zipit( "$tmp/g.zip", array( 'template.json' => manifest( array( 'fields' => array( array( 'key' => 'v', 'type' => 'video' ) ) ) ) ) + $basis ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'video' ), 'unbekannter Feldtyp abgelehnt' );
$v = Package::validate( zipit( "$tmp/h.zip", array( 'template.json' => manifest( array( 'fields' => array( array( 'key' => 's', 'type' => 'select' ) ) ) ) ) + $basis ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'options' ), 'select ohne options abgelehnt' );
$v = Package::validate( zipit( "$tmp/i.zip", array( 'template.json' => manifest( array( 'fields' => array( array( 'key' => 'n', 'type' => 'number' ) ) ) ) ) + $basis ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'min' ), 'number ohne min/max abgelehnt' );
$v = Package::validate( zipit( "$tmp/j.zip", array( 'template.json' => manifest( array( 'modes' => array( 'party' ) ) ) ) + $basis ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'party' ), 'unbekannter Modus abgelehnt' );
$v = Package::validate( zipit( "$tmp/k.zip", array( 'template.json' => '{kaputt' ) + $basis ) );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'template.json' ), 'kaputtes JSON abgelehnt' );
$pref = array();
foreach ( $basis as $n => $c ) {
	$pref[ "mein-template/$n" ] = $c;
}
$v = Package::validate( zipit( "$tmp/l.zip", $pref + array( '__MACOSX/mein-template/._index.html' => 'x', 'mein-template/.DS_Store' => 'x' ) ) );
ok( $v['ok'], 'Unterordner-Präfix + Mac-Reste werden akzeptiert' );
$z = new ZipArchive();
$z->open( zipit( "$tmp/link.zip", $basis + array( 'img/link.txt' => '/etc/passwd' ) ) );
$z->setExternalAttributesName( 'img/link.txt', ZipArchive::OPSYS_UNIX, 0120777 << 16 );
$z->close();
$v = Package::validate( "$tmp/link.zip" );
ok( ! $v['ok'] && false !== strpos( $v['error'], 'Symbolische Links' ), 'Symlink im ZIP abgelehnt' );
file_put_contents( "$tmp/kein.zip", 'kein zip' );
ok( ! Package::validate( "$tmp/kein.zip" )['ok'], 'keine ZIP-Datei abgelehnt' );

echo "Installieren:\n";
$root = "$tmp/uploads";
$i    = Package::install( "$tmp/l.zip", $root );
ok( $i['ok'] && is_file( "$root/mein-template/index.html" ) && is_file( "$root/mein-template/img/bg.webp" ), 'Dateien entpackt (Präfix entfernt)' );
ok( is_file( "$root/mein-template/.htaccess" ) && is_file( "$root/mein-template/index.php" ), '.htaccess + index.php angelegt' );
$ht = (string) @file_get_contents( "$root/mein-template/.htaccess" );
ok( false === stripos( $ht, 'Options' ), '.htaccess ohne Options (viele Hoster antworten sonst für den ganzen Ordner mit 500)' );
ok( false !== strpos( $ht, 'Require all denied' ) && false !== strpos( $ht, 'php' ), '.htaccess sperrt Skriptdateien weiter' );
file_put_contents( "$root/mein-template/.htaccess", "<FilesMatch \"\\.(php)$\">\n  Require all denied\n</FilesMatch>\nOptions -Indexes -ExecCGI\n" ); // Stand ≤ 1.2.1
gleich( Package::refresh_protection( $root ), 1, 'Schutz in vorhandenen Template-Ordnern erneuert (1 Ordner)' );
ok( false === stripos( (string) file_get_contents( "$root/mein-template/.htaccess" ), 'Options' ), 'alte Options-Zeile entfernt' );
ok( ! file_exists( "$root/mein-template/.DS_Store" ) && ! is_dir( "$root/__MACOSX" ), 'Mac-Reste nicht entpackt' );
ok( ! Package::install( "$tmp/b.zip", $root )['ok'] && ! file_exists( "$root/mein-template/evil.php" ), 'ungültiges Paket entpackt nichts' );
file_put_contents( "$root/mein-template/alt.txt", 'alt' );
Package::install( zipit( "$tmp/v2.zip", array( 'template.json' => manifest( array( 'version' => '1.1.0' ) ) ) + $basis ), $root );
ok( ! file_exists( "$root/mein-template/alt.txt" ), 'neue Version ersetzt den Ordner' );

echo "Exportieren:\n";
file_put_contents( "$tmp/logo.png", 'PNG' );
Package::export( "$root/mein-template", "$tmp/export.zip", array( 'titel' => 'Hallo', 'logo' => 5 ), array( 'logo' => "$tmp/logo.png" ) );
$v = Package::validate( "$tmp/export.zip" );
ok( $v['ok'], 'Export ist wieder ein gültiges Paket' );
$z = new ZipArchive();
$z->open( "$tmp/export.zip" );
ok( false === $z->locateName( '.htaccess' ) && false === $z->locateName( 'index.php' ), 'eigene Schutzdateien nicht im Export' );
$values = json_decode( (string) $z->getFromName( 'values.json' ), true );
gleich( $values['values']['titel'] ?? null, 'Hallo', 'values.json enthält Werte' );
gleich( $values['images']['logo'] ?? null, '_werte/logo.png', 'Bild als Datei im Paket' );
ok( 'PNG' === $z->getFromName( '_werte/logo.png' ), 'Bilddatei enthalten' );
$z->close();
$i = Package::install( "$tmp/export.zip", "$tmp/ziel" );
gleich( $i['values']['titel'] ?? null, 'Hallo', 'Import liefert Werte' );
ok( isset( $i['images']['logo'] ) && is_file( $i['images']['logo'] ), 'Import liefert Pfad zum Bild' );

echo "Template-Verzeichnis:\n";
@mkdir( "$tmp/builtin/mein-template", 0777, true );
@mkdir( "$tmp/builtin/wartung", 0777, true );
file_put_contents( "$tmp/builtin/mein-template/template.json", manifest( array( 'name' => 'Eingebaut' ) ) );
file_put_contents( "$tmp/builtin/wartung/template.json", manifest( array( 'id' => 'wartung', 'modes' => array( 'maintenance' ) ) ) );
Templates::$roots = array(
	'builtin' => array( "$tmp/builtin", 'https://x.test/plugin/templates/' ),
	'upload'  => array( $root, 'https://x.test/uploads/fg-curtain/' ),
);
$all = Templates::all();
ok( isset( $all['wartung'], $all['mein-template'] ), 'eingebaute + hochgeladene gelistet' );
gleich( $all['mein-template']['manifest']['name'], 'Mein Template', 'hochgeladenes überschreibt eingebautes gleicher id' );
gleich( Templates::get( 'mein-template' )['url'], 'https://x.test/uploads/fg-curtain/mein-template/', 'URL des hochgeladenen' );
ok( true === Templates::get( 'wartung' )['builtin'], 'eingebaut erkannt' );
ok( null === Templates::get( 'gibts-nicht' ) && null === Templates::get( '../x' ), 'unbekannt/ungültig → null' );
ok( ! Templates::delete( 'wartung' ), 'eingebautes nicht löschbar' );
ok( Templates::delete( 'mein-template' ) && ! is_dir( "$root/mein-template" ), 'hochgeladenes gelöscht' );
fertig();
