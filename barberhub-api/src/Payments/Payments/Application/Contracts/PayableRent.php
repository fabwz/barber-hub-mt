<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\Contracts;

use DateTimeImmutable;
use Src\Payments\Payments\Application\DTOs\RentToPay;

/** What there is to pay of the rent of the current barbershop, asked to the module that owns the installments. */
interface PayableRent
{
    /** The overdue unpaid installments of the barbershop and their sum at this instant; empty when there are no pending months (PL-05, PL-06). */
    public function of(string $barbershopId, DateTimeImmutable $now): RentToPay;
}
