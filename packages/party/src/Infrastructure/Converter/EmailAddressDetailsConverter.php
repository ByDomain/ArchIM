<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use Ecotone\Messaging\Attribute\Converter;

class EmailAddressDetailsConverter
{
    #[Converter]
    public function convertTo(string $value): EmailAddressDetails
    {
        return EmailAddressDetails::of($value);
    }

    #[Converter]
    public function convertFrom(EmailAddressDetails $details): string
    {
        return $details->email;
    }
}
