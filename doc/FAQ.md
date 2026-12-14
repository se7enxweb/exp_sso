# FAQ

[Documentation index](README.md) | [Project README](../README.md)

Short answers; each links to the page with the details.

**Is this OAuth or OpenID Connect?**
No. It is a simpler, closed protocol between your own Exponential sites that share a key: a signed one-time token
(HMAC-SHA256, not a JWT library), plus signed server to server events. There are no client registrations, no
consent screens and no third-party identity providers: whatever way a user signs in on the login site, exp_sso carries
that sign-in to the members.

**Do I need the extension for sites on one parent domain?**
Not for the sessions: mode A is kernel configuration ([SHARED-SESSION.md](SHARED-SESSION.md)). The extension's
`session-check` command helps to get it right.

**Can the login site be the main site, `example.com/user/login`?**
Yes. Any installation can be the login site; set its `PublicHost` and list the members.

**What happens when the login site is down?**
Visitors already signed in on a member stay signed in there. New sign-ins through SSO wait for the login site; members
still have their own `/user/login` for accounts that have a password there (hives with `SendPasswordHash=enabled`,
syndication, or shared tables).

**Is the password sent anywhere?**
Never the password. With `SendPasswordHash=enabled` the hive events carry the password hash (bcrypt or PHP's default
hash), signed and over https, so the member can check the password itself. With the default (`disabled`), members get
an account with an unusable random password.

**Does it work with two-step sign-in?**
Yes: the second step is asked by the login site's web form; members trust that sign-in. See
[SECURITY.md](SECURITY.md#two-step-sign-in-2fa).

**Does it work with Exponential Velocity, load balancers, several servers?**
Yes. Everything is in the database and the session; set `PublicHost` behind a load balancer. The nonce table is the
shared replay guard, so all servers of a member must use the same database (as they do anyway).

**Can a member site be on http?**
Not by default (`RequireHttps=enabled`). Switch it off only for a local test.

**How many members can a login site have?**
As many as you list. The sign-out chain visits each one in turn (one redirect each); with dozens of members prefer
`LogoutChain=disabled` and rely on the hive event `user.logout` and `FollowLogout`.

**What about siteaccesses of one installation?**
They can share one session (mode A with `SessionNamePerSiteAccess=disabled`) or use tokens (mode B with
`UserMatch=id`); a siteaccess can be the login site of the others.

**What is stored where?**
Login site: hives, outbox, user fingerprints, rate counters. Members: used nonces, sign-out epochs, received event ids,
rate counters. No token and no key is stored in the database.

**When should I use a standard identity provider (OpenID Connect, SAML) instead?**
When the sites that need the sign-in are not all Exponential installations you run, when users sign in with accounts
from another organization, or when you need consent screens, scopes or client registrations. exp_sso is for a group of
your own Exponential sites sharing a key; it is simpler and has fewer moving parts.

**Will the removal of third-party cookies in browsers break it?**
No. exp_sso never uses third-party cookies, frames or cross-site scripts; every step is a top-level navigation. See
[LONG-TERM.md](LONG-TERM.md#browsers-and-cookies).

**Is HMAC-SHA256 still safe in twenty years, with quantum computers?**
It is the most robust part of the design: there is no public-key cryptography to break, and a 256-bit key keeps a wide
margin. If the recommendation ever changes, the format version and key ids allow a change without downtime
([LONG-TERM.md](LONG-TERM.md#crypto-agility)).

**How often should keys be rotated?**
At least once a year, when a person with access leaves, and at once after a suspected leak. Rotation needs no downtime
([SECURITY.md](SECURITY.md#keys)).

**Can I upgrade the sites one by one?**
Yes. Within a major line every release understands the others, so the order does not matter
([UPGRADING.md](UPGRADING.md)).

**Which PHP versions are supported, and what happens when a new one comes out?**
PHP 7.4 to 8.5 today. New versions are added to the CI as they appear; old ones are dropped only in a minor release,
announced ahead ([COMPATIBILITY.md](COMPATIBILITY.md)).

**Can a site that is not Exponential take part?**
Yes, if you implement the member or hive side: the formats are documented in
[INTERNALS.md](INTERNALS.md#wire-formats), and `classes/expssotoken.php` needs no kernel and can be reused.

**Where do I report a security problem?**
By mail to security@se7enx.com, never in a public issue ([SECURITY.md](../SECURITY.md)).

