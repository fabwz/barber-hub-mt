<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\DTOs;

use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;

/** What the owner asks when they pay the rent: the method and what that method needs. The amount, the installments and the barbershop are never part of it. */
final readonly class PayRentCommand
{
    public function __construct(
        public string $userId,
        public PaymentMethod $method,
        public ?string $cardToken = null,
        public ?string $phone = null,
        public ?string $identification = null,
        public ?string $identificationType = null,
    ) {}
}
