<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Migrations\CreateAuthTables;
use App\Infrastructure\Persistence\Migrations\CreateRateLimitBucketsTable;
use App\Infrastructure\Persistence\Migrations\CreateWidgetsTable;

return [
    CreateWidgetsTable::class,
    CreateAuthTables::class,
    // Finding LK-B02: backing table for the DB-backed rate-limit store —
    // created HERE, by migrate, so ServiceFactories::rateLimitStore() can
    // auto-pick the DB store on per-request runtimes (FPM / php -S).
    CreateRateLimitBucketsTable::class,
];
