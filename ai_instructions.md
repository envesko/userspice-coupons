# Coupons - AI instructions

Create and redeem coupons with limited/unlimited uses that grant UserSpice permission levels (or
other custom rewards). Maintained by Envesko.

## Public functions (functions.php)
- `Coupons_getCoupons($code)` - look up a coupon by code; returns state/data/error.
- `Coupons_validateCoupon($code)` checks eligibility without consuming a use.
- `Coupons_redeemCoupon($code)` rechecks eligibility under lock. Call outside
  caller transactions. A true `state` means history and permission rewards committed.
  If `hook_failed` is set, investigate the site hook without repeating the redemption.

## Tables
`coupons` · `coupons_history` (redemptions) · `coupons_permissions` (rewards granted) ·
`coupons_required_permissions` (gates who may redeem) · `coupons_rewards`.

## Lifecycle files
install.php (tables) · activate.php (status active) · uninstall.php (deactivate, retain data) ·
delete.php (drop tables) · migrate.php (numbered updates) · configure.php (admin UI) ·
files/ (webroot UI and lookup-only `api.php`). Migration 00001 refreshes known
stock pages. Preserve custom pages. Add fingerprints to `_webroot.php` before
changing a shipped page. See README for upgrades from 1.1.1.

## Key conventions
The `files/api.php` endpoint is master/permission-2 gated + CSRF-checked (`Token::check`). SQL is
parameter-bound. Bumped to UserSpice 6.1.0. `update.php` is deprecated (now a stub); schema changes
go in `migrate.php`.
