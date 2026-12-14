<?php
/**
 * The console commands of exp_sso (./console ext:exp_sso:<name>, or php extension/exp_sso/bin/php/<name>.php):
 *
 *   schema         --check | --install | --upgrade | --print=<engine> | --write-files
 *   key            list | generate --kid=<kid> (--file=<path> | --secret=<name>) | check
 *   hive           list | add <host> --url=<url> --kid=<kid> | remove <host> | enable <host> | disable <host>
 *                  | test <host> | push <login|remote id|all> | deliver [--hive=<host>] | retry [--hive=<host>]
 *   session-check  the [Session] settings of the siteaccesses given with --list=a,b,c (mode A, shared session)
 *   token          issue --aud=<member host> --login=<login> [--typ=login|anon|logout] | inspect <token>
 *   cron           what the cron part does, once, with a report
 *
 * No command prints a key; key generate writes it to a 0600 file or to the kernel's secret store.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_sso
 */

class expSsoCommand
{
    const COMMANDS = array(
        'schema' => array( 'The tables of exp_sso: --check, --install (idempotent), --upgrade (64-bit time columns of 1.0.0 tables), --print=<engine>, --write-files.', '[check][install][upgrade][print:][write-files]' ),
        'key' => array( 'Keys: list | check | generate --kid=<kid> (--file=<path> | --secret=<name>).', '[kid:][file:][secret:]' ),
        'hive' => array( 'Hives: list | add <host> --url=<url> --kid=<kid> | remove|enable|disable|test <host> | push <login|remote id|all> | deliver | retry.', '[url:][kid:][hive:][limit:]' ),
        'session-check' => array( 'Mode A: compares the [Session] settings of the siteaccesses --list=a,b,c (default: the current one).', '[list:]' ),
        'token' => array( 'Tests: issue --aud=<host> --login=<login> [--typ=login|anon|logout] | inspect <token>.', '[aud:][login:][typ:][return:]' ),
        'cron' => array( 'Runs the work of the cron part "expsso" once and reports it.', '' ),
    );

    /** @var eZCLI */
    protected $cli;
    /** @var eZScript */
    protected $script;
    protected $options = array();
    protected $args = array();

    public static function main( $name )
    {
        $command = new self();
        exit( $command->start( $name ) );
    }

    /** @return int exit code */
    public function start( $name )
    {
        if ( !isset( self::COMMANDS[$name] ) )
        {
            fwrite( STDERR, "FAIL unknown command $name\n" );
            return 1;
        }
        list( $description, $spec ) = self::COMMANDS[$name];
        $this->cli = eZCLI::instance();
        $this->script = eZScript::instance( array( 'description' => "exp_sso: $description\n", 'use-session' => false,
                                                   'use-modules' => true, 'use-extensions' => true ) );
        $this->script->startup();
        $this->options = $this->script->getOptions( $spec, '', array() );
        $this->script->initialize();
        $this->args = isset( $this->options['arguments'] ) ? array_values( $this->options['arguments'] ) : array();
        if ( PHP_INT_SIZE < 8 )
        {
            // times after 2038-01-19 do not fit a 32-bit integer: tokens, rate windows and sign-out epochs would break
            $this->cli->error( 'FAIL exp_sso needs a 64-bit PHP (PHP_INT_SIZE is ' . PHP_INT_SIZE . ')' );
            $this->script->shutdown( 1 );
            return 1;
        }
        if ( $name !== 'schema' && $name !== 'session-check' && $name !== 'key' && !expSsoSchema::installed() )
        {
            $this->cli->error( 'FAIL the tables of exp_sso are missing in this database: run ./console ext:exp_sso:schema --install' );
            $this->script->shutdown( 1 );
            return 1;
        }
        $method = 'cmd' . str_replace( ' ', '', ucwords( str_replace( '-', ' ', $name ) ) );
        $code = $this->$method();
        $this->script->shutdown( $code );
        return $code;
    }

    protected function opt( $name, $default = '' )
    {
        return isset( $this->options[$name] ) && $this->options[$name] !== null && $this->options[$name] !== false ? $this->options[$name] : $default;
    }

    protected function out( $line )
    {
        $this->cli->output( $line );
    }

    protected function fail( $line )
    {
        $this->cli->error( 'FAIL ' . $line );
        return 1;
    }

    // ------------------------------------------------------------------ schema

