<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\Pageflow\Http\PageflowResponder;
use Plugins\SchoolMessaging\Infrastructure\Http\Pages\MessagingPageProps;

/**
 * Pageflow (SPA) controller — the server half of `ui/{admin,teacher}/Pages/Messaging/*`.
 *
 * Renders the FIRST PAINT of each page from the props builder. Opening a thread,
 * sending a reply and marking a thread read stay on the JSON API under
 * `/api/messaging`, so the back button and a shared link both work.
 *
 * The admin and teacher surfaces render the same two components. The surface is
 * a property of the route, not of the reader: the server decides who may read a
 * thread, whichever page asks.
 */
final class MessagingFlowController
{
    private const ADMIN_BASE   = '/messaging/inbox';
    private const TEACHER_BASE = '/messaging/teacher/inbox';

    public function __construct(
        private readonly PageflowResponder $pageflow,
        private readonly MessagingPageProps $props,
    ) {}

    /** GET /messaging/inbox — component "Messaging/Threads" on the admin surface. */
    public function threads(Request $request): Response
    {
        return $this->pageflow->render($request, 'Messaging/Threads', 'admin',
            $this->props->threads($request->integer('page') ?: 1, self::ADMIN_BASE));
    }

    /** GET /messaging/inbox/{peer} — component "Messaging/Thread" on the admin surface. */
    public function thread(Request $request, string $peer): Response
    {
        return $this->pageflow->render($request, 'Messaging/Thread', 'admin',
            $this->props->thread($peer, self::ADMIN_BASE));
    }

    /** GET /messaging/teacher/inbox — component "Messaging/Threads" on the teacher surface. */
    public function teacherThreads(Request $request): Response
    {
        return $this->pageflow->render($request, 'Messaging/Threads', 'teacher',
            $this->props->threads($request->integer('page') ?: 1, self::TEACHER_BASE));
    }

    /** GET /messaging/teacher/inbox/{peer} — component "Messaging/Thread" on the teacher surface. */
    public function teacherThread(Request $request, string $peer): Response
    {
        return $this->pageflow->render($request, 'Messaging/Thread', 'teacher',
            $this->props->thread($peer, self::TEACHER_BASE));
    }
}
