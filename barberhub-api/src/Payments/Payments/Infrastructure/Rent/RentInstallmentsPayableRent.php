<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Rent;

use DateTimeImmutable;
use Src\Catalog\RentInstallments\Application\UseCases\GetPayableRent;
use Src\Payments\Payments\Application\Contracts\PayableRent;
use Src\Payments\Payments\Application\DTOs\RentToPay;

/** Asks the installments module what there is to pay of the rent; the installments belong to it, not to Payments. */
final readonly class RentInstallmentsPayableRent implements PayableRent
{
    /** Receive the query use case of the installments module. */
    public function __construct(private GetPayableRent $payableRent) {}

    public function of(string $barbershopId, DateTimeImmutable $now): RentToPay
    {
        $rent = $this->payableRent->execute($barbershopId, $now);

        return new RentToPay($rent->installmentIds, $rent->amount);
    }
}
