<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\DTOs;

final readonly class PayableRent
{
    /**
     * Carry what one payment settles now: the overdue unpaid installments and their sum in colones (PL-06). Empty when there are no pending months.
     *
     * @param  list<string>  $installmentIds
     */
    public function __construct(
        public array $installmentIds,
        public int $amount,
    ) {}
}
