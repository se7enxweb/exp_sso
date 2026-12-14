<?php
/**
 * /expsso/issue?aud=<member host>&r=<path>[&silent=1] (login site): issues a token for a member site.
 *
 * - the visitor is signed in: a sign-in token for the member, then the member's accept view;
 * - not signed in, silent=1: an "anonymous" token, so the member knows the check was answered;
 * - not signed in: the sign-in page of this site first. The pending request is kept in the session and
 *   RedirectAfterLogin (read by the kernel's user/login) brings the visitor back here after the sign-in.
 *
 * aud must be one of [IssuerSettings] Members[]; the token is bound to it, so this view is not an open redirect.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( !expSsoConfig::enabled( 'IssuerSettings' ) )
    return expSsoView::notEnabled( $Module );
if ( !expSsoService::allow( 'issue' ) )
    return expSsoView::error( 'ratelimit', 429 );

$http = eZHTTPTool::instance();
$audience = expSsoView::get( 'aud', 255 );
$return = expSsoView::get( 'r', expSsoService::MAX_RETURN_LENGTH );
$silent = expSsoView::get( 'silent', 1 ) === '1';
if ( $audience === '' && $http->hasSessionVariable( 'expSsoPendingIssue' ) )
{
    // back from the sign-in page
    $pending = $http->sessionVariable( 'expSsoPendingIssue' );
    $http->removeSessionVariable( 'expSsoPendingIssue' );
    if ( is_array( $pending ) && isset( $pending['aud'], $pending['r'] ) && is_string( $pending['aud'] ) && is_string( $pending['r'] ) )
    {
        $audience = $pending['aud'];
        $return = $pending['r'];
    }
}
if ( !expSsoHosts::isMember( $audience ) || expSsoHosts::memberBaseURL( $audience ) === null )
{
    expSsoLog::event( 'refuse', array( 'result' => 'refused', 'reason' => 'audience', 'host' => substr( $audience, 0, 100 ) ) );
    return expSsoView::error( 'audience', 400 );
}

$user = eZUser::currentUser();
if ( $user instanceof eZUser && $user->isRegistered() )
{
    if ( !expSsoUser::canSignIn( $user ) || expSsoHosts::excluded( $user->attribute( 'login' ) ) )
    {
        if ( $silent )
            expSsoHttp::go( expSsoService::acceptURL( $audience, 'anon', null, $return ) );
        return expSsoView::error( 'disabled', 403 );
    }
    expSsoHttp::go( expSsoService::acceptURL( $audience, 'login', $user, $return ) );
}
if ( $silent )
    expSsoHttp::go( expSsoService::acceptURL( $audience, 'anon', null, $return ) );

$http->setSessionVariable( 'expSsoPendingIssue', array( 'aud' => expSsoToken::normaliseHost( $audience ), 'r' => $return ) );
$http->setSessionVariable( 'RedirectAfterLogin', '/expsso/issue' );
// to the sign-in page without this view's query: the kernel's login template posts the query back as its RedirectURI,
// which would win over RedirectAfterLogin
$login = expSsoHosts::returnPath( expSsoConfig::get( 'IssuerSettings', 'LoginURI', '/user/login' ), '/user/login' );
expSsoHttp::go( rtrim( eZSys::indexDir(), '/' ) . '/' . ltrim( $login, '/' ) );
