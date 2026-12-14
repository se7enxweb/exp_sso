# Security model of exp_sso

[Documentation index](README.md) | [Project README](../README.md)

This page describes how exp_sso protects your sites and what you must do yourself. To **report** a vulnerability, see
the security policy in [SECURITY.md](../SECURITY.md) at the root of the repository (mail security@se7enx.com).

Single sign-on concentrates trust: whoever controls the login site, or its key, can sign in as anyone on every member
site. This page lists what exp_sso protects against, how, and what you have to do yourself.

## Threats and answers

| Threat | Answer |
|---|---|
| **Open redirect** through the sign-in views | The issue view signs tokens only for hosts in `[IssuerSettings] Members[]` (anything else: 400). Return paths go through the kernel's `eZRedirectManager::unsafeReason()` (control characters, backslashes, encoded `//`, other schemes, user info, foreign hosts) and must be paths of the site; an absolute URL only for a host in `AllowedReturnHosts[]` or the kernel's `AllowedRedirectHosts`. Refused paths become `/`. Tested with `https://evil…`, `//evil…`, `/\evil…`, `/%2F%2Fevil…`, `javascript:`. |
| **Forged token** | HMAC-SHA256 over the whole payload with a key of at least 32 bytes; constant-time comparison; a changed claim or signature is refused (`signature`). |
| **Replay** of a token (browser history, a proxy log, a shoulder) | Each token carries a 128-bit nonce; the member stores it on first use (unique key) and refuses a second use (`replay`). Tokens expire after `TokenTTL` (60 s). |
| **A token for one site used on another** | `aud` must be this site; `iss` must be the configured login site; `typ` must match the view (a logout token cannot sign in). |
| **Clock differences** between servers | `ClockSkew` (30 s) on both ends; tokens claiming a lifetime over `MaxTokenLifetime` are refused. Keep NTP running. |
| **Forged hive events or profile requests** | Signed requests (method, path, time, sender, body hash); the sender must be listed with its key; 401 otherwise. |
| **Replayed or repeated hive events** | Timestamp within `ClockSkew`; event ids are stored (`expsso_inbox`), a repeat is answered `duplicate` and not applied. |
| **Account takeover by a hive or a pull** | Users are matched by remote id; an account with the same login or e-mail but another remote id is a `conflict`; `ExcludedLogins[]` (default `admin`) are never signed in or synchronized; a disabled or locked account is never signed in. |
| **CSRF** | Every state-changing step is either a signed token (sign-in, chain sign-out), a signed request (hive), or the kernel's own form with its form token (`ezformtoken`: the sign-in form). The plain `/expsso/logout` link can be triggered by another site, exactly like the kernel's `/user/logout`: it can sign a user out, never in. |
| **Session fixation** | The member signs in with `eZUser::loginCurrent()`, which gives the session a new id. |
| **Brute force and floods** | Per-view rate limits per client address (`RateLimit[]`); the request-shield rules below add a budget before the kernel starts. |
| **Tokens in logs** | exp_sso's log and the kernel's audit trail never see a token: the views hide it from the request URL first. Web server access logs do record URLs; a token found there is single-use and expired within a minute. |
| **Stolen session on a member** | Sign-out everywhere ends it (logout chain, hive `user.logout`, session tracker); disabling the account on the login site ends it within a minute (reconcile sweep, `user.disable`). |

## Keys

- **Generate** with `./console ext:exp_sso:key generate --kid=<kid> --file=<path>` (32 random bytes, hex, written
  0600, never printed) or `--secret=<name>` into the kernel's secret store (`expSecrets`, Exponential 6.0.15).
- **Reference, never embed.** `[KeySettings]` holds key ids and where to find them: `Secret[<kid>]=<name>` (a secret
  store name, or `env:VARIABLE`) or `KeyFile[<kid>]=<path>`. A key value in an INI file or in git is a mistake: anyone
  who can read it can sign in as anyone.
- **Distribute** the file over ssh (scp) to each site's server, mode 0600 (or 0640 with the web server's group),
  outside the document root. `key check` warns about a world-readable key file.
- **Per member, if you like**: `[IssuerSettings] MemberKey[<host>]=<kid>` gives each member its own key, so a member's
  key opens only that member. The member then sets `IssuerKey=<kid>`.
