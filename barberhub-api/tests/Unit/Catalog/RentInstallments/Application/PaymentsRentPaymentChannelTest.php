<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog\RentInstallments\Application;

use PHPUnit\Framework\TestCase;
use Src\Catalog\RentInstallments\Infrastructure\Payments\PaymentsRentPaymentChannel;
use Src\Payments\Payments\Application\RentGatewayResolver;
use Src\Payments\Payments\Application\UseCases\QuoteRentPaymentChannel;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;
use Tests\Support\Payments\ArrayPaymentGatewayRegistry;
use Tests\Support\Payments\SimulatedPaymentGateway;

/** The rent tells the owner the gateway of the platform and its methods by the names of the API, never by the ones of the provider (RF-59). */
final class PaymentsRentPaymentChannelTest extends TestCase
{
    /** The provider and the methods leave Payments named as the API names them. */
    public function test_it_names_the_gateway_and_its_methods_as_the_api_does(): void
    {
        $registry = new ArrayPaymentGatewayRegistry([
            'onvo' => new SimulatedPaymentGateway(PaymentProvider::Onvo, [PaymentMethod::Card, PaymentMethod::SinpeMovil]),
            'paypal' => new SimulatedPaymentGateway(PaymentProvider::Paypal, [PaymentMethod::Card]),
        ]);

        $onvo = new PaymentsRentPaymentChannel(new QuoteRentPaymentChannel(new RentGatewayResolver($registry, PaymentProvider::Onvo)))->current();
        $paypal = new PaymentsRentPaymentChannel(new QuoteRentPaymentChannel(new RentGatewayResolver($registry, PaymentProvider::Paypal)))->current();

        $this->assertSame('onvo', $onvo->gateway);
        $this->assertSame(['tarjeta', 'sinpe_movil'], $onvo->methods);
        $this->assertSame('paypal', $paypal->gateway);
        $this->assertSame(['tarjeta'], $paypal->methods);
    }
}
