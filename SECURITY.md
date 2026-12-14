# Security policy of exp_sso

`exp_sso` decides who is signed in on every site of a group. A flaw in it can let someone sign in as another user on
all of them, so security reports get priority over every other kind of work on this repository.

This file is the **policy**: how to report, what happens next, and which versions are fixed. The **security model**
(threats, keys, rotation, deployment checklist) is in [doc/SECURITY.md](doc/SECURITY.md).

## Reporting a vulnerability

- Mail **security@se7enx.com**. Do not open a public GitHub issue, pull request or discussion for a suspected
  vulnerability.
- Write what you found, which version (`ezinfo.php` or `composer show se7enxweb/exp_sso`), the mode (shared session,
  token handoff, hives, pull), and the steps that show it. A proof of concept against your own test installations is
  welcome; never test against sites you do not run.
- Never send a real key, a live token or a user's personal data. Generate a throwaway key with
  `./console ext:exp_sso:key generate` for the report.
- If you want your report encrypted, ask for a key in a first mail without details.

## What happens next

| Step | Target time |
|---|---|
| First answer (a person has read the report) | 1 business day |
| Assessment: confirmed or not, severity, affected versions | 5 business days |
| Fix released for a **critical** issue (sign-in as another user, key disclosure, signature bypass) | 7 days after confirmation |
| Fix released for a **high** issue (open redirect, replay, account takeover under some settings) | 30 days |
| Fix released for **medium** and **low** issues | the next planned release, at most 90 days |

You are kept informed at each step. When a fix is released, a GitHub security advisory is published on the
repository's Security tab, the [changelog](doc/CHANGELOG.md) names the fixed versions, and you are credited unless you
prefer to stay anonymous. We ask you to keep the issue private until the fix is released or 90 days have passed,
whichever comes first; we will agree a different date with you when a fix needs longer.

## Supported versions

| Version | Security fixes | Notes |
|---|---|---|
| 1.0.x | yes | current line |

The rule for the future: the **current minor line always** gets security fixes, and the **previous minor line for 12
months** after the next one is released. A version that has reached its end of support is marked here and in the
[release policy](doc/RELEASES.md). A security fix is always released as a **new version**; a published version is
never changed (see [doc/RELEASES.md](doc/RELEASES.md#tags-are-permanent)).

## Scope

In scope: everything in this repository (views, classes, console commands, templates, settings defaults, SQL, the
request-shield rules, the documented protocol).

Out of scope, but please report to the right place:

- the Exponential kernel (`eZUser`, sessions, `eZRedirectManager`, `expSecrets`): security@se7enx.com as well, naming
  the kernel;
- `exp_request_shield`, `syndication` and other extensions: the repository of that extension;
- a misconfiguration of your own sites (a key in git, `RequireHttps=disabled` in production): see the checklist in
  [doc/SECURITY.md](doc/SECURITY.md#checklist).

## After a key compromise

That is an operational incident, not a vulnerability of the code. Follow
[doc/SECURITY.md, compromise](doc/SECURITY.md#keys) at once: remove the key from every site, generate a new one, and
sign everyone out.
