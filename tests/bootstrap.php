<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

/**
 * Builds a BILLmanager-like tree for one group (processing/ + lib/<lib>/vendor -> this repository's vendor)
 * so the core can run the generated executables exactly like a module repository does.
 */
function hitechcloud_core_entry(string $group): string
{
    static $root = null;
    $root ??= sys_get_temp_dir() . '/hitechcloud-billmgr-core-' . getmypid();
    $d = \HiTechCloud\BillManager\Definition::for($group);
    $entry = $root . '/processing/' . $d->module();
    if (!is_file($entry)) {
        \HiTechCloud\BillManager\Generator::write($d, $root);
        $lib = $root . '/lib/' . \HiTechCloud\BillManager\Generator::libDir($d);
        @mkdir($lib, 0755, true);
        @symlink(dirname(__DIR__) . '/vendor', $lib . '/vendor');
    }

    return $entry;
}
