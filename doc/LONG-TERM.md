# Long-term compatibility

[Documentation index](README.md) | [Project README](../README.md)

Single sign-on sits between servers, browsers and people for as long as the sites live. Over twenty years,
cryptography recommendations change, browsers change their cookie rules, clocks drift, servers move and the 32-bit
time limit arrives. This page says what in exp_sso depends on each of these, what you can do today, and how the
project will react. Where it describes a plan rather than existing code, it says so.

## Contents

- [Crypto agility](#crypto-agility)
- [Browsers and cookies](#browsers-and-cookies)
- [Clocks and clock skew](#clocks-and-clock-skew)
- [Time and the year 2038](#time-and-the-year-2038)
- [Host names, domains and moves](#host-names-domains-and-moves)
- [The kernel's sign-in and sessions](#the-kernels-sign-in-and-sessions)
- [Data you keep](#data-you-keep)

## Crypto agility

### What is used today

| Purpose | Algorithm | Where |
|---|---|---|
| token signature | HMAC-SHA256 over `"expsso1." + payload` | `expSsoToken::signature()` |
| server-to-server request signature | HMAC-SHA256 over `"expsso-request-1\n" + method + path + time + sender + SHA-256(body)` | `expSsoToken::requestSignature()` |
| nonces (`jti`) | 128 bits from `random_bytes()` | `expSsoToken::nonce()` |
| keys | 256 bits from `random_bytes()`, 64 hex characters; at least 32 bytes accepted | `expSsoToken::newKey()` |
| comparison | `hash_equals()` (constant time) | `decode()`, `verifyRequest()` |

HMAC-SHA256 with a 256-bit key is a conservative choice with a wide safety margin: it is recommended by current
national guidance and is not weakened in a meaningful way by known quantum algorithms (Grover's algorithm would at
most halve the effective key strength, to 128 bits). There is no public-key cryptography in exp_sso, so the expected
breaks of RSA and elliptic curves by quantum computers do not affect it.

### Rotating keys (available now)

Every token and request names its key by **key id** (`kid`). A site accepts every key listed in `[KeySettings]` and
signs only with `CurrentKey` (or a per-member key). That makes rotation a routine operation:

1. Generate the new key and list it on **every** site next to the old one.
2. Set `CurrentKey` to the new key id on the login site (and `IssuerKey` on members, `--kid` of each hive).
3. After a day (longer than any token, retry or chain can live), remove the old key everywhere and destroy its file.

The worked example is in [EXAMPLES.md](EXAMPLES.md#example-6-rotating-a-key); the details in
[SECURITY.md](SECURITY.md#keys). **Rotate at least once a year**, whenever a person with access to a key leaves, and at
once after a suspected compromise. Use key ids with a date (`k2027a`) so the age of a key is visible.

### Changing the algorithm (the plan)

The token carries a format version (`v`, today `1`) and both signatures carry a domain separation prefix (`expsso1.`,
`expsso-request-1`). Version 1.0 accepts only format 1; any other `v` is refused with the reason `version`. That is
the hook for a future algorithm change, which, should it ever be needed (for example a move to HMAC-SHA-512 or
HMAC-SHA3-256), will be done like this:

1. A **minor release** adds format 2 (a new `v`, a new prefix, new key requirements) **next to** format 1. Sites
   running it accept both and still sign with format 1 by default; a setting chooses the format to sign with.
2. Operators upgrade **every member and hive first**, then the login site, then switch the login site to sign with
   format 2. Because members accept both, the order of upgrades never breaks sign-ins.
3. A later **major release** removes format 1, announced at least one minor release ahead
   ([RELEASES.md](RELEASES.md#deprecation-policy)).

The same pattern applies to the hive event format. This is a commitment of the project, not an existing setting; the
step-by-step guide will be in [UPGRADING.md](UPGRADING.md) of the release that brings it.

### What you should do

- Keep keys at 32 random bytes or more; never use a password as a key.
- Keep keys out of INI files and git; prefer the kernel's secret store.
- Rotate yearly and write the rotation into your operations calendar.
- Watch the [changelog](CHANGELOG.md) and security advisories.

## Browsers and cookies

### How the flows use the browser

- Only **top-level navigations** (HTTP 302 redirects and links). The login site's cookie is sent because the browser
  visits the login site itself, as a first party; the member's cookie is sent because the browser comes back to the
  member as a first party.
- Each site keeps its own **host-only session cookie**; mode B never needs a cookie across domains.
- The check cookie `expsso_checked` is host-only, `HttpOnly`, `SameSite=Lax`, `Secure` on https.
- No iframes, no third-party cookies, no `fetch()` or XHR across sites, no `postMessage`, no pop-ups, no JavaScript.

That is why the **removal of third-party cookies** in browsers does not affect exp_sso: it never relied on them.
Designs that embed the login site in an iframe, or check the session with a cross-site request from JavaScript, are the
ones that break; exp_sso was designed to avoid them.

### What is watched

| Browser change | Possible effect | Mitigation |
|---|---|---|
| `SameSite` defaults becoming stricter | a cookie with `SameSite=Strict` is not sent on the first navigation from another site | keep session cookies at `Lax` (the kernel default); the flows are top-level navigations |
| bounce tracking protection (browsers clearing state of sites that are only ever passed through in redirects) | a login site visited only through redirects might be classed as a tracker and its cookies cleared | users sign in interactively on the login site, which counts as a real visit; keep the login site a real site with its own pages, and prefer the main site as login site where possible |
| limits on redirect chains | sign-out everywhere through dozens of members could hit a limit | `LogoutChain=disabled` with many members, and rely on hive `user.logout` plus `FollowLogout` |
| link decoration or query stripping of known tracking parameters | the token in the URL (`/expsso/accept/<token>`) is a path segment, not a query parameter; `?expsso_token=` would be affected | use the path form (the default) |
| private browsing, cookie-less browsers | no session at all | sign-in works per session as for any site |
| partitioned storage (CHIPS) | affects only embedded third-party contexts | not used |

If a browser change ever breaks the redirect flow, the fallback that keeps working is the server side: hives keep
accounts in step, and users can sign in with their password on a member when `SendPasswordHash=enabled` or with shared
tables.

### Shared sessions (mode A)

Mode A shares one cookie for a parent domain (`CookieDomain=.example.com`). Browsers treat subdomains of one site as
same-site, so this is stable; the risk is not the browser but any subdomain you do not fully trust
([SHARED-SESSION.md](SHARED-SESSION.md#security)).

## Clocks and clock skew

Tokens carry `iat` and `exp`; signed requests carry a timestamp. Both are checked against the receiver's clock with an
allowance of `[SecuritySettings] ClockSkew` seconds (default 30, accepted range 0 to 600).

- **Run NTP (or chrony, or systemd-timesyncd) on every server.** It is the single most important operational rule for
  exp_sso. A clock that is off by more than `TokenTTL + ClockSkew` (90 s by default) refuses every sign-in (`exp` or
  `iat`), and one off by more than `ClockSkew` refuses every hive event (401).
- **Virtual machines and containers** can drift after a pause, snapshot restore or live migration; monitor the offset.
- **Leap seconds** do not matter at this scale (one second against a 30-second allowance), and they are scheduled to
  be abolished by 2035.
- **Raise `ClockSkew` only as a stopgap**; a larger allowance lengthens the window in which a token is accepted. Fix
  the clock instead.
- **Time zones** play no role: every time is unix seconds (UTC).

`./console ext:exp_sso:token inspect <token>` shows how long a token is still valid, which quickly shows a clock
problem.

## Time and the year 2038

All times in exp_sso are unix seconds. Two limits apply on **19 January 2038, 03:14:07 UTC**:

1. **32-bit PHP** cannot represent later times as integers. The token check requires `iat` and `exp` to be integers,
   so on a 32-bit PHP every token would be refused from that day. exp_sso therefore **requires a 64-bit PHP**: the
   console commands refuse to run when `PHP_INT_SIZE` is below 8, and a 32-bit PHP is not supported.
2. **The database columns** that hold times (`expires`, `used`, `window_start`, `epoch`, `created`, `last_ok`,
   `next_try`, `sent`, `received`, `updated`) are **64-bit since 1.0.1**: `bigint(20)` on MySQL and MariaDB, `bigint`
   on PostgreSQL, `NUMBER(19)` on Oracle, `INTEGER` on SQLite. In 1.0.0 they were 32-bit on MySQL and PostgreSQL
   (`int(11)`, `integer`) and would have overflowed on that date; SQLite (an INTEGER column stores up to 8 bytes,
   whatever its declared width) and Oracle (`INTEGER` is `NUMBER(38)`) held later times already.

Tables created by 1.0.0 are widened by `./console ext:exp_sso:schema --upgrade` (or `sql/<engine>/upgrade-1.0.1.sql`,
see [UPGRADING.md](UPGRADING.md#101-2026-12-14)); `schema --check` fails while a 32-bit time column is left. The
tests (`tests/run.php`) issue and check tokens and request signatures after 2038 and in 2100, and check every time
column of the definition, `share/db_schema.dba` and the SQL files. The kernel's own time columns are the kernel's
matter; exp_sso does not depend on them. The [yearly review](../MAINTAINERS.md#yearly-review) keeps an eye on it.

## Host names, domains and moves

Tokens and signed requests name sites by **host** (`iss`, `aud`, `X-ExpSso-Sender`). When a site moves to a new
host name:

1. Add the new host on the login site (`Members[]`, and `MemberURL[]` if needed) and keep the old one for the move.
2. On the member, set `PublicHost` (and `Audiences[]` if it answers on both names during the move).
3. For hives, `hive add <new host> --url=...`, then `hive remove <old host>`; on the hive, update `Sender[]` if the
   login site moved.
4. Remove the old host when the move is complete.

A login site that moves must update `Issuer`/`IssuerURL` on every member and `Sender[]` on every hive. Users are
matched by **remote id**, which does not change with host names, so accounts survive any move.

When the sites change from one parent domain to several (or back), switch between mode A and mode B as described in
[UPGRADING.md](UPGRADING.md#changing-modes).

## The kernel's sign-in and sessions

exp_sso signs in with the kernel's `eZUser::loginCurrent()` and ends sessions with the kernel's tracker or session
handler. Kernel improvements (a new password stamp, a new session store, stricter session handling) therefore apply to
SSO sign-ins automatically. Two-step sign-in stays on the login site's web form
([SECURITY.md](SECURITY.md#two-step-sign-in-2fa)); new second factors (passkeys, hardware keys) added to the kernel or
its 2FA extension work with exp_sso without change, because exp_sso only carries the result of the sign-in.

## Data you keep

exp_sso stores no token, key or password in the database. What it stores, and for how long:

| Data | Table | Kept |
|---|---|---|
| used token nonces (with audience and expiry) | `expsso_nonce` | `NonceRetentionDays` (default 2), never less than a token can live |
| rate limit counters (client address in a hashed bucket) | `expsso_rate` | one day |
| sign-out time per user | `expsso_logout` | until replaced |
| hive events (with the user profile sent) | `expsso_outbox` | delivered events `EventRetentionDays` (default 30); waiting and given-up events until they are delivered, or the hive is removed |
| received event ids and remote ids | `expsso_inbox` | `EventRetentionDays` |
| fingerprint of what was sent per user | `expsso_userstate` | until replaced |

The outbox holds user profiles (login, e-mail, the listed attributes, optionally the password hash). Delivered events
are pruned after `EventRetentionDays`; given-up events stay until you retry them (`hive retry`) or remove the hive, so
check `hive list` for them. Include the outbox in your data protection records and keep `EventRetentionDays` as short
as your operations allow.
The log file `var/log/exp_sso.log` holds user ids, hosts and client addresses: rotate it with the rest of the
installation's logs.
