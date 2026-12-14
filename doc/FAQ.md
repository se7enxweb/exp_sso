# FAQ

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
