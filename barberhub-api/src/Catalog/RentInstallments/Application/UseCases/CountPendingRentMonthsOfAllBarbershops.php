<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\RentInstallments\Application\Contracts\PlatformRentReader;
use Src\Catalog\RentInstallments\Domain\Services\PendingRentMonths;

final readonly class CountPendingRentMonthsOfAllBarbershops
{
    /** Receive the port that reads the unpaid installments of every barbershop. */
    public function __construct(private PlatformRentReader $rent) {}

    /**
     * The pending months of every barbershop that owes any at this instant, by identifier of the barbershop (PL-05, HO-03). It applies the
     * same rule as `CountPendingRentMonths`, `PendingRentMonths`, to what one read across barbershops returns; a barbershop that is
     * not in the answer has none. It needs no barbershop in context.
     *
     * @return array<string, int>
     */
    public function execute(DateTimeImmutable $now): array
    {
        $pending = [];

        foreach ($this->rent->unpaidOfAll() as $barbershopId => $installments) {
            $pending[$barbershopId] = PendingRentMonths::among($installments, $now);
        }

        return $pending;
    }
}
