# Changelog

[Documentation index](README.md) | [Project README](../README.md)

All releases of exp_sso, newest first. Entries are grouped as Added, Updated, Removed, Renamed (and Security,
Deprecated when they apply). Version numbers and the support periods are explained in [RELEASES.md](RELEASES.md);
upgrade steps per version are in [UPGRADING.md](UPGRADING.md#version-notes).

## 1.0.3 (2026-12-15)

- Fixed: the sign-out chain stopped half way in a browser and left the later member sites signed in. Each step on the
  login site answered with a 302 to the next member, and browsers give up after 20 redirects in a row (Chromium:
  `ERR_TOO_MANY_REDIRECTS`); with 12 members the chain is 26 redirects. A chain step now answers with a small page that
  moves on at once (meta refresh, `location.replace()` and a link), sent `no-store`, `noindex` and without a referrer,
  so the browser's redirect count starts again at every step and a chain of any length completes.

## 1.0.2 (2026-12-14)

- Fixed: a visitor signed in by single sign-on saw cached pages as if signed out. The accept view signed in and
  redirected before the kernel sets its `is_logged_in` cookie at the end of a request, so the page the visitor landed
  on, and every page after it, could be answered by a front cache (Cloudflare, Varnish, nginx, Velocity's response
  cache) with its anonymous copy until some uncached page set the cookie. `expSsoService::signIn()` now sends
  `is_logged_in` itself, exactly as the kernel does: the same value, path, domain, lifetime, Secure and SameSite as
  the session cookie (`eZSession::siteCookieOptions()`, from `site.ini [Session]`; the session cookie's parameters on
  an older kernel), not HttpOnly, and not at all when `[SiteAccessSettings] CheckValidity=true`.
- Fixed: every sign-out by exp_sso (the member's logout view, a step of the logout chain, `FollowLogout`) removes the
  `is_logged_in` cookie with the same parameters. The kernel's logout does it too from 6.0.15 on; older kernels left
  it, and cached pages then counted the visitor as signed in.
- Added: tests for the cookie options on a kernel without `eZSession::siteCookieOptions()`.

## 1.0.1 (2026-12-14)

- Fixed: the year 2038. The eleven time columns of the `expsso_*` tables (`expires`, `used`, `window_start`, `epoch`,
  `created`, `last_ok`, `next_try`, `sent`, `received`, `updated`) are 64-bit: `bigint(20)` on MySQL and MariaDB,
  `bigint` on PostgreSQL, `NUMBER(19)` on Oracle, `INTEGER` on SQLite. Before, MySQL and PostgreSQL stored them as
  32-bit integers, which cannot hold a time after 2038-01-19 03:14:07 UTC.
- Added: `./console ext:exp_sso:schema --upgrade` widens the time columns of tables created by 1.0.0 (only what is still
  32-bit; safe to run again); `--install` does the same after creating missing tables, and `--check` fails while a
  32-bit time column is left. The same change as SQL in `sql/<engine>/upgrade-1.0.1.sql` for MySQL, PostgreSQL,
  SQLite and Oracle (SQLite and Oracle need no change: their 1.0.0 columns already hold 64-bit values).
- Updated: `share/db_schema.dba` and `sql/<engine>/schema.sql` with the 64-bit columns.
- Updated: the console commands refuse to run on a 32-bit PHP (`PHP_INT_SIZE` below 8); exp_sso needs a 64-bit PHP.
- Added: tests for tokens and request signatures after 2038 and in 2100, for the 64-bit time columns of the schema
  definition, `share/db_schema.dba`, every `sql/<engine>/schema.sql` and the upgrade statements.
- Fixed: `share/request-shield/exp_sso.rules` works with every request-shield setup. On a site whose rules had no POST
  allow list (no `exponential.rules`), its `allow POST **/expsso/hive` created one, and every other POST of the site
  answered 405; and its example naming `EXP-STRICT` stopped `request-shield test` on a site without
  `exponential.rules`. The file now has no `allow` line and no example that depends on other rule files.
- Added: `share/request-shield/exp_sso-hive.rules`, the `allow POST **/expsso/hive` line on its own, for a member site
  that receives hive events and whose rules allow POST only at some paths (`exponential.rules`' `EXP-POST` or lines of
  its own). See [INSTALL.md](INSTALL.md#behind-request-shield).
- Updated: documentation for the whole life cycle: a documentation index, console reference, configuration reference for the whole life cycle: a documentation index, console reference, configuration reference
  with ranges and examples, wire formats, upgrade and migration guide, versioning, release and deprecation policy,
  compatibility matrix, long-term notes (crypto agility, browsers and cookies, clocks, the year 2038), testing and CI,
  forking, end of life, glossary; security policy, contribution guide and maintainer handbook at the root.

## 1.0.0 (2026-12-13)

First release.

- Added: mode A support: `./console ext:exp_sso:session-check` compares the kernel's `[Session]` settings of
  siteaccesses and the site secret fingerprint of installations that share a session.
- Added: mode B, the signed one-time token handoff: views `expsso/login`, `expsso/issue`, `expsso/accept/<token>`,
  `expsso/check` (silent sign-in, `AutoCheck`), `expsso/logout` (sign-out everywhere with a signed redirect chain);
  HMAC-SHA256 tokens bound to issuer, audience, kind, a 60 second lifetime and a single-use nonce; the kernel's single
  sign-on hook for `?expsso_token=` on any page.
- Added: mode C, user accounts: hives (signed `user.create`, `user.update`, `user.disable`, `user.enable`,
  `user.logout` events with retries, backoff, idempotent event ids and a reconcile sweep), pull on first sign-in
  (`/expsso/profile`), matching by remote id, `ExcludedLogins[]`, no takeover of existing accounts.
- Added: keys from the kernel's secret store or 0600 key files, key ids and rotation; console commands `schema`, `key`,
  `hive`, `session-check`, `token`, `cron`; cron part `expsso`.
- Added: rate limits per view, audit names `access.expsso.*`, `var/log/exp_sso.log` without tokens, request-shield
  rules with examples.
- Added: tables for MySQL/MariaDB, PostgreSQL, SQLite and Oracle; documentation in `doc/`.
