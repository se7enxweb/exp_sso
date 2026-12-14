# The modes of exp_sso

[Documentation index](README.md) | [Project README](../README.md)

Single sign-on has two halves: **the session** (how a second site knows the visitor is signed in) and **the account**
(how the second site knows the user at all). exp_sso offers two ways for the first half and three for the second.

## The session

| | A. Shared session | B. Signed token handoff |
|---|---|---|
| Sites | one parent domain: `example.com`, `forums.example.com`, `login.example.com` | any domains |
| How | one session cookie for `.example.com`, one session store, one user table | the login site hands a signed one-time token to the member site, which signs the user in itself |
| Extension code involved | none (kernel settings) | `expsso/issue`, `expsso/accept`, `expsso/check`, `expsso/logout` |
| Sign-in on the second site | immediate, the same session | one redirect through the login site (silent if wanted) |
| Sign-out | one session: signed out everywhere at once | sign-out everywhere: a redirect chain plus hive events |
| Databases | one, or at least one shared user table and session store | any; each site may have its own |
| Exposure | every subdomain receives the session cookie | each site has its own host-only cookie |
| Setup | [SHARED-SESSION.md](SHARED-SESSION.md) | [TOKEN-HANDOFF.md](TOKEN-HANDOFF.md) |

**Choose A** when all sites are yours, live under one parent domain, run on one database (or share the user and session
tables) and you trust every subdomain as much as the login site: it is the simplest and needs no extension code.

**Choose B** when the domains differ, when the sites have their own databases, when a subdomain is run by someone else
or holds user-generated pages, or when you want each site to keep its own cookie. It is also the right choice for a
single parent domain if you do not want one cookie for all subdomains.

## The account

| | (i) Direct | (ii) Syndication over SOAP | (iii) Hives (this extension) |
|---|---|---|---|
| How | the sites read the same user tables (same database, or the user tables shared) | the login site exports the users' subtree as a feed; the members import it with `se7enxweb/syndication` | the login site pushes signed events (create, update, disable, enable, sign out) to each member's `/expsso/hive` |
| Direction | none needed | pull, by the members' cron | push, by the login site's cron (and at once for a sign-out) |
| What travels | nothing | whole user objects (all attributes, the account with its password hash), related objects | the account (login, e-mail, enabled, optionally the password hash) and listed attributes |
| Disable / delete | immediate | at the next import | at the next cron run (reconcile sweep) |
| Sign out other devices | (one session table) | no | yes (`user.logout`) |
| Token matching (`UserMatch`) | `id` | `remote_id` | `remote_id` |
| Setup | [USER-SYNC.md](USER-SYNC.md#i-direct-shared-user-tables) | [USER-SYNC.md](USER-SYNC.md#ii-syndication-over-soap) | [USER-SYNC.md](USER-SYNC.md#iii-hives-broadcast-from-the-login-site) |

Plus a fallback for any of them: **pull on first sign-in** (`[MemberSettings] UnknownUser=pull`). A token for a user
the member does not know yet makes the member fetch the profile from the login site (a signed request) and create
the account before signing the user in.

## Combining

- **A + (i)**: one database, many subdomains. Nothing to install; run `session-check`.
- **B + (i)**: different domains, one database (several siteaccesses or installations on the same user tables):
  `UserMatch=id`.
- **B + (iii)**: different domains, separate databases. The login site is the source of the accounts; hives keep the
  members in step; `UnknownUser=pull` covers a member that was added later.
- **A for `*.example.com` and B for `partner.example.net`**: the login site is both, a member of the shared session
  and the issuer for the partner.

A + (i), B + (i) and B + (iii) with pull on first sign-in were run end to end with a browser before release; see
[EXAMPLES.md](EXAMPLES.md). Syndication (ii) is the separate `se7enxweb/syndication` extension: its user transfer was
checked against its code and the kernel's serializer, not run in that proof.
