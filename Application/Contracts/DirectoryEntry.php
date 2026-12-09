<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * One name the recipient list may show. The NAME only: no photo, no phone, no
 * e-mail. The legacy list carries all three (`get_recipients.php:19-27`), and
 * none of them is needed to choose someone to write to; a project that wants
 * them shows them from its own profile screen.
 */
final readonly class DirectoryEntry
{
    public function __construct(
        public Address $address,
        public string $name,
    ) {}
}
