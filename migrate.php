<?php

// The downloader includes this script without running install.php.
include __DIR__.'/plugin_info.php';
if (in_array($user->data()->id, $master_account) && pluginActive($plugin_name, true)) {
    require_once __DIR__.'/_webroot.php';
    $db = DB::getInstance();
    $check = $db->query('SELECT id, updates FROM us_plugins WHERE plugin = ?', [$plugin_name])->first();
    if (!$check) {
        usError('Coupons could not read its update history.');

        return;
    }
    $existing = ($check->updates == '') ? [] : json_decode($check->updates, true);
    if (!is_array($existing)) {
        usError('Coupons found invalid update history. Review the plugin registration before retrying.');

        return;
    }

    if (!in_array('00001', $existing, true)) {
        // Existing installations predate the lookup index used by the redemption lock.
        $lookup = $db->query("SHOW INDEX FROM coupons WHERE Column_name = 'Coupon'
            AND Seq_in_index = 1 AND Sub_part IS NULL AND Index_type = 'BTREE'");
        if (!$lookup->error() && !$lookup->count()) {
            $db->query('ALTER TABLE coupons ADD INDEX idx_coupons_code (Coupon)');
        }
        if ($db->error()) {
            usError('Coupons could not verify or create the coupon lookup index. Check the table and retry the update.');

            return;
        }

        $ready = $couponsWebrootReady ?? Coupons_syncWebroot($abs_us_root.$us_url_root);
        unset($couponsWebrootReady);
        if (!$ready) {
            logger($user->data()->id, 'Migrations', 'Coupons webroot update needs manual review');

            return;
        }
        $existing[] = '00001';
        if (!$db->update('us_plugins', $check->id, ['updates' => json_encode($existing), 'last_check' => date('Y-m-d H:i:s')])) {
            usError('Coupons updated its pages but could not save the migration status.');
        } else {
            logger($user->data()->id, 'Migrations', 'Coupons webroot update 00001 completed');
        }
    }
}
