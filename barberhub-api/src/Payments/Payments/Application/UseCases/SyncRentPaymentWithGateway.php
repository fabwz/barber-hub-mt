<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use DateTimeImmutable;
use Src\Payments\Payments\Application\Contracts\RentSettlement;
use Src\Payments\Payments\Application\DTOs\RentSettled;
use Src\Payments\Payments\Application\Exceptions\GatewayRequestRejectedException;
use Src\Payments\Payments\Application\Exceptions\GatewayUnavailableException;
use Src\Payments\Payments\Application\Exceptions\PaymentRequestRejectedException;
use Src\Payments\Payments\Application\Exceptions\PaymentServiceUnavailableException;
use Src\Payments\Payments\Application\RentGatewayResolver;
use Src\Payments\Payments\Domain\Contracts\RentPaymentRepository;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\ValueObjects\PaymentId;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;
use Src\Shared\Domain\Contracts\AuditLog;
use Src\Shared\Domain\Contracts\OperationLog;
use Src\Shared\Domain\ValueObjects\AuditAction;
use Src\Shared\Domain\ValueObjects\AuditEntry;

/**
 * Brings a rent payment to the state its provider reports: it locks the payment, asks the provider while it is still pending and settles it.
 * Only a verified notice calls it (RF-59, PA-03). An expired payment is asked too: if the provider says it was approved after all, the money
 * was charged, so it settles the installments that are still pending; one that the provider did not approve changes nothing. An approval saves the payment, pays exactly the installments it was created for and unblocks the
 * barbershop in the same transaction (PL-11); a refusal or a failure leaves the installments pending so the owner can try again. The caller holds
 * the transaction and the barbershop in context.
 */
final readonly class SyncRentPaymentWithGateway
{
    /** Receive the repository, the gateway resolver, the settlement of the installments, the technical record and the technical log. */
    public function __construct(
        private RentPaymentRepository $payments,
        private RentGatewayResolver $gateways,
        private RentSettlement $settlement,
        private AuditLog $audit,
        private OperationLog $log,
    ) {}

    /**
     * The payment as it stands after asking the provider. A payment that is not pending, or that never reached the provider, is returned as it is
     * and the provider is not asked.
     *
     * @throws PaymentServiceUnavailableException when the provider cannot be asked
     * @throws PaymentRequestRejectedException when the provider does not accept the question
     */
    public function execute(RentPaymentId $id, DateTimeImmutable $now): ?RentPayment
    {
        $payment = $this->payments->findForUpdate($id);

        if ($payment === null || ! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Expired], true) || $payment->providerPaymentId === null) {
            return $payment;
        }

        $expired = $payment->status === PaymentStatus::Expired;

        try {
            $state = $this->gateways->forPayment($payment)->status($payment->providerPaymentId, new PaymentId($payment->id->value));
        } catch (GatewayUnavailableException) {
            throw PaymentServiceUnavailableException::create();
        } catch (GatewayRequestRejectedException) {
            throw PaymentRequestRejectedException::create();
        }

        match (true) {
            $state->status === PaymentStatus::Approved => $this->approve($payment, $now, $state->captureId),
            $expired => null,
            $state->status === PaymentStatus::Rejected => $payment->reject($state->failureReason, $now),
            $state->status === PaymentStatus::Failed => $payment->fail($state->failureReason, $now),
            default => null,
        };

        $this->payments->save($payment);

        return $payment;
    }

    /** Approve the payment, pay its installments, unblock the barbershop and leave the trace of it, the system being the author (SE-04, PL-12). */
    private function approve(RentPayment $payment, DateTimeImmutable $now, ?string $captureId): void
    {
        $before = $payment->status;
        $payment->approve($now, $captureId);
        $this->payments->save($payment);

        $settled = $this->settlement->settle($payment->barbershopId->value, $payment->installmentIds, $now);
        $this->recordOverlap($payment, $before, $settled, $now);

        $entry = AuditEntry::bySystem(AuditAction::RentPaymentSettled, 'rent_payment', $payment->id->value, ['status' => $before->value, 'amount' => null], ['status' => $payment->status->value, 'amount' => $payment->amount->colones], $now);

        if ($entry !== null) {
            $this->audit->record($entry);
        }

        $this->log->record('rent_payment.settled', [
            'rent_payment_id' => $payment->id->value,
            'amount' => $payment->amount->colones,
            'installments' => count($payment->installmentIds),
            'paid_now' => $settled->paid,
            'unblocked' => $settled->unblocked,
            'was_expired' => $before === PaymentStatus::Expired,
        ]);
    }

    /**
     * An approved payment whose installments another payment had already paid (the owner paid again after this one expired, and then this one
     * arrived) settles only what was still pending and never pays one twice. The money it charged is not applied to anything, so the case goes
     * to the technical record for somebody to give it back.
     */
    private function recordOverlap(RentPayment $payment, PaymentStatus $before, RentSettled $settled, DateTimeImmutable $now): void
    {
        $expected = count($payment->installmentIds);

        if ($settled->paid >= $expected) {
            return;
        }

        $entry = AuditEntry::bySystem(AuditAction::RentPaymentOverlapped, 'rent_payment', $payment->id->value, ['status' => $before->value, 'installments_expected' => null, 'installments_paid_now' => null], ['status' => $payment->status->value, 'installments_expected' => $expected, 'installments_paid_now' => $settled->paid], $now);

        if ($entry !== null) {
            $this->audit->record($entry);
        }

        $this->log->record('rent_payment.overlapped', ['rent_payment_id' => $payment->id->value, 'expected' => $expected, 'paid_now' => $settled->paid]);
    }
}
