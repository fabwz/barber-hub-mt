<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\Contracts;

use DateTimeImmutable;
use Src\Catalog\Barbershops\Application\DTOs\PlatformRent;
use Src\Shared\Domain\ValueObjects\BarbershopId;

/** The rent of the barbershops, kept by the `RentInstallments` module, as the platform operator reads it (RF-56, PL-05). */
interface PlatformRentReader
{
    /**
     * The pending months of every barbershop that owes any at this instant, by identifier of the barbershop; the others are not in it.
     *
     * @return array<string, int>
     */
    public function pendingMonthsOfAll(DateTimeImmutable $now): array;

    /** The installments and the pending months of one barbershop at this instant. */
    public function of(BarbershopId $barbershopId, DateTimeImmutable $now): PlatformRent;
}
