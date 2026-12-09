<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * A port that records WHICH connection each statement ran on.
 *
 * Every instance has an identity, and every operation is logged against it. A
 * transient binding that hands out a new instance per make() is then visible: a
 * repository and the transaction manager on two instances put their operations
 * under two identities.
 */
final class SpyPort implements DatabasePort
{
    /** @var list<array{port: int, op: string}> */
    public static array $log = [];

    public function __construct(private readonly DatabasePort $inner) {}

    public static function reset(): void
    {
        self::$log = [];
    }

    private function record(string $op): void
    {
        self::$log[] = ['port' => spl_object_id($this), 'op' => $op];
    }

    public function query(string $sql, array $params = []): array
    {
        $this->record('query');

        return $this->inner->query($sql, $params);
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        $this->record('query');

        return $this->inner->queryOne($sql, $params);
    }

    public function execute(string $sql, array $params = []): int
    {
        $this->record('execute');

        return $this->inner->execute($sql, $params);
    }

    public function upsert(string $table, array $values, array $conflictColumns, ?array $updateColumns = null): int
    {
        $this->record('upsert');

        return $this->inner->upsert($table, $values, $conflictColumns, $updateColumns);
    }

    public function lastInsertId(?string $sequence = null): string
    {
        $this->record('query');

        return $this->inner->lastInsertId($sequence);
    }

    public function beginTransaction(): void
    {
        $this->record('begin');
        $this->inner->beginTransaction();
    }

    public function commit(): void
    {
        $this->record('commit');
        $this->inner->commit();
    }

    public function rollback(): void
    {
        $this->record('rollback');
        $this->inner->rollback();
    }

    public function inTransaction(): bool
    {
        return $this->inner->inTransaction();
    }
}
