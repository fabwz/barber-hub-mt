<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class PlatformRent
{
    /**
     * Carry the rent of one barbershop: its pending months and its installments, the latest due date first.
     *
     * @param  list<PlatformInstallment>  $installments
     */
    public function __construct(
        public int $pendingMonths,
        public array $installments,
    ) {}
}
