<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog\Barbershops;

use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Shared\Domain\Contracts\Clock;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\MutableClock;
use Tests\Support\Shared\ScopesQueriesToBarbershop;
use Tests\Support\Tenancy\BuildsAccessScenario;
use Tests\TestCase;

/**
 * The list and the detail of the barbershops for the platform operator (RF-56, PL-03, PL-05, MT-02): who sees them, exactly which fields
 * leave, the filters, the pending months and that nothing of the operation of a barbershop is part of the answer.
 */
final class PlatformBarbershopsTest extends TestCase
{
    use BuildsAccessScenario;
    use RefreshDatabaseAsOwner;
    use ScopesQueriesToBarbershop;

    private const string LIST = '/api/v1/plataforma/barberias';

    /** The fields PL-03 allows in the list, in order; a new one must fail this test and be decided on purpose. */
    private const array LIST_FIELDS = ['id', 'nombre', 'ciudad', 'enlace', 'estado', 'dueno', 'meses_pendientes'];

    private const array DETAIL_FIELDS = [...self::LIST_FIELDS, 'cuotas'];

    private const array OWNER_FIELDS = ['nombre', 'correo', 'telefono'];

    private const array INSTALLMENT_FIELDS = ['vence', 'monto', 'estado'];

    private string $operatorToken;

    private MutableClock $clock;

    /** Fix "today" at the 10th of November of 2026 in Costa Rica and create the account of the operator. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new MutableClock(new DateTimeImmutable('2026-11-10 08:00:00-06:00'));
        $this->app->instance(Clock::class, $this->clock);

        $operator = $this->user('Operadora', 'operadora@barberhub.test', '8000-0000');
        DB::table('users')->where('id', $operator)->update(['is_platform_operator' => true]);
        $this->operatorToken = $this->tokenOf($operator);
    }

    /** Without a token both routes answer 401 `no-autenticado`. */
    public function test_both_routes_require_a_session(): void
    {
        $id = $this->barbershop('Pura Navaja');

        foreach ([self::LIST, self::LIST.'/'.$id] as $uri) {
            $this->getJson($uri)
                ->assertUnauthorized()
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('type', $this->problem('no-autenticado'));
        }
    }

    /** An owner, a collaborator, a customer and an account with no role get 403 `prohibido`, even on their own barbershop. */
    public function test_only_the_operator_gets_in(): void
    {
        $id = $this->barbershop('Pura Navaja');

        foreach (['owner', 'collaborator', 'customer', null] as $role) {
            $account = $this->user("Persona {$role}", "{$role}@barberhub.test", null);

            if ($role !== null) {
                DB::table('memberships')->insert(['user_id' => $account, 'barbershop_id' => $id, 'role' => $role, 'is_active' => true]);
            }

            foreach ([self::LIST, self::LIST.'/'.$id] as $uri) {
                $this->as($this->tokenOf($account))->getJson($uri)
                    ->assertForbidden()
                    ->assertHeader('Content-Type', 'application/problem+json')
                    ->assertJsonPath('type', $this->problem('prohibido'))
                    ->assertJsonMissingPath('data');
            }
        }
    }

    /** The operator sees every barbershop of every tenant, by name, with the owner and no phone of the barbershop (PL-03, MT-02). */
    public function test_the_operator_sees_the_barbershops_of_all_the_tenants(): void
    {
        $fade = $this->barbershop('Fade Lab', 'Ciudad Quesada', 'fade-lab', 'Marta Solís', 'marta@barberhub.test', '8111-2222');
        $pura = $this->barbershop('Pura Navaja', 'San Carlos', 'pura-navaja', 'Rodrigo Mora', 'rodrigo@barberhub.test', null);
        $this->barbershop('Corte Real', 'Florencia', 'corte-real', 'Ana Vega', 'ana@barberhub.test', '8333-4444');

        $response = $this->asOperator()->getJson(self::LIST)->assertOk();
        $data = $response->json('data');

        $this->assertSame(['Corte Real', 'Fade Lab', 'Pura Navaja'], array_column($data, 'nombre'));
        $this->assertSame(
            ['id' => $fade, 'nombre' => 'Fade Lab', 'ciudad' => 'Ciudad Quesada', 'enlace' => 'fade-lab', 'estado' => 'activa', 'dueno' => ['nombre' => 'Marta Solís', 'correo' => 'marta@barberhub.test', 'telefono' => '8111-2222'], 'meses_pendientes' => 0],
            $data[1],
        );
        $this->assertSame(['nombre' => 'Rodrigo Mora', 'correo' => 'rodrigo@barberhub.test', 'telefono' => null], $data[2]['dueno']);
        $this->assertSame($pura, $data[2]['id']);
        $this->assertStringNotContainsString('2460-0000', (string) $response->getContent(), 'the phone of a barbershop reached the operator');
    }

