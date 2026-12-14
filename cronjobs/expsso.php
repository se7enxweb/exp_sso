<?php
/**
 * The cron part "expsso" (php runcronjobs.php -q expsso): see settings/cronjob.ini.append.php.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

/** @var eZCLI $cli */
if ( !expSsoSchema::installed() )
{
    $cli->output( 'exp_sso: the tables are missing; run ./console ext:exp_sso:schema --install' );
    return;
}
$summary = expSsoCron::run();
if ( !$isQuiet )
    $cli->output( 'exp_sso: ' . $summary );
