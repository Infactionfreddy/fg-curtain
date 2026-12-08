<?php
/**
 * Gate: Sperrseite ausliefern, REST für Gäste sperren, Vorschau-Link, Adminleisten-Hinweis, Zeitsteuerung + Cache.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Gate.
 */
class Gate {

	const COOKIE = 'fgc_preview';

	/** Mitgeliefertes Template je Modus (Rückfall, wenn das gewählte fehlt oder den Modus nicht kann). */
	const FALLBACK = array(
		'maintenance' => 'wartung',
		'coming_soon' => 'coming-soon',
		'new_shop'    => 'neuer-shop',
	);

	/**
	 * Instanz.
	 *
	 * @var Gate|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return Gate
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	public function register() {
		if ( defined( 'FGC_DISABLE' ) && FGC_DISABLE ) {
			return;
		}
		add_action( 'init', array( $this, 'on_init' ), 1 );
		add_action( 'template_redirect', array( $this, 'maybe_gate' ), 0 );
		// Nach WordPress' eigener Cookie-/Nonce-Prüfung (Priorität 100): Wer per Cookie ohne gültige REST-Nonce kommt, ist dann
		// schon abgemeldet und wird wie ein Gast behandelt – sonst könnten angemeldete Kunden Inhalte über /wp-json/ lesen.
		add_filter( 'rest_authentication_errors', array( $this, 'rest_gate' ), 110 );
		// Solange der Shop für diesen Besucher zu ist: nichts in den Warenkorb legen können – auch nicht über Produktblöcke
		// auf Seiten, die offen bleiben (z. B. Startseite im Bereich „Nur Shop“).
		add_filter( 'woocommerce_is_purchasable', array( $this, 'purchasable' ), 99 );
		add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'purchasable' ), 99 );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 100 );
		add_action( 'fgc_hourly', array( $this, 'tick' ) );
	}

	/**
	 * Früh: Zeitsteuerung + Cache-Abgleich, Vorschau-Link einlösen.
	 */
	public function on_init() {
		$this->tick();
		$token = isset( $_GET['fgc-vorschau'] ) ? sanitize_text_field( wp_unslash( $_GET['fgc-vorschau'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- geheimer Link, kein Formular.
		if ( '' !== $token && hash_equals( (string) Settings::get( 'preview_token' ), $token ) ) {
			setcookie(
				self::COOKIE,
				Access::preview_cookie_value( $token, wp_salt( 'auth' ) ),
				array( 'expires' => time() + 7 * DAY_IN_SECONDS, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' )
			);
			nocache_headers();
			wp_safe_redirect( remove_query_arg( 'fgc-vorschau' ) );
			exit;
		}
	}

	/**
	 * Zeitsteuerung (Ende erreicht → aus) und Seiten-Cache leeren, sobald sich der wirksame Zustand ändert
	 * (manuell, zum Start, zum Ende) – damit weder Sperrseite noch Website im Cache hängen bleiben.
	 */
	public function tick() {
		$s   = Settings::all();
		$now = time();
		if ( Schedule::expired( $s, $now ) ) {
			$this->switch_mode( 'off', 'Geplantes Ende erreicht' );
			return;
		}
		$state = Schedule::effective_mode( $s, $now ) . '|' . $s['scope'] . '|' . $s['template'];
		if ( get_option( 'fgc_cache_state' ) !== $state ) {
			update_option( 'fgc_cache_state', $state, true );
			Cache::flush();
		}
	}

	/**
	 * Modus umschalten (Einstellungen, Cache, Protokoll).
	 *
	 * @param string $mode Neuer Modus.
	 * @param string $why  Anlass fürs Protokoll.
	 */
	public function switch_mode( $mode, $why ) {
		$old = Settings::get( 'mode' );
		Settings::update( array( 'mode' => $mode ) );
		$s = Settings::all();
		update_option( 'fgc_cache_state', Schedule::effective_mode( $s, time() ) . '|' . $s['scope'] . '|' . $s['template'], true );
		Cache::flush();
		Log::add( 'mode', sprintf( '%s → %s (%s)', $old, $mode, $why ) );
	}

	/**
	 * Vorne: Sperrseite statt Website?
	 */
	public function maybe_gate() {
		$s    = Settings::all();
		$mode = Schedule::effective_mode( $s, time() );
		if ( 'off' === $mode ) {
			return;
		}
		$s['mode'] = $mode;
		if ( 'pass' === Access::decide( $this->context( false ), $s ) ) {
			// Durchgelassen (Vorschau, IP, Admin): nie in den Seiten-Cache, sonst sehen danach alle die echte Seite.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
			return;
		}
		$this->serve( $mode, $s );
	}

	/**
	 * REST für Gäste sperren (außer Webhooks/Ausnahmen).
	 *
	 * @param mixed $result Bisheriges Ergebnis.
	 * @return mixed
	 */
	public function rest_gate( $result ) {
		if ( null !== $result && true !== $result ) {
			return $result;
		}
		$s    = Settings::all();
		$mode = Schedule::effective_mode( $s, time() );
		if ( 'off' === $mode ) {
			return $result;
		}
		$s['mode'] = $mode;
		if ( 'pass' === Access::decide( $this->context( true ), $s ) ) {
			return $result;
		}
		$maint = 'maintenance' === $mode;
		return new \WP_Error( 'fgc_gesperrt', $maint ? 'Wartungsarbeiten – bitte später erneut versuchen.' : 'Diese Website ist noch nicht geöffnet.', array( 'status' => $maint ? 503 : 403 ) );
	}

	/**
	 * Kaufbar nur, wenn der Shop für diesen Besucher offen ist.
	 *
	 * @param bool $purchasable Bisher.
	 * @return bool
	 */
	public function purchasable( $purchasable ) {
		static $closed = null;
		if ( ! $purchasable ) {
			return false;
		}
		if ( null === $closed ) {
			$s    = Settings::all();
			$mode = Schedule::effective_mode( $s, time() );
			if ( 'off' === $mode ) {
				$closed = false;
			} else {
				// Nur wer fragt, zählt (Rolle, Vorschau-Link, IP) – nicht der Pfad: freie Pfade wie admin-ajax.php oder
				// Webhook-Ausnahmen dürfen das Kaufen nicht öffnen.
				$s['mode']           = $mode;
				$ctx                 = $this->context( false, false );
				$ctx['path']         = '/fgc-kauf';
				$ctx['query']        = array();
				$ctx['is_shop_page'] = true;
				$closed              = 'gate' === Access::decide( $ctx, $s );
			}
		}
		return ! $closed;
	}

	/**
	 * Anfrage-Kontext für Access::decide().
	 *
	 * @param bool $is_rest     REST-Anfrage.
	 * @param bool $detect_shop Shop-Seite ermitteln (aus, wenn der Aufrufer sie selbst setzt).
	 * @return array
	 */
	public function context( $is_rest, $detect_shop = true ) {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) ); // WordPress in einem Unterordner.
		}
		// Die Route so, wie WordPress sie auflöst (Permalink, ?rest_route= oder per POST) – nicht aus der URL nachgebaut.
		$qv    = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) ? (array) $GLOBALS['wp']->query_vars : array();
		$route = $qv['rest_route'] ?? ( $_REQUEST['rest_route'] ?? null );
		if ( $is_rest && null !== $route ) {
			$path = '/wp-json/' . ltrim( (string) wp_unslash( $route ), '/' );
		}
		$user  = wp_get_current_user();
		$query = (array) wp_unslash( $_GET );
		$wcajx = $qv['wc-ajax'] ?? ( $_REQUEST['wc-ajax'] ?? null ); // WooCommerce liest wc-ajax auch aus POST.
		if ( null !== $wcajx ) {
			$query['wc-ajax'] = (string) wp_unslash( $wcajx );
		}
		$shop  = $detect_shop && ( Access::shop_request( $path, $query, $is_rest )
			|| ( function_exists( 'is_woocommerce' ) && ! $is_rest && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) ) );
		/**
		 * Gehört diese Anfrage zum Shop (Bereich „Nur Shop“)? Für Theme-eigene Shop-Seiten, z. B. eine Merkliste.
		 *
		 * @param bool $shop    Erkannt.
		 * @param bool $is_rest REST-Anfrage.
		 * @param string $path  Pfad.
		 */
		$shop = $detect_shop && (bool) apply_filters( 'fgc_is_shop_request', $shop, $is_rest, $path );
		$ctx  = array(
			'path'           => $path,
			'query'          => $query,
			'logged_in'      => $user->exists(),
			'roles'          => (array) $user->roles,
			'can_edit'       => $user->exists() && user_can( $user, 'edit_posts' ),
			'ip'             => isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '',
			'preview_cookie' => isset( $_COOKIE[ self::COOKIE ] ) ? (string) $_COOKIE[ self::COOKIE ] : '',
			'salt'           => wp_salt( 'auth' ),
			'is_rest'        => $is_rest,
			'is_cli'         => defined( 'WP_CLI' ) && WP_CLI,
			'woo_active'     => class_exists( 'WooCommerce' ),
			'is_shop_page'   => $shop,
			'template_asset' => false,
		);
		// phpcs:enable
		return $ctx;
	}

	/**
	 * Sperrseite ausgeben und beenden.
	 *
	 * @param string $mode Modus.
	 * @param array  $s    Einstellungen.
	 */
	public function serve( $mode, array $s ) {
		$t = Templates::get( (string) $s['template'] );
		if ( ! $t || ! in_array( $mode, (array) $t['manifest']['modes'], true ) ) {
			$t = Templates::get( self::FALLBACK[ $mode ] );
		}
		$html = $t ? $this->render( $t, $mode, $s ) : '<!doctype html><title>Wartung</title><h1>Wir sind gleich zurück.</h1>';

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		if ( 'maintenance' === $mode ) {
			status_header( 503 );
			header( 'Retry-After: ' . Schedule::retry_after( $s, time() ) );
		} else {
			status_header( 200 );
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Engine maskiert jeden Platzhalter.
		exit;
	}

	/**
	 * Template mit den gespeicherten Werten rendern (auch für die Vorschau im Admin).
	 *
	 * @param array  $t    Template (Templates::get).
	 * @param string $mode Modus.
	 * @param array  $s    Einstellungen.
	 * @param array  $override Werte statt der gespeicherten (Vorschau).
	 * @return string
	 */
	public function render( array $t, $mode, array $s, $override = null ) {
		$id     = $t['manifest']['id'];
		$values = is_array( $override ) ? $override : (array) ( $s['values'][ $id ] ?? array() );
		$images = array();
		foreach ( (array) $t['manifest']['fields'] as $f ) {
			if ( 'image' === ( $f['type'] ?? '' ) && ! empty( $values[ $f['key'] ] ) ) {
				$url = wp_get_attachment_image_url( (int) $values[ $f['key'] ], 'full' );
				if ( $url ) {
					$images[ (int) $values[ $f['key'] ] ] = $url;
				}
			}
		}
		$system = array(
			'site_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'   => home_url( '/' ),
			'login_url'  => wp_login_url(),
			'mode'       => $mode,
			'ende'       => ! empty( $s['end'] ) ? gmdate( 'Y-m-d\TH:i:sP', (int) $s['end'] ) : '',
			'year'       => wp_date( 'Y' ),
			'asset_base' => $t['url'],
			'image_urls' => $images,
		);
		$html = (string) file_get_contents( $t['dir'] . '/index.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return Engine::render( $html, $t['manifest'], $values, $system );
	}

	/**
	 * Hinweis in der Adminleiste, solange eine Sperre wirkt.
	 *
	 * @param \WP_Admin_Bar $bar Adminleiste.
	 */
	public function admin_bar( $bar ) {
		$mode = Schedule::effective_mode( Settings::all(), time() );
		if ( 'off' === $mode || ! current_user_can( Plugin::CAP_CONTENT ) ) {
			return;
		}
		$names = array( 'maintenance' => 'Wartung', 'coming_soon' => 'Coming soon', 'new_shop' => 'Neuer Shop' );
		$bar->add_node(
			array(
				'id'    => 'fgc-status',
				'title' => 'Wartungsmodus: ' . $names[ $mode ] . ' aktiv',
				'href'  => admin_url( 'options-general.php?page=' . \FGCurtain\Admin::SLUG ),
				'meta'  => array(
					'title' => 'Besucher sehen die Sperrseite',
					'html'  => '<style>#wp-admin-bar-fgc-status>.ab-item{background:#b91c1c!important;color:#fff!important;font-weight:600}</style>',
				),
			)
		);
	}
}
