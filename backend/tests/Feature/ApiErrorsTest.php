<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_returns_json_without_an_accept_header(): void
    {
        $this->get('/api/clientes')->assertUnauthorized()->assertJsonStructure(['message', 'errors']);
        $this->postJson('/api/login', [])->assertUnprocessable()->assertJsonValidationErrors(['username', 'password']);
    }

    public function test_server_errors_never_expose_internal_details(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/test/error', fn () => throw new \RuntimeException('private-database-secret'));
        $this->getJson('/api/test/error')->assertStatus(500)->assertJsonStructure(['message', 'errors'])
            ->assertDontSee('private-database-secret')->assertJsonMissingPath('trace');
    }
}
