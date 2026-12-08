<?php

declare(strict_types=1);

namespace LombokClarion\Http;

/**
 * Detects a sub-directory install and returns the actionable error for it —
 * finding D3.1. The framework serves from the DOMAIN ROOT only: routes match
 * the full REQUEST_URI and asset URLs render absolute (`/assets/...`), so
 * `http://localhost/erp-lc/login` can never match a route, and every
 * asset 404s. Without this guard the developer blames the (new) .htaccess,
 * when the installation shape is the actual problem.
 *
 * Signal, not guesswork: under Apache/FPM the front controller's SCRIPT_NAME
 * shows where index.php really sits.
 *
 *   docroot = public/          -> SCRIPT_NAME = /index.php        (dir "")     OK
 *   docroot = root, Laragon
 *   auto-vhost shim            -> SCRIPT_NAME = /public/index.php (dir /public) OK
 *   sub-directory install      -> SCRIPT_NAME = /erp/public/index.php           VIOLATION
 *
 * Only a dev-gated check (APP_ENV in local/dev/development/testing): in
 * production the deploy topology is the operator's responsibility and the
 * guard refuses to guess. cli-server (php -S / `lombokclarion serve`) is
 * exempt — it is always docroot-rooted, and its SCRIPT_NAME points at the
 * router script, which would false-positive.
 */
final class DevInstallGuard
{
    /** Same family appKey()/debugEnabled()/doctor accept as non-production. */
    private const LOCAL_ENVS = ['local', 'dev', 'development', 'testing'];

    /**
     * @param array<string, mixed> $server typically $_SERVER
     * @param string|false|null $appEnv the APP_ENV value, false/null when unset
     * @return string|null the message to emit (HTTP 500, text/plain) or null when fine
     */
    public static function violation(array $server, string|false|null $appEnv, string $sapi = PHP_SAPI): ?string
    {
        if ($sapi === 'cli-server') {
            return null;
        }

        if (!in_array($appEnv, self::LOCAL_ENVS, true)) {
            return null;
        }

        // Normalise BEFORE dirname: dirname() only understands forward
        // slashes, and a Windows-style SCRIPT_NAME would otherwise dirname
        // down to "." and read as a root-relative directory.
        $scriptName = strtr((string) ($server['SCRIPT_NAME'] ?? ''), '\\', '/');

        // Normalise AFTER dirname too: on Windows builds dirname() hands back
        // backslash-separated results — a root-relative SCRIPT_NAME like
        // "/index.php" dirnames down to "\\" — and rtrim('/', ...) cannot
        // strip a trailing backslash. The docroot check below then saw "\\"
        // instead of "" and false-positived the CLEANEST install shape with
        // "Sub-directory install detected". Windows CI caught it
        // (Test (Windows, PHP 8.3)); a Laragon/Apache Windows dev would have
        // hit the same 500 on a stock install.
        $scriptDir = rtrim(strtr(dirname($scriptName), '\\', '/'), '/');

        // "" = docroot IS public/. "/public" = docroot is the project root and
        // the root .htaccess shim rewrote into public/ (Laragon auto-vhost).
        // Anything deeper means the app lives under a URL prefix.
        if ($scriptDir === '' || $scriptDir === '/public') {
            return null;
        }

        return sprintf(
            "Sub-directory install detected (front controller at %s/index.php).\n\n"
            . "LombokClarion serves from the domain ROOT only — routes match the full request path and asset URLs "
            . "are absolute, so URLs like http://localhost%s/ cannot resolve.\n\n"
            . "Fix (pick one):\n"
            . "  1. Laragon / vhost: use the auto-vhost — http://<folder>.test/ — or a vhost whose docroot is the public/ directory.\n"
            . "  2. Dev server: php bin/lombokclarion serve\n\n"
            . "See docs/DEPLOYMENT.md, section \"Laragon (Windows)\".\n",
            $scriptDir,
            $scriptDir
        );
    }
}
