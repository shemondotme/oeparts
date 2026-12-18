<?php

namespace Tests\Unit;

use Tests\TestCase;

class PublicDiskUrlTest extends TestCase
{
    public function test_public_disk_url_has_no_double_slash_when_app_url_ends_with_a_slash(): void
    {
        // The address is set process-wide (putenv, $_ENV, $_SERVER): put every one back, or each later test in this
        // process would think the site lives at https://oeparts.lt.
        $before = [getenv('APP_URL'), $_ENV['APP_URL'] ?? null, $_SERVER['APP_URL'] ?? null];

        try {
            $config = (function (string $appUrl): array {
                putenv('APP_URL='.$appUrl);
                $_ENV['APP_URL'] = $appUrl;
                $_SERVER['APP_URL'] = $appUrl;

                return require base_path('config/filesystems.php');
            })('https://oeparts.lt/');
        } finally {
            [$env, $envArray, $server] = $before;
            putenv($env === false ? 'APP_URL' : 'APP_URL='.$env);

            if ($envArray === null) {
                unset($_ENV['APP_URL']);
            } else {
                $_ENV['APP_URL'] = $envArray;
            }

            if ($server === null) {
                unset($_SERVER['APP_URL']);
            } else {
                $_SERVER['APP_URL'] = $server;
            }
        }

        $this->assertSame('https://oeparts.lt/storage', $config['disks']['public']['url']);
    }
}
