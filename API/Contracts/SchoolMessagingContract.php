<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\Contracts;

/**
 * Published contract for `school.messaging`.
 *
 * Internal messaging between staff, teachers and families, plus the finance chat and its reports.
 *
 * Legacy source : messaging/, firebase/ chat, finance_chat/
 * Legacy tables : messages, mssg_meta, finance_chat_reports
 *
 * Consumers declare `"requires": ["school.messaging"]` and resolve THIS interface.
 * Nothing outside this plugin may touch its internals — those are bound with
 * `bindInternal()` and throw `ScopeViolationException` cross-scope.
 *
 * @see docs/PORT.md in this repository for what still has to be ported.
 */
interface SchoolMessagingContract
{
    // Methods are added as each legacy use case is ported. Keep this surface
    // minimal: one method per use case the OUTSIDE world needs, never a
    // pass-through to a repository.
}
