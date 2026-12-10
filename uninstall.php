<?php
/**
 * Deinstallation: Einstellungen, Protokoll, Recht und hochgeladene Templates entfernen.
 *
 * @package FGCurtain
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'fgc_settings' );
delete_option( 'fgc_log' );
delete_option( 'fgc_schutz' );
foreach ( array( 'administrator', 'editor', 'shop_manager' ) as $name ) {
	$role = get_role( $name );
	if ( $role ) {
		$role->remove_cap( 'fgc_edit_content' );
	}
}
wp_clear_scheduled_hook( 'fgc_hourly' );

$uploads = wp_upload_dir( null, false );
$dir     = trailingslashit( $uploads['basedir'] ) . 'fg-curtain';
if ( is_dir( $dir ) && 0 === strpos( realpath( $dir ), realpath( $uploads['basedir'] ) ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() && ! $f->isLink() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}
delete_option( 'fgc_mode_started_at' );
