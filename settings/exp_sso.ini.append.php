<?php /* #?ini charset="utf-8"?

# exp_sso: sign in once, be signed in on every site of a group of Exponential installations.
#
# Every installation of the group runs this extension. One of them is the login site (the "issuer"); the others are
# member sites. An installation can be both (a member site that also issues tokens for others), and a group may use
# the shared session of mode A alone without any of the settings below.
#
# Copy the blocks you need into settings/override/exp_sso.ini.append.php (or a siteaccess) and change them there;
# never edit this file. Every setting is explained in doc/CONFIGURATION.md.
#
# Keys (the shared secrets) are NEVER written into an INI file: [KeySettings] names them; the values live in the
# kernel's secret store (Setup > Secrets, env:VARIABLE) or in a key file outside the document root and outside git.

[GeneralSettings]
# The public host name of this installation as the other sites see it: the "iss" of the tokens it issues and the
# "aud" it accepts. Empty: the host of the request (eZSys::hostname()). Set it behind a proxy or load balancer.
PublicHost=
# The URL scheme the other sites use to reach this installation: https (default) or http (only for a local test,
# together with [SecuritySettings] RequireHttps=disabled).
PublicScheme=https
# The path of the siteaccess on its host when the siteaccess is matched by URI (e.g. /forum); empty for host matching.
PublicPathPrefix=
# Write each SSO event to var/log/exp_sso.log as well (the audit trail gets them anyway when the kernel has expAudit).
LogFile=enabled

[KeySettings]
# The keys this installation signs with and verifies with, by key id ("kid", 1-32 characters of A-Z a-z 0-9 _ . -).
# A key is at least 32 bytes; ./console ext:exp_sso:key generate makes one.
#
# Where a key's value comes from, in this order:
#   Secret[<kid>]=<name>    the kernel's secret store, expSecrets (6.0.15 and later): a row of Setup > Secrets,
#                           env:<VARIABLE> for an environment variable, or secrets.ini
#   KeyFile[<kid>]=<path>   a file holding the key (absolute, or relative to the installation), mode 0600 or 0640,
#                           outside the document root; the first line is read
#Secret[k2026a]=exp_sso_k2026a
#KeyFile[k2026a]=/etc/exp_sso/k2026a.key
Secret[]
KeyFile[]
# The key id new tokens are signed with. Keep the previous key listed above while a rotation runs: tokens are
# accepted with any listed key, signed only with this one.
CurrentKey=

[IssuerSettings]
# enabled: this installation is the login site. It answers /expsso/issue, /expsso/logout (sign-out everywhere),
# /expsso/profile (pull on first sign-in) and sends hive events.
Enabled=disabled
# The member sites this installation issues tokens for: the host names (as in the URL), one per line. A token is
# only ever issued for one of these hosts, so the issue view is not an open redirect.
Members[]
#Members[]=example.com
#Members[]=forums.example.com
# The base URL of each member site when it is not https://<host> (another scheme, a port, a siteaccess path).
#MemberURL[forums.example.com]=https://forums.example.com
MemberURL[]
# The key id per member site when they do not share CurrentKey.
#MemberKey[forums.example.com]=k2026forums
MemberKey[]
# Seconds a sign-in token is valid. It is used by the very next request, so keep it short.
TokenTTL=60
# Sign-out everywhere: after /expsso/logout the browser visits every member site's /expsso/logout in turn
# (a top-level redirect chain, so it works with SameSite=Lax cookies), then comes back.
LogoutChain=enabled
# Also send the hive event user.logout to every registered hive, which ends the user's sessions there even when
# the browser never visits the site again (needs [HiveSenderSettings] Enabled).
LogoutBroadcast=enabled
# Where the issue view sends a visitor who is not signed in: the sign-in page of this site. The kernel's
# RedirectAfterLogin session variable brings the visitor back to the issue view after the sign-in.
LoginURI=/user/login

[MemberSettings]
# enabled: this installation accepts tokens of the login site at /expsso/accept/<token> and answers /expsso/login,
# /expsso/check (silent sign-in) and /expsso/logout.
Enabled=disabled
# The host name of the login site: the "iss" every token must carry.
Issuer=
# The base URL of the login site (scheme, host, port, siteaccess path).
IssuerURL=
# The base URL this server uses to reach the login site for server to server requests (the profile pull), when it
# differs from IssuerURL: an internal address behind a load balancer, a private network. Empty: IssuerURL.
IssuerServerURL=
# The key id the login site signs with for this site, when it is not [KeySettings] CurrentKey.
IssuerKey=
# The hosts a token may name as its audience. Empty: [GeneralSettings] PublicHost, else the host of the request.
Audiences[]
# How the user of a token is found here:
#   remote_id  the user object's remote id (works across installations; the default)
#   id         the user object's id (only when the sites share the user tables: mode C, "direct")
#   login      the login name
#   email      the e-mail address (only where the login site verifies e-mail addresses)
UserMatch=remote_id
# What happens when the token names a user this site does not know:
#   refuse   no sign-in (the default when users are synchronised by syndication or hives)
#   pull     the profile is fetched from the login site (signed request to /expsso/profile) and the user is created
#   create   the user is created from the token's claims alone (login, e-mail; no password: sign-in only through SSO)
UnknownUser=refuse
# Where new users are created (node id of a user group). 12 is "Members" of a fresh installation.
UserParentNodeID=12
# The content class of new users.
UserClassIdentifier=user
# Silent sign-in: an anonymous visitor's first page view in a browser session goes once through the login site
# (/expsso/check), which signs the visitor in here when signed in there, and otherwise comes back unchanged.
#   disabled  only when a page links to /expsso/check (the default)
#   enabled   automatically, for GET page views of anonymous visitors (not for bots, see below)
AutoCheck=disabled
# How long (seconds) a browser is not sent through the check again after one check said "not signed in".
AutoCheckInterval=1800
# Paths that never start an automatic check (prefixes). The module paths of exp_sso and user/ are always skipped.
AutoCheckSkipPaths[]
AutoCheckSkipPaths[]=/user/
AutoCheckSkipPaths[]=/content/download/
AutoCheckSkipPaths[]=/ezjscore/
AutoCheckSkipPaths[]=/layout/
# User agents (case-insensitive substrings) that never get an automatic check.
AutoCheckSkipAgents[]
AutoCheckSkipAgents[]=bot
AutoCheckSkipAgents[]=crawl
AutoCheckSkipAgents[]=spider
AutoCheckSkipAgents[]=slurp
AutoCheckSkipAgents[]=curl
AutoCheckSkipAgents[]=wget
AutoCheckSkipAgents[]=python
# Where to go after a sign-in when the token has no return path.
DefaultReturnURI=/
# Sign the visitor out here when the login site reports a sign-out of the user (hive event user.logout or the
# logout chain). The check happens on the next request of the user's session.
FollowLogout=enabled

[HiveSenderSettings]
# enabled: the login site pushes user events to the registered hives (./console ext:exp_sso:hive add ...).
Enabled=disabled
# Queue a user.update (or user.create) when a user object is published.
BroadcastOnPublish=enabled
# The content classes whose objects are users.
UserClassIdentifiers[]
UserClassIdentifiers[]=user
# The attributes sent with a user event besides the account (login, e-mail, enabled), by identifier.
Attributes[]
Attributes[]=first_name
Attributes[]=last_name
# Send the password hash and its type, so the user can also sign in with the password on the member site.
# disabled: the member site gets an account without a usable password (sign-in through SSO only).
SendPasswordHash=disabled
# Delivery: attempts before an event is given up, and the timeout of one request (seconds).
MaxAttempts=8
Timeout=10
# The cron part "expsso" delivers at most this many events per run.
BatchSize=200
# Waiting time before attempt n: RetryBase * 2^(n-1) seconds, at most RetryMax.
RetryBase=60
RetryMax=21600
# The reconcile sweep of the cron part compares every user with what was last sent (account, enabled, attributes)
# and queues what changed: it catches what no publish event announced (an account disabled in user/setting).
Reconcile=enabled

[HiveReceiverSettings]
# enabled: this installation accepts signed user events at /expsso/hive.
Enabled=disabled
# The senders this hive trusts: host => key id. A request from any other host is refused.
#Sender[login.example.com]=k2026a
Sender[]
# The events applied: user.create, user.update, user.disable, user.enable, user.logout.
Events[]
Events[]=user.create
Events[]=user.update
Events[]=user.disable
Events[]=user.enable
Events[]=user.logout
# Where new users are created and with which class (see [MemberSettings]).
UserParentNodeID=12
UserClassIdentifier=user
# The user that creates and changes the user objects (an administrator; 14 in a fresh installation).
ActingUserID=14

[SecuritySettings]
# Refuse issuing a token for, or accepting one from, a site that is not reached over https.
RequireHttps=enabled
# The clock difference allowed between the servers (seconds), for tokens and signed requests.
ClockSkew=30
# The longest lifetime (exp - iat) a token may claim (seconds).
MaxTokenLifetime=300
# Return paths after a sign-in are paths of the site. Absolute URLs are refused unless their host is listed here
# (the kernel's site.ini [SiteSettings] AllowedRedirectHosts and the siteaccess hosts count as well).
AllowedReturnHosts[]
# Accounts that never sign in by single sign-on, by login name: neither is a token issued for them on the login
# site nor accepted on a member site. A fresh installation's administrator has the same remote id everywhere; list
# it here unless the sites share one user table and an administrator sign-in across them is wanted.
ExcludedLogins[]
ExcludedLogins[]=admin
# Rate limits per client address: <requests>/<seconds> per view. 0/0 switches a limit off. When exp_request_shield
# is installed its rules apply before these (doc/SECURITY.md has budget lines for it).
RateLimit[]
RateLimit[accept]=30/300
RateLimit[check]=60/300
RateLimit[issue]=60/300
RateLimit[hive]=600/60
RateLimit[profile]=120/60
# Days the used token nonces and received hive event ids are kept (a nonce has to outlive its token only;
# event ids are kept longer to make a late retry idempotent).
NonceRetentionDays=2
EventRetentionDays=30

*/ ?>
