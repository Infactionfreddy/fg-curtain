<?php
/**
 * Plugin Name:       WP Wartungsmodus
 * Description:       Wartungsmodus und Coming-soon-Seite mit Vorlagen, Zeitplan und Zugang für ausgewählte Personen.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            infactionfreddy
 * Author URI:        https://github.com/Infactionfreddy
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-wartungsmodus
 * Update URI:        https://github.com/Infactionfreddy/wp-wartungsmodus
 *
 * @package FGCurtain
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/uebernahme.php';

// Wächter: Alte Kopie „fg-curtain“ noch geladen (gleiche Klassen): still bleiben, beim Aktivieren bzw. im Admin übernehmen.
if ( defined( 'FGC_VERSION' ) && FGC_DIR !== __DIR__ . '/' ) {
	$fgc_uebernahme = static function () {
		wp_plugin_uebernahme( 'fg-curtain' );
	};
	register_activation_hook( __FILE__, $fgc_uebernahme );
	add_action( 'admin_init', static function () {
		if ( current_user_can( 'delete_plugins' ) ) {
			wp_plugin_uebernahme( 'fg-curtain' );
		}
	} );
	return;
}

define( 'FGC_VERSION', '1.3.0' );
define( 'FGC_FILE', __FILE__ );
define( 'FGC_DIR', __DIR__ . '/' );
define( 'FGC_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'FGCurtain\\' ) ) {
			return;
		}
		$file = FGC_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', substr( $class, 10 ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'FGCurtain\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FGCurtain\\Plugin', 'deactivate' ) );

// Admin-Init: alte fg-curtain-Kopie aufräumen, falls noch vorhanden.
add_action( 'admin_init', static function () {
	if ( is_dir( WP_PLUGIN_DIR . '/fg-curtain' ) && ! is_plugin_active( 'fg-curtain/fg-curtain.php' ) && current_user_can( 'delete_plugins' ) ) {
		wp_plugin_uebernahme( 'fg-curtain' );
	}
} );

FGCurtain\Plugin::instance()->boot();
