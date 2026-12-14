<?php
/**
 * exp_sso's branch of the audit taxonomy, registered in settings/audit.ini.append.php
 * ([AuditEventSettings] Branches[exp_sso]).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoAuditBranch implements expAuditTaxonomyBranch
{
    public function events()
    {
        $on = function ( $label, $severity = 'info' )
        {
            return array( 'label' => $label, 'severity' => $severity, 'channel' => 'access', 'default' => 'on' );
        };
        return array(
            'access.expsso.issue' => $on( 'Single sign-on token issued' ),
            'access.expsso.accept' => $on( 'Signed in by single sign-on' ),
            'access.expsso.refuse' => $on( 'Single sign-on token refused', 'notice' ),
            'access.expsso.logout' => $on( 'Signed out by single sign-on' ),
            'access.expsso.hive.send' => $on( 'Hive event sent' ),
            'access.expsso.hive.receive' => $on( 'Hive event applied' ),
            'access.expsso.hive.refuse' => $on( 'Hive event refused', 'notice' ),
            'access.expsso.user.create' => $on( 'User created by single sign-on', 'notice' ),
            'access.expsso.user.update' => $on( 'User changed by single sign-on' ),
            'access.expsso.ratelimit' => $on( 'Single sign-on rate limit reached', 'notice' ),
        );
    }
}
