<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\DTOs;

final readonly class BarbershopRent
{
    /**
     * Carry the rent of one barbershop: its pending months and all its installments, the latest due date first.
     *
     * @param  list<RentInstallmentSummary>  $installments
     */
    public function __construct(
        public int $pendingMonths,
        public array $installments,
    ) {}
}
