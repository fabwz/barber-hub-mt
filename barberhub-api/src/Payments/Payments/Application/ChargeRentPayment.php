<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application;

use DateTimeImmutable;
use Src\Payments\Payments\Application\Contracts\PaymentGateway;
use Src\Payments\Payments\Application\DTOs\ChargeRequest;
use Src\Payments\Payments\Application\DTOs\RentPaymentOutcome;
use Src\Payments\Payments\Application\Exceptions\GatewayRequestRejectedException;
use Src\Payments\Payments\Application\Exceptions\GatewayUnavailableException;
use Src\Payments\Payments\Domain\Contracts\RentPaymentRepository;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\Exceptions\ActivePaymentExistsException;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Shared\Domain\Contracts\AuditLog;
use Src\Shared\Domain\Contracts\OperationLog;
use Src\Shared\Domain\ValueObjects\AuditAction;
use Src\Shared\Domain\ValueObjects\AuditEntry;

/**
 * Saves a new rent payment and asks the provider to charge it, the way ChargeNewPayment does for a reservation. The caller holds the
 * transaction. An approval that comes with the answer to the charge settles nothing: the installments are paid and the barbershop unblocked
 * only by the verified notice of the provider (RF-59, PA-03), so the payment stays pending until it arrives.
 */
final readonly class ChargeRentPayment
{
    /** Receive the repository, the technical record and the technical log. */
    public function __construct(private RentPaymentRepository $payments, private AuditLog $audit, private OperationLog $log) {}

    /**
     * The payment is saved before the provider is asked, so its identifier is in the provider's metadata. A parallel press that won the unique
     * index returns the payment that is already there. If the provider cannot be reached before it created the charge the payment fails, and
     * if it fails after (when confirming) the payment stays pending and is never charged again by itself. If the provider does not accept the
     * data before creating the charge, the payment fails the same way and the outcome says so. A refusal applies at once: the installments
     * stay pending and the owner can try again.
     */
    public function execute(RentPayment $payment, PaymentGateway $gateway, ChargeRequest $request, DateTimeImmutable $now): RentPaymentOutcome
    {
        try {
            $this->payments->save($payment);
        } catch (ActivePaymentExistsException $exception) {
            // A parallel press won the unique index: its payment is the one.
            return new RentPaymentOutcome($this->payments->findPending() ?? throw $exception);
        }

        $this->record($payment, $now);

        try {
            $result = $gateway->charge($request);
        } catch (GatewayUnavailableException $exception) {
            return $this->afterCommunicationError($payment, $exception, $now);
        } catch (GatewayRequestRejectedException $exception) {
            $payment->fail($exception->customerReason, $now);
            $this->payments->save($payment);

            return new RentPaymentOutcome($payment, true, null, false, true);
        }

        $payment->registerCharge($result->providerPaymentId, $result->providerAmount, $now);

        match ($result->status) {
            PaymentStatus::Rejected => $payment->reject($result->failureReason, $now),
            PaymentStatus::Failed => $payment->fail($result->failureReason, $now),
            default => null,
        };
        $this->payments->save($payment);

        return new RentPaymentOutcome($payment, true, $result->nextAction);
    }

    /** The start of the payment goes to the technical record with the owner as author (SE-04) and to the technical log, with no data of the method. */
    private function record(RentPayment $payment, DateTimeImmutable $now): void
    {
        $entry = AuditEntry::of($payment->startedBy, AuditAction::RentPaymentStarted, 'rent_payment', $payment->id->value, ['status' => null, 'amount' => null], ['status' => $payment->status->value, 'amount' => $payment->amount->colones], $now);

        if ($entry !== null) {
            $this->audit->record($entry);
        }

        $this->log->record('rent_payment.created', [
            'rent_payment_id' => $payment->id->value,
            'gateway' => $payment->provider->value,
            'method' => $payment->method->value,
            'amount' => $payment->amount->colones,
            'installments' => count($payment->installmentIds),
        ]);
    }

    /** Fail the payment when the provider never created the charge; keep it pending, with the charge, when it did. */
    private function afterCommunicationError(RentPayment $payment, GatewayUnavailableException $exception, DateTimeImmutable $now): RentPaymentOutcome
    {
        if ($exception->created === null) {
            $payment->fail('gateway_unavailable', $now);
        } else {
            $payment->registerCharge($exception->created->providerPaymentId, $exception->created->providerAmount, $now);
        }

        $this->payments->save($payment);

        return new RentPaymentOutcome($payment, true, null, true);
    }
}
