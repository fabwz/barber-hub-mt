<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\DTOs;

final readonly class OwnRent
{
    /**
     * Carry the rent as its owner sees it: the pending months, what paying them costs now in colones, all the installments (the latest due date first) and how the platform charges it (the gateway and its methods).
     *
     * @param  list<RentInstallmentSummary>  $installments
     */
    public function __construct(
        public int $pendingMonths,
        public int $pendingAmount,
        public array $installments,
        public RentChannel $channel,
    ) {}
}