    /** The exact list of fields of both answers is fixed: if one is added, this fails (PL-03). */
    public function test_the_exact_fields_of_the_list_and_of_the_detail_are_fixed(): void
    {
        $id = $this->barbershop('Pura Navaja', owner: 'Rodrigo Mora');
        $this->installment($id, '2026-10-10');

        $item = $this->asOperator()->getJson(self::LIST)->assertOk()->json('data.0');
        $this->assertSame(self::LIST_FIELDS, array_keys($item));
        $this->assertSame(self::OWNER_FIELDS, array_keys($item['dueno']));

        $detail = $this->asOperator()->getJson(self::LIST.'/'.$id)->assertOk()->json('data');
        $this->assertSame(self::DETAIL_FIELDS, array_keys($detail));
        $this->assertSame(self::OWNER_FIELDS, array_keys($detail['dueno']));
        $this->assertSame(self::INSTALLMENT_FIELDS, array_keys($detail['cuotas'][0]));
        $this->assertSame(['data'], array_keys((array) $this->asOperator()->getJson(self::LIST.'/'.$id)->json()));
    }

    /** With the whole operation of the barbershops in the database, nothing of it reaches either answer (PL-03). */
    public function test_nothing_of_the_operation_of_a_barbershop_is_part_of_the_answers(): void
    {
        $this->buildAccessScenario();
        $this->installment($this->puraNavaja, '2026-10-10');

        $list = $this->asOperator()->getJson(self::LIST)->assertOk();
        $detail = $this->asOperator()->getJson(self::LIST.'/'.$this->puraNavaja)->assertOk();

        $this->assertCount(2, $list->json('data'));

        foreach ([$list, $detail] as $response) {
            $body = (string) $response->getContent();

            // The seeded owners are shown on purpose (their name is the one of the owner); the people and things of the operation are not.
            $things = [...array_values(array_diff_key($this->resources, ['inquilino' => 1])), ...array_values(array_diff_key($this->foreignResources, ['inquilino' => 1]))];

            foreach (['Ana Rojas', 'Luis Mora', 'Bea Mora', 'Degradado', 'Daniela', 'Kevin', ...$things] as $operation) {
                $this->assertStringNotContainsString((string) $operation, $body, "{$operation} reached the operator");
            }
        }

        foreach (['servicios', 'reservas', 'pagos', 'bonos', 'clientes', 'colaboradores', 'telefono_barberia'] as $field) {
            $this->assertArrayNotHasKey($field, (array) $detail->json('data'));
        }
    }

    /** The state is blocked when `blocked_at` is set, and the status filter keeps only that state. */
    public function test_the_status_comes_from_blocked_at_and_filters(): void
    {
        $this->barbershop('Al Día');
        $this->barbershop('Bloqueada Uno', blocked: true);
        $this->barbershop('Bloqueada Dos', blocked: true);

        $this->assertSame(
            [['Al Día', 'activa'], ['Bloqueada Dos', 'bloqueada'], ['Bloqueada Uno', 'bloqueada']],
            array_map(fn (array $item): array => [$item['nombre'], $item['estado']], $this->asOperator()->getJson(self::LIST)->assertOk()->json('data')),
        );
        $this->assertSame(['Bloqueada Dos', 'Bloqueada Uno'], array_column($this->asOperator()->getJson(self::LIST.'?estado=bloqueada')->assertOk()->json('data'), 'nombre'));
        $this->assertSame(['Al Día'], array_column($this->asOperator()->getJson(self::LIST.'?estado=activa')->assertOk()->json('data'), 'nombre'));
        $this->assertSame(['Bloqueada Dos'], array_column($this->asOperator()->getJson(self::LIST.'?estado=bloqueada&buscar=dos')->assertOk()->json('data'), 'nombre'));
        $this->asOperator()->getJson(self::LIST.'?estado=otra')->assertUnprocessable();
    }

