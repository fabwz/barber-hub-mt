<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\DTOs;

final readonly class SettledRent
{
    /** Carry what settling installments did: how many it paid now (one already paid by another payment counts for none) and whether it unblocked the barbershop. */
    public function __construct(
        public int $paid,
        public bool $unblocked,
    ) {}
}
