<?php

declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * The plugin has no vendor/ of its own, so its PSR-4 map is registered by hand.
 * The KERNEL autoloader is loaded for the integration suite: `MigratedSqlite`,
 * `FrozenClock`, `DatabasePort`, `TransactionManager`, `EventBus`, `HttpClientPort`.
 * Absent in a checkout with no kernel beside it, and the integration suite then
 * cannot run — the unit suite still can, which is the point of keeping them apart.
 */
$kernel = '/Users/user/Documents/HKMCODE/PHP/vendor/autoload.php';

if (is_file($kernel)) {
    require $kernel;
}

spl_autoload_register(static function (string $class): void {
    foreach ([
        'Plugins\\SchoolMessaging\\Tests\\' => __DIR__ . '/',
        'Plugins\\SchoolMessaging\\'        => dirname(__DIR__) . '/',
    ] as $prefix => $base) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require $file;

            return;
        }
    }
});
