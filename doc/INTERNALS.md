# Internals

[Documentation index](README.md) | [Project README](../README.md)

How exp_sso is built: its files, the kernel features it relies on, the flows step by step, and the exact formats that
travel between installations. This page is the reference for auditors, maintainers, and anyone implementing the
protocol elsewhere ([FORKING.md](FORKING.md#running-without-the-extensions-code)).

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
sql/<engine>/upgrade-1.0.1.sql  64-bit time columns for tables created by 1.0.0
share/request-shield/exp_sso.rules  rules for exp_request_shield, with examples (every site)
share/request-shield/exp_sso-hive.rules  the hive POST line, for hives whose rules have a POST allow list
tests/run.php            unit tests (no installation needed)
```

## Kernel features used

| Feature | Where | Fallback on an older 6.x |
|---|---|---|
| `eZUser::loginCurrent()` / `logoutCurrent()` | sign in / out | (always present) |
| `eZSession::siteCookieOptions()` (6.0.15) | the `is_logged_in` cookie set at sign-in, removed at sign-out | the session cookie's parameters |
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
   `canSignIn()` (enabled, not locked, not anonymous) and not excluded → `signIn()`: `loginCurrent()`, the kernel's `is_logged_in` cookie for HTTP caches, last visit,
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

## Wire formats

These formats are the contract between installations. Within a major line they only grow
([RELEASES.md](RELEASES.md#compatibility-promise)); a change of meaning gets a new version number
([LONG-TERM.md](LONG-TERM.md#changing-the-algorithm-the-plan)).

### Token

```
token     = base64url( claims-json ) "." base64url( HMAC-SHA256( key, "expsso1." + base64url( claims-json ) ) )
base64url = RFC 4648 section 5 alphabet, no padding
```

- The second part is always 43 characters; the first at least 8. A token longer than 4096 bytes is refused unread.
- Claims are a JSON object: `v` (integer, `1`), `kid`, `typ` (`login`, `logout`, `anon`), `iss`, `aud`, `iat`, `exp`
  (integers, unix seconds), `jti` (32 lower-case hex characters); `login` tokens add `uid`, `urid`, `login`, `email`;
  `logout` tokens add `ret`. Unknown claims are ignored, which leaves room for additions.
- The key is looked up by `kid`; keys shorter than 32 bytes are never used; comparison is constant time.
- Where it travels: the path of `/expsso/accept/<token>` and `/expsso/logout/<token>`, or the query parameter
  `expsso_token` on any page of a member (the kernel's single sign-on hook).

### Signed server-to-server request

Headers of every hive delivery and profile pull:

| Header | Value |
|---|---|
| `X-ExpSso-Sender` | the sender's public host |
| `X-ExpSso-Kid` | the key id |
| `X-ExpSso-Timestamp` | unix seconds; refused when more than `ClockSkew` from the receiver's clock |
| `X-ExpSso-Signature` | base64url( HMAC-SHA256( key, text ) ), 43 characters |

```
text = "expsso-request-1\n" + METHOD + "\n" + path-with-query + "\n" + timestamp + "\n" + sender-host + "\n"
       + hex( SHA-256( body ) )
```

The receiver accepts the request when the sender is listed (hive: `Sender[]`; login site: `Members[]`), the key id is
the one configured for that sender or the receiver's `CurrentKey` (during a rotation), and the signature matches.

### Hive event

`POST /expsso/hive`, `Content-Type: application/json`, at most 64 KB:

```json
{
  "event": "user.update",
  "id": "3f1c...e9 (8-64 of A-Z a-z 0-9 . _ -)",
  "sent": 1797000000,
  "profile": {
    "remote_id": "...", "login": "jane", "email": "jane@example.com", "enabled": 1,
    "class": "user", "name": "Jane Doe",
    "attributes": { "first_name": "Jane", "last_name": "Doe" },
    "hash": "(only with SendPasswordHash)", "hash_type": "bcrypt"
  }
}
```

| Answer | Meaning | Sender does |
|---|---|---|
| `200 {"ok":true}` | applied | marks it sent |
| `200 {"ok":true,"duplicate":true}` | this event id was applied before | marks it sent |
| `200 {"ok":true,"ping":true,"host":...}` | answer to `hive.ping` (`hive test`) | - |
| `400` body, `401` signature, `404` not a hive, `405` not POST, `409` conflict (an account with the same login or e-mail but another remote id), `413` too large, `422` event not accepted, excluded login or invalid profile | permanent refusal | gives up the event |
| `408`, `429`, `5xx`, no answer | temporary | retries with backoff |

`user.logout` needs only `profile.remote_id`; it answers `{"ok":true,"known":false}` for a user the hive does not
have.

### Profile pull

`GET /expsso/profile?urid=<remote id>` on the login site, signed as above by a member listed in `Members[]` with its
key (`MemberKey[]` or `CurrentKey`). Answers `200 {"ok":true,"profile":{...}}` (the same profile as a hive event),
`404` for a user that is unknown, disabled or locked, `401` for a bad signature, `429` over the rate limit.

### Cookies and session variables

| Name | Where | Purpose |
|---|---|---|
| `expsso_checked` (cookie) | member | a silent check found the visitor anonymous; `AutoCheckInterval` seconds, host-only, `HttpOnly`, `SameSite=Lax`, `Secure` on https |
| `expSsoIssuer`, `expSsoSignedInAt`, `expSsoUserKey` (session) | member | a session signed in by SSO: from which login site, when, and the user key compared with the sign-out epoch |
| `expSsoPendingIssue` (session) | login site | the member and return path of an issue request waiting for the sign-in |

## Tables

See [INSTALL.md](INSTALL.md#3-create-the-tables) for what each table holds and [LONG-TERM.md](LONG-TERM.md#data-you-keep)
for how long; the columns are in `share/db_schema.dba` and `sql/<engine>/schema.sql`.

## Tests

See [TESTING.md](TESTING.md): the unit tests of the token code (`php tests/run.php`), the end-to-end proof with three
installations and a browser, and the request-shield rule examples.
