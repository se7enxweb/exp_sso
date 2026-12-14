# Versioning, releases and deprecation

[Documentation index](README.md) | [Project README](../README.md)

This page is the contract between the project and the sites that use it: what a version number promises, how
releases are made, how long a line is supported and how features are retired.

## Version numbers

exp_sso uses `MAJOR.MINOR.PATCH` (tags `v1.0.0`, `v1.0.1`, ...), in the spirit of semantic versioning:

| Part | Raised for | Upgrade effort |
|---|---|---|
| **PATCH** (`1.0.0` → `1.0.1`) | bug fixes, security fixes, documentation | none beyond installing; no setting or protocol change and no new table (a fix may widen a column, as 1.0.1 does for 2038: the version notes in UPGRADING.md name the step) |
| **MINOR** (`1.0.x` → `1.1.0`) | new features, new settings (with defaults that keep the old behavior), new tables, new PHP or kernel versions, dropping a PHP version that is out of support, deprecations | read [UPGRADING.md](UPGRADING.md); run `schema --install` |
| **MAJOR** (`1.x` → `2.0.0`) | removal of deprecated settings or behavior, a protocol format removed, a changed default that affects security or behavior | follow the major upgrade guide step by step |

Each position is an integer that keeps counting: `1.0.9` is followed by `1.0.10`, never by `1.1.0` merely because the
digit reached nine. Tools that pick "the newest tag" must sort by version (`git tag --sort=version:refname`,
`sort -V`), not by name.

The version is written in three places, which always agree: `ezinfo.php` (`VERSION` and `'Version'`),
`extension.xml` (`<metadata><version>`), and the tag. The CI checks that `ezinfo.php` and `extension.xml` agree.

## Compatibility promise

Within one **major** line:

- **Settings** keep their names and meanings. A new setting has a default that keeps the previous behavior.
- **The protocol** between installations stays readable: a site running any `1.y` release accepts the tokens, requests
  and hive events of any other `1.y` release. Sites of a group can therefore be upgraded one at a time, in any order.
- **Tables** only grow (new tables, new columns with defaults, wider column types); `schema --install` adds what is
  missing and widens what is narrower (1.0.1: the 64-bit time columns).
- **Views and URLs** (`/expsso/login`, `issue`, `accept`, `check`, `logout`, `hive`, `profile`) keep their parameters.
- **Console commands** keep their names and options; output lines starting with `PASS` and `FAIL` stay usable in
  scripts.
- **Documentation file names** in `doc/` stay, so links from older documentation and other sites keep working.

What is **not** promised: the internal PHP API of the `expSso*` classes (use the views, settings and commands), the
exact wording of log lines and refusal pages, and the HTML of the templates.

## Tags are permanent

Every tag is also a Composer version on Packagist. Once a tag is pushed it is **never moved, deleted or re-cut**, and a
GitHub release is never replaced. A mistake in a published version is fixed by publishing the next version, whose
changelog says plainly what was wrong with the previous one. This keeps every installation that pinned a version
reproducible.

## Release process

Releases are made by a maintainer following the checklist in [MAINTAINERS.md](../MAINTAINERS.md#release-checklist).
In short: choose the next number from the published tags, bump the version in one commit, verify (lint, tests, version
fields, the end-to-end proof for functional changes), push, wait for CI, tag, create the GitHub release with the
changelog entry, check Packagist.

Documentation-only changes are committed to `main` without a release; the documentation of `main` applies to the
newest release unless it says otherwise.

## Support periods

| Line | Bug fixes | Security fixes |
|---|---|---|
| the newest minor line | yes | yes |
| the previous minor line | no | 12 months after the next minor release |
| the last minor line of the previous major | critical bugs only | 24 months after the next major release |
| anything older | no | no |

The table of supported versions in [SECURITY.md](../SECURITY.md#supported-versions) is the authority for the current
state.

## Deprecation policy

A feature, setting, setting value, view parameter, console option or protocol format is retired in three steps:

1. **Deprecated** in a minor release: it still works exactly as before; the changelog and [UPGRADING.md](UPGRADING.md)
   name the replacement; where possible a warning is written to `var/log/exp_sso.log` and printed by the console
   command concerned (for example `key check`).
2. **Kept** for at least the rest of that major line, and in any case at least 12 months.
3. **Removed** only in the next major release, listed under "Removed" in its changelog with the migration step.

Exceptions: a feature whose continued existence is itself a security risk may be switched off by default or removed
in a minor or patch release, with the reason stated in the changelog and the security advisory.

Nothing is deprecated in 1.0.

## Changelog

Every release has an entry in [CHANGELOG.md](CHANGELOG.md), grouped as **Added**, **Updated**, **Removed**,
**Renamed**, plus **Security** and **Deprecated** when they apply, and a line on upgrade steps. Unreleased changes
collect under "Unreleased" at the top.
