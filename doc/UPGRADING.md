# Upgrading and migrating

[Documentation index](README.md) | [Project README](../README.md)

This page covers updating exp_sso to a newer release, introducing it into sites that have none, switching between
modes, and moving the login site. Release-specific steps are listed per version at the end; the general procedure
works for every release.

## The general procedure

exp_sso is installed on several sites. Within one major line every release understands the others
([RELEASES.md](RELEASES.md#compatibility-promise)), so the sites can be upgraded **one at a time, in any order**,
without a maintenance window.

On each installation:

1. Read the [changelog](CHANGELOG.md) entries between your version and the target, and the version notes below.
2. Back up the database (the `expsso_*` tables are small) and your `settings/override/exp_sso.ini.append.php`.
3. Update the code:
   ```bash
   composer update se7enxweb/exp_sso                          # or: composer require se7enxweb/exp_sso:^1.1
   # or with xne on 7x servers:   xne upgrade --package=se7enxweb/exp_sso:<version>
   ```
   Without Composer: replace `extension/exp_sso` with the release archive (keep nothing of the old folder; your
   settings live in `settings/override/`).
4. Bring the tables up to date and refresh the kernel:
   ```bash
   ./console ext:exp_sso:schema --install      # adds new tables or columns; safe to run again
   php bin/php/ezpgenerateautoloads.php -e
   php bin/php/ezcache.php --clear-all
   ```
   On Exponential Velocity, deploy (`./console exp:velocity deploy`) so the workers load the new classes.
5. Check:
   ```bash
   ./console ext:exp_sso:schema --check
   ./console ext:exp_sso:key check
   ./console ext:exp_sso:hive list            # login site: nothing stuck
   ```
   Then sign in on the login site and open a member.

**Order for a major release** (when a format is removed): members and hives first, the login site last, unless the
version notes say otherwise.

**Rolling back** within a major line: install the previous version again. Tables added by the newer release are
ignored by the older one; remove them only after you decide to stay on the older version.

## Introducing exp_sso into existing sites

The common starting point: several sites, each with its own users, and the wish for one sign-in.

1. **Pick the login site**: the site whose user accounts are authoritative (usually the one with the most users or the
   one where people register).
2. **Make the identities match.** exp_sso matches users by remote id (`UserMatch=remote_id`). Accounts that already
   exist on a member with a different remote id are reported as `conflict` and are **never** merged automatically.
   Before switching on, either:
   - start the members with no local users of their own (only administrators) and let hives or pull create them; or
   - give each existing member account the remote id of the corresponding login site account (an administrator task:
     compare by login or verified e-mail, then set the remote id), or
   - when the e-mail addresses are verified on the login site, use `UserMatch=email` for the transition, then switch
     to `remote_id`.
3. **Install** on every site ([INSTALL.md](INSTALL.md)), with everything `Enabled=disabled`.
4. **Keys**: generate one and distribute it ([SECURITY.md](SECURITY.md#keys)).
5. **Hives** (optional but recommended): enable the sender on the login site and the receiver on the members,
   `hive add` each member, `hive test`, then `hive push all` to bring every account across.
6. **Switch on** `[IssuerSettings] Enabled` on the login site, then `[MemberSettings] Enabled` on one member, test, then
   the others. Add `AutoCheck=enabled` last.
7. **Links**: replace sign-in and sign-out links in the members' page layouts with `/expsso/login` and
   `/expsso/logout` (or `design:expsso/links.tpl`).

## Changing modes

### From a shared session (A) to token handoff (B)

When subdomains move to separate databases, a subdomain must no longer see the session cookie, or a new domain
joins:

1. Set up mode B on all sites (issuer and members) while the shared session still works.
2. On each member, set its own session cookie: `CookieDomain` empty (host-only) or the member's own host,
   `SessionNamePerSiteAccess` as you like. Users sign in again once; from then on, the token handoff carries them.
3. Make sure the accounts reach the members (shared tables with `UserMatch=id`, or hives and pull with `remote_id`).

### From token handoff (B) to a shared session (A)

When all sites end up on one parent domain and one database: configure the shared session
([SHARED-SESSION.md](SHARED-SESSION.md)), verify with `session-check`, then set `[MemberSettings] Enabled=disabled` and
`[IssuerSettings] Enabled=disabled`. Keep the extension installed if you want `session-check`.

### From pull or create to hives

Set up the hives, `hive push all` on the login site, then set `UnknownUser=refuse` (or keep `pull` as a fallback for
members added later).

## Moving the login site

1. Install exp_sso on the new login site with the same keys, `[IssuerSettings]` and hives as the old one.
2. On every member: `Issuer` and `IssuerURL` (and `IssuerServerURL`) to the new site; on every hive: add the new host
   to `Sender[]`.
3. Users keep their remote ids if the new login site's accounts were copied with them (a database copy, or syndication).
   If the new login site has new accounts with new remote ids, plan the identity mapping as in
   [Introducing exp_sso](#introducing-exp_sso-into-existing-sites).
4. Switch off `[IssuerSettings]` on the old site, and remove the old host from `Sender[]` after a day.

## Moving a member to a new host name

See [LONG-TERM.md](LONG-TERM.md#host-names-domains-and-moves).

## Removing exp_sso

1. Switch off `AutoCheck`, then `[MemberSettings]` and `[IssuerSettings]`; replace the `/expsso/` links with the
   kernel's `/user/login` and `/user/logout`.
2. Users who only ever signed in by SSO have no usable password on the members (unless `SendPasswordHash=enabled` or
   shared tables): tell them to use "forgot password" there, or keep the members on shared tables.
3. Remove `exp_sso` from `ActiveExtensions[]`, clear the caches, then remove the package
   (`composer remove se7enxweb/exp_sso`).
4. Drop the `expsso_*` tables; nothing else refers to them. Destroy the key files and secret store entries.

## Version notes

Newest first. Each entry lists the required and optional steps, the order of upgrade between sites when it matters,
and what was deprecated.

<!-- Template for a new entry, placed below this comment:
### x.y.z (date)
- Required steps:
- Optional steps:
- Order of upgrade between sites:
- Deprecated:
-->

### 1.0.3 (2026-12-15)

- Required steps: none besides the code update on the login site; no table, setting or rule file changes. On
  Exponential Velocity restart the workers (deploy) so they load the changed view.
- Optional steps: none. A Content-Security-Policy on the login site that forbids inline scripts still works: the
  page's meta refresh and link move the chain on without the script.
- Order of upgrade between sites: only the login site's logout view changes; members need no update.
- Deprecated: nothing.

### 1.0.2 (2026-12-14)

- Required steps: none besides the code update; no table, setting or rule file changes. On Exponential Velocity
  restart the workers (deploy) so they load the changed class.
- Optional steps: visitors who signed in by single sign-on before the update and still have no `is_logged_in` cookie
  get it with their next uncached page, or sign in again. A front cache that keys on `is_logged_in` needs no change.
- Order of upgrade between sites: members first or the login site first, either works; only the member's accept view
  and sign-out change.
- Deprecated: nothing.

### 1.0.1 (2026-12-14)

- Required steps: widen the time columns of the `expsso_*` tables to 64 bits (year 2038), on every installation that
  has them, after the code update:
  ```bash
  ./console ext:exp_sso:schema --upgrade      # only what is still 32-bit; safe to run again
  ./console ext:exp_sso:schema --check        # PASS ... with 64-bit time columns
  ```
  Or run the SQL of your engine yourself: `sql/mysql/upgrade-1.0.1.sql` (MySQL, MariaDB),
  `sql/postgresql/upgrade-1.0.1.sql`. SQLite and Oracle need no change (`sql/sqlite/upgrade-1.0.1.sql` and
  `sql/oracle/upgrade-1.0.1.sql` say why and show how to see it); `--upgrade` reports PASS there without changing
  anything. On MySQL the `ALTER TABLE` rewrites each table; the tables are small (nonces and rate counters are
  cleaned up by the cron part), so it takes moments. Data is kept.
- Required steps, with request-shield: if the site's main rule file includes the shipped
  `share/request-shield/exp_sso.rules` and the site **receives hive events** and **allows POST only at some paths**
  (it includes `exponential.rules`, or has `allow POST` lines of its own), add
  `include .../share/request-shield/exp_sso-hive.rules` after it: the hive's `allow POST` line moved there. Without it
  the hive answers 405. A site that had adapted a copy of the 1.0.0 file because of the 405 problem can include the
  shipped file again. Run `request-shield test <main rule file>` afterwards ([INSTALL.md](INSTALL.md#behind-request-shield)).
- Requirement: a 64-bit PHP (the console commands stop on a 32-bit PHP).
- Order of upgrade between sites: any; 1.0.0 and 1.0.1 work together.
- Deprecated: nothing.

### 1.0.0 (2026-12-13)

First release; nothing to migrate. Install as in [INSTALL.md](INSTALL.md).
