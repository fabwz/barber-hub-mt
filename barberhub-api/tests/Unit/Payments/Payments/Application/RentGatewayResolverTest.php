<?php

declare(strict_types=1);

namespace Tests\Unit\Payments\Payments\Application;

use PHPUnit\Framework\TestCase;
use Src\Payments\Payments\Application\RentGatewayResolver;
use Src\Payments\Payments\Application\UseCases\QuoteRentPaymentChannel;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;
use Tests\Support\Payments\ArrayPaymentGatewayRegistry;
use Tests\Support\Payments\SimulatedPaymentGateway;

/** The gateway of the rent is the one of the platform, and the channel tells the owner which one it is and what it admits (RF-59, PA-02). */
final class RentGatewayResolverTest extends TestCase
{
    private ArrayPaymentGatewayRegistry $registry;

    /** ONVO Pay admits the card and SINPE Móvil; PayPal admits the card. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->registry = new ArrayPaymentGatewayRegistry([
            'onvo' => new SimulatedPaymentGateway(PaymentProvider::Onvo, [PaymentMethod::Card, PaymentMethod::SinpeMovil]),
            'paypal' => new SimulatedPaymentGateway(PaymentProvider::Paypal, [PaymentMethod::Card]),
        ]);
    }

    /** With ONVO Pay the platform collects by card and SINPE Móvil. */
    public function test_the_channel_of_onvo_admits_the_card_and_sinpe_movil(): void
    {
        $channel = new RentGatewayResolver($this->registry, PaymentProvider::Onvo)->channel();

        $this->assertSame(PaymentProvider::Onvo, $channel->provider);
        $this->assertSame([PaymentMethod::Card, PaymentMethod::SinpeMovil], $channel->methods);
    }

    /** With PayPal it collects by card only, on the page of PayPal. */
    public function test_the_channel_of_paypal_admits_only_the_card(): void
    {
        $channel = new RentGatewayResolver($this->registry, PaymentProvider::Paypal)->channel();

        $this->assertSame(PaymentProvider::Paypal, $channel->provider);
        $this->assertSame([PaymentMethod::Card], $channel->methods);
    }

    /** The use case that Catalog asks for is the channel of the platform, with no barbershop and no method involved. */
    public function test_the_use_case_quotes_the_channel_of_the_platform(): void
    {
        $channel = new QuoteRentPaymentChannel(new RentGatewayResolver($this->registry, PaymentProvider::Paypal))->execute();

        $this->assertSame(PaymentProvider::Paypal, $channel->provider);
    }
}
