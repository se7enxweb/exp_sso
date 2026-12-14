<?php
/**
 * /expsso/accept/<token>?r=<path> (member site): verifies a token of the login site and signs the user in with the
 * kernel's own login (eZUser::loginCurrent(): a new session id, the session tracker, the audit).
 *
 * Refused: a token that is malformed, signed with an unknown key or a wrong signature, of another kind, for another
 * host, from another login site, expired, issued in the future (beyond ClockSkew), used before (replay), for a user
 * this site does not know (UnknownUser=refuse) or whose account is disabled or locked.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
if ( !expSsoConfig::enabled( 'MemberSettings' ) )
    return expSsoView::notEnabled( $Module );
$token = isset( $Params['Token'] ) && is_string( $Params['Token'] ) ? $Params['Token'] : '';
expSsoView::maskTokenInRequest();
if ( !expSsoService::allow( 'accept' ) )
    return expSsoView::error( 'ratelimit', 429 );
$default = expSsoConfig::get( 'MemberSettings', 'DefaultReturnURI', '/' );
$return = expSsoHosts::returnPath( expSsoView::get( 'r', expSsoService::MAX_RETURN_LENGTH ), $default );
$retry = '/expsso/login?r=' . rawurlencode( $return );

// the kind is read before the signature check only to choose which kind to expect; verify() checks it again
$peek = strpos( $token, '.' ) !== false ? json_decode( (string)expSsoToken::base64UrlDecode( substr( $token, 0, strpos( $token, '.' ) ) ), true ) : null;
$typ = is_array( $peek ) && isset( $peek['typ'] ) && in_array( $peek['typ'], array( 'login', 'anon' ), true ) ? $peek['typ'] : 'login';
$jti = is_array( $peek ) && isset( $peek['jti'] ) && is_string( $peek['jti'] ) ? substr( $peek['jti'], 0, 32 ) : '';

$claims = expSsoService::verify( $token, $typ, $error );
if ( $claims === false )
{
    expSsoLog::event( 'refuse', array( 'result' => 'refused', 'reason' => $error, 'jti' => $jti ) );
    return expSsoView::error( $error, 403, $retry );
}

if ( $typ === 'anon' )
{
    // the login site answered a silent check: nobody is signed in there
    expSsoService::rememberChecked();
    expSsoHttp::go( $return );
}

$user = expSsoService::userFor( $claims, $error );
if ( !$user )
{
    expSsoLog::event( 'refuse', array( 'result' => 'refused', 'reason' => $error, 'jti' => $claims['jti'] ) );
    return expSsoView::error( $error, 403 );
}
if ( !expSsoUser::canSignIn( $user ) || expSsoHosts::excluded( $user->attribute( 'login' ) ) )
{
    expSsoLog::event( 'refuse', array( 'result' => 'refused', 'reason' => 'disabled', 'user' => $user->attribute( 'contentobject_id' ), 'jti' => $claims['jti'] ) );
    return expSsoView::error( 'disabled', 403 );
}

expSsoService::signIn( $user, $claims );
expSsoService::forgetChecked();
expSsoHttp::go( $return );
