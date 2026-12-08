<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Rent;

use DateTimeImmutable;
use Src\Catalog\RentInstallments\Application\UseCases\SettleRentInstallments;
use Src\Payments\Payments\Application\Contracts\RentSettlement;
use Src\Payments\Payments\Application\DTOs\RentSettled;

/** Hands the payment of the installments and the unblock to the installments module, inside the transaction that is open. */
final readonly class RentInstallmentsRentSettlement implements RentSettlement
{
    /** Receive the use case of the installments module that pays them and unblocks. */
    public function __construct(private SettleRentInstallments $settle) {}

    public function settle(string $barbershopId, array $installmentIds, DateTimeImmutable $now): RentSettled
    {
        $settled = $this->settle->execute($barbershopId, $installmentIds, $now);

        return new RentSettled($settled->paid, $settled->unblocked);
    }
}
