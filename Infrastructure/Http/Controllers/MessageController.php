<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract;
use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;

/**
 * The internal messages. Each method is the request → contract → response
 * translation, and nothing else.
 */
final class MessageController
{
    public function __construct(private SchoolMessagingContract $messaging) {}

    public function send(Request $request): Response
    {
        try {
            return Response::json($this->messaging->send(new SendMessageCommand(
                receiver: (string) $request->input('receiver', ''),
                text: (string) $request->input('text', ''),
            ))->toArray(), 201);
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function conversation(Request $request, string $peer): Response
    {
        try {
            return Response::json($this->messaging->conversation($peer, $request->integer('limit') ?: 200)->toArray());
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function markRead(Request $request, string $peer): Response
    {
        try {
            $this->messaging->markRead($peer);

            return Response::json(['ok' => true]);
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function unread(Request $request): Response
    {
        try {
            return Response::json(['total_unread' => $this->messaging->unreadTotal()]);
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function threads(Request $request): Response
    {
        try {
            return Response::json($this->messaging->threads()->toArray());
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function recipients(Request $request): Response
    {
        try {
            return Response::json($this->messaging->recipients()->toArray());
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function dataQuality(Request $request): Response
    {
        try {
            return Response::json(['counts' => $this->messaging->dataQuality()]);
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }

    public function notify(Request $request, string $receiver): Response
    {
        try {
            return Response::json(['success' => true, 'notified' => $this->messaging->notifyDirect($receiver)]);
        } catch (MessagingRefused $e) {
            return Response::json(['error' => $e->toArray()], $e->status);
        }
    }
}
