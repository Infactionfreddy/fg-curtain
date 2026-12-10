<?php
/**
 * Einstellungen (eine Option, Standardwerte, nur bekannte Schlüssel).
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const OPTION = 'fgc_settings';

	/** Zahlungs-/Webhook-Pfade, die nie gesperrt werden (eine je Zeile, Präfix-Vergleich). */
	const WEBHOOKS = "/wc-api/\n/wp-json/wc/v3/wc_paypal/\n/wp-json/wc/v3/payments/\n/wp-json/wc-stripe/";

	/**
	 * Standardwerte.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'          => 'off',          // off | maintenance | coming_soon | new_shop.
			'scope'         => 'site',         // site | shop.
			'template'      => 'neuer-shop',
			'start'         => 0,              // Unix-Zeit, 0 = sofort.
			'end'           => 0,              // Unix-Zeit, 0 = offen.
			'roles'         => array( 'administrator', 'editor', 'shop_manager' ),
			'preview_token' => '',
			'ips'           => '',
			'allow_paths'   => self::WEBHOOKS,
			'impressum_page' => 0,
			'impressum_url' => '',
			'datenschutz_page' => 0,
			'datenschutz_url' => '',
			'show_login'    => false,
			'social1_label' => '',
			'social1_url'   => '',
			'social2_label' => '',
			'social2_url'   => '',
			'values'        => array(),        // Template-ID => Feldwerte.
		);
	}

	/**
	 * Alle Einstellungen (mit Standardwerten ergänzt). Erzeugt beim ersten Aufruf den Vorschau-Schlüssel.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$all    = array_merge( self::defaults(), array_intersect_key( is_array( $stored ) ? $stored : array(), self::defaults() ) );
		if ( ! preg_match( '/^[0-9a-f]{32}$/', (string) $all['preview_token'] ) ) {
			$all['preview_token'] = self::new_token();
			update_option( self::OPTION, $all, true );
		}
		return $all;
	}

	/**
	 * Ein Wert (null, wenn unbekannt).
	 *
	 * @param string $key Schlüssel.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Werte ändern; unbekannte Schlüssel werden verworfen.
	 *
	 * @param array $changes Änderungen.
	 */
	public static function update( array $changes ) {
		update_option( self::OPTION, array_merge( self::all(), array_intersect_key( $changes, self::defaults() ) ), true );
	}

	/**
	 * Neuer Vorschau-Schlüssel (32 Hex-Zeichen).
	 *
	 * @return string
	 */
	public static function new_token() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Nur öffentliche HTTP(S)-URLs zulassen.
	 *
	 * @param mixed $url Eingabe.
	 * @return string
	 */
	public static function clean_http_url( $url ) {
		if ( ! is_scalar( $url ) ) {
			return '';
		}
		$url = trim( (string) $url );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		$url = esc_url_raw( $url );
		$parts = parse_url( $url );
		return $url && is_array( $parts ) && in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) && ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ? $url : '';
	}
}
