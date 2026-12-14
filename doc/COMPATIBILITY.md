# Compatibility: PHP, Exponential, databases, browsers

[Documentation index](README.md) | [Project README](../README.md)

This page says what exp_sso runs on today, which kernel features it uses when they exist, and how the matrix is
extended as PHP and Exponential move on. The aim is that a site set up today keeps working for many years and that
every change of the matrix is a deliberate, documented decision.

## Support matrix

| exp_sso | Released | Exponential | PHP | Databases | Status |
|---|---|---|---|---|---|
| 1.0.x | 2026-12-13 | 6.x; 6.0.15 or later recommended | 7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 in CI; 8.6 checked by hand | MySQL/MariaDB, PostgreSQL, SQLite, Oracle | supported |

"Supported" means: bugs are fixed, security issues are fixed ([SECURITY.md](../SECURITY.md)), and the CI checks every
listed PHP version on every push. When a line reaches its end, this table says so and gives the date.

### PHP

- **Minimum:** PHP 7.4 (`composer.json` `"php": ">=7.4"`). The code uses no syntax newer than 7.4 (no named
  arguments, no `match`, no enums, no readonly properties, no union types in signatures), so one code base serves every
  version.
- **Extensions:** `json`, `curl` (both required in `composer.json`), and `random_bytes()`/`hash_hmac()`/`hash_equals()`
  from the PHP core.
- **64-bit PHP is required** (times after January 2038; see [LONG-TERM.md](LONG-TERM.md#time-and-the-year-2038)). A
  32-bit PHP is not supported: the console commands refuse to run there, and tokens would be refused from 2038.
- **Tested:** the CI lints every PHP file and runs `tests/run.php` on each version from 7.4 to 8.5. Before 1.0.0 the
  unit tests also ran on PHP 7.4, 8.0 and 8.5 by hand, and the end-to-end proof on PHP 8.5 ([TESTING.md](TESTING.md)).
  PHP 8.6.0: every file lints and `tests/run.php` passes (checked by hand in December 2026); it joins the CI when the
  shared workflow adds it.

### Exponential

exp_sso is an extension of the Exponential 6.x kernel (the legacy kernel; class names `eZ*` and `exp*`). It works on
every 6.x release; from 6.0.15 on it uses more of the kernel's own security features:

| Kernel feature | Used for | On a kernel without it |
|---|---|---|
| `expSecrets` (6.0.15) | keys by name (`Secret[<kid>]`), `key generate --secret` | key files (`KeyFile[<kid>]`) |
| `expAudit` and taxonomy branches (6.0.15) | audit trail `access.expsso.*` | `var/log/exp_sso.log` only |
| `expUserSessionTracker::revokeAll()` (6.0.15) | ending all sessions of a user | the session handler's `deleteByUserIDs()` and the sign-out epoch |
| `eZRedirectManager::unsafeReason()`, `eZModule::allowedRedirectHosts()` | return path checks | paths of the site only |
| password stamp (`expPasswordPolicy`, 6.0.15) | `session-check` prints the site secret fingerprint | the line is not printed |

Everything else (`eZUser::loginCurrent()`, the single sign-on hook, `RedirectAfterLogin`, the content functions,
`ezpEvent` listeners, `eZDBSchema` handlers) exists in every 6.x kernel. The full list is in
[INTERNALS.md](INTERNALS.md#kernel-features-used).

Exponential Velocity (the persistent application server) is supported; its workers keep classes loaded, so deploy
after an upgrade ([INSTALL.md](INSTALL.md#2-activate-it)).

### Databases

The tables are defined once (`expSsoSchema`, `share/db_schema.dba`) and created by the kernel's own schema handler,
so every database the kernel supports works: MySQL and MariaDB, PostgreSQL, SQLite, Oracle. SQL files for the four
are in `sql/<engine>/schema.sql`. All servers of one site must use the same database (the nonce table is the shared
replay guard).

### Browsers

The browser side is plain top-level HTTP redirects with host-only cookies of each site, `SameSite=Lax`. No frames, no
third-party cookies, no JavaScript, no `fetch()` across sites, no pop-ups. That is the most robust pattern against
browser privacy changes; see [LONG-TERM.md](LONG-TERM.md#browsers-and-cookies) for what is watched.

## When a new PHP version appears

PHP releases a new minor version every year (in November or December) and supports each for about four years. For
each new version:

1. **Lint early.** As soon as the first release candidate is out, run `php -l` on every file and `php tests/run.php`
   with it. Fix deprecations at once; they are cheap while they are deprecations and expensive once they are errors.
2. **Add it to the CI.** The repository's workflow (`.github/workflows/ci.yml`) calls the shared Exponential extension
   workflow `se7enxweb/.github/.github/workflows/extension-ci.yml`, which tests the PHP versions of its own list that
   `composer.json` `require.php` admits. A new version is added in that shared list once (for every extension), or for
   this repository alone through the workflow input `php-versions` (for example `php-versions: '7.4 8.0 8.1 8.2 8.3
   8.4 8.5 8.6'`).
3. **Run the end-to-end proof** on the new version once a kernel release supports it ([TESTING.md](TESTING.md)).
4. **Update this page and the README**, release a patch version if code had to change, and note it in the
   [changelog](CHANGELOG.md).

`composer.json` states only a lower bound (`>=7.4`), so new PHP versions are admitted without a release; the matrix
here says which ones were actually tested.

### PHP features to watch

| Area | Why it matters here |
|---|---|
| deprecations of dynamic properties, implicit nullable parameters, `${}` interpolation | the classes avoid them; keep it that way |
| `random_bytes()` | the source of every nonce and key; must stay the system CSPRNG |
| `hash_hmac()`, `hash_equals()` | the signatures; must stay constant-time |
| `setcookie()` options array | the check cookie (`expsso_checked`) |
| curl extension | hive delivery and profile pulls (`expssohttp.php`) |
| integer size | 64-bit PHP required; the time columns of the tables are 64-bit since 1.0.1 |

## Dropping an old PHP or kernel version

An old version is dropped only in a **minor** or **major** release, never in a patch release, and is announced in the
changelog of the release before ([RELEASES.md](RELEASES.md#deprecation-policy)). The reasons that justify it:
the version is out of security support everywhere, it blocks a needed feature, or CI can no longer run it. Users on
the old version keep the previous line, which gets security fixes for 12 months.

Raising the minimum means changing `composer.json` `require.php`; the shared CI then stops testing the dropped
versions automatically.

## When a new Exponential version appears

1. Read the kernel's changelog for changes to the features in the table above and to `eZUser`, sessions, redirects,
   the content API and `ezpEvent`.
2. Run the end-to-end proof on three installations of the new version.
3. If the kernel adds a feature exp_sso implements itself (for example a cross-domain sign-in of its own), prefer the
   kernel's feature with a fallback, as with `expSecrets` and `expAudit`, in a minor release.
4. Update this page.

A future major kernel line that is not compatible gets its own exp_sso major line; the previous one keeps serving 6.x.