    protected function cmdSchema()
    {
        if ( $this->opt( 'print' ) )
        {
            foreach ( expSsoSchema::sqlStatements( $this->opt( 'print' ) ) as $statement )
                $this->out( $statement . ';' );
            return 0;
        }
        if ( $this->opt( 'write-files' ) )
        {
            $dir = dirname( __DIR__ );
            file_put_contents( $dir . '/share/db_schema.dba', expSsoSchema::dbaText() );
            $this->out( 'wrote share/db_schema.dba' );
            foreach ( array( 'mysql', 'postgresql', 'sqlite', 'oracle' ) as $engine )
            {
                $statements = expSsoSchema::sqlStatements( $engine );
                if ( !$statements )
                {
                    $this->out( "skipped $engine: no schema handler in this installation" );
                    continue;
                }
                $text = "-- exp_sso: the tables " . implode( ', ', expSsoSchema::tables() ) . " ($engine).\n"
                      . "-- Generated from expSsoSchema::definition() by ./console ext:exp_sso:schema --write-files with the\n"
                      . "-- kernel's schema handler; ./console ext:exp_sso:schema --install creates the same tables.\n\n";
                foreach ( $statements as $statement )
                    $text .= $statement . ( preg_match( '/END;$/', $statement ) ? "\n/\n" : ";\n" ) . "\n";
                @mkdir( $dir . "/sql/$engine", 0755, true );
                file_put_contents( $dir . "/sql/$engine/schema.sql", $text );
                $this->out( "wrote sql/$engine/schema.sql" );
            }
            return 0;
        }
        $missing = expSsoSchema::missingTables();
        if ( $this->opt( 'install' ) )
        {
            list( $created, $errors ) = expSsoSchema::ensure();
            foreach ( $created as $table )
                $this->out( "created $table" );
            foreach ( $errors as $error )
                $this->cli->error( "error $error" );
            $missing = expSsoSchema::missingTables();
        }
        if ( $this->opt( 'install' ) || $this->opt( 'upgrade' ) )
        {
            list( $widened, $errors ) = expSsoSchema::upgrade();
            foreach ( $widened as $column )
                $this->out( "widened $column to 64 bits" );
            foreach ( $errors as $error )
                $this->cli->error( "error $error" );
        }
        if ( $missing )
        {
            $this->out( 'FAIL missing: ' . implode( ', ', $missing ) );
            return 1;
        }
        $narrow = expSsoSchema::narrowTimeColumns();
        if ( $narrow )
        {
            $this->out( 'FAIL 32-bit time columns (a 1.0.0 table; dates after 2038-01-19 do not fit): ' . implode( ', ', $narrow ) );
            $this->out( '  run ./console ext:exp_sso:schema --upgrade' );
            return 1;
        }
        $this->out( 'PASS every table of exp_sso exists with 64-bit time columns: ' . implode( ', ', expSsoSchema::tables() ) );
        return 0;
    }

    // ------------------------------------------------------------------ keys

    protected function cmdKey()
    {
        $action = isset( $this->args[0] ) ? $this->args[0] : 'list';
        if ( $action === 'generate' )
        {
            $kid = (string)$this->opt( 'kid' );
            if ( !expSsoToken::validKid( $kid ) )
                return $this->fail( '--kid=<kid> is required: 1-32 of A-Z a-z 0-9 _ . -' );
            $key = expSsoToken::newKey();
            if ( $this->opt( 'secret' ) )
            {
                if ( !class_exists( 'expSecrets' ) )
                    return $this->fail( 'this kernel has no secret store (expSecrets, 6.0.15): use --file' );
                $name = (string)$this->opt( 'secret' );
                if ( expSecrets::has( $name ) )
                    return $this->fail( "the secret $name exists already; choose another name" );
                expSecrets::set( $name, $key, 'exp_sso', "exp_sso key $kid" );
                $this->out( "stored the key $kid in the secret store as $name" );
                $this->out( "add to settings/override/exp_sso.ini.append.php:  [KeySettings] Secret[$kid]=$name" );
                $this->out( 'the other sites need the same value: Setup > Secrets cannot show it; generate it with --file, copy the file, and import it there' );
                return 0;
            }
            $file = (string)$this->opt( 'file' );
            if ( $file === '' )
                return $this->fail( '--file=<path> or --secret=<name> is required' );
            if ( file_exists( $file ) )
                return $this->fail( "$file exists already; never overwritten" );
            $old = umask( 0077 );
            $ok = file_put_contents( $file, $key . "\n" ) !== false;
            umask( $old );
            if ( !$ok )
                return $this->fail( "cannot write $file" );
            chmod( $file, 0600 );
            $this->out( "wrote the key $kid to $file (0600)" );
            $this->out( "add to settings/override/exp_sso.ini.append.php:  [KeySettings] KeyFile[$kid]=$file" );
            $this->out( 'copy the file to every site that shares this key (scp, never e-mail or git), mode 0600, owned by the web server user' );
            return 0;
        }
        $kids = expSsoKeys::kids();
        $current = expSsoKeys::currentKid();
        if ( !$kids )
            $this->out( 'no keys listed in [KeySettings]' );
        $bad = 0;
        foreach ( $kids as $kid )
        {
            $key = expSsoKeys::get( $kid );
            if ( $key === null )
                ++$bad;
            $this->out( sprintf( '%-20s %-8s %s', $kid, $key === null ? 'MISSING' : 'ok', $kid === $current ? '(current)' : '' ) );
        }
        if ( $current !== '' && !in_array( $current, $kids, true ) )
        {
            $this->out( "FAIL CurrentKey=$current is not listed in Secret[] or KeyFile[]" );
            return 1;
        }
        if ( $action === 'check' )
        {
            if ( $bad || $current === '' )
            {
                $this->out( 'FAIL ' . ( $current === '' ? 'no CurrentKey' : "$bad key(s) cannot be read" ) );
                return 1;
            }
            $this->out( 'PASS every listed key can be read' );
        }
        return 0;
    }

