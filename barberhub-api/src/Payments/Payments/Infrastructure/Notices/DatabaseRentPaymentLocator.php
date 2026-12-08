<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Notices;

use Illuminate\Support\Facades\DB;
use Src\Payments\Payments\Application\Contracts\RentPaymentLocator;
use Src\Payments\Payments\Application\DTOs\PaymentLocation;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;

/**
 * Finds the rent payment of a notice through the function `locate_rent_payment_of_notice` of the database, which does for the rent payments what
 * `locate_payment_of_notice` does for the payments of reservations: read-only, fixed search_path, answering just the two identifiers, with the
 * application role keeping its policies (docs/database.md).
 */
final readonly class DatabaseRentPaymentLocator implements RentPaymentLocator
{
    public function locate(PaymentProvider $provider, string $reference): ?PaymentLocation
    {
        // Inside a transaction, so the barbershop the function sets while it looks never outlives the call.
        /** @var object{barbershop_id: string, rent_payment_id: string}|null $row */
        $row = DB::transaction(fn (): ?object => DB::selectOne('select barbershop_id, rent_payment_id from locate_rent_payment_of_notice(?, ?)', [$provider->value, $reference]));

        return $row === null ? null : new PaymentLocation($row->barbershop_id, $row->rent_payment_id);
    }
}
