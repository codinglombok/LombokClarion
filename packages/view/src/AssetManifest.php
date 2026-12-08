<?php

declare(strict_types=1);

namespace LombokClarion\View;

use LombokClarion\View\Exceptions\ViewException;

/**
 * Injected into whatever composes view data (a controller or a small view
 * factory) — templates call {{ $assets->url('lombok.min.css') }} and get
 * the current content-hashed URL. Loaded from the manifest file written
 * by AssetPublisher; a plain PHP array require, opcache-friendly, no JSON
 * parsing per request (§5).
 *
 * In local dev before `optimize` has ever run, the manifest may not exist:
 * fromFile() then falls back to identity mapping (logical name served
 * as-is), so the dev loop doesn't require a build step.
 *
 * STALENESS (finding D13): hashed assets are content-addressed, so editing
 * a css/js source WITHOUT re-running `optimize` does not error — pages
 * silently load the OLD files and developers spend the difference fighting
 * browser caches. When the manifest is built with $staleSources, fromFile()
 * compares mtimes and isStale() exposes the verdict; layout templates emit
 * {!! $assets->staleComment() !!} so the problem is visible in view-source,
 * and `doctor --deep` reports the same heuristic (finding D9.2).
 */
final class AssetManifest
{
    /**
     * @param array<string, string> $map logical name => hashed filename
     * @param bool $stale true when a source file is newer than the manifest
     */
    public function __construct(
        private readonly array $map,
        private readonly string $baseUrl = '/assets',
        private readonly bool $stale = false,
    ) {
    }

    /**
     * @param list<string>|null $staleSources directories whose mtimes decide
     *        staleness (e.g. [resources/]); null = do not track staleness
     */
    public static function fromFile(string $manifestPath, string $baseUrl = '/assets', ?array $staleSources = null): self
    {
        if (!is_file($manifestPath)) {
            return new self([], $baseUrl);
        }

        /** @var array<string, string> $map */
        $map = require $manifestPath;

        return new self(
            $map,
            $baseUrl,
            $staleSources !== null && self::isManifestStale($manifestPath, $staleSources)
        );
    }

    public function url(string $logicalName): string
    {
        if ($this->map === []) {
            // Dev fallback: no compiled manifest yet — serve unhashed.
            return rtrim($this->baseUrl, '/') . '/' . $logicalName;
        }

        if (!isset($this->map[$logicalName])) {
            throw new ViewException(
                "Asset \"$logicalName\" is not in the manifest. Add it to the optimize wiring " .
                "in bootstrap/console.php and re-run `lombokclarion optimize`."
            );
        }

        return rtrim($this->baseUrl, '/') . '/' . $this->map[$logicalName];
    }

    /**
     * True when pages built with THIS manifest may be serving outdated
     * content-hashed assets (a source file is newer than the manifest).
     * The same heuristic `doctor --deep` reports.
     */
    public function isStale(): bool
    {
        return $this->stale;
    }

    /**
     * For the layout template, raw ({!! !!}): an HTML comment naming the fix
     * when the manifest is stale, empty string otherwise. A comment, not a
     * banner — it must never break a page, only make the cause visible.
     */
    public function staleComment(): string
    {
        return $this->stale
            ? "<!-- ASSET STALE: css/js sources changed after the last build — run `lombokclarion optimize` -->\n"
            : '';
    }

    /**
     * mtime heuristic shared by the view layer (D13) and `doctor --deep`
     * (D9.2): the manifest is stale when any file under $sourceDirs has an
     * mtime newer than the manifest file itself. A MISSING manifest is NOT
     * stale — the dev fallback serves unhashed names and there is nothing
     * to go stale; absence is what doctor's compiled-artifact WARN covers.
     *
     * @param list<string> $sourceDirs
     */
    public static function isManifestStale(string $manifestPath, array $sourceDirs): bool
    {
        if (!is_file($manifestPath)) {
            return false;
        }

        $manifestMtime = (int) filemtime($manifestPath);

        foreach ($sourceDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                /** @var \SplFileInfo $file */
                if ($file->isFile() && (int) $file->getMTime() > $manifestMtime) {
                    return true;
                }
            }
        }

        return false;
    }
}