    // ------------------------------------------------------------------ hives

    protected function cmdHive()
    {
        $action = isset( $this->args[0] ) ? $this->args[0] : 'list';
        $target = isset( $this->args[1] ) ? $this->args[1] : '';
        switch ( $action )
        {
            case 'add':
                $url = (string)$this->opt( 'url' );
                $kid = (string)$this->opt( 'kid' );
                if ( $target === '' || $url === '' )
                    return $this->fail( 'hive add <host> --url=https://<host>/expsso/hive --kid=<kid>' );
                if ( $kid === '' )
                    $kid = expSsoKeys::currentKid();
                if ( !expSsoToken::validKid( $kid ) || expSsoKeys::get( $kid ) === null )
                    return $this->fail( "the key $kid is not configured here" );
                $parts = parse_url( $url );
                if ( !is_array( $parts ) || !isset( $parts['scheme'], $parts['host'] ) || expSsoHosts::checkedBase( $parts['scheme'] . '://' . $parts['host'] ) === null )
                    return $this->fail( 'the URL must be https (http only with [SecuritySettings] RequireHttps=disabled)' );
                if ( !expSsoStore::addHive( $target, $url, $kid ) )
                    return $this->fail( 'could not store the hive' );
                $this->out( "PASS hive $target -> $url (key $kid)" );
                return 0;
            case 'remove':
            case 'enable':
            case 'disable':
            case 'test':
                $hive = expSsoStore::hive( $target );
                if ( !$hive )
                    return $this->fail( "no hive $target" );
                if ( $action === 'remove' )
                    expSsoStore::removeHive( (int)$hive['id'] );
                elseif ( $action === 'test' )
                    return $this->testHive( $hive );
                else
                    expSsoStore::setHiveEnabled( (int)$hive['id'], $action === 'enable' );
                $this->out( "PASS hive $target: $action" );
                return 0;
            case 'push':
                return $this->push( $target );
            case 'deliver':
                $hiveID = 0;
                if ( $this->opt( 'hive' ) )
                {
                    $hive = expSsoStore::hive( $this->opt( 'hive' ) );
                    if ( !$hive )
                        return $this->fail( 'no hive ' . $this->opt( 'hive' ) );
                    $hiveID = (int)$hive['id'];
                }
                $cli = $this->cli;
                list( $sent, $retried, $failed ) = expSsoHive::deliver( (int)$this->opt( 'limit', 500 ), $hiveID, function ( $line ) use ( $cli )
                {
                    $cli->output( $line );
                } );
                $this->out( ( $failed ? 'FAIL' : 'PASS' ) . " sent $sent, waiting for a retry $retried, given up $failed" );
                return $failed ? 1 : 0;
            case 'retry':
                $hiveID = 0;
                if ( $this->opt( 'hive' ) )
                {
                    $hive = expSsoStore::hive( $this->opt( 'hive' ) );
                    $hiveID = $hive ? (int)$hive['id'] : -1;
                }
                $this->out( 'requeued ' . expSsoStore::requeueFailed( max( 0, $hiveID ) ) . ' event(s)' );
                return 0;
            default:
                foreach ( expSsoStore::hives() as $hive )
                {
                    $counts = expSsoStore::outboxCounts( (int)$hive['id'] );
                    $this->out( sprintf( '%-30s %-8s key %-12s waiting %d sent %d failed %d  last ok %s%s', $hive['host'],
                                         $hive['enabled'] ? 'enabled' : 'disabled', $hive['kid'], $counts['waiting'], $counts['sent'], $counts['failed'],
                                         $hive['last_ok'] ? date( 'Y-m-d H:i:s', (int)$hive['last_ok'] ) : 'never',
                                         $hive['last_error'] !== '' ? '  last error: ' . $hive['last_error'] : '' ) );
                    $this->out( '  ' . $hive['url'] );
                }
                return 0;
        }
    }

