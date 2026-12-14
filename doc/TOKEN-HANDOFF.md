# Mode B: the signed one-time token handoff

[Documentation index](README.md) | [Project README](../README.md)

The login site and the member sites keep their own cookies and may live on any domains. When a member site needs to
know who the visitor is, it sends the browser to the login site, which answers with a short-lived, single-use, signed
token for exactly that member site. The member checks it and signs the user in with the kernel's own sign-in.

## The roles

| | Login site (`[IssuerSettings]`) | Member site (`[MemberSettings]`) |
|---|---|---|
| Views | `expsso/issue`, `expsso/logout`, `expsso/profile` | `expsso/login`, `expsso/check`, `expsso/accept/<token>`, `expsso/logout` |
| Knows | its members (`Members[]`) and their keys | its login site (`Issuer`, `IssuerURL`) and the key |
| Stores | hive outbox and user state (only with hives) | used nonces, sign-out epochs |

One installation can be both (a member of one group and the login site of another), and a login site can also be a
member of a shared session (mode A).

## Setup

The same key on both sides (see [SECURITY.md](SECURITY.md#keys)):

```bash
./console ext:exp_sso:key generate --kid=k2026a --file=/etc/exp_sso/k2026a.key   # once; copy the file to every site
```

Login site, `settings/override/exp_sso.ini.append.php`:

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
# a member reached at another URL than https://<host> (a port, a siteaccess path):
#MemberURL[forums.example-forums.net]=https://forums.example-forums.net/community
TokenTTL=60
LogoutChain=enabled
```

Each member site:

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
UserMatch=remote_id
UnknownUser=pull
AutoCheck=disabled
FollowLogout=enabled
```

## Signing in

A link on the member site starts it:

```html
<a href="/expsso/login?r=/forum/topic/7">Sign in</a>
```

```smarty
{* or, with the current page as the return path: *}
{include uri='design:expsso/links.tpl'}
```

1. `forums…/expsso/login?r=/forum/topic/7` sends the browser to
   `https://login.example.com/expsso/issue?aud=forums.example-forums.net&r=%2Fforum%2Ftopic%2F7`.
2. The issue view checks that `aud` is one of `Members[]` (the token can only ever go there, so the view is not an open
   redirect).
   - The visitor is not signed in: the view keeps the request in the session, sets the kernel's `RedirectAfterLogin`
     and sends the visitor to `/user/login` (`LoginURI`). After the sign-in (with its second step, when 2FA is on) the
     kernel's login view comes back to the issue view.
   - The visitor is signed in: the view signs a token for `forums.example-forums.net` and redirects to
     `https://forums.example-forums.net/expsso/accept/<token>?r=%2Fforum%2Ftopic%2F7`.
3. The accept view verifies the token (below), finds the user, checks the account is enabled and not locked, calls
   `eZUser::loginCurrent()`, sends the kernel's `is_logged_in` cookie (so no front cache answers the signed-in visitor
   with an anonymous page) and redirects to `/forum/topic/7`, a path of its own site; anything else becomes `/`.

A member that receives a token on any other URL (`/forum?expsso_token=<token>`) hands it to the accept view through the
kernel's single sign-on hook, `SingleSignOnHandlerArray[]=ExpSso` (class `eZExpSsoSSOHandler`), so the token never
stays in the address bar.

## Silent sign-in

`/expsso/check?r=<path>` on a member goes through the login site without showing anything: signed in there, the
visitor comes back signed in; not signed in, the login site answers with a signed "anonymous" token and the visitor
comes back as a guest. A cookie (`expsso_checked`, `AutoCheckInterval` seconds) keeps the browser from being sent
again on every page.

With `AutoCheck=enabled` the member does this by itself for the first page view of an anonymous browser: GET requests
only, never for `/user/`, `/expsso/` or the paths in `AutoCheckSkipPaths[]`, never for user agents in
`AutoCheckSkipAgents[]` (bots, crawlers, command line tools). The cost is one extra round trip for a new visitor;
leave it off on pages that must be as fast as possible for anonymous visitors and link to `/expsso/check` instead.

## Signing out everywhere

From the login site: `/expsso/logout?r=<where to end>`. From a member: `/expsso/logout?r=<path>`, which signs out
there and continues at the login site.

1. The login site queues the hive event `user.logout` for the user and delivers it at once (with
   `[HiveSenderSettings] Enabled`), records the sign-out, and signs the user out (`eZUser::logoutCurrent()`).
2. With `LogoutChain=enabled`, the browser visits each member's `/expsso/logout/<logout token>` in turn: a top-level
   redirect, so the member's own cookie is sent (SameSite=Lax), the member signs out and redirects to the next step on
   the login site (signed with the login site's key, so the chain cannot be bent elsewhere).
3. The chain ends at `r`: a path of the login site or a page of a member site; anything else ends at `/`.

Sessions on other devices end through the hive event: the member ends the user's sessions with the kernel's session
tracker (`expUserSessionTracker::revokeAll()`, 6.0.15) or session handler, and records a sign-out time; with
`FollowLogout=enabled` any session of that user signed in by SSO before that time ends on its next request.

The kernel's own `/user/logout` signs out only on the site it runs on; link to `/expsso/logout` for the "everywhere"
behavior.

## The token

```
base64url( JSON claims ) "." base64url( HMAC-SHA256( "expsso1." + part one, key ) )
```

| Claim | Meaning | Checked by the member |
|---|---|---|
| `v` | format, `1` | must be 1 |
| `kid` | key id | must be a key this site lists (`IssuerKey`, or another of `[KeySettings]` during a rotation) |
| `typ` | `login`, `anon` or `logout` | must be the kind the view expects |
| `iss` | the login site's host | must be `Issuer` |
| `aud` | the member's host | must be this site (`Audiences[]`, else `PublicHost`) |
| `iat`, `exp` | issued, expires (unix seconds) | `iat <= now + ClockSkew`, `exp >= now - ClockSkew`, `exp - iat <= MaxTokenLifetime` |
| `jti` | 128-bit random nonce | stored in `expsso_nonce`; a second use is refused (`replay`) |
| `uid`, `urid`, `login`, `email` | the user (`login` tokens) | used by `UserMatch` |
| `ret` | the next step (`logout` tokens) | must start with the login site's URL |

The signature is compared in constant time, keys shorter than 32 bytes are never used, and a token longer than 4 KB is
refused before it is decoded. The token is never written to a log: exp_sso's log names it by its `jti`, and the accept
and logout views hide it from the request URL before anything records the request.

## When a token is refused

The member shows a page with the reason (403) and a link to try again. The reasons are listed in
[TROUBLESHOOTING.md](TROUBLESHOOTING.md#refusal-reasons).
