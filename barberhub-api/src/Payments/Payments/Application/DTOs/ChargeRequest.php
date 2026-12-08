<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\DTOs;

use Src\Payments\Payments\Domain\ValueObjects\PaymentId;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PurchasedVoucherId;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;
use Src\Payments\Payments\Domain\ValueObjects\ReservationId;
use Src\Shared\Domain\ValueObjects\Money;

/**
 * What the gateway needs to create a charge: the amount in colones, the method, what the customer gave for it and the references to
 * find it again: the reservation it pays for, the purchased voucher (RF-27) or the rent payment (RF-59), only one of them.
 */
final readonly class ChargeRequest
{
    public function __construct(
        public PaymentId $paymentId,
        public ?ReservationId $reservationId,
        public Money $amount,
        public PaymentMethod $method,
        public ?PaymentDetails $details = null,
        public ?PurchasedVoucherId $voucherId = null,
        public ?RentPaymentId $rentPaymentId = null,
    ) {}

    /** The identifier of what is being paid, the reservation, the voucher or the rent payment, as the provider keeps it to find the payment again. */
    public function subjectId(): string
    {
        return $this->reservationId->value ?? $this->rentPaymentId->value ?? $this->voucherId->value ?? '';
    }

    /**
     * The reference to what is being paid as the provider keeps it in the metadata of the charge: `reservationId`, `rentPaymentId` or `voucherId`.
     *
     * @return array<string, string>
     */
    public function subjectMetadata(): array
    {
        return match (true) {
            $this->reservationId !== null => ['reservationId' => $this->reservationId->value],
            $this->rentPaymentId !== null => ['rentPaymentId' => $this->rentPaymentId->value],
            default => ['voucherId' => $this->subjectId()],
        };
    }
}
