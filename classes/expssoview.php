<?php
/**
 * Helpers of the expsso views: request parameters and the refusal page.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoView
{
    /**
     * Hides the token of the request URL from everything that records the URL later in this request (the kernel's
     * audit trail stores it with each event). The token is single use and short lived, but it is a credential until
     * it is used, and no log should hold one.
     */
    public static function maskTokenInRequest()
    {
        if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) )
            $_SERVER['REQUEST_URI'] = preg_replace( array( '#/expsso/(accept|logout)/(?!step/)[^/?]+#', '#([?&]expsso_token=)[^&]*#' ),
                                                    array( '/expsso/$1/<token>', '$1<token>' ), $_SERVER['REQUEST_URI'] );
    }

    /** @return string a GET parameter as a string ('' when missing or not a string) */
    public static function get( $name, $maxLength = 2048 )
    {
        if ( !isset( $_GET[$name] ) || !is_string( $_GET[$name] ) || strlen( $_GET[$name] ) > $maxLength )
            return '';
        return $_GET[$name];
    }

    /**
     * The refusal page (design/standard/templates/expsso/error.tpl) with an HTTP status.
     *
     * @param string $reason a short reason code (shown as text, never the token)
     * @param int $status
     * @param string $retryURI a path of this site to try again, '' for none
     * @return array the module result
     */
    public static function error( $reason, $status = 403, $retryURI = '' )
    {
        $texts = array( 400 => 'Bad Request', 403 => 'Forbidden', 404 => 'Not Found', 429 => 'Too Many Requests', 500 => 'Internal Server Error' );
        if ( !headers_sent() )
        {
            header( ( isset( $_SERVER['SERVER_PROTOCOL'] ) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1' ) . ' ' . (int)$status . ' '
                    . ( isset( $texts[$status] ) ? $texts[$status] : 'Error' ), true, (int)$status );
            header( 'Cache-Control: no-store, private' );
            header( 'X-Robots-Tag: noindex' );
        }
        $tpl = eZTemplate::factory();
        $tpl->setVariable( 'reason', (string)$reason );
        $tpl->setVariable( 'status', (int)$status );
        $tpl->setVariable( 'retry_uri', (string)$retryURI );
        return array(
            'content' => $tpl->fetch( 'design:expsso/error.tpl' ),
            'path' => array( array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_sso', 'Single sign-on' ) ) ),
        );
    }

    /** @return array the result of a view whose role is switched off (a 404, as if the view did not exist) */
    public static function notEnabled( eZModule $module )
    {
        return $module->handleError( eZError::KERNEL_MODULE_VIEW_NOT_FOUND, 'kernel' );
    }
}
