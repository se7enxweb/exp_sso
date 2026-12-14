# Maintainer handbook of exp_sso

This handbook is for the people who keep `exp_sso` alive: they triage issues, review changes, cut releases and make
sure the extension still works, and is still safe, on the PHP and Exponential versions of the day. It is written so
that a maintainer who joins in ten years can do every task from this file and the `doc/` folder alone.

## Maintainers

| Role | Who | Contact |
|---|---|---|
| Owner and release manager | 7x | info@se7enx.com |
| Security contact | 7x security team | security@se7enx.com |

The GitHub organization [se7enxweb](https://github.com/se7enxweb) owns the repository and the Packagist package
[`se7enxweb/exp_sso`](https://packagist.org/packages/se7enxweb/exp_sso). Add new maintainers here in the same
commit that gives them write access; remove them the same way.

## Responsibilities

- Answer new issues within 5 business days, security mail within 1 business day ([SECURITY.md](SECURITY.md)).
- Keep `main` releasable: CI green, documentation in step with the code.
- Release fixes promptly; never change a published version.
- Run the [yearly review](#yearly-review).
- When the project can no longer be maintained, follow [doc/END-OF-LIFE.md](doc/END-OF-LIFE.md) instead of letting it
  rot silently.

## Triage

Label every new issue within a week. The repository has GitHub's standard labels (`bug`, `documentation`,
`enhancement`, `question`, `wontfix` ...); create `security` and `compatibility` the first time they are needed.

| Label | Meaning | Next step |
|---|---|---|
| `bug` | wrong behavior, reproducible | confirm, fix, add to the next patch release |
| `security` | should not be public | move to mail at once, hide or close the issue, follow [SECURITY.md](SECURITY.md) |
| `question` | usage or setup | answer, link the documentation; improve the documentation if the answer was missing |
| `enhancement` | new feature or setting | discuss the use; check it fits the scope (single sign-on between own installations) |
| `compatibility` | new PHP, kernel, database or browser behavior | reproduce on the new version, see [doc/COMPATIBILITY.md](doc/COMPATIBILITY.md) |
| `documentation` | documentation only | fix directly |
| `wontfix` | out of scope or unsafe | close with the reason and, where possible, an alternative |

Ask reporters for the refusal reason from `var/log/exp_sso.log`; nearly every report can be placed with it
([doc/TROUBLESHOOTING.md](doc/TROUBLESHOOTING.md)). Delete any token, key or personal data a reporter pasted, and ask
them to rotate a key that was pasted.

## Reviewing pull requests

- CI green on every supported PHP version.
- [CONTRIBUTING.md](CONTRIBUTING.md) followed: commit prefixes, documentation and changelog updated, settings with
  safe defaults, no secret in logs.
- Security-relevant files need two approvals (see CONTRIBUTING.md, Review).
- Protocol changes follow [CONTRIBUTING.md, protocol changes](CONTRIBUTING.md#protocol-changes).
- Squash only when the commits do not each make sense alone; keep the prefixes.

## Release checklist

Releases follow [doc/RELEASES.md](doc/RELEASES.md). A tag is permanent: once pushed, it is never moved, deleted or
re-cut. Every check comes **before** the tag.

1. **Choose the number from what is published**, not from memory:
   ```bash
   git fetch --tags
   git tag -l 'v*' --sort=version:refname | tail -5
   gh release list --repo se7enxweb/exp_sso --limit 10
   ```
   Patch for fixes only, minor for new features or settings, major for a breaking change
   ([doc/RELEASES.md](doc/RELEASES.md#version-numbers)). The last position counts on: `1.0.9` is followed by `1.0.10`.
2. **Bump the version in one commit** (`Updated: Version <x.y.z>`): `ezinfo.php` (`VERSION` and `'Version'`),
   `extension.xml` (`<metadata><version>`), and the heading in [doc/CHANGELOG.md](doc/CHANGELOG.md) (move
   "Unreleased" to `<x.y.z> (<date>)`). Mention upgrade steps in [doc/UPGRADING.md](doc/UPGRADING.md).
3. **Check**:
   ```bash
   git status                                   # clean
   php -l ezinfo.php && xmllint --noout extension.xml
   grep -n "Version\|VERSION" ezinfo.php; grep -n "<version>" extension.xml
   php tests/run.php                            # PASS, on the oldest and the newest supported PHP
   ./console ext:exp_sso:schema --print=mysql   # same statements as sql/mysql/schema.sql (schema changes only)
   ```
   For a release that changes the views, hives or user handling: the end-to-end proof
   ([doc/TESTING.md](doc/TESTING.md#the-end-to-end-proof)) on three throwaway installations.
4. **Push `main`, wait for CI to pass** on that commit.
5. **Tag and push the tag**: `git tag -a v<x.y.z> -m "exp_sso <x.y.z>"`, `git push origin v<x.y.z>`.
6. **Create the GitHub release** from the tag with the changelog entry as notes:
   `gh release create v<x.y.z> --title "exp_sso <x.y.z>" --notes-file <notes>`.
7. **Check Packagist** shows the version within minutes
   (<https://packagist.org/packages/se7enxweb/exp_sso>). If it does not, the repository's Packagist webhook is missing
   or broken: fix the webhook (Settings, Webhooks) and trigger an update on Packagist; never re-tag.
8. **Security release**: publish the GitHub security advisory, update the supported versions table in
   [SECURITY.md](SECURITY.md), tell the reporter.

If a released version turns out to be broken: leave it, release the next version with the fix, and say plainly in its
changelog entry what was wrong with the previous one.

## Dependency updates

`exp_sso` has almost no dependencies on purpose. What to watch:

| Dependency | Where | What to check |
|---|---|---|
| PHP | `composer.json` `require.php`, CI | new PHP versions: [doc/COMPATIBILITY.md](doc/COMPATIBILITY.md#when-a-new-php-version-appears) |
| `ext-json`, `ext-curl` | `composer.json` | still bundled with PHP; curl options used in `expssohttp.php` still exist |
| `se7enxweb/exponential-legacy-installer` | `composer.json` | the constraint still admits the installer current Exponential uses |
| Exponential kernel APIs | `classes/` | the list in [doc/INTERNALS.md](doc/INTERNALS.md#kernel-features-used); deprecations in the kernel's changelog |
| Shared CI workflow | `.github/workflows/ci.yml` uses `se7enxweb/.github/.github/workflows/extension-ci.yml@main` | the PHP list there; GitHub action versions |
| Suggested packages | `exp_request_shield`, `syndication` | the rule file still passes `request-shield test`; the syndication user transfer still works |

Update one dependency per commit (`Updated: <dependency> <from> to <to>`), with CI green.

## Yearly review

Once a year (suggested: January), open an issue "Yearly review <year>" and work through:

1. **PHP**: which versions are supported by php.net, which are new? Extend the CI and the matrix in
   [doc/COMPATIBILITY.md](doc/COMPATIBILITY.md); decide which old versions to drop in the next minor release (never in
   a patch release).
2. **Exponential**: which kernel lines are maintained? Run the end-to-end proof on the newest one.
3. **Cryptography**: is HMAC-SHA256 with 256-bit keys still recommended (NIST, BSI, ANSSI guidance)? See
   [doc/LONG-TERM.md](doc/LONG-TERM.md#crypto-agility). Remind users to rotate keys (the documented practice is at
   least once a year).
4. **Browsers**: changes to cookies (SameSite, partitioning, bounce tracking protection, redirect limits) that could
   affect the redirect flows. See [doc/LONG-TERM.md](doc/LONG-TERM.md#browsers-and-cookies).
5. **Time**: the year-2038 limit of the 32-bit time columns
   ([doc/LONG-TERM.md](doc/LONG-TERM.md#time-and-the-year-2038)). The schema migration must be released well before
   2037.
6. **Documentation**: read the README and the INSTALL guide as a newcomer would; fix what is stale; check every link.
7. **Issues**: close what is stale, re-label, check nothing waits on a maintainer.
8. **Access**: who has write access to the repository and Packagist; remove people who left; check 2FA is on for
   every maintainer account.
9. **Security policy**: are the supported versions and the response times in [SECURITY.md](SECURITY.md) still true?

Write the outcome into the issue and close it.

## Handing over

When a maintainer leaves, they hand over: open security reports (by mail, not in issues), release rights on GitHub
and Packagist, and anything in progress. Update the table at the top of this file.
