<?php

declare(strict_types=1);

use App\Models\Device;

/**
 * Test bootstrap.
 *
 * The suite runs standalone on Testbench by default, so the matchers, the
 * comparison engine and the sync services can be exercised on any machine
 * without a LibreNMS install. When LIBRENMS_ROOT points at a real LibreNMS
 * checkout — or one is found beside the package — its autoloader is used
 * instead and the same tests run against the genuine models.
 */
require_once __DIR__.'/../vendor/autoload.php';

$root = getenv('LIBRENMS_ROOT') ?: null;
foreach ([$root, __DIR__.'/../../librenms', __DIR__.'/../../../..'] as $candidate) {
    if ($candidate && is_file($candidate.'/artisan') && is_file($candidate.'/vendor/autoload.php')) {
        $root = realpath($candidate);
        break;
    }
    $root = null;
}

if ($root !== null) {
    define('NETBOX_CONTEXT_LIBRENMS_ROOT', $root);
    require_once $root.'/vendor/autoload.php';
}

// Only stand in for LibreNMS when the real thing is absent. class_exists with
// autoloading returns false when no autoloader can supply the class, which is
// exactly the condition we want to detect.
if (! class_exists(Device::class)) {
    require_once __DIR__.'/Stubs/librenms.php';
}
