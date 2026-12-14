<?php
/**
 * The tables of exp_sso (expSsoSchema): used token nonces, rate counters, sign-out epochs, hives, the outbox of
 * the sender, the received event ids of a hive and the state last sent per user. Portable SQL through eZDB: every
 * string is escaped, every number cast.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoStore
{
    const OUTBOX_WAITING = 0;
    const OUTBOX_SENT = 1;
    const OUTBOX_FAILED = 2;

    /** @return eZDBInterface */
    protected static function db()
    {
        return eZDB::instance();
    }

    protected static function s( $value )
    {
        return "'" . self::db()->escapeString( (string)$value ) . "'";
    }

    /** @return array[] */
    protected static function rows( $sql, $limit = 0 )
    {
        $params = $limit > 0 ? array( 'limit' => (int)$limit, 'offset' => 0 ) : array();
        $rows = self::db()->arrayQuery( $sql, $params );
        return is_array( $rows ) ? $rows : array();
    }

    /** @return bool */
    protected static function exec( $sql )
    {
        try
        {
            return self::db()->query( $sql ) !== false;
        }
        catch ( Throwable $e )
        {
            return false;
        }
    }

    // ---------------------------------------------------------------- nonces (single use)

    /**
     * Marks a token nonce as used. False when it was used before (a replay) or cannot be stored.
     *
     * @param string $jti
     * @param string $kind token type
     * @param string $audience
     * @param int $expires
     * @return bool
     */
    public static function useNonce( $jti, $kind, $audience, $expires )
    {
        if ( !preg_match( '/^[a-f0-9]{32}$/', (string)$jti ) )
            return false;
        $found = self::rows( 'SELECT jti FROM expsso_nonce WHERE jti = ' . self::s( $jti ), 1 );
        if ( $found )
            return false;
        // the primary key refuses a second insert of the same nonce by a request running at the same time
        return self::exec( 'INSERT INTO expsso_nonce ( jti, kind, audience, expires, used ) VALUES ( '
                           . self::s( $jti ) . ', ' . self::s( substr( $kind, 0, 16 ) ) . ', '
                           . self::s( substr( $audience, 0, 255 ) ) . ', ' . (int)$expires . ', ' . time() . ' )' );
    }

    /** @return int how many rows were removed */
    public static function pruneNonces( $before )
    {
        $count = self::count( 'expsso_nonce', 'used < ' . (int)$before );
        self::exec( 'DELETE FROM expsso_nonce WHERE used < ' . (int)$before );
        return $count;
    }

    // ---------------------------------------------------------------- rate limits

    /**
     * Counts a request in a fixed window. False when the limit is reached.
     *
     * @param string $scope view name
     * @param string $client client address
     * @param int $limit requests per window (0: no limit)
     * @param int $window seconds
     * @return bool
     */
    public static function hit( $scope, $client, $limit, $window )
    {
        if ( $limit <= 0 || $window <= 0 )
            return true;
        $bucket = hash( 'sha256', $scope . '|' . $client );
        $now = time();
        $start = $now - ( $now % $window );
        $rows = self::rows( 'SELECT window_start, hits FROM expsso_rate WHERE bucket = ' . self::s( $bucket ), 1 );
        if ( !$rows )
        {
            if ( !self::exec( 'INSERT INTO expsso_rate ( bucket, window_start, hits ) VALUES ( ' . self::s( $bucket ) . ", $start, 1 )" ) )
                self::exec( 'UPDATE expsso_rate SET hits = hits + 1 WHERE bucket = ' . self::s( $bucket ) );
            return true;
        }
        if ( (int)$rows[0]['window_start'] !== $start )
        {
            self::exec( "UPDATE expsso_rate SET window_start = $start, hits = 1 WHERE bucket = " . self::s( $bucket ) );
            return true;
        }
        if ( (int)$rows[0]['hits'] >= $limit )
            return false;
        self::exec( 'UPDATE expsso_rate SET hits = hits + 1 WHERE bucket = ' . self::s( $bucket ) );
        return true;
    }

    public static function pruneRate( $before )
    {
        self::exec( 'DELETE FROM expsso_rate WHERE window_start < ' . (int)$before );
    }

    // ---------------------------------------------------------------- sign-out epochs

    /** Records that the user signed out everywhere at $epoch. */
    public static function setLogoutEpoch( $userKey, $epoch )
    {
        $userKey = substr( (string)$userKey, 0, 150 );
        if ( self::rows( 'SELECT user_key FROM expsso_logout WHERE user_key = ' . self::s( $userKey ), 1 ) )
            return self::exec( 'UPDATE expsso_logout SET epoch = ' . (int)$epoch . ' WHERE user_key = ' . self::s( $userKey ) . ' AND epoch < ' . (int)$epoch );
        return self::exec( 'INSERT INTO expsso_logout ( user_key, epoch ) VALUES ( ' . self::s( $userKey ) . ', ' . (int)$epoch . ' )' );
    }

    /** @return int the last sign-out everywhere of the user, 0 when none */
    public static function logoutEpoch( $userKey )
    {
        $rows = self::rows( 'SELECT epoch FROM expsso_logout WHERE user_key = ' . self::s( substr( (string)$userKey, 0, 150 ) ), 1 );
        return $rows ? (int)$rows[0]['epoch'] : 0;
    }

    // ---------------------------------------------------------------- hives (sender)

    /** @return array[] id, host, url, kid, enabled, created, last_ok, last_error */
    public static function hives( $enabledOnly = false )
    {
        return self::rows( 'SELECT id, host, url, kid, enabled, created, last_ok, last_error FROM expsso_hive'
                           . ( $enabledOnly ? ' WHERE enabled = 1' : '' ) . ' ORDER BY id' );
    }

    /** @return array|null */
    public static function hive( $hostOrId )
    {
        $where = is_numeric( $hostOrId ) ? 'id = ' . (int)$hostOrId : 'host = ' . self::s( expSsoToken::normaliseHost( $hostOrId ) );
        $rows = self::rows( "SELECT id, host, url, kid, enabled, created, last_ok, last_error FROM expsso_hive WHERE $where", 1 );
        return $rows ? $rows[0] : null;
    }

    /** @return bool */
    public static function addHive( $host, $url, $kid )
    {
        $host = expSsoToken::normaliseHost( $host );
        if ( self::hive( $host ) )
            return self::exec( 'UPDATE expsso_hive SET url = ' . self::s( $url ) . ', kid = ' . self::s( $kid ) . ', enabled = 1 WHERE host = ' . self::s( $host ) );
        return self::exec( 'INSERT INTO expsso_hive ( host, url, kid, enabled, created, last_ok, last_error ) VALUES ( '
                           . self::s( $host ) . ', ' . self::s( $url ) . ', ' . self::s( $kid ) . ', 1, ' . time() . ", 0, '' )" );
    }

    public static function setHiveEnabled( $id, $enabled )
    {
        return self::exec( 'UPDATE expsso_hive SET enabled = ' . ( $enabled ? 1 : 0 ) . ' WHERE id = ' . (int)$id );
    }

    public static function removeHive( $id )
    {
        self::exec( 'DELETE FROM expsso_outbox WHERE hive_id = ' . (int)$id );
        return self::exec( 'DELETE FROM expsso_hive WHERE id = ' . (int)$id );
    }

    public static function hiveResult( $id, $ok, $error = '' )
    {
        if ( $ok )
            self::exec( 'UPDATE expsso_hive SET last_ok = ' . time() . ", last_error = '' WHERE id = " . (int)$id );
        else
            self::exec( 'UPDATE expsso_hive SET last_error = ' . self::s( substr( $error, 0, 255 ) ) . ' WHERE id = ' . (int)$id );
    }

    // ---------------------------------------------------------------- outbox (sender)

    /**
     * Queues an event for a hive. The pair (hive, event id) is unique, so queueing the same event twice is a no-op.
     *
     * @return bool
     */
    public static function enqueue( $hiveID, $eventID, $event, $userID, array $payload )
    {
        if ( self::rows( 'SELECT id FROM expsso_outbox WHERE hive_id = ' . (int)$hiveID . ' AND event_id = ' . self::s( $eventID ), 1 ) )
            return true;
        $json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        return self::exec( 'INSERT INTO expsso_outbox ( hive_id, event_id, event, user_id, payload, attempts, next_try, state, created, sent, last_error ) VALUES ( '
                           . (int)$hiveID . ', ' . self::s( $eventID ) . ', ' . self::s( $event ) . ', ' . (int)$userID . ', '
                           . self::s( $json ) . ', 0, 0, ' . self::OUTBOX_WAITING . ', ' . time() . ", 0, '' )" );
    }

    /** @return array[] the events due now, oldest first */
    public static function due( $limit, $hiveID = 0 )
    {
        return self::rows( 'SELECT id, hive_id, event_id, event, user_id, payload, attempts, created FROM expsso_outbox WHERE state = '
                           . self::OUTBOX_WAITING . ' AND next_try <= ' . time()
                           . ( $hiveID ? ' AND hive_id = ' . (int)$hiveID : '' ) . ' ORDER BY id', (int)$limit );
    }

    public static function outboxSent( $id )
    {
        self::exec( 'UPDATE expsso_outbox SET state = ' . self::OUTBOX_SENT . ', sent = ' . time() . ", last_error = '' WHERE id = " . (int)$id );
    }

    public static function outboxRetry( $id, $attempts, $nextTry, $error, $failed )
    {
        self::exec( 'UPDATE expsso_outbox SET attempts = ' . (int)$attempts . ', next_try = ' . (int)$nextTry
                    . ', state = ' . ( $failed ? self::OUTBOX_FAILED : self::OUTBOX_WAITING )
                    . ', last_error = ' . self::s( substr( $error, 0, 255 ) ) . ' WHERE id = ' . (int)$id );
    }

    /** Puts failed events of a hive (or all) back into the queue. @return int */
    public static function requeueFailed( $hiveID = 0 )
    {
        $where = 'state = ' . self::OUTBOX_FAILED . ( $hiveID ? ' AND hive_id = ' . (int)$hiveID : '' );
        $count = self::count( 'expsso_outbox', $where );
        self::exec( 'UPDATE expsso_outbox SET state = ' . self::OUTBOX_WAITING . ", attempts = 0, next_try = 0 WHERE $where" );
        return $count;
    }

    /** @return array state => count for a hive */
    public static function outboxCounts( $hiveID )
    {
        $out = array( 'waiting' => 0, 'sent' => 0, 'failed' => 0 );
        foreach ( array( 'waiting' => self::OUTBOX_WAITING, 'sent' => self::OUTBOX_SENT, 'failed' => self::OUTBOX_FAILED ) as $name => $state )
            $out[$name] = self::count( 'expsso_outbox', 'hive_id = ' . (int)$hiveID . ' AND state = ' . $state );
        return $out;
    }

    public static function pruneOutbox( $before )
    {
        self::exec( 'DELETE FROM expsso_outbox WHERE state = ' . self::OUTBOX_SENT . ' AND sent < ' . (int)$before );
    }

    // ---------------------------------------------------------------- inbox (hive)

    /** @return bool whether the event was seen before */
    public static function seen( $sender, $eventID )
    {
        return (bool)self::rows( 'SELECT event_id FROM expsso_inbox WHERE sender = ' . self::s( $sender ) . ' AND event_id = ' . self::s( $eventID ), 1 );
    }

    public static function remember( $sender, $eventID, $event, $remoteID )
    {
        return self::exec( 'INSERT INTO expsso_inbox ( sender, event_id, event, remote_id, received ) VALUES ( '
                           . self::s( $sender ) . ', ' . self::s( $eventID ) . ', ' . self::s( $event ) . ', '
                           . self::s( substr( $remoteID, 0, 100 ) ) . ', ' . time() . ' )' );
    }

    public static function pruneInbox( $before )
    {
        self::exec( 'DELETE FROM expsso_inbox WHERE received < ' . (int)$before );
    }

    // ---------------------------------------------------------------- user state (sender, reconcile)

    /** @return string the fingerprint last sent for the user, '' when none */
    public static function fingerprint( $userID )
    {
        $rows = self::rows( 'SELECT fingerprint FROM expsso_userstate WHERE user_id = ' . (int)$userID, 1 );
        return $rows ? (string)$rows[0]['fingerprint'] : '';
    }

    /** @return array user_id => fingerprint */
    public static function fingerprints()
    {
        $out = array();
        foreach ( self::rows( 'SELECT user_id, fingerprint FROM expsso_userstate' ) as $row )
            $out[(int)$row['user_id']] = (string)$row['fingerprint'];
        return $out;
    }

    public static function setFingerprint( $userID, $fingerprint )
    {
        if ( self::rows( 'SELECT user_id FROM expsso_userstate WHERE user_id = ' . (int)$userID, 1 ) )
            return self::exec( 'UPDATE expsso_userstate SET fingerprint = ' . self::s( $fingerprint ) . ', updated = ' . time() . ' WHERE user_id = ' . (int)$userID );
        return self::exec( 'INSERT INTO expsso_userstate ( user_id, fingerprint, updated ) VALUES ( ' . (int)$userID . ', ' . self::s( $fingerprint ) . ', ' . time() . ' )' );
    }

    // ----------------------------------------------------------------

    /** @return int */
    public static function count( $table, $where = '' )
    {
        $rows = self::rows( "SELECT COUNT(*) AS n FROM $table" . ( $where !== '' ? " WHERE $where" : '' ) );
        return $rows ? (int)$rows[0]['n'] : 0;
    }
}
