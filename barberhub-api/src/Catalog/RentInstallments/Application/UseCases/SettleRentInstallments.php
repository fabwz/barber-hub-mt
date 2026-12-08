<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\RentInstallments\Application\Contracts\BarbershopBlockState;
use Src\Catalog\RentInstallments\Application\DTOs\SettledRent;
use Src\Catalog\RentInstallments\Domain\Contracts\RentInstallmentRepository;
use Src\Catalog\RentInstallments\Domain\ValueObjects\RentInstallmentId;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final readonly class SettleRentInstallments
{
    /** Receive the installments port, the lock state and the use case that unblocks. */
    public function __construct(
        private RentInstallmentRepository $installments,
        private BarbershopBlockState $state,
        private UnblockBarbershopWithoutPendingRent $unblock,
    ) {}

    /**
     * Mark the installments of an approved rent payment as paid and unblock the barbershop when no pending months are left, and say how many it
     * paid and whether it unblocked; one that another payment already paid counts for none and is not touched (RF-59, PL-06, PL-11). It takes the lock of the barbershop first, the same one the daily block takes, so the payment and
     * the block take turns; and it runs in the transaction of its caller, which holds the payment too, so if anything fails the installments, the
     * payment and the unblock are all undone together. Settling the same installments again changes nothing.
     *
     * @param  list<string>  $installmentIds
     */
    public function execute(string $barbershopId, array $installmentIds, DateTimeImmutable $now): SettledRent
    {
        $this->state->lock($barbershopId);

        $paid = $this->installments->markPaid(
            new BarbershopId($barbershopId),
            array_map(static fn (string $id): RentInstallmentId => new RentInstallmentId($id), $installmentIds),
            $now,
        );

        return new SettledRent($paid, $this->unblock->execute($barbershopId, $now));
    }
}
