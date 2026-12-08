<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Rent;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToBarbershop;
use Tests\TestCase;

/** The tables of the payment of the rent: their checks, their keys, their row security and the function that finds a payment by the reference of its provider (RF-59, MT-04). The reversibility is covered by MigrationReversibilityTest. */
final class RentPaymentsSchemaTest extends TestCase
{
    use RefreshDatabaseAsOwner;
    use ScopesQueriesToBarbershop;

    /** Both tables are tied to a barbershop and have their row security enabled and forced, with one policy each. */
    public function test_both_tables_force_their_row_security(): void
    {
        foreach (['rent_payments', 'rent_payment_installments'] as $table) {
            $security = DB::connection('pgsql_admin')->selectOne('select relrowsecurity, relforcerowsecurity from pg_class where relname = ?', [$table]);

            $this->assertNotNull($security);
            $this->assertTrue($security->relrowsecurity, $table);
            $this->assertTrue($security->relforcerowsecurity, $table);
            $this->assertSame(1, (int) DB::connection('pgsql_admin')->scalar('select count(*) from pg_policies where tablename = ?', [$table]), $table);
            $this->assertTrue(Schema::connection('pgsql_admin')->hasColumn($table, 'barbershop_id'), $table);
        }
    }

    /** A payment carries no data of the method, only what it is, who started it and what the provider answered. */
    public function test_the_payment_keeps_no_data_of_the_method(): void
    {
        $columns = Schema::connection('pgsql_admin')->getColumnListing('rent_payments');

        $this->assertEqualsCanonicalizing([
            'id', 'barbershop_id', 'provider', 'method', 'status', 'amount', 'provider_currency', 'provider_amount', 'provider_exchange_rate',
            'provider_payment_id', 'provider_capture_id', 'failure_reason', 'created_by_user_id', 'created_at', 'updated_at',
        ], $columns);
    }

    /** The database refuses a bad provider, method, status or amount, an approval with no charge in the provider, and a reason on a good payment. */
    public function test_the_database_rejects_bad_payments(): void
    {
        $id = $this->barbershop();
        $this->scopeQueriesTo($id);

        foreach ([
            ['provider' => 'stripe'],
            ['method' => 'cash'],
            ['status' => 'refunded'],
            ['amount' => 0],
            ['status' => 'approved', 'provider_payment_id' => null],
            ['status' => 'pending', 'failure_reason' => 'Declined'],
            ['provider_currency' => 'USD', 'provider_amount' => null],
        ] as $override) {
            try {
                DB::transaction(fn () => DB::table('rent_payments')->insert($this->payment($id, $override)));
                $this->fail('A bad rent payment was accepted: '.json_encode($override));
            } catch (QueryException) {
                $this->assertSame(0, DB::table('rent_payments')->count());
            }
        }
    }

