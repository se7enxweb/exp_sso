<?php
/**
 * The module expsso: the views of the single sign-on flows. Every view decides who may use it (signed tokens,
 * signed requests, the sign-in of the login site), so none needs a policy: settings/site.ini.append.php lists them
 * in PolicyOmitList and AnonymousAccessList.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

$Module = array( 'name' => 'expsso', 'variable_params' => false );

$ViewList = array();

// member site: start a sign-in at the login site
$ViewList['login'] = array( 'script' => 'login.php', 'params' => array(), 'ui_context' => 'authentication' );

// login site: issue a token for a member site (or send the visitor to the sign-in first)
$ViewList['issue'] = array( 'script' => 'issue.php', 'params' => array(), 'ui_context' => 'authentication' );

// member site: verify a token and sign the user in
$ViewList['accept'] = array( 'script' => 'accept.php', 'params' => array( 'Token' ), 'ui_context' => 'authentication' );

// member site: silent sign-in (once through the login site and back)
$ViewList['check'] = array( 'script' => 'check.php', 'params' => array(), 'ui_context' => 'authentication' );

// both: sign out everywhere (login site), sign out and continue the chain (member site)
$ViewList['logout'] = array( 'script' => 'logout.php', 'params' => array( 'Arg1', 'Arg2' ), 'ui_context' => 'authentication',
                             'bookmarkable' => false );

// hive: signed user events of the login site (server to server, JSON)
$ViewList['hive'] = array( 'script' => 'hive.php', 'params' => array() );

// login site: a user's profile for a member site (server to server, JSON; pull on first sign-in)
$ViewList['profile'] = array( 'script' => 'profile.php', 'params' => array() );

$FunctionList = array();
