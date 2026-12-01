<?php
/**
 * Zugangsregeln: Wer sieht die echte Website, wer die Sperrseite? Rein, ohne WordPress-Aufrufe (testbar).
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Access.
 */
class Access {

	/** Immer frei: genaue Pfade. */
	const FREE_EXACT = array( '/wp-login.php', '/wp-cron.php', '/robots.txt', '/favicon.ico', '/wp-admin' );

	/** Administratoren kommen immer durch (Schutz vor Selbstaussperrung). */
	const ALWAYS_ROLE = 'administrator';

	/**
	 * Entscheidung für eine Anfrage.
	 *
	 * @param array $ctx      Anfrage: path, query, logged_in, roles, can_edit, ip, preview_cookie, salt, is_rest, is_cli, woo_active, is_shop_page, template_asset.
	 * @param array $settings Einstellungen (Settings::all()).
	 * @return string 'pass' | 'gate'
	 */
	public static function decide( array $ctx, array $settings ) {
		if ( 'off' === ( $settings['mode'] ?? 'off' ) || ! empty( $ctx['is_cli'] ) || ! empty( $ctx['template_asset'] ) ) {
			return 'pass';
		}

		$path = self::normalize( (string) ( $ctx['path'] ?? '/' ) );
		if ( null === $path ) {
			return 'gate'; // Traversal-Versuch: nie eine Ausnahme gewähren.
		}
		if ( self::free_path( $path, (array) ( $ctx['query'] ?? array() ), (string) ( $settings['allow_paths'] ?? '' ), ! empty( $ctx['woo_active'] ) ) ) {
			return 'pass';
		}

		$logged_in = ! empty( $ctx['logged_in'] );
		if ( $logged_in && ! empty( $ctx['is_rest'] ) && ! empty( $ctx['can_edit'] ) ) {
			return 'pass'; // Block-Editor und Werkzeuge im Backend (wer Beiträge bearbeiten darf). Kunden gelten wie im Frontend.
		}
		if ( $logged_in ) {
			$roles   = (array) ( $ctx['roles'] ?? array() );
			$allowed = array_merge( (array) ( $settings['roles'] ?? array() ), array( self::ALWAYS_ROLE ) );
			if ( array_intersect( $roles, $allowed ) ) {
				return 'pass';
			}
		}
		if ( self::preview_cookie_ok( (string) ( $ctx['preview_cookie'] ?? '' ), (string) ( $settings['preview_token'] ?? '' ), (string) ( $ctx['salt'] ?? '' ) ) ) {
			return 'pass';
		}
		if ( Ip::in_list( (string) ( $ctx['ip'] ?? '' ), (string) ( $settings['ips'] ?? '' ) ) ) {
			return 'pass';
		}
		if ( 'shop' === ( $settings['scope'] ?? 'site' ) && ( empty( $ctx['woo_active'] ) || empty( $ctx['is_shop_page'] ) ) ) {
			return 'pass';
		}
		return 'gate';
	}

	/**
	 * Gehört die Anfrage zum Shop, auch ohne Shop-Seite? WooCommerce-Store-API (Warenkorb, Kasse, Produkte für
	 * Blöcke) und ?wc-ajax=… (Warenkorb-Knöpfe klassischer Themes). Sonst bliebe im Bereich „Nur Shop“ das Bestellen
	 * über die Schnittstelle offen, obwohl die Shop-Seiten gesperrt sind.
	 *
	 * @param string $path    Pfad (bei REST: /wp-json/…).
	 * @param array  $query   GET-Parameter.
	 * @param bool   $is_rest REST-Anfrage.
	 * @return bool
	 */
	public static function shop_request( $path, array $query, $is_rest ) {
		if ( isset( $query['wc-ajax'] ) ) {
			return true;
		}
		$path = (string) self::normalize( (string) $path );
		return $is_rest && 1 === preg_match( '#^/wp-json/wc/store(/|$)#i', $path ); // WordPress vergleicht Routen ohne Groß-/Kleinschreibung.
	}

	/**
	 * Cookie-Wert für den Vorschau-Link (der Token selbst steht nie im Cookie).
	 *
	 * @param string $token Vorschau-Schlüssel.
	 * @param string $salt  Geheimnis der Website.
	 * @return string
	 */
	public static function preview_cookie_value( $token, $salt ) {
		return hash_hmac( 'sha256', 'fgc-vorschau|' . $token, (string) $salt );
	}

	/**
	 * Ist das Vorschau-Cookie gültig?
	 *
	 * @param string $cookie Cookie-Wert.
	 * @param string $token  Aktueller Vorschau-Schlüssel.
	 * @param string $salt   Geheimnis der Website.
	 * @return bool
	 */
	public static function preview_cookie_ok( $cookie, $token, $salt ) {
		return '' !== $cookie && '' !== $token && '' !== $salt && hash_equals( self::preview_cookie_value( $token, $salt ), $cookie );
	}

	/**
	 * Pfad normalisieren; null bei „..“-Segmenten.
	 *
	 * @param string $path Pfad.
	 * @return string|null
	 */
	private static function normalize( $path ) {
		for ( $i = 0; $i < 3; $i++ ) {
			$decoded = rawurldecode( $path );
			if ( $decoded === $path ) {
				break;
			}
			$path = $decoded;
		}
		$path = '/' . ltrim( preg_replace( '#/+#', '/', str_replace( '\\', '/', $path ) ), '/' );
		$path = preg_replace( '#/(\./)+#', '/', $path );
		if ( preg_match( '#(^|/)\.\.(/|$)#', $path ) ) {
			return null;
		}
		return $path;
	}

	/**
	 * Immer erreichbare Pfade.
	 *
	 * @param string $path  Normalisierter Pfad.
	 * @param array  $query GET-Parameter.
	 * @param string $extra Zusätzliche Präfixe (eine je Zeile).
	 * @param bool   $woo   WooCommerce aktiv.
	 * @return bool
	 */
	private static function free_path( $path, array $query, $extra, $woo = true ) {
		if ( in_array( rtrim( $path, '/' ), self::FREE_EXACT, true ) || 0 === strpos( $path, '/wp-admin/' ) ) {
			return true;
		}
		if ( $woo && isset( $query['wc-api'] ) ) {
			return true; // Ältere Gateways melden sich über ?wc-api=… – WooCommerce beendet diese Anfragen selbst; ohne WooCommerce öffnete es sonst jede Seite.
		}
		foreach ( preg_split( '/\R/', $extra, -1, PREG_SPLIT_NO_EMPTY ) as $prefix ) {
			$prefix = trim( $prefix );
			if ( '' !== $prefix && '/' === $prefix[0] && 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}
