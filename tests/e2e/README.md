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

Geprüft (37 Prüfungen): Wartung 503 + Retry-After + nicht cachebar · Login/REST/Webhooks · Admin + Adminleiste · angemeldeter
Kunde sieht Sperrseite · Vorschau-Link inkl. Schlüsselwechsel · IP-Liste · „nur Shop“ mit und ohne WooCommerce · geplantes Ende
schaltet selbst ab (Cache-Zustand + Protokoll) · Redaktion: nur Inhalte, maskierte Ausgabe, kein Moduswechsel · Upload mit PHP
abgelehnt, gültiges Paket installiert · keine PHP-Meldungen aus fg-curtain.
