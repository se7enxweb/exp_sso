# Installing exp_sso

[Documentation index](README.md) | [Project README](../README.md)

Install the extension on **every** installation of the group: the login site and each member site. A site that only
uses mode A (shared session) does not need it, but its `session-check` command is the easiest way to verify the
settings.

## Before you start

| Requirement | Notes |
|---|---|
| Exponential 6.x | 6.0.15 or later recommended (secret store, audit trail, session tracker); see [COMPATIBILITY.md](COMPATIBILITY.md) |
| PHP 7.4 or later, 64-bit | with the `json` and `curl` extensions |
| A database the kernel supports | MySQL/MariaDB, PostgreSQL, SQLite, Oracle; all servers of one site on the same database |
| https on every site | `RequireHttps=enabled` is the default |
| Synchronized clocks | NTP or chrony on every server; see [LONG-TERM.md](LONG-TERM.md#clocks-and-clock-skew) |
| Network paths between servers | only for hives and profile pulls: the login site's server reaches each hive's `/expsso/hive`, each pulling member reaches the login site's `/expsso/profile` |
| A cron runner | a systemd timer or cron for `runcronjobs.php -q expsso` |

Decide the mode first ([MODES.md](MODES.md)): which installation is the login site, which are members, and how
accounts reach the members.

## 1. Get the code

With Composer (recommended: `xne` and `exp:upgrade` can then update it like every other package):

```bash
cd /path/to/installation
composer require se7enxweb/exp_sso
```

The installer plugin (`se7enxweb/exponential-legacy-installer`) places it in `extension/exp_sso`.

By hand: download a release from <https://github.com/se7enxweb/exp_sso/releases>, unpack it to
`extension/exp_sso`.

## 2. Activate it

```ini
; settings/override/site.ini.append.php
[ExtensionSettings]
ActiveExtensions[]=exp_sso
```

Then regenerate the autoload array and clear the caches:

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

On a site running Exponential Velocity, deploy as usual (`./console exp:velocity deploy`), so the workers load the new
classes.

## 3. Create the tables

```bash
./console ext:exp_sso:schema --install
```

It creates the missing tables with the kernel's schema handler of your database and is safe to run again. The same
tables as SQL, if you prefer to load them yourself: `sql/mysql/schema.sql`, `sql/postgresql/schema.sql`,
`sql/sqlite/schema.sql`, `sql/oracle/schema.sql`; the generic definition is `share/db_schema.dba`.

| Table | Used on | Holds |
|---|---|---|
| `expsso_nonce` | member sites | the nonces of the tokens used (a second use is a replay) |
| `expsso_rate` | every site | rate limit counters per view and client |
| `expsso_logout` | member sites | the last sign-out everywhere per user |
| `expsso_hive` | login site | the registered hives |
| `expsso_outbox` | login site | hive events waiting, sent or given up |
| `expsso_inbox` | hives | the event ids applied (a retried delivery is not applied twice) |
| `expsso_userstate` | login site | what was last sent per user (the reconcile sweep) |

`./console ext:exp_sso:schema --check` reports PASS when all seven exist.

## 4. Configure

Copy what you need from `extension/exp_sso/settings/exp_sso.ini.append.php` into
`settings/override/exp_sso.ini.append.php` (or a siteaccess's `exp_sso.ini.append.php`). Never edit the extension's
own file. The settings are explained in [CONFIGURATION.md](CONFIGURATION.md); complete setups per mode are in
[EXAMPLES.md](EXAMPLES.md).

Keys never go into an INI file. Generate one, store it in the secret store or a 0600 file, and copy it to the other
sites:

```bash
./console ext:exp_sso:key generate --kid=k2026a --file=/etc/exp_sso/k2026a.key
# or, with the kernel's secret store (6.0.15): --secret=exp_sso_k2026a
./console ext:exp_sso:key check
```

## 5. The cron part

On the **login site** (hive delivery, reconcile sweep, clean-up), every minute or two; on **member sites** (clean-up
only) once an hour is enough. A systemd timer is recommended:

```ini
# /etc/systemd/system/exp-sso-cron@.service
[Unit]
Description=exp_sso cron part of %I

[Service]
Type=oneshot
User=<the web server's user>
WorkingDirectory=/var/www/%I
ExecStart=/usr/bin/php runcronjobs.php -q expsso
Nice=10
IOSchedulingClass=idle
```

```ini
# /etc/systemd/system/exp-sso-cron@.timer
[Timer]
OnCalendar=*:0/1
Persistent=true

[Install]
WantedBy=timers.target
```

Or cron: `* * * * * cd /var/www/login.example.com && php runcronjobs.php -q expsso`.

## 6. Web server notes

- The views live under `/expsso/` and need the usual rewrite to `index.php`; no extra rule.
- Server to server requests (hive events, profile pulls) go from the login site's server to the members' servers and
  back. Let them through any basic auth or IP filter in front of the sites, or point the senders at an internal address
  (`[MemberSettings] IssuerServerURL`, the hive's URL).
- Behind a load balancer or a proxy, set `[GeneralSettings] PublicHost` to the name visitors use, and the kernel's
  proxy settings so the client address is right (rate limits and the audit use it).
- With `exp_request_shield`: see [Behind request-shield](#behind-request-shield) below; without the rules, the hive and
  the profile endpoint are answered with the shield's browser check and server to server calls fail.

### Behind request-shield

exp_sso ships two rule files for [exp_request_shield](https://github.com/se7enxweb/exp_request_shield):

| File | Include it | What it does |
|---|---|---|
| [exp_sso.rules](../share/request-shield/exp_sso.rules) | on **every** site with exp_sso (login site, members, hives) | no browser check for the profile and hive endpoints, the hive left out of `post-origin`, the views' query parameters declared, a budget of 120 requests a minute per visitor for `/expsso/` |
| [exp_sso-hive.rules](../share/request-shield/exp_sso-hive.rules) | **only** on a site that receives hive events **and** allows POST only at some paths | `allow POST **/expsso/hive` |

`exp_sso.rules` is self-contained and safe in every setup: it has no `allow` line, so it never creates a POST allow
list, and no example that depends on another rule file. It works with the shield's `exponential.rules` and without it.

Whether a site "allows POST only at some paths": it does when its main rule file includes `exponential.rules`
(the rule `EXP-POST`) or has `allow POST` lines of its own. Such a site refuses a POST anywhere else with 405, so a
hive needs `exp_sso-hive.rules` there. A site without any `allow POST` line takes POST everywhere already: do **not**
include `exp_sso-hive.rules` there, because its one `allow POST` line would create the list and every other form of
the site would answer 405.

In the site's main rule file (`settings/request-shield/request-shield.rules`), after `include exponential.rules`
where the site has it. Either include the files from the extension (an absolute path; an include may not leave its
folder with `..`) or copy them next to the main file:

```
include     exponential.rules                                                        # where the site uses it
include     /path/to/the/installation/extension/exp_sso/share/request-shield/exp_sso.rules
include     /path/to/the/installation/extension/exp_sso/share/request-shield/exp_sso-hive.rules   # hive + POST allow list only
```

Including from the extension keeps the rules current with every update of exp_sso; a copy has to be replaced by hand.
Then test the whole set, as the site's user:

```bash
php extension/exp_request_shield/bin/request-shield test settings/request-shield/request-shield.rules
```

At 1.0.1 the files were tested this way with four setups: the shield's `exponential.rules` with and without
`exp_sso-hive.rules`, a site with its own rules and no `exponential.rules` (no POST allow list: every other POST still
answered), a site with `exponential.rules` that receives hive events, and `exp_sso.rules` alone.

## 7. Check

```bash
./console ext:exp_sso:schema --check
./console ext:exp_sso:key check
./console ext:exp_sso:hive test example.com        # on the login site, after hive add
./console ext:exp_sso:session-check                 # mode A
```

Then sign in on the login site and open `https://<member>/expsso/login?r=/`.

## Upgrading and removing

Upgrading to a new release, switching modes and removing the extension are described in
[UPGRADING.md](UPGRADING.md).
