<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Rent;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Payments\Payments\Application\DTOs\NoticeResult;
use Src\Shared\Infrastructure\Tenancy\BarbershopTransaction;
use Tests\Support\Concurrency\Race;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\TestCase;

/**
 * The notice that pays the rent against the daily task that blocks for unpaid rent, on the same barbershop at the same instant (RF-58, RF-59,
 * PL-07, PL-11, #296). Each contender is a PHP process with its own connection that runs the real use case, and the rows are committed for real,
 * so what makes them consistent is the lock of the row of the barbershop that both take first. Whichever goes first, the outcome is the same:
 * every installment paid, the barbershop not blocked, one settlement, and each block matched by an unblock in the technical record. Never a
 * paid rent with the barbershop blocked, and never a barbershop unblocked that still owes a month.
 */
final class RentPaymentVersusBlockRaceTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string NOW = '2030-03-01T08:01:00-06:00';

    private const string REFERENCE = 'pi_rent_race_1';

    private string $barbershop;

    private string $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clean();
    }

    /** Remove what the processes committed, even when the test failed. */
    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    /** The test commits its rows, so it does not open the transaction that rolls them back. */
    public function beginDatabaseTransaction(): void {}

    /** The barbershop is not blocked yet when they meet: the block may win and the payment unblocks right after, or the payment wins and the block finds nothing owed. */
    public function test_the_notice_and_the_daily_block_end_consistent_on_a_barbershop_not_blocked_yet(): void
    {
        foreach (range(1, 4) as $round) {
            $this->seedRent(blocked: false);

            $outcomes = $this->race(notices: 3, blocks: 3);

            $this->assertSettledAndConsistent($outcomes, "round {$round}");
        }
    }

    /** The barbershop is already blocked: the block does nothing and the notices unblock it once. */
    public function test_the_notice_and_the_daily_block_end_consistent_on_a_blocked_barbershop(): void
    {
        foreach (range(1, 3) as $round) {
            $this->seedRent(blocked: true);

            $outcomes = $this->race(notices: 3, blocks: 3);

            $this->assertSettledAndConsistent($outcomes, "round {$round}");
            $this->app->make(BarbershopTransaction::class)->run($this->barbershop, function () use ($round): void {
                $this->assertSame(1, DB::table('audit_log')->where('action', 'barbershop.unblocked')->count(), "round {$round}");
                $this->assertSame(0, DB::table('audit_log')->where('action', 'barbershop.blocked')->count(), "round {$round}");
            });
        }
    }

    /** The same event delivered at once many times next to the block: still one settlement. */
    public function test_the_same_event_at_once_next_to_the_block_settles_once(): void
    {
        $this->seedRent(blocked: false);

        $outputs = Race::run(base_path('tests/Support/Concurrency/rent_notice_or_block_worker.php'), [
            ...array_fill(0, 6, ['notice', self::REFERENCE, 'evt_rent_same', self::NOW]),
            ...array_fill(0, 2, ['block', self::NOW]),
        ]);
        $outcomes = array_map(fn (string $output): string => $this->outcomeOf($output), $outputs);

        $this->assertSame(1, count(array_filter($outcomes, fn (string $outcome): bool => $outcome === NoticeResult::APPLIED)), json_encode($outcomes) ?: '');
        $this->assertSame(5, count(array_filter($outcomes, fn (string $outcome): bool => $outcome === NoticeResult::DUPLICATE)), json_encode($outcomes) ?: '');
        $this->assertSettledAndConsistent($outcomes, 'same event', events: 1);
    }

    /**
     * One process per contender; what each one printed.
     *
     * @return list<string>
     */
    private function race(int $notices, int $blocks): array
    {
        $arguments = [];

        foreach (range(1, $notices) as $number) {
            $arguments[] = ['notice', self::REFERENCE, "evt_rent_{$number}", self::NOW];
        }

        foreach (range(1, $blocks) as $ignored) {
            $arguments[] = ['block', self::NOW];
        }

        return array_map(fn (string $output): string => $this->outcomeOf($output), Race::run(base_path('tests/Support/Concurrency/rent_notice_or_block_worker.php'), $arguments));
    }

    private function outcomeOf(string $output): string
    {
        /** @var array{outcome: string} $decoded */
        $decoded = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        return $decoded['outcome'];
    }

    /**
     * Whatever the order, the payment is approved once, every overdue installment is paid, the barbershop is open, and the technical record
     * shows one settlement and as many unblocks as blocks. No process failed.
     *
     * @param  list<string>  $outcomes
     */
    private function assertSettledAndConsistent(array $outcomes, string $round, ?int $events = null): void
    {
        foreach ($outcomes as $outcome) {
            $this->assertStringNotContainsString('Exception', $outcome, "{$round}: a contender failed with {$outcome}");
            $this->assertNotSame('failed', $outcome, "{$round}: the daily block failed");
        }

        $this->assertNull(DB::table('barbershops')->where('id', $this->barbershop)->value('blocked_at'), "{$round}: a barbershop that owes nothing is blocked");

        $this->app->make(BarbershopTransaction::class)->run($this->barbershop, function () use ($round): void {
            $this->assertSame(0, DB::table('rent_installments')->where('status', 'pending')->where('due_on', '<', '2030-03-01')->count(), "{$round}: a month is still owed");
            $this->assertSame(['paid', 'paid', 'pending'], DB::table('rent_installments')->orderBy('due_on')->pluck('status')->all(), "{$round}: the installments");
            $this->assertSame('approved', DB::table('rent_payments')->where('id', $this->payment)->value('status'), "{$round}: the payment");
            $this->assertSame(1, DB::table('audit_log')->where('action', 'rent_payment.settled')->count(), "{$round}: the settlements");
            $this->assertSame(
                DB::table('audit_log')->where('action', 'barbershop.blocked')->count() + ($this->wasBlockedAtStart ? 1 : 0),
                DB::table('audit_log')->where('action', 'barbershop.unblocked')->count(),
                "{$round}: each block must be matched by one unblock",
            );
        });

        if ($events !== null) {
            $this->assertSame($events, DB::table('webhook_events')->count(), "{$round}: the records of the notices");
        }
    }

    private bool $wasBlockedAtStart = false;

    /**
     * Start from an empty database with a barbershop that owes two overdue months and has a payment of both pending in the gateway, committed.
     * The one of the 10th of March is not due yet.
     */
    private function seedRent(bool $blocked): void
    {
        $this->clean();
        $this->wasBlockedAtStart = $blocked;
        $this->barbershop = (string) Str::uuid7();
        $this->payment = (string) Str::uuid7();
        $owner = (string) Str::uuid7();

        DB::transaction(function () use ($blocked, $owner): void {
            DB::table('barbershops')->insert(['id' => $this->barbershop, 'name' => 'Pura Navaja', 'city' => 'San Carlos', 'phone' => '2460-0000', 'public_link' => 'pura-navaja']);
            DB::table('users')->insert(['id' => $owner, 'name' => 'Dueño', 'email' => "{$owner}@barberhub.test", 'password' => 'hash']);
            $this->app->make(BarbershopTransaction::class)->scope($this->barbershop);
            $installments = [];

            foreach (['2030-01-10', '2030-02-10', '2030-03-10'] as $dueOn) {
                $installments[$dueOn] = (string) Str::uuid7();
                DB::table('rent_installments')->insert(['id' => $installments[$dueOn], 'barbershop_id' => $this->barbershop, 'amount' => 25000, 'due_on' => $dueOn, 'status' => 'pending']);
            }

            DB::table('rent_payments')->insert([
                'id' => $this->payment, 'barbershop_id' => $this->barbershop, 'provider' => 'onvo', 'method' => 'card', 'status' => 'pending',
                'amount' => 50000, 'provider_payment_id' => self::REFERENCE, 'created_by_user_id' => $owner,
            ]);

            foreach (['2030-01-10', '2030-02-10'] as $dueOn) {
                DB::table('rent_payment_installments')->insert(['rent_payment_id' => $this->payment, 'rent_installment_id' => $installments[$dueOn], 'barbershop_id' => $this->barbershop]);
            }

            if ($blocked) {
                DB::table('barbershops')->where('id', $this->barbershop)->update(['blocked_at' => '2030-02-11 00:10:00-06']);
            }
        });
    }

    /** Empty the tables the test fills; the owner connection is not bound by the row-level policies when truncating. */
    private function clean(): void
    {
        DB::connection('pgsql_admin')->statement('truncate table barbershops, users, webhook_events cascade');
    }
}
