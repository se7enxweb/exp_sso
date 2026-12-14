# Internals

## Files

```
classes/
  expssotoken.php        token format, signature, claim checks, request signatures (pure PHP, tested without a kernel)
  expssoconfig.php       exp_sso.ini access, public host and URLs
  expssokeys.php         keys by key id: expSecrets or key files; never logged
  expssohosts.php        members, login site, return path checks (eZRedirectManager::unsafeReason()), ExcludedLogins
  expssoservice.php      the flows: issue URL, verify, user lookup/pull, sign in/out, logout chain, rate limits,
                         the request/input listener (FollowLogout, AutoCheck)
  expssouser.php         users across installations: remote id lookup, profile, apply (create/update/enable/disable),
                         ending a user's sessions
  expssohive.php         hive sender (queue, deliver, reconcile, publish listener) and receiver; the profile endpoint
  expssohttp.php         signed requests (curl), their verification, redirects and JSON answers
  expssostore.php        the tables: nonces, rate counters, sign-out epochs, hives, outbox, inbox, user state
  expssoschema.php       the schema (generic format), install, SQL per engine through the kernel's handlers
  expssocron.php         the cron part's work
  expssocommand.php      the console commands
  expssolog.php          audit trail + var/log/exp_sso.log
  expssoauditbranch.php  the audit names access.expsso.*
  expssoview.php         view helpers: parameters, the refusal page, hiding the token from the request URL
  ezexpssossohandler.php the kernel's SSO hook (class name fixed by the kernel: eZ<Name>SSOHandler)
modules/expsso/          login, issue, accept, check, logout, hive, profile
design/standard/templates/expsso/  error.tpl, links.tpl
settings/                exp_sso.ini and the additions to site.ini, module.ini, design.ini, audit.ini, cronjob.ini
bin/php/                 schema, key, hive, session-check, token, cron (./console ext:exp_sso:<name>)
cronjobs/expsso.php      the cron part
share/db_schema.dba      the tables, generic; sql/<engine>/schema.sql generated from it
share/request-shield/exp_sso.rules  rules for exp_request_shield, with examples
tests/run.php            unit tests (no installation needed)
```

## Kernel features used

| Feature | Where | Fallback on an older 6.x |
|---|---|---|
| `eZUser::loginCurrent()` / `logoutCurrent()` | sign in / out | (always present) |
| `[UserSettings] SingleSignOnHandlerArray` | `eZExpSsoSSOHandler` | (always present) |
| `eZRedirectManager::unsafeReason()`, `eZModule::allowedRedirectHosts()` | return paths | paths of the site only |
| `expSecrets` (6.0.15) | keys by name | key files |
| `expAudit` + taxonomy branches (6.0.15) | audit trail | `var/log/exp_sso.log` only |
| `expUserSessionTracker::revokeAll()` (6.0.15) | ending a user's sessions | the session handler's `deleteByUserIDs()` + sign-out epoch |
| `RedirectAfterLogin` session variable of `user/login` | back to the issue view after the sign-in | (always present) |
| `eZContentFunctions::createAndPublishObject()` / `updateAndPublishObject()`, `user_account` string format, `eZUserSetting` | hive and pull | (always present) |
| `ezpEvent` listeners `request/input`, `content/publish` | FollowLogout, AutoCheck, publish queueing | (always present) |
| `eZDBSchema` handlers (`eZMysqlSchema`, `eZPgsqlSchema`, `eZSQLiteSchema`, `eZOracleSchema`) | tables | `sql/<engine>/schema.sql` |

## The sign-in, step by step

1. **Member** `expsso/login?r=P` → `IssuerURL/expsso/issue?aud=PublicHost&r=P`.
2. **Login site** `expsso/issue`:
   - `aud` not in `Members[]` → 400 `audience` (audited).
   - not signed in → session `expSsoPendingIssue = {aud, r}`, `RedirectAfterLogin = /expsso/issue`, redirect to
     `LoginURI`. After the sign-in the kernel redirects back; the view takes `aud` and `r` from the session.
   - signed in but disabled or excluded → 403 (or an `anon` token for a silent check).
   - signed in → `acceptURL()`: claims `typ=login, iss, aud, iat, exp=iat+TokenTTL, uid, urid, login, email`, signed
     with `MemberKey[aud]` or `CurrentKey` → redirect `MemberURL/expsso/accept/<token>?r=P` (audited `issue`).
3. **Member** `expsso/accept/<token>`: hide the token from `REQUEST_URI`; rate limit; `verify()`:
   decode (format, JSON, version, key id, HMAC), `validate()` (typ, aud, iss, iat/exp with skew, lifetime, nonce
   format), `useNonce()` (select, then insert under the primary key; a second insert fails) → claims.
   `typ=anon` → set the check cookie, redirect to P. `typ=login` → `userFor()` (UserMatch; else pull/create/refuse) →
   `canSignIn()` (enabled, not locked, not anonymous) and not excluded → `signIn()`: `loginCurrent()`, last visit,
   session variables `expSsoIssuer`, `expSsoSignedInAt`, `expSsoUserKey` → redirect to P (audited `accept`).

## The sign-out everywhere, step by step

1. **Login site** `expsso/logout?r=R`: queue `user.logout` for every hive and deliver at once; remember the user's key;
   `logoutCurrent()`; sign-out epoch; `R` checked by `chainFinal()` (a path here or a page of a member).
2. `logoutChainURL(0, R)`: a `typ=logout` token for member 0 whose `ret` is
   `PublicBaseURL/expsso/logout/step/1?r=R&s=HMAC(1|R)` → redirect to `Member0/expsso/logout/<token>`.
3. **Member**: verify the logout token (nonce stored too), `logoutCurrent()`, check cookie set, redirect to `ret` if it
   starts with `IssuerURL/`.
4. **Login site** `expsso/logout/step/n`: check `s`, then member n, … until the last; then redirect to `R`.
5. **Hives**: `user.logout` → `expSsoUser::endSessions()`: sign-out epoch `rid:<remote id>`, session tracker
   `revokeAll()` or the session handler's `deleteByUserIDs()`.
6. **FollowLogout**: on each request of a session signed in by SSO, the listener compares `expSsoSignedInAt` with the
   user's epoch and signs the session out when the epoch is newer.

## Hive delivery

`queueUser()`: profile → fingerprint (SHA-256 of the sorted JSON) → unchanged: nothing; else event
`user.create` (first time), `user.update` or `user.disable` with id `sha256(remote id|fingerprint|previous)[0..40]`
for every enabled hive (unique per hive and id) → fingerprint stored. `deliver()`: due rows by id → signed POST →
2xx `ok` = sent; 4xx except 408/429 = given up; else retry with backoff; a hive with 0 or 5xx is skipped for the rest
of the run. `reconcile()`: every published object of the user classes (except anonymous), in batches.

## Tables

See [INSTALL.md](INSTALL.md#3-create-the-tables); the columns are in `share/db_schema.dba`.

## Tests

- `php tests/run.php`: the token and request signature code (43 checks), on every PHP version in CI.
- The end-to-end proof (three installations, a browser): [EXAMPLES.md](EXAMPLES.md#the-proof-run).
- `share/request-shield/exp_sso.rules`: `request-shield test <main.rules>` runs its examples.
