<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Activity;

use Src\Catalog\Barbershops\Application\Contracts\CustomerActivity;
use Src\Reservations\Reservations\Application\UseCases\HasCustomerReservations;
use Src\Shared\Infrastructure\Tenancy\BarbershopProcessScope;
use Src\Vouchers\PurchasedVouchers\Application\UseCases\HasCustomerPurchasedVouchers;
use Src\Waitlist\Entries\Application\UseCases\HasCustomerLineEntries;

final readonly class ContextsCustomerActivity implements CustomerActivity
{
    /** Receive the use cases of the three contexts and the scope that opens the transaction of a barbershop. */
    public function __construct(
        private HasCustomerReservations $reservations,
        private HasCustomerPurchasedVouchers $vouchers,
        private HasCustomerLineEntries $entries,
        private BarbershopProcessScope $scope,
    ) {}

    /**
     * Ask each context inside the transaction of that barbershop, because their tables have row-level security, and stop at the first yes. The route
     * has no barbershop in its address, so the caller only passes barbershops taken from the memberships of the person.
     */
    public function exists(string $userId, string $barbershopId): bool
    {
        return $this->scope->run($barbershopId, fn (): bool => $this->reservations->execute($userId)
            || $this->vouchers->execute($userId)
            || $this->entries->execute($userId));
    }
}
