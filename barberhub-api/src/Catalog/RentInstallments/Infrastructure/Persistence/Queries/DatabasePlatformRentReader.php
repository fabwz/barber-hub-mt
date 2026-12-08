<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Src\Catalog\RentInstallments\Application\Contracts\PlatformRentReader;
use Src\Catalog\RentInstallments\Domain\Entities\RentInstallment;
use Src\Catalog\RentInstallments\Domain\Services\RentCalendar;
use Src\Catalog\RentInstallments\Domain\ValueObjects\InstallmentStatus;
use Src\Catalog\RentInstallments\Domain\ValueObjects\RentInstallmentId;
use Src\Shared\Domain\ValueObjects\BarbershopId;
use Src\Shared\Domain\ValueObjects\Money;
use stdClass;

/**
 * Reads the installments through `list_rent_installments_for_platform`, a read-only `SECURITY DEFINER` function: `rent_installments` keeps
 * its forced row policy and the application role still cannot read it directly. One call answers every barbershop, with no loop here.
 */
final readonly class DatabasePlatformRentReader implements PlatformRentReader
{
    /** One call for all the barbershops. */
    public function unpaidOfAll(): array
    {
        $installments = [];

        foreach (DB::select('select * from list_rent_installments_for_platform(null, true)') as $row) {
            $installments[(string) $row->barbershop_id][] = $this->installment($row);
        }

        return $installments;
    }

    /** One call for one barbershop, the latest due date first. */
    public function allOf(BarbershopId $barbershopId): array
    {
        $rows = DB::select('select * from list_rent_installments_for_platform(?, false)', [$barbershopId->value]);

        return array_values(array_reverse(array_map($this->installment(...), $rows)));
    }

    /** Rebuild an installment from a row of the function. */
    private function installment(stdClass $row): RentInstallment
    {
        return RentInstallment::reconstitute(
            new RentInstallmentId((string) $row->id),
            new BarbershopId((string) $row->barbershop_id),
            Money::of((int) $row->amount),
            new DateTimeImmutable((string) $row->due_on, new DateTimeZone(RentCalendar::ZONE)),
            InstallmentStatus::from((string) $row->status),
        );
    }
}
