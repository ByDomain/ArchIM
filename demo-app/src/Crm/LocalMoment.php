<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

/**
 * A moment as a form shows and takes it, in the demo's time zone to the minute (`2026-12-17T10:30`), and as the
 * modules take it, in UTC (timestamps.md: a moment is converted to UTC where it enters). A value not of that form, or a
 * local time the zone's clocks skip (02:30 when summer time starts), is no moment: the demo cannot send it in UTC.
 * A local time its clocks go through twice (when summer time ends) is the second of the two, as PHP takes it.
 */
final readonly class LocalMoment
{
    private const string FORM = 'Y-m-d\TH:i';

    public static function shown(\DateTimeImmutable $moment, string $timeZone): string
    {
        return $moment->setTimezone(new \DateTimeZone($timeZone))->format(self::FORM);
    }

    /** @throws NotAMoment */
    public static function inUtc(string $shown, string $timeZone): string
    {
        $moment = \DateTimeImmutable::createFromFormat('!' . self::FORM, $shown, new \DateTimeZone($timeZone));
        if ($moment === false || $moment->format(self::FORM) !== $shown) {
            throw new NotAMoment($shown, $timeZone);
        }

        return $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP');
    }
}
