<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * "Tell this person there is a new message" — a push, owned by whichever
 * project runs the device channel.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * NO BODY, NO PREVIEW, NO SENDER NAME
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy sends the first 140 characters of the message as the push text to
 * the school's administration app (`firebase/notify_message.php:99-102`). That
 * puts a child's school message on a third party's push channel and onto a
 * lock screen. The port receives an address and nothing else: the notification
 * says that there is a message, and the recipient opens the app to read it.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * BEST EFFORT
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The message is already saved when this is called, and a failed push must not
 * undo it or fail the request (`notify_message.php:140-142` swallows it for the
 * same reason). The return value says whether a push was attempted and
 * accepted, so the caller can count it.
 */
interface MessageNotifier
{
    public function notifyDirect(Address $receiver): bool;
}
