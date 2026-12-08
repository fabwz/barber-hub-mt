<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class PlatformBarbershopDetail
{
    /** Carry a barbershop for the operator with its pending months and its installments of rent. */
    public function __construct(
        public PlatformBarbershop $barbershop,
        public PlatformRent $rent,
    ) {}
}
