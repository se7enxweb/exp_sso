<?php
/**
 * The signed tokens of exp_sso: encoding, signature, claim checks and the request signature of the server to
 * server calls (hives, profile pull). Pure PHP, no kernel class is used, so it is tested without an installation
 * (tests/run.php).
 *
 * A token is   base64url( JSON claims ) "." base64url( HMAC-SHA256( "expsso1." . part1, key ) )
 *
 * The claims always carry:
 *   v    1 (the format)
 *   typ  login | logout | anon            what the token is for; a token of one kind is never accepted as another
 *   iss  the host of the login site       which key list the receiver uses
 *   aud  the host the token is for        a token for forums.example.com is refused by example.com
 *   iat  issued at (unix seconds)
 *   exp  expires at (unix seconds)
 *   jti  a 128 bit random nonce           single use: the receiver stores it and refuses it a second time
 *   kid  the key id                       key rotation: the receiver looks the key up by it
 * and for typ=login also uid, urid (user remote id), login, email.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoToken
{
    /** The format version written into every token */
    const VERSION = 1;

    /** Domain separation prefix of the token signature */
    const SIGNATURE_PREFIX = 'expsso1.';

    /** Domain separation prefix of a request signature */
    const REQUEST_PREFIX = "expsso-request-1\n";

    /** The longest token accepted (bytes); anything longer is refused before it is decoded */
    const MAX_LENGTH = 4096;

    /** The shortest key accepted (bytes) */
    const MIN_KEY_LENGTH = 32;

    /** The kinds of token */
    const TYPES = array( 'login', 'logout', 'anon' );

    /**
     * Signs the claims.
     *
     * @param array $claims typ, iss, aud, iat, exp and the claims of the kind; v, kid and jti are set here
     * @param string $key the shared secret (at least MIN_KEY_LENGTH bytes)
     * @param string $kid the key id
     * @return string the token
     * @throws InvalidArgumentException for a short key or a claim set that is not valid
     */
    public static function encode( array $claims, $key, $kid )
    {
        self::assertKey( $key );
        if ( !self::validKid( $kid ) )
            throw new InvalidArgumentException( 'Not a valid key id' );
        foreach ( array( 'typ', 'iss', 'aud', 'iat', 'exp' ) as $name )
        {
            if ( !isset( $claims[$name] ) )
                throw new InvalidArgumentException( "The claim $name is missing" );
        }
        if ( !in_array( $claims['typ'], self::TYPES, true ) )
            throw new InvalidArgumentException( 'Unknown token type' );
        $claims = array( 'v' => self::VERSION, 'kid' => (string)$kid )
                + $claims
                + array( 'jti' => self::nonce() );
        $json = json_encode( $claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        if ( $json === false )
            throw new InvalidArgumentException( 'The claims cannot be encoded' );
        $payload = self::base64UrlEncode( $json );
        return $payload . '.' . self::signature( $payload, $key );
    }

    /**
     * Reads and verifies a token's signature. The claims are not checked here (see validate()).
     *
     * @param string $token
     * @param callable $keyLookup function( string $kid, string $iss ): string|null, the key or null when unknown
     * @param string|null $error set to a short reason when the token is refused: format, json, version, kid,
     *                           signature
     * @return array|false the claims
     */
    public static function decode( $token, $keyLookup, &$error = null )
    {
        $error = null;
        if ( !is_string( $token ) || $token === '' || strlen( $token ) > self::MAX_LENGTH
             || !preg_match( '/^([A-Za-z0-9_-]{8,})\.([A-Za-z0-9_-]{43})$/', $token, $parts ) )
        {
            $error = 'format';
            return false;
        }
        $json = self::base64UrlDecode( $parts[1] );
        $claims = $json === false ? null : json_decode( $json, true );
        if ( !is_array( $claims ) )
        {
            $error = 'json';
            return false;
        }
        if ( !isset( $claims['v'] ) || $claims['v'] !== self::VERSION )
        {
            $error = 'version';
            return false;
        }
        $kid = isset( $claims['kid'] ) && is_string( $claims['kid'] ) ? $claims['kid'] : '';
        $iss = isset( $claims['iss'] ) && is_string( $claims['iss'] ) ? $claims['iss'] : '';
        if ( !self::validKid( $kid ) )
        {
            $error = 'kid';
            return false;
        }
        $key = call_user_func( $keyLookup, $kid, $iss );
        if ( !is_string( $key ) || strlen( $key ) < self::MIN_KEY_LENGTH )
        {
            $error = 'kid';
            return false;
        }
        if ( !hash_equals( self::signature( $parts[1], $key ), $parts[2] ) )
        {
            $error = 'signature';
            return false;
        }
        return $claims;
    }

    /**
     * Checks the claims of a verified token.
     *
     * @param array $claims from decode()
     * @param array $expect typ (required), aud (string or list of hosts, required), iss (string or list, optional)
     * @param int $now the current time
     * @param int $skew the clock difference allowed between the servers, seconds
     * @param int $maxLifetime the longest exp - iat a token may have, seconds
     * @param string|null $error set to the reason: typ, aud, iss, iat, exp, lifetime, jti, claims
     * @return bool
     */
    public static function validate( array $claims, array $expect, $now, $skew, $maxLifetime, &$error = null )
    {
        $error = null;
        foreach ( array( 'typ', 'iss', 'aud', 'iat', 'exp', 'jti' ) as $name )
        {
            if ( !isset( $claims[$name] ) )
            {
                $error = 'claims';
                return false;
            }
        }
        if ( !is_int( $claims['iat'] ) || !is_int( $claims['exp'] ) || !is_string( $claims['aud'] ) || !is_string( $claims['iss'] ) )
        {
            $error = 'claims';
            return false;
        }
        if ( $claims['typ'] !== $expect['typ'] )
        {
            $error = 'typ';
            return false;
        }
        $audiences = array_map( array( __CLASS__, 'normaliseHost' ), (array)$expect['aud'] );
        if ( !in_array( self::normaliseHost( $claims['aud'] ), $audiences, true ) )
        {
            $error = 'aud';
            return false;
        }
        if ( isset( $expect['iss'] ) )
        {
            $issuers = array_map( array( __CLASS__, 'normaliseHost' ), (array)$expect['iss'] );
            if ( !in_array( self::normaliseHost( $claims['iss'] ), $issuers, true ) )
            {
                $error = 'iss';
                return false;
            }
        }
        if ( $claims['iat'] > $now + $skew )
        {
            $error = 'iat';
            return false;
        }
        if ( $claims['exp'] < $now - $skew )
        {
            $error = 'exp';
            return false;
        }
        if ( $claims['exp'] < $claims['iat'] || $claims['exp'] - $claims['iat'] > $maxLifetime )
        {
            $error = 'lifetime';
            return false;
        }
        if ( !is_string( $claims['jti'] ) || !preg_match( '/^[a-f0-9]{32}$/', $claims['jti'] ) )
        {
            $error = 'jti';
            return false;
        }
        return true;
    }

    /**
     * The signature of a server to server request: method, path, timestamp, body id and the hash of the body.
     *
     * @param string $method GET or POST
     * @param string $path the path of the URL with its query
     * @param int $timestamp unix seconds
     * @param string $body the raw body ('' for GET)
     * @param string $key
     * @param string $sender the host of the sender
     * @return string base64url
     */
    public static function requestSignature( $method, $path, $timestamp, $body, $key, $sender )
    {
        self::assertKey( $key );
        $text = self::REQUEST_PREFIX . strtoupper( (string)$method ) . "\n" . (string)$path . "\n" . (int)$timestamp
              . "\n" . self::normaliseHost( $sender ) . "\n" . hash( 'sha256', (string)$body );
        return self::base64UrlEncode( hash_hmac( 'sha256', $text, $key, true ) );
    }

    /**
     * Checks a request signature in constant time.
     *
     * @return bool
     */
    public static function verifyRequest( $signature, $method, $path, $timestamp, $body, $key, $sender, $now, $skew )
    {
        if ( !is_string( $signature ) || !preg_match( '/^[A-Za-z0-9_-]{43}$/', $signature ) )
            return false;
        if ( !is_numeric( $timestamp ) || abs( (int)$now - (int)$timestamp ) > (int)$skew )
            return false;
        if ( !is_string( $key ) || strlen( $key ) < self::MIN_KEY_LENGTH )
            return false;
        return hash_equals( self::requestSignature( $method, $path, (int)$timestamp, $body, $key, $sender ), $signature );
    }

    /** @return string 32 hex characters from the system's random source */
    public static function nonce()
    {
        return bin2hex( random_bytes( 16 ) );
    }

    /** @return string a new key: 32 random bytes as 64 hex characters */
    public static function newKey()
    {
        return bin2hex( random_bytes( 32 ) );
    }

    /** @return bool whether $kid is a usable key id: 1-32 of [A-Za-z0-9_.-] */
    public static function validKid( $kid )
    {
        return is_string( $kid ) && preg_match( '/^[A-Za-z0-9_.-]{1,32}$/', $kid ) === 1;
    }

    /** @return string a host in lower case without a trailing dot and without the default ports */
    public static function normaliseHost( $host )
    {
        $host = strtolower( trim( (string)$host ) );
        $host = rtrim( $host, '.' );
        return preg_replace( '/:(80|443)$/', '', $host );
    }

    public static function base64UrlEncode( $data )
    {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
    }

    /** @return string|false */
    public static function base64UrlDecode( $data )
    {
        $data = strtr( (string)$data, '-_', '+/' );
        $pad = strlen( $data ) % 4;
        if ( $pad === 1 )
            return false;
        if ( $pad )
            $data .= str_repeat( '=', 4 - $pad );
        return base64_decode( $data, true );
    }

    protected static function signature( $payload, $key )
    {
        return self::base64UrlEncode( hash_hmac( 'sha256', self::SIGNATURE_PREFIX . $payload, $key, true ) );
    }

    protected static function assertKey( $key )
    {
        if ( !is_string( $key ) || strlen( $key ) < self::MIN_KEY_LENGTH )
            throw new InvalidArgumentException( 'The key is shorter than ' . self::MIN_KEY_LENGTH . ' bytes' );
    }
}
