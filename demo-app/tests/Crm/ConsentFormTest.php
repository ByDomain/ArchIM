<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Crm;

use ArchIM\DemoApp\Crm\ConsentForm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class ConsentFormTest extends TestCase
{
    #[Test]
    public function a_consent_is_given_from_now_until_the_moment_given_in_utc(): void
    {
        $form = ConsentForm::submitted(new InputBag([
            'purpose' => ' newsletter ',
            'channel' => ' sms ',
            'legalBasis' => 'contract',
            'sourceKind' => ' paper ',
            'sourceDetail' => ' Umowa 7 ',
            'validUntil' => ' 2027-01-01T00:00 ',
        ]));

        self::assertSame([
            'legalBasis' => 'contract',
            'validUntil' => '2026-12-31T23:00:00.000000+00:00',
            'source' => ['kind' => 'paper', 'detail' => 'Umowa 7'],
        ], $form->terms('Europe/Warsaw'));
        self::assertSame('/newsletter/sms', $form->path());
    }

    #[Test]
    public function a_consent_without_an_end_is_open(): void
    {
        self::assertNull(ConsentForm::submitted(new InputBag(['validUntil' => ' ']))->terms('UTC')['validUntil']);
    }

    #[Test]
    public function the_words_of_its_path_are_encoded(): void
    {
        self::assertSame('/a%2Fb/c%3Fd', new ConsentForm(purpose: 'a/b', channel: 'c?d')->path());
    }

    #[Test]
    public function a_new_form_asks_for_marketing_by_email_with_consent_from_a_web_form(): void
    {
        $form = new ConsentForm();

        self::assertSame(['marketing', 'email', 'consent', 'web-form', '', ''], [$form->purpose, $form->channel, $form->legalBasis, $form->sourceKind, $form->sourceDetail, $form->validUntil]);
        self::assertContains($form->legalBasis, ConsentForm::LEGAL_BASES);
    }
}
