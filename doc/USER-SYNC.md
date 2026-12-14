# Mode C: user accounts across the sites

[Documentation index](README.md) | [Project README](../README.md)

A token says "this is jane"; the member site has to know jane. There are three ways to make sure it does, plus a
fallback.

## Identity across installations: the remote id

Every content object has a `remote_id`, and a user is a content object. Copies of a user made by syndication, by
packages or by exp_sso's hives keep the remote id of the original, so it identifies the user on every site:
`[MemberSettings] UserMatch=remote_id` (the default). `id` only works when the sites share the user tables; `login`
and `email` are offered for special cases (an e-mail match is only as trustworthy as the login site's e-mail checks).

Two rules protect existing accounts:

- An account on the member site with the same login or e-mail as the incoming user but **another remote id** is never
  taken over: the event or the first sign-in fails with `conflict`, and an administrator decides.
- The logins in `[SecuritySettings] ExcludedLogins[]` (default: `admin`) never sign in by single sign-on and are never
  sent or accepted by a hive. Fresh installations share the remote id of their default administrator, so without this
  an administrator of one site would match the administrator of another.

## (i) Direct: shared user tables

The sites use the same database (several siteaccesses of one installation, or several installations with the same
`[DatabaseSettings]`). There is nothing to copy:

```ini
; member site, exp_sso.ini
[MemberSettings]
UserMatch=id
UnknownUser=refuse
```

The token carries the user's object id and the member signs in exactly that user. Proven in the
[proof run](EXAMPLES.md#the-proof-run) (phase 3).

## (ii) Syndication over SOAP

The extension [se7enxweb/syndication](https://github.com/se7enxweb/syndication) (Exponential 6.x) copies content
objects from one installation to others over SOAP, and its README names this use: "satellite sites that share a user
or member area kept on a main site". Users are content objects, so the login site exports its users' subtree as a
feed and each member imports it.

On the **login site**:

1. Install and activate `syndication` (`composer require se7enxweb/syndication`, `ActiveExtensions[]=syndication`,
   `./console ext:syndication:install`), with SOAP on (its `soap.ini`; the SOAP server is `index_soap.php` from 6.0.15,
   `soap.php` before).
2. **Syndication > Feeds > New feed**: name `members`, **Force the cronjob cache** on, **Active** on. **Add a source**:
   *A subtree*, the users' group (for example *Members*, node 12 of a fresh installation). Optional filters
   (a section, an attribute).
3. Cron part `export_feed`, or `./console ext:syndication:export --feed=<id>`.

On each **member site**:

1. Install and activate `syndication` the same way.
2. **Syndication > Imports > New import**: the server `https://login.example.com/index_soap.php` (with a login when
   the SOAP server is protected), the feed `members`, the location *Members* (node 12), **Import the objects
   automatically** on.
3. Cron part `import_feed`, or `./console ext:syndication:import --import=<id>`.

What travels: the whole user object through the kernel's own serializer. The `ezuser` datatype's
`serializeContentObjectAttribute()` writes the account's `login`, `email`, `password_hash`, `password_hash_type` and
`is_enabled`, and its `unserializeContentObjectAttribute()` stores them on the importing site; the object keeps its
remote id. So with syndication the user can also sign in with the password on the member site, and exp_sso's
`UserMatch=remote_id` finds the imported user.

Then configure exp_sso as for mode B with `UnknownUser=refuse` (the import creates the users) or `pull` (for users
signing in before the next import).

What syndication does not do: tell the member sites at once that a user was disabled or signed out (it runs with the
import cron), or end sessions. Pair it with exp_sso's `FollowLogout` and the logout chain, or use hives.

This setup follows the syndication extension's documentation and code (the user transfer was checked against the
kernel's `ezusertype` serializer); it was not part of exp_sso's own browser proof.

## (iii) Hives: broadcast from the login site

exp_sso's own way: the login site **pushes** signed events to each member site (a "hive"), which applies them with the
kernel's content API. Nothing has to be pulled, and a disable or a sign-out reaches the members within a minute.

### On the login site

```ini
[HiveSenderSettings]
Enabled=enabled
BroadcastOnPublish=enabled
UserClassIdentifiers[]
UserClassIdentifiers[]=user
Attributes[]
Attributes[]=first_name
Attributes[]=last_name
# enabled: the member can check the user's password too (bcrypt/php_default/md5_user/md5_password hashes are taken over; site-bound ones never)
SendPasswordHash=disabled
Reconcile=enabled
```

Register each hive (its URL can be an internal address):

```bash
./console ext:exp_sso:hive add forums.example.com --url=https://forums.example.com/expsso/hive --kid=k2026a
./console ext:exp_sso:hive test forums.example.com     # a signed ping
./console ext:exp_sso:hive push all                     # queue every user not sent yet (then only changes)
./console ext:exp_sso:cron                              # deliver now (the cron part does it every minute)
./console ext:exp_sso:hive list
```

### On each hive (member site)

```ini
[HiveReceiverSettings]
Enabled=enabled
Sender[]
Sender[login.example.com]=k2026a
Events[]
Events[]=user.create
Events[]=user.update
Events[]=user.disable
Events[]=user.enable
Events[]=user.logout
UserParentNodeID=12
UserClassIdentifier=user
ActingUserID=14
```

### The events

`POST /expsso/hive`, signed (the exact format is in [INTERNALS.md](INTERNALS.md#hive-event)):

```json
{
  "event": "user.update",
  "id": "4f0c3e…(40 hex)",
  "sent": 1797209321,
  "profile": {
    "remote_id": "494790e2b97544a41bbb623e516b5adc",
    "login": "jane",
    "email": "jane@example.com",
    "enabled": 1,
    "class": "user",
    "name": "Jane Tester",
    "attributes": { "first_name": "Jane", "last_name": "Tester" },
    "hash": "$2y$10$…", "hash_type": "php_default"
  }
}
```

| Event | Sent when | The hive |
|---|---|---|
| `user.create` | a user is first sent | creates the user under `UserParentNodeID` with the same remote id (`eZContentFunctions::createAndPublishObject()`) |
| `user.update` | the account or a listed attribute changed | publishes a new version with the changed attributes only (`updateAndPublishObject()`); nothing when nothing changed |
| `user.disable` / `user.enable` | the account was disabled / enabled | sets `eZUserSetting.is_enabled`; disabling ends the user's sessions; an unknown user is not created |
| `user.logout` | sign-out everywhere | ends the user's sessions (session tracker, session handler, sign-out epoch) |
| `hive.ping` | `hive test` | answers `{"ok":true}` |

**When events are queued**: when a user object is published (`content/publish` listener), by the reconcile sweep of
the cron part (it compares every user with what was last sent, so it also catches what publishes miss: an account
disabled in *user/setting*, a change by SQL or a script), on sign-out everywhere, and by `hive push`.

**Idempotent**: the event id is derived from the remote id, the state sent and the state before it. Queued twice, it
is stored once; delivered twice (a retry after a lost answer), the hive answers `duplicate` and applies nothing. Going
back to an earlier state (disabled, then enabled again) is a new event.

**Retries**: HTTP 200 with `{"ok":true}` is delivered; 4xx (except 408 and 429) is a permanent refusal and the event is
given up at once; anything else is retried after `RetryBase * 2^(n-1)` seconds, at most `RetryMax`, up to
`MaxAttempts`. A hive that does not answer is skipped for the rest of the run. `hive list` shows waiting, sent and
given-up events per hive; `hive retry` requeues the given-up ones.

## The fallback: pull on first sign-in

```ini
[MemberSettings]
UnknownUser=pull
IssuerServerURL=https://login.internal.example.com     ; optional, else IssuerURL
```

A valid token for a user the member does not know makes the member call `GET /expsso/profile?urid=<remote id>` on the
login site (signed with the member's key; the login site answers only its `Members[]`, only for enabled users) and
create the user from the profile before signing in. With `UnknownUser=create` the member creates the user from the
token's claims alone (login and e-mail, no usable password). Proven in the [proof run](EXAMPLES.md#the-proof-run)
(phase 1: `forums` had no users and got them by pull).
