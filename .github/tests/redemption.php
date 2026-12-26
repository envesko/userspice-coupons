<?php

// Exercise the installed webroot handlers, not a separate copy of the redemption logic.
if (PHP_SAPI !== 'cli') {
    exit;
}
// A new request after deactivation does not load the plugin's functions.php.
if (($argv[1] ?? '') === 'inactive') {
    $schema = (string) getenv('US_TEST_SCHEMA');
    if (!preg_match('/^us_plugin_test_[0-9a-f]{16}$/D', $schema)
        || !chdir(sys_get_temp_dir().'/'.$schema.'/coupons')) {
        exit(2);
    }
    $us_url_root = '/';
    class Redirect
    {
        public static function to($url)
        {
            exit('redirect:'.$url);
        }
    }
    class DB
    {
        public static function getInstance()
        {
            return new self();
        }
    }
    if ($argv[2] === 'api') {
        register_shutdown_function(static function () { echo "\n".http_response_code(); });
        require './api.php';
    } else {
        require './index.php';
    }
    exit(1);
}
require __DIR__.'/bootstrap.php';
require $source.'/users/helpers/permissions.php';

function securePage($uri)
{
    return true;
}
function resultBlock($errors, $successes)
{
    return '';
}
class Session
{
    public static function get($key)
    {
        return null; // No session errors on a fresh visit.
    }

    public static function delete($key)
    {
    }
}
class Input
{
    public static function get($key)
    {
        return $_POST[$key] ?? '';
    }
}
class Server
{
    public static function get($key)
    {
        return $_SERVER[$key] ?? '';
    }
}
function Coupons_onCouponRedeem($coupon)
{
    global $db, $user;
    check(!$db->inTransaction(), 'Hook called before commit');
    sql('INSERT INTO fixture_hooks VALUES (?, ?)', [$coupon->kCouponID, $user->id]);
    if ($coupon->Coupon === 'HOOK') {
        throw new RuntimeException('Site reward was not confirmed');
    }
}
function redeem($code, $byLink = false)
{
    global $user, $db, $abs_us_root, $us_url_root;
    $_SERVER['PHP_SELF'] = '/coupons/index.php';
    $_SERVER['REQUEST_URI'] = $byLink ? '/coupons/redeem/'.$code.'/' : '/coupons/';
    $_POST = $byLink ? [] : ['coupon_code_submit' => '1', 'coupon_code' => $code];
    $cwd = getcwd();
    chdir($abs_us_root.'/coupons');
    ob_start();
    include 'index.php';
    $html = ob_get_clean();
    check(strpos($html, 'Deprecated:') === false, 'No PHP deprecation in the redemption page');
    chdir($cwd);

    return strpos($html, "You've redeemed the code!") !== false;
}
function rowsIn($table)
{
    return (int) sql("SELECT COUNT(*) AS n FROM $table")->first()->n;
}

function inactiveResponse($page)
{
    $process = proc_open([PHP_BINARY, __FILE__, 'inactive', $page], [1 => ['pipe', 'w']], $pipes);
    check($process !== false, 'Start inactive Coupons request');
    $response = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    check(proc_close($process) === 0, "Inactive $page request did not crash");

    return trim($response);
}

if ($worker) {
    $user->id = (int) $argv[2];
    echo "ready\n";
    fflush(STDOUT);
    fgets(STDIN);
    exit(redeem('FINAL', true) ? 0 : 3);
}

