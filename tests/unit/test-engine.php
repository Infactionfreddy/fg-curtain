<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Engine;

$m = array(
	'id'     => 't',
	'fields' => array(
		array( 'key' => 'titel', 'type' => 'text', 'default' => 'Bald da' ),
		array( 'key' => 'text', 'type' => 'textarea' ),
		array( 'key' => 'info', 'type' => 'richtext' ),
		array( 'key' => 'start', 'type' => 'datetime' ),
		array( 'key' => 'farbe', 'type' => 'color', 'default' => '#D60000' ),
		array( 'key' => 'logo', 'type' => 'image' ),
		array( 'key' => 'button', 'type' => 'url' ),
		array( 'key' => 'mail', 'type' => 'email' ),
		array( 'key' => 'social', 'type' => 'toggle' ),
		array( 'key' => 'stil', 'type' => 'select', 'options' => array( 'hell', 'dunkel' ), 'default' => 'hell' ),
		array( 'key' => 'fortschritt', 'type' => 'number', 'min' => 0, 'max' => 100, 'default' => 0 ),
	),
);
$sys = array( 'site_name' => 'Royals & Co', 'site_url' => 'https://shop.test', 'login_url' => 'https://shop.test/wp-login.php', 'mode' => 'new_shop', 'ende' => '', 'year' => '2026', 'asset_base' => 'https://shop.test/wp-content/uploads/fg-curtain/t/', 'image_urls' => array( 7 => 'https://shop.test/logo.png' ) );
$f = function ( $key ) use ( $m ) {
	foreach ( $m['fields'] as $x ) {
		if ( $x['key'] === $key ) {
			return $x;
		}
	}
};
$r = function ( $html, $values = array() ) use ( $m, $sys ) {
	return Engine::render( $html, $m, $values, $sys );
};

echo "Maskierung:\n";
gleich( $r( '{{titel}}', array( 'titel' => 'Tom & "Jerry" <b>' ) ), 'Tom &amp; &quot;Jerry&quot; &lt;b&gt;', 'Text wird HTML-maskiert' );
gleich( $r( '<img alt="{{titel}}">', array( 'titel' => '" onerror="x' ) ), '<img alt="&quot; onerror=&quot;x">', 'Text im Attribut sicher' );
gleich( $r( '<a href="{{button}}">', array( 'button' => 'javascript:alert(1)' ) ), '<a href="">', 'javascript:-URL → leer' );
gleich( $r( '<a href="{{button}}">', array( 'button' => 'https://x.de/?a=1&b=2' ) ), '<a href="https://x.de/?a=1&amp;b=2">', 'URL maskiert' );
$rich = $r( '{{info}}', array( 'info' => '<p>Hi <script>x</script><strong>du</strong></p>' ) );
ok( false === stripos( $rich, '<script' ) && false !== strpos( $rich, '<strong>du</strong>' ), 'richtext ohne script, mit strong' );
gleich( $r( '{{farbe}}', array( 'farbe' => 'red;}</style>' ) ), '#D60000', 'ungültige Farbe → Default' );
gleich( $r( '{{start}}', array( 'start' => 1798131600 ) ), '2026-12-24T17:00:00+00:00', 'datetime → ISO 8601 UTC' );
gleich( $r( '{{logo}}', array( 'logo' => 7 ) ), 'https://shop.test/logo.png', 'Bild-ID → URL' );
gleich( $r( '{{logo}}', array( 'logo' => 99 ) ), '', 'unbekanntes Bild → leer' );
gleich( $r( '{{mail}}', array( 'mail' => 'kein-mail' ) ), '', 'ungültige Mail → leer' );
gleich( $r( '{{text}}', array( 'text' => "a<b\nc" ) ), "a&lt;b<br />\nc", 'textarea mit Zeilenumbruch' );
gleich( $r( '{{stil}}', array( 'stil' => 'pink' ) ), 'hell', 'select nur erlaubte Werte' );

echo "clean_value:\n";
gleich( Engine::clean_value( $f( 'fortschritt' ), '150' ), 100, 'number 150 → 100 (max)' );
gleich( Engine::clean_value( $f( 'fortschritt' ), '-5' ), 0, 'number -5 → 0 (min)' );
gleich( Engine::clean_value( $f( 'fortschritt' ), 'abc' ), 0, 'number abc → Default' );
gleich( Engine::clean_value( $f( 'start' ), '2026-12-24T18:00' ), 1798131600, 'datetime Ortszeit → Unix' );
gleich( Engine::clean_value( $f( 'titel' ), "Zeile\nzwei <i>x</i>" ), 'Zeile zwei <i>x</i>', 'text einzeilig, Zeichen bleiben wörtlich (Maskierung bei Ausgabe)' );
gleich( $r( '{{titel}}', array( 'titel' => 'Für Papa <3' ) ), 'Für Papa &lt;3', '„<3“ bleibt erhalten' );
gleich( Engine::clean_value( $f( 'social' ), '1' ), true, 'toggle 1 → true' );
gleich( Engine::clean_value( $f( 'social' ), '' ), false, 'toggle leer → false' );
gleich( Engine::clean_value( $f( 'logo' ), '12abc' ), 12, 'image → Zahl' );
gleich( Engine::clean_value( $f( 'button' ), 'ftp://x' ), '', 'url nur http/https/mailto' );

