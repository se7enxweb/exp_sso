# Configuration reference: exp_sso.ini

[Documentation index](README.md) | [Project README](../README.md)

Every setting of exp_sso, with its default, the values it accepts, and an example. The defaults live in
`extension/exp_sso/settings/exp_sso.ini.append.php`, where each one is also commented. **Never edit that file**: put
your values in `settings/override/exp_sso.ini.append.php`, or in a siteaccess's `exp_sso.ini.append.php` when one
installation plays several roles (for example a login siteaccess and member siteaccesses).

## Contents

- [How settings are read](#how-settings-are-read)
- [GeneralSettings](#generalsettings)
- [KeySettings](#keysettings)
- [IssuerSettings](#issuersettings-the-login-site) (the login site)
- [MemberSettings](#membersettings-a-member-site) (a member site)
- [HiveSenderSettings](#hivesendersettings-the-login-site) (the login site)
- [HiveReceiverSettings](#hivereceiversettings-a-hive) (a hive)
- [SecuritySettings](#securitysettings) (every site)
- [What the extension adds to other settings files](#what-the-extension-adds-to-other-settings-files)
- [Minimal configurations by role](#minimal-configurations-by-role)

## How settings are read

- A flag is on only when its value is exactly `enabled`; any other value, including an empty one, means off. Two
  settings work the other way round because they protect something when in doubt: `[SecuritySettings] RequireHttps`
  and `[GeneralSettings] LogFile` are off only with exactly `disabled`.
- Numbers that are not numeric fall back to the default; several numbers are limited to a range (stated below) so a
  typo cannot switch a protection off.
- In lists and hashes, empty entries are ignored. Start a list with an empty `Name[]` line to replace the defaults
  instead of adding to them.
- Host names are compared in lower case, without a trailing dot and without the default ports `:443` and `:80`. Any
  other port is part of the host (`login.example.test:8080`).
- Settings are read per request; after changing them clear the INI cache (`php bin/php/ezcache.php --clear-tag=ini`)
  and, on Exponential Velocity, restart the workers.

## GeneralSettings

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `PublicHost` | (empty: the request's host) | a host, with a port when it is not 80/443 | The host name the other sites use for this installation: the `iss` of the tokens it issues, the default audience it accepts, the sender name of its signed requests. Set it whenever a proxy, load balancer or CLI run could see another host. |
| `PublicScheme` | `https` | `https`, `http` | The scheme of this installation's public URL. `http` only for a local test, together with `RequireHttps=disabled`. |
| `PublicPathPrefix` | (empty) | a path | The siteaccess path when the siteaccess is matched by URI (`/forum`); empty for host matching. |
| `LogFile` | `enabled` | `enabled`, `disabled` | Also write every SSO event to `var/log/exp_sso.log`. The kernel's audit trail gets them regardless, when it exists. |

```ini
[GeneralSettings]
PublicHost=forums.example.com
PublicPathPrefix=/community
```

## KeySettings

Keys are **never** written into an INI file. This group only says which keys exist and where to read them.

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `Secret[<kid>]` | (none) | a secret store name, or `env:<VARIABLE>` | The key's name in the kernel's secret store (`expSecrets`, Exponential 6.0.15 or later: a row of Setup > Secrets, an environment variable, or `secrets.ini`). Tried first. |
| `KeyFile[<kid>]` | (none) | an absolute path, or a path relative to the installation | A file holding the key on its first line, mode 0600 (or 0640 with the web server's group), outside the document root. Used when there is no `Secret[]` for the key id, or the secret store cannot provide it. |
| `CurrentKey` | (empty) | a listed key id | The key id new tokens and requests are signed with. Every listed key is accepted for verification. |

A key id is 1 to 32 characters of `A-Z a-z 0-9 _ . -`. A key must be at least 32 bytes; a shorter one is ignored with
a warning in the log. `./console ext:exp_sso:key generate` creates 32 random bytes as 64 hex characters.

```ini
[KeySettings]
# the current key, from the secret store
Secret[k2027a]=exp_sso_k2027a
# the previous key, still accepted during a rotation
KeyFile[k2026a]=/etc/exp_sso/k2026a.key
CurrentKey=k2027a
```

## IssuerSettings (the login site)

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `Enabled` | `disabled` | `enabled`, `disabled` | This installation is a login site: it answers `/expsso/issue`, `/expsso/logout` (sign-out everywhere) and `/expsso/profile`, and can send hive events. |
| `Members[]` | (none) | host names | The member sites. A token is only ever issued for one of these hosts, which is what keeps the issue view from being an open redirect. |
| `MemberURL[<host>]` | `https://<host>` | a base URL (scheme, host, port, path; no query) | A member's base URL when it is not `https://<host>`. Must be https unless `RequireHttps=disabled`. |
| `MemberKey[<host>]` | `CurrentKey` | a listed key id | A key of its own for a member, so a member's key opens only that member. The member then sets `IssuerKey` to the same id. |
| `TokenTTL` | `60` | 5 to `MaxTokenLifetime` (seconds) | How long a token is valid. The browser uses it on the very next request; keep it short. |
| `LogoutChain` | `enabled` | `enabled`, `disabled` | Sign-out everywhere walks the browser through every member's `/expsso/logout`. A top-level redirect chain, so it works with `SameSite=Lax` cookies. With many members, consider `disabled` and rely on the hive event. |
| `LogoutBroadcast` | `enabled` | `enabled`, `disabled` | Sign-out everywhere also sends the hive event `user.logout` to every hive, which ends the user's sessions there even on other devices. Needs `[HiveSenderSettings] Enabled`. |
| `LoginURI` | `/user/login` | a path of this site | Where the issue view sends a visitor who is not signed in. The kernel's `RedirectAfterLogin` brings them back afterwards. |

```ini
[IssuerSettings]
Enabled=enabled
Members[]
Members[]=example.com
Members[]=forums.example.com
Members[]=shop.example.net
MemberURL[shop.example.net]=https://shop.example.net/store
MemberKey[shop.example.net]=k2027shop
```

## MemberSettings (a member site)

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `Enabled` | `disabled` | `enabled`, `disabled` | This installation accepts tokens at `/expsso/accept/<token>` and answers `/expsso/login`, `/expsso/check` and `/expsso/logout`. |
| `Issuer` | (empty) | a host | The login site's host: the `iss` every token must carry. Must equal the login site's `PublicHost`. |
| `IssuerURL` | `https://<Issuer>` | a base URL | The login site's base URL for the browser (scheme, host, port, siteaccess path). |
| `IssuerServerURL` | `IssuerURL` | a base URL | The login site's base URL for server-to-server requests (the profile pull) when it differs: an internal address behind a load balancer or on a private network. |
| `IssuerKey` | `CurrentKey` | a listed key id | The key id the login site uses for this member (its `MemberKey[]`). Also the key this member signs its profile pulls with. |
| `Audiences[]` | `PublicHost` | hosts | The hosts a token may be for. List several while a site answers on two names. |
| `UserMatch` | `remote_id` | `remote_id`, `id`, `login`, `email` | How the token's user is found here. `remote_id` works across installations. `id` only when the sites share the user tables. `email` only where the login site verifies addresses. |
| `UnknownUser` | `refuse` | `refuse`, `pull`, `create` | What happens when the token names a user this site does not know: refuse the sign-in; fetch the profile from the login site (signed request to `/expsso/profile`) and create the user; or create the user from the token's claims alone (login, e-mail; no usable password). |
| `UserParentNodeID` | `12` | a node id | Where users created by `pull` or `create` go (12 is "Members" in a fresh installation). |
| `UserClassIdentifier` | `user` | a class identifier | The content class of new users. |
| `AutoCheck` | `disabled` | `enabled`, `disabled` | Silent sign-in on the first GET page view of an anonymous browser (not for skipped paths and agents, not for requests without a user agent). `disabled`: only where a page links to `/expsso/check`. |
| `AutoCheckInterval` | `1800` | 60 or more (seconds) | How long a browser that a check found anonymous is not sent through the check again (the `expsso_checked` cookie). |
| `AutoCheckSkipPaths[]` | `/user/`, `/content/download/`, `/ezjscore/`, `/layout/` | path prefixes | Paths that never start an automatic check. `/expsso/` and `/user/` are always skipped. |
| `AutoCheckSkipAgents[]` | `bot`, `crawl`, `spider`, `slurp`, `curl`, `wget`, `python` | substrings, case-insensitive | User agents that never get an automatic check. |
| `DefaultReturnURI` | `/` | a path | Where to go after a sign-in or sign-out when no return path was given or it was refused. |
| `FollowLogout` | `enabled` | `enabled`, `disabled` | End a session signed in by SSO when the login site reported a sign-out of the user after it (hive `user.logout` or the logout chain). Checked on the next request of that session. |

```ini
[MemberSettings]
Enabled=enabled
Issuer=login.example.com
IssuerURL=https://login.example.com
IssuerServerURL=https://10.0.0.5
UserMatch=remote_id
UnknownUser=pull
AutoCheck=enabled
AutoCheckSkipPaths[]=/api/
AutoCheckSkipAgents[]=monitoring
```

## HiveSenderSettings (the login site)

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `Enabled` | `disabled` | `enabled`, `disabled` | Push user events to the hives registered with `./console ext:exp_sso:hive add` (table `expsso_hive`, not the INI file). |
| `BroadcastOnPublish` | `enabled` | `enabled`, `disabled` | Queue a `user.create` or `user.update` when a user object is published. |
| `UserClassIdentifiers[]` | `user` | class identifiers | The classes whose objects are users. |
| `Attributes[]` | `first_name`, `last_name` | attribute identifiers | Attributes sent with each event besides the account (login, e-mail, enabled), as their text value. |
| `SendPasswordHash` | `disabled` | `enabled`, `disabled` | Send the password hash and its type with hive events and profile pulls, so the user can also sign in with the password on the member. The receiving site takes over only the portable hash types (`bcrypt`, `php_default`, `md5_user`, `md5_password`); for any other type (a site-bound `md5_site` hash, for example) an existing account keeps its own password and a new one gets an unusable random one. `disabled`: members get accounts usable only through SSO. |
| `MaxAttempts` | `8` | 1 or more | Delivery attempts before an event is given up. |
| `Timeout` | `10` | 1 or more (seconds) | Timeout of one delivery request. |
| `BatchSize` | `200` | 1 or more | Events delivered per run of the cron part. |
| `RetryBase` | `60` | 1 or more (seconds) | Waiting time before attempt n is `RetryBase * 2^(n-1)` ... |
| `RetryMax` | `21600` | `RetryBase` or more (seconds) | ... but at most `RetryMax` (6 hours). |
| `Reconcile` | `enabled` | `enabled`, `disabled` | The cron part compares every user with what was last sent (account, enabled, attributes) and queues the differences, catching changes no publish announced (an account disabled in `user/setting`). |

A delivery answered with 4xx (except 408 and 429) is a permanent refusal and the event is given up at once; other
failures are retried. A hive that does not answer or answers 5xx is skipped for the rest of the run.

## HiveReceiverSettings (a hive)

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `Enabled` | `disabled` | `enabled`, `disabled` | Accept signed user events at `/expsso/hive`. |
| `Sender[<host>]` | (none) | `<login site host>=<kid>` | The senders this hive trusts, with the key id each signs with. Requests from any other host are refused (401). |
| `Events[]` | `user.create`, `user.update`, `user.disable`, `user.enable`, `user.logout` | event names | The events applied. Others are refused. |
| `UserParentNodeID` | `12` | a node id | Where new users are created. |
| `UserClassIdentifier` | `user` | a class identifier | The class of new users. |
| `ActingUserID` | `14` | a user id | The user (an administrator; 14 in a fresh installation) as whom user objects are created and changed. Also used for users created by `[MemberSettings] UnknownUser=pull` or `create`. |

```ini
[HiveReceiverSettings]
Enabled=enabled
Sender[login.example.com]=k2027a
# do not let the login site disable accounts here:
Events[]
Events[]=user.create
Events[]=user.update
Events[]=user.logout
```

## SecuritySettings

| Setting | Default | Values | Meaning |
|---|---|---|---|
| `RequireHttps` | `enabled` | `enabled`, `disabled` | Refuse member, login site and hive URLs that are not https. Only exactly `disabled` turns it off; never in production. |
| `ClockSkew` | `30` | 0 to 600 (seconds) | The clock difference allowed between servers, for tokens and signed requests. |
| `MaxTokenLifetime` | `300` | 10 to 3600 (seconds) | The longest `exp - iat` a token may claim; also the upper limit of `TokenTTL`. |
| `AllowedReturnHosts[]` | (none) | hosts | Hosts an absolute return URL may name, besides the kernel's `site.ini [SiteSettings] AllowedRedirectHosts` and the siteaccess hosts. Needs a kernel with `eZRedirectManager::unsafeReason()` (6.0.15); older kernels accept paths of the site only. |
| `ExcludedLogins[]` | `admin` | logins, case-insensitive | Accounts that never sign in by single sign-on (no token issued, none accepted) and are never sent to hives. |
| `RateLimit[<view>]` | `accept` 30/300, `check` 60/300, `issue` 60/300, `hive` 600/60, `profile` 120/60 | `<requests>/<seconds>` | Requests per fixed window per client address and view. `0/0` turns a limit off. |
| `NonceRetentionDays` | `2` | 1 or more (days) | Days used token nonces are kept. Never less than a token can live, whatever the value. |
| `EventRetentionDays` | `30` | 1 or more (days) | Days received event ids and delivered outbox events are kept. Long enough to make a late retry idempotent. |

```ini
[SecuritySettings]
ClockSkew=30
ExcludedLogins[]
ExcludedLogins[]=admin
ExcludedLogins[]=webmaster
RateLimit[accept]=60/300
```

## What the extension adds to other settings files

Nothing in these files switches a flow on; they register the extension's parts with the kernel.

| File | Lines | Why |
|---|---|---|
| `site.ini` | `[UserSettings] SingleSignOnHandlerArray[]=ExpSso` | the kernel's single sign-on hook: `?expsso_token=<token>` on any page is handed to the accept view (class `eZExpSsoSSOHandler`) |
| `site.ini` | `[RoleSettings] PolicyOmitList[]=expsso/<view>` for all seven views | the views check their own signed input; no policy needed |
| `site.ini` | `[SiteAccessSettings] AnonymousAccessList[]=expsso/<view>` for all seven views | reachable on siteaccesses with `RequireUserLogin=true` |
| `site.ini` | `[Event] Listeners[]=request/input@expSsoService::requestInput` | hides tokens from the request URL; `FollowLogout` and `AutoCheck` |
| `site.ini` | `[Event] Listeners[]=content/publish@expSsoHive::publishListener` | queues hive events when a user is published |
| `module.ini` | `ExtensionRepositories[]=exp_sso`, `ModuleList[]=expsso` | the module |
| `design.ini` | `DesignExtensions[]=exp_sso` | the templates `expsso/error.tpl`, `expsso/links.tpl` |
| `audit.ini` | `[AuditEventSettings] Branches[exp_sso]=expSsoAuditBranch` | the audit names `access.expsso.*` |
| `cronjob.ini` | `ExtensionDirectories[]=exp_sso`, `[CronjobPart-expsso] Scripts[]=expsso.php` | the cron part `expsso` |

## Minimal configurations by role

| Role | Groups to set |
|---|---|
| login site | `[GeneralSettings] PublicHost`, `[KeySettings]`, `[IssuerSettings] Enabled, Members[]` |
| login site with hives | the above, plus `[HiveSenderSettings] Enabled` and `hive add` per member, and the cron part every minute |
| member | `[GeneralSettings] PublicHost`, `[KeySettings]`, `[MemberSettings] Enabled, Issuer, IssuerURL` |
| member that is a hive | the above, plus `[HiveReceiverSettings] Enabled, Sender[]` |
| mode A only | nothing in `exp_sso.ini`; `site.ini [Session]` as in [SHARED-SESSION.md](SHARED-SESSION.md) |

Complete files for each are in [EXAMPLES.md](EXAMPLES.md).
