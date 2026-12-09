<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer;
use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\ScopeViolationException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use AlfacodeTeam\PhpServicePlatform\Kernel\Security\Identity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract;
use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\FinanceLedger;
use Plugins\SchoolMessaging\Application\Contracts\FirebaseSigner;
use Plugins\SchoolMessaging\Application\Contracts\MessageNotifier;
use Plugins\SchoolMessaging\Application\Contracts\ParticipantRoster;
use Plugins\SchoolMessaging\Application\Contracts\PinVerifier;
use Plugins\SchoolMessaging\Application\Contracts\RecipientDirectory;
use Plugins\SchoolMessaging\Application\Services\SchoolMessagingService;
use Plugins\SchoolMessaging\Infrastructure\Defaults\NoMessageNotifier;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredFinanceLedger;
use Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredRecipientDirectory;
use Plugins\SchoolMessaging\Infrastructure\Persistence\MessageRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\RequestConnection;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnlockRepository;
use Plugins\SchoolMessaging\Provider;
use Plugins\SchoolMessaging\Tests\Support\DetachedPort;
use Plugins\SchoolMessaging\Tests\Support\FakeDirectory;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;
use Plugins\SchoolMessaging\Tests\Support\PhpSource;
use Plugins\SchoolMessaging\Tests\Support\SpyPort;

/**
 * THE SEAMS: `module.json` against the Provider, the Provider against a real
 * container, and the published contract against what implements it.
 *
 * A mismatch between the manifest and the Provider is silent — the kernel
 * believes the manifest — so only a test catches it.
 */
