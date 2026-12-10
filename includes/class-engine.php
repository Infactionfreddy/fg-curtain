<?php
/**
 * Template-Engine: Feldwerte bereinigen und in HTML einsetzen – jeder Platzhalter typgerecht maskiert, es gibt keine Rohausgabe.
 *
 * Platzhalter: {{feld}}, {{#feld}}…{{/feld}} (nur wenn gefüllt/an), {{^feld}}…{{/feld}} (nur wenn leer/aus), Systemwerte {{site_name}} {{site_url}} {{login_url}} {{mode}}
 * {{ende}} {{year}} {{asset:pfad}}. JavaScript-Daten als window.FGC vor </head>.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Engine.
 */
class Engine {

	const TYPES = array( 'text', 'textarea', 'richtext', 'datetime', 'color', 'image', 'url', 'email', 'toggle', 'select', 'number' );

	/** Erlaubtes HTML im Feldtyp richtext. */
	const RICH = array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'em'     => array(),
		'a'      => array( 'href' => array() ),
	);

	const SYSTEM = array( 'site_name', 'site_url', 'login_url', 'impressum_url', 'datenschutz_url', 'social1_label', 'social1_url', 'social2_label', 'social2_url', 'mode', 'ende', 'year' );

	/**
	 * Eingabe in die gespeicherte Form bringen.
	 *
	 * @param array $field Felddefinition aus template.json.
	 * @param mixed $raw   Eingabe.
	 * @return mixed
	 */
	public static function clean_value( array $field, $raw ) {
		$default = $field['default'] ?? null;
		switch ( $field['type'] ?? 'text' ) {
			case 'textarea':
				return mb_substr( trim( self::plain( str_replace( array( "\r\n", "\r" ), "\n", (string) $raw ) ) ), 0, 5000 );
			case 'richtext':
				return wp_kses( (string) $raw, self::RICH );
			case 'datetime':
				return is_int( $raw ) ? $raw : Schedule::local_to_ts( (string) $raw );
			case 'color':
				return sanitize_hex_color( (string) $raw ) ?: (string) ( $default ?? '' );
			case 'image':
				return max( 0, (int) $raw );
			case 'url':
				return self::url( $raw );
			case 'email':
				return is_email( trim( (string) $raw ) ) ? trim( (string) $raw ) : '';
			case 'toggle':
				return in_array( $raw, array( true, 1, '1', 'on', 'yes', 'true' ), true );
			case 'select':
				$options = self::options( $field );
				return in_array( (string) $raw, $options, true ) ? (string) $raw : (string) ( $default ?? ( $options[0] ?? '' ) );
			case 'number':
				if ( ! is_numeric( $raw ) ) {
					return (int) ( $default ?? 0 );
				}
				return (int) max( (int) ( $field['min'] ?? PHP_INT_MIN ), min( (int) ( $field['max'] ?? PHP_INT_MAX ), (int) round( (float) $raw ) ) );
			default: // text.
				return mb_substr( trim( preg_replace( '/\s+/u', ' ', self::plain( (string) $raw ) ) ), 0, 500 );
		}
	}

	/**
	 * Template-HTML mit Werten füllen.
	 *
	 * @param string $html     index.html.
	 * @param array  $manifest template.json.
	 * @param array  $values   Gespeicherte Werte (Schlüssel = Feld).
	 * @param array  $system   site_name, site_url, login_url, mode, ende, year, asset_base, image_urls.
	 * @return string
	 */
	public static function render( $html, array $manifest, array $values, array $system ) {
		$data = self::values( $manifest, $values );

		// 1) Abschnitte (verschachtelt bis Tiefe 5), 2) Platzhalter in einem Durchgang – eingesetzte Werte werden nie erneut ausgewertet.
		for ( $i = 0; $i < 5; $i++ ) {
			$next = preg_replace_callback(
				'/\{\{([#^])\s*([a-z0-9_]+)\s*\}\}(.*?)\{\{\/\s*\2\s*\}\}/s',
				static function ( $m ) use ( $data, $system ) {
					$an = self::truthy( $m[2], $data, $system );
					return ( '^' === $m[1] ? ! $an : $an ) ? $m[3] : ''; // {{^feld}} = nur wenn leer/aus.
				},
				$html
			);
			if ( $next === $html ) {
				break;
			}
			$html = $next;
		}
		$out = preg_replace_callback(
			'/\{\{\{?\s*([a-z0-9_]+(?::[^\s{}]*)?)\s*\}?\}\}/i',
			static function ( $m ) use ( $manifest, $data, $system ) {
				return self::placeholder( $m[1], $manifest, $data, $system );
			},
			$html
		);
		return self::inject( $out, self::js_data( $manifest, $values, $system ) );
	}

	/**
	 * window.FGC als <script>-Block (Feldwerte + mode, ende, site_name).
	 *
	 * @param array $manifest template.json.
	 * @param array $values   Gespeicherte Werte.
	 * @param array $system   Systemwerte.
	 * @return string
	 */
	public static function js_data( array $manifest, array $values, array $system ) {
		$out = array();
		foreach ( self::values( $manifest, $values ) as $key => $item ) {
			$v = $item['value'];
			switch ( $item['type'] ) {
				case 'datetime':
					$v = self::iso( $v );
					break;
				case 'image':
					$v = (string) ( $system['image_urls'][ $v ] ?? '' );
					break;
				case 'richtext':
					$v = wp_kses( (string) $v, self::RICH );
					break;
			}
			$out[ $key ] = $v;
		}
		foreach ( array( 'mode', 'ende', 'site_name' ) as $k ) {
			$out[ $k ] = (string) ( $system[ $k ] ?? '' );
		}
		return '<script>window.FGC=' . wp_json_encode( $out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . ';</script>';
	}

	/**
	 * Erlaubte Werte eines select-Felds (Liste oder Wert => Beschriftung).
	 *
	 * @param array $field Felddefinition.
	 * @return string[]
	 */
	public static function options( array $field ) {
		$o = (array) ( $field['options'] ?? array() );
		return array_map( 'strval', array_keys( $o ) === range( 0, count( $o ) - 1 ) ? array_values( $o ) : array_keys( $o ) );
	}

	/**
	 * Werte je Feld (gespeichert oder Default, bereinigt) mit Typ.
	 *
	 * @param array $manifest template.json.
	 * @param array $values   Gespeicherte Werte.
	 * @return array key => [type, value]
	 */
	private static function values( array $manifest, array $values ) {
		$data = array();
		foreach ( (array) ( $manifest['fields'] ?? array() ) as $field ) {
			$key = (string) ( $field['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$raw          = array_key_exists( $key, $values ) ? $values[ $key ] : ( $field['default'] ?? '' );
			$data[ $key ] = array(
				'type'  => (string) ( $field['type'] ?? 'text' ),
				'value' => self::clean_value( $field, $raw ),
			);
		}
		return $data;
	}

	/**
	 * Abschnitt anzeigen?
	 *
	 * @param string $key    Feld.
	 * @param array  $data   Werte.
	 * @param array  $system Systemwerte.
	 * @return bool
	 */
	private static function truthy( $key, array $data, array $system ) {
		if ( isset( $data[ $key ] ) ) {
			$v = $data[ $key ]['value'];
			return is_bool( $v ) ? $v : ( is_int( $v ) ? $v > 0 : '' !== trim( (string) $v ) );
		}
		return '' !== (string) ( $system[ $key ] ?? '' );
	}

	/**
	 * Einen Platzhalter auflösen.
	 *
	 * @param string $name     Name (ggf. mit asset:-Präfix).
	 * @param array  $manifest template.json.
	 * @param array  $data     Werte.
	 * @param array  $system   Systemwerte.
	 * @return string
	 */
	private static function placeholder( $name, array $manifest, array $data, array $system ) {
		if ( 0 === strpos( $name, 'asset:' ) ) {
			$path = substr( $name, 6 );
			if ( ! preg_match( '#^[A-Za-z0-9_\-./]+$#', $path ) || preg_match( '#(^|/)\.\.(/|$)#', $path ) || '/' === $path[0] ) {
				return '';
			}
			return esc_url( (string) ( $system['asset_base'] ?? '' ) . $path );
		}
		if ( isset( $data[ $name ] ) ) {
			$v = $data[ $name ]['value'];
			switch ( $data[ $name ]['type'] ) {
				case 'textarea':
					return nl2br( esc_html( $v ) );
				case 'richtext':
					return wp_kses( (string) $v, self::RICH );
				case 'datetime':
					return self::iso( $v );
				case 'image':
					return esc_url( (string) ( $system['image_urls'][ $v ] ?? '' ) );
				case 'url':
					return esc_url( $v );
				case 'toggle':
					return $v ? '1' : '';
				case 'number':
					return (string) (int) $v;
				default: // text, email, select, color (bereits geprüft).
					return esc_html( (string) $v );
			}
		}
		if ( in_array( $name, self::SYSTEM, true ) ) {
			$v = (string) ( $system[ $name ] ?? '' );
			return in_array( $name, array( 'site_url', 'login_url', 'impressum_url', 'datenschutz_url', 'social1_url', 'social2_url' ), true ) ? esc_url( $v ) : esc_html( $v );
		}
		return '';
	}

	/**
	 * Klartext: Zeichen bleiben wörtlich (Maskierung erst bei der Ausgabe), nur Steuerzeichen raus.
	 *
	 * @param string $t Text.
	 * @return string
	 */
	private static function plain( $t ) {
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t );
	}

	/**
	 * Nur http(s)- und mailto-Links.
	 *
	 * @param mixed $raw Eingabe.
	 * @return string
	 */
	private static function url( $raw ) {
		$url = trim( (string) $raw );
		return preg_match( '#^(https?://|mailto:)#i', $url ) ? (string) esc_url_raw( $url ) : '';
	}

	/**
	 * Unix-Zeit → ISO 8601 (UTC), leer bei 0.
	 *
	 * @param mixed $ts Unix-Zeit.
	 * @return string
	 */
	private static function iso( $ts ) {
		return (int) $ts > 0 ? gmdate( 'Y-m-d\TH:i:sP', (int) $ts ) : '';
	}

	/**
	 * JS-Daten vor </head> (sonst vor <body) einsetzen; Fragmente bleiben unverändert.
	 *
	 * @param string $html   HTML.
	 * @param string $script <script>-Block.
	 * @return string
	 */
	private static function inject( $html, $script ) {
		$pos = stripos( $html, '</head>' );
		if ( false === $pos ) {
			$pos = stripos( $html, '<body' );
		}
		return false === $pos ? $html : substr( $html, 0, $pos ) . $script . substr( $html, $pos );
	}
}
