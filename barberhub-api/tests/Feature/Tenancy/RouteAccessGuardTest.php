<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Src\Identity\Users\Infrastructure\Http\Middleware\RequirePlatformOperator;
use Src\Shared\Domain\ValueObjects\BlockedAccess;
use Src\Shared\Infrastructure\Http\Middleware\RequireRole;
use Src\Shared\Infrastructure\Tenancy\ScopeRequestToBarbershop;
use Src\Shared\Monitoring\Infrastructure\Http\Middleware\RequireMonitoringCredentials;
use Tests\Support\Tenancy\AccessAudit;
use Tests\Support\Tenancy\AccessMatrix;
use Tests\Support\Tenancy\RouteRule;
use Tests\TestCase;

/**
 * A route that nobody wrote in the permission matrix fails here, so a new operation cannot reach the CI unprotected or open
 * by accident (RF-42, UP-02). No database is needed: it reads the router.
 */
final class RouteAccessGuardTest extends TestCase
{
    /** Every route of the application has a rule, every rule has a route and the middleware of each route is the one its rule demands. */
    public function test_every_route_has_a_rule_and_the_middleware_it_demands(): void
    {
        $this->assertSame([], AccessAudit::violations(Route::getRoutes(), AccessMatrix::rules()));
    }

    /** The guard sees a route nobody classified. */
    public function test_a_route_without_a_rule_is_reported(): void
    {
        $routes = new RouteCollection;
        $routes->add(Route::get('api/v1/barberias/{barberia}/secretos', fn (): string => 'x')->middleware(['auth:sanctum', 'barbershop']));

        $violations = AccessAudit::violations($routes, []);

        $this->assertSame(['GET api/v1/barberias/{barberia}/secretos: is not in the AccessMatrix, so nobody decided who may call it'], $violations);
    }

    /** The guard sees a rule whose route was removed or renamed. */
    public function test_a_rule_without_a_route_is_reported(): void
    {
        $violations = AccessAudit::violations(new RouteCollection, ['GET api/v1/fantasma' => RouteRule::public('Prueba.')]);

        $this->assertSame(['GET api/v1/fantasma: is in the AccessMatrix but no route answers it'], $violations);
    }

