<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\DirectoryEntry;
use Plugins\SchoolMessaging\Application\Contracts\RecipientDirectory;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * A directed reachability graph, standing in for `school.people`.
 *
 * It answers only what the port answers. It does NOT decide enrolment: a test
 * states "T_12 may write to A_5" by calling {@see link()}, which is the fact the
 * real directory would have computed from staffing and enrolment.
 */
final class FakeDirectory implements RecipientDirectory
{
    /** @var array<string, true> "from>>to" */
    private array $edges = [];

    /** @var array<string, string> address => display name */
    private array $names = [];

    public bool $refuse = false;

    public function name(Address $address, string $name): void
    {
        $this->names[$address->toString()] = $name;
    }

    /** Both ends reach each other, as a teacher and her school's direction do. */
    public function link(Address $a, Address $b): void
    {
        $this->edges[$a->toString() . '>>' . $b->toString()] = true;
        $this->edges[$b->toString() . '>>' . $a->toString()] = true;
    }

    public function unlink(Address $a, Address $b): void
    {
        unset($this->edges[$a->toString() . '>>' . $b->toString()], $this->edges[$b->toString() . '>>' . $a->toString()]);
    }

    public function canReach(Address $from, Address $to): bool
    {
        if ($this->refuse) {
            throw MessagingRefused::unavailable('Le répertoire des destinataires (school.people) n’est pas branché sur ce projet.');
        }

        return isset($this->edges[$from->toString() . '>>' . $to->toString()]);
    }

    public function reachableFrom(Address $me): array
    {
        $out = [];

        foreach (array_keys($this->edges) as $edge) {
            [$from, $to] = explode('>>', $edge, 2);

            if ($from === $me->toString()) {
                $out[] = new DirectoryEntry(Address::parse($to), $this->names[$to] ?? $to);
            }
        }

        return $out;
    }
}
