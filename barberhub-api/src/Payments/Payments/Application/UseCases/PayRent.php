<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use DateTimeImmutable;
use Src\Payments\Payments\Application\ChargeRentPayment;
use Src\Payments\Payments\Application\Contracts\PayableRent;
use Src\Payments\Payments\Application\DTOs\ChargeRequest;
use Src\Payments\Payments\Application\DTOs\PayRentCommand;
use Src\Payments\Payments\Application\DTOs\RentPaymentOutcome;
use Src\Payments\Payments\Application\PaymentDetailsFactory;
use Src\Payments\Payments\Application\RentGatewayResolver;
use Src\Payments\Payments\Domain\Contracts\RentPaymentRepository;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\PaymentNotFoundException;
use Src\Payments\Payments\Domain\Exceptions\RentNotPayableException;
use Src\Payments\Payments\Domain\ValueObjects\PaymentId;
use Src\Shared\Domain\Contracts\BarbershopContext;
use Src\Shared\Domain\Contracts\OperationLog;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class PayRent
{
    /** Receive the repository, the port to the installments, the services of the module and the barbershop context. */
    public function __construct(
        private RentPaymentRepository $payments,
        private PayableRent $rent,
        private PaymentDetailsFactory $details,
        private RentGatewayResolver $gateways,
        private ChargeRentPayment $charge,
        private BarbershopContext $context,
        private OperationLog $log,
    ) {}

    /**
     * Charge the owner the pending months of the rent of their barbershop in the gateway of the platform, in one payment (RF-59, PL-06). The amount is
     * the sum of the overdue unpaid installments, which are the ones that payment settles; installments that fall due later are not charged. Nothing of
     * it comes from the request. If the barbershop already has a rent payment pending that is within its validity, that payment is returned and nothing is
     * charged, so pressing the button twice never charges twice. One that stayed pending longer (the owner closed the page of the gateway) expires
     * and a new one is created, so the owner of a blocked barbershop is never trapped; the lock of its row makes the press and a notice that
     * approves it take turns, and the unique index still allows a single pending payment. This only starts the payment: the installments are paid and the barbershop unblocked by the verified notice of
     * the provider, never here. It joins the transaction of the caller.
     *
     * @throws RentNotPayableException when there are no pending months
     * @throws PaymentNotFoundException when the account of the owner does not exist
     */
    public function execute(PayRentCommand $command, DateTimeImmutable $now): RentPaymentOutcome
    {
        $existing = $this->payments->findPending();

        if ($existing !== null && ! $existing->isStaleAt($now)) {
            return new RentPaymentOutcome($existing);
        }

        if ($existing !== null) {
            $existing->expire($now);
            $this->payments->save($existing);
            $this->log->record('rent_payment.expired', ['rent_payment_id' => $existing->id->value]);
        }

        $barbershopId = $this->context->current();
        $rent = $this->rent->of($barbershopId->value, $now);

        if ($rent->installmentIds === []) {
            throw RentNotPayableException::nothingPending();
        }

        $gateway = $this->gateways->forNewCharge($command->method);
        $amount = Money::of($rent->amount);
        $payment = RentPayment::create($this->payments->nextId(), $barbershopId, new UserId($command->userId), $gateway->provider(), $command->method, $amount, $rent->installmentIds, $now);
        $request = new ChargeRequest(
            new PaymentId($payment->id->value),
            null,
            $amount,
            $command->method,
            $this->details->make($command->userId, $command->method, $command->cardToken, $command->phone, $command->identification, $command->identificationType),
            null,
            $payment->id,
        );

        return $this->charge->execute($payment, $gateway, $request, $now);
    }
}
