<?php
/**
 * Einheitlicher Seitenkopf und -fuß (wp-plg). Läuft ohne WordPress. Aufruf: php tests/unit/test-seite.php
 */
require __DIR__ . '/bootstrap.php';
$q = file_get_contents( dirname( __DIR__, 2 ) . '/includes/class-admin.php' );
ok( false !== strpos( $q, '<div class="wrap fgc wp-plg"><h1>Wartungsmodus ' ), 'Wrapper wp-plg, h1 = Menüname' );
ok( false !== strpos( $q, 'wp-plg-status' ) && false !== strpos( $q, 'class="wp-plg-fuss"' ), 'Plakette und Fuß vorhanden' );
ok( false !== strpos( $q, "'settings_page_' . self::SLUG" ), 'Assets laden auf der Seite unter Einstellungen' );
ok( is_file( dirname( __DIR__, 2 ) . '/assets/wp-plg.css' ), 'assets/wp-plg.css vorhanden' );
fertig();
