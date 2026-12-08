<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class OpenApiContractTest extends TestCase
{
    private const string CONTRACT_PATH = 'openapi/v1.json';

    /** The versioned contract matches the one generated from the code. */
    public function test_versioned_contract_matches_the_code(): void
    {
        $generatedPath = storage_path('framework/testing/openapi.json');

        Artisan::call('scramble:export', ['--path' => $generatedPath]);

        $this->assertSame(
            File::json(base_path(self::CONTRACT_PATH)),
            File::json($generatedPath),
            'The contract is outdated. Run "composer openapi" and commit the result.',
        );
    }

    /** Error responses are documented as problem documents. */
    public function test_contract_documents_errors_as_problem_documents(): void
    {
        $contract = File::json(base_path(self::CONTRACT_PATH));

        $this->assertSame('3.1.0', $contract['openapi']);

        foreach ($contract['components']['responses'] as $response) {
            $this->assertSame(['application/problem+json'], array_keys($response['content']));
        }
    }

    /** A voucher lists its covered services as UUIDs and says whether it has sales (RF-26). */
    public function test_voucher_contract_types_its_services_and_sales_flag(): void
    {
        $voucher = File::json(base_path(self::CONTRACT_PATH))['components']['schemas']['Bono'];

        $this->assertSame(['type' => 'string', 'format' => 'uuid'], $voucher['properties']['servicios']['items']);
        $this->assertSame('boolean', $voucher['properties']['tiene_ventas']['type']);
        $this->assertContains('tiene_ventas', $voucher['required']);
    }

    /**
     * The blocked barbershop is declared where it can be answered, and the two gaps the operator screens left are closed: the 409 of the registration of
     * a barbershop and the schema of the installments of the detail (RF-59, PL-08).
     */
    public function test_contract_declares_the_blocked_barbershop_the_registration_conflict_and_the_installments(): void
    {
        $contract = File::json(base_path(self::CONTRACT_PATH));
        $blocked = '#/components/responses/BarbershopBlocked';

        $this->assertSame('Barbería no disponible', $contract['components']['responses']['BarbershopBlocked']['description']);
        $this->assertSame($blocked, $contract['paths']['/barberias/{barberia}/servicios']['get']['responses']['409']['$ref']);
        $this->assertSame($blocked, $contract['paths']['/barberias/{barberia}/disponibilidad']['get']['responses']['409']['$ref']);
        $this->assertSame('#/components/responses/BarbershopBlockedByLink', $contract['paths']['/enlaces/{enlace}']['get']['responses']['409']['$ref']);
        $link = $contract['components']['responses']['BarbershopBlockedByLink']['content']['application/problem+json']['schema'];
        $this->assertSame(['type', 'title', 'status', 'detail', 'instance', 'nombre', 'ciudad'], array_keys($link['properties']));
        $this->assertSame(['type', 'title', 'status', 'detail', 'instance', 'nombre', 'ciudad'], $link['required']);
        $this->assertSame($blocked, $contract['paths']['/barberias/{barberia}/reservas']['post']['responses']['409']['$ref']);
        $this->assertSame($blocked, $contract['paths']['/barberias/{barberia}/administracion/servicios']['get']['responses']['409']['$ref']);
        $this->assertArrayNotHasKey('409', $contract['paths']['/plataforma/barberias']['get']['responses'], 'The operator has no barbershop to be blocked.');
        $this->assertArrayNotHasKey('409', $contract['paths']['/archivos/barbershops/{barberia}/{carpeta}/{archivo}']['get']['responses'], 'The files are still served.');
        $this->assertSame('#/components/responses/Conflict', $contract['paths']['/plataforma/barberias']['post']['responses']['409']['$ref']);
        $this->assertSame('#/components/schemas/CuotaDeAlquiler', $contract['components']['schemas']['BarberiaDePlataformaConCuotas']['properties']['cuotas']['items']['$ref']);
        $this->assertSame(['vence', 'monto', 'estado'], $contract['components']['schemas']['CuotaDeAlquiler']['required']);
        $this->assertSame(['bloqueada', 'tiene_actividad'], array_values(array_intersect(['bloqueada', 'tiene_actividad'], array_keys($contract['components']['schemas']['MiBarberia']['properties']))));
    }

    /** The rent of the owner types its installments and says how the platform charges it; its payment says until when it is reused (RF-59). */
    public function test_contract_types_the_rent_installments_its_gateway_and_the_validity_of_its_payment(): void
    {
        $schemas = File::json(base_path(self::CONTRACT_PATH))['components']['schemas'];
        $rent = $schemas['AlquilerDeLaBarberia'];
        $payment = $schemas['PagoDeAlquiler'];

        $this->assertSame('#/components/schemas/CuotaDeAlquiler', $rent['properties']['cuotas']['items']['$ref']);
        $this->assertSame('string', $rent['properties']['pasarela']['type']);
        $this->assertSame(['type' => 'string'], $rent['properties']['metodos_de_pago']['items']);
        $this->assertSame(['meses_pendientes', 'monto_pendiente', 'puede_pagar', 'cuotas', 'pasarela', 'metodos_de_pago'], $rent['required']);
        $this->assertSame(['string', 'null'], $payment['properties']['vence_el']['type']);
        $this->assertContains('vence_el', $payment['required']);
    }

    /** The interactive documentation and its document are published. */
    public function test_interactive_documentation_is_published(): void
    {
        $this->get('/docs/api')->assertOk();
        $this->getJson('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'BarberHub API');
    }
}
