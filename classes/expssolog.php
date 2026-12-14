<?php
/**
 * The audit trail of exp_sso: every token issued, accepted or refused, every sign-out and hive event goes to the
 * kernel's audit (expAudit, the access channel, names access.expsso.*) when the kernel has it, and to
 * var/log/exp_sso.log unless [GeneralSettings] LogFile=disabled. No token, key or password is ever written; a
 * token is named by its nonce (jti).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoLog
{
    /**
     * Records an event.
     *
     * @param string $event a name of expSsoAuditBranch without the prefix: issue, accept, refuse, logout, hive.send,
     *                      hive.receive, hive.refuse, user.create, user.update
     * @param array $data user (id), result, reason, host, jti, event
     */
    public static function event( $event, array $data = array() )
    {
        $name = 'access.expsso.' . $event;
        if ( class_exists( 'expAudit' ) )
        {
            $audit = array();
            if ( isset( $data['user'] ) && $data['user'] )
                $audit['object'] = array( 'type' => 'user', 'id' => (int)$data['user'] );
            if ( isset( $data['reason'] ) )
                $audit['reason'] = (string)$data['reason'];
            $audit['result'] = isset( $data['result'] ) ? (string)$data['result'] : 'success';
            $x = array_diff_key( $data, array( 'user' => 1, 'reason' => 1, 'result' => 1 ) );
            if ( $x )
                $audit['x'] = array_map( 'strval', $x );
            expAudit::event( $name, $audit );
        }
        if ( expSsoConfig::get( 'GeneralSettings', 'LogFile', 'enabled' ) !== 'disabled' )
        {
            $parts = array( $event );
            foreach ( $data as $key => $value )
                $parts[] = $key . '=' . preg_replace( '/[\x00-\x1F\x7F\s]+/', '_', (string)$value );
            $parts[] = 'ip=' . self::clientAddress();
            self::write( implode( ' ', $parts ) );
        }
    }

    public static function warning( $message )
    {
        eZDebug::writeWarning( $message, 'exp_sso' );
        if ( expSsoConfig::get( 'GeneralSettings', 'LogFile', 'enabled' ) !== 'disabled' )
            self::write( 'warning ' . $message );
    }

    /**
     * Appends a line to var/log/exp_sso.log (the kernel's log folder, rotated like its own logs). eZLog::write() is not
     * used: it writes the request URL, and the URL of /expsso/accept/<token> carries a token.
     */
    public static function write( $message )
    {
        $dir = rtrim( eZDebug::instance()->logDirectory(), '/' );
        $file = $dir . '/exp_sso.log';
        if ( is_file( $file ) && filesize( $file ) > eZLog::maxLogSize() )
            eZLog::rotateLog( $file, eZLog::maxLogSize() );
        elseif ( !is_dir( $dir ) )
            eZDir::mkdir( $dir, false, true );
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? (string)$_SERVER['REQUEST_URI'] : 'cli';
        $uri = preg_replace( array( '#/expsso/(accept|logout)/(?!step/)[^/?]+#', '#([?&]expsso_token=)[^&]*#' ), array( '/expsso/$1/<token>', '$1<token>' ), $uri );
        $access = isset( $GLOBALS['eZCurrentAccess']['name'] ) ? $GLOBALS['eZCurrentAccess']['name'] : '';
        $line = '[ ' . date( 'M d Y H:i:s' ) . ' ][ ' . $access . ' ][ ' . self::oneLine( $uri ) . ' ] ' . self::oneLine( $message ) . "\n";
        @file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
    }

    protected static function oneLine( $text )
    {
        return preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string)$text );
    }

    /** @return string the client address as the kernel sees it (proxy settings respected) */
    public static function clientAddress()
    {
        if ( method_exists( 'eZSys', 'clientIP' ) )
        {
            $ip = eZSys::clientIP();
            if ( is_string( $ip ) && $ip !== '' )
                return $ip;
        }
        return isset( $_SERVER['REMOTE_ADDR'] ) ? (string)$_SERVER['REMOTE_ADDR'] : 'cli';
    }
}
