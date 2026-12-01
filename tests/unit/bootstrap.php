<?php
/**
 * Test-Bootstrap: minimale WordPress-Nachbildungen, damit die reinen Klassen ohne WordPress laufen.
 * Aufruf je Testdatei: php tests/unit/test-*.php  (Exit-Code 1 bei Fehler)
 *
 * @package FGCurtain
 */

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );
define( 'ABSPATH', __DIR__ . '/' );
define( 'FGC_TESTING', true );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'FGC_VERSION', 'test' );

$GLOBALS['fgc_opts']   = array();
$GLOBALS['fgc_fehler'] = 0;
$GLOBALS['fgc_tests']  = 0;

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['fgc_opts'] ) ? $GLOBALS['fgc_opts'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['fgc_opts'][ $name ] = $value;
	return true;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( ! array_key_exists( $name, $GLOBALS['fgc_opts'] ) ) {
		$GLOBALS['fgc_opts'][ $name ] = $value;
	}
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['fgc_opts'][ $name ] );
	return true;
}
function esc_html( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_attr( $t ) {
	return esc_html( $t );
}
function esc_url_raw( $url ) {
	$url = trim( (string) $url );
	return preg_match( '#^(https?://[^\s<>"]+|mailto:[^\s<>"@]+@[^\s<>"]+)$#i', $url ) ? $url : '';
}
function esc_url( $url ) {
	return esc_html( esc_url_raw( $url ) );
}
function wp_kses( $html, $allowed ) {
	$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html );
	return preg_replace_callback(
		'#<(/?)([a-z0-9]+)([^>]*)>#i',
		static function ( $m ) use ( $allowed ) {
			$tag = strtolower( $m[2] );
			if ( ! isset( $allowed[ $tag ] ) ) {
				return '';
			}
			$attrs = '';
			if ( '' === $m[1] && preg_match_all( '#([a-z-]+)\s*=\s*"([^"]*)"#i', $m[3], $a, PREG_SET_ORDER ) ) {
				foreach ( $a as $x ) {
					$name = strtolower( $x[1] );
					if ( isset( $allowed[ $tag ][ $name ] ) && ( 'href' !== $name || '' !== esc_url_raw( $x[2] ) ) ) {
						$attrs .= ' ' . $name . '="' . esc_attr( $x[2] ) . '"';
					}
				}
			}
			return '<' . $m[1] . $tag . $attrs . '>';
		},
		$html
	);
}
function wp_strip_all_tags( $t ) {
	return trim( strip_tags( preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $t ) ) );
}
function sanitize_hex_color( $c ) {
	return preg_match( '/^#([0-9a-f]{3}){1,2}$/i', (string) $c ) ? $c : null;
}
function is_email( $e ) {
	return filter_var( $e, FILTER_VALIDATE_EMAIL ) ? $e : false;
}
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}
function wp_timezone() {
	return new DateTimeZone( 'Europe/Berlin' );
}
function __( $t, $d = null ) {
	return $t;
}
function add_filter( $hook, $cb ) {
	$GLOBALS['fgc_filters'][ $hook ][] = $cb;
}
function add_action( $hook, $cb ) {
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['fgc_filters'][ $hook ] ?? array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function do_action( $hook, ...$args ) {
	$GLOBALS['fgc_actions'][] = $hook;
}

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'FGCurtain\\' ) ) {
			return;
		}
		$file = dirname( __DIR__, 2 ) . '/includes/class-' . strtolower( str_replace( '_', '-', substr( $class, 10 ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/** Prüfung mit Ausgabe. */
function ok( $cond, $name ) {
	$GLOBALS['fgc_tests']++;
	if ( $cond ) {
		echo "  ✔ $name\n";
	} else {
		$GLOBALS['fgc_fehler']++;
		echo "  ✘ $name\n";
	}
}
/** Gleichheit mit Anzeige der Werte bei Fehler. */
function gleich( $ist, $soll, $name ) {
	ok( $ist === $soll, $name . ( $ist === $soll ? '' : ' – ist: ' . var_export( $ist, true ) . ' / soll: ' . var_export( $soll, true ) ) );
}
function fertig() {
	printf( "%d/%d bestanden\n", $GLOBALS['fgc_tests'] - $GLOBALS['fgc_fehler'], $GLOBALS['fgc_tests'] );
	exit( $GLOBALS['fgc_fehler'] ? 1 : 0 );
}
