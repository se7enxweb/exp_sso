<?php
/**
 * "Broadcast to hives": the login site pushes signed user events to every registered member site (a hive), which
 * creates, changes, disables or signs out the user with the kernel's API.
 *
 * Sender (login site): events are queued in expsso_outbox (when a user object is published, by the reconcile
 * sweep, on a sign-out everywhere, or by hand) and delivered by the cron part "expsso" with retries and backoff.
 * The event id is derived from the user and the state sent, so the same state is queued and applied only once.
 *
 * Receiver (hive): POST /expsso/hive with a signed JSON body
 *   { "event": "user.update", "id": "<event id>", "sent": <unix>, "profile": { remote_id, login, email, enabled,
 *     attributes: { first_name: ..., ... }, [hash, hash_type] } }
 * answers 200 {"ok":true} (also for an event applied before: {"ok":true,"duplicate":true}); 4xx are permanent
 * refusals, anything else is tried again.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoHive
{
    const EVENTS = array( 'user.create', 'user.update', 'user.disable', 'user.enable', 'user.logout' );

    /** The largest body a hive accepts (bytes) */
    const MAX_BODY = 65536;

    // ------------------------------------------------------------------ sender

    /** @return bool */
    public static function senderEnabled()
    {
        return expSsoConfig::enabled( 'HiveSenderSettings' ) && expSsoSchema::installed();
    }

    /**
     * Queues the current state of a user for every enabled hive, unless that state was sent already.
     *
     * @param eZUser $user
     * @param bool $force queue even when the state did not change
     * @return int how many events were queued
     */
    public static function queueUser( eZUser $user, $force = false )
    {
        if ( expSsoHosts::excluded( $user->attribute( 'login' ) ) )
            return 0;
        $profile = self::profile( $user );
        if ( $profile === null )
            return 0;
        $userID = (int)$user->attribute( 'contentobject_id' );
        $fingerprint = expSsoUser::fingerprint( $profile );
        $previous = expSsoStore::fingerprint( $userID );
        if ( !$force && $previous === $fingerprint )
            return 0;
        if ( $previous === '' )
            $event = 'user.create';
        else
            $event = $profile['enabled'] ? 'user.update' : 'user.disable';
        // the state sent and the state before it: a user going back to an earlier state (disabled, then enabled again)
        // is a new event, while the same change queued twice is one
        $eventID = substr( hash( 'sha256', $profile['remote_id'] . '|' . $fingerprint . '|' . $previous . ( $force ? '|' . expSsoToken::nonce() : '' ) ), 0, 40 );
        $count = 0;
        foreach ( expSsoStore::hives( true ) as $hive )
        {
            if ( expSsoStore::enqueue( (int)$hive['id'], $eventID, $event, $userID, array( 'event' => $event, 'id' => $eventID, 'profile' => $profile ) ) )
                ++$count;
        }
        expSsoStore::setFingerprint( $userID, $fingerprint );
        return $count;
    }

    /** Queues a sign-out of the user for every hive. @return int */
    public static function queueLogout( eZUser $user )
    {
        $remoteID = expSsoUser::remoteID( $user );
        if ( $remoteID === '' )
            return 0;
        $eventID = 'logout-' . expSsoToken::nonce();
        $count = 0;
        foreach ( expSsoStore::hives( true ) as $hive )
        {
            $payload = array( 'event' => 'user.logout', 'id' => $eventID, 'profile' => array( 'remote_id' => $remoteID ) );
            if ( expSsoStore::enqueue( (int)$hive['id'], $eventID, 'user.logout', (int)$user->attribute( 'contentobject_id' ), $payload ) )
                ++$count;
        }
        return $count;
    }

    /** @return array|null the profile the hives get */
    public static function profile( eZUser $user )
    {
        return expSsoUser::profile( $user, expSsoConfig::enabled( 'HiveSenderSettings', 'SendPasswordHash' ),
                                    expSsoConfig::getArray( 'HiveSenderSettings', 'Attributes' ) );
    }

    /**
     * Delivers due events.
     *
     * @param int $limit
     * @param int $hiveID only this hive (0: all)
     * @param callable|null $report function( string $line )
     * @return array( sent, retried, failed )
     */
    public static function deliver( $limit, $hiveID = 0, $report = null )
    {
        $hives = array();
        foreach ( expSsoStore::hives( true ) as $hive )
            $hives[(int)$hive['id']] = $hive;
        $timeout = max( 1, expSsoConfig::int( 'HiveSenderSettings', 'Timeout', 10 ) );
        $maxAttempts = max( 1, expSsoConfig::int( 'HiveSenderSettings', 'MaxAttempts', 8 ) );
        $base = max( 1, expSsoConfig::int( 'HiveSenderSettings', 'RetryBase', 60 ) );
        $max = max( $base, expSsoConfig::int( 'HiveSenderSettings', 'RetryMax', 21600 ) );
        $sent = $retried = $failed = 0;
        $down = array();
        foreach ( expSsoStore::due( $limit, $hiveID ) as $row )
        {
            $id = (int)$row['hive_id'];
            if ( !isset( $hives[$id] ) || isset( $down[$id] ) )
                continue;
            $hive = $hives[$id];
            $payload = json_decode( (string)$row['payload'], true );
            if ( !is_array( $payload ) )
            {
                expSsoStore::outboxRetry( (int)$row['id'], (int)$row['attempts'] + 1, 0, 'payload', true );
                ++$failed;
                continue;
            }
            $payload['sent'] = time();
            $body = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
            $key = expSsoKeys::get( (string)$hive['kid'] );
            if ( $key === null )
            {
                $down[$id] = true;
                expSsoStore::hiveResult( $id, false, 'no key ' . $hive['kid'] );
                if ( $report )
                    call_user_func( $report, "FAIL {$hive['host']}: the key {$hive['kid']} is not configured" );
                continue;
            }
            list( $status, $answer, $error ) = expSsoHttp::send( 'POST', (string)$hive['url'], $body, (string)$hive['kid'], $key, $timeout );
            $data = json_decode( $answer, true );
            $attempts = (int)$row['attempts'] + 1;
            if ( $status === 200 && is_array( $data ) && !empty( $data['ok'] ) )
            {
                expSsoStore::outboxSent( (int)$row['id'] );
                expSsoStore::hiveResult( $id, true );
                expSsoLog::event( 'hive.send', array( 'user' => (int)$row['user_id'], 'host' => $hive['host'], 'event' => $row['event'],
                                                      'id' => $row['event_id'] ) );
                ++$sent;
                if ( $report )
                    call_user_func( $report, "sent {$row['event']} {$row['event_id']} to {$hive['host']}" . ( !empty( $data['duplicate'] ) ? ' (duplicate)' : '' ) );
                continue;
            }
            $reason = $status ? "HTTP $status" . ( is_array( $data ) && isset( $data['error'] ) ? ' ' . $data['error'] : '' ) : ( $error ?: 'no answer' );
            $permanent = $status >= 400 && $status < 500 && $status !== 408 && $status !== 429;
            $giveUp = $permanent || $attempts >= $maxAttempts;
            $wait = min( $max, $base * ( 2 ** min( 20, $attempts - 1 ) ) );
            expSsoStore::outboxRetry( (int)$row['id'], $attempts, time() + $wait, $reason, $giveUp );
            expSsoStore::hiveResult( $id, false, $reason );
            if ( $giveUp )
                ++$failed;
            else
                ++$retried;
            if ( $report )
                call_user_func( $report, ( $giveUp ? 'FAIL ' : 'retry ' ) . "{$row['event']} {$row['event_id']} to {$hive['host']}: $reason" );
            // a hive that does not answer is not tried again in this run
            if ( $status === 0 || $status >= 500 )
                $down[$id] = true;
        }
        return array( $sent, $retried, $failed );
    }

    /**
     * The reconcile sweep: queues every user of the user classes whose state differs from what was sent.
     *
     * @return int users queued
     */
    public static function reconcile( $batch = 200 )
    {
        $classes = expSsoConfig::getArray( 'HiveSenderSettings', 'UserClassIdentifiers' );
        if ( !$classes )
            $classes = array( 'user' );
        $db = eZDB::instance();
        $quoted = array();
        foreach ( $classes as $identifier )
            $quoted[] = "'" . $db->escapeString( $identifier ) . "'";
        $anonymous = (int)eZUser::anonymousId();
        $queued = 0;
        $offset = 0;
        do
        {
            $rows = $db->arrayQuery( 'SELECT o.id AS id FROM ezcontentobject o, ezcontentclass c, ezuser u'
                                     . ' WHERE o.contentclass_id = c.id AND c.version = 0 AND o.status = 1 AND u.contentobject_id = o.id'
                                     . ' AND c.identifier IN ( ' . implode( ', ', $quoted ) . ' ) AND o.id <> ' . $anonymous
                                     . ' ORDER BY o.id', array( 'limit' => (int)$batch, 'offset' => $offset ) );
            $rows = is_array( $rows ) ? $rows : array();
            foreach ( $rows as $row )
            {
                $user = eZUser::fetch( (int)$row['id'] );
                if ( $user instanceof eZUser && self::queueUser( $user ) )
                    ++$queued;
            }
            $offset += count( $rows );
            eZContentObject::clearCache();
        }
        while ( count( $rows ) === (int)$batch );
        return $queued;
    }

    /**
     * site.ini [Event] Listeners[]=content/publish@expSsoHive::publishListener
     *
     * @param int $objectID
     * @param int $version
     */
    public static function publishListener( $objectID = 0, $version = 0 )
    {
        if ( !expSsoConfig::enabled( 'HiveSenderSettings' ) || !expSsoConfig::enabled( 'HiveSenderSettings', 'BroadcastOnPublish' ) )
            return null;
        if ( !expSsoSchema::installed() )
            return null;
        $object = eZContentObject::fetch( (int)$objectID );
        if ( !$object instanceof eZContentObject )
            return null;
        $classes = expSsoConfig::getArray( 'HiveSenderSettings', 'UserClassIdentifiers' ) ?: array( 'user' );
        if ( !in_array( $object->attribute( 'class_identifier' ), $classes, true ) )
            return null;
        $user = eZUser::fetch( (int)$objectID );
        if ( $user instanceof eZUser )
            self::queueUser( $user );
        return null;
    }

    // ------------------------------------------------------------------ receiver

    /**
     * Handles POST /expsso/hive. Answers with JSON and ends the request.
     */
    public static function receive()
    {
        if ( !expSsoConfig::enabled( 'HiveReceiverSettings' ) )
            expSsoHttp::json( 404, array( 'ok' => false, 'error' => 'not a hive' ) );
        if ( !isset( $_SERVER['REQUEST_METHOD'] ) || $_SERVER['REQUEST_METHOD'] !== 'POST' )
            expSsoHttp::json( 405, array( 'ok' => false, 'error' => 'POST only' ) );
        if ( !expSsoService::allow( 'hive' ) )
            expSsoHttp::json( 429, array( 'ok' => false, 'error' => 'rate limit' ) );
        $body = (string)file_get_contents( 'php://input', false, null, 0, self::MAX_BODY + 1 );
        if ( strlen( $body ) > self::MAX_BODY )
            expSsoHttp::json( 413, array( 'ok' => false, 'error' => 'too large' ) );
        $sender = expSsoHttp::verifyCurrent( expSsoConfig::getArray( 'HiveReceiverSettings', 'Sender' ), $body, $error );
        if ( $sender === false )
        {
            expSsoLog::event( 'hive.refuse', array( 'result' => 'refused', 'reason' => $error ) );
            expSsoHttp::json( 401, array( 'ok' => false, 'error' => 'signature' ) );
        }
        $data = json_decode( $body, true );
        if ( !is_array( $data ) || !isset( $data['event'], $data['id'], $data['profile'] ) || !is_array( $data['profile'] )
             || !is_string( $data['id'] ) || !preg_match( '/^[A-Za-z0-9._-]{8,64}$/', $data['id'] ) )
            expSsoHttp::json( 400, array( 'ok' => false, 'error' => 'body' ) );
        $event = (string)$data['event'];
        if ( $event === 'hive.ping' )
            expSsoHttp::json( 200, array( 'ok' => true, 'ping' => true, 'host' => expSsoConfig::publicHost() ) );
        if ( !in_array( $event, self::EVENTS, true ) || !in_array( $event, expSsoConfig::getArray( 'HiveReceiverSettings', 'Events' ), true ) )
        {
            expSsoLog::event( 'hive.refuse', array( 'result' => 'refused', 'reason' => 'event', 'event' => $event, 'host' => $sender ) );
            expSsoHttp::json( 422, array( 'ok' => false, 'error' => 'event not accepted' ) );
        }
        if ( expSsoStore::seen( $sender, $data['id'] ) )
            expSsoHttp::json( 200, array( 'ok' => true, 'duplicate' => true ) );

        list( $status, $answer ) = self::apply( $event, $data['profile'], $sender );
        if ( $status === 200 )
            expSsoStore::remember( $sender, $data['id'], $event, (string)$data['profile']['remote_id'] );
        expSsoHttp::json( $status, $answer );
    }

    /**
     * Applies an event to this site.
     *
     * @return array( int status, array answer )
     */
    public static function apply( $event, array $profile, $sender )
    {
        $remoteID = isset( $profile['remote_id'] ) && is_string( $profile['remote_id'] ) ? $profile['remote_id'] : '';
        if ( $event === 'user.logout' )
        {
            $user = expSsoUser::fetchByRemoteID( $remoteID );
            if ( $user )
            {
                expSsoUser::endSessions( $user );
                expSsoLog::event( 'hive.receive', array( 'user' => $user->attribute( 'contentobject_id' ), 'event' => $event, 'host' => $sender ) );
            }
            return array( 200, array( 'ok' => true, 'known' => (bool)$user ) );
        }
        $local = expSsoUser::fetchByRemoteID( $remoteID );
        if ( ( isset( $profile['login'] ) && expSsoHosts::excluded( $profile['login'] ) )
             || ( $local && expSsoHosts::excluded( $local->attribute( 'login' ) ) ) )
        {
            expSsoLog::event( 'hive.refuse', array( 'result' => 'refused', 'reason' => 'excluded', 'event' => $event, 'host' => $sender ) );
            return array( 422, array( 'ok' => false, 'error' => 'excluded' ) );
        }
        if ( $event === 'user.disable' || $event === 'user.enable' )
        {
            // a change of state for a user this site does not have: nothing to do (never creates the user)
            if ( !expSsoUser::fetchByRemoteID( $remoteID ) )
                return array( 200, array( 'ok' => true, 'known' => false ) );
            $profile['enabled'] = $event === 'user.enable' ? 1 : 0;
        }
        $user = expSsoUser::apply( $profile,
                                   expSsoConfig::int( 'HiveReceiverSettings', 'UserParentNodeID', 12 ),
                                   expSsoConfig::get( 'HiveReceiverSettings', 'UserClassIdentifier', 'user' ),
                                   expSsoConfig::int( 'HiveReceiverSettings', 'ActingUserID', 14 ), $error, $created );
        if ( !$user )
        {
            expSsoLog::event( 'hive.refuse', array( 'result' => 'failed', 'reason' => $error, 'event' => $event, 'host' => $sender ) );
            $status = $error === 'conflict' ? 409 : ( $error === 'profile' ? 422 : 500 );
            return array( $status, array( 'ok' => false, 'error' => $error ) );
        }
        expSsoLog::event( $created ? 'user.create' : 'user.update', array( 'user' => $user->attribute( 'contentobject_id' ), 'by' => 'hive' ) );
        expSsoLog::event( 'hive.receive', array( 'user' => $user->attribute( 'contentobject_id' ), 'event' => $event, 'host' => $sender ) );
        return array( 200, array( 'ok' => true, 'user' => (int)$user->attribute( 'contentobject_id' ), 'created' => (bool)$created ) );
    }

    /**
     * Handles GET /expsso/profile?urid=<remote id> on the login site: a member asks for a user's profile (pull on
     * first sign-in). Signed like a hive event; the members of [IssuerSettings] are the trusted senders.
     */
    public static function profileEndpoint()
    {
        if ( !expSsoConfig::enabled( 'IssuerSettings' ) )
            expSsoHttp::json( 404, array( 'ok' => false, 'error' => 'not a login site' ) );
        if ( !expSsoService::allow( 'profile' ) )
            expSsoHttp::json( 429, array( 'ok' => false, 'error' => 'rate limit' ) );
        $trusted = array();
        foreach ( expSsoHosts::members() as $host )
        {
            $kid = expSsoService::memberKid( $host );
            $trusted[$host] = $kid !== '' ? $kid : expSsoKeys::currentKid();
        }
        $sender = expSsoHttp::verifyCurrent( $trusted, '', $error );
        if ( $sender === false )
        {
            expSsoLog::event( 'hive.refuse', array( 'result' => 'refused', 'reason' => 'profile-' . $error ) );
            expSsoHttp::json( 401, array( 'ok' => false, 'error' => 'signature' ) );
        }
        $remoteID = isset( $_GET['urid'] ) && is_string( $_GET['urid'] ) ? $_GET['urid'] : '';
        $user = expSsoUser::fetchByRemoteID( $remoteID );
        if ( !$user || !expSsoUser::canSignIn( $user ) )
            expSsoHttp::json( 404, array( 'ok' => false, 'error' => 'unknown user' ) );
        $profile = self::profile( $user );
        expSsoLog::event( 'hive.send', array( 'user' => $user->attribute( 'contentobject_id' ), 'host' => $sender, 'event' => 'profile' ) );
        expSsoHttp::json( 200, array( 'ok' => true, 'profile' => $profile ) );
    }
}
