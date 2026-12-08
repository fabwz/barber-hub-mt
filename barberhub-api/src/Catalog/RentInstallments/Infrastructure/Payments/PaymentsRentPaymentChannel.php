<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Infrastructure\Payments;

use Src\Catalog\RentInstallments\Application\Contracts\RentPaymentChannel;
use Src\Catalog\RentInstallments\Application\DTOs\RentChannel;
use Src\Payments\Payments\Application\UseCases\QuoteRentPaymentChannel;
use Src\Payments\Payments\Infrastructure\Http\PaymentNames;

final readonly class PaymentsRentPaymentChannel implements RentPaymentChannel
{
    /** Receive the Payments use case that tells the channel of the rent. */
    public function __construct(private QuoteRentPaymentChannel $quote) {}

    /** Ask Payments, which owns the gateways, and name the methods as the API does. */
    public function current(): RentChannel
    {
        $channel = $this->quote->execute();

        return new RentChannel($channel->provider->value, array_map(PaymentNames::method(...), $channel->methods));
    }
}
