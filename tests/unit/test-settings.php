<?php
require __DIR__ . '/bootstrap.php';
use FGCurtain\Settings;

echo "Einstellungen:\n";
gleich( Settings::get( 'mode' ), 'off', 'Standardmodus ist off' );
gleich( Settings::get( 'scope' ), 'site', 'Standardbereich ist site' );
gleich( Settings::get( 'template' ), 'neuer-shop', 'Standard-Template neuer-shop' );
gleich( Settings::get( 'roles' ), array( 'administrator', 'editor', 'shop_manager' ), 'Standard-Durchlassrollen' );
ok( false !== strpos( Settings::get( 'allow_paths' ), '/wp-json/wc/v3/wc_paypal/' ), 'Webhook-Liste enthält PayPal' );
ok( (bool) preg_match( '/^[0-9a-f]{32}$/', Settings::get( 'preview_token' ) ), 'Vorschau-Token 32 Hex-Zeichen' );
$token = Settings::get( 'preview_token' );
gleich( Settings::get( 'preview_token' ), $token, 'Vorschau-Token bleibt stabil' );

Settings::update( array( 'mode' => 'maintenance', 'gibtsnicht' => 1 ) );
gleich( Settings::get( 'mode' ), 'maintenance', 'update setzt mode' );
gleich( Settings::get( 'scope' ), 'site', 'andere Werte bleiben erhalten' );
ok( ! array_key_exists( 'gibtsnicht', Settings::all() ), 'unbekannter Schlüssel wird verworfen' );
gleich( Settings::get( 'gibtsnicht' ), null, 'get unbekannt → null' );
fertig();
