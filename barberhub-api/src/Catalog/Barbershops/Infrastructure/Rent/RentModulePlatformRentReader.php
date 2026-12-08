<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Rent;

use DateTimeImmutable;
use Src\Catalog\Barbershops\Application\Contracts\PlatformRentReader;
use Src\Catalog\Barbershops\Application\DTOs\PlatformInstallment;
use Src\Catalog\Barbershops\Application\DTOs\PlatformRent;
use Src\Catalog\RentInstallments\Application\DTOs\RentInstallmentSummary;
use Src\Catalog\RentInstallments\Application\UseCases\CountPendingRentMonthsOfAllBarbershops;
use Src\Catalog\RentInstallments\Application\UseCases\GetRentOfBarbershop;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final readonly class RentModulePlatformRentReader implements PlatformRentReader
{
    /** Receive the use cases of the rent module that read across barbershops. */
    public function __construct(
        private CountPendingRentMonthsOfAllBarbershops $countPending,
        private GetRentOfBarbershop $getRent,
    ) {}

    /** The pending months of every barbershop that owes any, counted by the rent module. */
    public function pendingMonthsOfAll(DateTimeImmutable $now): array
    {
        return $this->countPending->execute($now);
    }

    /** The installments and the pending months of one barbershop, as the rent module reports them. */
    public function of(BarbershopId $barbershopId, DateTimeImmutable $now): PlatformRent
    {
        $rent = $this->getRent->execute($barbershopId->value, $now);

        return new PlatformRent(
            $rent->pendingMonths,
            array_map(static fn (RentInstallmentSummary $installment): PlatformInstallment => new PlatformInstallment(
                $installment->dueOn,
                $installment->amount,
                $installment->status,
            ), $rent->installments),
        );
    }
}
