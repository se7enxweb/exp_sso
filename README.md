# Exponential Single Sign-On (exp_sso)

[![CI](https://github.com/se7enxweb/exp_sso/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/se7enxweb/exp_sso/actions/workflows/ci.yml)
[![Packagist version](https://img.shields.io/packagist/v/se7enxweb/exp_sso.svg)](https://packagist.org/packages/se7enxweb/exp_sso)
[![Packagist downloads](https://img.shields.io/packagist/dt/se7enxweb/exp_sso.svg)](https://packagist.org/packages/se7enxweb/exp_sso)
[![PHP](https://img.shields.io/packagist/dependency-v/se7enxweb/exp_sso/php.svg)](doc/COMPATIBILITY.md)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)

**Sign in once, on one site, and be signed in on every site of the group.**

`exp_sso` is an extension for Exponential 6.x. A visitor signs in on a **login site** (for example
`https://login.example.com`, or the ordinary `https://example.com/user/login`) and is then signed in on every
**member site** (`https://example.com`, `https://forums.example.com`, or sites on entirely different domains) without
typing a password again. Signing out on any of them signs the visitor out everywhere (with hives, also on the
visitor's other devices).

| | |
|---|---|
| Composer package | [`se7enxweb/exp_sso`](https://packagist.org/packages/se7enxweb/exp_sso) |
| Source | <https://github.com/se7enxweb/exp_sso> |
| Documentation | [doc/](doc/README.md) |
| Releases | [GitHub releases](https://github.com/se7enxweb/exp_sso/releases), [changelog](doc/CHANGELOG.md) |
| License | GNU General Public License v2.0 or later ([LICENSE](LICENSE)) |

## Contents

- [Why exp_sso](#why-exp_sso)
- [Which mode do I need?](#which-mode-do-i-need)
- [Features](#features)
- [Compatibility](#compatibility)
- [Quick start](#quick-start)
- [How it works](#how-it-works)
- [Security at a glance](#security-at-a-glance)
- [Console commands](#console-commands)
- [Documentation](#documentation)
- [Support](#support)
- [Reporting a security problem](#reporting-a-security-problem)
- [Contributing and maintenance](#contributing-and-maintenance)

## Why exp_sso

Organizations that run more than one Exponential site (a main site, a forum, a shop, a members' area, a partner site on
another domain) want their users to have **one account and one sign-in**. The kernel already shares a session between
siteaccesses of one parent domain; it cannot sign a user in across domains, end a session everywhere at once, or keep
user accounts in step between separate installations. `exp_sso` adds exactly that, and nothing more.

It is built on the kernel's own parts wherever they exist: the session cookie settings of `site.ini [Session]`, the
kernel's sign-in (`eZUser::loginCurrent()`), its single sign-on hook (`[UserSettings] SingleSignOnHandlerArray`), its
redirect safety (`eZRedirectManager`), secret store (`expSecrets`), audit trail (`expAudit`), session tracker and
content API. That keeps the extension small, auditable and in step with the kernel as it evolves.

It is deliberately **not** OAuth 2 or OpenID Connect: it is a closed, documented protocol between installations that
you run and that share a key. See the [FAQ](doc/FAQ.md) for when a standard identity provider is the better choice.

## Which mode do I need?

| Your sites | Mode | Extension needed? | Read |
|---|---|---|---|
| All on one parent domain (`example.com`, `forums.example.com`, `login.example.com`), one database or one user table | **A. Shared session** | No: kernel settings only (the extension's `session-check` command verifies them) | [doc/SHARED-SESSION.md](doc/SHARED-SESSION.md) |
| Different domains (`example.com`, `example-forums.net`), or one parent domain where you do not want one cookie for every subdomain | **B. Signed token handoff** | Yes | [doc/TOKEN-HANDOFF.md](doc/TOKEN-HANDOFF.md) |
| How do the user accounts reach the other sites? | **C. User accounts** | (i) shared tables: nothing; (ii) syndication over SOAP; (iii) hive events of this extension, or pull on first sign-in | [doc/USER-SYNC.md](doc/USER-SYNC.md) |

Modes combine: a shared session for `*.example.com`, tokens for a partner domain, and hive events to keep the
partner's user accounts in step. [doc/MODES.md](doc/MODES.md) compares them in detail.

## Features

- **Cross-domain sign-in** with signed, short-lived (60 s), single-use tokens bound to one target site.
- **Silent sign-in**: an anonymous visitor who is already signed in on the login site is signed in on a member site on
  the first page view, without a click (`AutoCheck`), and bots are left alone.
- **Sign-out everywhere**: a signed redirect chain through every member plus a server-to-server `user.logout` event
  that also ends sessions on other devices.
- **User accounts kept in step** (hives): create, update, disable, enable and sign-out events with retries, backoff,
  idempotent event ids and a reconcile sweep; or **pull on first sign-in** from the login site.
- **No account takeover**: matching by remote id, conflicts reported, administrator accounts excluded by default.
- **Key rotation without downtime**: several keys by key id, one current signing key, per-member keys if wanted.
- **Keys never in INI files or git**: the kernel's secret store, environment variables or 0600 key files.
- **Rate limits** per view and client address, and rules for `exp_request_shield`.
- **Audit trail** (`access.expsso.*`) and `var/log/exp_sso.log`, never containing a token, key or password.
- **Every database the kernel runs on**: MySQL/MariaDB, PostgreSQL, SQLite, Oracle.
- **Console commands** for tables, keys, hives, mode A checks, test tokens and the cron work.

## Compatibility

| exp_sso | Exponential | PHP | Databases | Status |
|---|---|---|---|---|
| 1.0.x | 6.x (6.0.15 or later recommended) | 7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 (64-bit) in CI; 8.6 checked by hand (lint and unit tests pass on 8.6.0) | MySQL/MariaDB, PostgreSQL, SQLite, Oracle | supported |

Extensions `json` and `curl` are required. On a kernel older than 6.0.15 the extension falls back to key files, its
own log file and the session handler instead of `expSecrets`, `expAudit` and the session tracker. The full matrix, and
how it is extended as new PHP and Exponential versions appear, is in [doc/COMPATIBILITY.md](doc/COMPATIBILITY.md).

## Quick start

A login site `login.example.com` and two member sites `example.com` and `forums.example.com`, each with its own
database. Do steps 1 and 2 on **every** installation.

**1. Install and activate.**

```bash
composer require se7enxweb/exp_sso
```

```ini
; settings/override/site.ini.append.php
[ExtensionSettings]
ActiveExtensions[]=exp_sso
```

```bash
php bin/php/ezpgenerateautoloads.php -e
./console ext:exp_sso:schema --install        # creates the seven expsso_* tables (safe to run again)
php bin/php/ezcache.php --clear-all
```

**2. One key, on every site.** Make it once and copy the file to the other servers over ssh (never by mail, never into
git):

```bash
./console ext:exp_sso:key generate --kid=k2026a --file=/etc/exp_sso/k2026a.key
```

**3. The login site** (`settings/override/exp_sso.ini.append.php`):

```ini
<?php /* #?ini charset="utf-8"?

[GeneralSettings]
PublicHost=login.example.com

[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2026a

[IssuerSettings]
Enabled=enabled
Members[]
Members[]=example.com
Members[]=forums.example.com

*/ ?>
```

**4. Each member site**, here `forums.example.com`:

```ini
<?php /* #?ini charset="utf-8"?

[GeneralSettings]
PublicHost=forums.example.com

[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2026a

[MemberSettings]
Enabled=enabled
Issuer=login.example.com
IssuerURL=https://login.example.com
UserMatch=remote_id
UnknownUser=pull
AutoCheck=enabled

*/ ?>
```

**5. Links.** On the member sites, link to `/expsso/login?r=<page>` to sign in and `/expsso/logout?r=<page>` to sign
out everywhere; on the login site, link to `/expsso/logout`. The template `design:expsso/links.tpl` draws both:

```smarty
{include uri='design:expsso/links.tpl'}
```

**6. The cron part** on the login site every minute (hive delivery and clean-up), on members once an hour:
`php runcronjobs.php -q expsso` (a systemd timer is shown in [doc/INSTALL.md](doc/INSTALL.md#5-the-cron-part)).

A visitor who signs in on `login.example.com` is now signed in on `forums.example.com` the moment they arrive there
(`AutoCheck=enabled`), and their account is created there from the login site's profile on the first visit
(`UnknownUser=pull`). Complete, runnable setups for every mode are in [doc/EXAMPLES.md](doc/EXAMPLES.md).

## How it works

```
 browser                     forums.example.com                 login.example.com
 -------                     ------------------                 -----------------
 GET /topic/7     ───────►   anonymous, AutoCheck
                  ◄───────   302 login.example.com/expsso/issue?aud=forums.example.com&r=/topic/7
 GET /expsso/issue  ─────────────────────────────────────────►  signed in as jane?
                                                                yes: token = HMAC-SHA256( {typ:login, iss, aud:forums,
                                                                     uid, urid, iat, exp:+60s, jti:nonce, kid}, key )
                  ◄─────────────────────────────────────────── 302 forums.example.com/expsso/accept/<token>?r=/topic/7
 GET /expsso/accept/<token> ►  verify signature (key by kid), typ, iss, aud,
                               exp/iat within ClockSkew, nonce never seen
                               (stored: a second use is refused), user found
                               (by remote id) and enabled
                               eZUser::loginCurrent()
                  ◄───────   302 /topic/7   (signed in)
```

When the visitor is not signed in on the login site, the issue view sends them to its sign-in page first (and back
afterwards through the kernel's `RedirectAfterLogin`), or, for a silent check, answers with a signed "nobody is signed
in" token so the member site lets them through as a guest. Sign-out everywhere walks the browser through every
member's `/expsso/logout/<logout token>` and back, and tells the hives (`user.logout`) so sessions on other devices end
too. Every step uses top-level navigations only (no frames, no third-party cookies), so it keeps working as browsers
tighten their cookie rules. [doc/INTERNALS.md](doc/INTERNALS.md) has the whole picture.

## Security at a glance

- **No open redirect.** Tokens are only issued for hosts listed in `[IssuerSettings] Members[]`; return paths are
  checked with the kernel's `eZRedirectManager` rules and stay on the site.
- **Signed, short-lived, single-use, bound tokens.** HMAC-SHA256 with a shared secret of at least 32 bytes; 60 seconds
  by default; bound to the target host, the login site, the kind of token and one nonce that the member stores so a
  second use is refused.
- **Signed server-to-server calls.** Hive events and profile pulls carry an HMAC over method, path, time, sender and
  body; the receiver knows each sender by host and key.
- **The kernel's sign-in.** A new session id, the session tracker and the password stamp, exactly as with a password
  sign-in. Two-step sign-in (2FA) is asked once, on the login site's web form.
- **Least exposure of secrets.** Keys are referenced by id and read from the secret store or a 0600 file; tokens,
  keys and passwords never reach a log.

The threat model, key handling, rotation and a deployment checklist are in [doc/SECURITY.md](doc/SECURITY.md).

## Console commands

All commands run as `./console ext:exp_sso:<name>` (or `php extension/exp_sso/bin/php/<name>.php`):

| Command | What it does |
|---|---|
| `schema --install` / `--check` / `--upgrade` / `--print=<engine>` / `--write-files` | the tables of the extension |
| `key list` / `check` / `generate --kid=<kid> --file=<path>` or `--secret=<name>` | keys (a key value is never printed) |
| `hive add <host> --url=<url> --kid=<kid>` / `list` / `test` / `remove` / `enable` / `disable` | the hives of a login site |
| `hive push <login\|remote id\|all>` / `deliver` / `retry` | send user events now, deliver, requeue given-up events |
| `session-check [--list=a,b,c]` | mode A: compares the session settings and the site secret fingerprint |
| `token issue --aud=<host> --login=<login>` / `token inspect <token>` | for tests: a token by hand, a token's claims |
| `cron` | what the cron part `expsso` does, once, with a report |

Every option is described in [doc/CONSOLE.md](doc/CONSOLE.md).

## Documentation

Start at the [documentation index](doc/README.md). The most used pages:

| You want to | Read |
|---|---|
| install, upgrade or remove it | [INSTALL](doc/INSTALL.md), [UPGRADING](doc/UPGRADING.md) |
| choose and set up a mode | [MODES](doc/MODES.md), [SHARED-SESSION](doc/SHARED-SESSION.md), [TOKEN-HANDOFF](doc/TOKEN-HANDOFF.md), [USER-SYNC](doc/USER-SYNC.md), [EXAMPLES](doc/EXAMPLES.md) |
| look up a setting or a command | [CONFIGURATION](doc/CONFIGURATION.md), [CONSOLE](doc/CONSOLE.md) |
| understand or audit the code | [INTERNALS](doc/INTERNALS.md), [SECURITY](doc/SECURITY.md) |
| fix a problem | [TROUBLESHOOTING](doc/TROUBLESHOOTING.md), [FAQ](doc/FAQ.md) |
| plan for the long run | [COMPATIBILITY](doc/COMPATIBILITY.md), [LONG-TERM](doc/LONG-TERM.md), [RELEASES](doc/RELEASES.md) |
| maintain, fork or retire it | [MAINTAINERS](MAINTAINERS.md), [TESTING](doc/TESTING.md), [FORKING](doc/FORKING.md), [END-OF-LIFE](doc/END-OF-LIFE.md) |
| look up a term | [GLOSSARY](doc/GLOSSARY.md) |

## Support

- Questions, bugs and feature requests: [GitHub issues](https://github.com/se7enxweb/exp_sso/issues). Include the
  exp_sso, Exponential and PHP versions, the mode, and the refusal reason from `var/log/exp_sso.log` (never a token or
  a key).
- General contact: [7x](https://se7enx.com), info@se7enx.com.
- Commercial support for Exponential installations is offered by 7x.

## Reporting a security problem

Do **not** open a public issue. Mail **security@se7enx.com**; you get a first answer within one business day. The full
policy, the supported versions and the response times are in [SECURITY.md](SECURITY.md).

## Contributing and maintenance

Issues and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) before you send a change; run
`php tests/run.php` first (the CI runs the PHP lint on every supported PHP version, the tests and the version checks on
every push). Maintainers follow [MAINTAINERS.md](MAINTAINERS.md): release checklist, triage, dependency updates and
the yearly review.

Copyright (C) 1998 - 2026 Exponential Foundation and 7x. Licensed under the GNU General Public License v2.0 or later.
