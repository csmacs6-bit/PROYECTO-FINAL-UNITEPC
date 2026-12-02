<?php

namespace Tests\Feature;

use App\Http\Middleware\TransportAccess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GpsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.protrack' => ['account' => 'gps-test', 'password' => 'test-secret', 'imei' => '123456789012345', 'label' => 'Camión de prueba']]);
        $store = Cache::store('array');
        Cache::shouldReceive('store')->with('file')->andReturn($store);
        Cache::shouldReceive('driver')->andReturn($store);
        Http::preventStrayRequests();
    }

    private function endpoint()
    {
        $this->withoutMiddleware(TransportAccess::class);
        return $this->getJson('/api/gps/location');
    }

    private function fake(array $overrides = []): void
    {
        Http::fake([
            'api.protrack365.com/api/authorization*' => Http::response(['code' => 0, 'record' => ['access_token' => 'private-test-token']]),
            'api.protrack365.com/api/track*' => Http::response(['code' => 0, 'record' => [array_merge([
                'imei' => '123456789012345', 'latitude' => -17.4, 'longitude' => -66.1,
                'gpstime' => time(), 'hearttime' => time(), 'datastatus' => 2, 'speed' => 32, 'accstatus' => 1,
            ], $overrides)]]),
        ]);
    }

    public function test_shared_link_works_without_api_credentials(): void
    {
        $url = 'https://www.protrack365.com/page/share.jsp?mapType=google&token=test-token';
        config(['services.protrack.share_url' => $url, 'services.protrack.password' => '']);
        $this->endpoint()->assertOk()->assertJsonPath('share_url', $url)->assertJsonPath('data', null)
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertNothingSent();
    }

    public function test_shared_link_still_requires_login(): void
    {
        config(['services.protrack.share_url' => 'https://www.protrack365.com/page/share.jsp?token=test-token']);
        $this->getJson('/api/gps/location')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_invalid_share_destination_is_rejected(): void
    {
        config(['services.protrack.share_url' => 'https://example.com/page/share.jsp']);
        $this->endpoint()->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_requires_login(): void
    {
        $this->getJson('/api/gps/location')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_missing_configuration_does_not_contact_provider(): void
    {
        config(['services.protrack.password' => '']);
        $this->endpoint()->assertStatus(503)->assertJsonPath('message', 'Configura el usuario, contraseña e IMEI de Protrack en el backend.');
        Http::assertNothingSent();
    }

    public function test_location_signs_authentication_and_caches_without_exposing_secrets(): void
    {
        $this->fake();
        $result = $this->endpoint()->assertOk()->assertJsonPath('data.latitude', -17.4)
            ->assertJsonPath('data.speed', 32)->assertJsonPath('data.stale', false)
            ->assertJsonPath('data.engine', 'Encendido');
        $this->assertStringNotContainsString('private-test-token', $result->getContent());
        $this->assertStringNotContainsString('test-secret', $result->getContent());
        Http::assertSent(fn ($request) => str_contains($request->url(), '/authorization') && $request['signature'] === md5(md5('test-secret').$request['time']));
        $this->endpoint()->assertOk();
        Http::assertSentCount(2);
        $this->travel(20)->seconds();
        $this->endpoint()->assertOk();
        Http::assertSentCount(3); // Location refreshed, authentication reused.
    }

    public function test_old_position_is_explicitly_stale(): void
    {
        $this->fake(['gpstime' => time() - 600, 'datastatus' => 4]);
        $this->endpoint()->assertOk()->assertJsonPath('data.stale', true)->assertJsonPath('data.status', 'Desconectado');
    }

    public function test_invalid_coordinates_are_not_mapped(): void
    {
        $this->fake(['latitude' => 100]);
        $this->endpoint()->assertOk()->assertJsonPath('data.latitude', null)->assertJsonPath('data.longitude', null)->assertJsonPath('data.stale', true);
    }

    public function test_rejected_account_is_handled_without_leaking_provider_body(): void
    {
        Http::fake(['*' => Http::response(['code' => 1001, 'message' => 'private-test-token test-secret'])]);
        $result = $this->endpoint()->assertStatus(502);
        $this->assertStringNotContainsString('test-secret', $result->getContent());
        Http::assertSentCount(1);
    }

    public function test_device_not_in_account_is_reported(): void
    {
        $this->fake(['imei' => '000000000000000']);
        $this->endpoint()->assertStatus(502)->assertJsonPath('message', 'Protrack no devolvió este GPS. Comprueba que el IMEI pertenezca a tu cuenta.');
    }

    public function test_api_permission_denial_is_identified(): void
    {
        Http::fake(['*' => Http::response(['code' => 10007, 'message' => 'test-secret'])]);
        $this->endpoint()->assertStatus(502)->assertJsonPath('message', 'Tu cuenta no tiene permiso para esta consulta API. (autenticación; Código 10007).');
        Http::assertSentCount(1);
    }

    public function test_network_failure_returns_safe_message(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $this->endpoint()->assertStatus(502)->assertJsonPath('message', 'No se pudo conectar con Protrack. Revisa Internet e intenta nuevamente.');
    }

    public function test_zero_coordinates_without_fix_do_not_create_marker(): void
    {
        $this->fake(['latitude' => 0, 'longitude' => 0, 'gpstime' => 0]);
        $this->endpoint()->assertOk()->assertJsonPath('data.latitude', null)->assertJsonPath('data.gps_time', null);
    }
}
