<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

use Plugins\SchoolMessaging\API\Enums\ReportMode;

/**
 * THE DATES A REPORT COVERS, computed from a school-local "today".
 *
 * The legacy asks MariaDB for the dates — `CURDATE()`, `WEEKDAY(CURDATE())`,
 * `DATE_FORMAT(CURDATE(), '%Y-%m-01')` (`finance_chat/report.php:51-54`) —
 * because PHP runs in UTC while the database runs on school time, and the
 * comment there is right about that. The port keeps the correct behaviour and
 * changes the source of the clock: "today" is the injected clock read in the
 * school's timezone, which the ledger port supplies. No `CURDATE()` appears in
 * this module (`GuardrailsTest`).
 *
 * WEEK STARTS ON MONDAY, as `WEEKDAY()` does (0 = Monday).
 */
final readonly class ReportPeriod
{
    /** `report.php:69`: `DATEDIFF(...) > 366` is refused. */
    public const MAX_SPAN_DAYS = 366;

    private function __construct(
        public ReportMode $mode,
        public string $from,
        public string $to,
    ) {}

    /**
     * @param \DateTimeImmutable $today the school-local day, time of day ignored
     * @throws \InvalidArgumentException naming the FORMAT or the RULE broken
     */
    public static function resolve(ReportMode $mode, \DateTimeImmutable $today, ?string $from = null, ?string $to = null): self
    {
        $day = $today->format('Y-m-d');

        return match ($mode) {
            ReportMode::Daily   => new self($mode, $day, $day),
            ReportMode::Weekly  => new self($mode, self::mondayOf($today), $day),
            ReportMode::Monthly => new self($mode, $today->format('Y-m-01'), $day),
            ReportMode::Custom  => self::custom($from ?? '', $to ?? ''),
        };
    }

    public function spanDays(): int
    {
        $start = new \DateTimeImmutable($this->from);
        $end   = new \DateTimeImmutable($this->to);

        return (int) $start->diff($end)->format('%r%a');
    }

    /** The French label the chat card and the PDF show (`report.php:188-194`). */
    public function label(): string
    {
        return match ($this->mode) {
            ReportMode::Daily   => 'Quotidien · ' . self::fr($this->from),
            ReportMode::Weekly  => 'Hebdomadaire · ' . self::fr($this->from) . ' → ' . self::fr($this->to),
            ReportMode::Monthly => 'Mensuel · ' . self::monthFr((int) substr($this->from, 5, 2)) . ' ' . substr($this->from, 0, 4),
            ReportMode::Custom  => 'Du ' . self::fr($this->from) . ' au ' . self::fr($this->to),
        };
    }

    private static function custom(string $from, string $to): self
    {
        foreach (['from' => $from, 'to' => $to] as $_ => $day) {
            if (!self::isDay($day)) {
                throw new \InvalidArgumentException('Dates invalides (format AAAA-MM-JJ).');
            }
        }

        if ($from > $to) {
            throw new \InvalidArgumentException('La date de début doit précéder la date de fin.');
        }

        $period = new self(ReportMode::Custom, $from, $to);

        if ($period->spanDays() > self::MAX_SPAN_DAYS) {
            throw new \InvalidArgumentException('Période limitée à ' . self::MAX_SPAN_DAYS . ' jours.');
        }

        return $period;
    }

    private static function isDay(string $day): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private static function mondayOf(\DateTimeImmutable $today): string
    {
        // ISO-8601 weekday: 1 = Monday … 7 = Sunday.
        $back = (int) $today->format('N') - 1;

        return $today->modify('-' . $back . ' days')->format('Y-m-d');
    }

    /** "29 oct. 2026" from a Y-m-d string (`_common.php:176-182`). */
    private static function fr(string $ymd): string
    {
        $parts = explode('-', substr($ymd, 0, 10));

        if (count($parts) !== 3) {
            return $ymd;
        }

        return (int) $parts[2] . ' ' . self::monthShortFr((int) $parts[1]) . ' ' . $parts[0];
    }

    private static function monthShortFr(int $month): string
    {
        $names = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

        return $names[$month] ?? (string) $month;
    }

    private static function monthFr(int $month): string
    {
        $names = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

        return $names[$month] ?? (string) $month;
    }
}
