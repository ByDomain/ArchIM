<?php

declare(strict_types=1);

namespace ArchIM\PersonalData;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PersonalDataSealTest extends TestCase
{
    private const string PARTY = '3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b';

    #[Test]
    public function a_sealed_value_reads_back_and_holds_nothing_plain(): void
    {
        $seal = new PersonalDataSeal(new InMemoryPersonalDataKeys());

        $sealed = $seal->seal(self::PARTY, ['note' => 'Rozmowa z Ewą Zapomnianą']);

        self::assertStringNotContainsString('Zapomnian', json_encode($sealed, \JSON_THROW_ON_ERROR));
        self::assertSame(['note' => 'Rozmowa z Ewą Zapomnianą'], $seal->open(self::PARTY, $sealed));
    }

    #[Test]
    public function once_the_key_is_forgotten_the_value_reads_as_erased_and_new_data_gets_a_new_key(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $seal = new PersonalDataSeal($keys);
        $before = $seal->seal(self::PARTY, ['note' => 'przed']);

        $keys->forget(self::PARTY);
        $after = $seal->seal(self::PARTY, ['note' => 'po']);

        self::assertNull($seal->open(self::PARTY, $before));
        self::assertSame(['note' => 'po'], $seal->open(self::PARTY, $after));
    }

    #[Test]
    public function a_plain_value_stored_before_sealing_reads_as_it_is(): void
    {
        self::assertSame(['note' => 'jawna'], new PersonalDataSeal(new InMemoryPersonalDataKeys())->open(self::PARTY, ['note' => 'jawna']));
    }

    #[Test]
    public function a_value_sealed_for_another_party_does_not_open(): void
    {
        $seal = new PersonalDataSeal(new InMemoryPersonalDataKeys());

        self::assertNull($seal->open('6c1e8f2a-7b3d-4c9e-a1f5-2d8b4e6a0c3f', $seal->seal(self::PARTY, ['note' => 'cudza'])));
    }

    #[Test]
    public function every_value_of_a_party_is_sealed_with_the_same_key_until_it_is_forgotten(): void
    {
        $seal = new PersonalDataSeal(new InMemoryPersonalDataKeys());
        $first = $seal->seal(self::PARTY, ['note' => 'pierwsza']);
        $second = $seal->seal(self::PARTY, ['note' => 'druga']);

        self::assertSame(['note' => 'pierwsza'], $seal->open(self::PARTY, $first));
        self::assertSame(['note' => 'druga'], $seal->open(self::PARTY, $second));
    }

    #[Test]
    public function a_party_identified_by_an_object_shares_the_key_of_its_string_form(): void
    {
        $keys = new InMemoryPersonalDataKeys();
        $seal = new PersonalDataSeal($keys);
        $party = new class (self::PARTY) implements \Stringable {
            public function __construct(private string $id) {}

            public function __toString(): string
            {
                return $this->id;
            }
        };

        $sealed = $seal->seal($party, ['note' => 'obiekt']);
        self::assertSame(['note' => 'obiekt'], $seal->open(self::PARTY, $sealed));
        self::assertSame(['note' => 'obiekt'], $seal->open($party, $sealed));

        $keys->forget($party);
        self::assertNull($seal->open(self::PARTY, $sealed));
    }

    #[Test]
    public function a_damaged_sealed_value_reads_as_erased(): void
    {
        $seal = new PersonalDataSeal(new InMemoryPersonalDataKeys());
        $seal->seal(self::PARTY, ['note' => 'klucz istnieje']);

        self::assertNull($seal->open(self::PARTY, ['sealed' => 'not base64!']));
        self::assertNull($seal->open(self::PARTY, ['sealed' => base64_encode('shorter than a nonce')]));
        self::assertNull($seal->open(self::PARTY, ['sealed' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + 20))]));
    }
}
