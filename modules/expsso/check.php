<?php
/**
 * /expsso/check?r=<path> (member site): silent sign-in. The browser goes once through the login site, which sends
 * back a sign-in token when the user is signed in there and an "anonymous" token otherwise; either way the visitor
 * lands on the return path without being asked anything.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( !expSsoConfig::enabled( 'MemberSettings' ) )
    return expSsoView::notEnabled( $Module );
if ( !expSsoService::allow( 'check' ) )
    return expSsoView::error( 'ratelimit', 429 );

$return = expSsoHosts::returnPath( expSsoView::get( 'r', expSsoService::MAX_RETURN_LENGTH ),
                                   expSsoConfig::get( 'MemberSettings', 'DefaultReturnURI', '/' ) );
if ( eZUser::isCurrentUserRegistered() )
    expSsoHttp::go( $return );

$url = expSsoService::issueURL( $return, true );
if ( $url === null )
    return expSsoView::error( 'config', 500 );
expSsoService::rememberChecked();
expSsoHttp::go( $url );
