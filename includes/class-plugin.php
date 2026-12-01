<?php
/**
 * Start: Komponenten laden, Aktivierung/Deaktivierung.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
class Plugin {

	/** Recht für die Redaktion (nur Inhalte der Sperrseite). */
	const CAP_CONTENT = 'fgc_edit_content';

	/** Rollen, die das Redaktionsrecht bei der Aktivierung bekommen. */
	const CONTENT_ROLES = array( 'administrator', 'editor', 'shop_manager' );

	/**
	 * Instanz.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks registrieren.
	 */
	public function boot() {
		// 1.2.2: Schutzdateien hochgeladener Templates einmalig erneuern (bis 1.2.1 stand dort „Options“ → 500 bei vielen Hostern).
		add_action(
			'init',
			static function () {
				if ( '2' !== get_option( 'fgc_schutz' ) ) {
					Package::refresh_protection( Templates::upload_root() );
					update_option( 'fgc_schutz', '2', true );
				}
			},
			5
		);
		foreach ( array( 'Gate', 'Admin', 'Updater' ) as $component ) {
			$class = __NAMESPACE__ . '\\' . $component;
			if ( class_exists( $class ) ) {
				$class::instance()->register();
			}
		}
	}

	/**
	 * Aktivierung: Redaktionsrecht vergeben, Einstellungen anlegen.
	 */
	public static function activate() {
		foreach ( self::CONTENT_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				$role->add_cap( self::CAP_CONTENT );
			}
		}
		Settings::all();
		if ( ! wp_next_scheduled( 'fgc_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'fgc_hourly' );
		}
	}

	/**
	 * Deaktivierung: Sperre wirkt nicht mehr (Plugin aus), Cron entfernen, Cache leeren.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'fgc_hourly' );
		if ( class_exists( __NAMESPACE__ . '\\Cache' ) ) {
			Cache::flush();
		}
	}
}
