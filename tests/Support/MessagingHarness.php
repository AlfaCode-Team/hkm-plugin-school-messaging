<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\Ground\Fakes\FrozenClock;
use AlfacodeTeam\Ground\Fakes\MigratedSqlite;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Application\Services\FinanceChatService;
use Plugins\SchoolMessaging\Application\Services\MessagingService;
use Plugins\SchoolMessaging\Application\Services\SchoolMessagingService;
use Plugins\SchoolMessaging\Application\Support\MessagePresenter;
use Plugins\SchoolMessaging\Domain\Shared\Address;
use Plugins\SchoolMessaging\Domain\Shared\Author;
use Plugins\SchoolMessaging\Infrastructure\Gateways\FirestoreChatGateway;
use Plugins\SchoolMessaging\Infrastructure\Persistence\DataQualityRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\MessageRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\ReportRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnlockRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnreadRepository;

/**
 * The module wired over a REAL migrated SQLite database, with fakes only where
 * another module owns the answer.
 *
 * ONE CONNECTION, shared by every repository and the TransactionManager — what
 * `Provider::register()` produces. Two handles would make the atomicity test
 * meaningless: the send's rollback would undo a transaction on the wrong handle.
 *
 * THE DIRECTORY IS A PARTY GRAPH, LINKED BY THE TEST. The reachability answer is
 * `school.people`'s to give; the harness says who is linked to whom in the way a
 * real school would be, and every flow states its own links explicitly.
 */
final class MessagingHarness
{
    public const TEACHER   = '12';
    public const SCHOOL    = '5';
    public const FAMILY    = '689ec97ace23c';
    public const COMPTABLE = '44';

    public readonly MigratedSqlite $db;
    public readonly DatabasePort $port;
    public readonly FrozenClock $clock;
    public readonly TransactionManager $transaction;
    public readonly FakeDirectory $directory;
    public readonly FakeLedger $ledger;
    public readonly FakeRoster $roster;
    public readonly FakePins $pins;
    public readonly FakeSigner $signer;
    public readonly RecordingHttp $http;
    public readonly RecordingNotifier $notifier;
    public readonly MessageRepository $messages;
    public readonly UnreadRepository $unread;
    public readonly ReportRepository $reports;
    public readonly UnlockRepository $unlocks;
    public readonly DataQualityRepository $quality;
    public readonly MessagePresenter $presenter;

    public function __construct(?string $at = null, ?string $refuseStartingWith = null)
    {
        $this->db   = MigratedSqlite::migrated(dirname(__DIR__, 2) . '/database/tenant-template', 'messaging');
        $this->port = $refuseStartingWith === null
            ? $this->db
            : new FailingPort($this->db, $refuseStartingWith);

        $this->clock       = new FrozenClock($at ?? '2026-11-11 09:00:00');
        $this->transaction = new TransactionManager($this->port);

        $this->directory = new FakeDirectory();
        $this->ledger    = new FakeLedger($this->clock);
        $this->roster    = new FakeRoster();
        $this->pins      = new FakePins();
        $this->signer    = new FakeSigner();
        $this->http      = new RecordingHttp();
        $this->notifier  = new RecordingNotifier();

        $this->messages  = new MessageRepository($this->port);
        $this->unread    = new UnreadRepository($this->port);
        $this->reports   = new ReportRepository($this->port);
        $this->unlocks   = new UnlockRepository($this->port);
        $this->quality   = new DataQualityRepository($this->messages, $this->unread, $this->reports);
        $this->presenter = new MessagePresenter();

        $this->linkDefaults();
    }

    /** The school's standard links: teacher↔direction, family→direction, comptable↔direction. */
    private function linkDefaults(): void
    {
        $school    = Address::of(Party::Admin, self::SCHOOL);
        $teacher   = Address::of(Party::Teacher, self::TEACHER);
        $family    = Address::of(Party::Family, self::FAMILY);
        $comptable = Address::of(Party::Comptable, self::COMPTABLE);

        $this->directory->link($teacher, $school);
        $this->directory->link($family, $school);
        $this->directory->link($comptable, $school);

        $this->directory->name($school, 'Direction');
        $this->directory->name($teacher, 'M. Teacher');
        $this->directory->name($family, 'Mme Parent');
        $this->directory->name($comptable, 'Awa Comptable');
    }

    public static function author(Party $party, string $id): Author
    {
        return Author::of($party, $id);
    }

    public function messaging(Author $author): MessagingService
    {
        return new MessagingService(
            messages:    $this->messages,
            unread:      $this->unread,
            directory:   $this->directory,
            notifier:    $this->notifier,
            transaction: $this->transaction,
            clock:       $this->clock,
            presenter:   $this->presenter,
            quality:     $this->quality,
            author:      $author,
        );
    }

    public function finance(Author $author): FinanceChatService
    {
        return new FinanceChatService(
            reports:  $this->reports,
            unlocks:  $this->unlocks,
            ledger:   $this->ledger,
            roster:   $this->roster,
            pins:     $this->pins,
            chat:     $this->gateway(),
            clock:    $this->clock,
            author:   $author,
        );
    }

    public function contract(Author $author): SchoolMessagingService
    {
        return new SchoolMessagingService($this->messaging($author), $this->finance($author));
    }

    /** The gateway over the recording HTTP client, or over none when `$http` is null. */
    public function gateway(bool $bound = true): FirestoreChatGateway
    {
        return new FirestoreChatGateway(
            $bound ? $this->http : null,
            $this->signer,
            $this->clock,
        );
    }

    /**
     * Every row of a table, in its order key. `finance_chat_unlocks` has no `id`:
     * its key is the participant.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $table): array
    {
        $order = $table === 'finance_chat_unlocks' ? 'participant_uid' : 'id';

        return $this->db->query('SELECT * FROM ' . $table . ' ORDER BY ' . $order . ' ASC');
    }

    public function count(string $table): int
    {
        return count($this->rows($table));
    }

    public function discard(): void
    {
        $this->db->discard();
    }
}
