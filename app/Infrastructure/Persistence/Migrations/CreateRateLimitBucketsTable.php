<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migrations;

use LombokClarion\Persistence\Migration;
use LombokClarion\Persistence\SchemaBuilder;

/**
 * Backing table for the DB-backed rate-limit store (finding LK-B02):
 * one generic bucket table for every keyed counter — per-route
 * `RateLimit::perMinute()` buckets AND application-level constructs like
 * login lockout (`lockout|<email>`).
 *
 * Composite natural key (bucket_key, window_started_at): windows are FIXED
 * and clock-aligned, so a new window is a new row and two FPM workers agree
 * on the same bucket without coordination. The upsert in
 * DatabaseRateLimitStore relies on this key for its atomic
 * INSERT-ON-CONFLICT increment.
 */
final class CreateRateLimitBucketsTable implements Migration
{
    public function up(SchemaBuilder $schema): void
    {
        $schema->createTable('rate_limit_buckets', [
            'bucket_key' => 'VARCHAR(255) NOT NULL',
            'window_started_at' => 'BIGINT NOT NULL',
            'hits' => 'BIGINT NOT NULL DEFAULT 0',
        ], ['PRIMARY KEY (bucket_key, window_started_at)']);

        // Hot-path lookup shape: the increment reads the CURRENT window for
        // one key. window_started_at leads the composite PK, so this index
        // keeps the opportunistic garbage collection (DELETE ... WHERE
        // window_started_at < ?) from scanning.
        $schema->createIndex('rate_limit_buckets', ['window_started_at']);
    }

    public function down(SchemaBuilder $schema): void
    {
        $schema->dropTable('rate_limit_buckets');
    }

    public function runsInTransaction(SchemaBuilder $schema): bool
    {
        return $schema->migrationsAreTransactionalByDefault();
    }
}
