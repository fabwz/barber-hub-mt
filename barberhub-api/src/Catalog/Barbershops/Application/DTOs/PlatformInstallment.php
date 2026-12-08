<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class PlatformInstallment
{
    /** Carry one installment of rent: its due day (`Y-m-d`), its amount in colones and whether it is `pending` or `paid`. */
    public function __construct(
        public string $dueOn,
        public int $amount,
        public string $status,
    ) {}
}
