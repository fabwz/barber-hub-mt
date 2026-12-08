<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class BarbershopSummary
{
    /** Carry what a person needs to recognise one of their barbershops and whether the platform blocked it for unpaid rent (RF-58). */
    public function __construct(
        public string $id,
        public string $name,
        public string $link,
        public bool $blocked = false,
    ) {}
}
