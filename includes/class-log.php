<?php
/**
 * Protokoll der Umschaltungen/Uploads (letzte 100), zusätzlich ins FG-Shield-Audit-Log, falls vorhanden.
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Log.
 */
class Log {

	const OPTION = 'fgc_log';
	const MAX    = 100;

	/**
	 * Eintrag hinzufügen.
	 *
	 * @param string $event   Art (mode, template, content, access).
	 * @param string $message Text.
	 */
	public static function add( $event, $message ) {
		$user  = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$log   = self::all();
		$log[] = array(
			'time'    => time(),
			'user'    => $user && $user->exists() ? $user->user_login : 'System',
			'event'   => (string) $event,
			'message' => mb_substr( (string) $message, 0, 300 ),
		);
		update_option( self::OPTION, array_slice( $log, -self::MAX ), false );
		if ( class_exists( '\FGShield\Log' ) ) {
			\FGShield\Log::add( 'fg_curtain', 'Wartungsmodus: ' . $message, array( 'severity' => \FGShield\Log::INFO ) );
		}
	}

	/**
	 * Alle Einträge (älteste zuerst).
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}
}
