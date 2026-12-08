<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\DTOs;

final readonly class RentInstallmentSummary
{
    /** Carry one installment as the operator sees it: its due day (`Y-m-d`), its amount in colones and whether it is `pending` or `paid`. */
    public function __construct(
        public string $dueOn,
        public int $amount,
        public string $status,
    ) {}
}
