# Glossary

[Documentation index](README.md) | [Project README](../README.md)

Terms as they are used in the documentation and the code of exp_sso.

| Term | Meaning |
|---|---|
| **anon token** | A token of kind `anon`: the login site's signed answer to a silent check when nobody is signed in there. The member lets the visitor through as a guest and sets the check cookie. |
| **audience (`aud`)** | The host a token is meant for. A member accepts only tokens whose `aud` is one of its own hosts (`Audiences[]`, else `PublicHost`). |
| **audit trail** | The kernel's log of security events (`expAudit`, Exponential 6.0.15). exp_sso writes `access.expsso.*` entries to it. |
| **AutoCheck** | The member setting that sends an anonymous visitor's first page view through a silent check automatically. |
| **check cookie** | `expsso_checked`: remembers for `AutoCheckInterval` seconds that a silent check found the visitor not signed in, so the browser is not sent again on every page. |
| **claims** | The fields inside a token: `v`, `kid`, `typ`, `iss`, `aud`, `iat`, `exp`, `jti`, and for sign-in tokens the user (`uid`, `urid`, `login`, `email`), for logout tokens `ret`. |
| **clock skew** | The difference between the clocks of two servers. `ClockSkew` is the allowance, in seconds, when times are compared. |
| **conflict** | A member already has an account with the token's login or e-mail but a different remote id. exp_sso never merges them; an administrator decides. |
| **current key** | The key new tokens and requests are signed with (`[KeySettings] CurrentKey`). All listed keys are accepted. |
| **domain separation prefix** | A fixed text in front of the signed data (`expsso1.` for tokens, `expsso-request-1` for requests) so a signature of one kind can never be valid for another kind or a future format. |
| **epoch (sign-out epoch)** | The time of a user's last sign-out everywhere, stored per user on a member (`expsso_logout`). With `FollowLogout`, a session signed in by SSO before it ends. |
| **event id** | The id of a hive event, derived from the user and the state sent. A hive stores it (`expsso_inbox`) so a retried delivery is applied once. |
| **ExcludedLogins** | Logins (by default `admin`) that never sign in or travel by single sign-on. |
| **fingerprint** | A SHA-256 hash of a user's profile as last sent to the hives (`expsso_userstate`); the reconcile sweep compares it. Also: the **site secret fingerprint** printed by `session-check`. |
| **hive** | A member site that receives signed user events from the login site at `/expsso/hive`. The login site keeps the list of hives (`hive add`). |
| **HMAC** | Hash-based message authentication code. exp_sso uses HMAC-SHA256 with a shared key to sign tokens and requests. |
| **issuer (`iss`)** | The login site, named by its host. Every token carries it; a member accepts only its configured `Issuer`. |
| **key id (`kid`)** | The name of a key (1-32 characters of `A-Z a-z 0-9 _ . -`). Tokens and requests carry it so the receiver knows which key to check with; it makes rotation possible. |
| **key file** | A file holding a key on its first line, mode 0600 or 0640, outside the document root (`KeyFile[<kid>]`). |
| **login site** | The installation where users sign in and which issues tokens (`[IssuerSettings] Enabled=enabled`). |
| **logout chain** | The sequence of redirects through every member's `/expsso/logout/<token>` during a sign-out everywhere. |
| **member site** | An installation that accepts tokens of the login site (`[MemberSettings] Enabled=enabled`). |
| **mode A, B, C** | A: shared session cookie on one parent domain. B: signed token handoff across any domains. C: how user accounts reach the members (direct, syndication, hives, pull). |
| **nonce (`jti`)** | A 128-bit random value in every token. The member stores it on use (`expsso_nonce`) and refuses it a second time. |
| **outbox** | The login site's queue of hive events (`expsso_outbox`): waiting, sent or given up. |
| **pull (on first sign-in)** | `UnknownUser=pull`: a member that does not know a token's user fetches the profile from the login site's `/expsso/profile` with a signed request and creates the account. |
| **reconcile sweep** | Part of the cron work on the login site: compares every user with what was last sent and queues what changed, including changes no publish announced (an account disabled in `user/setting`). |
| **refusal reason** | The short code naming why a token or request was refused (`signature`, `replay`, `aud`, ...). Listed in [TROUBLESHOOTING.md](TROUBLESHOOTING.md#refusal-reasons). |
| **remote id** | The kernel's stable, installation-independent identifier of an object. exp_sso identifies users across installations by the remote id of their user object. |
| **replay** | Using a token a second time. Refused by the nonce check. |
| **request signature** | The HMAC over method, path, timestamp, sender and body hash that authenticates a server-to-server request; sent in the `X-ExpSso-*` headers. |
| **return path (`r`)** | Where the browser goes after a sign-in or sign-out. Checked to be a path of the site (or an allowed host) to prevent open redirects. |
| **secret store** | The kernel's storage for secrets (`expSecrets`, Exponential 6.0.15): Setup > Secrets, `env:VARIABLE`, `secrets.ini`. |
| **sender** | A login site as seen by a hive: its host and key id in `[HiveReceiverSettings] Sender[]`. |
| **shared session** | Mode A: one session cookie and one session store for several sites of one parent domain. |
| **silent sign-in (silent check)** | `/expsso/check`: a round trip through the login site that signs the visitor in when signed in there and otherwise returns without showing anything. |
| **siteaccess** | The kernel's notion of one site configuration (host, path, design, settings) of an installation. |
| **token** | `base64url(claims) "." base64url(HMAC-SHA256)`: a short-lived, single-use, signed message from the login site to one member. Kinds: `login`, `logout`, `anon`. |
| **TokenTTL** | How long a token is valid, in seconds (default 60). |
| **typ** | The kind of a token. A token of one kind is never accepted as another. |
| **UserMatch** | How a member finds the token's user: `remote_id`, `id`, `login` or `email`. |
