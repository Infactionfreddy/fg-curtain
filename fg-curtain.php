<?php
/**
 * Plugin Name:       FG Curtain – Wartung & Coming soon
 * Description:       Wartungsmodus, Coming soon und Shop-Eröffnung als theme-unabhängige Sperrseite – aus importierbaren Template-Paketen, deren Inhalte die Redaktion ohne HTML pflegt.
 * Version:           1.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            FG Production
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fg-curtain
 * Update URI:        https://github.com/Infactionfreddy/fg-curtain
 *
 * @package FGCurtain
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'FGC_VERSION' ) ) {
	return;
}

define( 'FGC_VERSION', '1.2.2' );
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

FGCurtain\Plugin::instance()->boot();
