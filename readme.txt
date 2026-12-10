=== WP Wartungsmodus – Wartung & Coming soon ===
Contributors: infactionfreddy
Tags: maintenance, coming soon, woocommerce, countdown, wartungsmodus
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later

Wartungsmodus, Coming soon und Shop-Eröffnung als theme-unabhängige Sperrseite aus importierbaren Template-Paketen.

== Changelog ==

= 1.4.0 =
* Selbsttest der öffentlichen Antwort, Langläufer-Hinweis und Ausschalten über die Admin-Leiste.
* Rechtliche Links, optionaler Login- und zwei Social-Links in den mitgelieferten Vorlagen.
* Pfadausnahmen validieren und direkt prüfen; Benutzername im Protokoll.

= 1.3.0 =
* Umbenannt von FG Curtain zu WP Wartungsmodus (Ordner und Hauptdatei wp-wartungsmodus).
* Menü nun unter Einstellungen → Wartungsmodus (Slug fg-curtain bleibt), alte Adresse admin.php?page=fg-curtain leitet weiter.
* Übernahme der alten fg-curtain-Kopie bei Aktivierung und im Admin (Einstellungen bleiben erhalten, Ordner wird entfernt).

= 1.2.2 =
* Fehler behoben: Template-Ordner lieferten auf vielen Hostern 500 (Options in .htaccess); vorhandene Ordner werden repariert.

= 1.2.1 =
* Sicherheit: wc-api-Ausnahme nur mit WooCommerce, Store-API-Erkennung robust (Schreibweise, POST), Kaufbar nur nach Besucher.

= 1.2.0 =
* Bereich „Nur Shop“: Store-API und wc-ajax gesperrt, Produkte für gesperrte Besucher nicht kaufbar, REST nur für Bearbeiter/Durchlass-Rollen, Filter fgc_is_shop_request.

= 1.1.0 =
* Templates: umgekehrte Abschnitte {{^feld}}…{{/feld}} (nur wenn leer/aus) – z. B. Paket-Logo als Rückfall, „in Kürze“ ohne Datum.

= 1.0.2 =
* Sicherheit: REST-Sperre greift jetzt nach der WordPress-eigenen Cookie-/Nonce-Prüfung – angemeldete Kunden ohne gültige REST-Nonce können während der Sperre keine Inhalte mehr über /wp-json/ lesen.

= 1.0.1 =
* Templates 1.1.0: eigenes Logo für den dunklen Modus.
* Testinstanz für Import/Export (tests/e2e/frisch).

= 1.0.0 =
* Erste Version.
