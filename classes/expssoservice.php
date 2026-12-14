<?php
/**
 * The sign-in and sign-out flows of exp_sso (the views in modules/expsso call these).
 *
 *   member  /expsso/login?r=<path>            -> login /expsso/issue?aud=<member>&r=<path>
 *   login   /expsso/issue?aud=..&r=..[&silent=1]
 *             signed in      -> member /expsso/accept/<login token>?r=<path>
 *             not signed in  -> /user/login, and back to the issue view after the sign-in (RedirectAfterLogin);
 *                               with silent=1 instead -> member /expsso/accept/<anon token>?r=<path>
 *   member  /expsso/accept/<token>?r=<path>  verifies, signs in with eZUser::loginCurrent(), -> <path>
 *   member  /expsso/check?r=<path>           silent sign-in: once per AutoCheckInterval through the login site
 *   member  /expsso/logout?r=<path>          signs out here, then -> login /expsso/logout
 *   login   /expsso/logout[?r=<url>]          signs out, then each member's /expsso/logout/<logout token> in turn
 *   member  /expsso/logout/<token>            signs out, -> the next step of the chain on the login site
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoService
{
    /** Session variables of a sign-in made by exp_sso */
    const SESSION_ISSUER = 'expSsoIssuer';
    const SESSION_AT = 'expSsoSignedInAt';
    const SESSION_KEY = 'expSsoUserKey';

    /** The cookie that remembers a silent check said "not signed in" */
    const CHECK_COOKIE = 'expsso_checked';

    /** The kernel's cookie for HTTP caches: a visitor that sends it is signed in (pages are not served from a cache) */
    const LOGGED_IN_COOKIE = 'is_logged_in';

    /** The longest return path passed through the login site */
    const MAX_RETURN_LENGTH = 1024;

    // ------------------------------------------------------------------ login site

    /**
     * The URL that brings a token for $memberHost to its accept view.
     *
     * @param string $memberHost
     * @param string $typ login or anon
     * @param eZUser|null $user for typ=login
     * @param string $returnPath passed on unchanged; the member checks it
     * @return string|null null when the host is not a member (or not reached over https)
     */
    public static function acceptURL( $memberHost, $typ, $user, $returnPath )
    {
        $base = expSsoHosts::memberBaseURL( $memberHost );
        if ( $base === null )
            return null;
        list( $kid, $key ) = expSsoKeys::signing( self::memberKid( $memberHost ) );
        $now = time();
        $ttl = max( 5, min( expSsoConfig::maxTokenLifetime(), expSsoConfig::int( 'IssuerSettings', 'TokenTTL', 60 ) ) );
        $claims = array( 'typ' => $typ, 'iss' => expSsoConfig::publicHost(), 'aud' => expSsoToken::normaliseHost( $memberHost ),
                         'iat' => $now, 'exp' => $now + $ttl );
        if ( $typ === 'login' && $user instanceof eZUser )
            $claims += expSsoUser::claims( $user );
        $token = expSsoToken::encode( $claims, $key, $kid );
        $url = expSsoHosts::join( $base, 'expsso/accept/' . $token );
        if ( is_string( $returnPath ) && $returnPath !== '' && strlen( $returnPath ) <= self::MAX_RETURN_LENGTH )
            $url .= '?r=' . rawurlencode( $returnPath );
        if ( $typ === 'login' )
        {
            $decoded = json_decode( (string)expSsoToken::base64UrlDecode( strtok( $token, '.' ) ), true );
            expSsoLog::event( 'issue', array( 'user' => $user->attribute( 'contentobject_id' ), 'host' => $memberHost,
                                              'jti' => isset( $decoded['jti'] ) ? $decoded['jti'] : '' ) );
        }
        return $url;
    }

    /** @return string the key id for a member ('' = CurrentKey) */
    public static function memberKid( $memberHost )
    {
        foreach ( expSsoConfig::getArray( 'IssuerSettings', 'MemberKey' ) as $host => $kid )
        {
            if ( expSsoToken::normaliseHost( $host ) === expSsoToken::normaliseHost( $memberHost ) )
                return $kid;
        }
        return '';
    }

    /**
     * The URL of the next step of a sign-out chain: member $index's logout view with a logout token whose "ret"
     * brings the browser back to step $index + 1 here. null when the chain is done.
     *
     * @param int $index
     * @param string $final where the chain ends (checked by the caller)
     * @return string|null
     */
    public static function logoutChainURL( $index, $final )
    {
        $members = expSsoHosts::members();
        while ( $index < count( $members ) )
        {
            $host = $members[$index];
            $base = expSsoHosts::memberBaseURL( $host );
            if ( $base === null )
            {
                ++$index;
                continue;
            }
            list( $kid, $key ) = expSsoKeys::signing( self::memberKid( $host ) );
            $now = time();
            $next = expSsoHosts::join( expSsoConfig::publicBaseURL(), 'expsso/logout/step/' . ( $index + 1 ) )
                  . '?r=' . rawurlencode( $final ) . '&s=' . self::chainSignature( $index + 1, $final );
            $token = expSsoToken::encode( array( 'typ' => 'logout', 'iss' => expSsoConfig::publicHost(), 'aud' => $host,
                                                 'iat' => $now, 'exp' => $now + 60, 'ret' => $next ), $key, $kid );
            return expSsoHosts::join( $base, 'expsso/logout/' . $token );
        }
        return null;
    }

    /** @return string the signature of a chain step (with this site's current key) */
    public static function chainSignature( $index, $final )
    {
        list( , $key ) = expSsoKeys::signing();
        return expSsoToken::base64UrlEncode( hash_hmac( 'sha256', 'expsso-logout-chain|' . (int)$index . '|' . $final, $key, true ) );
    }

    /** @return bool */
    public static function checkChainSignature( $index, $final, $signature )
    {
        return is_string( $signature ) && hash_equals( self::chainSignature( $index, $final ), $signature );
    }

    /**
     * Where a sign-out chain may end: a path of the login site, or a page of a member site.
     *
     * @return string
     */
    public static function chainFinal( $uri )
    {
        if ( !is_string( $uri ) || $uri === '' || strlen( $uri ) > 2048 )
            return '/';
        $parts = parse_url( $uri );
        if ( is_array( $parts ) && isset( $parts['host'] ) )
        {
            $host = $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
            $base = expSsoHosts::memberBaseURL( $host );
            if ( $base !== null && ( $uri === $base || strpos( $uri, $base . '/' ) === 0 ) )
                return $uri;
            return '/';
        }
        return expSsoHosts::returnPath( $uri, '/' );
    }

    // ------------------------------------------------------------------ member site

    /**
     * Verifies a token sent to this member site.
     *
     * @param string $token
     * @param string $typ the kind expected
     * @param string|null $error the reason when false
     * @return array|false the claims
     */
    public static function verify( $token, $typ, &$error = null )
    {
        $issuer = expSsoHosts::issuer();
        if ( $issuer === '' )
        {
            $error = 'config';
            return false;
        }
        $issuerKid = expSsoConfig::get( 'MemberSettings', 'IssuerKey' );
        $lookup = function ( $kid, $iss ) use ( $issuerKid )
        {
            // only the configured key of the login site, or (during a rotation) another key this site lists
            if ( $issuerKid !== '' && $kid !== $issuerKid && !in_array( $kid, expSsoKeys::kids(), true ) )
                return null;
            return expSsoKeys::get( $kid );
        };
        $claims = expSsoToken::decode( $token, $lookup, $error );
        if ( $claims === false )
            return false;
        if ( !expSsoToken::validate( $claims, array( 'typ' => $typ, 'aud' => expSsoHosts::audiences(), 'iss' => $issuer ),
                                     time(), expSsoConfig::clockSkew(), expSsoConfig::maxTokenLifetime(), $error ) )
            return false;
        if ( !expSsoStore::useNonce( $claims['jti'], $typ, $claims['aud'], $claims['exp'] ) )
        {
            $error = 'replay';
            return false;
        }
        return $claims;
    }

    /**
     * The user of a sign-in token: found by UserMatch, or created by UnknownUser=pull|create.
     *
     * @return eZUser|false
     */
    public static function userFor( array $claims, &$error = null )
    {
        $match = expSsoConfig::get( 'MemberSettings', 'UserMatch', 'remote_id' );
        $user = expSsoUser::find( $claims, $match );
        if ( $user )
            return $user;
        $mode = expSsoConfig::get( 'MemberSettings', 'UnknownUser', 'refuse' );
        $parent = expSsoConfig::int( 'MemberSettings', 'UserParentNodeID', 12 );
        $class = expSsoConfig::get( 'MemberSettings', 'UserClassIdentifier', 'user' );
        $acting = expSsoConfig::int( 'HiveReceiverSettings', 'ActingUserID', 14 );
        $profile = null;
        if ( $mode === 'pull' )
        {
            $profile = self::pullProfile( isset( $claims['urid'] ) ? (string)$claims['urid'] : '', $error );
            if ( $profile === null )
                return false;
        }
        elseif ( $mode === 'create' )
        {
            $profile = array( 'remote_id' => isset( $claims['urid'] ) ? (string)$claims['urid'] : '',
                              'login' => isset( $claims['login'] ) ? (string)$claims['login'] : '',
                              'email' => isset( $claims['email'] ) ? (string)$claims['email'] : '',
                              'enabled' => 1, 'attributes' => array() );
        }
        else
        {
            $error = 'unknown-user';
            return false;
        }
        $user = expSsoUser::apply( $profile, $parent, $class, $acting, $error, $created );
        if ( $user && $created )
            expSsoLog::event( 'user.create', array( 'user' => $user->attribute( 'contentobject_id' ), 'by' => $mode ) );
        return $user;
    }

    /**
     * Fetches a user's profile from the login site (signed GET /expsso/profile).
     *
     * @return array|null
     */
    public static function pullProfile( $remoteID, &$error = null )
    {
        $base = expSsoHosts::issuerServerURL();
        if ( $base === null || $remoteID === '' )
        {
            $error = 'pull-config';
            return null;
        }
        try
        {
            list( $kid, $key ) = expSsoKeys::signing( expSsoConfig::get( 'MemberSettings', 'IssuerKey' ) );
        }
        catch ( RuntimeException $e )
        {
            $error = 'pull-key';
            return null;
        }
        list( $status, $body ) = expSsoHttp::send( 'GET', expSsoHosts::join( $base, 'expsso/profile' ) . '?urid=' . rawurlencode( $remoteID ),
                                                   '', $kid, $key, 10 );
        $data = $status === 200 ? json_decode( $body, true ) : null;
        if ( !is_array( $data ) || !isset( $data['profile'] ) || !is_array( $data['profile'] ) || !expSsoUser::validProfile( $data['profile'] ) )
        {
            $error = 'pull-' . $status;
            return null;
        }
        if ( $data['profile']['remote_id'] !== $remoteID )
        {
            $error = 'pull-mismatch';
            return null;
        }
        return $data['profile'];
    }

    /** Signs a user in with the kernel's own login and remembers that it was a sign-in by SSO. */
    public static function signIn( eZUser $user, array $claims )
    {
        $user->loginCurrent();
        // the accept view ends with a redirect, before the kernel sets is_logged_in at the end of a request: without it
        // the page the visitor lands on could come from a front cache and look signed out
        self::setLoggedInCookie();
        if ( method_exists( 'eZUser', 'updateLastVisit' ) )
            eZUser::updateLastVisit( (int)$user->attribute( 'contentobject_id' ) );
        $http = eZHTTPTool::instance();
        $http->setSessionVariable( self::SESSION_ISSUER, (string)$claims['iss'] );
        $http->setSessionVariable( self::SESSION_AT, time() );
        $http->setSessionVariable( self::SESSION_KEY, expSsoUser::key( $user ) );
        $http->removeSessionVariable( 'RedirectAfterLogin' );
        expSsoLog::event( 'accept', array( 'user' => $user->attribute( 'contentobject_id' ), 'host' => $claims['aud'], 'jti' => $claims['jti'] ) );
    }

    /** Signs the current user out (the kernel's logout). */
    public static function signOut( $why )
    {
        $user = eZUser::currentUser();
        $id = $user instanceof eZUser ? (int)$user->attribute( 'contentobject_id' ) : 0;
        if ( $user instanceof eZUser && $user->isRegistered() )
        {
            eZUser::logoutCurrent();
            expSsoLog::event( 'logout', array( 'user' => $id, 'by' => $why ) );
        }
        // the kernel's logout removes it from 6.0.15 on (then this does nothing); older kernels leave it
        self::clearLoggedInCookie();
        $http = eZHTTPTool::instance();
        foreach ( array( self::SESSION_ISSUER, self::SESSION_AT, self::SESSION_KEY ) as $name )
            $http->removeSessionVariable( $name );
    }

    /**
     * Sends the kernel's is_logged_in cookie, as the kernel does at the end of a request of a signed-in visitor (same
     * name, value, path, domain, lifetime, Secure and SameSite; not HttpOnly). Not when site.ini
     * [SiteAccessSettings] CheckValidity=true (the kernel sends none then) or the headers have gone out.
     */
    public static function setLoggedInCookie()
    {
        if ( !self::loggedInCookieWanted() )
            return;
        setcookie( self::LOGGED_IN_COOKIE, 'true', self::loggedInCookieOptions() );
        $_COOKIE[self::LOGGED_IN_COOKIE] = 'true';
    }

    /** Removes the is_logged_in cookie (expired, with the path and domain it was set with), when the browser sent it. */
    public static function clearLoggedInCookie()
    {
        if ( !isset( $_COOKIE[self::LOGGED_IN_COOKIE] ) || !self::loggedInCookieWanted() )
            return;
        setcookie( self::LOGGED_IN_COOKIE, '', array( 'expires' => 1 ) + self::loggedInCookieOptions() );
        unset( $_COOKIE[self::LOGGED_IN_COOKIE] );
    }

    /** @return bool whether this request may send the is_logged_in cookie */
    protected static function loggedInCookieWanted()
    {
        if ( headers_sent() )
            return false;
        $ini = eZINI::instance();
        return !( $ini->hasVariable( 'SiteAccessSettings', 'CheckValidity' )
                  && $ini->variable( 'SiteAccessSettings', 'CheckValidity' ) === 'true' );
    }

    /**
     * The setcookie() options of is_logged_in: the kernel's own (eZSession::siteCookieOptions(), 6.0.15 and later,
     * from site.ini [Session]); on an older kernel the same rule from the session cookie's parameters, which the
     * kernel set from site.ini [Session] when the session started.
     *
     * @return array
     */
    public static function loggedInCookieOptions()
    {
        if ( class_exists( 'eZSession' ) && method_exists( 'eZSession', 'siteCookieOptions' ) )
            return eZSession::siteCookieOptions();
        return self::cookieOptionsFromParams( session_get_cookie_params(), time() );
    }

    /**
     * The setcookie() options of a cookie sent exactly where and as long as the session cookie with the parameters
     * $params (session_get_cookie_params()) is, readable by scripts (not HttpOnly). Pure.
     *
     * @param array $params lifetime, path, domain, secure, samesite
     * @param int $now the time a lifetime counts from
     * @return array
     */
    public static function cookieOptionsFromParams( array $params, $now )
    {
        $lifetime = isset( $params['lifetime'] ) ? (int)$params['lifetime'] : 0;
        $options = array( 'expires' => $lifetime > 0 ? (int)$now + $lifetime : 0,
                          'path' => isset( $params['path'] ) && $params['path'] !== '' ? (string)$params['path'] : '/',
                          'domain' => isset( $params['domain'] ) ? (string)$params['domain'] : '',
                          'secure' => !empty( $params['secure'] ),
                          'httponly' => false );
        if ( isset( $params['samesite'] ) && $params['samesite'] !== '' )
            $options['samesite'] = (string)$params['samesite'];
        return $options;
    }

    /** Remembers for AutoCheckInterval seconds that a silent check found nobody signed in. */
    public static function rememberChecked()
    {
        $seconds = max( 60, expSsoConfig::int( 'MemberSettings', 'AutoCheckInterval', 1800 ) );
        if ( !headers_sent() )
        {
            setcookie( self::CHECK_COOKIE, '1', array( 'expires' => time() + $seconds, 'path' => '/',
                                                       'secure' => eZSys::isSSLNow(), 'httponly' => true, 'samesite' => 'Lax' ) );
        }
        $_COOKIE[self::CHECK_COOKIE] = '1';
    }

    /** Forgets the silent check marker (after a sign-in by SSO, so a later sign-out is checked again). */
    public static function forgetChecked()
    {
        if ( !headers_sent() && isset( $_COOKIE[self::CHECK_COOKIE] ) )
            setcookie( self::CHECK_COOKIE, '', array( 'expires' => 1, 'path' => '/', 'secure' => eZSys::isSSLNow(), 'httponly' => true, 'samesite' => 'Lax' ) );
        unset( $_COOKIE[self::CHECK_COOKIE] );
    }

    /** @return string the URL of the login site's issue view for this member */
    public static function issueURL( $returnPath, $silent )
    {
        $base = expSsoHosts::issuerBaseURL();
        if ( $base === null )
            return null;
        return expSsoHosts::join( $base, 'expsso/issue' ) . '?aud=' . rawurlencode( expSsoConfig::publicHost() )
             . '&r=' . rawurlencode( $returnPath ) . ( $silent ? '&silent=1' : '' );
    }

    // ------------------------------------------------------------------ rate limits

    /**
     * Counts the request against [SecuritySettings] RateLimit[<scope>]. False when the limit is reached.
     */
    public static function allow( $scope )
    {
        $limits = expSsoConfig::getArray( 'SecuritySettings', 'RateLimit' );
        if ( !isset( $limits[$scope] ) || !preg_match( '#^(\d+)/(\d+)$#', $limits[$scope], $m ) )
            return true;
        if ( !expSsoSchema::installed() )
            return true;
        $ok = expSsoStore::hit( $scope, expSsoLog::clientAddress(), (int)$m[1], (int)$m[2] );
        if ( !$ok )
            expSsoLog::event( 'ratelimit', array( 'scope' => $scope, 'result' => 'refused' ) );
        return $ok;
    }

    // ------------------------------------------------------------------ the request listener

    /**
     * site.ini [Event] Listeners[]=request/input@expSsoService::requestInput
     *
     * 1. FollowLogout: a session signed in by SSO ends when the login site reported a sign-out of the user after it.
     * 2. AutoCheck: an anonymous visitor's GET page view goes once through the silent check.
     *
     * @param eZURI $uri
     */
    public static function requestInput( $uri = null )
    {
        // before anything in this request can record the URL (the audit trail keeps it with every event)
        expSsoView::maskTokenInRequest();
        if ( !expSsoConfig::enabled( 'MemberSettings' ) )
            return null;
        $http = eZHTTPTool::instance();
        if ( eZSession::hasStarted() && $http->hasSessionVariable( self::SESSION_AT )
             && expSsoConfig::get( 'MemberSettings', 'FollowLogout', 'enabled' ) === 'enabled' && expSsoSchema::installed() )
        {
            $epoch = expSsoStore::logoutEpoch( (string)$http->sessionVariable( self::SESSION_KEY ) );
            if ( $epoch > 0 && $epoch >= (int)$http->sessionVariable( self::SESSION_AT ) )
            {
                self::signOut( 'logout-epoch' );
                return null;
            }
        }
        if ( expSsoConfig::get( 'MemberSettings', 'AutoCheck', 'disabled' ) === 'enabled' )
            self::autoCheck( $uri );
        return null;
    }

    protected static function autoCheck( $uri )
    {
        if ( !isset( $_SERVER['REQUEST_METHOD'] ) || $_SERVER['REQUEST_METHOD'] !== 'GET' || isset( $_COOKIE[self::CHECK_COOKIE] ) )
            return;
        if ( eZUser::isCurrentUserRegistered() )
            return;
        $path = '/' . ( $uri instanceof eZURI ? ltrim( $uri->originalURIString( false ), '/' ) : '' );
        foreach ( array_merge( array( '/expsso/', '/user/' ), expSsoConfig::getArray( 'MemberSettings', 'AutoCheckSkipPaths' ) ) as $prefix )
        {
            if ( $prefix !== '' && strpos( $path, $prefix ) === 0 )
                return;
        }
        $agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( (string)$_SERVER['HTTP_USER_AGENT'] ) : '';
        if ( $agent === '' )
            return;
        foreach ( expSsoConfig::getArray( 'MemberSettings', 'AutoCheckSkipAgents' ) as $needle )
        {
            if ( strpos( $agent, strtolower( $needle ) ) !== false )
                return;
        }
        // the page asked for, with its query, as the return path
        $return = isset( $_SERVER['REQUEST_URI'] ) ? (string)$_SERVER['REQUEST_URI'] : $path;
        if ( strlen( $return ) > self::MAX_RETURN_LENGTH || expSsoHosts::unsafeReason( $return ) !== false )
            $return = '/';
        $url = self::issueURL( $return, true );
        if ( $url === null )
            return;
        self::rememberChecked();
        expSsoHttp::go( $url );
    }
}
