<?php /* #?ini charset="utf-8"?

# exp_sso: what the extension adds to site.ini. Nothing here switches a flow on: settings/exp_sso.ini does.

[UserSettings]
# The kernel's single sign-on hook: an anonymous request with ?expsso_token=<token> on any page is handed to
# /expsso/accept (class eZExpSsoSSOHandler). It does nothing while [MemberSettings] Enabled=disabled.
SingleSignOnHandlerArray[]=ExpSso

[RoleSettings]
# Every view checks its own signed input (tokens, request signatures, the login site's sign-in): no policy needed.
PolicyOmitList[]=expsso/login
PolicyOmitList[]=expsso/issue
PolicyOmitList[]=expsso/accept
PolicyOmitList[]=expsso/check
PolicyOmitList[]=expsso/logout
PolicyOmitList[]=expsso/hive
PolicyOmitList[]=expsso/profile

[SiteAccessSettings]
# Reachable on a siteaccess with RequireUserLogin=true too (a members-only forum still needs its sign-in views).
AnonymousAccessList[]=expsso/login
AnonymousAccessList[]=expsso/issue
AnonymousAccessList[]=expsso/accept
AnonymousAccessList[]=expsso/check
AnonymousAccessList[]=expsso/logout
AnonymousAccessList[]=expsso/hive
AnonymousAccessList[]=expsso/profile

[Event]
# FollowLogout and AutoCheck of a member site (both do nothing while [MemberSettings] Enabled=disabled).
Listeners[]=request/input@expSsoService::requestInput
# Queue a hive event when a user object is published (nothing while [HiveSenderSettings] Enabled=disabled).
Listeners[]=content/publish@expSsoHive::publishListener

*/ ?>
