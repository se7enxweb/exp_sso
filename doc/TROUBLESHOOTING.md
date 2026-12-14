# Troubleshooting

[Documentation index](README.md) | [Project README](../README.md)

## First steps

1. **Find the reason.** Look at the log of the site that refused: `var/log/exp_sso.log`, or the kernel's audit trail
   (`access.expsso.*`). Every refusal names its reason, and the refusal page shows it as `Reason: <code>`. Look it up
   in the table below.
2. **Check the basics on both sites**:
   ```bash
   ./console ext:exp_sso:schema --check
   ./console ext:exp_sso:key check
   date -u; timedatectl status | grep -i synchronized     # clocks
   ```
3. **Reproduce with a test token** on the login site and inspect it on the member:
   ```bash
   ./console ext:exp_sso:token issue --aud=forums.example.com --login=<a test user>   # on the login site
   ./console ext:exp_sso:token inspect <token>                                        # on the member
   ```
   `inspect` shows whether the member can verify the signature and how long the token is valid.
4. **For hives**: `./console ext:exp_sso:hive list` and `hive test <host>` on the login site.

When you ask for help, give the reason code, the versions and the mode, never the token or the key.

## Refusal reasons

Shown on the refusal page (`Reason: <code>`) and logged as `refuse reason=…`.

| Reason | Meaning | What to do |
|---|---|---|
| `format` | not a token (truncated link, mangled by a mail client or a proxy) | sign in again; check nothing rewrites `/expsso/accept/…` URLs |
| `json`, `version` | the payload is not a token of this format | the same |
| `kid` | the key id is not one this site lists, or the key cannot be read | `./console ext:exp_sso:key check` on both sites; same `kid` and file content everywhere; file readable by the web server user |
| `signature` | the token was changed, or signed with another key | the key files differ between the sites: copy the same file again |
| `typ` | a token of another kind (a logout token at accept) | a link was copied between views |
| `aud` | the token is for another host | `PublicHost` / `Audiences[]` on the member must equal the host in the login site's `Members[]` (with the port, when not 443) |
| `iss` | the token is from another login site | `Issuer` on the member must equal the login site's `PublicHost` |
| `exp` | expired | the browser took longer than `TokenTTL` + `ClockSkew`; or the clocks differ: check NTP on both servers |
| `iat` | issued in the future | the login site's clock is ahead: NTP |
| `lifetime` | `TokenTTL` above the member's `MaxTokenLifetime` | lower `TokenTTL` or raise `MaxTokenLifetime` |
| `replay` | the token was used before | the back button or a reload of the accept URL; start again from the link |
| `unknown-user` | the member does not know the user and `UnknownUser=refuse` | synchronize users (hives, syndication) or set `UnknownUser=pull` |
| `pull-config`, `pull-key`, `pull-<status>`, `pull-mismatch` | pulling the profile failed | `IssuerServerURL` reachable from the member's server; the member listed in the login site's `Members[]`; the same key; `pull-404`: the user is disabled or unknown on the login site |
| `conflict` | an account with the same login or e-mail but another remote id exists here | an administrator decides: rename one, or give the local account the login site's remote id |
| `disabled` | the account is disabled or locked (failed sign-ins), or listed in `ExcludedLogins[]` | enable it on the login site (the hives follow) |
| `ratelimit` | too many requests from the address | wait; raise `RateLimit[…]` for a shared proxy address; check the kernel's proxy settings (client address) |
| `audience` (issue view) | the member host is not in `Members[]` | add it on the login site |
| `config` | the member has no `Issuer`/`IssuerURL`, or the login site no member URL | complete the settings |
| `chain` | a step of the sign-out chain with a wrong signature | the login site's `CurrentKey` changed during the chain; sign out again |

## Common problems

**The member always goes to the login site and comes back anonymous, although I am signed in there.**
The issue view runs on another siteaccess than the one you signed in on (different session cookie), or the login
site's session cookie is not sent: check `IssuerURL` points to the same host and siteaccess where users sign in.

**The issue view sends me to the sign-in page, and after the sign-in I land on the front page instead of the member.**
The issue view sends the visitor to `LoginURI` without a query and sets the kernel's `RedirectAfterLogin`; the
kernel's login view follows it when the form posts an empty `RedirectURI`. A login template with a fixed, non-empty
`RedirectURI` wins over it: leave that field empty (as the standard templates do) on the login site. A second-step
(2FA) extension has to hand `RedirectAfterLogin` on after the second step.

**`hive test` fails with HTTP 401.** The hive does not list the login site in `Sender[]` (the host must match the login
site's `PublicHost`, with the port), or the key differs, or the clocks differ by more than `ClockSkew`.

**`hive test` fails with HTTP 403, 404 or a challenge page.** Something in front of the hive refuses server to server
requests: basic auth, an IP filter, or request-shield without the exp_sso rules. Use an internal URL for the hive or let
`/expsso/hive` through.

**Events stay "waiting".** The cron part does not run on the login site, or the hive is disabled (`hive list`).
`./console ext:exp_sso:hive deliver` shows each attempt.

**Events are "given up".** `hive list` shows the last error; fix it, then `./console ext:exp_sso:hive retry`.

**Mode A: signed in on one subdomain, anonymous on the next.** Run `./console ext:exp_sso:session-check` on each
site. Typical causes: `SessionNamePerSiteAccess` still `enabled`; a missing leading dot in `CookieDomain`; separate
session stores; different databases; **different site secrets** (`site secret fingerprint` differs: the kernel's
password stamp then ends the session on the other site).

**Mode A: signing out on one site does not sign out the others.** They do not share the store after all (each signs
out its own session): see above.

**AutoCheck redirects bots.** Add their user agent substring to `AutoCheckSkipAgents[]`; requests without a user agent
are never checked.

**An administrator cannot sign in on a member by SSO.** `admin` is in `ExcludedLogins[]` on purpose
([SECURITY.md](SECURITY.md)); sign in there with the password, or remove it from the list when the sites share one
user table.

**Sign-ins fail for everyone with `exp` or `iat`, or every hive event with 401, after a server was restored or moved.**
The clock of that server is off. Check NTP or chrony; virtual machines can drift after a pause or snapshot. Do not
raise `ClockSkew` to hide it ([LONG-TERM.md](LONG-TERM.md#clocks-and-clock-skew)).

**Everything broke right after a key rotation.** A site still signs with a key the others do not list yet, or the old
key was removed before every site had the new one. List both keys everywhere until all sites sign with the new one
([SECURITY.md](SECURITY.md#keys)).

**Hive events end with HTTP 409.** The hive has an account with the same login or e-mail but another remote id
(`conflict`). An administrator decides which account is right; exp_sso never merges them.

**A browser update stopped the silent sign-in.** Check that the session cookies are `SameSite=Lax` (not `Strict`) on
the login site and the members; the flows rely on top-level navigation only
([LONG-TERM.md](LONG-TERM.md#browsers-and-cookies)). Report anything else as an issue with the browser version.

