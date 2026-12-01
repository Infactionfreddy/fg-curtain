<?php
/**
 * Seiten-Cache bekannter Plugins leeren (beim Umschalten), damit keine Sperrseite hängen bleibt.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Cache.
 */
class Cache {

	/**
	 * Alle erkannten Seiten-Caches leeren.
	 *
	 * @return string[] Namen der geleerten Caches.
	 */
	public static function flush() {
		$done = array();
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$done[] = 'wp-super-cache';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$done[] = 'w3-total-cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$done[] = 'wp-rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' );
			$done[] = 'litespeed';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$done[] = 'wp-fastest-cache';
		}
		if ( class_exists( 'Cache_Enabler' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' );
			$done[] = 'cache-enabler';
		}
		return $done;
	}
}
