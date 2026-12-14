<?php
/**
 * Reads settings/exp_sso.ini of the current siteaccess.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoConfig
{
    /** @return eZINI */
    public static function ini()
    {
        return eZINI::instance( 'exp_sso.ini' );
    }

    /** @return string */
    public static function get( $group, $name, $default = '' )
    {
        $ini = self::ini();
        if ( !$ini->hasVariable( $group, $name ) )
            return $default;
        $value = $ini->variable( $group, $name );
        return is_string( $value ) ? trim( $value ) : $default;
    }

    /** @return array list or hash, empty entries removed */
    public static function getArray( $group, $name )
    {
        $ini = self::ini();
        if ( !$ini->hasVariable( $group, $name ) )
            return array();
        $value = $ini->variable( $group, $name );
        if ( !is_array( $value ) )
            return array();
        $out = array();
        foreach ( $value as $key => $item )
        {
            if ( !is_string( $item ) || trim( $item ) === '' )
                continue;
            if ( is_int( $key ) )
                $out[] = trim( $item );
            else
                $out[$key] = trim( $item );
        }
        return $out;
    }

    /** @return bool */
    public static function enabled( $group, $name = 'Enabled' )
    {
        return self::get( $group, $name, 'disabled' ) === 'enabled';
    }

    /** @return int */
    public static function int( $group, $name, $default )
    {
        $value = self::get( $group, $name, (string)$default );
        return is_numeric( $value ) ? (int)$value : (int)$default;
    }

    /** @return string the host this installation is known by (lower case) */
    public static function publicHost()
    {
        $host = self::get( 'GeneralSettings', 'PublicHost' );
        if ( $host === '' )
            $host = (string)eZSys::hostname();
        return expSsoToken::normaliseHost( $host );
    }

    /** @return string scheme://host[:port][/prefix] of this installation */
    public static function publicBaseURL()
    {
        $scheme = self::get( 'GeneralSettings', 'PublicScheme', 'https' ) === 'http' ? 'http' : 'https';
        $prefix = '/' . trim( self::get( 'GeneralSettings', 'PublicPathPrefix' ), '/' );
        return $scheme . '://' . self::publicHost() . rtrim( $prefix, '/' );
    }

    /** @return string scheme://host[:port] of this installation (no path) */
    public static function publicOrigin()
    {
        $scheme = self::get( 'GeneralSettings', 'PublicScheme', 'https' ) === 'http' ? 'http' : 'https';
        return $scheme . '://' . self::publicHost();
    }

    /** @return bool */
    public static function requireHttps()
    {
        return self::get( 'SecuritySettings', 'RequireHttps', 'enabled' ) !== 'disabled';
    }

    /** @return int */
    public static function clockSkew()
    {
        return max( 0, min( 600, self::int( 'SecuritySettings', 'ClockSkew', 30 ) ) );
    }

    /** @return int */
    public static function maxTokenLifetime()
    {
        return max( 10, min( 3600, self::int( 'SecuritySettings', 'MaxTokenLifetime', 300 ) ) );
    }
}
