<?php

declare(strict_types=1);

/**
 * Finding D13 — the asset-staleness heuristic and its visible marker.
 *
 * Hashed assets are content-addressed, so editing css/js WITHOUT re-running
 * `optimize` used to be silent: pages kept loading the old files. Now the
 * manifest knows it is stale, the layout emits an HTML comment in view-source,
 * and `doctor --deep` reports the same heuristic.
 */

require_once __DIR__ . '/Support/TempDirCleanup.php';

use LombokClarion\View\AssetManifest;

/** manifest + sources under one temp root; returns [root, manifestPath, sourcesDir] */
function stale_fixture(): array
{
    $root = sys_get_temp_dir() . '/lc-stale-' . bin2hex(random_bytes(6));
    mkdir($root . '/storage', 0777, true);
    mkdir($root . '/resources', 0777, true);

    $manifest = $root . '/storage/assets.manifest.php';
    file_put_contents($manifest, "<?php return ['lombok.min.css' => 'lombok.a1b2.css'];\n");
    file_put_contents($root . '/resources/lombok.min.css', '.old{}');

    // Make the manifest strictly NEWER than the source.
    sleep(1);
    touch($manifest);

    return [$root, $manifest, $root . '/resources'];
}

test('D13: a fresh manifest is NOT stale', function () {
    [, $manifest, $sources] = stale_fixture();

    assertFalse(AssetManifest::isManifestStale($manifest, [$sources]));

    $assets = AssetManifest::fromFile($manifest, staleSources: [$sources]);
    assertFalse($assets->isStale());
    assertSame('', $assets->staleComment());
});

test('D13: editing a source after the build makes the manifest STALE', function () {
    [$root, $manifest, $sources] = stale_fixture();

    sleep(1);
    file_put_contents($root . '/resources/lombok.min.css', '.new{}');

    assertTrue(AssetManifest::isManifestStale($manifest, [$sources]));

    $assets = AssetManifest::fromFile($manifest, staleSources: [$sources]);
    assertTrue($assets->isStale());
    assertStringContainsString('ASSET STALE', $assets->staleComment());
    assertStringContainsString('lombokclarion optimize', $assets->staleComment());
});

test('D13: a MISSING manifest is not stale (dev fallback serves unhashed names)', function () {
    assertFalse(AssetManifest::isManifestStale('/nonexistent/manifest.php', [sys_get_temp_dir()]));

    $assets = AssetManifest::fromFile('/nonexistent/manifest.php', staleSources: [sys_get_temp_dir()]);
    assertFalse($assets->isStale());
});

test('D13: staleness defaults OFF (manifest built without staleSources keeps old behaviour)', function () {
    [$root, $manifest, ] = stale_fixture();

    sleep(1);
    file_put_contents($root . '/resources/lombok.min.css', '.changed{}');

    $assets = AssetManifest::fromFile($manifest);
    assertFalse($assets->isStale(), 'without staleSources the heuristic must not run');
});
