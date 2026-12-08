<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog\RentInstallments\Application;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Src\Shared\Domain\ValueObjects\AuditAction;
use Src\Shared\Domain\ValueObjects\AuditEntry;
use Tests\Support\Catalog\InMemoryRentBlocking;

/** What a payment of the rent settles and the unblock that comes with it (RF-59, PL-05, PL-06, PL-11, PL-12), with the ports in memory. */
final class SettleRentInstallmentsTest extends TestCase
{
    private const string PURA_NAVAJA = '0192f0c4-7b1e-7c3a-9f1d-2b6a4e8c0d01';

    private const string FADE_LAB = '0192f0c4-7b1e-7c3a-9f1d-2b6a4e8c0d02';

    /** The payment covers the overdue unpaid installments and their sum; the one that falls due later is left out (PL-05, PL-06). */
    public function test_the_payable_rent_is_the_overdue_installments_and_their_sum(): void
    {
        $rent = (new InMemoryRentBlocking)->withInstallments(self::PURA_NAVAJA, ['2029-12-10', '2030-01-10', '2030-02-10', '2030-03-10']);

        $payable = $rent->payable()->execute(self::PURA_NAVAJA, new DateTimeImmutable('2030-03-01 08:00:00-06:00'));

        $this->assertCount(3, $payable->installmentIds);
        $this->assertSame(75000, $payable->amount);
    }

    /** Nothing overdue, nothing to pay. */
    public function test_nothing_overdue_is_nothing_to_pay(): void
    {
        $rent = (new InMemoryRentBlocking)->withInstallments(self::PURA_NAVAJA, ['2030-03-10']);

        $payable = $rent->payable()->execute(self::PURA_NAVAJA, new DateTimeImmutable('2030-03-01 08:00:00-06:00'));

        $this->assertSame([], $payable->installmentIds);
        $this->assertSame(0, $payable->amount);
    }

    /** Settling the three installments leaves 0 pending, unblocks the barbershop and leaves the entry of the system (PL-11, PL-12). */
    public function test_settling_all_of_them_unblocks_the_barbershop(): void
    {
        $now = new DateTimeImmutable('2030-03-01 08:00:00-06:00');
        $rent = (new InMemoryRentBlocking)->withInstallments(self::PURA_NAVAJA, ['2029-12-10', '2030-01-10', '2030-02-10']);
        $rent->blocker()->execute(self::PURA_NAVAJA, $now);
        $this->assertTrue($rent->isBlocked(self::PURA_NAVAJA));
        $ids = $rent->payable()->execute(self::PURA_NAVAJA, $now)->installmentIds;

        $this->assertTrue($rent->settler()->execute(self::PURA_NAVAJA, $ids, $now)->unblocked);

        $this->assertFalse($rent->isBlocked(self::PURA_NAVAJA));
        $this->assertSame([], $rent->payable()->execute(self::PURA_NAVAJA, $now)->installmentIds);
        $this->assertSame([AuditAction::BarbershopBlocked, AuditAction::BarbershopUnblocked], array_map(fn (AuditEntry $entry): AuditAction => $entry->action, $rent->audit->entries()));
        $this->assertNull($rent->audit->entries()[1]->actor);
    }

    /** A month that is still owed after the settled ones keeps the block: the unblock counts again and never takes the word of its caller. */
    public function test_a_month_still_owed_keeps_the_block(): void
    {
        $now = new DateTimeImmutable('2030-03-01 08:00:00-06:00');
        $rent = (new InMemoryRentBlocking)->withInstallments(self::PURA_NAVAJA, ['2029-12-10', '2030-01-10', '2030-02-10']);
        $rent->blocker()->execute(self::PURA_NAVAJA, $now);
        $ids = $rent->idsOf(self::PURA_NAVAJA);

        $this->assertFalse($rent->settler()->execute(self::PURA_NAVAJA, [$ids[0], $ids[1]], $now)->unblocked);

        $this->assertTrue($rent->isBlocked(self::PURA_NAVAJA));
        $this->assertCount(1, $rent->payable()->execute(self::PURA_NAVAJA, $now)->installmentIds);
    }

    /** Settling twice changes nothing: the second time pays nothing and does not unblock again (PA-05). */
    public function test_settling_twice_changes_nothing(): void
    {
        $now = new DateTimeImmutable('2030-03-01 08:00:00-06:00');
        $rent = (new InMemoryRentBlocking)->withInstallments(self::PURA_NAVAJA, ['2030-01-10']);
        $rent->blocker()->execute(self::PURA_NAVAJA, $now);
        $ids = $rent->idsOf(self::PURA_NAVAJA);

        $first = $rent->settler()->execute(self::PURA_NAVAJA, $ids, $now);
        $second = $rent->settler()->execute(self::PURA_NAVAJA, $ids, $now);

        $this->assertSame([1, true], [$first->paid, $first->unblocked]);
        $this->assertSame([0, false], [$second->paid, $second->unblocked]);

        $this->assertCount(2, $rent->audit->entries());
    }

    /** The installments of another barbershop are never paid by this barbershop's payment. */
    public function test_it_never_pays_the_installments_of_another_barbershop(): void
    {
        $now = new DateTimeImmutable('2030-03-01 08:00:00-06:00');
        $rent = (new InMemoryRentBlocking)->withInstallments(self::PURA_NAVAJA, ['2030-01-10'])->withInstallments(self::FADE_LAB, ['2030-01-10']);
        $foreign = $rent->idsOf(self::FADE_LAB);

        $rent->settler()->execute(self::PURA_NAVAJA, $foreign, $now);

        $this->assertCount(1, $rent->payable()->execute(self::FADE_LAB, $now)->installmentIds);
        $this->assertCount(1, $rent->payable()->execute(self::PURA_NAVAJA, $now)->installmentIds);
    }
}
