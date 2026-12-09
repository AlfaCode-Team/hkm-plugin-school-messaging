<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every table in this plugin is school-private, so every table is created in
 * the TENANT database only, by `tenant:migrate` from `database/tenant-template/`.
 *
 * `database/migrations/` runs on the CENTRAL database. A per-school migration
 * placed there as well creates the same table centrally, where no school's
 * rows belong. This plugin used to ship each migration to both directories;
 * that put every per-school table in the central database too. See docs/PORT.md.
 */
final class MigrationParityTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../database';

    /** Per-school: tenant-template only. */
    private const TENANT_TABLES = [
        '2026_11_11_000201_create_messages_table.php',
        '2026_11_11_000202_create_mssg_meta_table.php',
        '2026_11_11_000203_create_finance_chat_reports_table.php',
        '2026_11_11_000204_create_finance_chat_unlocks_table.php',
    ];

    /** Platform-wide: central only. None: every table here is school-private. */
    private const CENTRAL_ONLY = [];

    /** @return list<string> */
    private function names(string $dir): array
    {
        return array_map('basename', glob(self::ROOT . '/' . $dir . '/*.php') ?: []);
    }

    #[Test]
    public function the_tenant_template_holds_exactly_the_per_school_tables(): void
    {
        self::assertNotEmpty(self::TENANT_TABLES);
        self::assertSame(self::TENANT_TABLES, $this->names('tenant-template'));
    }

    #[Test]
    public function the_central_directory_holds_exactly_the_platform_tables(): void
    {
        self::assertSame(
            self::CENTRAL_ONLY,
            $this->names('migrations'),
            'a per-school table in the central database is the defect this test exists for',
        );
    }

    /**
     * THE REGRESSION GUARD. Every tenant migration present in tenant-template
     * is checked against migrations/ by its actual file names, so re-adding a
     * duplicate fails here even if someone forgets to update the list above.
     */
    #[Test]
    public function no_tenant_migration_is_also_run_on_the_central_database(): void
    {
        foreach ($this->names('tenant-template') as $name) {
            self::assertFileDoesNotExist(
                self::ROOT . '/migrations/' . $name,
                $name . ' is a per-school table and must not be created in the central database',
            );
        }
    }

    #[Test]
    public function a_central_only_migration_is_not_in_the_tenant_template(): void
    {
        $copied = array_values(array_filter(
            self::CENTRAL_ONLY,
            static fn (string $name): bool => is_file(self::ROOT . '/tenant-template/' . $name),
        ));

        self::assertSame([], $copied, 'platform-wide migrations must NOT be copied into tenant-template');
    }
}
