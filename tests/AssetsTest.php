<?php

declare(strict_types=1);

namespace tests;

use PHPUnit\Framework\TestCase;

/** public/assets/js is committed: it must match what the installed exhaust ships. */
final class AssetsTest extends TestCase
{
    public function test_published_frontend_client_matches_the_vendor_copy(): void
    {
        $root = dirname(__DIR__);
        $source = $root . '/vendor/seba1rx/exhaust/resources/js';
        $this->assertDirectoryExists($source);

        $files = ['engeen.js'];
        foreach (glob($source . '/drivers/*.js') as $driver) {
            $files[] = 'drivers/' . basename($driver);
        }

        foreach ($files as $relative) {
            $this->assertFileExists($root . '/public/assets/js/' . $relative, "{$relative} is not published");
            $this->assertFileEquals(
                $source . '/' . $relative,
                $root . '/public/assets/js/' . $relative,
                "public/assets/js/{$relative} differs from vendor: run `php bin/publish-assets.php`"
            );
        }
    }

    public function test_publisher_survives_a_missing_dependency(): void
    {
        $tmp = sys_get_temp_dir() . '/engeen-assets-' . bin2hex(random_bytes(4));
        mkdir($tmp . '/bin', 0775, true);
        copy(dirname(__DIR__) . '/bin/publish-assets.php', $tmp . '/bin/publish-assets.php');

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp . '/bin/publish-assets.php') . ' 2>&1', $out, $code);

        $this->assertSame(0, $code, implode("\n", $out));
        $this->assertStringContainsString('not installed', implode("\n", $out));
        exec('rm -rf ' . escapeshellarg($tmp));
    }
}
