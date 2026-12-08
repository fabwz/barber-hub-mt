<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Shared\Domain\ValueObjects\BlockedAccess;
use Src\Shared\Infrastructure\Http\Middleware\RequireRole;
use Src\Shared\Infrastructure\Tenancy\ScopeRequestToBarbershop;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Tenancy\AccessMatrix;
use Tests\Support\Tenancy\BuildsAccessScenario;
use Tests\Support\Tenancy\RouteRule;
use Tests\TestCase;

/**
 * What a barbershop blocked for unpaid rent lets through (RF-59, PL-08, PL-09), route by route and person by person. Every route with `{barberia}` is
 * tried as the nine kinds of person of the matrix with Pura Navaja blocked, and must answer what its declaration (`whenBlocked`) says: the same
 * as before for who it lets through, `barberia-bloqueada` for everybody else, and the 404 of any missing resource for a person without a role, who
 * learns nothing of the block (UP-06). The routes are the ones the guard test lists, so a new route is tried here without writing anything.
 */
final class BlockedBarbershopAccessTest extends TestCase
{
    use BuildsAccessScenario;
    use RefreshDatabaseAsOwner;

    private const string BLOCKED_TYPE = '/problemas/barberia-bloqueada';

    /** The role each actor of the matrix holds in Pura Navaja; none for the people of another barbershop and for the platform operator. */
    private const array ROLES = [
        'customer' => 'customer',
        'other_customer' => 'customer',
        'collaborator' => 'collaborator',
        'assigned_collaborator' => 'collaborator',
        'owner' => 'owner',
    ];

    /**
     * The routes of a barbershop with an answer per person, one case each.
     *
     * @return array<string, array{string}>
     */
    public static function barbershopRoutes(): array
    {
        $cases = [];

        foreach (AccessMatrix::rules() as $key => $rule) {
            if ($rule->outcomes !== null && str_contains($key, '{barberia}')) {
                $cases[$key] = [$key];
            }
        }

        return $cases;
    }

    #[DataProvider('barbershopRoutes')]
    public function test_each_person_gets_what_the_declaration_of_the_route_says(string $key): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();
        [$method, $template] = explode(' ', $key, 2);
        $rule = AccessMatrix::rules()[$key];
        $this->assertNotNull($rule->blocked, "{$key} declares nothing for a blocked barbershop");
        $outcomes = AccessMatrix::OUTCOMES[$rule->outcomes ?? ''];
        $payload = $this->payloadOf($key);
        $before = $this->fingerprint();

        // First the refused ones, so nothing they do may change a row; then the ones that get through.
        $throughActors = [];

        foreach (AccessMatrix::ACTORS as $position => $actor) {
            $baseline = $outcomes[$position];
            $expected = $this->expectedFor($actor, $rule, $baseline);

            if ($expected === 'through') {
                $throughActors[$actor] = $baseline;

                continue;
            }

            $response = $this->sendAs($actor, $method, $this->addressOf($template, $this->puraNavaja, $this->resources), $payload);
            $this->assertSame($expected, $response->getStatusCode(), "{$key} as {$actor} must answer {$expected}");

            if ($expected === 409) {
                $this->assertStringEndsWith(self::BLOCKED_TYPE, (string) $response->json('type'), "{$key} as {$actor} must answer barberia-bloqueada");
                $this->assertArrayNotHasKey('data', (array) $response->json(), "{$key} as {$actor}: the refusal carries data");
                $this->assertStringNotContainsString('Ana Rojas', (string) $response->getContent(), "{$key} as {$actor}: the refusal gives away a name");
            } else {
                $this->assertStringNotContainsString('bloqueada', (string) $response->getContent(), "{$key} as {$actor}: a {$expected} gives the block away");
            }
        }

        $this->assertSame($before, $this->fingerprint(), "{$key}: a refused request changed the database");

