<?php
/**
 * Signed server to server requests of exp_sso (hive events, profile pull) and their verification.
 *
 * Headers of a signed request:
 *   X-ExpSso-Sender     the sender's public host
 *   X-ExpSso-Kid        the key id
 *   X-ExpSso-Timestamp  unix seconds (checked against ClockSkew)
 *   X-ExpSso-Signature  expSsoToken::requestSignature() of method, path, timestamp, sender and body
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoHttp
{
    /**
     * Sends a signed request.
     *
     * @param string $method GET or POST
     * @param string $url absolute URL (http only when RequireHttps=disabled)
     * @param string $body the raw body (JSON for POST)
     * @param string $kid
     * @param string $key
     * @param int $timeout seconds
     * @return array( int status, string body, string error )
     */
    public static function send( $method, $url, $body, $kid, $key, $timeout = 10 )
    {
        $parts = parse_url( $url );
        if ( !is_array( $parts ) || !isset( $parts['scheme'], $parts['host'] ) )
            return array( 0, '', 'bad url' );
        $scheme = strtolower( $parts['scheme'] );
        if ( $scheme !== 'https' && ( $scheme !== 'http' || expSsoConfig::requireHttps() ) )
            return array( 0, '', 'https required' );
        $path = ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
        $sender = expSsoConfig::publicHost();
        $timestamp = time();
        $headers = array(
            'X-ExpSso-Sender: ' . $sender,
            'X-ExpSso-Kid: ' . $kid,
            'X-ExpSso-Timestamp: ' . $timestamp,
            'X-ExpSso-Signature: ' . expSsoToken::requestSignature( $method, $path, $timestamp, $body, $key, $sender ),
            'Accept: application/json',
            'User-Agent: exp_sso/' . exp_ssoInfo::VERSION,
        );
        if ( $method === 'POST' )
            $headers[] = 'Content-Type: application/json';
        if ( !function_exists( 'curl_init' ) )
            return array( 0, '', 'the PHP extension curl is missing' );
        $ch = curl_init( $url );
        curl_setopt_array( $ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => max( 1, (int)$timeout ),
            CURLOPT_CONNECTTIMEOUT => max( 1, min( 10, (int)$timeout ) ),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ) );
        if ( $method === 'POST' )
            curl_setopt( $ch, CURLOPT_POSTFIELDS, $body );
        $proxy = eZINI::instance()->variable( 'ProxySettings', 'ProxyServer' );
        if ( is_string( $proxy ) && $proxy !== '' )
            curl_setopt( $ch, CURLOPT_PROXY, $proxy );
        $response = curl_exec( $ch );
        $status = (int)curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        $error = $response === false ? curl_error( $ch ) : '';
        if ( PHP_VERSION_ID < 80000 )
            curl_close( $ch );
        return array( $status, $response === false ? '' : (string)$response, $error );
    }

    /**
     * Verifies the signature of the current request against the trusted senders (host => kid).
     *
     * @param array $trusted host => key id
     * @param string $body the raw body
     * @param string|null $error the reason when false: headers, sender, key, signature
     * @return string|false the sender's host
     */
    public static function verifyCurrent( array $trusted, $body, &$error = null )
    {
        $sender = self::header( 'X-ExpSso-Sender' );
        $kid = self::header( 'X-ExpSso-Kid' );
        $timestamp = self::header( 'X-ExpSso-Timestamp' );
        $signature = self::header( 'X-ExpSso-Signature' );
        if ( $sender === '' || $kid === '' || $timestamp === '' || $signature === '' )
        {
            $error = 'headers';
            return false;
        }
        $sender = expSsoToken::normaliseHost( $sender );
        $hosts = array();
        foreach ( $trusted as $host => $trustedKid )
            $hosts[expSsoToken::normaliseHost( $host )] = $trustedKid;
        if ( !isset( $hosts[$sender] ) )
        {
            $error = 'sender';
            return false;
        }
        // the key id must be the one configured for the sender (or, during a rotation, CurrentKey)
        if ( $kid !== $hosts[$sender] && $kid !== expSsoKeys::currentKid() )
        {
            $error = 'key';
            return false;
        }
        $key = expSsoKeys::get( $kid );
        if ( $key === null )
        {
            $error = 'key';
            return false;
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
        $path = isset( $_SERVER['REQUEST_URI'] ) ? (string)$_SERVER['REQUEST_URI'] : '/';
        if ( !expSsoToken::verifyRequest( $signature, $method, $path, $timestamp, $body, $key, $sender, time(), expSsoConfig::clockSkew() ) )
        {
            $error = 'signature';
            return false;
        }
        return $sender;
    }

    /** @return string a request header ('' when missing) */
    public static function header( $name )
    {
        $key = 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) );
        return isset( $_SERVER[$key] ) && is_string( $_SERVER[$key] ) ? trim( $_SERVER[$key] ) : '';
    }

    /**
     * Sends the browser to $url (an absolute URL exp_sso built, or a checked path of this site) and ends the request.
     * The URL is sent as it is: it is already encoded, and eZURI::encodeURL() would encode the query twice.
     */
    public static function go( $url )
    {
        if ( !headers_sent() )
        {
            header( 'Cache-Control: no-store, private' );
            header( 'Referrer-Policy: no-referrer' );
            header( 'Location: ' . $url, true, 302 );
        }
        $escaped = htmlspecialchars( $url, ENT_QUOTES | ENT_SUBSTITUTE );
        echo '<!DOCTYPE html><html><head><meta http-equiv="refresh" content="0;url=' . $escaped . '"></head><body><a href="' . $escaped . '">Continue</a></body></html>';
        eZExecution::cleanExit();
    }

    /** Sends a JSON answer and ends the request. */
    public static function json( $status, array $data )
    {
        if ( !headers_sent() )
        {
            header( 'Content-Type: application/json; charset=utf-8', true, (int)$status );
            header( 'Cache-Control: no-store' );
            header( 'X-Robots-Tag: noindex' );
        }
        echo json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        eZExecution::cleanExit();
    }
}
