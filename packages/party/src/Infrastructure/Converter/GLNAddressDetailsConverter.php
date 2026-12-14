<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\Address\GLNAddressDetails;
use Ecotone\Messaging\Attribute\Converter;

final class GLNAddressDetailsConverter
{
    #[Converter]
    public function convertTo(string $value): GLNAddressDetails
    {
        return GLNAddressDetails::of($value);
    }

    #[Converter]
    public function convertFrom(GLNAddressDetails $details): string
    {
        return (string) $details->gln;
    }
}
