<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging;

use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Contracts\ModuleContract;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Events\EventBus;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Cli\CliPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Http\HttpPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Pipelines\Worker\WorkerPipeline;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\SystemClock;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\FinanceLedger;
use Plugins\SchoolMessaging\Application\Contracts\FirebaseSigner;
use Plugins\SchoolMessaging\Application\Contracts\MessageNotifier;
use Plugins\SchoolMessaging\Application\Contracts\ParticipantRoster;
use Plugins\SchoolMessaging\Application\Contracts\PinVerifier;
use Plugins\SchoolMessaging\Application\Contracts\RecipientDirectory;
use Plugins\SchoolMessaging\Application\Services\FinanceChatService;
use Plugins\SchoolMessaging\Application\Services\MessagingService;
use Plugins\SchoolMessaging\Application\Services\SchoolMessagingService;
use Plugins\SchoolMessaging\Application\Support\MessagePresenter;
use Plugins\SchoolMessaging\Domain\Shared\Author;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Infrastructure\Defaults\NoMessageNotifier;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredFinanceLedger;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredFirebaseSigner;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredParticipantRoster;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredPinVerifier;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredRecipientDirectory;
use Plugins\SchoolMessaging\Infrastructure\Gateways\FirestoreChatGateway;
use Plugins\SchoolMessaging\Infrastructure\Persistence\DataQualityRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\MessageRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\ReportRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\RequestConnection;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnlockRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnreadRepository;

/**
 * SchoolMessaging — wires the `school.messaging` domain.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * TWO REQUIRED DOMAINS, AND BOTH ARE ASKED SOMETHING
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `database.management` for the connection, and `school.people` for the
 * directory of who may write to whom, the active comptables, and the PIN
 * verifier. The scaffold also named `school.fees`, `school.expenses` and
 * `school.payroll` as ledger owners; they are NOT in `requires[]` because the
 * ledger is a PORT ({@see FinanceLedger}) that the project binds — a domain
 * dependency on a ledger module would be a boot-order constraint for a module
 * that asks it one question per report.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE TRANSACTION MANAGER IS REBOUND
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The kernel binds it on a handle that bypasses this container
 * (`OnDemandLoader:103`). The send path opens a transaction, writes a message
 * and its unread marker, and commits. On the kernel's handle `begin()` brackets
 * a connection the writes never touch, so a failed marker would leave a message
 * behind with no rollback. The rebind puts both writes on one handle.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE AUTHOR IS BUILT HERE, AND A GUEST IS REFUSED HERE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `authorFrom()` maps the kernel's Identity to an {@see Author}. The role names
 * are the ones this module expects the project's Auth plugin to issue —
 * `admin`, `teacher`, `family`, `comptable` — and an identity with none of them
 * is refused, not defaulted. The order is the legacy's own send order
 * (`send_message.php:6-11`: school, then teacher, then family), with the
 * comptable after them because the legacy's comptable is a staff row with a
 * marker, and no session that holds a teacher or family marker can also be a
 * comptable there (`_common.php:67-69`).
 */
final class Provider implements ModuleContract
{
    public function solves(): string
    {
        return 'school.messaging';
    }

    /** @return list<string> module DOMAINS — mirrors module.json "requires" */
    public function requires(): array
    {
        return ['database.management', 'school.people'];
    }

    /** @return list<class-string> */
    public function exposes(): array
    {
        return [SchoolMessagingContract::class];
    }

