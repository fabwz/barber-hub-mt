<?php

declare(strict_types=1);

namespace Tests\Feature\Availability\Slots;

use Database\Seeders\DemoBarbershopSeeder;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Src\Shared\Domain\Contracts\Clock;
use Src\Shared\Infrastructure\Tenancy\BarbershopTransaction;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\TestCase;

/**
 * The availability of a service reads the staff once per request (#315): the names and the shifts come from the same
 * four reads of Collaborators. It uses the demo barbershops. Today is Friday 1 March 2030, 8:00; Tuesday 5 March is a
 * working day in both.
 */
final class StaffReadOncePerRequestTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string PURA_NAVAJA = '0192f0c4-0000-7000-8000-00000000b001';

    private const string FADE_LAB = '0192f0c4-0000-7000-8000-00000000b002';

    private const string TUESDAY = '2030-03-05';

    /** The tables that hold the staff of a barbershop. */
    private const array STAFF_TABLES = ['collaborators', 'collaborator_services', 'collaborator_shifts', 'collaborator_breaks'];

    /** Seed the demo barbershops and fix the clock. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Clock::class, new class implements Clock
        {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2030-03-01 08:00:00', new DateTimeZone('America/Costa_Rica'));
            }
        });
        $this->seed(DemoBarbershopSeeder::class);
    }

    /** Each table of the staff is read exactly once, however many times the use cases ask for the staff of the service. */
    public function test_each_staff_table_is_read_once_in_the_request(): void
    {
        $reads = $this->readsOf(fn () => $this->getJson($this->url(self::PURA_NAVAJA, $this->serviceId(self::PURA_NAVAJA, 'Corte clásico')))->assertOk());

        foreach (self::STAFF_TABLES as $table) {
            $this->assertSame(1, $reads[$table], "{$table} was read {$reads[$table]} times");
        }
    }

    /** The answer lists the same barbers and spaces that the two separate reads gave. */
    public function test_the_answer_has_the_same_barbers_and_spaces(): void
    {
        $response = $this->getJson($this->url(self::PURA_NAVAJA, $this->serviceId(self::PURA_NAVAJA, 'Corte clásico')))->assertOk();

        $this->assertSame(['Mauricio Solano', 'Daniela Vargas', 'Kevin Mora'], array_column($response->json('data.barberos'), 'nombre'));
        // Counted, with the first start and the last end, as the answer was before the staff was read once.
        $this->assertSame([[32, '09:00', '18:45'], [28, '10:00', '18:45'], [25, '09:00', '16:45']], array_map(
            fn (array $group): array => [count($group['espacios']), $this->firstStart($group['espacios']), $this->lastEnd($group['espacios'])],
            $response->json('data.barberos'),
        ));
    }

    /** Two requests in a row to different barbershops read their own staff: nothing is kept from one to the other. */
    public function test_a_request_does_not_reuse_what_another_barbershop_read(): void
    {
        $pura = $this->getJson($this->url(self::PURA_NAVAJA, $this->serviceId(self::PURA_NAVAJA, 'Degradado')))->assertOk();
        $fade = $this->getJson($this->url(self::FADE_LAB, $this->serviceId(self::FADE_LAB, 'Degradado')))->assertOk();

        $this->assertSame(['Mauricio Solano', 'Daniela Vargas', 'Kevin Mora'], array_column($pura->json('data.barberos'), 'nombre'));
        $this->assertSame(['Valeria Campos'], array_column($fade->json('data.barberos'), 'nombre'));
        $this->assertEmpty(array_intersect(array_column($pura->json('data.barberos'), 'id'), array_column($fade->json('data.barberos'), 'id')));
    }

    /** The memory is dropped with the request: the next one reads the four tables again. */
    public function test_the_next_request_reads_the_staff_again(): void
    {
        $service = $this->serviceId(self::PURA_NAVAJA, 'Corte clásico');
        $this->readsOf(fn () => $this->getJson($this->url(self::PURA_NAVAJA, $service))->assertOk());

        $this->app->forgetScopedInstances();
        $reads = $this->readsOf(fn () => $this->getJson($this->url(self::PURA_NAVAJA, $service))->assertOk());

        foreach (self::STAFF_TABLES as $table) {
            $this->assertSame(1, $reads[$table]);
        }
    }

    /**
     * Run the call and count the queries that start from each staff table.
     *
     * @return array<string, int>
     */
    private function readsOf(callable $call): array
    {
        $reads = array_fill_keys(self::STAFF_TABLES, 0);
        DB::listen(function (QueryExecuted $query) use (&$reads): void {
            if (preg_match('/^select .*? from "(\w+)"/i', $query->sql, $match) === 1 && isset($reads[$match[1]])) {
                $reads[$match[1]]++;
            }
        });

        $call();

        return $reads;
    }

    private function serviceId(string $barbershopId, string $name): string
    {
        $this->app->make(BarbershopTransaction::class)->scope($barbershopId);

        return (string) DB::table('services')->where('barbershop_id', $barbershopId)->where('name', $name)->value('id');
    }

    private function url(string $barbershopId, string $serviceId): string
    {
        return "/api/v1/barberias/{$barbershopId}/disponibilidad?".http_build_query(['servicio' => $serviceId, 'fecha' => self::TUESDAY]);
    }

    /** @param list<array{inicio: string, fin: string}> $spaces */
    private function firstStart(array $spaces): string
    {
        return substr($spaces[0]['inicio'], 11, 5);
    }

    /** @param list<array{inicio: string, fin: string}> $spaces */
    private function lastEnd(array $spaces): string
    {
        $end = '';

        foreach ($spaces as $space) {
            $end = $space['fin'];
        }

        return substr($end, 11, 5);
    }
}
