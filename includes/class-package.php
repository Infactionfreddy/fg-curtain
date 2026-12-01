<?php
/**
 * Template-Pakete (ZIP): prüfen, installieren, exportieren.
 *
 * Sicherheit: Alles wird vor dem Entpacken geprüft (Endungen, Pfade, Symlinks, Anzahl, Größe, Manifest);
 * entpackt werden nur geprüfte Einträge einzeln. Hochladen dürfen nur Admins (siehe Admin).
 *
 * @package FGCurtain
 */

namespace FGCurtain;

defined( 'ABSPATH' ) || exit;

/**
 * Package.
 */
class Package {

	/**
	 * Schutz für Template-Ordner: Skriptdateien nie ausführen/ausliefern. Bewusst ohne „Options“ – viele Hoster erlauben
	 * das in .htaccess nicht und antworten dann für den ganzen Ordner mit 500. Ordnerlisten verhindert die index.php je Ordner.
	 */
	const HTACCESS = "<FilesMatch \"\\.(php\\d?|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n";

	const EXTENSIONS = array( 'html', 'css', 'js', 'json', 'txt', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'ico', 'woff', 'woff2', 'mp4', 'webm' );
	const MAX_FILES  = 300;
	const MAX_BYTES  = 15728640; // 15 MB entpackt.
	const VALUES_DIR = '_werte/';

