# Upgrade guide

Each version that requires a change in your code has a section here, newest first.
Patch releases never need one.

## From 0.3 to 0.4

Nothing to change. Update `orbel/framework`, `orbel/php` and `orbel/capsule` to `^0.4` together.

## From 0.2 to 0.3

Nothing to change. Update `orbel/framework` and `orbel/php` to `^0.3` together. `Router::resource()`
now returns `ResourceRoutes` instead of nothing, so that `->mcp()` can follow it.

## From 0.1 to 0.2

Nothing to change. Update `orbel/framework` and `orbel/php` to `^0.2` together.

## From nothing to 0.1

0.1 is the first release: there is nothing to upgrade.
