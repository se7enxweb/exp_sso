<?php
/**
 * Users across the sites of a group: finding the user a token names, the profile the login site sends (hive
 * events, pull on first sign-in) and creating, changing, disabling users from such a profile with the kernel's own
 * API (eZContentFunctions, the user_account datatype, eZUserSetting).
 *
 * A user is identified across installations by the remote id of the user object. An account that exists here with
 * the same login or e-mail but another remote id is never taken over: that is reported as a conflict.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoUser
{
    /** @return string the key of a user in the sign-out epochs */
    public static function key( eZUser $user )
    {
        $object = eZContentObject::fetch( (int)$user->attribute( 'contentobject_id' ) );
        return $object instanceof eZContentObject ? 'rid:' . $object->attribute( 'remote_id' ) : 'id:' . (int)$user->attribute( 'contentobject_id' );
    }

    /** @return string the remote id of the user object ('' when it has none) */
    public static function remoteID( eZUser $user )
    {
        $object = eZContentObject::fetch( (int)$user->attribute( 'contentobject_id' ) );
        return $object instanceof eZContentObject ? (string)$object->attribute( 'remote_id' ) : '';
    }

    /** @return array the claims of a sign-in token for the user */
    public static function claims( eZUser $user )
    {
        return array(
            'uid' => (int)$user->attribute( 'contentobject_id' ),
            'urid' => self::remoteID( $user ),
            'login' => (string)$user->attribute( 'login' ),
            'email' => (string)$user->attribute( 'email' ),
        );
    }

    /**
     * The user a token's claims name, by [MemberSettings] UserMatch.
     *
     * @return eZUser|null
     */
    public static function find( array $claims, $match )
    {
        $user = null;
        switch ( $match )
        {
            case 'id':
                $user = isset( $claims['uid'] ) ? eZUser::fetch( (int)$claims['uid'] ) : null;
                break;
            case 'login':
                $user = isset( $claims['login'] ) && is_string( $claims['login'] ) && $claims['login'] !== '' ? eZUser::fetchByName( $claims['login'] ) : null;
                break;
            case 'email':
                $user = isset( $claims['email'] ) && is_string( $claims['email'] ) && $claims['email'] !== '' ? eZUser::fetchByEmail( $claims['email'] ) : null;
                break;
            default:
                $user = isset( $claims['urid'] ) ? self::fetchByRemoteID( $claims['urid'] ) : null;
        }
        return $user instanceof eZUser ? $user : null;
    }

    /** @return eZUser|null */
    public static function fetchByRemoteID( $remoteID )
    {
        if ( !is_string( $remoteID ) || $remoteID === '' || strlen( $remoteID ) > 100 )
            return null;
        $object = eZContentObject::fetchByRemoteID( $remoteID );
        if ( !$object instanceof eZContentObject )
            return null;
        $user = eZUser::fetch( (int)$object->attribute( 'id' ) );
        return $user instanceof eZUser ? $user : null;
    }

    /** @return bool whether the account may sign in: enabled and not locked by failed sign-ins */
    public static function canSignIn( eZUser $user )
    {
        $id = (int)$user->attribute( 'contentobject_id' );
        if ( $id === (int)eZUser::anonymousId() )
            return false;
        $setting = eZUserSetting::fetch( $id );
        if ( !$setting instanceof eZUserSetting || !(int)$setting->attribute( 'is_enabled' ) )
            return false;
        return (bool)eZUser::isEnabledAfterFailedLogin( $id );
    }

    /**
     * The profile of a user as the login site sends it.
     *
     * @param eZUser $user
     * @param bool $withHash include the password hash and its type
     * @param string[] $attributes identifiers of further attributes (their fromString/toString value)
     * @return array|null remote_id, login, email, enabled, class, attributes, [hash, hash_type]
     */
    public static function profile( eZUser $user, $withHash, array $attributes )
    {
        $object = eZContentObject::fetch( (int)$user->attribute( 'contentobject_id' ) );
        if ( !$object instanceof eZContentObject )
            return null;
        $setting = eZUserSetting::fetch( (int)$user->attribute( 'contentobject_id' ) );
        $profile = array(
            'remote_id' => (string)$object->attribute( 'remote_id' ),
            'login' => (string)$user->attribute( 'login' ),
            'email' => (string)$user->attribute( 'email' ),
            'enabled' => $setting instanceof eZUserSetting ? (int)$setting->attribute( 'is_enabled' ) : 0,
            'class' => (string)$object->attribute( 'class_identifier' ),
            'name' => (string)$object->attribute( 'name' ),
            'attributes' => array(),
        );
        $dataMap = $object->attribute( 'data_map' );
        foreach ( $attributes as $identifier )
        {
            if ( isset( $dataMap[$identifier] ) && $dataMap[$identifier] instanceof eZContentObjectAttribute )
                $profile['attributes'][$identifier] = (string)$dataMap[$identifier]->toString();
        }
        if ( $withHash )
        {
            $profile['hash'] = (string)$user->attribute( 'password_hash' );
            $profile['hash_type'] = (string)eZUser::passwordHashTypeName( $user->attribute( 'password_hash_type' ) );
        }
        return $profile;
    }

    /** @return string the fingerprint of a profile (what the reconcile sweep compares) */
    public static function fingerprint( array $profile )
    {
        ksort( $profile );
        if ( isset( $profile['attributes'] ) && is_array( $profile['attributes'] ) )
            ksort( $profile['attributes'] );
        return hash( 'sha256', json_encode( $profile, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
    }

    /**
     * Creates or changes the user of a profile.
     *
     * @param array $profile see profile()
     * @param int $parentNodeID where a new user goes
     * @param string $classIdentifier the class of a new user
     * @param int $actingUserID the user the change is made as
     * @param string|null $error the reason when false is returned: profile, conflict, create, update
     * @return eZUser|false
     */
    public static function apply( array $profile, $parentNodeID, $classIdentifier, $actingUserID, &$error = null, &$created = false )
    {
        $error = null;
        $created = false;
        if ( !self::validProfile( $profile ) )
        {
            $error = 'profile';
            return false;
        }
        $user = self::fetchByRemoteID( $profile['remote_id'] );
        $byLogin = eZUser::fetchByName( $profile['login'] );
        $byEmail = $profile['email'] !== '' ? eZUser::fetchByEmail( $profile['email'] ) : null;
        foreach ( array( $byLogin, $byEmail ) as $other )
        {
            if ( $other instanceof eZUser && ( !$user || (int)$other->attribute( 'contentobject_id' ) !== (int)$user->attribute( 'contentobject_id' ) ) )
            {
                // an account of this site with the same login or e-mail is never taken over
                $error = 'conflict';
                return false;
            }
        }

        $account = self::accountString( $profile, $user );
        $attributes = array();
        foreach ( $profile['attributes'] as $identifier => $value )
        {
            if ( is_string( $identifier ) && preg_match( '/^[a-z0-9_]{1,50}$/', $identifier ) && is_string( $value ) && $identifier !== 'user_account' )
                $attributes[$identifier] = $value;
        }

        $previous = self::actAs( $actingUserID );
        try
        {
            if ( !$user )
            {
                $attributes['user_account'] = $account;
                $object = eZContentFunctions::createAndPublishObject( array(
                    'parent_node_id' => (int)$parentNodeID,
                    'class_identifier' => $classIdentifier,
                    'creator_id' => (int)$actingUserID,
                    'remote_id' => $profile['remote_id'],
                    'attributes' => $attributes,
                ), false );
                if ( !$object instanceof eZContentObject )
                {
                    $error = 'create';
                    return false;
                }
                $user = eZUser::fetch( (int)$object->attribute( 'id' ) );
                if ( !$user instanceof eZUser )
                {
                    $error = 'create';
                    return false;
                }
                $created = true;
            }
            else
            {
                $object = eZContentObject::fetch( (int)$user->attribute( 'contentobject_id' ) );
                $changed = array();
                $dataMap = $object->attribute( 'data_map' );
                foreach ( $attributes as $identifier => $value )
                {
                    if ( isset( $dataMap[$identifier] ) && (string)$dataMap[$identifier]->toString() !== $value )
                        $changed[$identifier] = $value;
                }
                $current = self::accountString( self::profile( $user, isset( $profile['hash'] ), array() ), $user );
                if ( $current !== $account )
                    $changed['user_account'] = $account;
                if ( $changed && !eZContentFunctions::updateAndPublishObject( $object, array( 'attributes' => $changed ), false ) )
                {
                    $error = 'update';
                    return false;
                }
                $user = eZUser::fetch( (int)$user->attribute( 'contentobject_id' ) );
            }
            self::setEnabled( $user, (bool)$profile['enabled'] );
            return $user;
        }
        finally
        {
            self::restore( $previous );
        }
    }

    /**
     * Enables or disables an account (eZUserSetting), and ends its sessions when it is disabled.
     */
    public static function setEnabled( eZUser $user, $enabled, $actorID = 0 )
    {
        $id = (int)$user->attribute( 'contentobject_id' );
        $setting = eZUserSetting::fetch( $id );
        if ( !$setting instanceof eZUserSetting )
            $setting = eZUserSetting::create( $id, $enabled ? 1 : 0 );
        if ( (int)$setting->attribute( 'is_enabled' ) !== ( $enabled ? 1 : 0 ) )
        {
            $setting->setAttribute( 'is_enabled', $enabled ? 1 : 0 );
            $setting->store();
            if ( method_exists( 'eZUser', 'purgeUserCacheByUserId' ) )
                eZUser::purgeUserCacheByUserId( $id );
        }
        if ( !$enabled )
            self::endSessions( $user, $actorID );
    }

    /**
     * Ends every session of a user on this site: the kernel's session tracker (6.0.15) and the session handler, and
     * the sign-out epoch, which the request listener checks for sessions neither can reach (PHP file sessions).
     */
    public static function endSessions( eZUser $user, $actorID = 0 )
    {
        $id = (int)$user->attribute( 'contentobject_id' );
        expSsoStore::setLogoutEpoch( self::key( $user ), time() );
        if ( class_exists( 'expUserSessionTracker' ) && method_exists( 'expUserSessionTracker', 'revokeAll' ) )
        {
            try
            {
                expUserSessionTracker::revokeAll( $id, $actorID ? (int)$actorID : (int)eZUser::anonymousId() );
                return;
            }
            catch ( Throwable $e )
            {
                eZDebug::writeNotice( 'The session tracker could not end the sessions: ' . $e->getMessage(), __METHOD__ );
            }
        }
        try
        {
            eZSession::getHandlerInstance()->deleteByUserIDs( array( $id ) );
        }
        catch ( Throwable $e )
        {
            eZDebug::writeNotice( 'The session handler could not end the sessions: ' . $e->getMessage(), __METHOD__ );
        }
    }

    /** @return bool */
    public static function validProfile( array $profile )
    {
        foreach ( array( 'remote_id', 'login', 'email' ) as $name )
        {
            if ( !isset( $profile[$name] ) || !is_string( $profile[$name] ) )
                return false;
        }
        if ( $profile['remote_id'] === '' || strlen( $profile['remote_id'] ) > 100 || $profile['login'] === ''
             || strlen( $profile['login'] ) > 150 || strpos( $profile['login'], '|' ) !== false || strlen( $profile['email'] ) > 150 )
            return false;
        if ( $profile['email'] !== '' && !eZMail::validate( $profile['email'] ) )
            return false;
        if ( !isset( $profile['attributes'] ) || !is_array( $profile['attributes'] ) )
            return false;
        if ( !isset( $profile['enabled'] ) )
            return false;
        return true;
    }

    /**
     * The user_account string (login|email|hash|hash type|enabled) for a profile. Without a hash in the profile an
     * existing account keeps its own; a new one gets an unusable random one (sign-in through SSO only).
     */
    protected static function accountString( array $profile, $user )
    {
        $hash = isset( $profile['hash'] ) && is_string( $profile['hash'] ) && $profile['hash'] !== '' ? $profile['hash'] : null;
        $type = isset( $profile['hash_type'] ) && is_string( $profile['hash_type'] ) ? $profile['hash_type'] : '';
        // a hash bound to the login site (md5_site) or a plain text one is never taken over
        if ( $hash !== null && !in_array( $type, array( 'bcrypt', 'php_default', 'md5_user', 'md5_password' ), true ) )
            $hash = null;
        if ( $hash === null )
        {
            if ( $user instanceof eZUser )
            {
                $hash = (string)$user->attribute( 'password_hash' );
                $type = (string)eZUser::passwordHashTypeName( $user->attribute( 'password_hash_type' ) );
            }
            else
            {
                $hash = password_hash( bin2hex( random_bytes( 24 ) ), PASSWORD_DEFAULT );
                $type = 'php_default';
            }
        }
        $enabled = (int)(bool)$profile['enabled'];
        return implode( '|', array( $profile['login'], $profile['email'], $hash, $type, $enabled ) );
    }

    /** Makes $userID the current user for this request without touching the browser session. @return eZUser */
    protected static function actAs( $userID )
    {
        $previous = eZUser::currentUser();
        $user = eZUser::fetch( (int)$userID );
        if ( $user instanceof eZUser )
            eZUser::setCurrentlyLoggedInUser( $user, (int)$userID, eZUser::NO_SESSION_REGENERATE );
        return $previous;
    }

    protected static function restore( $previous )
    {
        if ( $previous instanceof eZUser )
            eZUser::setCurrentlyLoggedInUser( $previous, (int)$previous->attribute( 'contentobject_id' ), eZUser::NO_SESSION_REGENERATE );
    }
}
