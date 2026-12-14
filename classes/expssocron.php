<?php
/**
 * The work of the cron part "expsso".
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoCron
{
    /** @return string a one-line summary */
    public static function run( $report = null )
    {
        $parts = array();
        if ( expSsoHive::senderEnabled() )
        {
            if ( expSsoConfig::get( 'HiveSenderSettings', 'Reconcile', 'enabled' ) === 'enabled' )
                $parts[] = 'reconcile queued ' . expSsoHive::reconcile();
            list( $sent, $retried, $failed ) = expSsoHive::deliver( max( 1, expSsoConfig::int( 'HiveSenderSettings', 'BatchSize', 200 ) ), 0, $report );
            $parts[] = "sent $sent, retry $retried, failed $failed";
        }
        $parts[] = 'pruned ' . self::prune() . ' nonces';
        return implode( '; ', $parts );
    }

    /** Removes old nonces, rate counters, received event ids and delivered events. @return int nonces removed */
    public static function prune()
    {
        $now = time();
        $nonceDays = max( 1, expSsoConfig::int( 'SecuritySettings', 'NonceRetentionDays', 2 ) );
        $eventDays = max( 1, expSsoConfig::int( 'SecuritySettings', 'EventRetentionDays', 30 ) );
        // a nonce must outlive its token: never removed before MaxTokenLifetime + ClockSkew have passed
        $nonceBefore = $now - max( $nonceDays * 86400, expSsoConfig::maxTokenLifetime() + 2 * expSsoConfig::clockSkew() );
        $removed = expSsoStore::pruneNonces( $nonceBefore );
        expSsoStore::pruneRate( $now - 86400 );
        expSsoStore::pruneInbox( $now - $eventDays * 86400 );
        expSsoStore::pruneOutbox( $now - $eventDays * 86400 );
        return $removed;
    }
}
