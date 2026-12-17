<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

/** A moment filled in a form that is none in the demo's time zone: not of the form, or a local time a clock skips. */
final class NotAMoment extends \InvalidArgumentException
{
    public function __construct(public readonly string $value, string $timeZone)
    {
        parent::__construct(\sprintf('%s is not a moment in %s.', $value === '' ? 'Nothing' : '"' . $value . '"', $timeZone));
    }
}
