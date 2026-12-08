<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use Src\Catalog\Barbershops\Application\Contracts\CustomerActivity;

final class InMemoryCustomerActivity implements CustomerActivity
{
    /** @var list<array{string, string}> */
    public array $asked = [];

    /** @param list<string> $withActivity Barbershops where the person has something. */
    public function __construct(private readonly array $withActivity = []) {}

    /** Answer whether the barbershop is one of those with activity, remembering each lookup. */
    public function exists(string $userId, string $barbershopId): bool
    {
        $this->asked[] = [$userId, $barbershopId];

        return in_array($barbershopId, $this->withActivity, true);
    }
}
