<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\UseCases;

use DateTimeImmutable;
use Src\Payments\Payments\Application\Contracts\BarbershopScope;
use Src\Payments\Payments\Application\Contracts\ProcessedNotices;
use Src\Payments\Payments\Application\Contracts\RentPaymentLocator;
use Src\Payments\Payments\Application\DTOs\GatewayNotice;
use Src\Payments\Payments\Application\DTOs\NoticeResult;
use Src\Payments\Payments\Application\Exceptions\PaymentRequestRejectedException;
use Src\Payments\Payments\Application\Exceptions\PaymentServiceUnavailableException;
use Src\Payments\Payments\Domain\Contracts\RentPaymentRepository;
use Src\Payments\Payments\Domain\ValueObjects\RentPaymentId;

final readonly class ProcessRentGatewayNotice
{
    /** Receive the locator of rent payments, the barbershop scope, the record of applied notices, the rent payments and the synchronization with the provider. */
    public function __construct(
        private RentPaymentLocator $locator,
        private BarbershopScope $scope,
        private ProcessedNotices $notices,
        private RentPaymentRepository $payments,
        private SyncRentPaymentWithGateway $sync,
    ) {}

    /**
     * Apply a verified notice about the payment of the rent once (RF-59, RF-22, PA-03, PA-05), the same way ProcessGatewayNotice does for a
     * reservation: it finds the rent payment by the reference of the provider, fixes its barbershop, locks the payment, records the event and asks the
     * provider for the real state. An approval pays the installments and unblocks the barbershop in that same transaction, so a notice that arrives
     * twice, at once or out of order leaves one settlement; one that fails halfway is not recorded and can be sent again. A reference that is not
     * a rent payment of ours changes nothing.
     *
     * @throws PaymentServiceUnavailableException when the provider cannot be asked; nothing is recorded
     * @throws PaymentRequestRejectedException when the provider does not accept the question; nothing is recorded
     */
    public function execute(GatewayNotice $notice, string $reference, DateTimeImmutable $now): NoticeResult
    {
        $location = $this->locator->locate($notice->provider, $reference);

        if ($location === null) {
            return new NoticeResult($notice->provider, $notice->eventId, NoticeResult::UNKNOWN_PAYMENT);
        }

        $outcome = $this->scope->run($location->barbershopId, function () use ($notice, $location, $now): string {
            // The payment is locked before the event is recorded, so two notices of the same payment run in turn.
            $paymentId = new RentPaymentId($location->paymentId);

            if ($this->payments->findForUpdate($paymentId) === null) {
                return NoticeResult::UNKNOWN_PAYMENT;
            }

            if (! $this->notices->register($notice, $location->paymentId, $now)) {
                return NoticeResult::DUPLICATE;
            }

            $this->sync->execute($paymentId, $now);

            return NoticeResult::APPLIED;
        });

        return new NoticeResult($notice->provider, $notice->eventId, $outcome);
    }
}
