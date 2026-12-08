<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\RentInstallments\Application\DTOs\PayableRent;
use Src\Catalog\RentInstallments\Domain\Contracts\RentInstallmentRepository;
use Src\Catalog\RentInstallments\Domain\Entities\RentInstallment;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final readonly class GetPayableRent
{
    /** Receive the installments port. */
    public function __construct(private RentInstallmentRepository $installments) {}

    /**
     * What a payment of the rent settles at this instant: the overdue unpaid installments of the barbershop, which are its pending months, and
     * their sum (PL-06). An installment that falls due later is left out: it is not a pending month yet (PL-05). The caller must have fixed
     * the barbershop in context, because the installments are read under the row security of the table.
     */
    public function execute(string $barbershopId, DateTimeImmutable $now): PayableRent
    {
        $overdue = array_values(array_filter(
            $this->installments->unpaidOf(new BarbershopId($barbershopId)),
            static fn (RentInstallment $installment): bool => $installment->isOverdueAt($now),
        ));

        return new PayableRent(
            array_map(static fn (RentInstallment $installment): string => $installment->id->value, $overdue),
            array_sum(array_map(static fn (RentInstallment $installment): int => $installment->amount->colones, $overdue)),
        );
    }
}
