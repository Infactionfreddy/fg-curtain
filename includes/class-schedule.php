<?php
/**
 * Zeitsteuerung: Start/Ende, Ortszeit der Website, Retry-After.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Schedule.
 */
class Schedule {

	const MODES = array( 'maintenance', 'coming_soon', 'new_shop' );

	/**
	 * Wirksamer Modus zu einem Zeitpunkt ('off' außerhalb von Start/Ende).
	 *
	 * @param array $settings Einstellungen.
	 * @param int   $now      Unix-Zeit.
	 * @return string
	 */
	public static function effective_mode( array $settings, $now ) {
		$mode  = (string) ( $settings['mode'] ?? 'off' );
		$start = (int) ( $settings['start'] ?? 0 );
		$end   = (int) ( $settings['end'] ?? 0 );
		if ( ! in_array( $mode, self::MODES, true ) || ( $start && $now < $start ) || ( $end && $now >= $end ) ) {
			return 'off';
		}
		return $mode;
	}

	/**
	 * Ende erreicht, Modus noch an → muss abgeschaltet werden.
	 *
	 * @param array $settings Einstellungen.
	 * @param int   $now      Unix-Zeit.
	 * @return bool
	 */
	public static function expired( array $settings, $now ) {
		$end = (int) ( $settings['end'] ?? 0 );
		return in_array( (string) ( $settings['mode'] ?? 'off' ), self::MODES, true ) && $end && $now >= $end;
	}

	/**
	 * Eingabe „2026-12-24T18:00“ in Website-Zeit → Unix-Zeit (0 bei leer/ungültig).
	 *
	 * @param string $local Datum/Zeit.
	 * @return int
	 */
	public static function local_to_ts( $local ) {
		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', (string) $local, wp_timezone() );
		return $dt ? $dt->getTimestamp() : 0;
	}

	/**
	 * Unix-Zeit → „2026-12-24T18:00“ in Website-Zeit (leer bei 0).
	 *
	 * @param int $ts Unix-Zeit.
	 * @return string
	 */
	public static function ts_to_local( $ts ) {
		return $ts ? ( new \DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( wp_timezone() )->format( 'Y-m-d\TH:i' ) : '';
	}

	/**
	 * Sekunden bis zum geplanten Ende (sonst 1 Stunde) für den Retry-After-Header.
	 *
	 * @param array $settings Einstellungen.
	 * @param int   $now      Unix-Zeit.
	 * @return int
	 */
	public static function retry_after( array $settings, $now ) {
		$end = (int) ( $settings['end'] ?? 0 );
		return $end > $now ? $end - $now : 3600;
	}

	/**
	 * Ist ein offener, aktiver Modus länger als die Schwelle eingeschaltet?
	 *
	 * @param array $settings Einstellungen.
	 * @param int   $started Aktivierungszeit.
	 * @param int   $now     Aktuelle Zeit.
	 * @param int   $hours   Schwelle in Stunden.
	 * @return bool
	 */
	public static function long_running( array $settings, $started, $now, $hours = 24 ) {
		$mode = (string) ( $settings['mode'] ?? 'off' );
		$start = (int) ( $settings['start'] ?? 0 );
		return in_array( $mode, self::MODES, true ) && ( ! $start || (int) $now >= $start ) && empty( $settings['end'] ) && (int) $started > 0 && ( (int) $now - (int) $started ) > max( 0, (int) $hours ) * HOUR_IN_SECONDS;
	}

	/**
	 * Anzahl voller Tage seit Aktivierung.
	 *
	 * @param int $started Aktivierungszeit.
	 * @param int $now     Aktuelle Zeit.
	 * @return int
	 */
	public static function running_days( $started, $now ) {
		return max( 1, (int) floor( max( 0, (int) $now - (int) $started ) / DAY_IN_SECONDS ) );
	}
}
