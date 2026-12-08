<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\Contracts;

use Src\Catalog\RentInstallments\Domain\Entities\RentInstallment;
use Src\Shared\Domain\ValueObjects\BarbershopId;

/**
 * The rent of the barbershops as the platform operator reads it (RF-56, PL-03): across barbershops and with no barbershop in context, which
 * the row policy of `rent_installments` does not allow the application role to do directly. Each reading is one call to a read-only
 * function of the database that answers only the amount, the due date and the status of the installments.
 */
interface PlatformRentReader
{
    /**
     * The unpaid installments of every barbershop that has any, by identifier of the barbershop.
     *
     * @return array<string, list<RentInstallment>>
     */
    public function unpaidOfAll(): array;

    /**
     * Every installment of one barbershop, the latest due date first.
     *
     * @return list<RentInstallment>
     */
    public function allOf(BarbershopId $barbershopId): array;
}
