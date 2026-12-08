<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Payments\Domain;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\PaymentTransitionNotAllowedException;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Payments\Payments\Domain\ValueObjects\ProviderAmount;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BarbershopId;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\UserId;

/** The payment of the rent as an aggregate (RF-59, PL-06): it starts pending with the installments it settles and moves only as a payment does. */
final class RentPaymentTest extends TestCase
{
    private const string INSTALLMENT = '0192f0a0-0000-7000-8000-000000000001';

    private function pending(): RentPayment
    {
        return RentPayment::create(
            new RentPaymentId('0192f0a0-0000-7000-8000-0000000000a1'),
            new BarbershopId('0192f0a0-0000-7000-8000-0000000000b1'),
            new UserId('0192f0a0-0000-7000-8000-0000000000c1'),
            PaymentProvider::Onvo,
            PaymentMethod::Card,
            Money::of(75000),
            [self::INSTALLMENT],
            new DateTimeImmutable('2030-03-01 08:00:00'),
        );
    }

    /** It starts pending, with the owner who started it, its amount and the installments it was created for, and the provider does not know it yet. */
    public function test_it_starts_pending_with_its_installments(): void
    {
        $payment = $this->pending();

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(75000, $payment->amount->colones);
        $this->assertSame([self::INSTALLMENT], $payment->installmentIds);
        $this->assertNull($payment->providerPaymentId);
    }

    /** It needs an amount and at least one installment. */
    public function test_it_needs_an_amount_and_an_installment(): void
    {
        foreach ([[Money::zero(), [self::INSTALLMENT]], [Money::of(25000), []]] as [$amount, $installments]) {
            try {
                RentPayment::create(new RentPaymentId('0192f0a0-0000-7000-8000-0000000000a1'), new BarbershopId('0192f0a0-0000-7000-8000-0000000000b1'), new UserId('0192f0a0-0000-7000-8000-0000000000c1'), PaymentProvider::Onvo, PaymentMethod::Card, $amount, $installments, new DateTimeImmutable);
                $this->fail('A rent payment with nothing to pay was created.');
            } catch (InvalidValueException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** Only a charge that exists in the provider can be approved, and approving keeps the capture. */
    public function test_it_is_approved_only_after_the_charge_exists(): void
    {
        $payment = $this->pending();

        try {
            $payment->approve(new DateTimeImmutable);
            $this->fail('A payment that was never charged was approved.');
        } catch (LogicException) {
            $this->assertSame(PaymentStatus::Pending, $payment->status);
        }

        $payment->registerCharge('pi_1', ProviderAmount::of('CRC', 7500000), new DateTimeImmutable);
        $payment->approve(new DateTimeImmutable, ' cap_1 ');

        $this->assertSame(PaymentStatus::Approved, $payment->status);
        $this->assertSame('cap_1', $payment->providerCaptureId);
    }

    /** The charge is registered once. */
    public function test_the_charge_is_registered_once(): void
    {
        $payment = $this->pending();
        $payment->registerCharge('pi_1', ProviderAmount::of('CRC', 7500000), new DateTimeImmutable);

        $this->expectException(LogicException::class);
        $payment->registerCharge('pi_2', ProviderAmount::of('CRC', 7500000), new DateTimeImmutable);
    }

    /** A refusal or a failure is final and keeps its reason; an approved payment cannot fail and a rejected one cannot be approved. */
    public function test_rejection_and_failure_are_final(): void
    {
        $rejected = $this->pending();
        $rejected->reject('Declined', new DateTimeImmutable);
        $this->assertSame(PaymentStatus::Rejected, $rejected->status);
        $this->assertSame('Declined', $rejected->failureReason);

        $failed = $this->pending();
        $failed->fail('gateway_unavailable', new DateTimeImmutable);
        $this->assertSame(PaymentStatus::Failed, $failed->status);

        foreach ([$rejected, $failed] as $payment) {
            try {
                $payment->fail('again', new DateTimeImmutable);
                $this->fail('A final payment changed.');
            } catch (PaymentTransitionNotAllowedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** An approved payment is never given back from here: a rent payment has no refund. */
    public function test_an_approved_payment_cannot_fail(): void
    {
        $payment = $this->pending();
        $payment->registerCharge('pi_1', ProviderAmount::of('CRC', 7500000), new DateTimeImmutable);
        $payment->approve(new DateTimeImmutable);

        $this->expectException(PaymentTransitionNotAllowedException::class);
        $payment->fail('x', new DateTimeImmutable);
    }

    /** It stops being reused 30 minutes after it was created, and it is stale exactly from then. */
    public function test_it_expires_when_its_validity_ends(): void
    {
        $payment = $this->pending();

        $this->assertEquals(new DateTimeImmutable('2030-03-01 08:30:00'), $payment->expiresAt());
        $this->assertFalse($payment->isStaleAt($payment->expiresAt()->modify('-1 second')));
        $this->assertTrue($payment->isStaleAt($payment->expiresAt()));
    }

    /** It is stale from the minute of its validity and not before; only a pending payment can be. */
    public function test_it_is_stale_after_its_validity(): void
    {
        $payment = $this->pending();

        $this->assertFalse($payment->isStaleAt(new DateTimeImmutable('2030-03-01 08:29:59')));
        $this->assertTrue($payment->isStaleAt(new DateTimeImmutable('2030-03-01 08:30:00')));
        $payment->expire(new DateTimeImmutable('2030-03-01 08:31:00'));
        $this->assertSame(PaymentStatus::Expired, $payment->status);
        $this->assertFalse($payment->isStaleAt(new DateTimeImmutable('2030-03-02')));
    }

    /** An expired payment can still be approved, because the money was charged, and nothing else changes it. */
    public function test_an_expired_payment_can_only_be_approved(): void
    {
        $payment = $this->pending();
        $payment->registerCharge('pi_1', ProviderAmount::of('CRC', 7500000), new DateTimeImmutable);
        $payment->expire(new DateTimeImmutable('2030-03-01 08:31:00'));

        foreach ([fn () => $payment->reject('x', new DateTimeImmutable), fn () => $payment->fail('x', new DateTimeImmutable), fn () => $payment->expire(new DateTimeImmutable)] as $change) {
            try {
                $change();
                $this->fail('An expired payment changed.');
            } catch (PaymentTransitionNotAllowedException) {
                $this->addToAssertionCount(1);
            }
        }

        $payment->approve(new DateTimeImmutable('2030-03-01 09:00:00'));

        $this->assertSame(PaymentStatus::Approved, $payment->status);
    }
}
