<?php
require __DIR__ . '/bootstrap.php';

/**
 * Übernahme der alten fg-curtain-Kopie behält Einstellungen, entfernt den alten Ordner
 * und aktiviert stattdessen wp-wartungsmodus/wp-wartungsmodus.php.
 */

echo "Übernahme behält Einstellungen:\n";

// --- WP-Nachbildungen, die wp_plugin_uebernahme braucht ---
define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/fgc-uebernahme-plugins' );
@mkdir( WP_PLUGIN_DIR, 0777, true );
$alt_dir = WP_PLUGIN_DIR . '/fg-curtain';
@mkdir( $alt_dir, 0777, true );

// uninstall.php des alten Plugins schreibt eine Markerdatei, wenn es läuft.
file_put_contents( $alt_dir . '/uninstall.php', "<?php\nfile_put_contents( sys_get_temp_dir() . '/fgc-uebernahme-marker', 'x' );\n" );

// active_plugins enthält den alten Plugin-Basename.
$GLOBALS['active_plugins'] = array( 'fg-curtain/fg-curtain.php' );
function is_plugin_active( $plugin ) {
    return in_array( $plugin, $GLOBALS['active_plugins'] ?? array(), true );
}
function is_plugin_active_for_network( $plugin ) {
    return false;
}
function is_multisite() {
    return false;
}
function deactivate_plugins( $plugin, $network_deactivating = false ) {
    global $active_plugins;
    $active_plugins = array_values( array_filter( $active_plugins, static fn( $p ) => $p !== $plugin ) );
}
function get_plugins( $plugin_folder = '' ) {
    if ( false !== strpos( $plugin_folder, 'fg-curtain' ) ) {
        return array( 'fg-curtain.php' => array( 'Name' => 'FG Curtain' ) );
    }
    return array();
}
function current_user_can( $cap ) {
    return true;
}
function WP_Filesystem( $args = array(), $title = '', $parent = '' ) {
    global $wp_filesystem;
    $wp_filesystem = new class {
        public function delete( $path, $recursive = false ) {
            if ( is_dir( $path ) ) {
                $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
                foreach ( $it as $f ) {
                    $f->isDir() && ! $f->isLink() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
                }
                return rmdir( $path );
            }
            return @unlink( $path );
        }
        public function wp_plugins_dir() {
            return WP_PLUGIN_DIR;
        }
    };
    return true;
}
function trailingslashit( $string ) {
    return rtrim( (string) $string, '/' ) . '/';
}

// Stub-Dateien für require_once in uebernahme.php (ABSPATH = tests/unit/).
@mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/plugin.php', '<?php' );
file_put_contents( ABSPATH . 'wp-admin/includes/file.php', '<?php' );

// wp_plugin_uebernahme laden (aus includes/uebernahme.php).
require __DIR__ . '/../../includes/uebernahme.php';

// --- Einstellungen setzen (Modus coming_soon + Zeitfenster) ---
update_option( 'fgc_settings', array(
    'mode'          => 'coming_soon',
    'scope'         => 'site',
    'template'      => 'coming-soon',
    'start'         => time(),
    'end'           => time() + 86400,
    'roles'         => array( 'administrator' ),
    'preview_token' => 'abcdef',
    'ips'           => '',
    'allow_paths'   => '',
    'values'        => array(),
) );

echo "  → vor Übernahme: mode=" . get_option( 'fgc_settings')['mode'] . "\n";

// --- Übernahme ausführen (simuliert Aktivierung des neuen Plugins) ---
wp_plugin_uebernahme( 'fg-curtain' );
$GLOBALS['active_plugins'][] = 'wp-wartungsmodus/wp-wartungsmodus.php';

// Neues Plugin aktivieren (übernahme 'aktiviert' das neue Plugin).
$GLOBALS['active_plugins'][] = 'wp-wartungsmodus/wp-wartungsmodus.php';

// Optionen unverändert.
$s = get_option( 'fgc_settings');
gleich( 'coming_soon', $s['mode'], 'Mode coming_soon bleibt erhalten' );
gleich( 'site', $s['scope'], 'Scope site bleibt erhalten' );

// Markerdatei darf nicht geschrieben sein (uninstall.php nicht ausgeführt).
ok( ! file_exists( sys_get_temp_dir() . '/fgc-uebernahme-marker' ), 'uninstall.php des alten Plugins nicht ausgeführt' );

// Alter Ordner weg.
ok( ! is_dir( $alt_dir ), 'Alter Ordner fg-curtain entfernt' );

// active_plugins: alt weg, neu drin.
ok( ! in_array( 'fg-curtain/fg-curtain.php', $GLOBALS['active_plugins'], true ), 'fg-curtain/fg-curtain.php nicht mehr aktiv' );
ok( in_array( 'wp-wartungsmodus/wp-wartungsmodus.php', $GLOBALS['active_plugins'], true ), 'wp-wartungsmodus/wp-wartungsmodus.php aktiv' );

// Aufräumen.
@unlink( sys_get_temp_dir() . '/fgc-uebernahme-marker' );
@rmdir( $alt_dir );

fertig();
