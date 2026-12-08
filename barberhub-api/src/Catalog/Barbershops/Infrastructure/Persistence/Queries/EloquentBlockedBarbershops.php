<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Persistence\Queries;

use Src\Catalog\Barbershops\Infrastructure\Persistence\Models\BarbershopModel;
use Src\Shared\Domain\Contracts\BlockedBarbershops;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final readonly class EloquentBlockedBarbershops implements BlockedBarbershops
{
    /** Read `blocked_at` of the barbershop with one query that returns a single value; `barbershops` has no row policy, so no context is needed. */
    public function isBlocked(BarbershopId $barbershopId): bool
    {
        return BarbershopModel::query()->whereKey($barbershopId->value)->whereNotNull('blocked_at')->exists();
    }
}
