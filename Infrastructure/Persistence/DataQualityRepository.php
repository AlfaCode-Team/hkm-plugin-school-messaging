<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Persistence;

/**
 * Rows this module can see are wrong, counted for the person who must fix them.
 *
 * ZEROES ARE OMITTED. A clean database reports `[]`, so a non-empty report is
 * the only thing a reader has to look at. Each check fires on its own row and
 * on nothing else — `DataQualityTest` pins that.
 *
 * Keys are French slugs, as the module's reports always are.
 */
final readonly class DataQualityRepository
{
    public function __construct(
        private MessageRepository $messages,
        private UnreadRepository $unread,
        private ReportRepository $reports,
    ) {}

    /** @return array<string, int> */
    public function report(): array
    {
        $counts = [
            // The legacy's bare ids — a row that needs a human to say which
            // kind of party each id is.
            'messages.expediteur_non_adresse'    => $this->messages->countMalformed('sender_id'),
            'messages.destinataire_non_adresse'  => $this->messages->countMalformed('receiver_id'),
            'marqueurs_non_lus.orphelins'        => $this->unread->countOrphans(),
            'rapports.identifiant_invalide'      => $this->reports->countMalformedIds(),
        ];

        return array_filter($counts, static fn (int $n): bool => $n > 0);
    }
}
