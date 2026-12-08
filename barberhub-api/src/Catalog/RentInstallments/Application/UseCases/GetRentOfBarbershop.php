<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\RentInstallments\Application\Contracts\PlatformRentReader;
use Src\Catalog\RentInstallments\Application\DTOs\BarbershopRent;
use Src\Catalog\RentInstallments\Application\DTOs\RentInstallmentSummary;
use Src\Catalog\RentInstallments\Domain\Entities\RentInstallment;
use Src\Catalog\RentInstallments\Domain\Services\PendingRentMonths;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final readonly class GetRentOfBarbershop
{
    /** Receive the port that reads the rent across barbershops. */
    public function __construct(private PlatformRentReader $rent) {}

    /** The installments of a barbershop and its pending months at this instant (RF-56, PL-05); it needs no barbershop in context. */
    public function execute(string $barbershopId, DateTimeImmutable $now): BarbershopRent
    {
        $installments = $this->rent->allOf(new BarbershopId($barbershopId));

        return new BarbershopRent(
            PendingRentMonths::among($installments, $now),
            array_map(static fn (RentInstallment $installment): RentInstallmentSummary => new RentInstallmentSummary(
                $installment->dueOn->format('Y-m-d'),
                $installment->amount->colones,
                $installment->status->value,
            ), $installments),
        );
    }
}
