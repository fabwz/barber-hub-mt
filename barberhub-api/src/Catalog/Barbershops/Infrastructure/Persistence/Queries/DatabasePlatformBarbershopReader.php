<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Persistence\Queries;

use Illuminate\Support\Facades\DB;
use Src\Catalog\Barbershops\Application\Contracts\PlatformBarbershopReader;
use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershop;
use Src\Catalog\Barbershops\Application\DTOs\PlatformOwner;
use Src\Catalog\Barbershops\Domain\ValueObjects\BarbershopStatus;
use Src\Shared\Domain\ValueObjects\BarbershopId;
use stdClass;

/**
 * Reads the barbershops and their owners through `list_barbershops_for_platform`, a read-only `SECURITY DEFINER` function that answers
 * only what PL-03 allows: name, city, link and whether the barbershop is blocked, and name, email and phone of its owner. The phone of the
 * barbershop is not in its answer. One call, with the filters inside it; the search text goes as a binding.
 */
final readonly class DatabasePlatformBarbershopReader implements PlatformBarbershopReader
{
    /** Every barbershop that passes the filters, by name. */
    public function list(?BarbershopStatus $status, ?string $search): array
    {
        return $this->read(null, $status, $search);
    }

    /** One barbershop, or null. */
    public function find(BarbershopId $id): ?PlatformBarbershop
    {
        return $this->read($id, null, null)[0] ?? null;
    }

    /**
     * Call the function and build the barbershops of its rows.
     *
     * @return list<PlatformBarbershop>
     */
    private function read(?BarbershopId $id, ?BarbershopStatus $status, ?string $search): array
    {
        $rows = DB::select('select * from list_barbershops_for_platform(?, ?, ?)', [$id?->value, $status?->value, $search]);

        return array_values(array_map(static fn (stdClass $row): PlatformBarbershop => new PlatformBarbershop(
            (string) $row->id,
            (string) $row->name,
            (string) $row->city,
            (string) $row->public_link,
            $row->blocked ? BarbershopStatus::Blocked : BarbershopStatus::Active,
            $row->owner_email === null ? null : new PlatformOwner((string) $row->owner_name, (string) $row->owner_email, $row->owner_phone === null ? null : (string) $row->owner_phone),
        ), $rows));
    }
}
