# exp_sso documentation

The documentation of Exponential Single Sign-On, grouped by what you want to do. Start with the
[project README](../README.md) for an overview and a quick start.

## Getting started

| Page | Contents |
|---|---|
| [INSTALL.md](INSTALL.md) | requirements, installation, tables, keys, cron part, web server and proxy notes, first check |
| [MODES.md](MODES.md) | the modes compared (shared session, token handoff, user accounts), how to choose and combine them |
| [EXAMPLES.md](EXAMPLES.md) | complete, runnable setups for each mode, page layout links, key rotation, the proof run |

## Using it

| Page | Contents |
|---|---|
| [SHARED-SESSION.md](SHARED-SESSION.md) | mode A: the exact `site.ini [Session]` settings, session stores, security |
| [TOKEN-HANDOFF.md](TOKEN-HANDOFF.md) | mode B: sign-in, silent sign-in, sign-out everywhere, the token |
| [USER-SYNC.md](USER-SYNC.md) | mode C: shared tables, syndication over SOAP, hive events, pull on first sign-in |

## Reference

| Page | Contents |
|---|---|
| [CONFIGURATION.md](CONFIGURATION.md) | every setting of `exp_sso.ini` with its default, range and an example; what the extension adds to other INI files |
| [CONSOLE.md](CONSOLE.md) | every console command and option |
| [INTERNALS.md](INTERNALS.md) | files, classes, views, tables, wire formats, the flows step by step, kernel features used |
| [SECURITY.md](SECURITY.md) | the security model: threats and answers, keys and rotation, 2FA, rate limits, audit, checklist |
| [GLOSSARY.md](GLOSSARY.md) | the terms used |

## When something goes wrong

| Page | Contents |
|---|---|
| [TROUBLESHOOTING.md](TROUBLESHOOTING.md) | every refusal reason and what to do; common problems |
| [FAQ.md](FAQ.md) | short answers to frequent questions |

## Over the years

| Page | Contents |
|---|---|
| [UPGRADING.md](UPGRADING.md) | upgrading releases, introducing SSO into existing sites, changing modes, moving sites, removing it; notes per version |
| [CHANGELOG.md](CHANGELOG.md) | what changed in each release |
| [RELEASES.md](RELEASES.md) | version numbers, the compatibility promise, support periods, deprecation policy |
| [COMPATIBILITY.md](COMPATIBILITY.md) | supported PHP, Exponential and database versions, and how the matrix is extended |
| [LONG-TERM.md](LONG-TERM.md) | crypto agility, browser and cookie changes, clocks, the year 2038, host moves, data kept |
| [TESTING.md](TESTING.md) | unit tests, the end-to-end proof, request-shield rules, keeping the CI alive |
| [FORKING.md](FORKING.md) | pinning, vendoring, carrying local changes, taking over the project |
| [END-OF-LIFE.md](END-OF-LIFE.md) | how a release line and the project are retired, and what a site should do |

## Project policies (repository root)

| Page | Contents |
|---|---|
| [SECURITY.md](../SECURITY.md) | reporting a vulnerability, response times, supported versions |
| [CONTRIBUTING.md](../CONTRIBUTING.md) | how to propose a change |
| [MAINTAINERS.md](../MAINTAINERS.md) | maintainer handbook: triage, reviews, release checklist, dependency updates, yearly review |