	/**
	 * Paket prüfen.
	 *
	 * @param string $zip Pfad zur ZIP-Datei.
	 * @return array ok, manifest, error, prefix, files (Paketname => Zielname)
	 */
	public static function validate( $zip ) {
		$fail = static function ( $msg ) {
			return array( 'ok' => false, 'manifest' => array(), 'error' => $msg, 'prefix' => '', 'files' => array() );
		};
		$z = new \ZipArchive();
		if ( true !== $z->open( (string) $zip ) ) {
			return $fail( 'Keine gültige ZIP-Datei' );
		}
		$names = array();
		$bytes = 0;
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$st   = $z->statIndex( $i );
			$name = (string) $st['name'];
			if ( preg_match( '#(^|/)(__MACOSX|\.DS_Store$|Thumbs\.db$)#', $name ) ) {
				continue; // Reste von macOS/Windows: ignorieren.
			}
			if ( '' === $name || '/' === $name[0] || false !== strpos( $name, '\\' ) || preg_match( '#^[a-z]:#i', $name ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) ) {
				$z->close();
				return $fail( 'Ungültiger Pfad: ' . $name );
			}
			$z->getExternalAttributesIndex( $i, $os, $attr );
			if ( \ZipArchive::OPSYS_UNIX === $os && 0120000 === ( ( $attr >> 16 ) & 0170000 ) ) {
				$z->close();
				return $fail( 'Symbolische Links sind nicht erlaubt: ' . $name );
			}
			if ( '/' === substr( $name, -1 ) ) {
				continue; // Ordner.
			}
			if ( ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), self::EXTENSIONS, true ) ) {
				$z->close();
				return $fail( 'Dateityp nicht erlaubt: ' . $name );
			}
			$bytes  += (int) $st['size'];
			$names[] = $name;
		}
		if ( count( $names ) > self::MAX_FILES ) {
			$z->close();
			return $fail( sprintf( 'Zu viele Dateien (%d, erlaubt %d)', count( $names ), self::MAX_FILES ) );
		}
		if ( $bytes > self::MAX_BYTES ) {
			$z->close();
			return $fail( 'Paket zu groß (entpackt über 15 MB)' );
		}

		// Ein gemeinsamer Oberordner (z. B. „mein-template/…“) wird entfernt.
		$prefix = '';
		if ( ! in_array( 'template.json', $names, true ) ) {
			foreach ( $names as $n ) {
				if ( preg_match( '#^([^/]+/)template\.json$#', $n, $m ) ) {
					$prefix = $m[1];
					break;
				}
			}
		}
		$files = array();
		foreach ( $names as $n ) {
			if ( '' !== $prefix && 0 !== strpos( $n, $prefix ) ) {
				continue;
			}
			$files[ $n ] = substr( $n, strlen( $prefix ) );
		}
		if ( ! in_array( 'template.json', $files, true ) ) {
			$z->close();
			return $fail( 'template.json fehlt' );
		}
		if ( ! in_array( 'index.html', $files, true ) ) {
			$z->close();
			return $fail( 'index.html fehlt' );
		}
		$manifest = json_decode( (string) $z->getFromName( $prefix . 'template.json' ), true );
		$z->close();
		if ( ! is_array( $manifest ) ) {
			return $fail( 'template.json ist kein gültiges JSON' );
		}
		$error = self::check_manifest( $manifest );
		if ( '' !== $error ) {
			return $fail( $error );
		}
		return array( 'ok' => true, 'manifest' => $manifest, 'error' => '', 'prefix' => $prefix, 'files' => $files );
	}

	/**
	 * Manifest prüfen.
	 *
	 * @param array $m template.json.
	 * @return string Fehler oder ''.
	 */
	public static function check_manifest( array $m ) {
		if ( ! isset( $m['id'] ) || ! is_string( $m['id'] ) || ! preg_match( '/^[a-z0-9-]{1,60}$/', $m['id'] ) ) {
			return 'template.json: id fehlt oder ist ungültig (nur a-z, 0-9, -)';
		}
		if ( empty( $m['name'] ) || ! is_string( $m['name'] ) ) {
			return 'template.json: name fehlt';
		}
		if ( empty( $m['version'] ) || ! is_string( $m['version'] ) ) {
			return 'template.json: version fehlt';
		}
		if ( empty( $m['modes'] ) || ! is_array( $m['modes'] ) ) {
			return 'template.json: modes fehlt';
		}
		foreach ( $m['modes'] as $mode ) {
			if ( ! in_array( $mode, Schedule::MODES, true ) ) {
				return 'template.json: unbekannter Modus ' . ( is_string( $mode ) ? $mode : '?' );
			}
		}
		$keys = array();
		foreach ( (array) ( $m['fields'] ?? array() ) as $f ) {
			$key = is_array( $f ) ? (string) ( $f['key'] ?? '' ) : '';
			if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $key ) || isset( $keys[ $key ] ) || in_array( $key, Engine::SYSTEM, true ) ) {
				return 'template.json: Feld-key ungültig oder doppelt: ' . $key;
			}
			$keys[ $key ] = true;
			$type         = (string) ( $f['type'] ?? '' );
			if ( ! in_array( $type, Engine::TYPES, true ) ) {
				return "template.json: unbekannter Feldtyp $type bei $key";
			}
			if ( 'select' === $type && ( empty( $f['options'] ) || ! is_array( $f['options'] ) ) ) {
				return "template.json: select-Feld $key braucht options";
			}
			if ( 'number' === $type && ( ! isset( $f['min'], $f['max'] ) || ! is_numeric( $f['min'] ) || ! is_numeric( $f['max'] ) || $f['min'] >= $f['max'] ) ) {
				return "template.json: number-Feld $key braucht min < max";
			}
		}
		return '';
	}

	/**
	 * Paket nach $root/<id>/ installieren (ersetzt ein vorhandenes Template gleicher id).
	 *
	 * @param string $zip  ZIP-Datei.
	 * @param string $root Zielordner (uploads/fg-curtain).
	 * @return array validate()-Ergebnis + dir, values (array|null), images (Feld => Pfad)
	 */
	public static function install( $zip, $root ) {
		$v = self::validate( $zip );
		if ( ! $v['ok'] ) {
			return $v;
		}
		$dir = rtrim( $root, '/' ) . '/' . $v['manifest']['id'];
		if ( is_dir( $dir ) ) {
			self::rrmdir( $dir );
		}
		self::mkdir( $dir );
		$z = new \ZipArchive();
		$z->open( $zip );
		foreach ( $v['files'] as $from => $to ) {
			$dest = $dir . '/' . $to;
			self::mkdir( dirname( $dest ) );
			file_put_contents( $dest, (string) $z->getFromName( $from ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$z->close();
		self::protect( $dir );

		$values = null;
		$images = array();
		if ( is_file( "$dir/values.json" ) ) {
			$data   = json_decode( (string) file_get_contents( "$dir/values.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$values = is_array( $data['values'] ?? null ) ? $data['values'] : null;
			foreach ( (array) ( $data['images'] ?? array() ) as $key => $rel ) {
				$path = realpath( $dir . '/' . $rel );
				if ( $path && 0 === strpos( $path, realpath( $dir ) . '/' . self::VALUES_DIR ) ) {
					$images[ (string) $key ] = $path;
				}
			}
		}
		return array_merge( $v, array( 'dir' => $dir, 'values' => $values, 'images' => $images ) );
	}

	/**
	 * Template-Ordner als ZIP exportieren, optional mit Inhalten.
	 *
	 * @param string     $dir     Template-Ordner.
	 * @param string     $out_zip Ziel-ZIP.
	 * @param array|null $values  Feldwerte oder null (ohne Inhalte).
	 * @param array      $images  Feld => Pfad der Bilddatei (wird als _werte/<feld>.<endung> eingepackt).
	 */
	public static function export( $dir, $out_zip, $values = null, array $images = array() ) {
		$z = new \ZipArchive();
		$z->open( $out_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
		$base = realpath( $dir );
		$it   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$rel = substr( $file->getPathname(), strlen( $base ) + 1 );
			if ( $file->isLink() || in_array( basename( $rel ), array( 'index.php', '.htaccess', 'values.json' ), true ) || 0 === strpos( $rel, self::VALUES_DIR ) ) {
				continue;
			}
			$z->addFile( $file->getPathname(), $rel );
		}
		if ( null !== $values ) {
			$refs = array();
			foreach ( $images as $key => $path ) {
				if ( is_file( $path ) && in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::EXTENSIONS, true ) ) {
					$refs[ $key ] = self::VALUES_DIR . preg_replace( '/[^a-z0-9_]/', '', (string) $key ) . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
					$z->addFile( $path, $refs[ $key ] );
				}
			}
			$z->addFromString( 'values.json', (string) json_encode( array( 'values' => $values, 'images' => $refs ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		}
		$z->close();
	}

	/**
	 * Schutzdateien: kein Verzeichnislisting, keine Skriptausführung (Apache).
	 *
	 * @param string $dir Ordner.
	 */
	private static function protect( $dir ) {
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST );
		$dirs = array( $dir );
		foreach ( $it as $f ) {
			if ( $f->isDir() ) {
				$dirs[] = $f->getPathname();
			}
		}
		foreach ( $dirs as $d ) {
			file_put_contents( "$d/index.php", "<?php // Stille.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		file_put_contents( "$dir/.htaccess", self::HTACCESS ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Schutzdatei in allen vorhandenen Template-Ordnern erneuern (Update von ≤ 1.2.1: dort stand noch „Options“).
	 *
	 * @param string $root Hochlade-Ordner der Templates.
	 * @return int Anzahl erneuerter Ordner.
	 */
	public static function refresh_protection( $root ) {
		$n = 0;
		foreach ( (array) glob( rtrim( (string) $root, '/' ) . '/*/.htaccess' ) as $f ) {
			if ( is_string( $f ) && self::HTACCESS !== (string) file_get_contents( $f ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				file_put_contents( $f, self::HTACCESS ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Ordner anlegen.
	 *
	 * @param string $d Ordner.
	 */
	private static function mkdir( $d ) {
		if ( ! is_dir( $d ) ) {
			mkdir( $d, 0755, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Ordner rekursiv löschen (folgt keinen Links).
	 *
	 * @param string $dir Ordner.
	 */
	public static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return;
		}
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			$f->isDir() && ! $f->isLink() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
