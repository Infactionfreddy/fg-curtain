# FG Curtain – Wartung, Coming soon & Neuer Shop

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

## Notfall

```php
define( 'FGC_DISABLE', true ); // wp-config.php – schaltet jede Sperre ab
```

## Entwicklung

```bash
for t in tests/unit/test-*.php; do php "$t" || break; done   # Unit-Tests
node tests/e2e/curtain.mjs                                   # E2E gegen eine laufende Instanz (siehe tests/e2e/README.md)
```

Design: `docs/superpowers/specs/2026-12-01-fg-curtain-design.md` · Plan: `docs/superpowers/plans/2026-12-01-fg-curtain.md`
