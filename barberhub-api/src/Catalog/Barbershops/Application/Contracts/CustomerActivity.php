<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\Contracts;

interface CustomerActivity
{
    /**
     * Whether the person, as a customer, has reservations, vouchers or rows of the line in the barbershop where they already hold a role (PL-09).
     * The caller only passes barbershops taken from the memberships of the person.
     */
    public function exists(string $userId, string $barbershopId): bool;
}
