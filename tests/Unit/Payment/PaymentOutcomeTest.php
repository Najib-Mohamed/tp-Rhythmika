<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\PaymentOutcome;
use PHPUnit\Framework\TestCase;

final class PaymentOutcomeTest extends TestCase
{
    public function testLesValeursCorrespondentAuxSegmentsDUrl(): void
    {
        self::assertSame('succes', PaymentOutcome::Success->value);
        self::assertSame('echec', PaymentOutcome::Failure->value);
        self::assertSame('abandon', PaymentOutcome::Abandoned->value);
        self::assertCount(3, PaymentOutcome::cases(), 'Exactement trois scénarios de simulation.');
    }

    public function testUneValeurInconnueEstRefusee(): void
    {
        self::assertNull(PaymentOutcome::tryFrom('rembourse'));
        self::assertNull(PaymentOutcome::tryFrom('SUCCES'));
    }
}
