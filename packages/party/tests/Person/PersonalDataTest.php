<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Person;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PersonalDataTest extends TestCase
{
    #[Test]
    public function two_personal_data_objects_should_not_be_equal_when_created_for_different_values(): void
    {
        // given
        $first = PersonalData::from('John', 'Smith');
        $second = new PersonalData('Jane', 'Doe');
        $third = new PersonalData('Jane', 'Doe');

        // expect
        $this->assertFalse($first->equals($second));
        $this->assertTrue($second->equals($third));
    }

    #[Test]
    public function two_personal_data_objects_should_be_equal_when_created_for_the_same_value(): void
    {
        // given
        $firstName = 'John';
        $lastName = 'Smith';

        // expect
        $this->assertTrue(
            PersonalData::from($firstName, $lastName)->equals(PersonalData::from($firstName, $lastName)),
        );
    }

    #[Test]
    public function personal_data_is_convertible_to_textual_values_it_was_created_from(): void
    {
        // given
        $firstName = 'John';
        $lastName = 'Smith';
        $personalData = PersonalData::from($firstName, $lastName);

        // expect
        $this->assertEquals($firstName, $personalData->firstName());
        $this->assertEquals($lastName, $personalData->lastName());
    }

    #[Test]
    public function should_create_personal_data_with_empty_values_for_null_values(): void
    {
        // given
        $personalData = PersonalData::from(null, null);

        // expect
        $this->assertSame('', trim($personalData->firstName()));
        $this->assertSame('', trim($personalData->lastName()));
    }

    #[Test]
    public function can_create_empty_personal_data(): void
    {
        // given
        $personalData = PersonalData::empty();

        // expect
        $this->assertSame('', trim($personalData->firstName()));
        $this->assertSame('', trim($personalData->lastName()));
    }
}
