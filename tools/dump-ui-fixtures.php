<?php

declare(strict_types=1);

/*
 * Dumps the ui/__fixtures__ page objects by RUNNING the real service over a
 * migrated SQLite database, so a renamed prop or a changed narrowing shows up as
 * a changed fixture rather than as a UI test that keeps passing on a stale shape.
 *
 * The seeded conversations are SYNTHETIC test data written through the contract
 * (send) or, where a fixed timestamp is needed, a raw INSERT. The directory is
 * the harness's FakeDirectory standing in for school.people; that is the only
 * fake on this path.
 *
 *   php tools/dump-ui-fixtures.php
 */

require dirname(__DIR__) . '/tests/bootstrap.php';

use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Infrastructure\Http\Pages\MessagingPageProps;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;

$out = $argv[1] ?? dirname(__DIR__) . '/ui/__fixtures__';

/** A message that renders as markup if anything in the UI forgets to escape it. */
$escapeProbe = 'Bonjour <img src=x onerror="alert(1)"> — test d’échappement';

$h = new MessagingHarness();

$insertAt = static function (string $sender, string $receiver, string $body, string $at) use ($h): void {
    $h->db->execute(
        'INSERT INTO messages (sender_id, receiver_id, body, created_at) VALUES (:s, :r, :b, :at)',
        ['s' => $sender, 'r' => $receiver, 'b' => $body, 'at' => $at],
    );
};

// Direction ↔ teacher: a conversation with an unread reply waiting for the teacher.
$teacher = MessagingHarness::author(Party::Teacher, MessagingHarness::TEACHER);
$direction = MessagingHarness::author(Party::Admin, MessagingHarness::SCHOOL);
$teacherService = $h->contract($teacher);
$directionService = $h->contract($direction);

$teacherService->send(new SendMessageCommand('A_5', 'Bonjour, la sortie de vendredi est confirmée.'));
$directionService->send(new SendMessageCommand('T_12', $escapeProbe));
$teacherService->send(new SendMessageCommand('A_5', 'Merci, je prépare la liste des élèves.'));

// Direction ↔ a family: older, and one unread message from the family.
$family = Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Family, MessagingHarness::FAMILY);
$h->directory->link($family, Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL));
$insertAt('P_' . MessagingHarness::FAMILY, 'A_5', 'Pouvez-vous confirmer le paiement de la rentrée ?', '2026-11-12 16:20:00');
$h->unread->mark($family, Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL));

// Direction ↔ comptable: older, read.
$insertAt('C_' . MessagingHarness::COMPTABLE, 'A_5', 'Le rapport de la semaine est prêt.', '2026-11-10 08:45:00');

// The directory is bound for the list and the thread fixtures.
$page = static fn (MessagingPageProps $p): array => $p;

$write = static function (string $name, array $fixture) use ($out): void {
    $json = json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    file_put_contents($out . '/' . $name . '.json', $json);
    echo "wrote {$name}.json\n";
};

$props = new MessagingPageProps($directionService);
$write('messaging-threads', [
    'component' => 'Messaging/Threads',
    'url'       => '/messaging/inbox',
    'version'   => 'test',
    'props'     => $props->threads(1, '/messaging/inbox'),
]);

$write('messaging-thread', [
    'component' => 'Messaging/Thread',
    'url'       => '/messaging/inbox/T_' . MessagingHarness::TEACHER,
    'version'   => 'test',
    'props'     => $props->thread('T_' . MessagingHarness::TEACHER, '/messaging/inbox'),
]);

$teacherProps = new MessagingPageProps($teacherService);
$write('messaging-teacher-threads', [
    'component' => 'Messaging/Threads',
    'url'       => '/messaging/teacher/inbox',
    'version'   => 'test',
    'props'     => $teacherProps->threads(1, '/messaging/teacher/inbox'),
]);

// The unbound directory: the list still works, the thread says which port is missing.
$h->directory->refuse = true;
$write('messaging-thread-unavailable', [
    'component' => 'Messaging/Thread',
    'url'       => '/messaging/inbox/T_' . MessagingHarness::TEACHER,
    'version'   => 'test',
    'props'     => $props->thread('T_' . MessagingHarness::TEACHER, '/messaging/inbox'),
]);
$h->discard();
