<?php
/**
 * Verwaltung „Wartungsmodus“: Status, Inhalte (Redaktion), Templates, Zugang.
 *
 * Rechte: Inhalte + Vorschau → fgc_edit_content; alles andere → manage_options;
 * Templates hochladen/exportieren/löschen in Multisite nur Super-Admins.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Admin {

	const SLUG  = 'fg-curtain';
	const KURZ = array(
		'off'         => 'Aus',
		'maintenance' => 'Wartung',
		'coming_soon' => 'Coming soon',
		'new_shop'    => 'Neuer Shop',
	);

	const MODES = array(
		'off'         => 'Aus – Website normal sichtbar',
		'maintenance' => 'Wartung (503, Suchmaschinen warten)',
		'coming_soon' => 'Coming soon (noindex)',
		'new_shop'    => 'Neuer Shop (noindex)',
	);

	/**
	 * Instanz.
	 *
	 * @var Admin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return Admin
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
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_init', array( $this, 'preview' ) );
		add_action( 'admin_init', array( $this, 'redirect_alte_seite' ), 1 );
		add_action( 'admin_notices', array( $this, 'quick_off_notice' ) );
		foreach ( array( 'save_status', 'save_content', 'save_access', 'new_token', 'upload', 'export', 'delete', 'self_test', 'quick_off', 'check_path' ) as $a ) {
			add_action( 'admin_post_fgc_' . $a, array( $this, 'handle_' . $a ) );
		}
	}

	/** Darf Templates verwalten (Upload/Export/Löschen)? */
	private function can_manage_templates() {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * Menü.
	 */
	public function menu() {
		add_options_page( 'Wartungsmodus', 'Wartungsmodus', Plugin::CAP_CONTENT, self::SLUG, array( $this, 'page' ) );
	}

	/**
	 * Alte Adresse admin.php?page=fg-curtain auf die neue Seite unter Einstellungen weiterleiten.
	 */
	public function redirect_alte_seite() {
		if ( 'admin.php' !== $GLOBALS['pagenow'] ) {
			return;
		}
		if ( ! isset( $_GET['page'] ) || 'fg-curtain' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Weiterleitung
			return;
		}
		wp_safe_redirect( admin_url( 'options-general.php?' . ( isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- wp_safe_redirect bereinigt, Ziel ist immer admin_url
		exit;
	}

	/**
	 * CSS/JS nur auf der eigenen Seite.
	 *
	 * @param string $hook Seite.
	 */
	public function assets( $hook ) {
		if ( 'settings_page_' . self::SLUG !== $hook ) { // Seite liegt unter Einstellungen (nicht mehr Hauptmenü)
			return;
		}
		wp_enqueue_style( 'wp-plg', FGC_URL . 'assets/wp-plg.css', array(), FGC_VERSION );
		wp_enqueue_media();
		wp_enqueue_style( 'fgc-admin', FGC_URL . 'assets/css/admin.css', array(), FGC_VERSION );
		wp_enqueue_style( 'fgc-optik', FGC_URL . 'assets/css/optik.css', array( 'fgc-admin' ), FGC_VERSION );
		wp_enqueue_script( 'fgc-admin', FGC_URL . 'assets/js/admin.js', array( 'jquery' ), FGC_VERSION, true );
	}

	/**
	 * Vorschau eines Templates mit den gespeicherten Inhalten (iframe auf der Inhalte-Seite).
	 */
	public function preview() {
		if ( empty( $_GET['fgc_preview'] ) || ! current_user_can( Plugin::CAP_CONTENT ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'fgc_preview' );
		$t = Templates::get( sanitize_key( wp_unslash( $_GET['fgc_preview'] ) ) );
		if ( ! $t ) {
			wp_die( 'Template nicht gefunden.' );
		}
		$mode = in_array( Settings::get( 'mode' ), (array) $t['manifest']['modes'], true ) ? Settings::get( 'mode' ) : $t['manifest']['modes'][0];
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		// nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- Engine maskiert jeden Wert selbst
		echo Gate::instance()->render( $t, $mode, Settings::all() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Engine maskiert.
		exit;
	}

	/**
	 * Seite.
	 */
	public function page() {
		$admin = current_user_can( 'manage_options' );
		$tabs  = $admin ? array( 'status' => 'Status', 'inhalte' => 'Inhalte', 'templates' => 'Templates', 'zugang' => 'Zugang', 'protokoll' => 'Protokoll' ) : array( 'inhalte' => 'Inhalte' );
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$tab   = isset( $tabs[ $tab ] ) ? $tab : array_key_first( $tabs );
		$s     = Settings::all();
		$eff   = Schedule::effective_mode( $s, time() );

		$plakette = array(
			'maintenance' => 'Wartung aktiv',
			'coming_soon' => 'Coming soon aktiv',
			'new_shop'    => 'Neuer Shop aktiv',
		);
		echo '<div class="wrap fgc wp-plg"><h1>Wartungsmodus <span class="wp-plg-status ' . ( 'off' === $eff ? 'is-aus' : 'is-warn' ) . '">' . esc_html( $plakette[ $eff ] ?? 'Aus' ) . '</span></h1>';
		$this->notices( $s );
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $k === $tab ? ' nav-tab-active' : '', esc_url( $this->url( $k ) ), esc_html( $label ) );
		}
		echo '</nav>';
		$this->{'tab_' . $tab}( $s );
		$k = get_file_data( FGC_FILE, array( 'n' => 'Plugin Name', 'v' => 'Version', 'u' => 'Update URI' ) ); // einheitlicher Fuß
		printf( '<p class="wp-plg-fuss">%s %s · infactionfreddy · <a href="%s" target="_blank" rel="noopener">GitHub</a></p>', esc_html( $k['n'] ), esc_html( $k['v'] ), esc_url( $k['u'] ) );
		echo '</div>';
	}

	/**
	 * Hinweise (Flash + Konflikte).
	 *
	 * @param array $s Einstellungen.
	 */
	private function notices( array $s ) {
		$key   = 'fgc_notice_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( is_array( $flash ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $flash[0] ), esc_html( $flash[1] ) );
		}
		if ( 'yes' === get_option( 'woocommerce_coming_soon' ) && 'off' !== $s['mode'] ) {
			echo '<div class="notice notice-warning"><p>WooCommerce hat seinen eigenen „Coming soon“-Modus aktiv (WooCommerce → Einstellungen → Sichtbarkeit). Bitte nur einen nutzen.</p></div>';
		}
		if ( 'shop' === $s['scope'] && ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-warning"><p>Bereich „nur Shop“ ist gewählt, aber WooCommerce ist nicht aktiv – es wird nichts gesperrt.</p></div>';
		}
		$started = (int) get_option( 'fgc_mode_started_at', 0 );
		$hours   = (int) apply_filters( 'wartungsmodus_langlaufend_stunden', 24 );
		if ( Schedule::long_running( $s, $started, time(), $hours ) ) {
			printf( '<div class="notice notice-warning"><p>Der Modus läuft seit %d Tagen.</p></div>', esc_html( Schedule::running_days( $started, time() ) ) );
		}
	}

	/* ---------------- Tabs ---------------- */

	/**
	 * Status.
	 *
	 * @param array $s Einstellungen.
	 */
	private function tab_status( array $s ) {
		$all = Templates::all();
		$eff = Schedule::effective_mode( $s, time() );
		$tn  = isset( $all[ $s['template'] ] ) ? $all[ $s['template'] ]['manifest']['name'] : '–';
		$kachel = array(
			array( 'off' === $eff ? 'ok' : 'warn', self::KURZ[ $eff ] ?? 'Aus', 'jetzt wirksam' ),
			array( '', $tn, 'gewähltes Template' ),
			array( '', 'shop' === $s['scope'] ? 'Nur Shop' : 'Ganze Website', 'Bereich' ),
			array( '', (int) $s['end'] ? wp_date( 'd.m.Y H:i', (int) $s['end'] ) : 'offen', 'Ende, danach selbsttätig aus' ),
		);
		echo '<div class="fgc-kacheln">';
		foreach ( $kachel as $k ) {
			printf( '<div class="fgc-kachel %s"><b>%s</b><span>%s</span></div>', esc_attr( $k[0] ), esc_html( $k[1] ), esc_html( $k[2] ) );
		}
		echo '</div>';
		$hinweis = array(
			'off'         => 'Website normal sichtbar',
			'maintenance' => '503, Suchmaschinen warten',
			'coming_soon' => 'noindex, Seite „bald da“',
			'new_shop'    => 'noindex, Shop-Vorschau',
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fgc-form">';
		wp_nonce_field( 'fgc_save_status' );
		echo '<input type="hidden" name="action" value="fgc_save_status">';
		echo '<div class="fgc-karte"><h2>Modus</h2><p>Was Besucher sehen, wenn der Wartungsmodus an ist. Angemeldete Admins sehen immer die normale Seite.</p><fieldset class="fgc-modi">';
		foreach ( self::MODES as $k => $label ) {
			printf( '<label class="fgc-mode" data-mode="%1$s"><input type="radio" name="mode" value="%1$s"%2$s> <strong>%3$s</strong><small>%4$s</small></label>', esc_attr( $k ), checked( $s['mode'], $k, false ), esc_html( self::KURZ[ $k ] ?? $label ), esc_html( $hinweis[ $k ] ?? '' ) );
		}
		echo '</fieldset></div>';
		echo '<div class="fgc-karte"><h2>Gestaltung und Zeitraum</h2>';
		echo '<div class="fgc-zeile"><label for="fgc-template">Template</label><div><select id="fgc-template" name="template">';
		foreach ( $all as $id => $t ) {
			printf( '<option value="%s" data-modes="%s"%s>%s</option>', esc_attr( $id ), esc_attr( implode( ' ', $t['manifest']['modes'] ) ), selected( $s['template'], $id, false ), esc_html( $t['manifest']['name'] . ( $t['builtin'] ? '' : ' (hochgeladen)' ) ) );
		}
		echo '</select></div></div>';
		echo '<div class="fgc-zeile"><b>Bereich</b><div><fieldset>';
		printf( '<label><input type="radio" name="scope" value="site"%s> Ganze Website</label><br>', checked( $s['scope'], 'site', false ) );
		printf( '<label><input type="radio" name="scope" value="shop"%s%s> Nur Shop (Produkte, Kategorien, Warenkorb, Kasse, Konto)</label>', checked( $s['scope'], 'shop', false ), class_exists( 'WooCommerce' ) ? '' : ' disabled' );
		echo class_exists( 'WooCommerce' ) ? '' : '<span class="description">Nur mit WooCommerce verfügbar.</span>';
		echo '</fieldset></div></div>';
		printf( '<div class="fgc-zeile"><label for="fgc-start">Start</label><div><input type="datetime-local" id="fgc-start" name="start" value="%s"><span class="description">leer = sofort</span></div></div>', esc_attr( Schedule::ts_to_local( (int) $s['start'] ) ) );
		printf( '<div class="fgc-zeile"><label for="fgc-end">Ende</label><div><input type="datetime-local" id="fgc-end" name="end" value="%s"><span class="description">leer = bis zum Abschalten; danach schaltet sich der Wartungsmodus selbst ab (Zeitzone: %s)</span></div></div>', esc_attr( Schedule::ts_to_local( (int) $s['end'] ) ), esc_html( wp_timezone_string() ) );
		submit_button( 'Speichern' );
		echo '</div></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fgc-karte">';
		wp_nonce_field( 'fgc_self_test' );
		echo '<input type="hidden" name="action" value="fgc_self_test"><h2>Selbsttest</h2><p>Prüft die öffentliche Startseite ohne Anmeldung.</p>';
		submit_button( 'Jetzt testen', 'secondary', 'submit', false );
		echo '</form>';
		echo '<div class="fgc-karte"><h2>Letzte Änderungen</h2>';
		$this->log_table( 3 );
		printf( '<p><a href="%s">Gesamtes Protokoll ansehen</a></p></div>', esc_url( $this->url( 'protokoll' ) ) );
	}

	/**
	 * Protokoll (alle Einträge, neueste zuerst).
	 *
	 * @param array $s Einstellungen.
	 */
	private function tab_protokoll( array $s ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		echo '<div class="fgc-karte"><h2>Protokoll</h2>';
		$this->log_table( 200 );
		echo '</div>';
	}

	/**
	 * Tabelle der letzten Protokolleinträge.
	 *
	 * @param int $n Anzahl.
	 */
	private function log_table( $n ) {
		echo '<table class="widefat striped fgc-log"><thead><tr><th>Zeit</th><th>Benutzer</th><th>Was</th></tr></thead><tbody>';
		foreach ( array_slice( array_reverse( Log::all() ), 0, $n ) as $e ) {
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( wp_date( 'd.m.Y H:i', (int) $e['time'] ) ), esc_html( $e['user'] ), esc_html( $e['message'] ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * Inhalte (Redaktion).
	 *
	 * @param array $s Einstellungen.
	 */
	private function tab_inhalte( array $s ) {
		$t = Templates::get( (string) $s['template'] );
		if ( ! $t ) {
			echo '<p>Das gewählte Template ist nicht vorhanden.</p>';
			return;
		}
		$id     = $t['manifest']['id'];
		$values = (array) ( $s['values'][ $id ] ?? array() );
		echo '<div class="fgc-inhalte"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fgc-form">';
		wp_nonce_field( 'fgc_save_content' );
		printf( '<input type="hidden" name="action" value="fgc_save_content"><input type="hidden" name="template" value="%s">', esc_attr( $id ) );
		printf( '<p>Template: <strong>%s</strong></p><table class="form-table" role="presentation">', esc_html( $t['manifest']['name'] ) );
		foreach ( (array) $t['manifest']['fields'] as $f ) {
			$key = $f['key'];
			$val = array_key_exists( $key, $values ) ? $values[ $key ] : ( $f['default'] ?? '' );
			printf( '<tr><th scope="row"><label for="fgc-f-%1$s">%2$s</label></th><td>%3$s</td></tr>', esc_attr( $key ), esc_html( $f['label'] ?? $key ), $this->field( $f, $val ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- field() maskiert.
		}
		echo '</table><div class="fgc-karte"><h2>Rechtliches</h2><p>Pflichtangaben stehen im Shop unter Impressum/Datenschutz; hier nur verlinken.</p>';
		$this->legal_setting( 'impressum', 'Impressum', $s );
		$this->legal_setting( 'datenschutz', 'Datenschutz', $s );
		echo '</div><div class="fgc-karte"><h2>Weitere Links</h2>';
		printf( '<p><label><input type="checkbox" name="show_login" value="1"%s> Login-Link anzeigen</label></p>', checked( ! empty( $s['show_login'] ), true, false ) );
		foreach ( array( 1, 2 ) as $number ) {
			printf( '<div class="fgc-zeile"><label for="fgc-social%d-label">Social-Link %d</label><div><input class="regular-text" id="fgc-social%d-label" name="social%d_label" value="%s" placeholder="Bezeichnung"> <input class="regular-text" type="url" name="social%d_url" value="%s" placeholder="https://…" aria-label="Social-Link URL"></div></div>', $number, $number, $number, $number, esc_attr( $s[ 'social' . $number . '_label' ] ), $number, esc_attr( $s[ 'social' . $number . '_url' ] ) );
		}
		echo '</div>';
		submit_button( 'Inhalte speichern' );
		$src = wp_nonce_url( menu_page_url( self::SLUG, false ) . '&fgc_preview=' . $id, 'fgc_preview' );
		printf( '</form><div class="fgc-vorschau"><h2>Vorschau</h2><iframe title="Vorschau der Sperrseite" src="%s"></iframe><p><a href="%s" target="_blank" rel="noopener">In neuem Tab öffnen</a></p></div></div>', esc_url( $src ), esc_url( $src ) );
	}

	/**
	 * Formularfeld je Typ.
	 *
	 * @param array $f   Feld.
	 * @param mixed $val Wert.
	 * @return string
	 */
	private function field( array $f, $val ) {
		$n  = 'f[' . $f['key'] . ']';
		$id = 'fgc-f-' . $f['key'];
		switch ( $f['type'] ) {
			case 'textarea':
			case 'richtext':
				$hint = 'richtext' === $f['type'] ? '<p class="description">Erlaubt: Absätze, fett, kursiv, Links.</p>' : '';
				return sprintf( '<textarea id="%s" name="%s" rows="4" class="large-text">%s</textarea>%s', esc_attr( $id ), esc_attr( $n ), esc_textarea( (string) $val ), $hint );
			case 'datetime':
				return sprintf( '<input type="datetime-local" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $n ), esc_attr( Schedule::ts_to_local( (int) $val ) ) );
			case 'color':
				return sprintf( '<input type="color" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $n ), esc_attr( sanitize_hex_color( (string) $val ) ?: '#000000' ) );
			case 'image':
				$url = $val ? wp_get_attachment_image_url( (int) $val, 'thumbnail' ) : '';
				return sprintf(
					'<div class="fgc-bild"><input type="hidden" id="%1$s" name="%2$s" value="%3$s"><img src="%4$s" alt=""%5$s> <button type="button" class="button fgc-bild-wahl">Bild wählen</button> <button type="button" class="button-link fgc-bild-weg"%6$s>entfernen</button></div>',
					esc_attr( $id ),
					esc_attr( $n ),
					esc_attr( (string) (int) $val ),
					esc_url( (string) $url ),
					$url ? '' : ' hidden',
					$url ? '' : ' hidden'
				);
			case 'url':
				return sprintf( '<input type="url" id="%s" name="%s" value="%s" class="regular-text" placeholder="https://">', esc_attr( $id ), esc_attr( $n ), esc_attr( (string) $val ) );
			case 'email':
				return sprintf( '<input type="email" id="%s" name="%s" value="%s" class="regular-text">', esc_attr( $id ), esc_attr( $n ), esc_attr( (string) $val ) );
			case 'toggle':
				return sprintf( '<input type="hidden" name="%2$s" value="0"><label><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s> an</label>', esc_attr( $id ), esc_attr( $n ), checked( (bool) $val, true, false ) );
			case 'select':
				$o = '';
				foreach ( (array) $f['options'] as $k => $label ) {
					$v  = is_int( $k ) ? (string) $label : (string) $k;
					$o .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( (string) $val, $v, false ), esc_html( (string) $label ) );
				}
				return sprintf( '<select id="%s" name="%s">%s</select>', esc_attr( $id ), esc_attr( $n ), $o );
			case 'number':
				return sprintf( '<input type="number" id="%s" name="%s" value="%s" min="%s" max="%s" class="small-text">', esc_attr( $id ), esc_attr( $n ), esc_attr( (string) (int) $val ), esc_attr( (string) $f['min'] ), esc_attr( (string) $f['max'] ) );
			default:
				return sprintf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text">', esc_attr( $id ), esc_attr( $n ), esc_attr( (string) $val ) );
		}
	}

	/**
	 * Templates.
	 *
	 * @param array $s Einstellungen.
	 */
	private function tab_templates( array $s ) {
		$manage = $this->can_manage_templates();
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Version</th><th>Modi</th><th>Herkunft</th><th>Aktionen</th></tr></thead><tbody>';
		foreach ( Templates::all() as $id => $t ) {
			$m    = $t['manifest'];
			$acts = '';
			if ( $manage ) {
				foreach ( array( 0 => 'Export', 1 => 'Export mit Inhalten' ) as $with => $label ) {
					$acts .= sprintf( '<a class="button button-small" href="%s">%s</a> ', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fgc_export&id=' . $id . '&with_values=' . $with ), 'fgc_export' ) ), esc_html( $label ) );
				}
				if ( ! $t['builtin'] ) {
					$acts .= sprintf( '<a class="button button-small button-link-delete fgc-loeschen" href="%s">Löschen</a>', esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fgc_delete&id=' . $id ), 'fgc_delete' ) ) );
				}
			}
			printf(
				'<tr><td><strong>%s</strong>%s<br><code>%s</code></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $m['name'] ),
				$id === $s['template'] ? ' <span class="fgc-aktiv">aktiv</span>' : '',
				esc_html( $id ),
				esc_html( $m['version'] ),
				esc_html( implode( ', ', array_map( static function ( $x ) { return self::MODES[ $x ] ?? $x; }, $m['modes'] ) ) ),
				$t['builtin'] ? 'mitgeliefert' : 'hochgeladen',
				$acts // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben maskiert.
			);
		}
		echo '</tbody></table>';
		if ( $manage ) {
			echo '<h2>Template hochladen / importieren</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'fgc_upload' );
			echo '<input type="hidden" name="action" value="fgc_upload"><input type="file" name="paket" accept=".zip" required aria-label="Template-Paket (ZIP)"> ';
			submit_button( 'Hochladen', 'secondary', 'submit', false );
			echo '<p class="description">ZIP mit <code>template.json</code> und <code>index.html</code>. Enthält das Paket Inhalte (Export mit Inhalten), werden Texte und Bilder übernommen. Gleiche id ersetzt das vorhandene Template; gespeicherte Inhalte bleiben.</p></form>';
		}
	}

	/**
	 * Zugang.
	 *
	 * @param array $s Einstellungen.
	 */
	private function tab_zugang( array $s ) {
		$link = add_query_arg( 'fgc-vorschau', $s['preview_token'], home_url( '/' ) );
		echo '<h2>Vorschau-Link</h2><p>Wer diesen Link öffnet, sieht 7 Tage lang die echte Website (z. B. Kunden, Verein, Tester).</p>';
		printf( '<p><input type="text" readonly class="large-text code fgc-link" aria-label="Vorschau-Link" value="%s"> <button type="button" class="button fgc-kopieren">Kopieren</button></p>', esc_attr( $link ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'fgc_new_token' );
		echo '<input type="hidden" name="action" value="fgc_new_token">';
		submit_button( 'Neuen Link erzeugen (alter wird ungültig)', 'secondary', 'submit', false );
		echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fgc-form">';
		wp_nonce_field( 'fgc_save_access' );
		echo '<input type="hidden" name="action" value="fgc_save_access"><table class="form-table" role="presentation"><tr><th scope="row">Angemeldete Rollen sehen die Website</th><td><fieldset>';
		foreach ( wp_roles()->get_names() as $role => $name ) {
			$admin = 'administrator' === $role;
			printf( '<label><input type="checkbox" name="roles[]" value="%s"%s%s> %s</label><br>', esc_attr( $role ), checked( $admin || in_array( $role, (array) $s['roles'], true ), true, false ), $admin ? ' disabled' : '', esc_html( translate_user_role( $name ) ) . ( $admin ? ' <span class="description">(immer)</span>' : '' ) );
		}
		echo '</fieldset></td></tr>';
		printf( '<tr><th scope="row"><label for="fgc-ips">IP-Adressen</label></th><td><textarea id="fgc-ips" name="ips" rows="4" class="large-text code">%s</textarea><p class="description">Eine je Zeile, auch Bereiche (203.0.113.0/24, 2001:db8::/32). Deine IP: <code>%s</code></p></td></tr>', esc_textarea( $s['ips'] ), esc_html( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ) );
		printf( '<tr><th scope="row"><label for="fgc-paths">Immer erreichbare Pfade</label></th><td><textarea id="fgc-paths" name="allow_paths" rows="6" class="large-text code">%s</textarea><p class="description">Ein Pfad je Zeile, maximal 50 Zeilen. Beispiele: <code>/mein-konto/</code>, <code>/wp-json/wc/store/</code>, <code>/datenschutz/</code>. Optionales * nur am Ende. Ungültige Zeilen werden beim Speichern verworfen. Login, Admin und Cron sind immer frei.</p></td></tr></table>', esc_textarea( $s['allow_paths'] ) );
		submit_button( 'Speichern' );
		echo '</form><div class="fgc-karte"><h2>Pfad prüfen</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'fgc_check_path' );
		echo '<input type="hidden" name="action" value="fgc_check_path">';
		printf( '<label for="fgc-check-path">Pfad</label> <input id="fgc-check-path" name="path" class="regular-text code" placeholder="/mein-konto/" required> ' );
		submit_button( 'Prüfen', 'secondary', 'submit', false );
		$path_result = get_transient( 'fgc_path_result_' . get_current_user_id() );
		if ( is_string( $path_result ) ) {
			delete_transient( 'fgc_path_result_' . get_current_user_id() );
			printf( '<p class="description">Ergebnis: <strong>%s</strong></p>', esc_html( $path_result ) );
		}
		echo '</form></div><details class="fgc-karte"><summary>Notausgang</summary><p>In <code>wp-config.php</code> eintragen; zum Kopieren markieren:</p><p><code>define( \'FGC_DISABLE\', true );</code></p><p>Schaltet das Plugin ab, Administratoren sind nie gesperrt. Ist der Live-Shop durch Basic-Auth geschützt, funktionieren Vorschau-Link und IP-Freigabe dort nur mit den Zugangsdaten des Zugangsschutzes.</p></details>';
	}

	/** Rechtliche Zielseite oder freie URL einstellen. */
	private function legal_setting( $kind, $label, array $s ) {
		$pages = get_pages( array( 'sort_column' => 'post_title', 'sort_order' => 'ASC' ) );
		printf( '<div class="fgc-zeile"><label for="fgc-%1$s-page">%2$s</label><div><select id="fgc-%1$s-page" name="%1$s_page"><option value="0">Keine Seite auswählen</option>', esc_attr( $kind ), esc_html( $label ) );
		foreach ( $pages as $page ) {
			printf( '<option value="%d"%s>%s</option>', (int) $page->ID, selected( (int) $s[ $kind . '_page' ], (int) $page->ID, false ), esc_html( $page->post_title ) );
		}
		printf( '</select><p><input type="url" class="regular-text" name="%1$s_url" value="%2$s" placeholder="https://…" aria-label="Alternative URL statt der gewählten Seite"><span class="description"> Alternative URL (http/https).%3$s</span></p></div></div>', esc_attr( $kind ), esc_attr( $s[ $kind . '_url' ] ), 'datenschutz' === $kind ? ' Ohne eigene Angabe wird die WordPress-Datenschutzseite verwendet.' : '' );
	}

	/* ---------------- Aktionen ---------------- */

	/** Öffentliche Selbsttest-Anfrage. */
	public function handle_self_test() {
		$this->guard( 'fgc_self_test', 'manage_options' );
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'headers' => array( 'Cache-Control' => 'no-cache' ),
				'timeout' => 10,
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->back( 'status', 'error', 'Achtung: Selbsttest fehlgeschlagen: ' . sanitize_text_field( $response->get_error_message() ) );
		}
		$headers = wp_remote_retrieve_headers( $response );
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		} else {
			$headers = (array) $headers;
		}
		$result = Gate::evaluate_self_test( wp_remote_retrieve_response_code( $response ), $headers, wp_remote_retrieve_body( $response ), Schedule::effective_mode( Settings::all(), time() ) );
		$this->back( 'status', $result['notice'] ?? ( $result['ok'] ? 'success' : 'warning' ), $result['message'] );
	}

	/** Wartungsmodus per Admin-Leiste abschalten. */
	public function handle_quick_off() {
		$this->guard( 'fgc_quick_off', 'manage_options' );
		if ( 'off' !== Settings::get( 'mode' ) ) {
			Gate::instance()->switch_mode( 'off', 'über Admin-Leiste abgeschaltet' );
		}
		$key = 'fgc_quick_off_' . get_current_user_id();
		set_transient( $key, 'Wartungsmodus ausgeschaltet.', 60 );
		$referer = wp_get_referer();
		$target  = ( $referer && 0 === strpos( $referer, admin_url() ) ) ? add_query_arg( 'fgc_mode_off', '1', $referer ) : $this->url( 'status' ); // Meldung erscheint nur im Admin.
		wp_safe_redirect( $target );
		exit;
	}

	/** Meldung nach dem Abschalten in der Admin-Leiste anzeigen. */
	public function quick_off_notice() {
		if ( empty( $_GET['fgc_mode_off'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Hinweis-Weiterleitung.
			return;
		}
		$key = 'fgc_quick_off_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( is_string( $msg ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $msg ) );
		}
	}

	/** Pfadausnahme testen. */
	public function handle_check_path() {
		$this->guard( 'fgc_check_path', 'manage_options' );
		$path  = isset( $_POST['path'] ) && is_scalar( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$check = Access::clean_allow_paths( $path );
		$result = count( $check['paths'] ) === 1 && empty( $check['invalid'] ) && false === strpos( $path, '*' ) && Access::allowed_path( $path, Settings::get( 'allow_paths' ) ) ? 'frei' : 'gesperrt';
		set_transient( 'fgc_path_result_' . get_current_user_id(), $result, 60 );
		$this->back( 'zugang', 'success', 'Pfadprüfung abgeschlossen: ' . $result . '.' );
	}

	/** Status speichern. */
	public function handle_save_status() {
		$this->guard( 'fgc_save_status', 'manage_options' );
		// phpcs:disable WordPress.Security.NonceVerification -- guard() prüft die Nonce.
		$template = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
		$mode     = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'off';
		$scope    = isset( $_POST['scope'] ) && 'shop' === $_POST['scope'] ? 'shop' : 'site';
		$start    = Schedule::local_to_ts( isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( $_POST['start'] ) ) : '' );
		$end      = Schedule::local_to_ts( isset( $_POST['end'] ) ? sanitize_text_field( wp_unslash( $_POST['end'] ) ) : '' );
		// phpcs:enable
		$t = Templates::get( $template );
		if ( ! $t || ! isset( self::MODES[ $mode ] ) ) {
			$this->back( 'status', 'error', 'Ungültige Auswahl.' );
		}
		if ( 'off' !== $mode && ! in_array( $mode, (array) $t['manifest']['modes'], true ) ) {
			$this->back( 'status', 'error', sprintf( 'Das Template „%s“ unterstützt diesen Modus nicht.', $t['manifest']['name'] ) );
		}
		if ( $start && $end && $end <= $start ) {
			$this->back( 'status', 'error', 'Das Ende muss nach dem Start liegen.' );
		}
		$old = Settings::all();
		Settings::update( array( 'template' => $template, 'scope' => $scope, 'start' => $start, 'end' => $end ) );
		if ( $old['mode'] !== $mode ) {
			Gate::instance()->switch_mode( $mode, 'manuell' );
		} else {
			Log::add( 'status', sprintf( 'Einstellungen gespeichert (Template %s, Bereich %s)', $template, $scope ) );
			Gate::instance()->tick();
		}
		$this->back( 'status', 'success', 'Gespeichert.' );
	}

	/** Inhalte speichern (Redaktion). */
	public function handle_save_content() {
		$this->guard( 'fgc_save_content', Plugin::CAP_CONTENT );
		$id = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$t  = Templates::get( $id );
		if ( ! $t ) {
			$this->back( 'inhalte', 'error', 'Template nicht gefunden.' );
		}
		$in  = isset( $_POST['f'] ) && is_array( $_POST['f'] ) ? wp_unslash( $_POST['f'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- je Feldtyp in Engine::clean_value bereinigt.
		$out = array();
		foreach ( (array) $t['manifest']['fields'] as $f ) {
			if ( array_key_exists( $f['key'], $in ) ) {
				$raw = $in[ $f['key'] ];
				if ( 'richtext' === $f['type'] ) {
					$raw = wp_kses_post( (string) $raw );
				}
				$out[ $f['key'] ] = Engine::clean_value( $f, is_array( $raw ) ? '' : $raw );
			}
		}
		$values        = (array) Settings::get( 'values' );
		$values[ $id ] = $out;
		$changes = array(
			'values' => $values,
			'show_login' => isset( $_POST['show_login'] ), // phpcs:ignore WordPress.Security.NonceVerification -- guard() prüft die Nonce.
			'social1_label' => isset( $_POST['social1_label'] ) && is_scalar( $_POST['social1_label'] ) ? sanitize_text_field( wp_unslash( $_POST['social1_label'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'social1_url' => Settings::clean_http_url( isset( $_POST['social1_url'] ) ? wp_unslash( $_POST['social1_url'] ) : '' ), // phpcs:ignore WordPress.Security.NonceVerification
			'social2_label' => isset( $_POST['social2_label'] ) && is_scalar( $_POST['social2_label'] ) ? sanitize_text_field( wp_unslash( $_POST['social2_label'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
			'social2_url' => Settings::clean_http_url( isset( $_POST['social2_url'] ) ? wp_unslash( $_POST['social2_url'] ) : '' ), // phpcs:ignore WordPress.Security.NonceVerification
		);
		foreach ( array( 'impressum', 'datenschutz' ) as $kind ) {
			$page_id = isset( $_POST[ $kind . '_page' ] ) ? absint( wp_unslash( $_POST[ $kind . '_page' ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			$page    = $page_id ? get_post( $page_id ) : null;
			$valid_page = $page && 'page' === $page->post_type && 'publish' === $page->post_status;
			$changes[ $kind . '_page' ] = $valid_page ? $page_id : 0;
			$changes[ $kind . '_url' ]  = $valid_page ? '' : Settings::clean_http_url( isset( $_POST[ $kind . '_url' ] ) ? wp_unslash( $_POST[ $kind . '_url' ] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		Settings::update( $changes );
		Cache::flush();
		Log::add( 'content', 'Inhalte von „' . $t['manifest']['name'] . '“ geändert' );
		$this->back( 'inhalte', 'success', 'Inhalte gespeichert.' );
	}

	/** Zugang speichern. */
	public function handle_save_access() {
		$this->guard( 'fgc_save_access', 'manage_options' );
		// phpcs:disable WordPress.Security.NonceVerification
		$raw_roles = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? wp_unslash( $_POST['roles'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		$roles = array_map( static function ( $role ) { return is_scalar( $role ) ? sanitize_key( $role ) : ''; }, $raw_roles );
		$roles = array_values( array_intersect( $roles, array_keys( wp_roles()->get_names() ) ) );
		$ips   = isset( $_POST['ips'] ) && is_scalar( $_POST['ips'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ips'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$path_input = isset( $_POST['allow_paths'] ) && is_scalar( $_POST['allow_paths'] ) ? sanitize_textarea_field( wp_unslash( $_POST['allow_paths'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		// phpcs:enable
		$checked = Access::clean_allow_paths( $path_input );
		Settings::update( array( 'roles' => $roles, 'ips' => $ips, 'allow_paths' => implode( "\n", $checked['paths'] ) ) );
		Log::add( 'access', 'Zugang geändert' );
		$message = 'Gespeichert.';
		if ( $checked['invalid'] ) {
			$message .= ' Ungültige Zeilen verworfen: ' . implode( ', ', array_map( 'intval', $checked['invalid'] ) ) . '.';
		}
		$this->back( 'zugang', $checked['invalid'] ? 'warning' : 'success', $message );
	}

	/** Neuer Vorschau-Schlüssel. */
	public function handle_new_token() {
		$this->guard( 'fgc_new_token', 'manage_options' );
		Settings::update( array( 'preview_token' => Settings::new_token() ) );
		Log::add( 'access', 'Neuer Vorschau-Link erzeugt' );
		$this->back( 'zugang', 'success', 'Neuer Vorschau-Link erzeugt – der alte gilt nicht mehr.' );
	}

	/** Template hochladen / importieren. */
	public function handle_upload() {
		$this->guard( 'fgc_upload', 'manage_options' );
		if ( ! $this->can_manage_templates() ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		$file = isset( $_FILES['paket'] ) ? $_FILES['paket'] : null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$this->back( 'templates', 'error', 'Upload fehlgeschlagen.' );
		}
		$r = Package::install( $file['tmp_name'], Templates::upload_root() );
		if ( ! $r['ok'] ) {
			$this->back( 'templates', 'error', 'Paket abgelehnt: ' . $r['error'] );
		}
		$id  = $r['manifest']['id'];
		$msg = sprintf( 'Template „%s“ %s installiert.', $r['manifest']['name'], $r['manifest']['version'] );
		if ( is_array( $r['values'] ) ) {
			$values = $r['values'];
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			foreach ( $r['images'] as $key => $path ) {
				$copy = wp_tempnam( basename( $path ) );
				copy( $path, $copy );
				$att = media_handle_sideload( array( 'name' => $id . '-' . basename( $path ), 'tmp_name' => $copy ), 0 );
				$values[ $key ] = is_wp_error( $att ) ? 0 : (int) $att;
			}
			$clean = array();
			foreach ( (array) $r['manifest']['fields'] as $f ) {
				if ( array_key_exists( $f['key'], $values ) ) {
					$clean[ $f['key'] ] = Engine::clean_value( $f, $values[ $f['key'] ] );
				}
			}
			$all        = (array) Settings::get( 'values' );
			$all[ $id ] = $clean;
			Settings::update( array( 'values' => $all ) );
			Package::rrmdir( $r['dir'] . '/' . rtrim( Package::VALUES_DIR, '/' ) );
			@unlink( $r['dir'] . '/values.json' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			$msg .= ' Inhalte und ' . count( $r['images'] ) . ' Bild(er) übernommen.';
		}
		Cache::flush();
		Log::add( 'template', $msg );
		$this->back( 'templates', 'success', $msg );
	}

	/** Template exportieren (ZIP-Download). */
	public function handle_export() {
		$this->guard( 'fgc_export', 'manage_options' );
		if ( ! $this->can_manage_templates() ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		$t = Templates::get( isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $t ) {
			wp_die( 'Template nicht gefunden.' );
		}
		$with   = ! empty( $_GET['with_values'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$id     = $t['manifest']['id'];
		$values = null;
		$images = array();
		if ( $with ) {
			$values = (array) ( Settings::get( 'values' )[ $id ] ?? array() );
			foreach ( (array) $t['manifest']['fields'] as $f ) {
				if ( 'image' === $f['type'] && ! empty( $values[ $f['key'] ] ) ) {
					$path = get_attached_file( (int) $values[ $f['key'] ] );
					if ( $path ) {
						$images[ $f['key'] ] = $path;
					}
				}
			}
		}
		$zip = wp_tempnam( $id . '.zip' );
		Package::export( $t['dir'], $zip, $values, $images );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $id . ( $with ? '-mit-inhalten' : '' ) . '-' . sanitize_file_name( $t['manifest']['version'] ) . '.zip"' );
		// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- $zip kommt aus wp_tempnam(), nicht aus der Eingabe
		header( 'Content-Length: ' . filesize( $zip ) );
		// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- siehe oben
		readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- siehe oben
		@unlink( $zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Hochgeladenes Template löschen. */
	public function handle_delete() {
		$this->guard( 'fgc_delete', 'manage_options' );
		if ( ! $this->can_manage_templates() ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		$id = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $id === Settings::get( 'template' ) && 'off' !== Settings::get( 'mode' ) ) {
			$this->back( 'templates', 'error', 'Das aktive Template kann nicht gelöscht werden, solange der Wartungsmodus an ist.' );
		}
		$ok = Templates::delete( $id );
		if ( $ok ) {
			Log::add( 'template', 'Template „' . $id . '“ gelöscht' );
		}
		$this->back( 'templates', $ok ? 'success' : 'error', $ok ? 'Template gelöscht.' : 'Nicht löschbar.' );
	}

	/* ---------------- Hilfen ---------------- */

	/**
	 * Nonce + Recht prüfen.
	 *
	 * @param string $action Nonce-Aktion.
	 * @param string $cap    Recht.
	 */
	private function guard( $action, $cap ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Zurück zur Seite mit Meldung.
	 *
	 * @param string $tab  Tab.
	 * @param string $type success|error.
	 * @param string $msg  Meldung.
	 */
	private function back( $tab, $type, $msg ) {
		set_transient( 'fgc_notice_' . get_current_user_id(), array( $type, $msg ), 60 );
		wp_safe_redirect( $this->url( $tab ) );
		exit;
	}

	/**
	 * URL eines Tabs.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private function url( $tab ) {
		return admin_url( 'options-general.php?page=' . self::SLUG . '&tab=' . $tab );
	}
}
