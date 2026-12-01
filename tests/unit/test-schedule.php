<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Schedule;
use FGCurtain\Cache;

$now = 1790000000;
$s   = array( 'mode' => 'maintenance', 'start' => 0, 'end' => 0 );

echo "Zeitsteuerung:\n";
gleich( Schedule::effective_mode( $s, $now ), 'maintenance', 'ohne Start/Ende → Modus' );
gleich( Schedule::effective_mode( array_merge( $s, array( 'start' => $now + 60 ) ), $now ), 'off', 'vor Start → off' );
gleich( Schedule::effective_mode( array_merge( $s, array( 'start' => $now - 60 ) ), $now ), 'maintenance', 'nach Start → Modus' );
gleich( Schedule::effective_mode( array_merge( $s, array( 'end' => $now - 1 ) ), $now ), 'off', 'nach Ende → off' );
ok( Schedule::expired( array_merge( $s, array( 'end' => $now - 1 ) ), $now ), 'nach Ende → expired' );
ok( ! Schedule::expired( array_merge( $s, array( 'end' => $now + 60 ) ), $now ), 'vor Ende → nicht expired' );
ok( ! Schedule::expired( array_merge( $s, array( 'mode' => 'off', 'end' => $now - 1 ) ), $now ), 'Modus off → nie expired' );
gleich( Schedule::effective_mode( array_merge( $s, array( 'mode' => 'off' ) ), $now ), 'off', 'Modus off bleibt off' );
gleich( Schedule::effective_mode( array_merge( $s, array( 'mode' => 'quatsch' ) ), $now ), 'off', 'unbekannter Modus → off' );

echo "Ortszeit (Europe/Berlin):\n";
gleich( Schedule::local_to_ts( '2026-07-01T12:00' ), 1782900000, 'Sommerzeit 01.07. 12:00' );
gleich( Schedule::local_to_ts( '2026-12-24T18:00' ), 1798131600, 'Winterzeit 24.12. 18:00' );
gleich( Schedule::ts_to_local( 1782900000 ), '2026-07-01T12:00', 'Rückweg Sommerzeit' );
gleich( Schedule::ts_to_local( 1798131600 ), '2026-12-24T18:00', 'Rückweg Winterzeit' );
gleich( Schedule::local_to_ts( '' ), 0, 'leer → 0' );
gleich( Schedule::local_to_ts( 'morgen' ), 0, 'Unsinn → 0' );
gleich( Schedule::ts_to_local( 0 ), '', '0 → leer' );

echo "Retry-After:\n";
gleich( Schedule::retry_after( array_merge( $s, array( 'end' => $now + 7200 ) ), $now ), 7200, 'Ende in 2 h → 7200' );
gleich( Schedule::retry_after( $s, $now ), 3600, 'ohne Ende → 3600' );
gleich( Schedule::retry_after( array_merge( $s, array( 'end' => $now - 5 ) ), $now ), 3600, 'Ende vorbei → 3600' );

echo "Cache:\n";
gleich( Cache::flush(), array(), 'ohne Cache-Plugin → nichts' );
if ( true ) { // erst zur Laufzeit definieren (sonst existiert die Funktion schon beim ersten flush)
	function wp_cache_clear_cache() { $GLOBALS['geleert'] = true; }
}
gleich( Cache::flush(), array( 'wp-super-cache' ), 'WP Super Cache erkannt' );
ok( ! empty( $GLOBALS['geleert'] ), 'wp_cache_clear_cache aufgerufen' );
fertig();