echo "Abschnitte und Platzhalter:\n";
gleich( $r( '{{#social}}A{{/social}}', array( 'social' => false ) ), '', 'toggle aus → Abschnitt weg' );
gleich( $r( '{{#social}}A{{/social}}', array( 'social' => true ) ), 'A', 'toggle an → Abschnitt da' );
gleich( $r( '[{{#text}}<p>{{text}}</p>{{/text}}]' ), '[]', 'leeres textarea → Abschnitt weg' );
gleich( $r( '{{#fortschritt}}<b>{{fortschritt}}%</b>{{/fortschritt}}', array( 'fortschritt' => 0 ) ), '', 'number 0 → Abschnitt weg' );
gleich( $r( '{{#fortschritt}}<b>{{fortschritt}}%</b>{{/fortschritt}}', array( 'fortschritt' => 40 ) ), '<b>40%</b>', 'number 40 → 40%' );
gleich( $r( '{{^text}}in Kürze{{/text}}' ), 'in Kürze', 'umgekehrter Abschnitt: leer → Inhalt' );
gleich( $r( '{{^text}}in Kürze{{/text}}', array( 'text' => 'x' ) ), '', 'umgekehrter Abschnitt: gefüllt → weg' );
gleich( $r( '{{#start}}{{start}}{{/start}}{{^start}}{{ende}}{{/start}}' ), '', 'Datum-Rückfall: ohne start und ende → leer' );
gleich( Engine::render( '{{#start}}{{start}}{{/start}}{{^start}}{{ende}}{{/start}}', $m, array(), array_merge( $sys, array( 'ende' => '2026-12-15T17:00:00+00:00' ) ) ), '2026-12-15T17:00:00+00:00', 'Datum-Rückfall auf ende' );
gleich( $r( '{{^logo}}<img src="{{asset:logo.webp}}">{{/logo}}' ), '<img src="https://shop.test/wp-content/uploads/fg-curtain/t/logo.webp">', 'ohne Bild → Paket-Logo' );
gleich( $r( '{{^social}}A{{/social}}', array( 'social' => true ) ), '', 'umgekehrt bei toggle an → weg' );
gleich( $r( '{{gibtsnicht}}' ), '', 'unbekannter Platzhalter → leer' );
gleich( $r( '{{{titel}}}', array( 'titel' => '<b>' ) ), '&lt;b&gt;', 'dreifache Klammern ebenfalls maskiert' );
gleich( $r( '{{titel}}' ), 'Bald da', 'Default aus dem Manifest' );
gleich( $r( '{{titel}}', array( 'titel' => '{{site_name}}' ) ), '{{site_name}}', 'Werte werden nicht erneut ausgewertet' );
gleich( $r( '{{site_name}} {{year}} {{mode}}' ), 'Royals &amp; Co 2026 new_shop', 'Systemwerte' );
gleich( $r( '{{asset:img/bg.webp}}' ), 'https://shop.test/wp-content/uploads/fg-curtain/t/img/bg.webp', 'Asset-URL' );
gleich( $r( '{{asset:../x}}' ), '', 'Asset mit .. → leer' );

echo "JavaScript-Daten:\n";
$js = Engine::js_data( $m, array( 'titel' => '</script><script>alert(1)', 'start' => 1798131600, 'social' => true, 'fortschritt' => 40 ), $sys );
gleich( substr_count( strtolower( $js ), '</script>' ), 1, 'nur das schließende </script>' );
ok( 0 === strpos( $js, '<script>window.FGC=' ), 'beginnt mit window.FGC' );
$data = json_decode( substr( $js, strlen( '<script>window.FGC=' ), -strlen( ';</script>' ) ), true );
gleich( $data['start'] ?? null, '2026-12-24T17:00:00+00:00', 'start als ISO' );
gleich( $data['social'] ?? null, true, 'toggle als bool' );
gleich( $data['fortschritt'] ?? null, 40, 'number als Zahl' );
gleich( $data['mode'] ?? null, 'new_shop', 'mode enthalten' );
gleich( $data['titel'] ?? null, '</script><script>alert(1)', 'Text als Rohwert (sicher kodiert)' );

echo "Einbau ins HTML:\n";
$html = $r( "<html><head><title>x</title></head><body>{{titel}}</body></html>" );
ok( (bool) preg_match( '#<script>window\.FGC=.*;</script></head>#s', $html ), 'Daten direkt vor </head>' );
ok( (bool) preg_match( '#<script>window\.FGC=.*;</script><body>#s', $r( '<!doctype html><body>x</body>' ) ), 'ohne head: vor <body>' );
gleich( $r( '<p>Fragment</p>' ), '<p>Fragment</p>', 'Fragment ohne head/body bleibt unverändert' );
fertig();
