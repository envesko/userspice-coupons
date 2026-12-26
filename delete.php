<?php

require_once 'init.php';
// Only the explicit Delete action runs this script.
if (in_array($user->data()->id, $master_account)) {
    $db = DB::getInstance();
    include __DIR__.'/plugin_info.php';
    require_once __DIR__.'/_webroot.php';

    Coupons_syncWebroot($abs_us_root.$us_url_root, true);
    $db->query('DROP TABLE IF EXISTS coupons_history, coupons_permissions, coupons_required_permissions, coupons_rewards, coupons');
    if ($db->error()) {
        usError('Coupons could not remove all of its tables. Review the database before reinstalling.');
        logger($user->data()->id, 'USPlugins', 'Coupons table cleanup failed on delete');
    } else {
        logger($user->data()->id, 'USPlugins', $plugin_name.' tables dropped on delete');
    }
}
