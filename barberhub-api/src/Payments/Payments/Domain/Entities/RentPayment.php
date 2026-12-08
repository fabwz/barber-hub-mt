<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Domain\Entities;

use DateTimeImmutable;
use LogicException;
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

/**
 * What the owner of a barbershop pays the platform to settle its overdue rent installments (RF-59, PL-06). It is not the payment of a
 * reservation: it is tied to the barbershop and to the installments it settles, not to a reservation. It shares the statuses of a payment
 * (a rent payment is never refunded), the provider and the method, and it keeps the installments it was created for, so approving it pays
 * exactly those.
 */
final class RentPayment
{
    /** Longest reason of a failure that is stored. */
    public const int MAX_FAILURE_REASON_LENGTH = 255;

    /**
     * Minutes a rent payment may stay pending before it expires and the owner can pay again. It is well inside what the providers keep a charge open
     * for (neither adapter sets a shorter limit of its own), so an expired payment is one the owner left; if its approval arrives anyway, it still settles.
     */
    public const int VALIDITY_MINUTES = 30;

    /**
     * Hold the full state of a rent payment.
     *
     * @param  list<string>  $installmentIds
     */
    private function __construct(
        public readonly RentPaymentId $id,
        public readonly BarbershopId $barbershopId,
        public readonly UserId $startedBy,
        public readonly PaymentProvider $provider,
        public readonly PaymentMethod $method,
        public readonly Money $amount,
        public readonly array $installmentIds,
        public private(set) ?string $providerPaymentId,
        public private(set) ?ProviderAmount $providerAmount,
        public private(set) PaymentStatus $status,
        public private(set) ?string $failureReason,
        public readonly DateTimeImmutable $createdAt,
        public private(set) DateTimeImmutable $updatedAt,
        public private(set) ?string $providerCaptureId = null,
    ) {}

    /**
     * Create the payment of a set of installments. It starts pending, with the provider of the platform and the amount fixed now; the provider
     * does not know it yet.
     *
     * @param  list<string>  $installmentIds
     */
    public static function create(
        RentPaymentId $id,
        BarbershopId $barbershopId,
        UserId $startedBy,
        PaymentProvider $provider,
        PaymentMethod $method,
        Money $amount,
        array $installmentIds,
        DateTimeImmutable $at,
    ): self {
        if ($amount->colones <= 0) {
            throw new InvalidValueException('payments.amount_invalid');
        }

        if ($installmentIds === []) {
            throw new InvalidValueException('payments.rent_installments_invalid');
        }

        return new self($id, $barbershopId, $startedBy, $provider, $method, $amount, $installmentIds, null, null, PaymentStatus::Pending, null, $at, $at);
    }

    /**
     * Rebuild a rent payment from its stored state.
     *
     * @param  list<string>  $installmentIds
     */
    public static function reconstitute(
        RentPaymentId $id,
        BarbershopId $barbershopId,
        UserId $startedBy,
        PaymentProvider $provider,
        PaymentMethod $method,
        Money $amount,
        array $installmentIds,
        ?string $providerPaymentId,
        ?ProviderAmount $providerAmount,
        PaymentStatus $status,
        ?string $failureReason,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        ?string $providerCaptureId = null,
    ): self {
        return new self($id, $barbershopId, $startedBy, $provider, $method, $amount, $installmentIds, $providerPaymentId, $providerAmount, $status, $failureReason, $createdAt, $updatedAt, $providerCaptureId);
    }

    /**
     * Keep the identifier the provider gave to the charge and what it charged in its own currency. It happens once, while the payment is pending.
     *
     * @throws PaymentTransitionNotAllowedException when the payment is not pending
     * @throws LogicException when the charge was already registered
     */
    public function registerCharge(string $providerPaymentId, ProviderAmount $providerAmount, DateTimeImmutable $at): void
    {
        if ($this->status !== PaymentStatus::Pending) {
            throw PaymentTransitionNotAllowedException::create();
        }

        if ($this->providerPaymentId !== null) {
            throw new LogicException('The charge of the rent payment is already registered.');
        }

        if (trim($providerPaymentId) === '') {
            throw new InvalidValueException('payments.provider_payment_id_invalid');
        }

        $this->providerPaymentId = $providerPaymentId;
        $this->providerAmount = $providerAmount;
        $this->updatedAt = $at;
    }

    /** The instant from which a payment that is still pending stops being reused and the owner may pay again. */
    public function expiresAt(): DateTimeImmutable
    {
        return $this->createdAt->modify('+'.self::VALIDITY_MINUTES.' minutes');
    }

    /** Whether the payment is still pending after its validity at this instant: the owner left it and may pay again. */
    public function isStaleAt(DateTimeImmutable $now): bool
    {
        return $this->status === PaymentStatus::Pending && $this->expiresAt() <= $now;
    }

    /**
     * The payment stayed pending past its validity: it stops being the pending one of its barbershop. The charge in the provider is kept, because
     * the money may still arrive.
     *
     * @throws PaymentTransitionNotAllowedException when the payment is not pending
     */
    public function expire(DateTimeImmutable $at): void
    {
        $this->changeTo(PaymentStatus::Expired, $at);
    }

    /**
     * The provider confirmed the money, with the identifier of the capture when it has one. Only a charge that exists in the provider can be approved.
     * An expired payment can still be approved: the money was charged, so what it settles is settled (RF-59).
     *
     * @throws PaymentTransitionNotAllowedException
     */
    public function approve(DateTimeImmutable $at, ?string $captureId = null): void
    {
        $late = $this->status === PaymentStatus::Expired;

        if (! $late && ! $this->status->canChangeTo(PaymentStatus::Approved)) {
            throw PaymentTransitionNotAllowedException::create();
        }

        if ($this->providerPaymentId === null) {
            throw new LogicException('A rent payment that was never charged cannot be approved.');
        }

        $this->changeTo(PaymentStatus::Approved, $at, late: $late);
        $this->providerCaptureId = $captureId === null || trim($captureId) === '' ? null : trim($captureId);
    }

    /**
     * The provider refused the payment: a declined card, no funds. The installments stay pending and the owner can try again.
     *
     * @throws PaymentTransitionNotAllowedException
     */
    public function reject(?string $reason, DateTimeImmutable $at): void
    {
        $this->changeTo(PaymentStatus::Rejected, $at, $reason);
    }

    /**
     * The payment could not be completed for a reason other than a refusal: the charge expired or the provider errored.
     *
     * @throws PaymentTransitionNotAllowedException
     */
    public function fail(?string $reason, DateTimeImmutable $at): void
    {
        $this->changeTo(PaymentStatus::Failed, $at, $reason);
    }

    /** Apply a change the statuses allow; a rejection or a failure keeps its reason. */
    private function changeTo(PaymentStatus $target, DateTimeImmutable $at, ?string $reason = null, bool $late = false): void
    {
        if (! $late && ! $this->status->canChangeTo($target)) {
            throw PaymentTransitionNotAllowedException::create();
        }

        $this->status = $target;
        $this->failureReason = $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, self::MAX_FAILURE_REASON_LENGTH);
        $this->updatedAt = $at;
    }
}
