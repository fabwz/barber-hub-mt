<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\Contracts;

use DateTimeImmutable;
use Src\Payments\Payments\Application\DTOs\RentSettled;

/** Pays the installments of an approved rent payment and unblocks the barbershop, asked to the module that owns them. */
interface RentSettlement
{
    /**
     * Mark the installments as paid and unblock the barbershop when no pending months are left (PL-11), in the transaction that is open, so
     * the payment, the installments and the unblock stand or fall together. It takes the lock the daily block takes. It says how many it paid now, since one that another payment already paid is not touched, and whether it unblocked.
     *
     * @param  list<string>  $installmentIds
     */
    public function settle(string $barbershopId, array $installmentIds, DateTimeImmutable $now): RentSettled;
}
