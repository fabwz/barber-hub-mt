<?php

declare(strict_types=1);

namespace Tests\Support\Shared;

use Src\Shared\Domain\Contracts\BlockedBarbershops;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final class InMemoryBlockedBarbershops implements BlockedBarbershops
{
    /** @var array<string, true> */
    private array $blocked = [];

    private int $reads = 0;

    /** Block a barbershop. */
    public function block(string $barbershopId): void
    {
        $this->blocked[$barbershopId] = true;
    }

    /** Whether the barbershop was blocked. */
    public function isBlocked(BarbershopId $barbershopId): bool
    {
        $this->reads++;

        return isset($this->blocked[$barbershopId->value]);
    }

    /** How many times the state was read. */
    public function reads(): int
    {
        return $this->reads;
    }
}
