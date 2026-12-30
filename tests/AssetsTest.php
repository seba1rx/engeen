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

    /**
     * The optional packages are dev dependencies of the skeleton: their browser clients are
     * committed under public/assets/js and must match the installed copies.
     */
    public function test_published_optional_clients_match_the_vendor_copies(): void
    {
        $root = dirname(__DIR__);
        $files = [
            'exhaust-websocket/exhaust-websocket.js' => 'vendor/seba1rx/exhaust-websocket/assets/exhaust-websocket.js',
            'exhaust-websocket/exhaust-websocket-engeen.js' => 'vendor/seba1rx/exhaust-websocket/assets/exhaust-websocket-engeen.js',
            'exhaust-websocket/exhaust-websocket-tabmanager.js' => 'vendor/seba1rx/exhaust-websocket/assets/exhaust-websocket-tabmanager.js',
            'tabmanager/seba1rx_tabmanagerclient.js' => 'vendor/seba1rx/tabmanager/assets/seba1rx_tabmanagerclient.js',
        ];
        foreach ($files as $relative => $source) {
            $this->assertFileExists($root . '/' . $source, "{$source}: run composer install (dev dependencies)");
            $this->assertFileEquals(
                $root . '/' . $source,
                $root . '/public/assets/js/' . $relative,
                "public/assets/js/{$relative} differs from vendor: run `php bin/publish-assets.php`"
            );
        }
    }

    /** centrifuge-js is committed (exhaust-websocket needs exactly 5.8.0). */
    public function test_centrifuge_client_is_the_pinned_version(): void
    {
        $file = dirname(__DIR__) . '/public/assets/libraries/centrifuge-5.8.0/centrifuge.js';
        $this->assertFileExists($file);
        // sha256 of dist/centrifuge.js of the npm package centrifuge@5.8.0
        $this->assertSame('2e9a24e8495900b030008edd8a8d3746a218a213044b5ed15635fbadac24d4b8', hash_file('sha256', $file));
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
