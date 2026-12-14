<?php
/**
 * Tests of exp_sso that need no installation (the token format, signatures, claim checks, request signatures).
 * Run: php tests/run.php   (exit code 0 = PASS). The flows against real installations are proven in doc/EXAMPLES.md.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );
set_error_handler( function ( $no, $message, $file, $line )
{
    throw new ErrorException( $message, 0, $no, $file, $line );
} );
require __DIR__ . '/../classes/expssotoken.php';
require __DIR__ . '/../classes/expssoschema.php';
require __DIR__ . '/../classes/expssoservice.php';

$passed = 0;
$failed = 0;
function check( $name, $condition )
{
    global $passed, $failed;
    if ( $condition )
        ++$passed;
    else
    {
        ++$failed;
        echo "FAIL $name\n";
    }
}

$key = str_repeat( 'k', 64 );
$other = str_repeat( 'o', 64 );
$keys = array( 'k1' => $key, 'k2' => $other );
$lookup = function ( $kid, $iss ) use ( $keys )
{
    return isset( $keys[$kid] ) ? $keys[$kid] : null;
};
$now = 1800000000;
$claims = array( 'typ' => 'login', 'iss' => 'login.example.com', 'aud' => 'forums.example.com', 'iat' => $now, 'exp' => $now + 60,
                 'uid' => 42, 'urid' => 'abc', 'login' => 'jane', 'email' => 'jane@example.com' );
$expect = array( 'typ' => 'login', 'aud' => array( 'forums.example.com' ), 'iss' => 'login.example.com' );

// round trip
$token = expSsoToken::encode( $claims, $key, 'k1' );
$decoded = expSsoToken::decode( $token, $lookup, $error );
check( 'round trip decodes', is_array( $decoded ) && $decoded['uid'] === 42 && $decoded['kid'] === 'k1' && $decoded['v'] === 1 );
check( 'round trip validates', $decoded && expSsoToken::validate( $decoded, $expect, $now + 5, 30, 300, $error ) );
check( 'nonce is 32 hex', $decoded && preg_match( '/^[a-f0-9]{32}$/', $decoded['jti'] ) === 1 );
check( 'two tokens differ in their nonce', expSsoToken::encode( $claims, $key, 'k1' ) !== $token );
check( 'url safe', preg_match( '/^[A-Za-z0-9_.-]+$/', $token ) === 1 );

// tampering
list( $payload, $signature ) = explode( '.', $token );
$json = json_decode( expSsoToken::base64UrlDecode( $payload ), true );
$json['uid'] = 1;
$forged = expSsoToken::base64UrlEncode( json_encode( $json, JSON_UNESCAPED_SLASHES ) ) . '.' . $signature;
check( 'changed claim refused', expSsoToken::decode( $forged, $lookup, $error ) === false && $error === 'signature' );
$flipped = $payload . '.' . ( $signature[0] === 'A' ? 'B' : 'A' ) . substr( $signature, 1 );
check( 'changed signature refused', expSsoToken::decode( $flipped, $lookup, $error ) === false && $error === 'signature' );
check( 'other key refused', expSsoToken::decode( expSsoToken::encode( $claims, $other, 'k1' ), $lookup, $error ) === false && $error === 'signature' );
check( 'unknown kid refused', expSsoToken::decode( expSsoToken::encode( $claims, $key, 'k9' ), $lookup, $error ) === false && $error === 'kid' );
check( 'empty refused', expSsoToken::decode( '', $lookup, $error ) === false && $error === 'format' );
check( 'garbage refused', expSsoToken::decode( 'abc.def', $lookup, $error ) === false && $error === 'format' );
check( 'array refused', expSsoToken::decode( array( 'x' ), $lookup, $error ) === false && $error === 'format' );
check( 'too long refused', expSsoToken::decode( str_repeat( 'a', 5000 ) . '.' . str_repeat( 'b', 43 ), $lookup, $error ) === false && $error === 'format' );
$noJson = expSsoToken::base64UrlEncode( 'not json at all' ) . '.' . $signature;
check( 'not json refused', expSsoToken::decode( $noJson, $lookup, $error ) === false && $error === 'json' );
$json2 = $json;
$json2['v'] = 2;
check( 'other version refused', expSsoToken::decode( expSsoToken::base64UrlEncode( json_encode( $json2 ) ) . '.' . $signature, $lookup, $error ) === false && $error === 'version' );
// a key shorter than the minimum is never used, even when the lookup returns it
$shortLookup = function () { return 'short'; };
check( 'short key from lookup refused', expSsoToken::decode( $token, $shortLookup, $error ) === false && $error === 'kid' );
$threw = false;
try { expSsoToken::encode( $claims, 'short', 'k1' ); } catch ( InvalidArgumentException $e ) { $threw = true; }
check( 'short key cannot sign', $threw );
$threw = false;
try { expSsoToken::encode( array( 'typ' => 'admin' ) + $claims, $key, 'k1' ); } catch ( InvalidArgumentException $e ) { $threw = true; }
check( 'unknown type cannot be signed', $threw );
$threw = false;
try { expSsoToken::encode( $claims, $key, 'bad kid!' ); } catch ( InvalidArgumentException $e ) { $threw = true; }
check( 'bad kid cannot sign', $threw );

// claims
check( 'expired refused', !expSsoToken::validate( $decoded, $expect, $now + 60 + 31, 30, 300, $error ) && $error === 'exp' );
check( 'expiry inside skew accepted', expSsoToken::validate( $decoded, $expect, $now + 60 + 29, 30, 300, $error ) );
check( 'issued in the future refused', !expSsoToken::validate( $decoded, $expect, $now - 31, 30, 300, $error ) && $error === 'iat' );
check( 'clock behind inside skew accepted', expSsoToken::validate( $decoded, $expect, $now - 29, 30, 300, $error ) );
check( 'other audience refused', !expSsoToken::validate( $decoded, array( 'aud' => 'example.com' ) + $expect, $now, 30, 300, $error ) && $error === 'aud' );
check( 'audience case and trailing dot', expSsoToken::validate( $decoded, array( 'aud' => 'FORUMS.example.com.' ) + $expect, $now, 30, 300, $error ) );
check( 'other issuer refused', !expSsoToken::validate( $decoded, array( 'iss' => 'evil.example.net' ) + $expect, $now, 30, 300, $error ) && $error === 'iss' );
check( 'other type refused', !expSsoToken::validate( $decoded, array( 'typ' => 'logout' ) + $expect, $now, 30, 300, $error ) && $error === 'typ' );
$long = expSsoToken::decode( expSsoToken::encode( array( 'exp' => $now + 3600 ) + $claims, $key, 'k1' ), $lookup );
check( 'too long a lifetime refused', !expSsoToken::validate( $long, $expect, $now, 30, 300, $error ) && $error === 'lifetime' );
$noJti = $decoded;
$noJti['jti'] = 'x';
check( 'bad nonce refused', !expSsoToken::validate( $noJti, $expect, $now, 30, 300, $error ) && $error === 'jti' );
$stringTime = $decoded;
$stringTime['exp'] = (string)$stringTime['exp'];
check( 'string time refused', !expSsoToken::validate( $stringTime, $expect, $now, 30, 300, $error ) && $error === 'claims' );
$port = expSsoToken::decode( expSsoToken::encode( array( 'aud' => 'forums.example.test:8080' ) + $claims, $key, 'k1' ), $lookup );
check( 'audience with a port', expSsoToken::validate( $port, array( 'aud' => 'forums.example.test:8080' ) + $expect, $now, 30, 300, $error ) );
check( 'default port dropped', expSsoToken::normaliseHost( 'Example.com:443' ) === 'example.com' );

// request signatures
$body = '{"event":"user.update"}';
$sig = expSsoToken::requestSignature( 'POST', '/expsso/hive', $now, $body, $key, 'login.example.com' );
check( 'request signature verifies', expSsoToken::verifyRequest( $sig, 'POST', '/expsso/hive', $now, $body, $key, 'login.example.com', $now + 10, 30 ) );
check( 'changed body refused', !expSsoToken::verifyRequest( $sig, 'POST', '/expsso/hive', $now, $body . ' ', $key, 'login.example.com', $now, 30 ) );
check( 'changed path refused', !expSsoToken::verifyRequest( $sig, 'POST', '/expsso/hive2', $now, $body, $key, 'login.example.com', $now, 30 ) );
check( 'changed method refused', !expSsoToken::verifyRequest( $sig, 'GET', '/expsso/hive', $now, $body, $key, 'login.example.com', $now, 30 ) );
check( 'other sender refused', !expSsoToken::verifyRequest( $sig, 'POST', '/expsso/hive', $now, $body, $key, 'evil.example.net', $now, 30 ) );
check( 'old request refused', !expSsoToken::verifyRequest( $sig, 'POST', '/expsso/hive', $now, $body, $key, 'login.example.com', $now + 31, 30 ) );
check( 'other key refused', !expSsoToken::verifyRequest( $sig, 'POST', '/expsso/hive', $now, $body, $other, 'login.example.com', $now, 30 ) );
check( 'malformed signature refused', !expSsoToken::verifyRequest( 'x', 'POST', '/expsso/hive', $now, $body, $key, 'login.example.com', $now, 30 ) );

// year 2038: times past 2^31 - 1 (2038-01-19 03:14:07 UTC) work in tokens, request signatures and the tables
check( 'PHP is 64-bit (exp_sso refuses a 32-bit PHP)', PHP_INT_SIZE >= 8 );
foreach ( array( '2038' => 2147483647 + 1000, '2100' => 4102444800 ) as $year => $later )
{
    $late = expSsoToken::decode( expSsoToken::encode( array( 'iat' => $later, 'exp' => $later + 60 ) + $claims, $key, 'k1' ), $lookup, $error );
    check( "token after $year decodes with integer times", is_array( $late ) && is_int( $late['exp'] ) && $late['exp'] === $later + 60 );
    check( "token after $year validates", $late && expSsoToken::validate( $late, $expect, $later + 5, 30, 300, $error ) );
    check( "token after $year expires", $late && !expSsoToken::validate( $late, $expect, $later + 60 + 31, 30, 300, $error ) && $error === 'exp' );
    $lateSig = expSsoToken::requestSignature( 'POST', '/expsso/hive', $later, $body, $key, 'login.example.com' );
    check( "request signature after $year verifies", expSsoToken::verifyRequest( $lateSig, 'POST', '/expsso/hive', $later, $body, $key, 'login.example.com', $later + 10, 30 ) );
}
$definition = expSsoSchema::definition();
$timeColumns = 0;
foreach ( expSsoSchema::TIME_COLUMNS as $table => $columns )
{
    foreach ( $columns as $column )
    {
        ++$timeColumns;
        check( "$table.$column is bigint", isset( $definition[$table]['fields'][$column] ) && $definition[$table]['fields'][$column]['type'] === 'bigint' );
    }
}
check( 'every time column is listed', $timeColumns === 11 );
foreach ( $definition as $table => $def )
{
    foreach ( $def['fields'] as $column => $field )
    {
        if ( $field['type'] === 'int' && !in_array( $column, array( 'enabled', 'hits', 'attempts', 'hive_id', 'state', 'user_id' ), true ) )
            check( "$table.$column: an int column that is not a counter, flag or id", false );
    }
}
include __DIR__ . '/../share/db_schema.dba';
$shipped = isset( $schema ) ? $schema : array();
unset( $shipped['_info'] );
$expected = $definition;
ksort( $expected );
check( 'share/db_schema.dba matches the definition', $shipped === $expected );
$patterns = array( 'mysql' => '%s bigint(20)', 'postgresql' => '%s bigint', 'sqlite' => '%s INTEGER ', 'oracle' => '%s NUMBER(19)' );
foreach ( $patterns as $engine => $pattern )
{
    $sql = (string)file_get_contents( __DIR__ . "/../sql/$engine/schema.sql" );
    $ok = true;
    foreach ( expSsoSchema::TIME_COLUMNS as $table => $columns )
    {
        $create = preg_match( '/CREATE TABLE (?:IF NOT EXISTS )?' . $table . ' \((.*?)\n\)/s', $sql, $m ) ? $m[1] : '';
        foreach ( $columns as $column )
            $ok = $ok && strpos( $create, "\n  " . sprintf( $pattern, $column ) ) !== false;
    }
    check( "sql/$engine/schema.sql: 64-bit time columns", $ok );
    check( "sql/$engine/upgrade-1.0.1.sql exists", is_file( __DIR__ . "/../sql/$engine/upgrade-1.0.1.sql" ) );
}
foreach ( array( 'mysql', 'postgresql' ) as $engine )
{
    $statements = implode( "\n", expSsoSchema::upgradeStatements( $engine ) );
    $file = (string)file_get_contents( __DIR__ . "/../sql/$engine/upgrade-1.0.1.sql" );
    $ok = true;
    foreach ( expSsoSchema::TIME_COLUMNS as $table => $columns )
        foreach ( $columns as $column )
            $ok = $ok && preg_match( "/ALTER TABLE $table [^\n]*\b$column\b/", $statements ) && preg_match( "/ALTER TABLE $table [^\n]*\b$column\b/", $file );
    check( "upgrade of $engine widens every time column (console and file)", $ok );
}
check( 'no upgrade statements for sqlite and oracle (already 64-bit)', !expSsoSchema::upgradeStatements( 'sqlite' ) && !expSsoSchema::upgradeStatements( 'oracle' ) );

// the is_logged_in cookie on a kernel without eZSession::siteCookieOptions(): where and as long as the session cookie
$o = expSsoService::cookieOptionsFromParams( array( 'lifetime' => 0, 'path' => '/', 'domain' => '', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax' ), $now );
check( 'is_logged_in: session cookie lifetime, path, Secure, SameSite', $o === array( 'expires' => 0, 'path' => '/', 'domain' => '', 'secure' => true, 'httponly' => false, 'samesite' => 'Lax' ) );
$o = expSsoService::cookieOptionsFromParams( array( 'lifetime' => 3600, 'path' => '/forum', 'domain' => '.example.com', 'secure' => false ), $now );
check( 'is_logged_in: a lifetime counts from now, path and domain kept, never HttpOnly', $o['expires'] === $now + 3600 && $o['path'] === '/forum' && $o['domain'] === '.example.com' && $o['secure'] === false && $o['httponly'] === false && !isset( $o['samesite'] ) );
check( 'is_logged_in: empty path is /', expSsoService::cookieOptionsFromParams( array( 'path' => '' ), $now )['path'] === '/' );
check( 'is_logged_in: the kernel\'s cookie name', expSsoService::LOGGED_IN_COOKIE === 'is_logged_in' );

// helpers
check( 'new key is 64 hex', preg_match( '/^[a-f0-9]{64}$/', expSsoToken::newKey() ) === 1 );
check( 'base64url round trip', expSsoToken::base64UrlDecode( expSsoToken::base64UrlEncode( "\xff\xfe\x00abc" ) ) === "\xff\xfe\x00abc" );
check( 'base64url refuses bad length', expSsoToken::base64UrlDecode( 'a' ) === false );

echo ( $failed ? 'FAIL' : 'PASS' ) . " $passed passed, $failed failed (PHP " . PHP_VERSION . ")\n";
exit( $failed ? 1 : 0 );
