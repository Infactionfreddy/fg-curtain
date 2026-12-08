# E2E-Tests

Laufen gegen eine **Test-Instanz** (WordPress + WooCommerce, FG Curtain aktiv) – nie gegen eine Live-Seite:
das Skript ändert Einstellungen, legt die Testbenutzer `fgc-kunde`/`fgc-redakteur` und das Template `e2e-test` an
und räumt am Ende wieder auf. Braucht Google Chrome (Playwright `channel: 'chrome'`) und `zip`.

```bash
npm install
FGC_BASE=http://localhost:8088 \
FGC_WPCLI='/pfad/zu/local/wp --quiet' \
FGC_ADMIN_USER=… FGC_ADMIN_PASS=… \
FGC_DEBUG_LOG=/pfad/zu/wp-content/debug.log \
node tests/e2e/curtain.mjs
```

Geprüft (40 Prüfungen): Wartung 503 + Retry-After + nicht cachebar · Login/REST/Webhooks · Admin + Adminleiste · REST nur mit gültiger Nonce · angemeldeter
Kunde sieht Sperrseite · Vorschau-Link inkl. Schlüsselwechsel und nicht cachebar · IP-Liste · „nur Shop“ mit und ohne WooCommerce · geplantes Ende
schaltet selbst ab (Cache-Zustand + Protokoll) · Redaktion: nur Inhalte, maskierte Ausgabe, kein Moduswechsel · Upload mit PHP
abgelehnt, gültiges Paket installiert · keine PHP-Meldungen aus fg-curtain.

## Zweite Instanz (Import/Export)

`tests/e2e/frisch/docker-compose.yml` startet ein leeres WordPress (ohne WooCommerce) auf Port 8089 mit diesem Plugin;
`tests/e2e/frisch/wp …` ist WP-CLI dafür. Abnahme 01.12.: „Export mit Inhalten“ aus einer WooCommerce-Seite → Upload hier → Sperrseite identisch (Texte, Countdown, Logo, Hintergrund, 3 Kacheln, Farbe; 6 Bilder in der Mediathek).
