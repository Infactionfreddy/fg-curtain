<?php
/**
 * Verzeichnis der Templates: mitgelieferte (Plugin/templates) und hochgeladene (uploads/fg-curtain).
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
class Templates {

	/**
	 * Wurzeln: builtin/upload => [Pfad, URL]. null = aus WordPress ermitteln (Tests setzen sie direkt).
	 *
	 * @var array|null
	 */
	public static $roots = null;

	/**
	 * Wurzeln ermitteln.
	 *
	 * @return array
	 */
	public static function roots() {
		if ( null === self::$roots ) {
			$up          = wp_upload_dir( null, false );
			self::$roots = array(
				'builtin' => array( FGC_DIR . 'templates', FGC_URL . 'templates/' ),
				'upload'  => array( trailingslashit( $up['basedir'] ) . 'fg-curtain', trailingslashit( $up['baseurl'] ) . 'fg-curtain/' ),
			);
		}
		return self::$roots;
	}

	/**
	 * Hochlade-Ordner.
	 *
	 * @return string
	 */
	public static function upload_root() {
		return self::roots()['upload'][0];
	}

	/**
	 * Alle Templates (hochgeladene überschreiben mitgelieferte gleicher id).
	 *
	 * @return array id => [manifest, dir, url, builtin]
	 */
	public static function all() {
		$out = array();
		foreach ( array( 'builtin', 'upload' ) as $kind ) {
			list( $root, $url ) = self::roots()[ $kind ];
			foreach ( glob( rtrim( $root, '/' ) . '/*/template.json' ) ?: array() as $json ) {
				$m = json_decode( (string) file_get_contents( $json ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( ! is_array( $m ) || '' !== Package::check_manifest( $m ) ) {
					continue;
				}
				$id         = $m['id'];
				$out[ $id ] = array(
					'manifest' => $m,
					'dir'      => dirname( $json ),
					'url'      => $url . basename( dirname( $json ) ) . '/',
					'builtin'  => 'builtin' === $kind,
				);
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Ein Template.
	 *
	 * @param string $id Template-ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		if ( ! preg_match( '/^[a-z0-9-]{1,60}$/', (string) $id ) ) {
			return null;
		}
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * Hochgeladenes Template löschen (mitgelieferte nicht).
	 *
	 * @param string $id Template-ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		$t = self::get( $id );
		if ( ! $t || $t['builtin'] ) {
			return false;
		}
		Package::rrmdir( $t['dir'] );
		return ! is_dir( $t['dir'] );
	}
}
