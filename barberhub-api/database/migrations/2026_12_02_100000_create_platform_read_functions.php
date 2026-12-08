<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Accented letters and the plain ones they fold into for the search, the same pair the public directory uses. */
    private const string ACCENTED = 'ÁÉÍÓÚÜÑáéíóúüñ';

    private const string PLAIN = 'AEIOUUNaeiouun';

    /**
     * Create the two read-only functions that give the platform operator its view of every barbershop (RF-56, PL-03). The operator has no
     * barbershop in context and `rent_installments` forces its row policy even on its owner, so the application role cannot read the rent
     * of all barbershops; these functions do it for it and answer only what PL-03 allows, nothing else:
     *
     * - `list_barbershops_for_platform(barbershop, status, search)`: one row per barbershop with its name, city, link, whether it is
     *   blocked and the name, email and phone of its owner. It never reads the phone of the barbershop, its services, reservations,
     *   payments, vouchers, customers or collaborators. When a barbershop has more than one owner (UP-05) it shows the active one that
     *   joined first.
     * - `list_rent_installments_for_platform(barbershop, unpaid_only)`: the installments (identifier, barbershop, amount, due date, status) of every
     *   barbershop or of one. The policy is not changed: as in `locate_invitation_of_link`, the function fixes the barbershop of each one in
     *   turn with `set_config(..., true)` and restores the previous value, so the table keeps forcing its policy for everybody else.
     *
     * Both fix their search_path, are `SECURITY DEFINER`, only read, and only the application role may execute them (never PUBLIC).
     */
    public function up(): void
    {
        $accented = self::ACCENTED;
        $plain = self::PLAIN;

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION list_barbershops_for_platform(p_barbershop uuid, p_status varchar, p_search varchar)
            RETURNS TABLE (id uuid, name varchar, city varchar, public_link varchar, blocked boolean, owner_name varchar, owner_email varchar, owner_phone varchar)
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS \$fn\$
                SELECT b.id, b.name, b.city, b.public_link, b.blocked_at IS NOT NULL, o.name, o.email, o.phone
                FROM public.barbershops b
                LEFT JOIN LATERAL (
                    SELECT u.name, u.email, u.phone
                    FROM public.memberships m
                    JOIN public.users u ON u.id = m.user_id
                    WHERE m.barbershop_id = b.id AND m.role = 'owner'
                    ORDER BY m.is_active DESC, m.created_at, m.id
                    LIMIT 1
                ) o ON true
                WHERE (p_barbershop IS NULL OR b.id = p_barbershop)
                    AND (p_status IS NULL
                        OR (p_status = 'blocked' AND b.blocked_at IS NOT NULL)
                        OR (p_status = 'active' AND b.blocked_at IS NULL))
                    AND (p_search IS NULL
                        OR strpos(lower(translate(b.name, '{$accented}', '{$plain}')), lower(translate(p_search, '{$accented}', '{$plain}'))) > 0)
                ORDER BY b.name, b.id
            \$fn\$
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION list_rent_installments_for_platform(p_barbershop uuid, p_unpaid_only boolean)
            RETURNS TABLE (id uuid, barbershop_id uuid, amount integer, due_on date, status varchar)
            LANGUAGE plpgsql
            VOLATILE
            SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $fn$
            DECLARE
                v_previous text := coalesce(current_setting('app.barbershop_id', true), '');
                v_barbershop uuid;
            BEGIN
                FOR v_barbershop IN SELECT b.id FROM public.barbershops b WHERE p_barbershop IS NULL OR b.id = p_barbershop ORDER BY b.id LOOP
                    PERFORM set_config('app.barbershop_id', v_barbershop::text, true);

                    RETURN QUERY
                        SELECT r.id, r.barbershop_id, r.amount, r.due_on, r.status::varchar
                        FROM public.rent_installments r
                        WHERE r.barbershop_id = v_barbershop AND (NOT coalesce(p_unpaid_only, false) OR r.status = 'pending')
                        ORDER BY r.due_on;
                END LOOP;

                PERFORM set_config('app.barbershop_id', v_previous, true);
            END
            $fn$
            SQL);

        $role = $this->applicationRole();
        DB::statement('REVOKE ALL ON FUNCTION list_barbershops_for_platform(uuid, varchar, varchar) FROM PUBLIC');
        DB::statement("GRANT EXECUTE ON FUNCTION list_barbershops_for_platform(uuid, varchar, varchar) TO {$role}");
        DB::statement('REVOKE ALL ON FUNCTION list_rent_installments_for_platform(uuid, boolean) FROM PUBLIC');
        DB::statement("GRANT EXECUTE ON FUNCTION list_rent_installments_for_platform(uuid, boolean) TO {$role}");
    }

    /** Drop both functions. */
    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS list_rent_installments_for_platform(uuid, boolean)');
        DB::statement('DROP FUNCTION IF EXISTS list_barbershops_for_platform(uuid, varchar, varchar)');
    }

    /** The application role comes from the regular connection, even when the migration runs through the administrative one. */
    private function applicationRole(): string
    {
        $name = config('database.connections.pgsql.username');

        return '"'.str_replace('"', '""', is_string($name) ? $name : '').'"';
    }
};