    /** The search ignores case and accents on both sides, looks only at the name and takes `%` and `_` as plain text. */
    public function test_the_search_ignores_accents_and_case(): void
    {
        $this->barbershop('Barbería Pura Navaja', 'San Carlos');
        $this->barbershop('Corte Ñandú', 'Florencia');
        $this->barbershop('ÁNGEL Barber', 'Pital');
        $this->barbershop('Fade 100% Lab', 'Aguas Zarcas');

        foreach ([['barberia', ['Barbería Pura Navaja']], ['BARBERÍA', ['Barbería Pura Navaja']], ['nandu', ['Corte Ñandú']], ['ÑANDÚ', ['Corte Ñandú']], ['angel', ['ÁNGEL Barber']], ['ángel', ['ÁNGEL Barber']], ['100%', ['Fade 100% Lab']], ['  pura  ', ['Barbería Pura Navaja']]] as [$text, $expected]) {
            $this->assertSame($expected, array_column($this->asOperator()->getJson(self::LIST.'?'.http_build_query(['buscar' => $text]))->assertOk()->json('data'), 'nombre'), "search {$text}");
        }

        $this->assertCount(4, $this->asOperator()->getJson(self::LIST.'?buscar=')->assertOk()->json('data'));
        $this->assertSame(['Fade 100% Lab'], array_column($this->asOperator()->getJson(self::LIST.'?buscar=%25')->assertOk()->json('data'), 'nombre'), 'a percent sign is not a wildcard');
        $this->assertSame([], $this->asOperator()->getJson(self::LIST.'?buscar=_')->assertOk()->json('data'), 'an underscore is not a wildcard');
        $this->assertSame([], $this->asOperator()->getJson(self::LIST.'?buscar=pital')->assertOk()->json('data'), 'the city is not searched');
    }

    /** A filter with no match is an empty list, not an error. */
    public function test_a_filter_without_results_is_an_empty_list(): void
    {
        $this->barbershop('Pura Navaja');

        $this->asOperator()->getJson(self::LIST.'?buscar=inexistente')->assertOk()->assertExactJson(['data' => []]);
        $this->asOperator()->getJson(self::LIST.'?estado=bloqueada')->assertOk()->assertExactJson(['data' => []]);
    }

    /** With no barbershop at all the list is empty too. */
    public function test_no_barbershops_is_an_empty_list(): void
    {
        $this->asOperator()->getJson(self::LIST)->assertOk()->assertExactJson(['data' => []]);
    }

    /** The pending months are the unpaid installments whose due day is before today: 0, 1 and several; today, the future and the paid ones do not count. */
    public function test_the_pending_months_count_the_overdue_unpaid_installments(): void
    {
        $none = $this->barbershop('A Sin Cuotas');
        $current = $this->barbershop('B Al Día');
        $this->installment($current, '2026-11-10');
        $this->installment($current, '2026-10-10', 'paid');
        $one = $this->barbershop('C Una');
        $this->installment($one, '2026-11-09');
        $this->installment($one, '2026-12-09');
        $several = $this->barbershop('D Varias');

        foreach (['2026-08-10', '2026-09-10', '2026-10-10', '2026-11-10'] as $dueOn) {
            $this->installment($several, $dueOn);
        }

        $this->installment($several, '2026-07-10', 'paid');

        $months = array_column($this->asOperator()->getJson(self::LIST)->assertOk()->json('data'), 'meses_pendientes', 'id');

        $this->assertSame([$none => 0, $current => 0, $one => 1, $several => 3], $months);
    }

    /** The due day is a day of Costa Rica: at 05:59 UTC of the 11th it is still the 10th there, and the installment of the 10th is not pending yet. */
    public function test_today_is_the_day_of_costa_rica(): void
    {
        $id = $this->barbershop('Pura Navaja');
        $this->installment($id, '2026-11-10');

        foreach ([['2026-11-11 05:59:59+00:00', 0], ['2026-11-11 06:00:00+00:00', 1]] as [$instant, $expected]) {
            $this->clock->moveTo(new DateTimeImmutable($instant));

            $this->assertSame($expected, $this->asOperator()->getJson(self::LIST)->assertOk()->json('data.0.meses_pendientes'), $instant);
            $this->assertSame($expected, $this->asOperator()->getJson(self::LIST.'/'.$id)->assertOk()->json('data.meses_pendientes'), $instant);
        }
    }

