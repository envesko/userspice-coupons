<?php

require_once 'init.php';
// Both Deactivate and Delete run this script. Only delete.php owns destructive cleanup.
if (in_array($user->data()->id, $master_account)) {
    $db = DB::getInstance();
    include __DIR__.'/plugin_info.php';

    $db->query('DELETE FROM us_plugins WHERE plugin = ?', [$plugin_name]);
    if ($db->error()) {
        usError('Coupons could not remove its plugin registration.');
    }
    deRegisterHooks($plugin_name);
    if ($db->error()) {
        usError('Coupons could not disable its hooks.');
    }
}
