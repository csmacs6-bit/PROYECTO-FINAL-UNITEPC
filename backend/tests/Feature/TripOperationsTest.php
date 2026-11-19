<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TripOperationsTest extends TestCase
{
    use RefreshDatabase;

    private array $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        DB::table('usuarios')->insert(['fullName' => 'Admin', 'username' => 'admin', 'password' => Hash::make('secure123'), 'role' => 'Administrador', 'status' => 'Activo']);
        $this->withToken($this->postJson('/api/login', ['username' => 'admin', 'password' => 'secure123'])->json('token'));
        $this->postJson('/api/clientes', ['name' => 'COBOCE R.L.', 'nit' => '111', 'phone' => '70000000', 'address' => 'Cochabamba', 'contact' => 'Ana'])->assertCreated();
        $this->postJson('/api/clientes', ['name' => 'Cliente retorno', 'nit' => '222', 'phone' => '70000000', 'address' => 'La Paz', 'contact' => 'Juan'])->assertCreated();
        $this->postJson('/api/camiones', ['plate' => 'ABC123', 'brand' => 'Volvo', 'model' => 'FH', 'year' => 2020, 'vehicleType' => 'Camión', 'capacity' => 30, 'status' => 'Disponible'])->assertCreated();
        $this->postJson('/api/conductores', ['name' => 'Juan', 'identity' => '123', 'license' => '123', 'category' => 'C', 'expiresAt' => '2030-01-01', 'phone' => '70000000', 'status' => 'Activo'])->assertCreated();
        $this->postJson('/api/cargas', ['description' => 'Cemento', 'type' => 'General', 'weight' => 20, 'origin' => 'Cochabamba', 'destination' => 'La Paz', 'client_id' => 1, 'freight' => 5000, 'departureDate' => '2026-11-01', 'status' => 'Programada'])->assertCreated();
        $this->trip = ['description' => 'Viaje COBOCE', 'client_id' => 1, 'cargo_id' => 1, 'truck_id' => 1, 'driver_id' => 1, 'origin' => 'Cochabamba', 'destination' => 'La Paz', 'date' => '2026-11-01', 'freight' => 5000, 'status' => 'En transito', 'fuel' => 1000, 'food' => 300, 'others' => 50, 'remissionNumber' => 'REM-001'];
        $this->postJson('/api/viajes', $this->trip)->assertCreated();
    }

    private function returnPayload(): array
    {
        return ['description' => 'Carga de retorno', 'type' => 'General', 'weight' => 15, 'origin' => 'La Paz', 'destination' => 'Cochabamba', 'client_id' => 2, 'freight' => 2500, 'departureDate' => '2026-11-03', 'outboundArrivalDate' => '2026-11-02'];
    }

    public function test_remission_return_and_collection_lifecycle(): void
    {
        $this->putJson('/api/viajes/1/remision', ['invoiced' => true])->assertUnprocessable();
        $this->putJson('/api/viajes/1/remision', ['paid' => true])->assertUnprocessable();
        $this->postJson('/api/viajes/1/retorno', [...$this->returnPayload(), 'fuel' => 9999, 'food' => 9999])->assertCreated()->assertJsonPath('data.status', 'En retorno');
        $this->assertDatabaseHas('viajes', ['id' => 1, 'fuel' => 1000, 'food' => 300, 'others' => 50, 'arrivalDate' => '2026-11-02', 'return_cargo_id' => 2]);
        $this->assertDatabaseHas('cargas', ['id' => 1, 'status' => 'Entregada']);
        $this->assertDatabaseHas('cargas', ['id' => 2, 'freight' => 2500, 'status' => 'En transito']);
        $this->assertDatabaseCount('viajes', 1);
        $this->assertDatabaseCount('combustible', 1);
        $this->postJson('/api/viajes/1/retorno', $this->returnPayload())->assertUnprocessable();
        $this->assertDatabaseCount('cargas', 2);
        $this->putJson('/api/viajes/1/remision', ['invoiced' => true])->assertOk()->assertJsonPath('data.status', 'En retorno');
        $this->putJson('/api/viajes/1', [...$this->trip, 'status' => 'En retorno', 'arrivalDate' => '2026-11-05'])->assertUnprocessable();
        $invoiceDate = DB::table('viajes')->value('invoicedAt');
        $this->assertNotNull($invoiceDate);
        $this->putJson('/api/viajes/1/remision', ['invoiced' => true])->assertOk()->assertJsonPath('data.invoicedAt', $invoiceDate);
        $this->putJson('/api/viajes/1/remision', ['paid' => true])->assertOk();
        $this->assertNotNull(DB::table('viajes')->value('paidAt'));
        $this->putJson('/api/viajes/1/remision', ['invoiced' => false])->assertUnprocessable();
        $this->putJson('/api/viajes/1', [...$this->trip, 'status' => 'En retorno', 'arrivalDate' => '2026-11-02', 'freight' => 6000])->assertUnprocessable();
        $this->deleteJson('/api/viajes/1')->assertUnprocessable();
        $this->deleteJson('/api/cargas/2')->assertConflict();
        $this->putJson('/api/viajes/1/regreso', ['returnedAt' => '2026-11-01'])->assertUnprocessable();
        $this->putJson('/api/viajes/1/regreso', ['returnedAt' => '2026-11-04'])->assertOk()->assertJsonPath('data.status', 'Completado');
        $this->assertDatabaseHas('cargas', ['id' => 2, 'arrivalDate' => '2026-11-04', 'status' => 'Entregada']);
        $this->putJson('/api/fletes/2/cobro', ['paymentStatus' => 'Cobrado', 'paidAt' => '2026-11-05'])->assertOk();
        $this->putJson('/api/viajes/1/remision', ['paid' => false])->assertOk()->assertJsonPath('data.paidAt', null);
        $this->assertDatabaseHas('cargas', ['id' => 2, 'paymentStatus' => 'Cobrado']);
        $this->putJson('/api/viajes/1/remision', ['invoiced' => false])->assertOk()->assertJsonPath('data.invoicedAt', null);
        $this->putJson('/api/viajes/1/remision', ['invoiced' => false, 'paid' => true])->assertUnprocessable();
    }

    public function test_invalid_return_does_not_create_partial_records_and_remissions_are_unique(): void
    {
        foreach ([['weight' => 31], ['client_id' => 999], ['destination' => 'Santa Cruz'], ['outboundArrivalDate' => '2026-10-31'], ['departureDate' => '2026-11-01']] as $invalid) {
            $this->postJson('/api/viajes/1/retorno', [...$this->returnPayload(), ...$invalid])->assertUnprocessable();
        }
        $this->assertDatabaseCount('cargas', 1);
        $this->assertDatabaseHas('viajes', ['id' => 1, 'status' => 'En transito', 'return_cargo_id' => null]);
        $this->postJson('/api/viajes', $this->trip)->assertUnprocessable()->assertJsonValidationErrors('remissionNumber');
        $this->postJson('/api/viajes', [...$this->trip, 'remissionNumber' => 'REM-002'])->assertCreated();
        $this->putJson('/api/viajes/2/remision', ['remissionNumber' => 'REM-001'])->assertUnprocessable();
        $this->putJson('/api/viajes/1/regreso', ['returnedAt' => '2026-11-04'])->assertUnprocessable();
        $this->putJson('/api/viajes/1', [...$this->trip, 'status' => 'En retorno', 'arrivalDate' => '2026-11-02'])->assertUnprocessable();
    }

    public function test_historical_payment_is_assigned_explicitly_without_changing_its_date(): void
    {
        $this->postJson('/api/viajes/1/retorno', $this->returnPayload())->assertCreated();
        $this->putJson('/api/fletes/1/cobro', ['paymentStatus' => 'Cobrado', 'paidAt' => '2026-11-04'])->assertOk();
        $this->putJson('/api/viajes/1/remision', ['invoiced' => true])->assertOk();
        $this->putJson('/api/viajes/1/remision', ['paid' => true, 'useLegacyPayment' => true])->assertOk()->assertJsonPath('data.paidAt', '2026-11-04');
        $this->assertDatabaseHas('viajes', ['id' => 1, 'legacyPaidAmount' => 5000]);
        $this->putJson('/api/fletes/1/cobro', ['paymentStatus' => 'Pendiente'])->assertUnprocessable();
        $this->postJson('/api/viajes', [...$this->trip, 'remissionNumber' => 'REM-002', 'arrivalDate' => '2026-11-02', 'status' => 'Completado'])->assertCreated();
        $this->putJson('/api/viajes/2/remision', ['invoiced' => true])->assertOk();
        $this->putJson('/api/viajes/2/remision', ['paid' => true, 'useLegacyPayment' => true])->assertUnprocessable();
        $this->assertDatabaseHas('viajes', ['id' => 2, 'paidAt' => null, 'legacyPaidAmount' => 0]);
        $this->putJson('/api/viajes/1/remision', ['paid' => false])->assertOk()->assertJsonPath('data.paidAt', null);
        $this->assertDatabaseHas('viajes', ['id' => 1, 'legacyPaidAmount' => 0]);
        $this->putJson('/api/viajes/2/remision', ['paid' => true, 'useLegacyPayment' => true])->assertOk()->assertJsonPath('data.paidAt', '2026-11-04');
        $this->assertDatabaseHas('cargas', ['id' => 1, 'paymentStatus' => 'Cobrado', 'paidAt' => '2026-11-04']);
    }

    public function test_other_clients_and_unauthenticated_writes_are_rejected(): void
    {
        $this->postJson('/api/cargas', ['description' => 'Otra carga', 'type' => 'General', 'weight' => 10, 'origin' => 'Cochabamba', 'destination' => 'La Paz', 'client_id' => 2, 'freight' => 1000, 'departureDate' => '2026-11-01', 'status' => 'Programada'])->assertCreated();
        $this->postJson('/api/viajes', [...$this->trip, 'client_id' => 2, 'cargo_id' => 2, 'remissionNumber' => null])->assertCreated();
        $this->putJson('/api/viajes/2/remision', ['remissionNumber' => 'INVALID'])->assertUnprocessable();
        $this->withToken('invalid-test-token');
        $this->putJson('/api/viajes/1/remision', ['paid' => true])->assertUnauthorized();
        $this->postJson('/api/viajes/1/retorno', $this->returnPayload())->assertUnauthorized();
        $this->putJson('/api/viajes/1/regreso', ['returnedAt' => '2026-11-04'])->assertUnauthorized();
        $this->putJson('/api/viajes/1/entrega', ['arrivalDate' => '2026-11-02'])->assertUnauthorized();
        $this->postJson('/api/viajes/1/retorno-simple', [])->assertUnauthorized();
        $this->putJson('/api/viajes/1/sin-carga', ['returnedAt' => '2026-11-04'])->assertUnauthorized();
    }

    public function test_existing_trip_fuel_gets_liters_without_changing_manual_loads_or_paid_amount(): void
    {
        DB::table('combustible')->where('initial_trip_id', 1)->update(['price' => null, 'liters' => null]);
        $manual = $this->postJson('/api/combustible', ['date' => '2026-11-01', 'truck_id' => 1, 'trip_id' => 1, 'liters' => 100, 'price' => 3.74, 'odometer' => 10000, 'location' => 'Estación'])->assertCreated()->json('data.id');
        $migration = require database_path('migrations/2026_11_08_000001_calculate_trip_fuel_liters.php');
        $migration->up();
        $this->assertDatabaseHas('combustible', ['initial_trip_id' => 1, 'amount' => 1000, 'price' => 17.95, 'liters' => 55.71]);
        $this->assertDatabaseHas('combustible', ['id' => $manual, 'price' => 3.74, 'liters' => 100]);
        $migration->up();
        $this->assertDatabaseCount('combustible', 2);
    }

    public function test_operational_reset_backs_up_records_and_preserves_registration_data(): void
    {
        $this->postJson('/api/viajes/1/retorno', $this->returnPayload())->assertCreated();
        DB::table('camiones')->where('id', 1)->update(['status' => 'En transito']);
        DB::table('cargas')->where('id', 1)->update(['paymentStatus' => 'Cobrado', 'paidAt' => '2026-11-03']);
        $this->postJson('/api/mantenimiento', ['truck_id' => 1, 'description' => 'Aceite', 'type' => 'Preventivo', 'date' => '2026-11-01', 'odometer' => 10000, 'cost' => 200, 'workshop' => 'Taller', 'status' => 'Realizado'])->assertCreated();
        $directory = storage_path('framework/testing/reset-'.bin2hex(random_bytes(4)));
        $result = (new \App\Services\OperationalReset())->run($directory);
        try {
            $this->assertFileExists($result['backup']);
            $backup = json_decode(file_get_contents($result['backup']), true);
            $this->assertCount(1, $backup['tables']['viajes']);
            $this->assertCount(1, $backup['tables']['combustible']);
            $this->assertCount(1, $backup['tables']['mantenimiento']);
            $this->assertEquals(17.95, $backup['fuelPricing']['dieselPricePerLiter']);
            foreach (['viajes', 'combustible', 'mantenimiento'] as $table) $this->assertDatabaseCount($table, 0);
            $this->assertDatabaseCount('camiones', 1);
            $this->assertDatabaseCount('cargas', 2);
            $this->assertDatabaseCount('clientes', 2);
            $this->assertDatabaseCount('conductores', 1);
            $this->assertDatabaseCount('usuarios', 1);
            $this->assertDatabaseHas('camiones', ['id' => 1, 'plate' => 'ABC123', 'status' => 'Disponible']);
            $this->assertDatabaseHas('cargas', ['id' => 1, 'description' => 'Cemento', 'freight' => 5000, 'status' => 'Programada', 'paymentStatus' => 'Pendiente', 'paidAt' => null]);
            $this->assertDatabaseHas('cargas', ['id' => 2, 'description' => 'Carga de retorno', 'freight' => 2500, 'status' => 'Programada']);
        } finally {
            unlink($result['backup']);
            rmdir($directory);
        }
    }

    public function test_simple_return_finishes_trip_and_creates_an_unpaid_freight_with_five_fields(): void
    {
        $return = ['client_id' => 2, 'description' => 'Fierro', 'origin' => 'La Paz', 'freight' => 6500, 'returnedAt' => '2026-11-04'];
        $this->postJson('/api/viajes/1/retorno-simple', $return)->assertUnprocessable();
        $this->putJson('/api/viajes/1/entrega', ['arrivalDate' => '2026-10-31'])->assertUnprocessable();
        $this->putJson('/api/viajes/1/entrega', ['arrivalDate' => '2026-11-02'])->assertOk()->assertJsonPath('data.status', 'Pendiente de retorno');
        $this->assertDatabaseCount('cargas', 1);
        $this->assertDatabaseHas('cargas', ['id' => 1, 'status' => 'Entregada', 'arrivalDate' => '2026-11-02']);
        $this->putJson('/api/viajes/1/remision', ['invoiced' => true])->assertOk();
        $this->postJson('/api/viajes/1/retorno-simple', [...$return, 'returnedAt' => '2026-11-01'])->assertUnprocessable();
        $this->postJson('/api/viajes/1/retorno-simple', [...$return, 'freight' => -1])->assertUnprocessable()->assertJsonValidationErrors('freight');
        $this->postJson('/api/viajes/1/retorno-simple', [...$return, 'fuel' => 9999, 'food' => 9999])->assertCreated()->assertJsonPath('data.status', 'Completado');
        $this->assertDatabaseHas('viajes', ['id' => 1, 'returnedAt' => '2026-11-04', 'return_cargo_id' => 2, 'fuel' => 1000, 'food' => 300]);
        $this->assertDatabaseHas('cargas', ['id' => 2, 'client_id' => 2, 'description' => 'Fierro', 'destination' => 'Cochabamba', 'freight' => 6500, 'arrivalDate' => '2026-11-04', 'departureDate' => null, 'weight' => null, 'status' => 'Entregada', 'paymentStatus' => 'Pendiente', 'paidAt' => null]);
        $this->assertDatabaseCount('combustible', 1);
        $this->postJson('/api/viajes/1/retorno-simple', $return)->assertUnprocessable();
        $this->putJson('/api/viajes/1/sin-carga', ['returnedAt' => '2026-11-04'])->assertUnprocessable();
        $this->putJson('/api/viajes/1/entrega', ['arrivalDate' => '2026-11-02'])->assertUnprocessable();
        $this->putJson('/api/cargas/2', ['client_id' => 2, 'description' => 'Fierro de retorno', 'origin' => 'La Paz', 'destination' => 'Cochabamba', 'freight' => 6500, 'type' => 'Retorno', 'weight' => null, 'departureDate' => null, 'arrivalDate' => '2026-11-04', 'status' => 'Entregada'])->assertOk();
        $this->putJson('/api/fletes/2/cobro', ['paymentStatus' => 'Cobrado', 'paidAt' => '2026-11-05'])->assertOk();
    }

    public function test_returning_empty_finishes_trip_without_creating_a_freight(): void
    {
        $this->putJson('/api/viajes/1/sin-carga', ['returnedAt' => '2026-11-04'])->assertUnprocessable();
        $this->putJson('/api/viajes/1/entrega', ['arrivalDate' => '2026-11-02'])->assertOk();
        $this->putJson('/api/viajes/1/sin-carga', ['returnedAt' => '2026-11-01'])->assertUnprocessable();
        $this->putJson('/api/viajes/1/sin-carga', ['returnedAt' => '2026-11-04'])->assertOk()->assertJsonPath('data.status', 'Completado');
        $this->assertDatabaseHas('viajes', ['id' => 1, 'returnedAt' => '2026-11-04', 'return_cargo_id' => null, 'fuel' => 1000, 'food' => 300]);
        $this->assertDatabaseCount('cargas', 1);
        $this->assertDatabaseCount('combustible', 1);
        $this->putJson('/api/viajes/1/sin-carga', ['returnedAt' => '2026-11-04'])->assertUnprocessable();
        $this->putJson('/api/viajes/1', [...$this->trip, 'arrivalDate' => '2026-11-02'])->assertUnprocessable();
    }
}