    /** The detail shows the installments of that barbershop alone, the latest first, with their due day, amount and status. */
    public function test_the_detail_lists_the_installments_of_that_barbershop(): void
    {
        $id = $this->barbershop('Pura Navaja', 'San Carlos', 'pura-navaja', 'Rodrigo Mora', 'rodrigo@barberhub.test', '8111-2222');
        $other = $this->barbershop('Fade Lab');
        $this->installment($id, '2026-09-10', 'paid', 25000);
        $this->installment($id, '2026-10-10', 'pending', 25000);
        $this->installment($id, '2026-11-10', 'pending', 30000);
        $this->installment($other, '2026-10-05', 'pending', 99999);

        $response = $this->asOperator()->getJson(self::LIST.'/'.$id)->assertOk();

        $response->assertExactJson(['data' => [
            'id' => $id,
            'nombre' => 'Pura Navaja',
            'ciudad' => 'San Carlos',
            'enlace' => 'pura-navaja',
            'estado' => 'activa',
            'dueno' => ['nombre' => 'Rodrigo Mora', 'correo' => 'rodrigo@barberhub.test', 'telefono' => '8111-2222'],
            'meses_pendientes' => 1,
            'cuotas' => [
                ['vence' => '2026-11-10', 'monto' => 30000, 'estado' => 'pendiente'],
                ['vence' => '2026-10-10', 'monto' => 25000, 'estado' => 'pendiente'],
                ['vence' => '2026-09-10', 'monto' => 25000, 'estado' => 'pagada'],
            ],
        ]]);
        $this->assertStringNotContainsString('99999', (string) $response->getContent());
        $this->assertStringNotContainsString('2460-0000', (string) $response->getContent());
    }

    /** A barbershop that does not exist, or an identifier that is not one, is a 404 `no-encontrado`. */
    public function test_an_unknown_barbershop_is_not_found(): void
    {
        $this->barbershop('Pura Navaja');

        foreach ([(string) Str::uuid7(), 'no-es-un-uuid'] as $id) {
            $this->asOperator()->getJson(self::LIST.'/'.$id)
                ->assertNotFound()
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('type', $this->problem('no-encontrado'));
        }
    }

    /** With several owners (UP-05) the active one that joined first is shown; a barbershop with none shows `dueno: null`. */
    public function test_with_several_owners_the_oldest_active_one_is_shown(): void
    {
        $id = $this->barbershop('Pura Navaja');
        $inactive = $this->user('Dueño Inactivo', 'inactivo@barberhub.test', null);
        $second = $this->user('Dueño Segundo', 'segundo@barberhub.test', '8222-0000');
        $third = $this->user('Dueño Tercero', 'tercero@barberhub.test', null);

        foreach ([[$inactive, false, '2026-01-01'], [$third, true, '2026-03-01'], [$second, true, '2026-02-01']] as [$user, $active, $joined]) {
            DB::table('memberships')->insert(['user_id' => $user, 'barbershop_id' => $id, 'role' => 'owner', 'is_active' => $active, 'created_at' => $joined]);
        }

        $without = $this->barbershop('Sin Dueño');

        $owners = array_column($this->asOperator()->getJson(self::LIST)->assertOk()->json('data'), 'dueno', 'id');

        $this->assertSame('segundo@barberhub.test', $owners[$id]['correo']);
        $this->assertNull($owners[$without]);
        $this->assertSame('segundo@barberhub.test', $this->asOperator()->getJson(self::LIST.'/'.$id)->json('data.dueno.correo'));
    }

    /** Reading across barbershops does not leave a barbershop fixed on the connection and does not open the policy to anyone else. */
    public function test_the_owner_of_a_barbershop_still_sees_only_its_own_rows(): void
    {
        $mine = $this->barbershop('Pura Navaja');
        $theirs = $this->barbershop('Fade Lab');
        $this->installment($mine, '2026-10-10');
        $this->installment($theirs, '2026-10-10');
        $this->installment($theirs, '2026-09-10');

        foreach ([null, $mine] as $scope) {
            $this->scopeQueriesTo($scope);
            DB::select('select * from list_rent_installments_for_platform(null, false)');
            DB::select('select * from list_barbershops_for_platform(null, null, null)');

            $this->assertSame($scope ?? '', DB::scalar("select current_setting('app.barbershop_id', true)"), 'the barbershop of the connection changed');
            $this->assertSame($scope === null ? 0 : 1, DB::table('rent_installments')->count(), 'the row policy of rent_installments is not the same');
        }

        $this->scopeQueriesTo(null);
    }

