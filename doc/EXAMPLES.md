# Examples

[Documentation index](README.md) | [Project README](../README.md)

Complete setups for each mode, then the proof run that exercised them before the 1.0.0 release. The host names are
examples; replace them with yours. Every INI block goes into `settings/override/<file>.append.php` of the site named
above it, inside the usual `<?php /* #?ini charset="utf-8"?` … `*/ ?>` wrapper.

- [Example 1: one parent domain, one database (mode A)](#example-1-one-parent-domain-one-database-mode-a)
- [Example 2: three installations, own databases, hives (mode B + C iii)](#example-2-three-installations-own-databases-hives-mode-b--c-iii)
- [Example 3: two domains, one database (mode B + C i)](#example-3-two-domains-one-database-mode-b--c-i)
- [Example 4: syndication for the accounts (mode B + C ii)](#example-4-syndication-for-the-accounts-mode-b--c-ii)
- [Example 5: links in the page layout](#example-5-links-in-the-page-layout)
- [Example 6: rotating a key](#example-6-rotating-a-key)
- [The proof run](#the-proof-run)

## Example 1: one parent domain, one database (mode A)

`login.example.com`, `example.com` and `forums.example.com` are siteaccesses (or installations) on one database. No
exp_sso setting at all; every site:

`site.ini`

```ini
[Session]
SessionNameHandler=custom
SessionNamePrefix=exampleSESSID
SessionNamePerSiteAccess=disabled
CookieDomain=.example.com
CookiePath=/
CookieSecure=true
CookieHttponly=true
CookieSameSite=Lax
# separate installations on several servers: the database handler (or a shared Valkey, see SHARED-SESSION.md)
Handler=ezpSessionHandlerDB
```

`mailpreferences.ini` (separate installations only: the same value on every site; one installation has one file)

```ini
[SecretSettings]
TokenSecret=<copy the value the first site generated>
```

Check on each site:

```bash
./console ext:exp_sso:session-check
# separate installations: the "site secret fingerprint" lines must be equal everywhere
```

The visitor signs in at `https://login.example.com/user/login` (or any of the three) and is signed in on all of them;
`/user/logout` on any of them signs out everywhere.

## Example 2: three installations, own databases, hives (mode B + C iii)

`login.example.com` holds the accounts. `example.com` gets them pushed (hive); `forums.example-forums.net` gets each
user on first sign-in (pull) and checks silently whether a new visitor is signed in.

Once, anywhere:

```bash
./console ext:exp_sso:key generate --kid=k2026a --file=/etc/exp_sso/k2026a.key
scp /etc/exp_sso/k2026a.key example-server:/etc/exp_sso/
scp /etc/exp_sso/k2026a.key forums-server:/etc/exp_sso/
# on each server: chown root:<web group> /etc/exp_sso/k2026a.key; chmod 0640 /etc/exp_sso/k2026a.key
```

**login.example.com** `exp_sso.ini`

```ini
[GeneralSettings]
PublicHost=login.example.com

[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2026a

[IssuerSettings]
Enabled=enabled
Members[]
Members[]=example.com
Members[]=forums.example-forums.net
TokenTTL=60
LogoutChain=enabled
LogoutBroadcast=enabled

[HiveSenderSettings]
Enabled=enabled
BroadcastOnPublish=enabled
SendPasswordHash=enabled
Attributes[]
Attributes[]=first_name
Attributes[]=last_name
```

```bash
./console ext:exp_sso:schema --install
./console ext:exp_sso:hive add example.com --url=https://example.com/expsso/hive --kid=k2026a
./console ext:exp_sso:hive test example.com
./console ext:exp_sso:hive push all && ./console ext:exp_sso:cron
# and the cron part every minute: php runcronjobs.php -q expsso
```

**example.com** `exp_sso.ini`

```ini
[GeneralSettings]
PublicHost=example.com

[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2026a

[MemberSettings]
Enabled=enabled
Issuer=login.example.com
IssuerURL=https://login.example.com
UserMatch=remote_id
UnknownUser=refuse
FollowLogout=enabled

[HiveReceiverSettings]
Enabled=enabled
Sender[]
Sender[login.example.com]=k2026a
UserParentNodeID=12
ActingUserID=14
```

**forums.example-forums.net** `exp_sso.ini`

```ini
[GeneralSettings]
PublicHost=forums.example-forums.net

[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2026a

[MemberSettings]
Enabled=enabled
Issuer=login.example.com
IssuerURL=https://login.example.com
# server to server through the private network (optional)
IssuerServerURL=https://login.internal.example.com
UserMatch=remote_id
UnknownUser=pull
AutoCheck=enabled
```

On both members: `./console ext:exp_sso:schema --install`, and the cron part once an hour (clean-up).

What happens:

| Visitor does | Result |
|---|---|
| opens `forums…/topic/7`, signed in nowhere | one silent round trip through the login site, back on `/topic/7` as a guest (not asked again for 30 minutes) |
| clicks *Sign in* on `example.com` (`/expsso/login?r=/news`) | the login site's sign-in form; after it, back on `example.com/news`, signed in there and on the login site |
| opens `forums…` while signed in | silently signed in; the forum account is created from the login site's profile on the first visit |
| changes the e-mail on the login site | `example.com` gets `user.update` within a minute |
| an administrator disables the account on the login site | `example.com` gets `user.disable`, its sessions there end; tokens for the user are no longer issued |
| clicks *Sign out everywhere* on any site | signed out on all three; sessions on other devices on `example.com` end too (`user.logout`) |

## Example 3: two domains, one database (mode B + C i)

`login.example.com` and `shop.example-store.net` are two siteaccesses (or installations) on one database, on
different domains, so no shared cookie is possible. The token carries the user's id.

**login.example.com** `exp_sso.ini`: as in example 2, with `Members[]=shop.example-store.net` and no hive settings.

**shop.example-store.net** `exp_sso.ini`

```ini
[GeneralSettings]
PublicHost=shop.example-store.net

[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2026a

[MemberSettings]
Enabled=enabled
Issuer=login.example.com
IssuerURL=https://login.example.com
UserMatch=id
UnknownUser=refuse
```

When both are siteaccesses of one installation, put each block into its siteaccess's `exp_sso.ini.append.php` and the
shared keys into `settings/override`.

## Example 4: syndication for the accounts (mode B + C ii)

The members import the login site's *Members* subtree with `se7enxweb/syndication` (see
[USER-SYNC.md](USER-SYNC.md#ii-syndication-over-soap) for the feed and import steps). exp_sso then only carries the
sign-in:

```ini
; a member's exp_sso.ini
[MemberSettings]
Enabled=enabled
Issuer=login.example.com
IssuerURL=https://login.example.com
UserMatch=remote_id
UnknownUser=pull          ; users who sign in before the next import
```

## Example 5: links in the page layout

```smarty
{* sign in / sign out everywhere, with the current page as the return path *}
{include uri='design:expsso/links.tpl'}

{* or by hand, on a member site *}
{if $current_user.is_logged_in}
    <a href={'/expsso/logout?r=/'|ezurl}>Sign out everywhere</a>
{else}
    <a href={concat( '/expsso/login?r=', $module_result.uri|rawurlencode )|ezurl}>Sign in</a>
{/if}

{* on the login site *}
<a href={'/expsso/logout'|ezurl}>Sign out everywhere</a>
```

A silent check on a single page (instead of `AutoCheck`):

```html
<a href="/expsso/check?r=%2Fmembers">Members area</a>
```

## Example 6: rotating a key

```bash
# 1. everywhere: a new key next to the old one
./console ext:exp_sso:key generate --kid=k2027a --file=/etc/exp_sso/k2027a.key     # once, then copy the file
```

```ini
; 2. every site: list both
[KeySettings]
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
KeyFile[k2027a]=/etc/exp_sso/k2027a.key
CurrentKey=k2026a
```

```ini
; 3. the login site: sign with the new one (members accept both); members: CurrentKey=k2027a for their pulls
CurrentKey=k2027a
```

```bash
# 4. the hives: their key too; hive receivers list the new key id for the sender
./console ext:exp_sso:hive add example.com --url=https://example.com/expsso/hive --kid=k2027a
# 5. a day later: remove k2026a from every site and delete its file
```

## The proof run

Before the 1.0.0 release (2026-12-13) every mode was run end to end on three throwaway Exponential 6.0.15
installations of the kernel's clean data, each with its own SQLite database, served by PHP 8.5's built-in web server:

| Host | Role |
|---|---|
| `login.example.test:8080` | login site (issuer, hive sender) |
| `example.test:8080` | member, hive (`UnknownUser=refuse`, users pushed) |
| `forums.example.test:8080` | member (`UnknownUser=pull`, `AutoCheck=enabled`) |

A real browser (Playwright 1.52, Chromium 136) mapped the three names to local addresses and signed in, out and
around; the extension's own console commands registered the hive, ran the cron part and issued test tokens; a helper
signed tokens with a past or future time with the real key to test the time checks. Users `jane` and `bob` were created
on the login site with the kernel's content API. The sites were removed afterwards.

**Phase 1: token handoff, hives, pull, attacks (60 of 60 passed)**

- hive registered, signed ping answered, users delivered by the cron part without failures
- `jane` created on `example.test` by the hive with the login site's remote id and password hash; `admin` never sent
  (`ExcludedLogins`); a second cron run sent nothing
- AutoCheck: an anonymous visit to `forums` went through the login site and came back anonymous, with the marker cookie
- starting on `example.test`, *Sign in* led to the login site's form; after signing in the browser was back on the
  member page, signed in on both sites
- signed in on the login site, `/expsso/login` on `example.test` came back to the return path signed in as `jane`
- the silent check on `forums` signed `jane` in and created her there by pull, with the same remote id
- refused: claims changed (`bob` to `jane`) with the original signature (`signature`); a changed signature; the same
  token a second time (`replay`, and no sign-in); a correctly signed but expired token (`exp`); a token issued in the
  future (`iat`); a token for `example.test` sent to `forums` (`aud`); a logout token used to sign in
- accepted: a valid token once (`bob`, created by pull); a token 20 s past its expiry inside `ClockSkew=30`
- return paths `https://evil.example.net/`, `//evil.example.net/`, `/\evil.example.net`, `/%2F%2Fevil.example.net`
  and `javascript:alert(1)` all ended on `/`; the issue view refused a host outside `Members[]` (400); the member's
  sign-in link kept the return path local
- the hive followed an e-mail and name change; refused a wrong signature and an unsigned request (401); the profile
  endpoint refused an unsigned request (401)
- sign-out everywhere from the login site: the chain ended on the login site, signed out on all three, and a second
  browser ("another device") signed in on `example.test` was signed out by the hive event `user.logout`
- sign-out started on `forums`: back on `forums`, signed out on all three
- disabling `jane` on the login site (in `user/setting`, no publish) reached `example.test` through the reconcile
  sweep; a valid token for her was refused there (`disabled`); the login site issued none; enabling her again was sent
  as a new event
- the accept view answered 429 after its budget; the log has accept, refuse and rate limit entries
- no token appeared in `exp_sso.log` or in the kernel's audit trail, which recorded the `access.expsso.*` events

**Phase 2: shared session (10 of 10 passed)**

All three sites on one database, one session store, `CookieDomain=.example.test`, the same site secret; exp_sso's
flows switched off.

- `session-check`: one cookie name, domain and store; the only finding was `CookieSecure=false` (the test
  installations ran on http); the three installations showed the same site secret fingerprint
- one session cookie for `.example.test`, HttpOnly, SameSite=Lax
- signed in on the login site, then signed in on `forums.example.test` and `example.test` without any token
- the kernel's `/user/logout` on `forums` signed out on the login site and on `example.test`

Found while preparing it, and documented in [SHARED-SESSION.md](SHARED-SESSION.md): with a site secret of its own,
each installation ended the shared session on its first request (the kernel's password stamp).

**Phase 3: different hosts, one database (6 of 6 passed)**

`example.test` on the login site's database with `UserMatch=id`, its own host-only cookie.

- signed in on the login site as `bob`, `/expsso/login` on `example.test` signed in the same user id
- `admin` (in `ExcludedLogins[]`): no token issued, not signed in on `example.test`
- sign-out everywhere signed out on both

**Also**

- `php tests/run.php`: 43 of 43 on PHP 7.4.33, 8.0.30 and 8.5.13
- `share/request-shield/exp_sso.rules` with request-shield's `exponential.rules`: `request-shield test` 169 of 169
- `php -l` of every file on PHP 7.4 and 8.5; the tables created by `schema --install` on SQLite; the SQL of MySQL,
  PostgreSQL, SQLite and Oracle generated by the kernel's schema handlers
