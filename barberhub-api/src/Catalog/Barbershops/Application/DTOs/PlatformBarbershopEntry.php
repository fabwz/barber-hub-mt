<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class PlatformBarbershopEntry
{
    /** Carry a barbershop of the list of the operator with its pending months of rent. */
    public function __construct(
        public PlatformBarbershop $barbershop,
        public int $pendingMonths,
    ) {}
}