final class ContractWiringTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return (array) json_decode(
            (string) file_get_contents(dirname(__DIR__, 2) . '/module.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Every route, flat, from the groups that declare them. The JSON API and the
     * Pageflow pages are two groups; a route's prefix is its group's prefix.
     *
     * @return list<array<string, mixed>>
     */
    private function routes(): array
    {
        $routes = [];

        foreach ($this->manifest()['groups'] ?? [] as $group) {
            foreach ($group['routes'] ?? [] as $route) {
                $routes[] = $route + ['path' => $group['prefix'] . $route['path']];
            }
        }

        return $routes;
    }

    /**
     * A CoreContainer holding what `OnDemandLoader` would have put there.
     *
     * The kernel's TransactionManager is a DetachedPort-backed one, as
     * `OnDemandLoader:103` produces it. If the Provider stops rebinding it, the
     * send path opens its transaction on THIS one, and
     * {@see the_send_path_uses_the_modules_own_connection_and_manager()} sees it.
     */
    private function core(MessagingHarness $h, ?Identity $identity = null, ?DetachedPort $kernelManagerPort = null): CoreContainer
    {
        $core = new CoreContainer();

        $core->instance(DatabasePort::class, $h->port);
        $core->instance(ClockPort::class, $h->clock);
        $core->instance(HttpClientPort::class, $h->http);
        $core->instance(TransactionManager::class, new TransactionManager($kernelManagerPort ?? new DetachedPort()));
        $core->instance(Identity::class, $identity ?? new Identity(
            userId: MessagingHarness::TEACHER,
            tenantId: 'tenant-1',
            roles: ['teacher'],
            permissions: [],
            tokenType: 'session',
        ));

        return $core;
    }

    /**
     * The module's container. By default the PROJECT has bound its ports (the
     * directory, the ledger, the verifiers) as a project would; `$projectPorts`
     * false leaves them unbound, which is what the default-refusal tests need.
     */
    private function containerFor(
        MessagingHarness $h,
        ?Identity $identity = null,
        ?DetachedPort $kernel = null,
        bool $projectPorts = true,
    ): ModuleContainer {
        $core = $this->core($h, $identity, $kernel);

        if ($projectPorts) {
            $core->instance(RecipientDirectory::class, $h->directory);
            $core->instance(FinanceLedger::class, $h->ledger);
            $core->instance(ParticipantRoster::class, $h->roster);
            $core->instance(PinVerifier::class, $h->pins);
            $core->instance(FirebaseSigner::class, $h->signer);
            $core->instance(MessageNotifier::class, $h->notifier);
        }

        $container = new ModuleContainer($core);
        $container->setScope('school.messaging');

        (new Provider())->register($container);

        return $container;
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE MANIFEST
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_provider_mirrors_the_manifest(): void
    {
        $manifest = $this->manifest();
        $provider = new Provider();

        $this->assertSame($manifest['solves'], $provider->solves());
        $this->assertSame($manifest['requires'], $provider->requires());
        $this->assertSame($manifest['exposes'], $provider->exposes());
    }

    #[Test]
    public function the_manifest_declares_what_the_kernel_needs(): void
    {
        $manifest = $this->manifest();

        $this->assertSame('school-messaging', $manifest['name']);
        $this->assertSame('module', $manifest['type']);
        $this->assertSame('school.messaging', $manifest['solves']);
        // The prefix lives on the groups, not the module: a module-wide routePrefix is
        // the root every group concatenates onto, and the pages would compile to
        // /api/messaging/messaging/… The JSON API and the pages are separate groups.
        $this->assertArrayNotHasKey('routePrefix', $manifest);
        $this->assertSame('/api/messaging', $manifest['groups'][0]['prefix']);
        $this->assertSame(['auth'], $manifest['groups'][0]['filters']);
        $this->assertSame('/messaging', $manifest['groups'][1]['prefix']);
        $this->assertSame(['http.pageflow'], $manifest['groups'][1]['requires']);
        $this->assertSame(['database.management', 'school.people'], $manifest['requires']);
        $this->assertSame([SchoolMessagingContract::class], $manifest['exposes']);

        // Nothing is published and nothing is subscribed to. A message event would
        // invite a consumer to fetch the bodies.
        $this->assertSame([], $manifest['emits']);
        $this->assertSame([], $manifest['listens']);

        // NO ENV VARS. Every number that might look tunable is a named constant
        // with its legacy line attached.
        $this->assertSame([], $manifest['config']);
    }

    #[Test]
    public function every_route_is_declared_once_with_a_unique_name(): void
    {
        $routes = $this->routes();

        // 15 JSON routes under /api/messaging and 4 Pageflow pages under /messaging.
        $this->assertCount(19, $routes);

        $names = array_column($routes, 'name');
        $this->assertSame($names, array_values(array_unique($names)), 'route names are one flat namespace');

        $keys = array_map(static fn (array $r): string => $r['method'] . ' ' . $r['path'], $routes);
        $this->assertSame($keys, array_values(array_unique($keys)));
    }

    #[Test]
    public function every_route_path_is_declarable(): void
    {
        foreach ($this->routes() as $route) {
            $this->assertStringStartsWith('/', $route['path'], $route['name']);
        }
    }

    #[Test]
    public function every_declared_route_handler_exists_is_public_and_returns_the_kernel_response(): void
    {
        foreach ($this->routes() as $route) {
            [$class, $method] = explode('@', $route['handler']);

            $this->assertTrue(class_exists($class), $route['handler']);
            $reflection = new \ReflectionMethod($class, $method);

            $this->assertTrue($reflection->isPublic(), $route['handler']);
            $this->assertSame(Response::class, $reflection->getReturnType()?->getName(), $route['handler']);
        }
    }

    #[Test]
    public function every_route_handler_takes_the_request_then_exactly_its_path_parameters(): void
    {
        foreach ($this->routes() as $route) {
            [$class, $method] = explode('@', $route['handler']);
            $params = (new \ReflectionMethod($class, $method))->getParameters();

            preg_match_all('/\{[a-zA-Z_]+(?::[a-z]+)?\??\}/', $route['path'], $placeholders);

            $this->assertSame(1 + count($placeholders[0]), count($params), $route['handler']);
            $this->assertSame(Request::class, $params[0]->getType()?->getName(), $route['handler']);

            foreach (array_slice($params, 1) as $param) {
                $this->assertSame('string', (string) $param->getType(), $route['handler'] . '$' . $param->getName());
            }
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE CONTRACT
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_published_contract_and_the_service_agree_method_for_method(): void
    {
        $interface = new \ReflectionClass(SchoolMessagingContract::class);
        $service   = new \ReflectionClass(SchoolMessagingService::class);

        foreach ($interface->getMethods() as $method) {
            $this->assertTrue($service->hasMethod($method->getName()), $method->getName());
            $this->assertSame(
                count($method->getParameters()),
                count($service->getMethod($method->getName())->getParameters()),
                $method->getName(),
            );
        }
    }

    #[Test]
    public function no_contract_method_returns_a_domain_type_or_takes_a_sender(): void
    {
        foreach ((new \ReflectionClass(SchoolMessagingContract::class))->getMethods() as $method) {
            $returns = (string) $method->getReturnType();

            $this->assertStringNotContainsString('Domain\\', $returns, $method->getName());

            foreach ($method->getParameters() as $param) {
                // Who is acting is the kernel's Identity. A parameter that names the
                // actor would let a caller write as somebody else.
                $this->assertNotContains($param->getName(), ['sender', 'author', 'actor', 'userId', 'senderId', 'by', 'name'], $method->getName());
            }
        }
    }

    #[Test]
    public function the_contract_has_fifteen_methods_and_every_one_is_documented(): void
    {
        $methods = (new \ReflectionClass(SchoolMessagingContract::class))->getMethods();

        $this->assertCount(15, $methods);

        foreach ($methods as $method) {
            $this->assertNotFalse($method->getDocComment(), $method->getName() . ' has no docblock');
        }
    }

    #[Test]
    public function the_provider_wires_a_resolvable_service_in_a_real_container(): void
    {
        $h = new MessagingHarness();

        try {
            $service = $this->containerFor($h)->make(SchoolMessagingContract::class);

            $this->assertInstanceOf(SchoolMessagingContract::class, $service);

            // And it WORKS — through the contract, against the real database.
            $this->assertSame(0, $service->unreadTotal());
            try {
                $service->dataQuality();
                $this->fail('a teacher read the Direction\'s report');
            } catch (MessagingRefused $e) {
                $this->assertSame(403, $e->status);
            }
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function an_unbound_directory_refuses_a_send_with_503_and_writes_nothing(): void
    {
        // canReach() is the send path's check. The unbound default must refuse it,
        // not answer false: a false would read as "not your contact", a 403.
        $h = new MessagingHarness();

        try {
            $service = $this->containerFor($h, projectPorts: false)->make(SchoolMessagingContract::class);

            try {
                $service->send(new SendMessageCommand('A_5', 'sans répertoire'));
                $this->fail('the unbound directory answered');
            } catch (MessagingRefused $e) {
                $this->assertSame(503, $e->status);
            }

            $this->assertSame(0, $h->count('messages'));
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function the_directory_has_no_default_that_answers_and_refuses_with_503(): void
    {
        // A directory that answered "nobody" would silently lock every user out, and
        // one that answered "everybody" would reopen the unchecked send.
        $h = new MessagingHarness();

        try {
            $service = $this->containerFor($h, projectPorts: false)->make(SchoolMessagingContract::class);

            try {
                $service->recipients();
                $this->fail('the unbound directory answered');
            } catch (MessagingRefused $e) {
                $this->assertSame(503, $e->status);
            }
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function a_project_adapter_bound_before_the_module_survives_the_guarded_defaults(): void
    {
        $h = new MessagingHarness();

        try {
            $core = $this->core($h);
            $core->instance(RecipientDirectory::class, $h->directory);
            $core->instance(FinanceLedger::class, $h->ledger);
            $core->instance(PinVerifier::class, $h->pins);
            $core->instance(ParticipantRoster::class, $h->roster);
            $core->instance(FirebaseSigner::class, $h->signer);
            $core->instance(MessageNotifier::class, $h->notifier);

            $container = new ModuleContainer($core);
            $container->setScope('school.messaging');
            (new Provider())->register($container);

            $this->assertSame($h->directory, $container->make(RecipientDirectory::class), 'the guard kept the project\'s adapter');
            $this->assertSame($h->ledger, $container->make(FinanceLedger::class));
            $this->assertNotInstanceOf(UnwiredFinanceLedger::class, $container->make(FinanceLedger::class));
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function the_push_default_answers_not_sent_rather_than_refusing(): void
    {
        $h = new MessagingHarness();

        try {
            $container = $this->containerFor($h, projectPorts: false);
            $this->assertInstanceOf(NoMessageNotifier::class, $container->make(MessageNotifier::class));
            $this->assertFalse($container->make(MessageNotifier::class)->notifyDirect(\Plugins\SchoolMessaging\Domain\Shared\Address::parse('A_5')));
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function a_guest_cannot_even_construct_the_service(): void
    {
        $h = new MessagingHarness();

        try {
            $container = $this->containerFor($h, Identity::guest());

            $this->expectException(MessagingRefused::class);
            $container->make(SchoolMessagingContract::class);
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function a_guest_is_told_to_identify_not_given_a_generic_role_refusal(): void
    {
        $h = new MessagingHarness();

        try {
            $this->containerFor($h, Identity::guest())->make(SchoolMessagingContract::class);
            $this->fail('a guest was constructed');
        } catch (MessagingRefused $e) {
            $this->assertStringContainsString('session identifiée', $e->getMessage());
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function an_identity_no_role_maps_to_is_refused_not_defaulted(): void
    {
        $h = new MessagingHarness();

        try {
            $identity = new Identity('42', 'tenant-1', ['intern'], [], 'session');

            try {
                $this->containerFor($h, $identity)->make(SchoolMessagingContract::class);
                $this->fail('a role the module does not know was turned into an author');
            } catch (MessagingRefused $e) {
                $this->assertSame(403, $e->status);
                $this->assertSame('messaging.not_attributable', $e->reasonCode);
            }
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function each_known_role_is_written_as_its_own_party(): void
    {
        // The sender column is the proof: whichever role the Identity carries, the
        // message is stored under that party's address and no other.
        $h = new MessagingHarness();

        try {
            $cases = [
                // role => [identity id, receiver, expected sender]
                'admin'     => [MessagingHarness::SCHOOL, 'T_12', 'A_5'],
                'teacher'   => [MessagingHarness::TEACHER, 'A_5', 'T_12'],
                'family'    => [MessagingHarness::FAMILY, 'A_5', 'P_' . MessagingHarness::FAMILY],
                'comptable' => [MessagingHarness::COMPTABLE, 'A_5', 'C_44'],
            ];

            foreach ($cases as $role => [$id, $receiver, $expected]) {
                $identity = new Identity($id, 'tenant-1', [$role], [], 'session');
                $this->containerFor($h, $identity)->make(SchoolMessagingContract::class)
                    ->send(new SendMessageCommand($receiver, "par {$role}"));
            }

            $this->assertSame(
                ['A_5', 'T_12', 'P_' . MessagingHarness::FAMILY, 'C_44'],
                array_column($h->rows('messages'), 'sender_id'),
            );
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function the_repositories_are_internal_and_the_contract_is_not(): void
    {
        $h = new MessagingHarness();

        try {
            $container = $this->containerFor($h);

            $this->assertInstanceOf(
                MessageRepository::class,
                $container->makeInScope(MessageRepository::class, 'school.messaging'),
            );

            try {
                $container->make(MessageRepository::class);
                $this->fail('the kernel scope reached an internal binding');
            } catch (ScopeViolationException $e) {
                $this->assertStringContainsString('school.messaging', $e->getMessage());
            }

            try {
                $container->makeInScope(MessageRepository::class, 'school.bulletin');
                $this->fail('a repository resolved from another module');
            } catch (ScopeViolationException) {
                $this->addToAssertionCount(1);
            }

            try {
                $container->makeInScope(UnlockRepository::class, 'school.bulletin');
                $this->fail('the PIN state resolved from another module');
            } catch (ScopeViolationException) {
                $this->addToAssertionCount(1);
            }

            $this->assertInstanceOf(
                SchoolMessagingContract::class,
                $container->makeInScope(SchoolMessagingContract::class, 'school.bulletin'),
            );
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function the_send_path_uses_the_modules_own_connection_and_manager(): void
    {
        // THE REBIND, MEASURED. The kernel's manager is on a DetachedPort. If the
        // Provider did not rebind TransactionManager, `begin()` would count here.
        $h = new MessagingHarness();
        $h->directory->link(
            \Plugins\SchoolMessaging\Domain\Shared\Address::parse('T_12'),
            \Plugins\SchoolMessaging\Domain\Shared\Address::parse('A_5'),
        );

        $kernelPort = new DetachedPort();

        try {
            $service = $this->containerFor($h, kernel: $kernelPort)->make(SchoolMessagingContract::class);
            $service->send(new SendMessageCommand('A_5', 'sur la bonne connexion'));

            $this->assertSame(0, $kernelPort->begins, 'the kernel\'s manager never opened a transaction');
            $this->assertSame(1, $h->count('messages'), 'the write went to the module\'s connection');
            $this->assertSame(1, $h->count('mssg_meta'));
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function the_provider_subscribes_to_nothing_and_registers_no_hook(): void
    {
        $code = PhpSource::codeOf(dirname(__DIR__, 2) . '/Provider.php');

        foreach (['->subscribe(', '->hook(', '->filter(', '->job(', '->server('] as $call) {
            $this->assertStringNotContainsString($call, $code, $call);
        }
    }

    #[Test]
    public function one_connection_serves_the_repositories_and_the_manager_even_when_the_port_is_transient(): void
    {
        // THE TRANSIENT PORT, SIMULATED. Each make() of the kernel's DatabasePort
        // returns a NEW SpyPort — the Database plugin's behaviour. The send must
        // BEGIN, INSERT, MARK and COMMIT on ONE of them, or its transaction is a
        // fiction.
        $h = new MessagingHarness();
        $h->directory->link(
            \Plugins\SchoolMessaging\Domain\Shared\Address::parse('T_12'),
            \Plugins\SchoolMessaging\Domain\Shared\Address::parse('A_5'),
        );

        try {
            SpyPort::reset();
            $core = $this->core($h);
            $core->bind(DatabasePort::class, static fn (): DatabasePort => new SpyPort($h->db));
            $core->instance(RecipientDirectory::class, $h->directory);
            $core->instance(FinanceLedger::class, $h->ledger);

            $container = new ModuleContainer($core);
            $container->setScope('school.messaging');
            (new Provider())->register($container);

            $container->make(SchoolMessagingContract::class)->send(new SendMessageCommand('A_5', 'un seul canal'));

            $writes = array_values(array_filter(SpyPort::$log, static fn (array $e): bool => $e['op'] !== 'query'));
            $owners = array_values(array_unique(array_column($writes, 'port')));

            $this->assertSame(['begin', 'execute', 'execute', 'commit'], array_column($writes, 'op'), 'the expected write sequence');
            $this->assertCount(1, $owners, 'every write, and the transaction around them, is on ONE connection');
        } finally {
            $h->discard();
        }
    }

    #[Test]
    public function the_send_default_for_the_unread_marker_is_the_same_connection_as_the_message()
    {
        // Both repositories must be built over the same port. A marker written on a
        // second handle would survive a rolled-back message.
        $h = new MessagingHarness();

        try {
            $container = $this->containerFor($h);
            $connection = $container->make(RequestConnection::class);

            $this->assertSame($h->port, $connection->db);
        } finally {
            $h->discard();
        }
    }

    /**
     * THE TRANSIENT PORT. The Database plugin binds `DatabasePort` transiently, so
     * every make() yields a new adapter. `ModuleContainer::bind()` takes
     * `bool $shared = false`: a RequestConnection bound without `shared: true`
     * re-runs its factory on each resolution, so the repositories and the
     * transaction manager would hold different handles and a rollback would undo
     * nothing. The port below is cloned on every make(), which is that behaviour.
     */
    #[Test]
    public function the_connection_is_SHARED_even_when_the_port_binding_is_transient(): void
    {
        $h = new MessagingHarness();

        $base = $h->port;

        $core = new \AlfacodeTeam\PhpServicePlatform\Kernel\Container\CoreContainer();
        $core->bind(
            \AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort::class,
            static fn (): \AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort => clone $base,
        );

        $container = new \AlfacodeTeam\PhpServicePlatform\Kernel\Container\ModuleContainer($core);
        $container->setScope('school.messaging');
        (new \Plugins\SchoolMessaging\Provider())->register($container);

        self::assertNotSame(
            $core->make(\AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort::class),
            $core->make(\AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort::class),
            'the port binding under test is not transient, so this test proves nothing',
        );

        $first  = $container->make(\Plugins\SchoolMessaging\Infrastructure\Persistence\RequestConnection::class);
        $second = $container->make(\Plugins\SchoolMessaging\Infrastructure\Persistence\RequestConnection::class);

        self::assertSame($first, $second, 'RequestConnection is not shared');
        self::assertSame($first->db, $second->db, 'two repositories would hold different handles');

        // And the manager is one object too, so one depth counter serves the request.
        $manager = $container->make(\AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager::class);

        self::assertSame(
            $manager,
            $container->make(\AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager::class),
            'a second manager carries its own depth counter',
        );
        $h->discard();
    }
}
