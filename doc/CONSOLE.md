# Console commands

[Documentation index](README.md) | [Project README](../README.md)

All commands of exp_sso run from the root of the installation, through the kernel's console or directly:

```bash
./console ext:exp_sso:<command> [arguments] [options]
php extension/exp_sso/bin/php/<command>.php [arguments] [options]
```

They use the settings of the default siteaccess; add the kernel's `--siteaccess=<name>` option to use another (for
example on an installation where only one siteaccess is the login site). Every command prints `PASS` or `FAIL` lines
for its result and exits with `0` on success and `1` on failure, so it can be used in scripts and monitoring.

Except for `schema`, `key` and `session-check`, a command first checks that the tables of exp_sso exist and stops with
`FAIL the tables of exp_sso are missing in this database` when they do not.

No command ever prints a key value.

## schema

The seven `expsso_*` tables.

| Invocation | What it does |
|---|---|
| `schema` or `schema --check` | `PASS` when every table exists with 64-bit time columns, else `FAIL missing: <tables>` or `FAIL 32-bit time columns: ...` |
| `schema --install` | creates the missing tables with the kernel's schema handler of the database, widens 32-bit time columns (as `--upgrade`), then checks; safe to run any number of times |
| `schema --upgrade` | widens the time columns of tables created by 1.0.0 to 64 bits (MySQL, PostgreSQL; SQLite and Oracle need no change), then checks; changes only what is still 32-bit |
| `schema --print=<engine>` | prints the SQL for `mysql`, `postgresql`, `sqlite` or `oracle` without running it |
| `schema --write-files` | for maintainers: rewrites `share/db_schema.dba` and `sql/<engine>/schema.sql` from the definition in `expSsoSchema` (engines whose schema handler the installation lacks are skipped) |

## key

| Invocation | What it does |
|---|---|
| `key` or `key list` | every key id listed in `[KeySettings]`, `ok` or `MISSING` (cannot be read, or shorter than 32 bytes), and which one is `(current)` |
| `key check` | as `list`, then `PASS` only when every listed key can be read and `CurrentKey` is set and listed |
| `key generate --kid=<kid> --file=<path>` | writes 32 random bytes as 64 hex characters to a **new** file with mode 0600 (an existing file is never overwritten) and prints the line to add to `[KeySettings]` |
| `key generate --kid=<kid> --secret=<name>` | stores a new key in the kernel's secret store (`expSecrets`, Exponential 6.0.15 or later) under a **new** name; fails on an older kernel or when the name exists |

A key id is 1 to 32 characters of `A-Z a-z 0-9 _ . -`. The secret store cannot show a stored value, so a key that
several sites share is best generated with `--file`, copied over ssh, and then imported into each site's secret store
by hand (or referenced as a file).

## hive

On the **login site** (the sender). Hives are stored in the table `expsso_hive`, not in an INI file.

| Invocation | What it does |
|---|---|
| `hive` or `hive list` | every hive: host, enabled or disabled, key id, events waiting / sent / given up, time of the last success, the last error, the URL |
| `hive add <host> --url=<url> [--kid=<kid>]` | registers a hive (the host as the member sees itself, the full URL of its `/expsso/hive` view, the key id; default `CurrentKey`). The key must be configured here; the URL must be https unless `RequireHttps=disabled`. Adding a host that exists **updates** its URL and key and enables it: this is how a hive's key is rotated |
| `hive remove <host>` | removes the hive **and its queued events** |
| `hive enable <host>` / `hive disable <host>` | a disabled hive gets no new events and nothing is delivered to it; its queue stays |
| `hive test <host>` | sends a signed `hive.ping` and expects `{"ok":true}`; checks URL, firewall, sender list, key and clocks in one go |
| `hive push <login or remote id>` | queues the user's current state for every enabled hive, even when it did not change |
| `hive push all` | runs the reconcile sweep: queues every user whose state differs from what was last sent |
| `hive deliver [--hive=<host>] [--limit=<n>]` | delivers due events now (default at most 500) and prints each attempt; `FAIL` when an event was given up |
| `hive retry [--hive=<host>]` | puts given-up events back into the queue with their attempts reset |

`push` needs `[HiveSenderSettings] Enabled=enabled`.

## session-check

For mode A (shared session). Compares the `site.ini [Session]` settings of one or more siteaccesses and the database
they use:

```bash
./console ext:exp_sso:session-check --list=site,forum,login
```

Without `--list` it checks the current siteaccess. It reports `FAIL` when `SessionNameHandler` is not `custom`, when
`SessionNamePerSiteAccess` is not `disabled`, when `CookieDomain` does not start with a dot, when `CookieSecure` is
`false`, when `CookieHttponly` is `false`, and, for several siteaccesses, when they differ in `Handler`,
`SessionNamePrefix`, `CookieDomain` or database. On Exponential 6.0.15 or later it also prints the **site secret
fingerprint**: separate installations that share a session must show the same one. Run it on every installation and
compare.

## token

For tests and diagnosis on the login site.

| Invocation | What it does |
|---|---|
| `token issue --aud=<member host> --login=<login> [--return=<path>]` | prints the accept URL with a fresh sign-in token for that user (valid for `TokenTTL` seconds, single use) |
| `token issue --aud=<member host> --typ=anon [--return=<path>]` | the same with an "anonymous" token (the answer of a silent check for a visitor who is not signed in) |
| `token issue --aud=<member host> --typ=logout` | the first URL of a sign-out chain starting at that member |
| `token inspect <token>` | verifies the signature with the keys configured here and prints the claims and how long the token is still valid; `FAIL refused: <reason>` otherwise |

A token printed by `token issue` signs the user in for whoever opens it: treat it like a password for its short life.

## cron

Runs once what the cron part `expsso` does and prints a one-line summary: on a login site with hives, the reconcile
sweep (when `Reconcile=enabled`) and one delivery batch (`BatchSize`); everywhere, the clean-up of old nonces, rate
counters, received event ids and delivered events. The scheduled form is `php runcronjobs.php -q expsso`
([INSTALL.md](INSTALL.md#5-the-cron-part)).
