<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Crm;

use ArchIM\DemoApp\Crm\InteractionForm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class InteractionFormTest extends TestCase
{
    #[Test]
    public function an_interaction_is_about_its_party_and_happened_at_the_moment_given_in_utc(): void
    {
        $form = InteractionForm::submitted(new InputBag([
            'interactionId' => 'i1',
            'about' => 'p1',
            'kind' => ' meeting ',
            'occurredAt' => ' 2026-12-17T11:30 ',
            'subject' => ' Oferta ',
            'notes' => ' 500 sztuk ',
        ]));

        self::assertSame([
            'about' => 'p1',
            'kind' => 'meeting',
            'occurredAt' => '2026-12-17T10:30:00.000000+00:00',
            'participants' => [],
            'subject' => 'Oferta',
            'notes' => '500 sztuk',
        ], $form->interaction('Europe/Warsaw'));
    }

    #[Test]
    public function a_new_form_is_a_call_about_its_party_now_under_a_new_id_which_the_form_sent_keeps(): void
    {
        $form = InteractionForm::new('p1', new \DateTimeImmutable('2026-12-17T10:30:45+00:00'), 'Europe/Warsaw');

        self::assertMatchesRegularExpression('#^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$#', $form->interactionId);
        self::assertSame(['p1', 'call', '2026-12-17T11:30'], [$form->about, $form->kind, $form->occurredAt]);
        self::assertNotSame($form->interactionId, InteractionForm::new('p1', new \DateTimeImmutable(), 'UTC')->interactionId);
        self::assertSame($form->interactionId, InteractionForm::submitted(new InputBag(['interactionId' => $form->interactionId]))->interactionId);
    }
}
