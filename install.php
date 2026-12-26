<?php

require_once 'init.php';
if (in_array($user->data()->id, $master_account)) {
    $db = DB::getInstance();
    include __DIR__.'/plugin_info.php';
    require_once __DIR__.'/_webroot.php';

    // A 1.1.1 deactivation could leave only this table. Never reuse its orphaned IDs.
    $db->query('CREATE TABLE IF NOT EXISTS coupons_required_permissions( kCouponRequiredPermissionID int(11) UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT, fkCouponID int(11) UNSIGNED NOT NULL, fkPermissionID int(11) UNSIGNED NOT NULL) ENGINE=InnoDB');
    if ($db->error()) {
        usError('Coupons could not prepare required permissions. Check the database before retrying.');

        return;
    }
    $prior = $db->query("SELECT MAX(fkCouponID) AS last_id FROM coupons_required_permissions
        WHERE NOT EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons')");
    if ($db->error()) {
        usError('Coupons could not check for retained permission rules. Check the database before retrying.');

        return;
    }
    $firstId = (int) $prior->first()->last_id + 1;
    if ($firstId > 1) {
        usError('Coupons found permission rules left by an older uninstall. They were preserved. New coupons will start above those IDs.');
    }

    $queries = [
        [
            'Description' => 'Create coupons table',
            'SQL' => 'CREATE TABLE IF NOT EXISTS coupons( kCouponID int(11) UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT, Coupon varchar(255) NOT NULL, CouponType varchar(255) NULL, CouponGeneratedByUserId int(11) UNSIGNED NOT NULL, CouponGeneratedDate datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(), CouponUseLimit int(11) UNSIGNED NULL, CouponExpirationDate datetime NULL, KEY (Coupon)) ENGINE=InnoDB AUTO_INCREMENT='.$firstId,
        ],
        [
            'Description' => 'Create coupons_history table',
            'SQL' => 'CREATE TABLE IF NOT EXISTS coupons_history( kCouponHistoryID int(11) UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT, fkCouponID int(11) UNSIGNED NOT NULL, fkUserID int(11) UNSIGNED NOT NULL, CouponHistoryDate datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(), KEY (fkCouponID)) ENGINE=InnoDB',
        ],
        [
            'Description' => 'Create coupons_permissions table',
            'SQL' => 'CREATE TABLE IF NOT EXISTS coupons_permissions( kCouponPermissionID int(11) UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT, fkCouponID int(11) UNSIGNED NOT NULL, fkPermissionID int(11) UNSIGNED NOT NULL) ENGINE=InnoDB',
        ],
        [
            'Description' => 'Create coupons_rewards table',
            'SQL' => 'CREATE TABLE IF NOT EXISTS coupons_rewards( kCouponRewardID int(11) UNSIGNED NOT NULL PRIMARY KEY AUTO_INCREMENT, RewardGiven datetime NOT NULL DEFAULT CURRENT_TIMESTAMP(), RewardRevoked datetime NULL, RewardType varchar(255) NULL, RewardId varchar(255) NULL) ENGINE=InnoDB',
        ],
    ];

    foreach ($queries as $query) {
        $db->query($query['SQL']);
        if (!$db->error()) {
            logger($user->data()->id, 'Coupons', "[INSTALL] [SQL] [SUCCESS] {$query['Description']}");
        } else {
            usError("Coupons could not complete installation. {$query['Description']} failed.");
            logger($user->data()->id, 'Coupons', "[INSTALL] [SQL] [WARNING] {$query['Description']} failed", json_encode(['ERROR' => $db->errorString()]));

            return;
        }
    }

    // UserSpice also runs migrate.php in this activation request.
    $couponsWebrootReady = Coupons_syncWebroot($abs_us_root.$us_url_root);

    $hooks = [];
    registerHooks($hooks, $plugin_name);

    $check = $db->query('SELECT * FROM us_plugins WHERE plugin = ?', [$plugin_name])->count();
    if (!$check) {
        $fields = [
            'plugin' => $plugin_name,
            'status' => 'installed',
        ];
        $db->insert('us_plugins', $fields);
        if (!$db->error()) {
            logger($user->data()->id, 'USPlugins', $plugin_name.' installed');
        } else {
            err($plugin_name.' was not installed');
            logger($user->data()->id, 'USPlugins', 'Failed to to install plugin, Error: '.$db->errorString());
        }
    }
}
