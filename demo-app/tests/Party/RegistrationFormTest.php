<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Party;

use ArchIM\DemoApp\Party\RegistrationForm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class RegistrationFormTest extends TestCase
{
    #[Test]
    public function a_person_is_registered_with_their_first_and_last_name_only(): void
    {
        $form = RegistrationForm::submitted(new InputBag(['kind' => 'person', 'firstName' => ' Ewa ', 'lastName' => 'Nowak', 'name' => 'Nowak i Synowie']));

        self::assertSame(['kind' => 'person', 'firstName' => 'Ewa', 'lastName' => 'Nowak'], $form->registration());
    }

    #[Test]
    public function an_organization_is_registered_with_its_name_only(): void
    {
        $form = RegistrationForm::submitted(new InputBag(['kind' => 'organization', 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'name' => 'Nowak i Synowie']));

        self::assertSame(['kind' => 'organization', 'name' => 'Nowak i Synowie'], $form->registration());
    }

    #[Test]
    public function the_roles_ticked_and_an_identifier_given_are_registered_with_the_party(): void
    {
        $form = RegistrationForm::submitted(new InputBag([
            'kind' => 'organization',
            'name' => 'Nowak i Synowie',
            'roles' => ['client', '', 'active'],
            'identifierType' => 'VAT',
            'identifierValue' => ' PL5260250995 ',
        ]));

        self::assertSame([
            'kind' => 'organization',
            'name' => 'Nowak i Synowie',
            'roles' => ['client', 'active'],
            'registeredIdentifiers' => [['type' => 'VAT', 'value' => 'PL5260250995']],
        ], $form->registration());
    }

    #[Test]
    public function an_identifier_without_a_value_is_not_asked_for(): void
    {
        $form = RegistrationForm::submitted(new InputBag(['kind' => 'person', 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'identifierType' => 'PESEL', 'identifierValue' => ' ']));

        self::assertArrayNotHasKey('registeredIdentifiers', $form->registration());
        self::assertArrayNotHasKey('roles', $form->registration());
    }

    #[Test]
    public function a_new_form_has_a_new_id_which_the_form_sent_keeps(): void
    {
        $form = RegistrationForm::new();

        self::assertMatchesRegularExpression('#^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$#', $form->partyId);
        self::assertNotSame($form->partyId, RegistrationForm::new()->partyId);
        self::assertSame($form->partyId, RegistrationForm::submitted(new InputBag(['partyId' => $form->partyId]))->partyId);
    }

    /** Party answers what is wrong with what was asked; the demo only takes the kind it knows. */
    #[Test]
    public function a_kind_the_form_does_not_offer_is_a_person(): void
    {
        self::assertSame('person', RegistrationForm::submitted(new InputBag(['kind' => 'robot']))->kind);
        self::assertSame(['kind' => 'person', 'firstName' => '', 'lastName' => ''], RegistrationForm::submitted(new InputBag([]))->registration());
    }
}
