<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * A SECOND CONNECTION — the one the kernel builds the TransactionManager on.
 *
 * `OnDemandLoader:103` binds the manager with a factory over the CoreContainer's
 * DatabasePort, which reaches past the module. This stands in for that handle:
 * it counts its own transactions and touches no database, so a `begin()` taken
 * on it is provably on the wrong connection. Every query throws, so a repository
 * that ever reached for it would fail loudly.
 */
final class DetachedPort implements DatabasePort
{
    public int $begins = 0;

    private bool $inTransaction = false;

    public function query(string $sql, array $params = []): array
    {
        throw $this->unreachable();
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        throw $this->unreachable();
    }

    public function execute(string $sql, array $params = []): int
    {
        throw $this->unreachable();
    }

    public function upsert(string $table, array $values, array $conflictColumns, ?array $updateColumns = null): int
    {
        throw $this->unreachable();
    }

    public function lastInsertId(?string $sequence = null): string
    {
        throw $this->unreachable();
    }

    public function beginTransaction(): void
    {
        $this->begins++;
        $this->inTransaction = true;
    }

    public function commit(): void
    {
        $this->inTransaction = false;
    }

    public function rollback(): void
    {
        $this->inTransaction = false;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    private function unreachable(): \RuntimeException
    {
        return new \RuntimeException(
            'DetachedPort was queried: something resolved the kernel\'s own DatabasePort instead of the module\'s RequestConnection.',
        );
    }
}
