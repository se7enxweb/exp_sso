<?php
/**
 * /expsso/login?r=<path> (member site): starts a sign-in at the login site. A signed-in user goes straight to the
 * return path.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( !expSsoConfig::enabled( 'MemberSettings' ) )
    return expSsoView::notEnabled( $Module );

$return = expSsoHosts::returnPath( expSsoView::get( 'r', expSsoService::MAX_RETURN_LENGTH ),
                                   expSsoConfig::get( 'MemberSettings', 'DefaultReturnURI', '/' ) );
if ( eZUser::isCurrentUserRegistered() )
    expSsoHttp::go( $return );

$url = expSsoService::issueURL( $return, false );
if ( $url === null )
    return expSsoView::error( 'config', 500 );
expSsoHttp::go( $url );
