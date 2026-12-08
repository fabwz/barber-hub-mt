<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\DTOs;

final readonly class RentToPay
{
    /**
     * What one payment of the rent settles now: the overdue unpaid installments of the barbershop and their sum in colones (PL-06).
     *
     * @param  list<string>  $installmentIds
     */
    public function __construct(public array $installmentIds, public int $amount) {}
}