- **Rotation** without downtime:
  1. generate `k2027a`, add it to `[KeySettings]` on every site (the old one stays listed);
  2. set `CurrentKey=k2027a` on the login site (new tokens and hive events use it; members accept both);
  3. after a day, remove the old key everywhere and delete its file.

  Rotate at least once a year, and whenever someone who had access to a key leaves. Name keys with the year
  (`k2027a`) so their age is visible.
  Hives: `hive add <host> --url=... --kid=k2027a` updates the hive's key.
- **Compromise**: remove the key from every site at once (members stop accepting it immediately), generate a new one,
  and sign everyone out (the users' sessions on the members end with `user.logout`, or clear the session store).

## Two-step sign-in (2FA)

The second factor is asked by the **web sign-in form** of the login site, nowhere else (by design, Exponential never
asks for a second factor on REST, SOAP or other non-web paths). exp_sso issues a token only for a session that is fully signed in, and
the 2FA extension (`sevenx_authentication_2fa`) signs nobody in before the second step; so a member site trusts a
sign-in that passed 2FA, and does not ask again. Accounts that must use 2FA should sign in only on the login site:
with mode B the members have no password form of their own in the flow (and with `SendPasswordHash=disabled` the
hives give them no usable password). Hive and profile requests are server to server: no second factor applies to them (and with `SendPasswordHash=enabled` they carry password hashes, which is why they are signed and should travel over https only).

## Rate limits and request-shield

exp_sso's own limits (`[SecuritySettings] RateLimit[<view>]=<requests>/<seconds>`, per client address, fixed windows,
in the database): `accept` 30/300, `check` 60/300, `issue` 60/300, `hive` 600/60, `profile` 120/60. A refusal is a
429 page and an audit entry `access.expsso.ratelimit`.

Sites with [exp_request_shield](https://github.com/se7enxweb/exp_request_shield) decide every request before the
kernel starts; include [share/request-shield/exp_sso.rules](../share/request-shield/exp_sso.rules) in the site's
main rule file (after `exponential.rules` where the site has it), and on a hive whose rules allow POST only at some
paths also [share/request-shield/exp_sso-hive.rules](../share/request-shield/exp_sso-hive.rules):

```
include     exponential.rules
include     /path/to/extension/exp_sso/share/request-shield/exp_sso.rules
include     /path/to/extension/exp_sso/share/request-shield/exp_sso-hive.rules   # hives with a POST allow list only
```

`exp_sso.rules` exempts the hive and the profile endpoint from the browser check and leaves the hive out of
`post-origin` (the signature decides there), declares the views' query parameters (`query strict` refuses any other),
and gives the module a budget of 120 requests a minute per visitor. It never limits methods for the rest of the site,
so it is safe with and without `exponential.rules`. `exp_sso-hive.rules` adds the hive to the POST allow list. Which
file goes where, and the test: [INSTALL.md](INSTALL.md#behind-request-shield). Without the rules, `query strict`
answers the views with 404 and the browser check answers server to server calls with a challenge page.

## Audit

Every step goes to the kernel's audit trail (Exponential 6.0.15, channel `access`, names `access.expsso.issue`,
`.accept`, `.refuse`, `.logout`, `.hive.send`, `.hive.receive`, `.hive.refuse`, `.user.create`, `.user.update`,
`.ratelimit`; registered as an audit taxonomy branch) and to `var/log/exp_sso.log`
(`[GeneralSettings] LogFile=disabled` turns the file off). Entries name the user id, the host, the reason and the
token's nonce, never the token, a key or a password. The kernel's own entries (`access.session.login`, `.logout`,
`.revoke`) appear next to them.

## Checklist

- [ ] https on every site; `RequireHttps=enabled` (the default)
- [ ] keys in the secret store or 0600 files, never in INI files or git; `key check` passes everywhere
- [ ] `Members[]` lists exactly your member hosts; `PublicHost` set behind proxies
- [ ] `ExcludedLogins[]` lists the administrator accounts
- [ ] servers' clocks synchronized (NTP)
- [ ] cron part `expsso` running on the login site
- [ ] request-shield rules included where the shield runs
- [ ] mode A only for subdomains you trust as much as the login site
- [ ] a key rotation planned at least once a year
- [ ] contact for security reports known in your team (security@se7enx.com for exp_sso itself)
