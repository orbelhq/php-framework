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

Every release is a signed Git tag `vX.Y.Z`. Packagist publishes it automatically.

## Branches

| Branch | Content | Receives |
| --- | --- | --- |
| `main` | The next version (`0.2.x-dev` today) | Features, refactorings, deprecations |
| `0.1` | The maintained 0.1 line, created when `v0.1.0` is released | Bug and security fixes, tagged `v0.1.1`, `v0.1.2`... |

Before 1.0 every minor version can break compatibility, so each one gets its own maintenance branch
(`0.1`, `0.2`...). From 1.0, minor versions are compatible, so there is one branch per major version
(`1.x`, `2.x`).

A fix lands on the oldest maintained branch that has the bug, then that branch is merged up
into every newer branch and into `main`. A feature never lands on a maintenance branch.

## Support

| Line | Bug fixes | Security fixes |
| --- | --- | --- |
| 0.x | Latest minor only | Latest minor only |
| Each major from 1.0 | 18 months | 2 years |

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

## Releasing

1. `orbel check` passes on the branch and the CI is green on every PHP version.
2. Move the `Unreleased` section of `CHANGELOG.md` under the new version and date.
3. Tag and push: `git tag -s vX.Y.Z -m "vX.Y.Z" && git push origin vX.Y.Z`.
4. For a new minor (before 1.0) or a new major, create its maintenance branch from the tag (`0.2`, `1.x`) and bump the `dev-main`
   branch alias in `composer.json` to the next minor.
5. Release the skeleton with the same version once its constraint points to the new core.