    /**
     * The function fixes the barbershop with `set_config(..., true)`, local to the transaction, and leaves the connection as it found it:
     * with no context before (never set, or empty) and with one. It runs on the owner connection inside its own transaction, which is rolled
     * back, so nothing stays. A connection that never set the value answers null before and may answer an empty text after (PostgreSQL keeps
     * the name once it exists); the policy reads both as "no barbershop" (`NULLIF(..., '')`), and the next test proves it sees no rows.
     */
    public function test_the_function_leaves_the_barbershop_of_the_connection_as_it_found_it(): void
    {
        $admin = DB::connection('pgsql_admin');
        $admin->beginTransaction();

        try {
            foreach (['Uno', 'Dos'] as $name) {
                $admin->table('barbershops')->insert(['id' => (string) Str::uuid7(), 'name' => $name, 'city' => 'San Carlos', 'phone' => '2460-0000', 'public_link' => Str::lower($name).'-ctx']);
            }

            $current = fn (): ?string => $admin->selectOne("select current_setting('app.barbershop_id', true) as value")->value;

            // Never set on this transaction: null or empty before, null or empty after.
            $this->assertContains($current(), [null, '']);
            $admin->select('select * from list_rent_installments_for_platform(null, false)');
            $this->assertContains($current(), [null, '']);

            // Empty context, then a context of its own: each one comes back exactly.
            foreach (['', (string) Str::uuid7()] as $previous) {
                $admin->selectOne('select set_config(?, ?, true)', ['app.barbershop_id', $previous]);
                $admin->select('select * from list_rent_installments_for_platform(null, true)');
                $this->assertSame($previous, $current(), "the context '{$previous}' was not restored");

                $admin->select('select * from list_barbershops_for_platform(null, null, null)');
                $this->assertSame($previous, $current(), 'list_barbershops_for_platform changed the context');
            }
        } finally {
            $admin->rollBack();
        }
    }

    /** When the function fails halfway, after fixing a barbershop, the context goes back too: the change is local to the (sub)transaction, which is undone. */
    public function test_the_context_is_restored_when_the_function_fails(): void
    {
        $admin = DB::connection('pgsql_admin');
        $admin->beginTransaction();
        $previous = (string) Str::uuid7();

        try {
            $admin->table('barbershops')->insert(['id' => (string) Str::uuid7(), 'name' => 'Uno', 'city' => 'San Carlos', 'phone' => '2460-0000', 'public_link' => 'uno-fallo']);
            $admin->selectOne('select set_config(?, ?, true)', ['app.barbershop_id', $previous]);
            $admin->statement('savepoint before_failure');
            // The renamed column makes the read of the installments fail after the function already fixed the barbershop of the loop.
            $admin->statement('alter table rent_installments rename column due_on to due_on_renamed');

            try {
                $admin->select('select * from list_rent_installments_for_platform(null, false)');
                $this->fail('The function was expected to fail.');
            } catch (QueryException) {
                $admin->statement('rollback to savepoint before_failure');
            }

            $this->assertSame($previous, $admin->selectOne("select current_setting('app.barbershop_id', true) as value")->value);
        } finally {
            $admin->rollBack();
        }

        // Nothing stayed: the application connection, with no barbershop, still sees no installment, and the column is where it was.
        $this->scopeQueriesTo(null);
        $this->assertTrue(Schema::hasColumn('rent_installments', 'due_on'));
        $this->assertSame(0, DB::table('rent_installments')->count());
    }

    /** After reading across barbershops, a table with row policy still shows nothing to a connection with no barbershop, whatever it read before. */
    public function test_a_connection_without_barbershop_still_sees_no_rows_after_the_functions(): void
    {
        $id = $this->barbershop('Pura Navaja');
        $this->installment($id, '2026-10-10');

        $this->scopeQueriesTo(null);
        $this->assertCount(1, DB::select('select * from list_rent_installments_for_platform(null, false)'));
        $this->assertSame(0, DB::table('rent_installments')->count());
        $this->assertSame(0, DB::table('reservations')->count());
    }

