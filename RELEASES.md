# Release and support policy

Orbel follows [Semantic Versioning 2.0](https://semver.org). The core (`orbel/framework`) and the
skeleton (`orbel/php`) share the same major and minor numbers: `orbel/php` 1.2 requires
`orbel/framework` ^1.2.

## Version numbers

| Change | What it holds |
| --- | --- |
| Patch (`1.2.3`) | Bug and security fixes only, never a breaking change |
| Minor (`1.3.0`) | New features, no breaking change of the public API |
| Major (`2.0.0`) | Breaking changes, once a year in the first quarter |

## Public API

The public API is every class, interface, method and option that is not marked `@internal`, and the behaviour
they document. A class marked `@internal`, such as the router's dispatcher or a console command, is the plumbing
that Orbel runs for you: it may change in any minor release. An interface that Orbel implements and marks "do not
implement", such as `Orbel\Mcp\Tools`, may gain a method in a minor release. A base class that you extend, such as
`Orbel\Http\Response` or `Orbel\Validation\Params`, may gain a protected or public method in a minor release: a method
of your own of the same name is renamed then, as UPGRADE.md says.

Every release is a Git tag `vX.Y.Z` with its GitHub release. Packagist publishes it automatically.

## Branches

The branch of the current major version is the default branch.

| Branch | Role | Receives |
| --- | --- | --- |
| `3.x` (default) | The current version: every 3.x release is tagged from it | Features, fixes, deprecations |
| `2.x`, `1.x` | The previous versions | Bug and security fixes for their support period |
| `4.x`, `5.x`... | Created at each major release, then becomes the default branch | Same, for that major |
| `main` | The next major version (`4.x-dev`) | Breaking changes planned for the next major |
| `0.x` | The 0.x versions, no longer supported | Nothing |

The previous major branches keep receiving bug and security fixes for their support period, and every
fix is carried to the newer branches and `main` without a merge commit, so the history stays linear:

- While `main` has no commit of its own, a maintainer fast-forwards it: `git push origin origin/3.x:main`.
- Once it has, each fix is brought over with `git cherry-pick` in a one-commit pull request.

The core, the skeleton and Capsule (`orbel/capsule`) move together: they share the same branches and the same
major and minor numbers. Each repository tags its own patch releases.

## Support

| Line | Bug fixes | Security fixes |
| --- | --- | --- |
| 0.x | No longer supported | No longer supported |
| 1.x (released 2026-12-20) | Until 2028-06-20 | Until 2028-12-20 |
| 2.x (released 2026-12-21) | Until 2028-06-21 | Until 2028-12-21 |
| 3.x (released 2026-12-23) | Until 2028-06-23 | Until 2028-12-23 |
| Each next major | 18 months | 2 years |

The supported PHP versions of a release are those tested in its CI matrix (8.4 and 8.5 from 1.2, 8.6 from 3.8.2), 64-bit
builds only.

## Deprecations

1. A public class, method, option or behaviour is deprecated in a minor release, never removed in it.
2. The deprecated code keeps working and triggers `E_USER_DEPRECATED` with the replacement to use.
3. The deprecation is listed in `CHANGELOG.md` and in the `UPGRADE.md` of the next major.
4. It is removed in the next major.

## Changelog and upgrade notes

- Commits follow [Conventional Commits](https://www.conventionalcommits.org): `feat:`, `fix:`, `docs:`, `refactor:`,
  `test:`, `chore:`; a breaking change adds `!` (`feat!:`) and a `BREAKING CHANGE:` footer.
- `CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com) and is generated from those commits at release time.
- `UPGRADE.md` lists, for each version that breaks something, what to change and how.

## Branch protection

`.github/rulesets/` holds the GitHub rulesets of the repository, applied through Settings > Rules >
Rulesets > New ruleset > Import a ruleset:

- `branches.json` protects the default branch, `main` and every `N.x` branch from `2.x` on: no deletion, no
  force push, changes land through a pull request with resolved threads, and the CI must pass on every PHP version.
- `legacy-branches.json` protects `0.x` and `1.x` the same way, and also requires the `Legacy` check that those
  branches still run.
- `php-8.6-macos.json` requires the checks `PHP 8.6` and `macOS`, only on the branches whose CI runs them: a pull
  request to another one would wait for them for ever. Add a branch once its CI runs both.
- `tags.json` protects the `v*` release tags: only a repository admin can create, move or delete one.

In an emergency, only the maintainers that each file lists in `bypass_actors` can bypass its rules on the branches. Any
repository admin can bypass those of the tags.

## Releasing

1. `orbel check` passes on the branch and the CI is green on every PHP version.
2. Move the `Unreleased` section of `CHANGELOG.md` under the new version and date.
3. Publish a GitHub release with a new tag `vX.Y.Z` on the default branch. The "Release notes"
   workflow copies the version's section of `CHANGELOG.md` into the release.
4. For a new major, create its branch (`3.x`) from `main`, make it the default branch, and bump the
   `dev-main` branch alias in `composer.json` to the next major.
5. Release the skeleton with the same version once its constraint points to the new core.
