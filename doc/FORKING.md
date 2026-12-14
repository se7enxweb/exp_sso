# Forking and vendoring

[Documentation index](README.md) | [Project README](../README.md)

exp_sso is free software under the GNU General Public License v2.0 or later. You may run it, study it, change it and
pass it on. This page explains how to keep a local copy safely, how to carry local changes, and how to take over the
project if it is ever abandoned.

## Pinning a version (the usual case)

With Composer, pin what you tested and update deliberately:

```bash
composer require se7enxweb/exp_sso:~1.0.0     # patch releases only
composer require se7enxweb/exp_sso:^1.0       # minor releases too (the compatibility promise of RELEASES.md)
```

Commit `composer.lock`. Patch releases may carry security fixes: do not pin to an exact version for long.

## Vendoring the code

When Composer is not used, or the code must be kept in your own repository (for an audit trail, an offline build or a
regulated environment):

1. Download the release archive from <https://github.com/se7enxweb/exp_sso/releases> (or `git archive v<x.y.z>`) and
   unpack it to `extension/exp_sso`.
2. Record the version and the source: `ezinfo.php` carries the version; add the tag and the commit id to your own
   records.
3. Verify what you vendored against the tag: `git diff --stat v<x.y.z> -- .` in a clone, or compare checksums of the
   archive.
4. Do not edit the vendored files. Settings belong in `settings/override/`; template changes in an override in your
   own design extension.
5. Follow the security advisories of the repository and replace the folder for every security release.

## Carrying local changes (a fork)

If you must change the code:

- Fork on GitHub (or clone to your own server), and keep your changes on a branch of their own, rebased on each
  release tag.
- Give your fork its **own Composer package name** (`yourorg/exp_sso`) if you publish it, and add a `replace`
  section for `se7enxweb/exp_sso` so the two are never installed together. Do not publish tags of the upstream
  version numbers with different content.
- Keep the **protocol compatible** (token format, request signature, hive events) unless every site of your group runs
  your fork; otherwise sites with upstream exp_sso will refuse your tokens.
- Do not weaken the security checks (audience, issuer, nonce, lifetime, return paths, `ExcludedLogins`). If you need
  different behavior, add a setting with the safe default.
- Offer useful changes upstream as pull requests ([CONTRIBUTING.md](../CONTRIBUTING.md)); a change that lives upstream
  costs you nothing at the next upgrade.
- Keep the license: the GPL requires that the modified code you distribute stays under the GPL v2 or later, with the
  copyright notices.

## Taking over an abandoned project

If the project is archived ([END-OF-LIFE.md](END-OF-LIFE.md)) or unmaintained for over a year without an
announcement:

1. Fork the repository with its full history (`git clone --mirror`), so the tags and authorship stay intact.
2. Publish under a new package name and say in the README where it comes from and which version it continues.
3. Continue the version numbers from the last upstream release (the next release after `1.4.2` is `1.4.3` or `1.5.0`),
   so users can move with a normal upgrade, and add `replace` for `se7enxweb/exp_sso`.
4. Take over the documentation in `doc/` and this handbook; update the contacts in `SECURITY.md` and `MAINTAINERS.md`
   first, so security reports reach you.

## Running without the extension's code

The protocol is documented completely in [INTERNALS.md](INTERNALS.md) and [TOKEN-HANDOFF.md](TOKEN-HANDOFF.md): the
token format, the claims, the request signature and the hive events. A site that is not an Exponential installation
(a different application of the same organization) can implement the member or hive side from those pages and the
reference code in `classes/expssotoken.php`, which uses no kernel class and can be copied as it is (GPL v2 or later).
