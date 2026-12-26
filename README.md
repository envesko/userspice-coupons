# UserSpice Coupons Plugin

## Changes in 1.1.2

- Deactivating the updated plugin preserves all five coupon tables.
- Concurrent redemptions respect the use limit. A failed permission grant or
  reward entry rolls back the entire redemption, including its history.
- Updates refresh stock pages and preserve custom pages for review.

**Upgrading from 1.1.1?** [Read the upgrade steps](#upgrading-from-111)
before using Plugin Manager. Deactivating that older version can erase coupon data.

## About

This plugin allows you to generate and redeem coupons with permission levels or other integrations you wish to develop for your project.

UserSpice can be downloaded from their [website](https://userspice.com/) or on [GitHub](https://github.com/mudmin/UserSpice5).

## Setting Up

### Recommended (via Spice Shaker)

1. Visit Spice Shaker in your Admin Dashboard
2. Search for "Coupons"
3. Press "Download"
4. Press "Checkout/Install"
5. Click Configure to open the Coupons dashboard.
6. **RECOMMENDED** Add a hyperlink to the redemption page within your project or navigation: `<<PROJECT_URL>>/coupons/`

### Manually

1. Download the release asset `coupons.zip` and extract it.
2. Upload the Plugin Folder to `usersc/plugins`
3. Visit the Plugin Manager
4. Press "Install Plugin"
5. Click Configure to open the Coupons dashboard.
6. **RECOMMENDED** Add a hyperlink to the redemption page within your project or navigation: `<<PROJECT_URL>>/coupons/`

### First visit

Open `/coupons/` as an administrator before sharing the link. If UserSpice
opens Page Manager, confirm the access settings for `coupons/index.php` and
grant access to the intended signed-in users. Return to the page and verify
that the redemption form appears.

## Upgrading from 1.1.1

**Keep 1.1.1 active during the update.** Its Deactivate action drops coupon data.
Back up all five coupon tables and the site's `coupons/` directory first. Pause
redemptions while updating the plugin and running migration `00001`.

The update adds a lookup index to older coupon tables when needed. Allow time
for the database to build it before resuming redemptions.

The update refreshes stock copies of `index.php`, `api.php` and `.htaccess` in
`coupons/`. It preserves unfamiliar files and reports which pages need attention.
If a page is customized, review the changes against the new `files/` version before
resuming redemptions. Move custom behavior into site hooks where possible. Retry
the migration with stock pages to complete the update. A customized page keeps
the migration pending and may still run the old redemption logic.

With this fix installed, Deactivate keeps all five tables and leaves the pages
inactive. Reactivation reuses the data. **Delete** removes the five tables and
recognized stock pages. An upgrade cannot recover data lost to a previous uninstall.

## Redemption behavior

Redemption requires InnoDB for `users`, `user_permission_matches`, `coupons`,
`coupons_history` and `coupons_rewards`. Check older installations before updating.
The plugin does not convert tables. A failed permission grant or reward record
rolls back the entire use, including history. Concurrent requests share the same
use limit. The site hook `Coupons_onCouponRedeem` runs after commit. If it fails,
check the site's custom reward before taking action. The use has already counted.

## Local regression test

Use PHP CLI with PDO MySQL and `proc_open`, a disposable loopback MySQL server
on a nonstandard port, and a UserSpice source tree. Set `US_TEST_SOURCE` to the
directory containing `users/`, and set `US_TEST_PORT`, `US_TEST_USER` and
`US_TEST_PASSWORD` for a test account permitted to create and drop `us_plugin_test_*`
schemas and run triggers. Set `US_TEST_COUPONS_LEGACY` to the extracted 1.1.1
plugin directory containing `files/` to include the upgrade case.
Run `php .github/tests/redemption.php`. The test builds a temporary site and
schema, then removes them. It does not load your site's `init.php`.

## Questions or Issues

If you have any issues please open an issue here on GitHub. This includes feature requests. You can see upcoming features and existing bugs in the issue tracker. If you wish to resolve an issue, you may complete a pull request. Please do not make a pull request for features without opening an issue first.

Pull Requests are expected to be validated with PHP CS Fixer using the following standards. A config file for this is included in the repo.

```
@PSR2, @Symfony, -phpdoc_annotation_without_dot, -phpdoc_no_alias_tag, -phpdoc_separation, -yoda_style
```

Any help with UserSpice can be asked in their [Discord](https://discord.gg/j25FeHu).

---

© 2026 **Envesko** - released under the MIT License (see `LICENSE`). Author, maintainer, and code owner: Envesko. Formerly maintained by Brandin Arsenault.