mkdir($abs_us_root.'/users/includes/template', 0700, true);
touch($abs_us_root.'/users/includes/template/prep.php');
touch($abs_us_root.'/users/includes/html_footer.php');
sql('CREATE TABLE users (id INT PRIMARY KEY) ENGINE=InnoDB');
sql('INSERT INTO users VALUES (1), (2), (3)');
sql('CREATE TABLE user_permission_matches (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, permission_id INT) ENGINE=InnoDB');
sql('CREATE TABLE fixture_hooks (coupon_id INT, user_id INT)');
sql("INSERT INTO coupons (kCouponID, Coupon, CouponGeneratedByUserId, CouponUseLimit, CouponExpirationDate)
    VALUES (1, 'LIMITED', 1, 1, NULL), (2, 'EXPIRED', 1, 2, '2000-01-01'), (3, 'FINAL', 1, 1, NULL),
           (4, 'UNLIMITED', 1, NULL, NULL), (5, 'GATED', 1, NULL, NULL),
           (6, 'LIMITED', 1, 1, '2000-01-01')");
sql('INSERT INTO coupons_permissions (fkCouponID, fkPermissionID) VALUES (1, 6), (1, 7), (3, 9), (4, 6)');
sql('INSERT INTO coupons_required_permissions (fkCouponID, fkPermissionID) VALUES (5, 7), (5, 8)');
check(!redeem('EXPIRED') && !redeem('GATED'), 'Expiry and required permissions are enforced');

sql("CREATE TRIGGER deny_second BEFORE INSERT ON user_permission_matches FOR EACH ROW
     BEGIN IF NEW.permission_id = 7 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Grant failed'; END IF; END");
check(!redeem('LIMITED'), 'Failed permission grant must not show success');
sql('DROP TRIGGER deny_second');
sql("CREATE TRIGGER deny_tracking BEFORE INSERT ON coupons_rewards FOR EACH ROW
     SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tracking failed'");
check(!redeem('LIMITED'), 'Tracking failure must not consume the last use');
sql('DROP TRIGGER deny_tracking');
$rollbackRewardLog = true;
check(!redeem('LIMITED') && !$rollbackRewardLog, 'An interrupted transaction stops the remaining grants');
foreach (['user_permission_matches', 'coupons_history', 'coupons_rewards', 'fixture_hooks'] as $table) {
    check(rowsIn($table) === 0, "No partial writes to $table");
}
check(redeem('limited') && !redeem('LIMITED', true), 'Retry once after rollback and enforce total limit');
check(redeem('GATED') && redeem('UNLIMITED', true) && redeem('UNLIMITED'), 'Any qualifying permission, custom rewards and unlimited use');
check(rowsIn('coupons_rewards') === 2 && rowsIn('user_permission_matches') === 2, 'Only new grants tracked');
check(rowsIn('fixture_hooks') === 4 && rowsIn('coupons_history') === 4, 'Exactly one hook per committed redemption');

$workers = [];
foreach ([2, 3] as $id) {
    $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $id], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
    check($process && trim(fgets($pipes[1])) === 'ready', 'Second connection ready');
    $workers[] = [$process, $pipes];
}
foreach ($workers as [$process, $pipes]) {
    fwrite($pipes[0], "go\n");
    fclose($pipes[0]);
}
$outcomes = [];
foreach ($workers as [$process, $pipes]) {
    echo stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $outcomes[] = proc_close($process);
}
sort($outcomes);
check($outcomes === [0, 3], 'Two concurrent requests have exactly one winner');
check(rowsIn('coupons_history') === 5 && rowsIn('fixture_hooks') === 5
    && rowsIn('coupons_rewards') === 3 && rowsIn('user_permission_matches') === 3, 'Last use awarded once');

sql("INSERT INTO coupons (Coupon, CouponGeneratedByUserId, CouponUseLimit) VALUES ('HOOK', 1, 1)");
$hook = Coupons_redeemCoupon('HOOK');
check($hook['state'] && !empty($hook['hook_failed']) && !redeem('HOOK')
    && rowsIn('coupons_history') === 6 && rowsIn('fixture_hooks') === 6,
    'A failing site hook reports the committed use and cannot cause a second grant');

$web = $abs_us_root.'/coupons/';
file_put_contents($web.'local.txt', 'site file');
$legacy = getenv('US_TEST_COUPONS_LEGACY');
if (!$legacy) {
    echo "SKIP Coupons 1.1.1 upgrade. Set US_TEST_COUPONS_LEGACY to the extracted plugin directory.\n";
} else {
    // Pin the public ZIP's pages so pointing this at the current checkout cannot pass.
    $pages = [
        'index.php' => 'a9e79ceb024210d9f21477cc0206f536c07f0b3f78dcc9b4f0b555efcbe808db',
        'api.php' => 'd21bdc298cd7b4668fadf0ed1652753a8f53ae82c6a22c8ba5baf2666f1ecc17',
    ];
    foreach ($pages as $page => $expected) {
        $path = $legacy.'/files/'.$page;
        check(is_file($path) && hash('sha256', str_replace("\r\n", "\n", file_get_contents($path))) === $expected,
            "Expected the public Coupons 1.1.1 copy of $page");
        check(copy($path, $web.$page), "Install legacy $page");
    }
    $historySql = 'SELECT * FROM coupons_history ORDER BY kCouponHistoryID';
    $history = sql($historySql)->results();
    sql("UPDATE us_plugins SET updates = '[]' WHERE plugin = 'coupons'");
    sql('ALTER TABLE coupons DROP INDEX Coupon'); // The public 1.1.1 schema only has its primary key.
    lifecycle('migrate'); // An active Spice Shaker update skips install.php.
    $lookup = "SHOW INDEX FROM coupons WHERE Column_name = 'Coupon' AND Seq_in_index = 1 AND Sub_part IS NULL";
    check(sql($lookup)->count() === 1, 'An active upgrade adds a coupon lookup index');
    foreach ($pages as $page => $expected) {
        check(file_get_contents($web.$page) === file_get_contents($pluginDir.'/files/'.$page), "Upgrade refreshes stock $page");
    }
    check(sql($historySql)->results() == $history && !redeem('FINAL'), 'Upgrade preserves history and exhausted limits');
    check(file_get_contents($web.'local.txt') === 'site file', 'Upgrade retains unrelated files');
    check(in_array('00001', json_decode(sql("SELECT updates FROM us_plugins WHERE plugin = 'coupons'")->first()->updates, true), true),
        'Successful 1.1.1 upgrade is recorded');
    // A retry must accept an equivalent site-owned index under a different name.
    $index = sql($lookup)->first()->Key_name;
    sql("ALTER TABLE coupons RENAME INDEX $index TO site_lookup");
    sql("UPDATE us_plugins SET updates = '[]' WHERE plugin = 'coupons'");
    lifecycle('migrate');
    check(sql($lookup)->count() === 1 && sql($lookup)->first()->Key_name === 'site_lookup',
        'A migration retry reuses the existing lookup index');
    check(json_decode(sql("SELECT updates FROM us_plugins WHERE plugin = 'coupons'")->first()->updates, true) === ['00001'],
        'Retry records the migration with the site-owned index');
}
$custom = "<?php // Site-specific customization\n";
file_put_contents($web.'api.php', $custom);
$tables = ['coupons', 'coupons_history', 'coupons_permissions', 'coupons_required_permissions', 'coupons_rewards'];
$counts = array_map('rowsIn', $tables);
lifecycle('uninstall');
check(file_exists($web.'local.txt') && !pluginActive('coupons'), 'Deactivation leaves unrelated files intact');
check(array_map('rowsIn', $tables) === $counts, 'All coupon data survives deactivation');
installPlugin();
check(array_map('rowsIn', $tables) === $counts && pluginActive('coupons'), 'All data survives reactivation');
check(file_get_contents($web.'api.php') === $custom && !empty($notices), 'Preserve and flag custom page');
check(!sql('SELECT updates FROM us_plugins')->first()->updates, 'Incomplete migration is retryable');
unlink($web.'api.php');
lifecycle('migrate');
check(file_get_contents($web.'api.php') === file_get_contents($pluginDir.'/files/api.php'), 'Retry restores missing stock file');
check(in_array('00001', json_decode(sql('SELECT updates FROM us_plugins')->first()->updates, true), true), 'Migration recorded after success');
lifecycle('uninstall');
check(inactiveResponse('index') === 'redirect:/', 'Inactive webroot redirects to the site root');
[$body, $status] = explode("\n", inactiveResponse('api'));
check($status === '503' && json_decode($body, true) === ['state' => 'error', 'error' => 'plugin_inactive'],
    'Inactive API reports unavailable instead of running the coupon lookup');
file_put_contents($web.'api.php', $custom);
lifecycle('delete');
check(!file_exists($web.'index.php') && file_get_contents($web.'api.php') === $custom && file_exists($web.'local.txt'), 'Explicit delete only removes owned pages');
check(sql("SHOW TABLES LIKE 'coupons%'")->count() === 0, 'Only explicit delete drops coupon tables');
echo "PASS Coupons lifecycle, partial failures, permission checks and simultaneous redemption\n";
