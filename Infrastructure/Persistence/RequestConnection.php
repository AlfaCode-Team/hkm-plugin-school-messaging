<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * The ONE DatabasePort this request uses, held so that everything shares it.
 *
 * The Database plugin binds `DatabasePort` as a TRANSIENT: every `make()`
 * returns a new adapter with a new PDO handle. A provider that resolves the
 * port twice — once for a repository, once for the `TransactionManager` — gets
 * two connections, and its transactions silently do not cover its writes.
 *
 * Sharing the port among the repositories is not enough. The kernel binds the
 * `TransactionManager` with a factory that reaches past this module
 * (`OnDemandLoader:103`), so {@see \Plugins\SchoolMessaging\Provider::register()}
 * rebinds it onto this connection. The send path depends on it: the message
 * INSERT and the unread marker are one transaction, and on a second handle
 * `begin()` would bracket nothing.
 *
 * REQUEST-SCOPED, NEVER APP-LIFETIME. A connection held in the CoreContainer or
 * a static leaks across requests under OpenSwoole, which for
 * database-per-school means writing one school's messages into another's
 * database.
 */
final readonly class RequestConnection
{
    public function __construct(public DatabasePort $db) {}
}