        foreach ($throughActors as $actor => $baseline) {
            $response = $this->sendAs($actor, $method, $this->addressOf($template, $this->puraNavaja, $this->resources), $payload);
            // A success may have no body at all (204).
            $type = (string) (((array) json_decode((string) $response->getContent(), true))['type'] ?? '');
            $this->assertStringEndsNotWith(self::BLOCKED_TYPE, $type, "{$key} as {$actor} must get through the block");

            if (is_int($baseline)) {
                $this->assertSame($baseline, $response->getStatusCode(), "{$key} as {$actor} must answer what it answers without the block");
            } else {
                $this->assertNotContains($response->getStatusCode(), [401, 403, 404, 409], "{$key} as {$actor} must get through");
            }
        }
    }

    /** A collaborator of a blocked barbershop gets `barberia-bloqueada` in any operation of it, even one that was never theirs (PL-08). */
    public function test_a_collaborator_is_blocked_in_every_operation(): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();

        foreach (AccessMatrix::rules() as $key => $rule) {
            if ($rule->outcomes === null || ! str_contains($key, '{barberia}')) {
                continue;
            }

            [$method, $template] = explode(' ', $key, 2);

            foreach (['collaborator', 'assigned_collaborator'] as $actor) {
                $response = $this->sendAs($actor, $method, $this->addressOf($template, $this->puraNavaja, $this->resources), $this->payloadOf($key));

                $this->assertSame(409, $response->getStatusCode(), "{$key} as {$actor}");
                $this->assertStringEndsWith(self::BLOCKED_TYPE, (string) $response->json('type'), "{$key} as {$actor}");
            }
        }
    }

    /** The public routes of the barbershop answer `barberia-bloqueada` and offer no space; the files are static and still served (PL-08). */
    public function test_the_public_routes_answer_barbershop_blocked_and_offer_no_availability(): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();
        $availability = "/api/v1/barberias/{$this->puraNavaja}/disponibilidad?servicio={$this->resources['servicio']}&fecha=2030-03-05";

        foreach (["/api/v1/barberias/{$this->puraNavaja}/servicios", $availability, '/api/v1/enlaces/pura-navaja'] as $uri) {
            $response = $this->getJson($uri);

            $this->assertSame(409, $response->getStatusCode(), $uri);
            $this->assertStringEndsWith(self::BLOCKED_TYPE, (string) $response->json('type'), $uri);
            $this->assertArrayNotHasKey('data', (array) $response->json(), $uri);
            // Only the public link says which barbershop it is, with its name and city; any other route names nothing of it. Not even the link gives its id.
            $named = str_ends_with($uri, '/enlaces/pura-navaja');
            $this->assertStringNotContainsString($this->puraNavaja, (string) $response->getContent(), "{$uri} gives the barbershop away");
            $named || $this->assertStringNotContainsString('pura-navaja', (string) $response->getContent(), "{$uri} gives the barbershop away");
            $this->assertSame($named, $response->json('nombre') !== null && $response->json('ciudad') !== null, $uri);
            $this->assertSame(
                $named ? ['ciudad', 'detail', 'instance', 'nombre', 'status', 'title', 'type'] : ['detail', 'instance', 'status', 'title', 'type'],
                collect((array) $response->json())->keys()->sort()->values()->all(),
                "{$uri} brings more than it should",
            );
        }

        $this->assertNotSame(409, $this->getJson("/api/v1/archivos/barbershops/{$this->puraNavaja}/logo/inexistente.png")->getStatusCode(), 'The files of a blocked barbershop are still served.');
        $this->assertSame(200, $this->getJson('/api/v1/enlaces/fade-lab')->getStatusCode(), 'Another barbershop is not touched by the block.');
    }

    /** Unblocking restores the access on the very next request, with no cache in between (PL-11). */
    public function test_unblocking_restores_the_access_on_the_next_request(): void
    {
        $this->buildAccessScenario();
        $services = "/api/v1/barberias/{$this->puraNavaja}/servicios";
        $this->getJson($services)->assertOk();

        $this->blockPuraNavaja();
        $this->getJson($services)->assertStatus(409);
        $this->sendAs('owner', 'GET', "/api/v1/barberias/{$this->puraNavaja}/administracion/servicios")->assertStatus(409);

        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['blocked_at' => null]);

        $this->getJson($services)->assertOk();
        $this->sendAs('owner', 'GET', "/api/v1/barberias/{$this->puraNavaja}/administracion/servicios")->assertOk();
    }

    /**
     * The rent is the only thing of the barbershop the owner reaches while it is blocked. There is no route of the rent yet (the next issue adds
     * them), so the mechanism is shown on routes declared on purpose: `owner-rent` lets only the owner through, a collaborator and a customer get
     * `barberia-bloqueada` before the role filter, and a person without a role keeps the 404.
     */
    public function test_a_route_declared_for_the_rent_lets_only_the_owner_through_a_blocked_barbershop(): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();
        $rule = RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY)->whenBlocked(BlockedAccess::OwnerRent);
        $this->assertSame(BlockedAccess::OwnerRent, $rule->blocked);
        Route::middleware(['api', 'auth:sanctum', ScopeRequestToBarbershop::class.':member,owner-rent', RequireRole::class.':owner'])
            ->get('api/v1/barberias/{barberia}/prueba-alquiler', fn () => response()->json(['data' => ['cuotas' => []]]));
        Route::middleware(['api', 'auth:sanctum', ScopeRequestToBarbershop::class.':member,closed', RequireRole::class.':owner'])
            ->get('api/v1/barberias/{barberia}/prueba-cerrada', fn () => response()->json(['data' => []]));
        Route::getRoutes()->refreshNameLookups();

        $rent = "/api/v1/barberias/{$this->puraNavaja}/prueba-alquiler";
        $closed = "/api/v1/barberias/{$this->puraNavaja}/prueba-cerrada";

        $this->sendAs('owner', 'GET', $rent)->assertOk()->assertExactJson(['data' => ['cuotas' => []]]);
        $this->sendAs('owner', 'GET', $closed)->assertStatus(409);

        foreach (['collaborator', 'assigned_collaborator', 'customer'] as $actor) {
            $response = $this->sendAs($actor, 'GET', $rent);
            $this->assertSame(409, $response->getStatusCode(), $actor);
            $this->assertStringEndsWith(self::BLOCKED_TYPE, (string) $response->json('type'), $actor);
        }

        foreach (['foreign_owner', 'foreign_collaborator', 'platform_operator'] as $actor) {
            $this->assertSame(404, $this->sendAs($actor, 'GET', $rent)->getStatusCode(), "{$actor} learns of the block");
        }
    }

    /** The platform operator is not affected: their routes have no barbershop, and in one of a barbershop they get the 404 of anyone without a role. */
    public function test_the_platform_operator_is_not_affected_by_the_block(): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();

        $this->sendAs('platform_operator', 'GET', '/api/v1/plataforma/cuenta')->assertOk();
        $this->sendAs('platform_operator', 'GET', '/api/v1/plataforma/barberias')->assertOk();
        $this->sendAs('platform_operator', 'GET', "/api/v1/plataforma/barberias/{$this->puraNavaja}")->assertOk();
        $this->sendAs('platform_operator', 'GET', "/api/v1/barberias/{$this->puraNavaja}/administracion/servicios")->assertNotFound();
    }

    /** The block of one barbershop does not reach another: the same people, the same routes, Fade Lab. */
    public function test_the_block_of_one_barbershop_does_not_reach_another(): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();

        $this->sendAs('foreign_owner', 'GET', "/api/v1/barberias/{$this->fadeLab}/administracion/servicios")->assertOk();
        $this->sendAs('foreign_collaborator', 'GET', "/api/v1/barberias/{$this->fadeLab}/reservas")->assertOk();
    }

    /**
     * The barbershops of a person list the blocked one, with whether it is blocked and, for its customer, whether they have anything there (RF-43, PL-09).
     * Ana has a reservation and a row, Eva only a voucher, Ivo only a row, and Luis nothing; the owner and the collaborators are told the state and no activity.
     */
    public function test_the_list_of_barbershops_tells_the_block_and_the_activity_of_the_customer(): void
    {
        $this->buildAccessScenario();
        $this->scopeQueriesTo($this->puraNavaja);
        [$eva, $evaMembership] = $this->insertCustomer($this->puraNavaja, 'Eva Solano');
        $this->insertPurchasedVoucher($this->puraNavaja, $evaMembership, $this->resources['bono']);
        [$ivo, $ivoMembership] = $this->insertCustomer($this->puraNavaja, 'Ivo Mena');
        $this->insertWaitlistEntry($this->puraNavaja, $ivoMembership, $this->degradado);
        $this->scopeQueriesTo(null);

        foreach (['eva' => $eva, 'ivo' => $ivo] as $name => $account) {
            $this->tokens[$name] = UserModel::query()->findOrFail($account)->createToken('prueba')->plainTextToken;
        }

        $open = $this->sendAs('customer', 'GET', '/api/v1/mis-barberias')->assertOk()->json('data.0');
        $this->assertFalse($open['bloqueada']);
        $this->assertNull($open['tiene_actividad']);

        $this->blockPuraNavaja();

        foreach (['customer' => true, 'eva' => true, 'ivo' => true, 'other_customer' => false] as $actor => $hasActivity) {
            $list = $this->sendAs($actor, 'GET', '/api/v1/mis-barberias')->assertOk()->json('data');
            $this->assertCount(1, $list, "{$actor} loses the blocked barbershop from the list");
            $this->assertSame($this->puraNavaja, $list[0]['id'], $actor);
            $this->assertSame('cliente', $list[0]['rol'], $actor);
            $this->assertTrue($list[0]['bloqueada'], $actor);
            $this->assertSame($hasActivity, $list[0]['tiene_actividad'], "{$actor}: the access to Mis reservas");
        }

        foreach (['owner', 'collaborator'] as $actor) {
            $item = $this->sendAs($actor, 'GET', '/api/v1/mis-barberias')->assertOk()->json('data.0');
            $this->assertTrue($item['bloqueada'], $actor);
            $this->assertNull($item['tiene_actividad'], "{$actor} has no customer activity to tell");
        }
    }

    /**
     * The customer keeps what they already have in a blocked barbershop: they see their reservations and cancel one (PL-09), but cannot reschedule it.
     */
    public function test_the_customer_looks_after_their_reservation_but_cannot_move_it(): void
    {
        $this->buildAccessScenario();
        $this->blockPuraNavaja();
        $reservation = "/api/v1/barberias/{$this->puraNavaja}/reservas/{$this->resources['reserva']}";

        $this->assertCount(1, $this->sendAs('customer', 'GET', "/api/v1/barberias/{$this->puraNavaja}/mis-reservas")->assertOk()->json('data'));
        $this->sendAs('customer', 'GET', $reservation)->assertOk();
        $this->sendAs('customer', 'PATCH', $reservation, ['inicio' => '2030-03-05T14:00:00-06:00'])->assertStatus(409);
        $this->sendAs('customer', 'POST', "{$reservation}/cancelacion")->assertOk();
    }

    /**
     * What the matrix expects of an actor on a route while the barbershop is blocked: `through` when the declaration lets them reach the route (the
     * answer is then the usual one), a status when the middleware stops them first.
     */
    private function expectedFor(string $actor, RouteRule $rule, int|string $baseline): int|string
    {
        if ($baseline === 401) {
            return 401;
        }

        $role = self::ROLES[$actor] ?? null;
        $declaration = $rule->blocked ?? BlockedAccess::Closed;

        // A person without a role finds nothing in a route of the members, and the operator is never given a membership: their 404 comes first.
        if ($role === null && ($rule->kind !== RouteRule::FIRST_USE || $actor === 'platform_operator')) {
            return is_int($baseline) ? $baseline : 'through';
        }

        return $declaration->allows($role) ? 'through' : 409;
    }

    /** Block Pura Navaja the way the daily task of the rent does: only `blocked_at` changes. */
    private function blockPuraNavaja(): void
    {
        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['blocked_at' => '2030-03-01 00:10:00-06']);
    }
}
