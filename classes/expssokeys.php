<?php
/**
 * The keys of exp_sso, by key id: from the kernel's secret store (expSecrets) or from a key file. A value is never
 * written to a log, a template or an error message.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoKeys
{
    /** @var array kid => key|null, resolved in this request */
    protected static $cache = array();

    /** @return string[] the key ids listed in [KeySettings] */
    public static function kids()
    {
        $kids = array_merge( array_keys( expSsoConfig::getArray( 'KeySettings', 'Secret' ) ),
                             array_keys( expSsoConfig::getArray( 'KeySettings', 'KeyFile' ) ) );
        return array_values( array_unique( array_filter( $kids, array( 'expSsoToken', 'validKid' ) ) ) );
    }

    /** @return string the key id new tokens are signed with ('' when none is set) */
    public static function currentKid()
    {
        return expSsoConfig::get( 'KeySettings', 'CurrentKey' );
    }

    /**
     * The key of a key id, or null when it is not listed or cannot be read.
     *
     * @param string $kid
     * @return string|null
     */
    public static function get( $kid )
    {
        if ( !expSsoToken::validKid( $kid ) )
            return null;
        if ( array_key_exists( $kid, self::$cache ) )
            return self::$cache[$kid];
        $value = null;
        $secrets = expSsoConfig::getArray( 'KeySettings', 'Secret' );
        if ( isset( $secrets[$kid] ) && class_exists( 'expSecrets' ) )
        {
            $value = expSecrets::get( $secrets[$kid] );
        }
        if ( $value === null )
        {
            $files = expSsoConfig::getArray( 'KeySettings', 'KeyFile' );
            if ( isset( $files[$kid] ) )
                $value = self::readFile( $files[$kid] );
        }
        if ( $value !== null )
        {
            $value = trim( (string)$value );
            if ( strlen( $value ) < expSsoToken::MIN_KEY_LENGTH )
            {
                expSsoLog::warning( "The key $kid is shorter than " . expSsoToken::MIN_KEY_LENGTH . ' bytes and is not used' );
                $value = null;
            }
        }
        return self::$cache[$kid] = $value;
    }

    /**
     * The key and key id to sign with: the given kid, else [KeySettings] CurrentKey.
     *
     * @param string $kid
     * @return array( kid, key )
     * @throws RuntimeException when no usable key is configured
     */
    public static function signing( $kid = '' )
    {
        $kid = $kid !== '' ? $kid : self::currentKid();
        $key = $kid !== '' ? self::get( $kid ) : null;
        if ( $key === null )
            throw new RuntimeException( 'exp_sso has no usable signing key' . ( $kid !== '' ? " ($kid)" : '' ) . ': see [KeySettings] in exp_sso.ini' );
        return array( $kid, $key );
    }

    /** Forgets the keys read in this request (after a rotation, and for tests). */
    public static function reset()
    {
        self::$cache = array();
    }

    /** @return string|null the first line of a key file */
    protected static function readFile( $path )
    {
        if ( $path === '' )
            return null;
        if ( $path[0] !== '/' )
            $path = eZSys::rootDir() . '/' . $path;
        if ( !is_file( $path ) || !is_readable( $path ) )
        {
            expSsoLog::warning( 'A key file of [KeySettings] KeyFile cannot be read' );
            return null;
        }
        $perms = @fileperms( $path );
        if ( $perms !== false && ( $perms & 0004 ) )
            expSsoLog::warning( 'A key file of [KeySettings] KeyFile can be read by every user of the server: chmod 0600 it' );
        $content = @file_get_contents( $path, false, null, 0, 4096 );
        if ( $content === false )
            return null;
        $lines = preg_split( '/\r?\n/', $content );
        return trim( $lines[0] );
    }
}
