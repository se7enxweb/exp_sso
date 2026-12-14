# Configuration: exp_sso.ini

The defaults are in `extension/exp_sso/settings/exp_sso.ini.append.php` (every line commented there). Put your values
in `settings/override/exp_sso.ini.append.php`, or in a siteaccess's `exp_sso.ini.append.php` when one installation
has several roles. The extension also adds lines to `site.ini`, `module.ini`, `design.ini`, `audit.ini` and
`cronjob.ini` (listed at the end); nothing there switches a flow on.

## [GeneralSettings]

| Setting | Default | Meaning |
|---|---|---|
| `PublicHost` | (the request's host) | The host name the other sites use for this installation: the `iss` of its tokens, the `aud` it accepts, the sender of its signed requests. Set it behind a proxy or load balancer, and include a non-standard port (`login.example.test:8080`). |
| `PublicScheme` | `https` | `http` only for a local test (with `RequireHttps=disabled`). |
| `PublicPathPrefix` | (empty) | The siteaccess path when the siteaccess is matched by URI (`/forum`). |
| `LogFile` | `enabled` | Also write `var/log/exp_sso.log`. |

## [KeySettings]

| Setting | Default | Meaning |
|---|---|---|
| `Secret[<kid>]` | (none) | The name of the key in the kernel's secret store (`expSecrets`: Setup > Secrets, `env:VARIABLE`, `secrets.ini`). |
| `KeyFile[<kid>]` | (none) | A file holding the key on its first line (absolute, or relative to the installation; 0600). |
| `CurrentKey` | (empty) | The key id new tokens and requests are signed with. Every listed key is accepted. |

A key id is 1 to 32 characters of `A-Z a-z 0-9 _ . -`; a key is at least 32 bytes.

## [IssuerSettings] (the login site)

| Setting | Default | Meaning |
|---|---|---|
| `Enabled` | `disabled` | This installation issues tokens. |
| `Members[]` | (none) | The member hosts. A token is only ever issued for one of them. |
| `MemberURL[<host>]` | `https://<host>` | A member's base URL when it differs (scheme, port, siteaccess path). |
| `MemberKey[<host>]` | `CurrentKey` | A key id of its own for a member. |
| `TokenTTL` | `60` | Seconds a token is valid (5 to `MaxTokenLifetime`). |
| `LogoutChain` | `enabled` | Sign-out everywhere visits every member's logout view. |
| `LogoutBroadcast` | `enabled` | Sign-out everywhere also sends `user.logout` to the hives. |
| `LoginURI` | `/user/login` | Where the issue view sends a visitor who is not signed in. |

## [MemberSettings] (a member site)

| Setting | Default | Meaning |
|---|---|---|
| `Enabled` | `disabled` | This installation accepts tokens. |
| `Issuer` | (empty) | The login site's host: the `iss` every token must carry. |
| `IssuerURL` | `https://<Issuer>` | The login site's base URL, for the browser. |
| `IssuerServerURL` | `IssuerURL` | The login site's base URL for server to server requests (an internal address). |
| `IssuerKey` | `CurrentKey` | The key id the login site uses for this member. |
| `Audiences[]` | `PublicHost` | The hosts a token may be for. |
| `UserMatch` | `remote_id` | How the token's user is found: `remote_id`, `id` (shared user tables), `login`, `email`. |
| `UnknownUser` | `refuse` | A user this site does not know: `refuse`, `pull` (fetch the profile from the login site), `create` (from the token's claims). |
| `UserParentNodeID` | `12` | Where new users go (Members of a fresh installation). |
| `UserClassIdentifier` | `user` | The class of new users. |
| `AutoCheck` | `disabled` | `enabled`: an anonymous browser's first GET page view goes through the silent check. |
| `AutoCheckInterval` | `1800` | Seconds before a browser that was found anonymous is checked again. |
| `AutoCheckSkipPaths[]` | `/user/`, `/content/download/`, `/ezjscore/`, `/layout/` | Path prefixes never checked (`/expsso/` and `/user/` always). |
| `AutoCheckSkipAgents[]` | `bot`, `crawl`, `spider`, `slurp`, `curl`, `wget`, `python` | User agent substrings never checked. |
| `DefaultReturnURI` | `/` | Where to go when a token has no return path. |
| `FollowLogout` | `enabled` | End a session signed in by SSO when the login site reported a sign-out of the user after it. |

## [HiveSenderSettings] (the login site)

| Setting | Default | Meaning |
|---|---|---|
| `Enabled` | `disabled` | Push user events to the registered hives. |
| `BroadcastOnPublish` | `enabled` | Queue an event when a user object is published. |
| `UserClassIdentifiers[]` | `user` | The classes whose objects are users. |
| `Attributes[]` | `first_name`, `last_name` | Attributes sent besides the account (their `toString()` value). |
| `SendPasswordHash` | `disabled` | Send the password hash and its type (bcrypt, php_default, md5_user, md5_password only). |
| `MaxAttempts` | `8` | Attempts before an event is given up. |
| `Timeout` | `10` | Seconds per request. |
| `BatchSize` | `200` | Events per cron run. |
| `RetryBase`, `RetryMax` | `60`, `21600` | Wait before attempt n: `RetryBase * 2^(n-1)`, at most `RetryMax`. |
| `Reconcile` | `enabled` | The cron part compares every user with what was last sent. |

Hives themselves are registered with `./console ext:exp_sso:hive add` (table `expsso_hive`), not in the INI file.

## [HiveReceiverSettings] (a hive)

| Setting | Default | Meaning |
|---|---|---|
| `Enabled` | `disabled` | Accept events at `/expsso/hive`. |
| `Sender[<host>]` | (none) | The trusted senders and their key ids. |
| `Events[]` | all five | The events applied (`user.create`, `user.update`, `user.disable`, `user.enable`, `user.logout`). |
| `UserParentNodeID`, `UserClassIdentifier` | `12`, `user` | Where and as what new users are created. |
| `ActingUserID` | `14` | The user the changes are made as (an administrator). |

## [SecuritySettings]

| Setting | Default | Meaning |
|---|---|---|
| `RequireHttps` | `enabled` | Refuse member, login site and hive URLs that are not https. |
| `ClockSkew` | `30` | Seconds of clock difference allowed (tokens and signed requests). |
| `MaxTokenLifetime` | `300` | The longest `exp - iat` a token may claim. |
| `AllowedReturnHosts[]` | (none) | Hosts an absolute return URL may name (besides the kernel's `AllowedRedirectHosts`). |
| `ExcludedLogins[]` | `admin` | Logins that never sign in or travel by single sign-on. |
| `RateLimit[<view>]` | `accept` 30/300, `check` 60/300, `issue` 60/300, `hive` 600/60, `profile` 120/60 | Requests per seconds per client address; `0/0` turns a limit off. |
| `NonceRetentionDays` | `2` | Days used nonces are kept (always longer than a token can live). |
| `EventRetentionDays` | `30` | Days received event ids and delivered events are kept. |

## What the extension adds to other settings files

| File | Lines | Why |
|---|---|---|
| `site.ini` | `[UserSettings] SingleSignOnHandlerArray[]=ExpSso` | the kernel's SSO hook (`?expsso_token=` on any page) |
| `site.ini` | `[RoleSettings] PolicyOmitList[]=expsso/…`, `[SiteAccessSettings] AnonymousAccessList[]=expsso/…` | the views check their own input; reachable on members-only sites |
| `site.ini` | `[Event] Listeners[]=request/input@expSsoService::requestInput`, `content/publish@expSsoHive::publishListener` | FollowLogout and AutoCheck; queueing hive events |
| `module.ini` | `ModuleList[]=expsso` | the module |
| `design.ini` | `DesignExtensions[]=exp_sso` | the templates |
| `audit.ini` | `Branches[exp_sso]=expSsoAuditBranch` | the audit names |
| `cronjob.ini` | `[CronjobPart-expsso]` | the cron part |
