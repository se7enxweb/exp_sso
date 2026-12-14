# End of life and archival

[Documentation index](README.md) | [Project README](../README.md)

Every software project ends one day. This page says how exp_sso will be retired so that no site is left with an
unmaintained sign-in component by surprise, and what a site should do when that happens. Two cases are covered: a
**release line** reaching its end, and the **whole project** being retired.

## A release line reaches its end

Support periods are defined in [RELEASES.md](RELEASES.md#support-periods). When a line reaches its end:

1. The maintainers announce the date at least **6 months** ahead: in the changelog, in the README's compatibility
   table, in [SECURITY.md](../SECURITY.md#supported-versions) and in a pinned GitHub issue.
2. On the date, the line is marked "end of life" in those places. No further releases are made for it.
3. Its tags and releases stay published forever; nothing is deleted, so pinned installations still install.

## The whole project is retired

The project is retired only when it is replaced (for example by a single sign-on built into the kernel) or when no one
can maintain it any more. The procedure:

1. **Decide and announce.** Open a pinned issue "End of life of exp_sso" at least **12 months** before the end, stating
   the reason, the last supported version, the date, and the recommended replacement or migration path.
2. **Last release.** Release a final version with: the end-of-life notice at the top of the README, the migration guide
   in [UPGRADING.md](UPGRADING.md), any outstanding security fixes, and a log warning naming the end date (optional).
3. **Security window.** Keep answering security reports and releasing fixes until the announced date.
4. **Archive.** On the date:
   - mark the last line "end of life" in [SECURITY.md](../SECURITY.md#supported-versions) and
     [COMPATIBILITY.md](COMPATIBILITY.md);
   - mark the Packagist package as **abandoned**, naming the replacement package if there is one;
   - set the GitHub repository to **archived** (read-only). Do not delete it: tags, releases, issues and history stay
     available for audits, forks and installations that still pin a version;
   - add the end date and the replacement to the repository description.
5. **Hand-over for forks.** Make sure [FORKING.md](FORKING.md#taking-over-an-abandoned-project) is current, so anyone
   who still needs the code can continue it under a new name.

What is never done: deleting the repository, deleting or moving tags, removing versions from Packagist, or reusing the
package name for something else.

## What a site should do

When exp_sso, or the line you run, reaches its end:

1. **Plan the replacement** within the notice period: the recommended successor named in the announcement, a
   standard identity provider (OpenID Connect), or a shared session if all sites now share a parent domain
   ([UPGRADING.md](UPGRADING.md#changing-modes)).
2. **Until you switch**, reduce the exposure: keep `RequireHttps` enabled, rotate keys, keep `ExcludedLogins` for
   administrators, keep the rate limits and request-shield rules, restrict the hive and profile views to the servers
   that call them.
3. **Remove** it cleanly as described in [UPGRADING.md](UPGRADING.md#removing-exp_sso): switch the flows off, give users
   a way to sign in locally, drop the tables, destroy the keys.
4. **Keep records**: the audit trail entries `access.expsso.*` may be needed for your own retention obligations; keep
   or delete them according to your policy, not by accident.
