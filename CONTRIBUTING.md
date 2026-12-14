# Contributing to exp_sso

Thank you for helping. `exp_sso` is security-critical code that many sites rely on for years, so contributions are
judged first on correctness and safety, then on simplicity, and only then on features.

## Before you start

- **Security problems are never contributed in public.** Mail security@se7enx.com ([SECURITY.md](SECURITY.md)).
- For a bug, open an [issue](https://github.com/se7enxweb/exp_sso/issues) with the exp_sso, Exponential and PHP
  versions, the database, the mode and the refusal reason from `var/log/exp_sso.log`. Never paste a token, a key or
  personal data of users; replace host names with `example.com` names if you prefer.
- For a new feature or setting, open an issue first and describe the use. A change of the token format, the request
  signature or the hive protocol needs agreement before code (see [Protocol changes](#protocol-changes)).

## Setting up

```bash
git clone https://github.com/se7enxweb/exp_sso.git
cd exp_sso
php tests/run.php            # 43 checks of the token code, no installation needed
```

For changes to the views, the hives or the user handling you need real installations: three throwaway Exponential
6.x installations (a login site and two members, each with its own database) are what the release proof uses; see
[doc/TESTING.md](doc/TESTING.md).

## Making a change

1. Branch from `main`.
2. Keep to the style of the code around you: Exponential legacy style (`expSso*` classes in `classes/`, file name in
   lower case, spaces inside parentheses, `array()` syntax), PHP 7.4 compatible syntax, no new Composer runtime
   dependency.
3. Use the kernel's own features (sign-in, redirects, secrets, audit, content API) instead of writing new ones, and
   keep a fallback for kernels that lack a feature (see [doc/COMPATIBILITY.md](doc/COMPATIBILITY.md)).
4. Never log, print or template a token, a key or a password.
5. A new setting gets a default in `settings/exp_sso.ini.append.php` with a comment, a row in
   [doc/CONFIGURATION.md](doc/CONFIGURATION.md), and a safe default (a new feature starts `disabled`).
6. A new refusal reason gets a row in [doc/TROUBLESHOOTING.md](doc/TROUBLESHOOTING.md).
7. Tests: extend `tests/run.php` for anything in `expSsoToken`; describe the manual end-to-end check you ran for
   anything else in the pull request.
8. Run `php -l` on every changed PHP file and `php tests/run.php`, ideally on the oldest (7.4) and newest supported
   PHP.
9. Update the documentation in the same pull request. Add an entry under "Unreleased" in
   [doc/CHANGELOG.md](doc/CHANGELOG.md).

## Commit messages

One kind of change per commit, with a prefix so the changelog can be built from history:

- `Added: <what>` new feature, file, setting, command
- `Updated: <what>` changed behavior, documentation, defaults
- `Removed: <what>` removed feature, file, setting
- `Renamed: <what>` renamed file, class, setting

Describe why the change is needed and what it does. Write "Exponential" for the product. Do not bump version numbers
in a pull request: that happens at release time ([MAINTAINERS.md](MAINTAINERS.md#release-checklist)).

## Protocol changes

The token format (`v`, the claims, the `expsso1.` signature prefix), the request signature (`expsso-request-1`) and
the hive event format are a contract between installations that are upgraded at different times. A change must:

- keep accepting the current format for at least one minor line, so members and the login site can be upgraded in
  either order;
- introduce a new version number (`v=2`, a new prefix) instead of changing the meaning of the old one;
- come with an upgrade guide in [doc/UPGRADING.md](doc/UPGRADING.md).

[doc/LONG-TERM.md](doc/LONG-TERM.md) explains the plan for algorithm changes.

## Review

A maintainer reviews every pull request. Security-relevant changes (anything in `expssotoken.php`, `expssohttp.php`,
`expssohosts.php`, `expssokeys.php`, the accept, issue, logout, hive and profile views) need a second reviewer. CI must
be green. Contributions are licensed under the GNU General Public License v2.0 or later, the license of the project.

## Code of conduct

Be respectful and assume good intent. Maintainers may close discussions that turn personal.