    /** A barbershop can have only one rent payment pending at a time, and as many failed or approved as it needs. */
    public function test_only_one_payment_can_be_pending_per_barbershop(): void
    {
        $id = $this->barbershop();
        $this->scopeQueriesTo($id);
        DB::table('rent_payments')->insert($this->payment($id, ['status' => 'rejected', 'failure_reason' => 'Declined']));
        DB::table('rent_payments')->insert($this->payment($id, ['status' => 'expired']));
        DB::table('rent_payments')->insert($this->payment($id, ['status' => 'pending']));

        try {
            DB::transaction(fn () => DB::table('rent_payments')->insert($this->payment($id, ['status' => 'pending'])));
            $this->fail('A second pending payment was accepted.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('rent_payments_one_pending_per_barbershop_idx', $exception->getMessage());
        }

        $other = $this->barbershop();
        $this->scopeQueriesTo($other);
        DB::table('rent_payments')->insert($this->payment($other, ['status' => 'pending']));
        $this->assertSame(1, DB::table('rent_payments')->count());
    }

    /** The reference of the provider is unique, so a notice can never find two payments. */
    public function test_the_reference_of_the_provider_is_unique(): void
    {
        $id = $this->barbershop();
        $this->scopeQueriesTo($id);
        DB::table('rent_payments')->insert($this->payment($id, ['status' => 'rejected', 'provider_payment_id' => 'pi_1']));

        $this->expectException(QueryException::class);
        DB::table('rent_payments')->insert($this->payment($id, ['status' => 'rejected', 'provider_payment_id' => 'pi_1']));
    }

    /** A payment settles installments of its own barbershop only: the composite keys refuse another one's, and the row security hides it. */
    public function test_a_payment_never_reaches_the_installment_of_another_barbershop(): void
    {
        $first = $this->barbershop();
        $second = $this->barbershop();
        $payment = (string) Str::uuid7();
        $this->scopeQueriesTo($first);
        DB::table('rent_payments')->insert($this->payment($first, ['id' => $payment]));
        $own = (string) Str::uuid7();
        DB::table('rent_installments')->insert(['id' => $own, 'barbershop_id' => $first, 'amount' => 25000, 'due_on' => '2030-02-10']);
        DB::table('rent_payment_installments')->insert(['rent_payment_id' => $payment, 'rent_installment_id' => $own, 'barbershop_id' => $first]);
        $foreign = (string) Str::uuid7();
        $this->scopeQueriesTo($second);
        DB::table('rent_installments')->insert(['id' => $foreign, 'barbershop_id' => $second, 'amount' => 25000, 'due_on' => '2030-02-10']);

        $this->scopeQueriesTo($first);

        try {
            DB::transaction(fn () => DB::table('rent_payment_installments')->insert(['rent_payment_id' => $payment, 'rent_installment_id' => $foreign, 'barbershop_id' => $first]));
            $this->fail('The installment of another barbershop was linked.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }

        $this->scopeQueriesTo($second);
        $this->assertSame(0, DB::table('rent_payments')->count());
        $this->assertSame(0, DB::table('rent_payment_installments')->count());
    }

    /** The function finds the barbershop and the payment of a reference, by provider, and only that; the session stays as it was. */
    public function test_the_function_locates_a_payment_by_provider_and_reference(): void
    {
        $id = $this->barbershop();
        $other = $this->barbershop();
        $payment = (string) Str::uuid7();
        $this->scopeQueriesTo($id);
        DB::table('rent_payments')->insert($this->payment($id, ['id' => $payment, 'provider_payment_id' => 'pi_located']));
        $this->scopeQueriesTo($other);
        DB::table('rent_payments')->insert($this->payment($other, ['provider_payment_id' => 'pi_other']));
        $this->scopeQueriesTo(null);

        $found = DB::selectOne('select barbershop_id, rent_payment_id from locate_rent_payment_of_notice(?, ?)', ['onvo', 'pi_located']);

        $this->assertNotNull($found);
        $this->assertSame([$id, $payment], [$found->barbershop_id, $found->rent_payment_id]);
        $this->assertNull(DB::selectOne('select * from locate_rent_payment_of_notice(?, ?)', ['paypal', 'pi_located']));
        $this->assertNull(DB::selectOne('select * from locate_rent_payment_of_notice(?, ?)', ['onvo', 'pi_nobody']));
        $this->assertSame(0, DB::table('rent_payments')->count(), 'The function left a barbershop in the session.');
    }

    private function barbershop(): string
    {
        $id = (string) Str::uuid7();
        DB::table('barbershops')->insert(['id' => $id, 'name' => 'Barbería '.$id, 'city' => 'San Carlos', 'phone' => '2460-0000', 'public_link' => 'b-'.$id]);

        return $id;
    }

    /**
     * A valid rent payment row with the changes of the test.
     *
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payment(string $barbershopId, array $override = []): array
    {
        $owner = (string) Str::uuid7();

        return [
            'id' => (string) Str::uuid7(),
            'barbershop_id' => $barbershopId,
            'provider' => 'onvo',
            'method' => 'card',
            'status' => 'pending',
            'amount' => 25000,
            'created_by_user_id' => $owner,
            ...$override,
        ];
    }
}
