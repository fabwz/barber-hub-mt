<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\DTOs;

use Src\Payments\Payments\Domain\Entities\RentPayment;

/**
 * A rent payment with what the caller needs to answer: whether this call created it, what the owner does next and whether the provider could
 * not be reached or did not accept the data. The payment is already saved in every case, so the caller answers without rolling back.
 */
final readonly class RentPaymentOutcome
{
    public function __construct(
        public RentPayment $payment,
        public bool $created = false,
        public ?NextAction $nextAction = null,
        public bool $gatewayUnavailable = false,
        public bool $requestRejected = false,
    ) {}
}
