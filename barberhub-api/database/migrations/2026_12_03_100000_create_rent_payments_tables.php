<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the payment of the rent (RF-59, PL-06): what the owner of a barbershop pays the platform to settle its overdue installments.
     * It is not the payment of a reservation, so it has its own table. `rent_payment_installments` keeps the installments one payment
     * settles, fixed when it is created: the notice that approves it marks exactly those, whatever fell due in between. Both tables carry the
     * barbershop, composite foreign keys that include it and the isolation policy of the tables of a barbershop.
     *
     * The partial unique index lets a barbershop have one rent payment pending at a time: the idempotency of the pay button. The function
     * finds the barbershop of a rent payment from the identifier its provider gave to the charge, the same way `locate_payment_of_notice`
     * does for the payments of reservations: the notice has no session, and the function is the only thing that reads across barbershops
     * (read-only, fixed search_path, two identifiers, executable only by the application role).
     */
    public function up(): void
    {
        Schema::create('rent_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('barbershop_id')->constrained('barbershops')->cascadeOnDelete();
            $table->string('provider', 10);
            $table->string('method', 20);
            $table->string('status', 10);
            // Colones, whole and positive: the sum of the installments it settles.
            $table->integer('amount');
            $table->char('provider_currency', 3)->nullable();
            $table->integer('provider_amount')->nullable();
            $table->integer('provider_exchange_rate')->nullable();
            // Null until the charge exists in the provider.
            $table->string('provider_payment_id', 100)->nullable();
            $table->string('provider_capture_id', 100)->nullable();
            $table->string('failure_reason', 255)->nullable();
            // The owner who started it. No foreign key: the technical record is the proof of who did it and a person is never deleted.
            $table->uuid('created_by_user_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['id', 'barbershop_id']);
            $table->unique(['provider', 'provider_payment_id']);
        });

        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_provider_check CHECK (provider IN ('onvo', 'paypal'))");
        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_method_check CHECK (method IN ('card', 'sinpe_movil'))");
        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'failed'))");
        DB::statement('ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_provider_amount_check CHECK (provider_amount > 0)');
        DB::statement('ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_provider_currency_amount_check CHECK ((provider_currency IS NULL) = (provider_amount IS NULL))');
        // A payment that was approved was charged in the provider, so it has its identifier there.
        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_provider_payment_id_check CHECK (status <> 'approved' OR provider_payment_id IS NOT NULL)");
        DB::statement("ALTER TABLE rent_payments ADD CONSTRAINT rent_payments_failure_reason_check CHECK (failure_reason IS NULL OR status IN ('rejected', 'failed'))");
        DB::statement("CREATE UNIQUE INDEX rent_payments_one_pending_per_barbershop_idx ON rent_payments (barbershop_id) WHERE status = 'pending'");

        Schema::create('rent_payment_installments', function (Blueprint $table): void {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->uuid('rent_payment_id');
            $table->uuid('rent_installment_id');
            $table->uuid('barbershop_id');

            // An installment is settled by one payment only.
            $table->unique(['rent_payment_id', 'rent_installment_id']);
            // Both ends belong to the same barbershop: a payment can never settle the installment of another one.
            $table->foreign(['rent_payment_id', 'barbershop_id'])->references(['id', 'barbershop_id'])->on('rent_payments')->cascadeOnDelete();
            $table->foreign(['rent_installment_id', 'barbershop_id'])->references(['id', 'barbershop_id'])->on('rent_installments')->cascadeOnDelete();
        });

        foreach (['rent_payments' => 'rent_payments_barbershop_isolation', 'rent_payment_installments' => 'rent_payment_installments_barbershop_isolation'] as $name => $policy) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$name} FORCE ROW LEVEL SECURITY");
            DB::statement(<<<SQL
                CREATE POLICY {$policy} ON {$name}
                    USING (barbershop_id = NULLIF(current_setting('app.barbershop_id', true), '')::uuid)
                    WITH CHECK (barbershop_id = NULLIF(current_setting('app.barbershop_id', true), '')::uuid)
                SQL);
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION locate_rent_payment_of_notice(p_provider varchar, p_reference varchar)
            RETURNS TABLE (barbershop_id uuid, rent_payment_id uuid)
            LANGUAGE plpgsql
            VOLATILE
            SECURITY DEFINER
            SET search_path = pg_catalog, public
            AS $fn$
            DECLARE
                v_previous text := coalesce(current_setting('app.barbershop_id', true), '');
                v_barbershop uuid;
                v_payment uuid;
            BEGIN
                FOR v_barbershop IN SELECT b.id FROM public.barbershops b LOOP
                    PERFORM set_config('app.barbershop_id', v_barbershop::text, true);

                    SELECT p.id INTO v_payment
                    FROM public.rent_payments p
                    WHERE p.barbershop_id = v_barbershop AND p.provider = p_provider AND p.provider_payment_id = p_reference;

                    IF FOUND THEN
                        PERFORM set_config('app.barbershop_id', v_previous, true);
                        RETURN QUERY SELECT v_barbershop, v_payment;
                        RETURN;
                    END IF;
                END LOOP;

                PERFORM set_config('app.barbershop_id', v_previous, true);
            END
            $fn$
            SQL);

        $role = $this->applicationRole();
        DB::statement('REVOKE ALL ON FUNCTION locate_rent_payment_of_notice(varchar, varchar) FROM PUBLIC');
        DB::statement("GRANT EXECUTE ON FUNCTION locate_rent_payment_of_notice(varchar, varchar) TO {$role}");
    }

    /** Drop the function, the policies and the tables. */
    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS locate_rent_payment_of_notice(varchar, varchar)');

        foreach (['rent_payment_installments' => 'rent_payment_installments_barbershop_isolation', 'rent_payments' => 'rent_payments_barbershop_isolation'] as $name => $policy) {
            DB::statement("DROP POLICY IF EXISTS {$policy} ON {$name}");
            DB::statement("ALTER TABLE {$name} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$name} DISABLE ROW LEVEL SECURITY");
        }

        Schema::dropIfExists('rent_payment_installments');
        Schema::dropIfExists('rent_payments');
    }

    /** The application role comes from the regular connection, even when the migration runs through the administrative one. */
    private function applicationRole(): string
    {
        $name = config('database.connections.pgsql.username');

        return '"'.str_replace('"', '""', is_string($name) ? $name : '').'"';
    }
};