    /** Each function fixes its search_path, runs as its owner, only reads, answers exactly its columns and nobody but the application role may execute it. */
    public function test_the_functions_are_narrow(): void
    {
        $expected = [
            'list_barbershops_for_platform' => ['s', 'TABLE(id uuid, name character varying, city character varying, public_link character varying, blocked boolean, owner_name character varying, owner_email character varying, owner_phone character varying)'],
            'list_rent_installments_for_platform' => ['v', 'TABLE(id uuid, barbershop_id uuid, amount integer, due_on date, status character varying)'],
        ];

        foreach ($expected as $name => [$volatility, $result]) {
            $function = DB::connection('pgsql_admin')->selectOne(
                "select prosecdef, provolatile, proconfig, array_to_string(proacl, ',') as acl, pg_get_function_result(oid) as result,
                        has_function_privilege('public', oid, 'EXECUTE') as public_can, has_function_privilege(?, oid, 'EXECUTE') as app_can
                 from pg_proc where proname = ?",
                [config('database.connections.pgsql.username'), $name],
            );

            $this->assertNotNull($function, $name);
            $this->assertTrue($function->prosecdef, "{$name} must be SECURITY DEFINER");
            $this->assertSame($volatility, $function->provolatile, $name);
            $this->assertSame('{"search_path=pg_catalog, pg_temp"}', (string) $function->proconfig, $name);
            $this->assertSame($result, $function->result, "{$name} answers other columns");
            $this->assertFalse($function->public_can, "{$name} is executable by PUBLIC");
            $this->assertTrue($function->app_can, "{$name} is not executable by the application role");
            $this->assertDoesNotMatchRegularExpression('#(^|,)=X/#', (string) $function->acl);
        }
    }

    /** The listing makes a fixed number of queries, whatever the number of barbershops: nothing is read per barbershop from the application. */
    public function test_the_list_does_not_query_per_barbershop(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asOperator()->getJson(self::LIST)->assertOk();
            $queries = count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains((string) $query['query'], 'for_platform')));
            DB::disableQueryLog();

            return $queries;
        };

        $this->barbershop('Uno');
        $few = $count();

        foreach (['Dos', 'Tres', 'Cuatro', 'Cinco'] as $name) {
            $id = $this->barbershop($name);
            $this->installment($id, '2026-10-10');
        }

        $this->assertSame(2, $few);
        $this->assertSame($few, $count());
    }

    /** Insert an account and answer its identifier. */
    private function user(string $name, string $email, ?string $phone): string
    {
        $id = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $id, 'name' => $name, 'email' => $email, 'password' => 'no-sirve-para-ingresar', 'phone' => $phone]);

        return $id;
    }

    private function tokenOf(string $userId): string
    {
        return UserModel::query()->findOrFail($userId)->createToken('prueba')->plainTextToken;
    }

    /**
     * Insert a barbershop with its owner (when `$owner` is given) and answer its identifier. Its own phone is always `2460-0000`, which
     * the operator must never see.
     */
    private function barbershop(string $name, string $city = 'San Carlos', ?string $link = null, ?string $owner = null, ?string $email = null, ?string $phone = '8000-1111', bool $blocked = false): string
    {
        $id = (string) Str::uuid7();
        DB::table('barbershops')->insert([
            'id' => $id,
            'name' => $name,
            'city' => $city,
            'phone' => '2460-0000',
            'public_link' => $link ?? Str::slug($name).'-'.substr($id, -6),
            'blocked_at' => $blocked ? '2026-11-01 00:10:00-06' : null,
        ]);

        if ($owner !== null) {
            $account = $this->user($owner, $email ?? Str::slug($owner).'@barberhub.test', $phone);
            DB::table('memberships')->insert(['user_id' => $account, 'barbershop_id' => $id, 'role' => 'owner', 'is_active' => true]);
        }

        return $id;
    }

    /** Insert an installment of a barbershop under its row policy. */
    private function installment(string $barbershopId, string $dueOn, string $status = 'pending', int $amount = 25000): void
    {
        $this->scopeQueriesTo($barbershopId);
        DB::table('rent_installments')->insert(['barbershop_id' => $barbershopId, 'amount' => $amount, 'due_on' => $dueOn, 'status' => $status]);
        $this->scopeQueriesTo(null);
    }

    /** Send the next request as the operator. */
    private function asOperator(): static
    {
        return $this->as($this->operatorToken);
    }

    /** Send the next request with a token; the guard forgets the person of the last one. */
    private function as(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /** The type of a problem of the API. */
    private function problem(string $type): string
    {
        return rtrim((string) config('app.url'), '/').'/problemas/'.$type;
    }
}
