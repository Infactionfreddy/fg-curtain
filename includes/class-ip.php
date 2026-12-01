<?php
/**
 * IP-Listen (IPv4/IPv6, Einzeladressen und CIDR).
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Ip.
 */
class Ip {

	/**
	 * Liegt die IP in der Liste? Einträge durch Zeilenumbrüche, Kommas oder Leerzeichen getrennt.
	 *
	 * @param string $ip   IP-Adresse.
	 * @param string $list Liste.
	 * @return bool
	 */
	public static function in_list( $ip, $list ) {
		$bin = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- ungültige Eingaben sind erwartbar.
		if ( false === $bin ) {
			return false;
		}
		foreach ( preg_split( '/[\s,]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			if ( self::matches( $bin, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Vergleich mit einem Eintrag.
	 *
	 * @param string $bin   IP binär.
	 * @param string $entry Eintrag (IP oder IP/Präfix).
	 * @return bool
	 */
	private static function matches( $bin, $entry ) {
		$parts = explode( '/', $entry, 2 );
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
			return false;
		}
		$max = strlen( $bin ) * 8;
		if ( ! isset( $parts[1] ) ) {
			return $net === $bin;
		}
		if ( ! ctype_digit( $parts[1] ) || (int) $parts[1] > $max ) {
			return false;
		}
		$bits  = (int) $parts[1];
		$bytes = intdiv( $bits, 8 );
		if ( substr( $net, 0, $bytes ) !== substr( $bin, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $net[ $bytes ] ) & $mask ) === ( ord( $bin[ $bytes ] ) & $mask );
	}
}
