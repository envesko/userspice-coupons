<?php

// UserSpice extracts updates under usersc/plugins. The public copies live separately.
function Coupons_webrootHash($file)
{
    $contents = @file_get_contents($file);

    return $contents === false ? null : hash('sha256', str_replace("\r\n", "\n", $contents));
}

function Coupons_syncWebroot($root, $delete = false)
{
    // Known stock files, in order: 1.0.2, 1.1.1 release ZIP, post-release master.
    // Keep old fingerprints here whenever a shipped page changes.
    $stock = [
        'index.php' => [
            '93a5fe5dd24d6fc89f7d97dbdfbd2dbd932bfbadeec9405f69fc83096d29d169',
            'a9e79ceb024210d9f21477cc0206f536c07f0b3f78dcc9b4f0b555efcbe808db',
            '6c4d45a4f0a37b1ce6a5a8e8fa4afa7b6a734c94a21dd82dbd30d74dfe274234',
        ],
        'api.php' => [
            'abaac33dae2043ca52e6cfa2eebb31074f65b1f18397bbd6e1dc37e51276c1d7',
            'd21bdc298cd7b4668fadf0ed1652753a8f53ae82c6a22c8ba5baf2666f1ecc17',
            'f2a5bb5b42a89bf742b5a5bdad645051f0a4b6dd2a48dc5a198e6d76972d6561',
        ],
        '.htaccess' => ['761bfe22a9a71e375ece491452474fe6061cecd3c95ebbe8c6e1af8b5118daef'],
    ];

    $dir = $root.'coupons';
    if ($delete && !file_exists($dir)) {
        return true;
    }
    if (is_link($dir) || (!is_dir($dir) && ($delete || !@mkdir($dir, 0755)))) {
        usError('Coupons could not manage the coupons directory. Check its location and permissions.');

        return false;
    }

    $complete = true;
    foreach ($stock as $name => $previous) {
        $source = __DIR__.'/files/'.$name;
        $target = $dir.'/'.$name;
        $current = Coupons_webrootHash($source);
        if (is_link($target) || file_exists($target)) {
            $installed = !is_link($target) && is_file($target) ? Coupons_webrootHash($target) : null;
            if ($installed === null || ($installed !== $current && !in_array($installed, $previous, true))) {
                usError("Coupons preserved coupons/$name. Review local changes before using this page.");
                $complete = false;
                continue;
            }
            if ($delete) {
                if (!@unlink($target)) {
                    usError("Coupons could not remove coupons/$name.");
                    $complete = false;
                }
                continue;
            }
            if ($installed === $current) {
                continue;
            }
        } elseif ($delete) {
            continue;
        }

        // Stage beside the destination so a partial copy cannot replace a working page.
        $temp = $target.'.'.bin2hex(random_bytes(8)).'.tmp';
        if ($current === null || !@copy($source, $temp) || Coupons_webrootHash($temp) !== $current || !@rename($temp, $target)) {
            if (is_file($temp)) {
                @unlink($temp);
            }
            usError("Coupons could not update coupons/$name. Check permissions and retry.");
            $complete = false;
        }
    }

    return $complete;
}