    protected function testHive( array $hive )
    {
        $key = expSsoKeys::get( (string)$hive['kid'] );
        if ( $key === null )
            return $this->fail( "the key {$hive['kid']} is not configured here" );
        $body = json_encode( array( 'event' => 'hive.ping', 'id' => 'ping-' . expSsoToken::nonce(), 'profile' => array() ) );
        list( $status, $answer, $error ) = expSsoHttp::send( 'POST', (string)$hive['url'], $body, (string)$hive['kid'], $key, 10 );
        $data = json_decode( $answer, true );
        if ( $status === 200 && is_array( $data ) && !empty( $data['ok'] ) )
        {
            $this->out( "PASS {$hive['host']} answered the signed ping" );
            return 0;
        }
        return $this->fail( "{$hive['host']}: HTTP $status " . ( is_array( $data ) && isset( $data['error'] ) ? $data['error'] : $error ) );
    }

    protected function push( $target )
    {
        if ( !expSsoConfig::enabled( 'HiveSenderSettings' ) )
            return $this->fail( '[HiveSenderSettings] Enabled=disabled' );
        if ( $target === 'all' )
        {
            $this->out( 'queued ' . expSsoHive::reconcile() . ' user(s) whose state changed' );
            return 0;
        }
        $user = eZUser::fetchByName( $target );
        if ( !$user )
            $user = expSsoUser::fetchByRemoteID( $target );
        if ( !$user )
            return $this->fail( "no user $target" );
        $this->out( 'queued ' . expSsoHive::queueUser( $user, true ) . ' event(s) for ' . $user->attribute( 'login' ) );
        return 0;
    }

    // ------------------------------------------------------------------ mode A

