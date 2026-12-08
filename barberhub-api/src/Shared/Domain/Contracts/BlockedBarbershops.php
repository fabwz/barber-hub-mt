<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Contracts;

use Src\Shared\Domain\ValueObjects\BarbershopId;

interface BlockedBarbershops
{
    /**
     * Whether the barbershop is blocked for unpaid rent (`blocked_at`, RF-58). One light read of the row, with no cache so that an unblock
     * shows on the next request. A barbershop that does not exist is not blocked: the operation answers its own 404.
     */
    public function isBlocked(BarbershopId $barbershopId): bool;
}