    public function register(ModuleContainer $container): void
    {
        // ONE connection for every repository AND the transaction manager.
        //
        // A SINGLETON, and this is load-bearing. `bind()` is NOT shared, so each
        // `make(RequestConnection::class)` would call `make(DatabasePort::class)`
        // again — and the Database plugin's DatabasePort is TRANSIENT, a new PDO
        // handle per make. Four repositories and the manager would then sit on four
        // connections, and the send's INSERT, its unread marker and its BEGIN would
        // not share a transaction. `SpyPort` in ContractWiringTest measures it.
        $container->singleton(
            RequestConnection::class,
            static fn ($c): RequestConnection => new RequestConnection($c->make(DatabasePort::class)),
        );

        // Shared for the same reason as the connection above: a second manager would carry
        // its own depth counter, so a nested begin() would open a real second transaction.
        $container->singleton(
            TransactionManager::class,
            static fn ($c): TransactionManager => new TransactionManager($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            MessageRepository::class,
            static fn ($c): MessageRepository => new MessageRepository($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            UnreadRepository::class,
            static fn ($c): UnreadRepository => new UnreadRepository($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            ReportRepository::class,
            static fn ($c): ReportRepository => new ReportRepository($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            UnlockRepository::class,
            static fn ($c): UnlockRepository => new UnlockRepository($c->make(RequestConnection::class)->db),
        );

        $container->bindInternal(
            DataQualityRepository::class,
            static fn ($c): DataQualityRepository => new DataQualityRepository(
                $c->make(MessageRepository::class),
                $c->make(UnreadRepository::class),
                $c->make(ReportRepository::class),
            ),
        );

        $container->bindInternal(
            MessagePresenter::class,
            static fn (): MessagePresenter => new MessagePresenter(),
        );

        // THE PORTS THE PROJECT BINDS. Each default is guarded with `has()`, so a
        // project's own adapter is never silently replaced. The reason each default
        // REFUSES or ANSWERS is stated on the default's class.
        if (!$container->has(RecipientDirectory::class)) {
            $container->bind(RecipientDirectory::class, static fn (): RecipientDirectory => new UnwiredRecipientDirectory());
        }

        if (!$container->has(FinanceLedger::class)) {
            $container->bind(FinanceLedger::class, static fn (): FinanceLedger => new UnwiredFinanceLedger());
        }

        if (!$container->has(ParticipantRoster::class)) {
            $container->bind(ParticipantRoster::class, static fn (): ParticipantRoster => new UnwiredParticipantRoster());
        }

        if (!$container->has(PinVerifier::class)) {
            $container->bind(PinVerifier::class, static fn (): PinVerifier => new UnwiredPinVerifier());
        }

        if (!$container->has(FirebaseSigner::class)) {
            $container->bind(FirebaseSigner::class, static fn (): FirebaseSigner => new UnwiredFirebaseSigner());
        }

        if (!$container->has(MessageNotifier::class)) {
            $container->bind(MessageNotifier::class, static fn (): MessageNotifier => new NoMessageNotifier());
        }

        $container->bindInternal(
            FirestoreChatGateway::class,
            static fn ($c): FirestoreChatGateway => new FirestoreChatGateway(
                $c->has(HttpClientPort::class) ? $c->make(HttpClientPort::class) : null,
                $c->make(FirebaseSigner::class),
                $c->has(ClockPort::class) ? $c->make(ClockPort::class) : new SystemClock(),
            ),
        );

        $container->bind(
            SchoolMessagingContract::class,
            function ($c): SchoolMessagingContract {
                $author = $this->authorFrom($c->make(Identity::class));
                $clock  = $c->has(ClockPort::class) ? $c->make(ClockPort::class) : new SystemClock();

                return new SchoolMessagingService(
                    messaging: new MessagingService(
                        messages:    $c->make(MessageRepository::class),
                        unread:      $c->make(UnreadRepository::class),
                        directory:   $c->make(RecipientDirectory::class),
                        notifier:    $c->make(MessageNotifier::class),
                        transaction: $c->make(TransactionManager::class),
                        clock:       $clock,
                        presenter:   $c->make(MessagePresenter::class),
                        quality:     $c->make(DataQualityRepository::class),
                        author:      $author,
                    ),
                    finance: new FinanceChatService(
                        reports:  $c->make(ReportRepository::class),
                        unlocks:  $c->make(UnlockRepository::class),
                        ledger:   $c->make(FinanceLedger::class),
                        roster:   $c->make(ParticipantRoster::class),
                        pins:     $c->make(PinVerifier::class),
                        chat:     $c->make(FirestoreChatGateway::class),
                        clock:    $clock,
                        author:   $author,
                    ),
                );
            },
        );
    }

    /**
     * The signed-in participant, or a refusal.
     *
     * THROWS ON A GUEST: a message with no sender is not one this module can
     * store, and a finance action with no author is not one it can attribute.
     */
    private function authorFrom(Identity $identity): Author
    {
        if ($identity->isGuest()) {
            throw MessagingRefused::notAttributable('La messagerie exige une session identifiée.');
        }

        $party = match (true) {
            $identity->hasRole('admin')     => Party::Admin,
            $identity->hasRole('teacher')   => Party::Teacher,
            $identity->hasRole('family')    => Party::Family,
            $identity->hasRole('comptable') => Party::Comptable,
            default => throw MessagingRefused::notAttributable(
                'Aucun rôle de messagerie reconnu pour cette session.',
            ),
        };

        return Author::of($party, $identity->userId);
    }

    public function boot(HttpPipeline $http, CliPipeline $cli, WorkerPipeline $worker, EventBus $events): void
    {
        // NOTHING. This module publishes no integration event and subscribes to
        // none. A message event carrying ids would invite a consumer to fetch the
        // bodies, and a school's messages are not a fact other modules need.
    }
}