    protected function cmdSessionCheck()
    {
        $list = array_filter( array_map( 'trim', explode( ',', (string)$this->opt( 'list' ) ) ) );
        if ( !$list )
            $list = array( isset( $GLOBALS['eZCurrentAccess']['name'] ) ? $GLOBALS['eZCurrentAccess']['name'] : '' );
        $names = array( 'Handler', 'SessionNameHandler', 'SessionNamePrefix', 'SessionNamePerSiteAccess', 'CookieDomain', 'CookiePath',
                        'CookieSecure', 'CookieHttponly', 'CookieSameSite', 'SessionTimeout' );
        $rows = array();
        foreach ( $list as $siteaccess )
        {
            $ini = $siteaccess !== '' ? eZSiteAccess::getIni( $siteaccess, 'site.ini' ) : eZINI::instance();
            if ( !$ini instanceof eZINI )
                return $this->fail( "no siteaccess $siteaccess" );
            foreach ( $names as $name )
                $rows[$siteaccess][$name] = $ini->hasVariable( 'Session', $name ) ? (string)$ini->variable( 'Session', $name ) : '(php default)';
            $db = $ini->variable( 'DatabaseSettings', 'Server' ) . '/' . $ini->variable( 'DatabaseSettings', 'Database' );
            $rows[$siteaccess]['database'] = $db;
        }
        $problems = array();
        foreach ( $rows as $siteaccess => $row )
        {
            $this->out( "[$siteaccess]" );
            foreach ( $row as $name => $value )
                $this->out( sprintf( '  %-26s %s', $name, $name === 'database' ? $value : $value ) );
            if ( $row['SessionNameHandler'] !== 'custom' )
                $problems[] = "$siteaccess: SessionNameHandler=custom is needed for one cookie name (with SessionNamePerSiteAccess=disabled)";
            elseif ( $row['SessionNamePerSiteAccess'] !== 'disabled' )
                $problems[] = "$siteaccess: SessionNamePerSiteAccess=disabled is needed, else each siteaccess has a cookie name of its own";
            if ( $row['CookieDomain'] === '(php default)' || $row['CookieDomain'] === '' || $row['CookieDomain'][0] !== '.' )
                $problems[] = "$siteaccess: CookieDomain=.<parent domain> (with the dot) is needed to share the cookie";
            if ( !in_array( strtolower( $row['CookieSecure'] ), array( 'true', 'auto', '(php default)' ), true ) )
                $problems[] = "$siteaccess: CookieSecure=false sends the session cookie over http";
            if ( strtolower( $row['CookieHttponly'] ) === 'false' )
                $problems[] = "$siteaccess: CookieHttponly=false lets scripts read the session cookie";
        }
        // Exponential 6.0.15 stamps every sign-in with a keyed hash of the password (expPasswordPolicy); a site whose
        // site secret differs reads the stamp as "the password changed" and ends the shared session
        if ( class_exists( 'expMailSecret' ) && class_exists( 'expPasswordPolicy' ) && expPasswordPolicy::stampCheckEnabled() )
        {
            try
            {
                $fingerprint = substr( hash( 'sha256', expMailSecret::derive( 'exp-sso-session-check' ) ), 0, 16 );
                $this->out( "site secret fingerprint: $fingerprint" );
                $this->out( '  every installation that shares the session must show the same fingerprint (mailpreferences.ini [SecretSettings] TokenSecret)' );
            }
            catch ( Throwable $e )
            {
                $problems[] = 'no site secret (mailpreferences.ini [SecretSettings] TokenSecret): ' . $e->getMessage();
            }
        }
        if ( count( $rows ) > 1 )
        {
            foreach ( array( 'Handler', 'SessionNamePrefix', 'CookieDomain', 'database' ) as $name )
            {
                $values = array_unique( array_column( $rows, $name ) );
                if ( count( $values ) > 1 )
                    $problems[] = "the siteaccesses differ in $name (" . implode( ' / ', $values ) . '): they cannot share sessions';
            }
        }
        if ( $problems )
        {
            foreach ( $problems as $problem )
                $this->out( 'FAIL ' . $problem );
            return 1;
        }
        $this->out( 'PASS the siteaccesses share one session cookie and store' );
        return 0;
    }

    // ------------------------------------------------------------------ tests

    protected function cmdToken()
    {
        $action = isset( $this->args[0] ) ? $this->args[0] : '';
        if ( $action === 'inspect' )
        {
            $token = isset( $this->args[1] ) ? $this->args[1] : '';
            $claims = expSsoToken::decode( $token, function ( $kid )
            {
                return expSsoKeys::get( $kid );
            }, $error );
            if ( $claims === false )
                return $this->fail( "refused: $error" );
            foreach ( $claims as $name => $value )
                $this->out( sprintf( '  %-6s %s', $name, is_scalar( $value ) ? (string)$value : json_encode( $value ) ) );
            $now = time();
            $this->out( 'signature ok; ' . ( $claims['exp'] < $now ? 'expired ' . ( $now - $claims['exp'] ) . ' s ago' : 'valid for ' . ( $claims['exp'] - $now ) . ' s' ) );
            return 0;
        }
        if ( $action !== 'issue' )
            return $this->fail( 'token issue --aud=<member host> --login=<login> | token inspect <token>' );
        if ( !expSsoConfig::enabled( 'IssuerSettings' ) )
            return $this->fail( '[IssuerSettings] Enabled=disabled' );
        $typ = (string)$this->opt( 'typ', 'login' );
        $user = null;
        if ( $typ === 'login' )
        {
            $user = eZUser::fetchByName( (string)$this->opt( 'login' ) );
            if ( !$user )
                return $this->fail( 'no user ' . $this->opt( 'login' ) );
        }
        if ( $typ === 'logout' )
        {
            $url = expSsoService::logoutChainURL( max( 0, array_search( expSsoToken::normaliseHost( (string)$this->opt( 'aud' ) ), expSsoHosts::members(), true ) ), '/' );
        }
        else
        {
            $url = expSsoService::acceptURL( (string)$this->opt( 'aud' ), $typ, $user, (string)$this->opt( 'return', '/' ) );
        }
        if ( $url === null )
            return $this->fail( 'not a member host: ' . $this->opt( 'aud' ) );
        $this->out( $url );
        return 0;
    }

    protected function cmdCron()
    {
        $cli = $this->cli;
        $this->out( expSsoCron::run( function ( $line ) use ( $cli )
        {
            $cli->output( $line );
        } ) );
        return 0;
    }
}
