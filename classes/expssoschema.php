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
    /**
     * The columns that hold a point in time (unix seconds). They are 64-bit (bigint) since 1.0.1: a signed 32-bit
     * column ends at 2038-01-19 03:14:07 UTC, and a token or sign-out epoch after it cannot be stored. Tables created
     * by 1.0.0 are widened by ./console ext:exp_sso:schema --upgrade or sql/<engine>/upgrade-1.0.1.sql.
     */
    const TIME_COLUMNS = array(
        'expsso_nonce' => array( 'expires', 'used' ),
        'expsso_rate' => array( 'window_start' ),
        'expsso_logout' => array( 'epoch' ),
        'expsso_hive' => array( 'created', 'last_ok' ),
        'expsso_outbox' => array( 'created', 'next_try', 'sent' ),
        'expsso_inbox' => array( 'received' ),
        'expsso_userstate' => array( 'updated' ),
    );

    /** @return array generic schema (without _info) */
    public static function definition()
    {
        $int = array( 'length' => 11, 'type' => 'int', 'not_null' => '1', 'default' => 0 );
        // a point in time (unix seconds): 64 bits, so that it holds dates after 2038-01-19 (see TIME_COLUMNS)
        $time = array( 'length' => 20, 'type' => 'bigint', 'not_null' => '1', 'default' => 0 );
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
                    'expires' => $time,
                    'jti' => $varchar( 64 ),
                    'kind' => $varchar( 16 ),
                    'used' => $time,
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
                    'window_start' => $time,
                ),
                'indexes' => array(
                    'PRIMARY' => $primary( 'bucket' ),
                ),
            ),
            // the last sign-out everywhere per user (member side): sessions signed in by SSO before it end
            'expsso_logout' => array(
                'name' => 'expsso_logout',
                'fields' => array(
                    'epoch' => $time,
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
                    'created' => $time,
                    'enabled' => $int,
                    'host' => $varchar( 255 ),
                    'id' => $auto,
                    'kid' => $varchar( 32 ),
                    'last_error' => $varchar( 255 ),
                    'last_ok' => $time,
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
                    'created' => $time,
                    'event' => $varchar( 32 ),
                    'event_id' => $varchar( 64 ),
                    'hive_id' => $int,
                    'id' => $auto,
                    'last_error' => $varchar( 255 ),
                    'next_try' => $time,
                    'payload' => $text,
                    'sent' => $time,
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
                    'received' => $time,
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
                    'updated' => $time,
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
                    $out[] = self::timeColumnTypes( $engine, $table, $statement );
            }
        }
        return $out;
    }

    /**
     * The 64-bit type of the time columns in a CREATE TABLE statement where the kernel's handler writes another name:
     * Oracle NUMBER(19) (the handler turns bigint into INTEGER, which is NUMBER(38)), SQLite INTEGER (bigint(20) has
     * the same integer affinity; INTEGER is SQLite's own name for it).
     */
    protected static function timeColumnTypes( $engine, $table, $statement )
    {
        if ( !isset( self::TIME_COLUMNS[$table] ) || !preg_match( '/^CREATE TABLE\b/i', $statement ) )
            return $statement;
        foreach ( self::TIME_COLUMNS[$table] as $column )
        {
            if ( $engine === 'oracle' )
                $statement = preg_replace( '/^(\s*' . $column . ') INTEGER\b/m', '$1 NUMBER(19)', $statement );
            else if ( $engine === 'sqlite' )
                $statement = preg_replace( '/^(\s*' . $column . ') bigint\(20\)/m', '$1 INTEGER', $statement );
        }
        return $statement;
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
     * The statements that widen the time columns of tables created before 1.0.1 to 64 bits. Empty for SQLite (an
     * INTEGER column stores up to 64 bits whatever width it was declared with) and Oracle (INTEGER is NUMBER(38)):
     * their 1.0.0 tables hold dates after 2038 as they are.
     *
     * @return string[]
     */
    public static function upgradeStatements( $engine, array $tables = array() )
    {
        $out = array();
        foreach ( self::TIME_COLUMNS as $table => $columns )
        {
            if ( $tables && !in_array( $table, $tables, true ) )
                continue;
            $parts = array();
            foreach ( $columns as $column )
            {
                if ( $engine === 'mysql' )
                    $parts[] = "MODIFY $column bigint(20) NOT NULL DEFAULT '0'";
                else if ( $engine === 'postgresql' )
                    $parts[] = "ALTER COLUMN $column TYPE bigint";
            }
            if ( $parts )
                $out[] = "ALTER TABLE $table " . implode( ', ', $parts );
        }
        return $out;
    }

    /** @return string[] "table.column" of the time columns that hold less than 64 bits in this database */
    public static function narrowTimeColumns( $db = null )
    {
        $db = $db ?: eZDB::instance();
        switch ( self::engineOf( $db ) )
        {
            case 'mysql':
                $sql = "SELECT table_name AS t, column_name AS c, data_type AS d FROM information_schema.columns"
                     . " WHERE table_schema = DATABASE() AND table_name LIKE 'expsso%'";
                $wide = function ( $row ) { return strtolower( $row['d'] ) === 'bigint'; };
                break;
            case 'postgresql':
                // the catalogue itself (pg_class, pg_attribute): never answered from the kernel's query cache, so the
                // check after an ALTER TABLE sees the new type
                $sql = "SELECT c.relname AS t, a.attname AS c, format_type( a.atttypid, a.atttypmod ) AS d"
                     . " FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid"
                     . " WHERE c.relkind = 'r' AND c.relname LIKE 'expsso%' AND a.attnum > 0 AND NOT a.attisdropped"
                     . " AND pg_table_is_visible( c.oid )";
                $wide = function ( $row ) { return strtolower( $row['d'] ) === 'bigint'; };
                break;
            case 'oracle':
                $sql = "SELECT LOWER(table_name) AS t, LOWER(column_name) AS c, data_precision AS d FROM user_tab_columns"
                     . " WHERE table_name LIKE 'EXPSSO%'";
                $wide = function ( $row ) { return $row['d'] === null || $row['d'] === '' || (int)$row['d'] >= 19; };
                break;
            default:
                // SQLite and the rest: an integer column stores 64 bits
                return array();
        }
        $found = array();
        foreach ( (array)$db->arrayQuery( $sql ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $found[strtolower( $row['t'] ) . '.' . strtolower( $row['c'] )] = $wide( $row );
        }
        $narrow = array();
        foreach ( self::TIME_COLUMNS as $table => $columns )
        {
            foreach ( $columns as $column )
            {
                if ( isset( $found["$table.$column"] ) && !$found["$table.$column"] )
                    $narrow[] = "$table.$column";
            }
        }
        return $narrow;
    }

    /**
     * Widens the time columns of tables created before 1.0.1 to 64 bits (idempotent: a table whose columns are
     * already 64-bit is left alone).
     *
     * @return array( string[] widened "table.column", string[] errors )
     */
    public static function upgrade( $db = null )
    {
        $db = $db ?: eZDB::instance();
        $narrow = self::narrowTimeColumns( $db );
        if ( !$narrow )
            return array( array(), array() );
        $tables = array_values( array_unique( array_map( function ( $name ) { return strtok( $name, '.' ); }, $narrow ) ) );
        $engine = self::engineOf( $db );
        $statements = self::upgradeStatements( $engine, $tables );
        if ( !$statements )
            return array( array(), array( "$engine: no upgrade statements for this engine: see sql/<engine>/upgrade-1.0.1.sql" ) );
        $errors = array();
        foreach ( $statements as $statement )
        {
            if ( $db->query( $statement ) === false )
                $errors[] = $engine . ': ' . substr( $statement, 0, 100 );
        }
        $remaining = self::narrowTimeColumns( $db );
        return array( array_values( array_diff( $narrow, $remaining ) ), $errors );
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
