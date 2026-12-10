<?php

declare(strict_types=1);

/**
 * Dev-only router for `lombokclarion serve` (php -S). NOT used by any
 * production deployment — nginx/FPM and Docker have their own front-controller
 * configs (deploy/), and this file never reaches them.
 *
 * php -S calls this script for EVERY request: return false and it streams
 * the file itself (only correct for real, public, non-dot files under the
 * docroot); otherwise the front controller handles the request.
 *
 * Dotfiles are 404'd explicitly: after finding D1 public/ carries a real
 * .htaccess, and `return false` would happily stream its contents to anyone
 * who asks for /.htaccess. Apache blocks dotfiles via FilesMatch — this is
 * the same rule, in the only form php -S understands.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = basename($path);

if ($base !== '' && $base[0] === '.') {
    http_response_code(404);
    return true;
}

if ($path !== '/' && is_file($_SERVER['DOCUMENT_ROOT'] . $path)) {
    return false;
}

require __DIR__ . '/../public/index.php';
