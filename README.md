# WP Wartungsmodus – Wartung, Coming soon & Neuer Shop

WordPress-Plugin, das eine Website **ganz oder nur ihren WooCommerce-Shop** hinter einer Sperrseite verbirgt –
theme-unabhängig, zeitgesteuert, mit Countdown. Die Sperrseiten kommen aus **importierbaren Template-Paketen**
(HTML/CSS/JS); die Redaktion pflegt nur Felder (Texte, Datum, Logo, Farben, Bilder) – ohne HTML.

| Modus | HTTP | Suchmaschinen |
|---|---|---|
| Wartung | 503 + `Retry-After` | bleiben indexiert |
| Coming soon | 200 | `noindex` |
| Neuer Shop | 200 | `noindex` |

Login, Admin, Cron, REST für Angemeldete und Zahlungs-Webhooks bleiben immer erreichbar. Durchlass zusätzlich für
einstellbare Rollen, per geheimem Vorschau-Link oder IP-Liste.

## Template-Sprache

`{{feld}}` (immer maskiert) · `{{#feld}}…{{/feld}}` nur wenn gefüllt/an · `{{^feld}}…{{/feld}}` nur wenn leer/aus · `{{asset:pfad}}` Datei im Paket ·
Systemwerte `{{site_name}} {{site_url}} {{login_url}} {{impressum_url}} {{datenschutz_url}} {{social1_label}} {{social1_url}} {{social2_label}} {{social2_url}} {{mode}} {{ende}} {{year}}` · alle Werte zusätzlich als `window.FGC` für JavaScript.

Impressum, Datenschutz sowie Login- und Social-Links sind optional und werden in den Fußzeilen der mitgelieferten Vorlagen nur bei gesetztem Ziel angezeigt.

## Für Themes: eigene Shop-Seiten

Im Bereich „Nur Shop“ sperrt WP Wartungsmodus WooCommerce-Seiten (Shop, Kategorien, Produkte, Warenkorb, Kasse, Konto), die Store-API und `?wc-ajax=`. Seiten, die das Theme selbst für den Shop baut (z. B. eine Merkliste), meldet es so an:

```php
add_filter( 'fgc_is_shop_request', function ( $shop, $is_rest = false ) {
	return $shop || ( ! $is_rest && is_page( 'merkliste' ) );
}, 10, 2 );
```

## Notfall

```php
define( 'FGC_DISABLE', true ); // wp-config.php – schaltet jede Sperre ab
```

## Entwicklung

```bash
for t in tests/unit/test-*.php; do php "$t" || break; done   # Unit-Tests
node tests/e2e/curtain.mjs                                   # E2E gegen eine laufende Instanz (siehe tests/e2e/README.md)
```
