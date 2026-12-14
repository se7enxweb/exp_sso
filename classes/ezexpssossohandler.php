<?php
/**
 * The kernel's single sign-on hook (site.ini [UserSettings] SingleSignOnHandlerArray[]=ExpSso; the kernel builds the
 * class name eZ<name>SSOHandler, hence the eZ prefix of this one class). For an anonymous visitor whose request
 * carries ?expsso_token=<token> on any page, it hands the token to /expsso/accept with the page as the return path,
 * so a member site can be sent a token on any URL. The token never stays in the address bar.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class eZExpSsoSSOHandler
{
    /** @return eZUser|false */
    public function handleSSOLogin()
    {
        if ( !expSsoConfig::enabled( 'MemberSettings' ) || !isset( $_GET['expsso_token'] ) || !is_string( $_GET['expsso_token'] ) )
            return false;
        $token = $_GET['expsso_token'];
        if ( strlen( $token ) > expSsoToken::MAX_LENGTH || !preg_match( '/^[A-Za-z0-9_.-]+$/', $token ) )
            return false;
        // the page without the token, as the return path
        $query = $_GET;
        unset( $query['expsso_token'] );
        $path = isset( $_SERVER['REQUEST_URI'] ) ? strtok( (string)$_SERVER['REQUEST_URI'], '?' ) : '/';
        $return = $path . ( $query ? '?' . http_build_query( $query ) : '' );
        if ( expSsoHosts::unsafeReason( $return ) !== false || strlen( $return ) > expSsoService::MAX_RETURN_LENGTH )
            $return = '/';
        $accept = rtrim( eZSys::indexDir(), '/' ) . '/expsso/accept/' . $token . '?r=' . rawurlencode( $return );
        expSsoHttp::go( $accept );
        return false;
    }
}
