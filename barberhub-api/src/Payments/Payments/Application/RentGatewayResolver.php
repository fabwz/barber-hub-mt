<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application;

use Src\Payments\Payments\Application\Contracts\PaymentGateway;
use Src\Payments\Payments\Application\Contracts\PaymentGatewayRegistry;
use Src\Payments\Payments\Application\DTOs\PaymentChannel;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\PaymentMethodNotSupportedException;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;

/**
 * Chooses the gateway of the rent. There is one for the whole platform, set in the configuration (`payments.rent_gateway`), and it does not
 * depend on the barbershop: the gateways of the reservations are the ones each barbershop chose, and are not touched (RF-59, PA-02).
 */
final readonly class RentGatewayResolver
{
    /** Receive the adapters and the provider the platform charges the rent with. */
    public function __construct(private PaymentGatewayRegistry $gateways, private PaymentProvider $provider) {}

    /**
     * The gateway of the platform for a new charge with the method, which the provider must admit.
     *
     * @throws PaymentMethodNotSupportedException When the provider does not admit the method.
     */
    public function forNewCharge(PaymentMethod $method): PaymentGateway
    {
        $gateway = $this->gateways->for($this->provider);

        if (! $gateway->supports($method)) {
            throw PaymentMethodNotSupportedException::create($method, $this->provider);
        }

        return $gateway;
    }

    /** The provider the platform charges the rent with and the methods it admits, which the owner needs to know before paying. Public data: no credentials. */
    public function channel(): PaymentChannel
    {
        return PaymentChannel::ofGateway($this->gateways->for($this->provider));
    }

    /** The gateway of a rent payment already created: the one of its own provider, whatever the platform uses now. */
    public function forPayment(RentPayment $payment): PaymentGateway
    {
        return $this->gateways->for($payment->provider);
    }
}
