<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use Src\Payments\Payments\Application\DTOs\PaymentChannel;
use Src\Payments\Payments\Application\RentGatewayResolver;

final readonly class QuoteRentPaymentChannel
{
    /** Receive the resolver that chooses the gateway of the platform. */
    public function __construct(private RentGatewayResolver $gateways) {}

    /** Tell the provider the platform charges the rent with and the methods it admits (RF-59). It does not depend on the barbershop. */
    public function execute(): PaymentChannel
    {
        return $this->gateways->channel();
    }
}
