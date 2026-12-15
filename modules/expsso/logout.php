<?php
/**
 * Sign-out everywhere.
 *
 *   /expsso/logout[?r=<url>]            login site: signs the user out here, ends the user's other sessions, tells the
 *                                       hives (user.logout), then sends the browser through every member's
 *                                       /expsso/logout/<token> in turn and finally to r (a path here or a page of a
 *                                       member site)
 *   /expsso/logout/step/<n>?r=..&s=..   login site: the next step of that chain (s: this site's signature)
 *   /expsso/logout/<token>              member site: signs out here, then back to the chain on the login site
 *   /expsso/logout?r=<path>             member site: signs out here, then the login site's /expsso/logout
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$issuer = expSsoConfig::enabled( 'IssuerSettings' );
$member = expSsoConfig::enabled( 'MemberSettings' );
if ( !$issuer && !$member )
    return expSsoView::notEnabled( $Module );

$arg1 = isset( $Params['Arg1'] ) && is_string( $Params['Arg1'] ) ? $Params['Arg1'] : '';
$arg2 = isset( $Params['Arg2'] ) && is_string( $Params['Arg2'] ) ? $Params['Arg2'] : '';
expSsoView::maskTokenInRequest();

// the chain on the login site
if ( $arg1 === 'step' )
{
    if ( !$issuer )
        return expSsoView::notEnabled( $Module );
    $final = expSsoService::chainFinal( expSsoView::get( 'r' ) );
    if ( !ctype_digit( $arg2 ) || !expSsoService::checkChainSignature( (int)$arg2, expSsoView::get( 'r' ), expSsoView::get( 's', 64 ) ) )
        return expSsoView::error( 'chain', 400 );
    $next = expSsoService::logoutChainURL( (int)$arg2, $final );
    $url = $next !== null ? $next : $final;
    // Each chain step on the login site answers with a page that moves on at once instead of a 302. Browsers stop
    // after 20 redirects in a row (Chromium: ERR_TOO_MANY_REDIRECTS), and with 12 members the chain is 26 redirects,
    // so it broke half way and the later members stayed signed in. A page resets that count.
    if ( !headers_sent() )
    {
        header( 'Content-Type: text/html; charset=utf-8' );
        header( 'Cache-Control: no-store, private' );
        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Robots-Tag: noindex' );
    }
    $escaped = htmlspecialchars( $url, ENT_QUOTES | ENT_SUBSTITUTE );
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="0;url=' . $escaped . '"><title>Signing out</title></head><body><p><a href="' . $escaped . '">Continue signing out</a></p><script>location.replace(' . json_encode( $url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');</script></body></html>';
    eZExecution::cleanExit();
}

// a member: one step of the chain
if ( $arg1 !== '' )
{
    if ( !$member )
        return expSsoView::notEnabled( $Module );
    $claims = expSsoService::verify( $arg1, 'logout', $error );
    if ( $claims === false )
    {
        expSsoLog::event( 'refuse', array( 'result' => 'refused', 'reason' => 'logout-' . $error ) );
        // signing out is still right; only the way back is not trusted
        expSsoService::signOut( 'logout-refused-token' );
        return expSsoView::error( $error, 403 );
    }
    expSsoService::signOut( 'chain' );
    expSsoService::rememberChecked();
    $issuerBase = expSsoHosts::issuerBaseURL();
    $ret = isset( $claims['ret'] ) && is_string( $claims['ret'] ) ? $claims['ret'] : '';
    if ( $issuerBase !== null && strpos( $ret, $issuerBase . '/' ) === 0 && !preg_match( '/[\x00-\x1F\x7F]/', $ret ) )
        expSsoHttp::go( $ret );
    expSsoHttp::go( expSsoConfig::get( 'MemberSettings', 'DefaultReturnURI', '/' ) );
}

// the login site: sign out everywhere
if ( $issuer )
{
    $user = eZUser::currentUser();
    if ( $user instanceof eZUser && $user->isRegistered() )
    {
        if ( expSsoSchema::installed() )
        {
            if ( expSsoConfig::get( 'IssuerSettings', 'LogoutBroadcast', 'enabled' ) === 'enabled' && expSsoHive::senderEnabled()
                 && expSsoHive::queueLogout( $user ) )
            {
                // a sign-out is delivered at once (short timeout), the cron part retries what failed
                expSsoHive::deliver( 50 );
            }
        }
        $key = expSsoUser::key( $user );
        expSsoService::signOut( 'everywhere' );
        if ( expSsoSchema::installed() )
            expSsoStore::setLogoutEpoch( $key, time() );
    }
    $final = expSsoService::chainFinal( expSsoView::get( 'r' ) );
    $next = expSsoConfig::get( 'IssuerSettings', 'LogoutChain', 'enabled' ) === 'enabled' ? expSsoService::logoutChainURL( 0, $final ) : null;
    expSsoHttp::go( $next !== null ? $next : $final );
}

// a member: sign out here, then everywhere through the login site
expSsoService::signOut( 'member' );
expSsoService::rememberChecked();
$return = expSsoHosts::returnPath( expSsoView::get( 'r', expSsoService::MAX_RETURN_LENGTH ), '/' );
$issuerBase = expSsoHosts::issuerBaseURL();
if ( $issuerBase === null )
    expSsoHttp::go( $return );
expSsoHttp::go( expSsoHosts::join( $issuerBase, 'expsso/logout' ) . '?r=' . rawurlencode( expSsoConfig::publicOrigin() . $return ) );
