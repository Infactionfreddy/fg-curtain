# Changelog

## 1.2.2 – 2026-12-01

- **Fehler behoben:** Hochgeladene Templates wurden auf vielen Shared-Hostern ohne Gestaltung angezeigt – die Schutzdatei `.htaccess` im Template-Ordner enthielt `Options -Indexes -ExecCGI`, was dort nicht erlaubt ist (Server antwortet für den ganzen Ordner mit 500). Die Zeile entfällt (Ordnerlisten verhindert weiter die `index.php` je Ordner, Skriptdateien bleiben gesperrt). Vorhandene Template-Ordner werden beim ersten Laden nach dem Update automatisch repariert.

## 1.2.1 – 2026-12-01

- **Sicherheit:** `?wc-api=` öffnet Seiten nur noch, wenn WooCommerce aktiv ist (WooCommerce beendet solche Anfragen selbst). Ohne WooCommerce war damit jede Seite trotz Sperre erreichbar – betrifft alle Versionen ab 1.0.0.
- **Sicherheit:** Store-API-Erkennung ohne Groß-/Kleinschreibung (wie WordPress-Routen) und über die tatsächlich aufgelöste Route – auch `rest_route`/`wc-ajax` per POST.
- **Sicherheit:** „Kaufbar“ hängt nur noch am Besucher (Rolle, Vorschau-Link, IP), nicht am Pfad – über `admin-ajax.php` oder Webhook-Ausnahmen ließ sich sonst trotz geschlossenem Shop etwas in den Warenkorb legen.

## 1.2.0 – 2026-12-01

- **Bereich „Nur Shop“ vollständig:** Auch WooCommerce-Store-API (`/wp-json/wc/store/…`: Warenkorb, Kasse, Produktdaten für Blöcke) und `?wc-ajax=…` sind für gesperrte Besucher zu. Vorher konnte man bei gesperrten Shop-Seiten über die Schnittstelle weiter bestellen.
- **Kaufbutton aus:** Solange der Shop für einen Besucher zu ist, sind Produkte nicht kaufbar – auch in Produktblöcken auf offenen Seiten (z. B. Startseite) und über Links wie `?add-to-cart=ID`.
- **Angemeldete Kunden:** REST ist während einer Sperre nur noch für Nutzer frei, die Beiträge bearbeiten dürfen (Block-Editor) oder eine Durchlass-Rolle haben. Vorher passierte jeder Angemeldete – ein Kunde konnte trotz Sperre über die Store-API bestellen.
- **Neuer Filter `fgc_is_shop_request`** für Theme-eigene Shop-Seiten (z. B. eine Merkliste), siehe README.

## 1.1.0 – 2026-12-01

- Template-Sprache: umgekehrte Abschnitte `{{^feld}}…{{/feld}}` – Inhalt nur, wenn das Feld leer bzw. aus ist (Rückfälle wie „Paket-Logo, solange kein eigenes gewählt ist“ oder „in Kürze“ ohne Datum).

## 1.0.2 – 2026-12-01

- **Sicherheit:** Die REST-Sperre läuft jetzt nach der WordPress-eigenen Cookie-/Nonce-Prüfung. Vorher konnten angemeldete Nutzer ohne Durchlass-Rolle (z. B. Kunden) während einer Sperre veröffentlichte Inhalte über `/wp-json/` abrufen.

## 1.0.1 – 2026-12-01

- Templates 1.1.0: optionales Feld „Logo für dunklen Modus“ (dunkle Logos waren im Dunkelmodus kaum sichtbar).
- Frische Testinstanz `tests/e2e/frisch` (Docker) für Import/Export zwischen Websites; E2E-Prüfungen unabhängig von gespeicherten Inhalten.

## 1.0.0 – 2026-12-01

Erste Version.

- Drei Modi: **Wartung** (HTTP 503 + Retry-After), **Coming soon** und **Neuer Shop** (200 + noindex) – für die ganze Website oder nur den WooCommerce-Shop.
- Zeitsteuerung mit Start und Ende; am Ende schaltet sich die Sperre selbst ab. Seiten-Cache bekannter Plugins wird bei jeder Zustandsänderung geleert.
- Immer erreichbar: Login, Admin, Cron, REST für Angemeldete, Zahlungs-Webhooks (PayPal, Stripe, WooPayments). Durchlass für einstellbare Rollen, per Vorschau-Link oder IP-Liste; Administratoren immer.
- Template-Pakete (ZIP mit `template.json` + `index.html`): Felder für die Redaktion (Text, Datum, Bild, Farbe, Link, Schalter, Auswahl, Zahl …), typgerechte Maskierung aller Platzhalter, Export/Import zwischen Websites inkl. Inhalten und Bildern.
- Mitgeliefert: Wartung (Fortschrittsbalken, Countdown bis Ende), Coming soon und Neuer Shop (Countdown, Vorschau-Kacheln), hell/dunkel, ohne externe Ressourcen.
- Verwaltung „Vorhang“: Status, Inhalte mit Live-Vorschau (eigenes Recht `fgc_edit_content` für die Redaktion), Templates, Zugang, Protokoll.
- Signierte Updates über GitHub-Releases (Ed25519).
