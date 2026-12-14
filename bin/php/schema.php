#!/usr/bin/env php
<?php
/**
 * ./console ext:exp_sso:schema — The tables of exp_sso: --check, --install (idempotent), --upgrade, --print=<engine>, --write-files
 * The code is in classes/expssocommand.php; run with --help for the options.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 * @description The tables of exp_sso: --check, --install (idempotent), --upgrade, --print=<engine>, --write-files
 */

// the installation: the current directory when it is one (an extension folder linked in from elsewhere), else the
// folder four levels up (extension/exp_sso/bin/php)
$root = is_file( getcwd() . '/autoload.php' ) && is_dir( getcwd() . '/kernel' ) ? getcwd() : dirname( __DIR__, 4 );
chdir( $root );
require_once $root . '/autoload.php';
expSsoCommand::main( 'schema' );
