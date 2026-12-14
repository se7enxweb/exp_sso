<?php
/**
 * Where exp_sso may send a browser: the member sites of the login site, the login site of a member, and return paths
 * after a sign-in. Nothing else, so none of the views is an open redirect.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoHosts
{
    /** @return string[] the member hosts of the login site (normalised) */
    public static function members()
    {
        return array_values( array_unique( array_map( array( 'expSsoToken', 'normaliseHost' ),
                                                      expSsoConfig::getArray( 'IssuerSettings', 'Members' ) ) ) );
    }

    /** @return bool */
    public static function isMember( $host )
    {
        return is_string( $host ) && $host !== '' && in_array( expSsoToken::normaliseHost( $host ), self::members(), true );
    }

    /**
     * The base URL of a member site (no trailing slash), or null when the host is not a member or is not reached
     * over https while RequireHttps is on.
     *
     * @return string|null
     */
    public static function memberBaseURL( $host )
    {
        if ( !self::isMember( $host ) )
            return null;
        $host = expSsoToken::normaliseHost( $host );
        $urls = array();
        foreach ( expSsoConfig::getArray( 'IssuerSettings', 'MemberURL' ) as $key => $url )
            $urls[expSsoToken::normaliseHost( $key )] = $url;
        $url = isset( $urls[$host] ) ? rtrim( $urls[$host], '/' ) : 'https://' . $host;
        return self::checkedBase( $url );
    }

    /** @return string[] the audiences this member site accepts */
    public static function audiences()
    {
        $list = array_map( array( 'expSsoToken', 'normaliseHost' ), expSsoConfig::getArray( 'MemberSettings', 'Audiences' ) );
        if ( !$list )
            $list = array( expSsoConfig::publicHost() );
        return array_values( array_unique( $list ) );
    }

    /** @return string the login site's host as configured on a member */
    public static function issuer()
    {
        return expSsoToken::normaliseHost( expSsoConfig::get( 'MemberSettings', 'Issuer' ) );
    }

    /** @return string|null the base URL of the login site, checked */
    public static function issuerBaseURL()
    {
        $url = rtrim( expSsoConfig::get( 'MemberSettings', 'IssuerURL' ), '/' );
        if ( $url === '' && self::issuer() !== '' )
            $url = 'https://' . self::issuer();
        return $url === '' ? null : self::checkedBase( $url );
    }

    /** @return string|null the base URL for server to server requests to the login site */
    public static function issuerServerURL()
    {
        $url = rtrim( expSsoConfig::get( 'MemberSettings', 'IssuerServerURL' ), '/' );
        return $url === '' ? self::issuerBaseURL() : self::checkedBase( $url );
    }

    /** @return bool whether the login is listed in [SecuritySettings] ExcludedLogins */
    public static function excluded( $login )
    {
        return in_array( strtolower( (string)$login ), array_map( 'strtolower', expSsoConfig::getArray( 'SecuritySettings', 'ExcludedLogins' ) ), true );
    }

    /** @return string|null $url when it is an http(s) URL without user info (https unless RequireHttps=disabled) */
    public static function checkedBase( $url )
    {
        $parts = parse_url( $url );
        if ( !is_array( $parts ) || !isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] )
             || isset( $parts['query'] ) || isset( $parts['fragment'] ) )
            return null;
        $scheme = strtolower( $parts['scheme'] );
        if ( $scheme !== 'https' && ( $scheme !== 'http' || expSsoConfig::requireHttps() ) )
            return null;
        return rtrim( $url, '/' );
    }

    /**
     * A return path after a sign-in: a path of this site, or an absolute URL whose host is listed in
     * [SecuritySettings] AllowedReturnHosts (or the kernel's AllowedRedirectHosts). Anything else gives $default.
     *
     * @param mixed $uri
     * @param string $default
     * @return string
     */
    public static function returnPath( $uri, $default = '/' )
    {
        if ( !is_string( $uri ) || $uri === '' || strlen( $uri ) > 2048 )
            return $default;
        if ( self::unsafeReason( $uri ) !== false )
            return $default;
        return $uri;
    }

    /**
     * Why $uri is not a safe target, or false. Uses the kernel's eZRedirectManager::unsafeReason() (6.0.15) when
     * it exists, with the extra allowed hosts; otherwise only paths of the site pass.
     *
     * @return string|false
     */
    public static function unsafeReason( $uri )
    {
        $extra = expSsoConfig::getArray( 'SecuritySettings', 'AllowedReturnHosts' );
        if ( method_exists( 'eZRedirectManager', 'unsafeReason' ) )
        {
            $allowed = array_keys( eZModule::allowedRedirectHosts() );
            return eZRedirectManager::unsafeReason( $uri, array_merge( $allowed, $extra ) );
        }
        // an older kernel: a path of this site only
        if ( preg_match( '/[\x00-\x1F\x7F\\\\]/', $uri ) )
            return 'control';
        $decoded = rawurldecode( rawurldecode( $uri ) );
        if ( $uri[0] !== '/' || strncmp( $uri, '//', 2 ) === 0 || strncmp( $decoded, '//', 2 ) === 0 || preg_match( '/[\x00-\x1F\x7F\\\\]/', $decoded ) )
            return 'host';
        return false;
    }

    /** @return string $path with the scheme and host of $base in front */
    public static function join( $base, $path )
    {
        return rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
    }
}
