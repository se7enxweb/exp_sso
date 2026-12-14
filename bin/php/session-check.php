#!/usr/bin/env php
<?php
/**
 * ./console ext:exp_sso:session-check — Mode A of exp_sso: compares the session settings of siteaccesses (--list=a,b,c)
 * The code is in classes/expssocommand.php; run with --help for the options.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 * @description Mode A of exp_sso: compares the session settings of siteaccesses (--list=a,b,c)
 */

// the installation: the current directory when it is one (an extension folder linked in from elsewhere), else the
// folder four levels up (extension/exp_sso/bin/php)
$root = is_file( getcwd() . '/autoload.php' ) && is_dir( getcwd() . '/kernel' ) ? getcwd() : dirname( __DIR__, 4 );
chdir( $root );
require_once $root . '/autoload.php';
expSsoCommand::main( 'session-check' );