    /** The guard sees a route that demands less than its rule says: no session, no membership, or a wider role filter. */
    public function test_a_route_with_less_middleware_than_its_rule_is_reported(): void
    {
        $role = ScopeRequestToBarbershop::class.':member,closed';
        $routes = new RouteCollection;
        $routes->add(Route::post('api/v1/barberias/{barberia}/dinero', fn (): string => 'x')->middleware([$role, RequireRole::class.':owner']));
        $routes->add(Route::post('api/v1/barberias/{barberia}/mas', fn (): string => 'x')->middleware(['auth:sanctum', $role, RequireRole::class.':owner,collaborator']));
        $routes->add(Route::get('api/v1/abierta', fn (): string => 'x')->middleware('auth:sanctum'));

        $violations = AccessAudit::violations($routes, [
            'POST api/v1/barberias/{barberia}/dinero' => RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY)->whenBlocked(BlockedAccess::Closed),
            'POST api/v1/barberias/{barberia}/mas' => RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY)->whenBlocked(BlockedAccess::Closed),
            'GET api/v1/abierta' => RouteRule::public('Prueba.'),
        ]);

        $this->assertSame([
            'POST api/v1/barberias/{barberia}/dinero: is declared role but has no session middleware (auth:sanctum)',
            'POST api/v1/barberias/{barberia}/mas: is declared for [owner] but its role filter is [owner, collaborator]',
            'GET api/v1/abierta: is declared public and outside any barbershop but its middleware is different',
        ], $violations);
    }

    /**
     * The guard sees a route of a barbershop that does not say what it lets through while the barbershop is blocked, in its rule or in its
     * middleware, or that says one thing in each (RF-59, PL-08).
     */
    public function test_a_route_that_does_not_declare_its_behavior_when_blocked_is_reported(): void
    {
        $scope = ScopeRequestToBarbershop::class;
        $owner = RequireRole::class.':owner';
        $routes = new RouteCollection;
        $routes->add(Route::get('api/v1/barberias/{barberia}/sin-regla', fn (): string => 'x')->middleware(['auth:sanctum', $scope.':member,closed', $owner]));
        $routes->add(Route::get('api/v1/barberias/{barberia}/sin-ruta', fn (): string => 'x')->middleware(['auth:sanctum', $scope, $owner]));
        $routes->add(Route::get('api/v1/barberias/{barberia}/distinta', fn (): string => 'x')->middleware(['auth:sanctum', $scope.':member,owner-rent', $owner]));
        $routes->add(Route::get('api/v1/barberias/{barberia}/publica', fn (): string => 'x')->middleware($scope.':public'));
        $routes->add(Route::get('api/v1/barberias/{barberia}/bien', fn (): string => 'x')->middleware(['auth:sanctum', $scope.':member,owner-rent', $owner]));

        $violations = AccessAudit::violations($routes, [
            'GET api/v1/barberias/{barberia}/sin-regla' => RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY),
            'GET api/v1/barberias/{barberia}/sin-ruta' => RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY)->whenBlocked(BlockedAccess::Closed),
            'GET api/v1/barberias/{barberia}/distinta' => RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY)->whenBlocked(BlockedAccess::Closed),
            'GET api/v1/barberias/{barberia}/publica' => RouteRule::public('Prueba.', scoped: true)->whenBlocked(BlockedAccess::Closed),
            'GET api/v1/barberias/{barberia}/bien' => RouteRule::role(['owner'], AccessMatrix::OWNER_ONLY)->whenBlocked(BlockedAccess::OwnerRent),
        ]);

        $this->assertSame([
            'GET api/v1/barberias/{barberia}/sin-regla: does not declare what it lets through while its barbershop is blocked (whenBlocked)',
            'GET api/v1/barberias/{barberia}/sin-ruta: its barbershop middleware does not say what it lets through while the barbershop is blocked (expected closed)',
            'GET api/v1/barberias/{barberia}/distinta: lets through [owner-rent] while its barbershop is blocked but its rule declares [closed]',
            'GET api/v1/barberias/{barberia}/publica: its barbershop middleware does not say what it lets through while the barbershop is blocked (expected closed)',
        ], $violations);
    }

    /** A platform route must pass through its credentials middleware and through nothing of a barbershop or of a session. */
    public function test_a_platform_route_with_the_wrong_middleware_is_reported(): void
    {
        $routes = new RouteCollection;
        $routes->add(Route::get('monitoreo', fn (): string => 'x'));
        $routes->add(Route::get('privado', fn (): string => 'x')->middleware([RequireMonitoringCredentials::class, 'auth:sanctum']));
        $routes->add(Route::get('con-rol', fn (): string => 'x')->middleware([RequireMonitoringCredentials::class, ScopeRequestToBarbershop::class, RequireRole::class.':owner']));
        $routes->add(Route::get('bien', fn (): string => 'x')->middleware(RequireMonitoringCredentials::class));

        $violations = AccessAudit::violations($routes, [
            'GET monitoreo' => RouteRule::platform('Prueba.'),
            'GET privado' => RouteRule::platform('Prueba.'),
            'GET con-rol' => RouteRule::platform('Prueba.'),
            'GET bien' => RouteRule::platform('Prueba.'),
        ]);

        $this->assertSame([
            'GET monitoreo: is declared platform but does not pass through the credentials middleware of the platform',
            'GET privado: is declared platform but has the session, barbershop or role middleware',
            'GET con-rol: is declared platform but has the session, barbershop or role middleware',
        ], $violations);
    }

    /** A route of the operator must have a session and the operator middleware, no barbershop and no role, and live under `plataforma`. */
    public function test_an_operator_route_with_the_wrong_middleware_is_reported(): void
    {
        $operator = RequirePlatformOperator::class;
        $routes = new RouteCollection;
        $routes->add(Route::get('api/v1/plataforma/sin-operador', fn (): string => 'x')->middleware('auth:sanctum'));
        $routes->add(Route::get('api/v1/plataforma/con-barberia/{barberia}', fn (): string => 'x')->middleware(['auth:sanctum', $operator, ScopeRequestToBarbershop::class]));
        $routes->add(Route::get('api/v1/fuera', fn (): string => 'x')->middleware(['auth:sanctum', $operator]));
        $routes->add(Route::get('api/v1/plataforma/bien', fn (): string => 'x')->middleware(['auth:sanctum', $operator]));

        $note = 'Prueba.';
        $violations = AccessAudit::violations($routes, [
            'GET api/v1/plataforma/sin-operador' => RouteRule::operator($note),
            'GET api/v1/plataforma/con-barberia/{barberia}' => RouteRule::operator($note),
            'GET api/v1/fuera' => RouteRule::operator($note),
            'GET api/v1/plataforma/bien' => RouteRule::operator($note),
        ]);

        $this->assertSame([
            'GET api/v1/plataforma/sin-operador: is declared operator but does not pass through the platform operator middleware',
            'GET api/v1/plataforma/con-barberia/{barberia}: is declared operator but has the barbershop or role middleware',
            'GET api/v1/plataforma/con-barberia/{barberia}: is declared operator but is not a route under plataforma without a barbershop',
            'GET api/v1/fuera: is declared operator but is not a route under plataforma without a barbershop',
        ], $violations);
    }

    /** Every profile answers for the nine kinds of person, so the matrix test tries all of them. */
    public function test_every_profile_covers_every_actor(): void
    {
        foreach (AccessMatrix::OUTCOMES as $profile => $outcomes) {
            $this->assertCount(count(AccessMatrix::ACTORS), $outcomes, "The profile {$profile} does not answer for every actor.");
            $this->assertSame(401, $outcomes[0], "The profile {$profile} must refuse the person without a session with 401.");
        }
    }

    /** The permission matrix of docs/ lists every route of the matrix, so the document cannot fall behind the code. */
    public function test_the_documented_matrix_lists_every_route(): void
    {
        $document = (string) file_get_contents(base_path('../docs/permissions.md'));
        $missing = array_filter(array_keys(AccessMatrix::rules()), fn (string $key): bool => ! str_contains($document, "`{$key}`"));

        $this->assertSame([], array_values($missing), 'docs/permissions.md lacks these routes.');
    }
}
