# Release and support policy

Orbel follows [Semantic Versioning 2.0](https://semver.org). The core (`orbel/framework`) and the
skeleton (`orbel/php`) share the same major and minor numbers: `orbel/php` 0.1 requires
`orbel/framework` ^0.1.

## Version numbers

| Change | Before 1.0 | From 1.0 |
| --- | --- | --- |
| Patch (`0.1.1`, `1.2.3`) | Bug and security fixes only, never a breaking change | Same |
| Minor (`0.2.0`, `1.3.0`) | New features; may break, every break is listed in `UPGRADE.md` | New features, no breaking change |
| Major (`2.0.0`) | — | Breaking changes, once a year in the first quarter |

Every release is a Git tag `vX.Y.Z` with its GitHub release. Packagist publishes it automatically.

## Branches

Orbel follows the Laravel model: the branch of the current major version is the default branch.

| Branch | Role | Receives |
| --- | --- | --- |
| `1.x` (default) | The current version: every 1.x release is tagged from it | Features, fixes, deprecations |
| `2.x`, `3.x`... | Created at each major release, then becomes the default branch | Same, for that major |
| `main` | The next major version (`2.x-dev` today) | Breaking changes planned for the next major |
| `0.x` | The 0.x versions, no longer supported | Nothing |

The previous major branch keeps receiving bug and security fixes for its support period, and every
fix is carried to the newer branches and `main` without a merge commit, so the history stays linear:

- While `main` has no commit of its own, a maintainer fast-forwards it: `git push origin origin/1.x:main`.
- Once it has, each fix is brought over with `git cherry-pick` in a one-commit pull request.

The core, the skeleton and Capsule (`orbel/capsule`) move together: they share the same branches, and their versions share the
same major number (and the same minor number during 0.x). `orbel/php` 0.1 requires `orbel/framework` ^0.1.
Each repository tags its own patch releases.

## Support

| Line | Bug fixes | Security fixes |
| --- | --- | --- |
| 0.x | No longer supported | No longer supported |
| 1.x (released 2026-12-20) | Until 2028-06-20 | Until 2028-12-20 |
| Each next major | 18 months | 2 years |

The supported PHP versions of a release are those tested in its CI matrix (8.2 to 8.5 for 0.1).

## Deprecations

1. A public class, method, option or behaviour is deprecated in a minor release, never removed in it.
2. The deprecated code keeps working and triggers `E_USER_DEPRECATED` with the replacement to use.
3. The deprecation is listed in `CHANGELOG.md` and in the `UPGRADE.md` of the next major.
4. It is removed in the next major (in the next minor while Orbel is in 0.x).

## Changelog and upgrade notes

- Commits follow [Conventional Commits](https://www.conventionalcommits.org): `feat:`, `fix:`, `docs:`, `refactor:`,
  `test:`, `chore:`; a breaking change adds `!` (`feat!:`) and a `BREAKING CHANGE:` footer.
- `CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com) and is generated from those commits at release time.
- `UPGRADE.md` lists, for each version that breaks something, what to change and how.

## Branch protection

`.github/rulesets/` holds the GitHub rulesets of the repository, applied through Settings > Rules >
Rulesets > New ruleset > Import a ruleset:

- `branches.json` protects the default branch, `main` and every `N.x` branch: no deletion, no force
  push, changes land through a pull request with resolved threads, and the CI must pass on every
  PHP version.
- `tags.json` protects the `v*` release tags: only a repository admin can create, move or delete one.

Repository admins can bypass both rulesets in an emergency.

## Releasing

1. `orbel check` passes on the branch and the CI is green on every PHP version.
2. Move the `Unreleased` section of `CHANGELOG.md` under the new version and date.
3. Publish a GitHub release with a new tag `vX.Y.Z` on the default branch. The "Release notes"
   workflow copies the version's section of `CHANGELOG.md` into the release.
4. For a new major, create its branch (`1.x`) from `main`, make it the default branch, and bump the
   `dev-main` branch alias in `composer.json` to the next major.
5. Release the skeleton with the same version once its constraint points to the new core.
