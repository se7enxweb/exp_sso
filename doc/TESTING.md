# Testing and CI maintenance

[Documentation index](README.md) | [Project README](../README.md)

exp_sso is tested on three levels: unit tests of the cryptographic core that need no installation, an end-to-end proof
with real installations and a real browser before every functional release, and the rule examples for
`exp_request_shield`. This page says how to run each, what they cover, and how to keep the CI working over the years.

## Unit tests: `tests/run.php`

```bash
php tests/run.php          # prints "PASS 43 passed, 0 failed (PHP x.y.z)"; exit code 0 on success
```

A single file without a test framework, so it runs on every PHP version from 7.4 on with nothing installed. It loads
only `classes/expssotoken.php` (the class uses no kernel code) and checks:

| Area | Checks |
|---|---|
| token round trip | encode then decode and validate; nonce format; two tokens differ; URL-safe alphabet |
| forgery | changed claim, changed signature, other key, unknown key id, short key from the lookup, other format version |
| malformed input | empty, garbage, an array, over 4096 bytes, not JSON, base64url with a wrong length |
| signing preconditions | short key, unknown token type, invalid key id cannot sign |
| claim checks | expired, expiry inside the skew, issued in the future, clock behind inside the skew, other audience, audience case and trailing dot, other issuer, other type, lifetime too long, bad nonce, string times, ports in hosts |
| request signatures | verifies; changed body, path, method, sender, key refused; old timestamp refused; malformed signature refused |
| keys | a new key is 64 hex characters |

**When to extend it:** every change to `expSsoToken` gets a check, and every bug found in it gets a check that fails
before the fix. Keep the file free of kernel dependencies.

## The end-to-end proof

Everything that involves the kernel (views, sessions, hives, user creation, redirects) is proven with real
installations. Before 1.0.0 it was run as follows, and it is the template for every functional release:

- **Three throwaway Exponential installations** of the kernel's clean data, each with its own database, under test
  host names: `login.example.test` (login site, hive sender), `example.test` (member, hive, `UnknownUser=refuse`),
  `forums.example.test` (member, `UnknownUser=pull`, `AutoCheck=enabled`). Map the names to local addresses in the
  browser or `/etc/hosts`; never use real users' data.
- **A real browser** driven by a script (Playwright with Chromium was used) for the sign-in, silent sign-in, sign-out
  chain and a second browser as "another device".
- **The console commands** of exp_sso to register the hive, run the cron part and issue test tokens; a small helper
  that signs tokens with a past or future time with the test key, for the time checks.
- **Three phases**: token handoff with hives, pull and attacks (60 checks); shared session (10 checks); different hosts
  on one database with `UserMatch=id` (6 checks).

The list of what was checked in each phase is in [EXAMPLES.md](EXAMPLES.md#the-proof-run). Run at least the checks
touching your change, and the full list before a minor or major release. Remove the throwaway installations
afterwards.

## Request-shield rules

`share/request-shield/exp_sso.rules` and `exp_sso-hive.rules` carry examples of requests that must pass or be refused.
The examples of `exp_sso.rules` must hold in **every** setup, so none of them names a rule of another file or expects
a POST outcome that depends on a POST allow list. With `exp_request_shield` installed:

```bash
request-shield test /path/to/main.rules
```

Test at least these main files: `exponential.rules` + `exp_sso.rules` + `exp_sso-hive.rules`; `exponential.rules` +
`exp_sso.rules` (the hive answers 405 by `EXP-POST`); `exp_sso.rules` alone with `expect POST /any/form answered`
(no allow list is created). At 1.0.1 all passed, as did the main rule files of two production sites (one without
`exponential.rules`, one with it and a hive). Run them after changing a view's parameters or a rule file.

## Other checks before a release

```bash
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l     # on the oldest and newest PHP
xmllint --noout extension.xml
./console ext:exp_sso:schema --install && ./console ext:exp_sso:schema --check   # on each database you can reach
./console ext:exp_sso:schema --upgrade                                           # on tables of the previous release
```

When the schema changes, regenerate the SQL files with `./console ext:exp_sso:schema --write-files` in an
installation that has the schema handlers of all four databases, and commit them with the change.

## The CI

`.github/workflows/ci.yml` runs on every push to `main`, on pull requests and by hand. It calls the shared workflow
of Exponential extensions, `se7enxweb/.github/.github/workflows/extension-ci.yml@main`, with
`test-command: 'php tests/run.php'`. In one job it:

- lints every tracked PHP file on each PHP version that `composer.json` `require.php` admits (from the shared list:
  7.4 and 8.0 to 8.5 at the time of writing);
- runs `php tests/run.php` on each of those versions;
- checks `extension.xml` with `xmllint`;
- checks that the version in `ezinfo.php` and in `extension.xml` (and in `composer.json`, when it has one) agree.

### Keeping the CI alive

| Event | What to do |
|---|---|
| a new PHP version | add it to the shared workflow's list, or pass `php-versions` in `ci.yml` ([COMPATIBILITY.md](COMPATIBILITY.md#when-a-new-php-version-appears)) |
| an action version is deprecated by GitHub (`actions/checkout@v4` and the like) | update it in the shared workflow; all extensions follow |
| the shared workflow changes incompatibly | pin `ci.yml` to a commit of `se7enxweb/.github` instead of `@main` until fixed |
| GitHub Actions is no longer available or affordable | the checks are plain commands: run them in any CI (GitLab CI, a self-hosted runner, a cron job) with the commands above; `tests/run.php` needs only PHP |
| an old PHP version disappears from the runner images | install it from a container image (`php:7.4-cli`), or drop it in a minor release ([RELEASES.md](RELEASES.md#deprecation-policy)) |
| scheduled workflows are disabled after 60 days without activity | the workflow is triggered by pushes and pull requests, so it is unaffected; run it by hand in the yearly review |

The badge in the README shows the state of `main`. A red badge on `main` is fixed before anything else is merged.
