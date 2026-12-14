<?php
/**
 * The tables of exp_sso, in the kernel's generic schema format. share/db_schema.dba and sql/<engine>/schema.sql
 * are generated from definition() with the kernel's own schema handlers (./console ext:exp_sso:schema --write-files),
 * and ./console ext:exp_sso:schema --install creates the missing tables in a running installation.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoSchema
{
    /** @return array generic schema (without _info) */
    public static function definition()
    {
        $int = array( 'length' => 11, 'type' => 'int', 'not_null' => '1', 'default' => 0 );
        $varchar = function ( $length )
        {
            return array( 'length' => $length, 'type' => 'varchar', 'not_null' => '1', 'default' => '' );
        };
        $text = array( 'type' => 'longtext', 'default' => false );
        $auto = array( 'type' => 'auto_increment', 'default' => false );
        $primary = function ()
        {
            return array( 'type' => 'primary', 'fields' => func_get_args() );
        };
        $index = function ()
        {
            return array( 'type' => 'non-unique', 'fields' => func_get_args() );
        };
        $unique = function ()
        {
            return array( 'type' => 'unique', 'fields' => func_get_args() );
        };
        return array(
            // the nonces (jti) of the tokens used here: a second use of a token is refused
            'expsso_nonce' => array(
                'name' => 'expsso_nonce',
                'fields' => array(
                    'audience' => $varchar( 255 ),
                    'expires' => $int,
                    'jti' => $varchar( 64 ),
                    'kind' => $varchar( 16 ),
                    'used' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'jti' ),
                    'expsso_nonce_used' => $index( 'used' ),
                ),
            ),
            // the rate counters per view and client (fixed windows)
            'expsso_rate' => array(
                'name' => 'expsso_rate',
                'fields' => array(
                    'bucket' => $varchar( 64 ),
                    'hits' => $int,
                    'window_start' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'bucket' ),
                ),
            ),
            // the last sign-out everywhere per user (member side): sessions signed in by SSO before it end
            'expsso_logout' => array(
                'name' => 'expsso_logout',
                'fields' => array(
                    'epoch' => $int,
                    'user_key' => $varchar( 150 ),
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'user_key' ),
                ),
            ),
            // the hives a login site sends user events to
            'expsso_hive' => array(
                'name' => 'expsso_hive',
                'fields' => array(
                    'created' => $int,
                    'enabled' => $int,
                    'host' => $varchar( 255 ),
                    'id' => $auto,
                    'kid' => $varchar( 32 ),
                    'last_error' => $varchar( 255 ),
                    'last_ok' => $int,
                    'url' => $varchar( 512 ),
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'id' ),
                    'expsso_hive_host' => $unique( 'host' ),
                ),
            ),
            // the user events waiting for, sent to or given up on a hive
            'expsso_outbox' => array(
                'name' => 'expsso_outbox',
                'fields' => array(
                    'attempts' => $int,
                    'created' => $int,
                    'event' => $varchar( 32 ),
                    'event_id' => $varchar( 64 ),
                    'hive_id' => $int,
                    'id' => $auto,
                    'last_error' => $varchar( 255 ),
                    'next_try' => $int,
                    'payload' => $text,
                    'sent' => $int,
                    'state' => $int,
                    'user_id' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'id' ),
                    'expsso_outbox_event' => $unique( 'hive_id', 'event_id' ),
                    'expsso_outbox_due' => $index( 'state', 'next_try' ),
                ),
            ),
            // the event ids a hive has applied: a retried delivery is answered without applying it again
            'expsso_inbox' => array(
                'name' => 'expsso_inbox',
                'fields' => array(
                    'event' => $varchar( 32 ),
                    'event_id' => $varchar( 64 ),
                    'received' => $int,
                    'remote_id' => $varchar( 100 ),
                    'sender' => $varchar( 255 ),
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'sender', 'event_id' ),
                    'expsso_inbox_received' => $index( 'received' ),
                ),
            ),
            // what was last sent per user (the reconcile sweep queues a user whose fingerprint changed)
            'expsso_userstate' => array(
                'name' => 'expsso_userstate',
                'fields' => array(
                    'fingerprint' => $varchar( 64 ),
                    'updated' => $int,
                    'user_id' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'user_id' ),
                ),
            ),
        );
    }

    /** @return string[] */
    public static function tables()
    {
        return array_keys( self::definition() );
    }

    /** @return string the share/db_schema.dba file content */
    public static function dbaText()
    {
        $schema = self::definition();
        ksort( $schema );
        $schema['_info'] = array( 'format' => 'generic' );
        return "<?php\n"
             . "// The database schema of exp_sso: generated from expSsoSchema::definition() by\n"
             . "// ./console ext:exp_sso:schema --write-files. Do not edit by hand.\n"
             . '$schema = ' . var_export( $schema, true ) . ";\n\n?>\n";
    }

    /** @return eZDBSchemaInterface|null the kernel's schema handler of an engine */
    public static function handler( $engine, array $schema, $db = null )
    {
        $classes = array( 'mysql' => 'eZMysqlSchema', 'postgresql' => 'eZPgsqlSchema', 'sqlite' => 'eZSQLiteSchema',
                          'oracle' => 'eZOracleSchema' );
        if ( !isset( $classes[$engine] ) )
            return null;
        $class = $classes[$engine];
        if ( !class_exists( $class ) && $engine === 'oracle' )
        {
            $file = eZExtension::baseDirectory() . '/ezoracle/ezdb/dbms-schema/ezoracleschema.php';
            if ( is_file( $file ) )
                require_once $file;
        }
        if ( !class_exists( $class ) )
            return null;
        return new $class( array( 'schema' => $schema, 'instance' => $db, 'type' => $engine ) );
    }

    /** @return string[] the SQL statements of an engine for the given tables (all when empty) */
    public static function sqlStatements( $engine, array $tables = array() )
    {
        $schema = self::definition();
        $handler = self::handler( $engine, $schema );
        if ( !$handler )
            return array();
        $local = $schema;
        $local['_info'] = array( 'format' => 'generic' );
        $handler->transformSchema( $local, true );
        unset( $local['_info'] );
        $out = array();
        foreach ( $local as $table => $def )
        {
            if ( $tables && !in_array( $table, $tables, true ) )
                continue;
            foreach ( $handler->generateTableSQLList( $table, $def, array( 'format' => 'local', 'table_type' => $engine === 'mysql' ? 'innodb' : '' ), false ) as $statement )
            {
                $statement = trim( $statement );
                if ( !preg_match( '/^(BEGIN\b|CREATE OR REPLACE TRIGGER\b)/i', $statement ) )
                    $statement = rtrim( $statement, ';' );
                if ( $statement !== '' )
                    $out[] = $statement;
            }
        }
        return $out;
    }

    /** @return string the engine of a connection: mysql, postgresql, sqlite, oracle or the driver's name */
    public static function engineOf( eZDBInterface $db )
    {
        $name = strtolower( (string)$db->databaseName() );
        if ( $name === 'postgresql' || $name === 'pgsql' )
            return 'postgresql';
        if ( strpos( $name, 'sqlite' ) === 0 )
            return 'sqlite';
        return $name;
    }

    /** @return string[] the exp_sso tables that exist */
    public static function existingTables( $db = null )
    {
        $db = $db ?: eZDB::instance();
        switch ( self::engineOf( $db ) )
        {
            case 'sqlite':
                $sql = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'expsso%'";
                break;
            case 'mysql':
                $sql = "SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'expsso%'";
                break;
            case 'postgresql':
                $sql = "SELECT relname AS name FROM pg_class WHERE relkind = 'r' AND relname LIKE 'expsso%'";
                break;
            case 'oracle':
                $sql = "SELECT LOWER(table_name) AS name FROM user_tables WHERE table_name LIKE 'EXPSSO%'";
                break;
            default:
                return array_values( array_intersect( self::tables(), array_map( 'strtolower', array_keys( $db->eZTableList() ) ) ) );
        }
        $names = array();
        foreach ( (array)$db->arrayQuery( $sql ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $names[] = isset( $row['name'] ) ? $row['name'] : reset( $row );
        }
        return array_values( array_intersect( self::tables(), array_map( 'strtolower', $names ) ) );
    }

    /** @return string[] */
    public static function missingTables( $db = null )
    {
        return array_values( array_diff( self::tables(), self::existingTables( $db ) ) );
    }

    /** @return bool whether every table exists */
    public static function installed()
    {
        static $installed = null;
        if ( $installed === null )
            $installed = !self::missingTables();
        return $installed;
    }

    /**
     * Creates the missing tables (idempotent).
     *
     * @return array( string[] created, string[] errors )
     */
    public static function ensure( $db = null )
    {
        $db = $db ?: eZDB::instance();
        $missing = self::missingTables( $db );
        if ( !$missing )
            return array( array(), array() );
        $engine = self::engineOf( $db );
        $statements = self::sqlStatements( $engine, $missing );
        if ( !$statements )
            return array( array(), array( "no schema handler for the engine $engine: create the tables from sql/<engine>/schema.sql" ) );
        $errors = array();
        foreach ( $statements as $statement )
        {
            if ( $db->query( $statement ) === false )
                $errors[] = $engine . ': ' . substr( $statement, 0, 100 );
        }
        $remaining = self::missingTables( $db );
        return array( array_values( array_diff( $missing, $remaining ) ), $errors );
    }
}
